/*
 * 8-Cell Li-Ion Battery Analyzer — SIMULATION MODE
 * ------------------------------------------------
 * Compiled into nothing unless SIM_MODE == 1 (see battery_analyzer.h). When
 * enabled, this file provides stand-ins for every hardware-facing driver that
 * the rest of the firmware calls — MCP3428 reads, the TP4056 chargers, the
 * the switched 3 ohm discharge load, and the DS18B20 temperature scan — backed by a simple
 * per-cell coulomb-counting model. Everything above the driver layer (the
 * scheduler/state machine, telemetry + dashboard round-trip, NVS persistence,
 * resume/cancel, barcode adoption, OLED, LEDs) runs UNCHANGED against the
 * simulated cells, so the whole stack can be validated on a bare ESP32-S3
 * devkit with no analyzer board attached.
 *
 * The real drivers in battery_analyzer_firmware_core.cpp / _charge.cpp / _ds18b20.cpp
 * are #if !SIM_MODE'd out so these definitions don't collide.
 *
 * How to use:
 *   1. Set SIM_MODE 1 in battery_analyzer.h, set the WiFi/dashboard config in
 *      _telemetry.cpp / _barcode.cpp, flash a plain ESP32-S3 devkit.
 *   2. Eight cells appear "present, awaiting scan". Drive tests either:
 *        - from the dashboard: type a barcode for a slot -> the device adopts it
 *          and auto-starts a full cycle (exercises the web-barcode path), or
 *        - over serial: c<n> capacity, r<n> dcir, g<n> charge, y<n> full cycle,
 *          s<n> stop (n = 1..8; default params are used when unconfigured).
 *   3. Cycles run fast (accelerated time + short rest). Watch the dashboard for
 *      live telemetry, history inserts, grading, and completion. Power-cycle the
 *      devkit mid-cycle to exercise NVS resume/cancel.
 */
#include "battery_analyzer.h"
#if SIM_MODE

#include <Arduino.h>
#include <math.h>

// ambientTemp_C is normally defined in _ds18b20.cpp; that file is guarded out here.
float ambientTemp_C = 22.0f;

// --- simulated cell model -------------------------------------------------
struct SimCell {
  bool  present;
  float soc;          // 0..1 state of charge
  float dischargeA;   // commanded load (set via setDischargeCurrent)
  bool  charging;     // charger enabled (set via chargeBegin/chargeEnd)
  float chargeA;      // commanded charge current
  float tempC;        // simulated cell temperature
};
static SimCell  sc[8];
static bool     simInited = false;
static uint32_t simLastMs = 0;

static const float SIM_CAP_AH    = 0.30f;   // small pack -> fast, plausible mAh
static const float SIM_CHARGE_A  = 1.0f;    // TP4056 fixed PROG rate the sim models (amps arg is advisory)
static const float SIM_R_OHM     = 0.045f;  // ~45 mOhm internal (DCIR target)
// Per-holder contact + trace resistance planted into the 2-wire discharge path,
// in series with SIM_R_OHM. Lets the "characterize holder" action (cell command
// 9, dashboard code 2400+bay -- not calibration kind 4, which is charge-zero) be
// validated end-to-end in sim: with the reference IR set to the true cell IR (45 mOhm),
// characterization recovers these values, and live DCIR then reads ~45 mOhm once
// each holder is characterized. Deterministic, so the re-seat spread reads ~0 in
// sim (real hardware shows a real +/- few mOhm). Edit to taste.
static const float SIM_HOLDER_CONTACT_MOHM[8] = {12.0f, 5.0f, 22.0f, 8.0f, 15.0f, 3.0f, 18.0f, 9.0f};
static const float SIM_SPEEDUP   = 30.0f;   // accelerate charge/discharge vs wall clock
static const float SIM_AMBIENT_C = 22.0f;
static const float SIM_DT_FAULT_C = 5.0f;   // mirror _ds18b20.cpp DT_FAULT_C

// Open-circuit voltage vs SoC. Spans 2.40 V (empty) to 4.20 V (full): low enough
// that any realistic cutoff (>=2.5 V) is reachable under load, high enough that a
// present cell always reads above the PRESENT_V (2.5 V) detection threshold.
static float ocv(float soc) {
  if (soc < 0.0f) soc = 0.0f;
  if (soc > 1.0f) soc = 1.0f;
  return 2.40f + soc * (4.20f - 2.40f);
}

static void simInit() {
  for (uint8_t n = 0; n < 8; n++) {
    sc[n].present    = true;     // all 8 slots populated at boot (edit to taste)
    sc[n].soc        = 0.50f;    // start half-charged
    sc[n].dischargeA = 0.0f;
    sc[n].charging   = false;
    sc[n].chargeA    = 0.0f;
    sc[n].tempC      = SIM_AMBIENT_C;
  }
  simInited = true;
  consolePrintf("\n[sim] ===================== SIMULATION MODE =====================\n");
  DBG(DBG_INFO, "[sim] 8 cells present @ soc 50%%  |  cap=%.0f mAh  Rint=%.0f mOhm  time x%.0f\n",
                 SIM_CAP_AH * 1000.0f, SIM_R_OHM * 1000.0f, SIM_SPEEDUP);
  DBG(DBG_INFO, "[sim] planted holder contact (mOhm): ");
  for (uint8_t n = 0; n < 8; n++) consolePrintf("%.0f ", SIM_HOLDER_CONTACT_MOHM[n]);
  consolePrintf(" -- characterize with reference IR = 45 to recover these\n");
  DBG(DBG_INFO, "[sim] drive tests: type a barcode on the dashboard, or serial c/r/g/y/s<n>\n");
  DBG(DBG_INFO, "[sim] ==========================================================\n\n");
}

// --- stand-ins for battery_analyzer_firmware_core.cpp ----------------------
bool senseInit(uint8_t) { return true; }

bool senseRead(uint8_t cell, float &current_mA, float &bus_V) {
  if (cell > 7 || !simInited || !sc[cell].present) {
    current_mA = 0.0f;
    bus_V      = 0.0f;          // empty slot reads ~0 V -> not present
    return true;
  }
  float v = ocv(sc[cell].soc);
  // 2-wire measurement sees cell IR + holder contact in series on the discharge
  // path -- exactly what DCIR and holder characterization measure.
  v -= sc[cell].dischargeA * (SIM_R_OHM + SIM_HOLDER_CONTACT_MOHM[cell] / 1000.0f);
  if (sc[cell].charging) v += sc[cell].chargeA * SIM_R_OHM;
  bus_V = v;
  // Discharge positive, charge negative (rest ~0); scheduler integrates |I|.
  float i_A = sc[cell].dischargeA - (sc[cell].charging ? sc[cell].chargeA : 0.0f);
  current_mA = i_A * 1000.0f;
  return true;
}

void setDischargeCurrent(uint8_t cell, float amps) {
  if (cell < 8) sc[cell].dischargeA = (amps < 0.0f) ? 0.0f : amps;
}

// Mirrors the real driver's cached load state. The sim's senseRead models an
// ideal shunt and doesn't need the clamp, but calibration and the scheduler call
// this, so it has to exist in both builds.
bool dischargeIsOn(uint8_t cell) {
  return (cell < 8) && (sc[cell].dischargeA > 0.0f);
}

// --- stand-ins for battery_analyzer_charge.cpp -----------------------------
void chargeInit() {
  if (!simInited) simInit();
  for (uint8_t n = 0; n < 8; n++) { sc[n].charging = false; sc[n].chargeA = 0.0f; }
}

bool chargeBegin(uint8_t n, float volts, float /*amps*/) {
  if (n > 7) return false;
  if (volts < 3.40f || volts > 4.25f) return false;    // match the real driver's volts window
  // The TP4056 charge current is fixed by its PROG resistor and not commandable, so
  // the amps argument is advisory (ignored, exactly like the real driver). Model a
  // fixed rate so charge integration and PROG-sense readback still work in sim.
  sc[n].charging   = true;
  sc[n].chargeA    = SIM_CHARGE_A;
  sc[n].dischargeA = 0.0f;
  return true;
}

void chargeEnd(uint8_t n) {
  if (n < 8) { sc[n].charging = false; sc[n].chargeA = 0.0f; }
}

ChargeStatus chargePoll(uint8_t n) {
  if (n > 7 || !sc[n].present) return CHG_FAULT;
  if (!sc[n].charging)         return CHG_IDLE;
  if (sc[n].soc >= 0.98f)      return CHG_DONE;
  return CHG_ACTIVE;
}

// Stand-in for the TP4056 PROG-pin charge-current sense. Raw = the model's
// commanded charge current (mA) while charging, else 0. The scheduler applies
// the same (raw - offset) * gain as the real path, so charge-gain cal exercises
// end-to-end in sim (sim CE ~ 1.0, so it should settle gain ~ 1/0.99).
float readChargeCurrentRaw(uint8_t cell) {
  if (cell > 7 || !sc[cell].present || !sc[cell].charging) return 0.0f;
  return sc[cell].chargeA * 1000.0f;
}

// --- stand-ins for battery_analyzer_ds18b20.cpp ----------------------------
void tempInit() { /* nothing to set up in sim */ }

// Bay->ROM remap stand-ins. There is no OneWire bus in sim, so the scan reports
// a fixed set of plausible ROMs and the map is held in RAM only (no NVS write).
// This exists so the /temps page on the OTA server renders and can be clicked
// through under SIM_MODE — and so the sim build LINKS, since _ota.cpp calls
// these unconditionally.
static uint8_t simRom[9][8] = {
  {0x28,0x00,0x00,0x00,0x00,0x00,0x00,0x01}, {0x28,0x00,0x00,0x00,0x00,0x00,0x00,0x02},
  {0x28,0x00,0x00,0x00,0x00,0x00,0x00,0x03}, {0x28,0x00,0x00,0x00,0x00,0x00,0x00,0x04},
  {0x28,0x00,0x00,0x00,0x00,0x00,0x00,0x05}, {0x28,0x00,0x00,0x00,0x00,0x00,0x00,0x06},
  {0x28,0x00,0x00,0x00,0x00,0x00,0x00,0x07}, {0x28,0x00,0x00,0x00,0x00,0x00,0x00,0x08},
  {0x28,0x00,0x00,0x00,0x00,0x00,0x00,0x09},
};

uint8_t dsBusScan()  { return 9; }
uint8_t dsBusCount() { return 9; }

bool dsBusRom(uint8_t idx, uint8_t rom[8]) {
  if (idx > 8) return false;
  memcpy(rom, simRom[idx], 8);
  return true;
}

float dsBusTempC(uint8_t idx) {
  if (idx > 8) return -127.0f;
  return (idx < 8) ? sc[idx].tempC : SIM_AMBIENT_C;
}

bool dsMapGet(uint8_t slot, uint8_t rom[8]) {
  if (slot > 8) return false;
  memcpy(rom, simRom[slot], 8);
  return true;
}

bool dsMapSet(const uint8_t rom[9][8]) {
  // No CRC gate in sim: the stand-in ROMs above are synthetic and would fail a
  // real CRC check, which would make the page impossible to exercise.
  for (uint8_t s = 0; s < 9; s++)
    for (uint8_t o = 0; o < s; o++)
      if (memcmp(rom[s], rom[o], 8) == 0) return false;   // duplicates still rejected
  memcpy(simRom, rom, sizeof(simRom));
  DBG(DBG_INFO, "[sim/ds] bay map remapped (RAM only, not persisted)\n");
  return true;
}

void dsRomToStr(const uint8_t rom[8], char* out, size_t cap) {
  if (!out || cap < 24) { if (out && cap) out[0] = 0; return; }
  snprintf(out, cap, "%02X:%02X:%02X:%02X:%02X:%02X:%02X:%02X",
           rom[0], rom[1], rom[2], rom[3], rom[4], rom[5], rom[6], rom[7]);
}

bool dsStrToRom(const char* s, uint8_t rom[8]) {
  if (!s) return false;
  uint8_t n = 0, hi = 0; bool half = false;
  for (const char* p = s; *p; p++) {           // consume the WHOLE string
    int v;
    if      (*p >= '0' && *p <= '9') v = *p - '0';
    else if (*p >= 'a' && *p <= 'f') v = *p - 'a' + 10;
    else if (*p >= 'A' && *p <= 'F') v = *p - 'A' + 10;
    else continue;
    if (n >= 8) return false;                   // 9th byte -> reject, don't truncate
    if (!half) { hi = (uint8_t) v; half = true; }
    else       { rom[n++] = (uint8_t)((hi << 4) | v); half = false; }
  }
  return (n == 8 && !half);
}

void tempScan() {
  ambientTemp_C = SIM_AMBIENT_C;
  for (uint8_t n = 0; n < 8; n++) {
    if (!sc[n].present) continue;
    cells[n].temperature_C = sc[n].tempC;
    bool active = (cells[n].state == CELL_DISCHARGING ||
                   cells[n].state == CELL_CHARGING   ||
                   cells[n].state == CELL_TESTING);
    if (active && (sc[n].tempC - ambientTemp_C) > SIM_DT_FAULT_C) {
      stopCell(n);                       // cut load / end test (mirrors real path)
      cells[n].state     = CELL_FAULT;   // override IDLE set by stopCell
      cells[n].faultCode = FAULT_OVERTEMP;
    }
  }
}

// --- verbose console logging (SIM_MODE only) -------------------------------
static const char* simStateName(CellState s) {
  switch (s) {
    case CELL_IDLE:        return "IDLE";
    case CELL_CHARGING:    return "CHARGING";
    case CELL_DISCHARGING: return "DISCHG";
    case CELL_TESTING:     return "TESTING";
    case CELL_DONE:        return "DONE";
    case CELL_FAULT:       return "FAULT";
    case CELL_INTERRUPTED: return "INTR";
  }
  return "?";
}
static const char* csCodeName(uint8_t cs) {
  switch (cs) {
    case 0: return "idle/empty";
    case 1: return "await-scan";
    case 2: return "charge";
    case 3: return "resistance";
    case 4: return "rest";
    case 5: return "discharge";
    case 6: return "recharge";
    case 7: return "complete";
    case 8: return "interrupted";
    case 9: return "self-dischg";
  }
  return "?";
}

static const uint32_t SIM_LOG_PERIOD_MS = 3000;
static uint8_t  prevCS[8]  = {255, 255, 255, 255, 255, 255, 255, 255};
static uint32_t lastLogMs  = 0;

static void simLog() {
  uint32_t now = millis();

  // Immediate phase-transition events (fire the moment a cell changes phase).
  for (uint8_t n = 0; n < 8; n++) {
    uint8_t cs = cellTelemetryState(n);
    if (cs != prevCS[n]) {
      if (prevCS[n] != 255)
        DBG(DBG_INFO, "[sim] slot %u  %-11s -> %-11s   state=%-8s V=%.3f soc=%.0f%% cap=%.0fmAh%s\n",
                      n + 1, csCodeName(prevCS[n]), csCodeName(cs),
                      simStateName(cells[n].state), cells[n].voltage_V,
                      sc[n].soc * 100.0f, cells[n].capacity_mAh,
                      cells[n].faultCode && cells[n].faultCode != FAULT_NOT_FAULTY
                        ? "  [FAULT]" : "");
      prevCS[n] = cs;
    }
  }

  // Periodic full snapshot.
  if (now - lastLogMs < SIM_LOG_PERIOD_MS) return;
  lastLogMs = now;
  consolePrintf("\n[sim] t=%lus  ambient=%.1fC\n", now / 1000UL, ambientTemp_C);
  DBG(DBG_INFO, "[sim] slot  state     phase        V      I(mA)   soc%   T(C)   cap(mAh)  bcode  fc\n");
  for (uint8_t n = 0; n < 8; n++) {
    if (!sc[n].present) { DBG(DBG_INFO, "[sim]  %u    (empty)\n", n + 1); continue; }
    DBG(DBG_INFO, "[sim]  %u    %-8s  %-11s %6.3f %7.0f %5.0f  %5.1f %8.0f   %-5s %u\n",
                  n + 1, simStateName(cells[n].state), csCodeName(cellTelemetryState(n)),
                  cells[n].voltage_V, cells[n].current_mA, sc[n].soc * 100.0f,
                  cells[n].temperature_C, cells[n].capacity_mAh,
                  cells[n].barcode[0] ? cells[n].barcode : "-", cells[n].faultCode);
  }
}

// --- time advance (called at the top of loop() under SIM_MODE) -------------
void simModelTick() {
  if (!simInited) simInit();
  simLog();                          // verbose console output (self-throttling)
  uint32_t now = millis();
  if (simLastMs == 0) { simLastMs = now; return; }
  float dt_h = ((now - simLastMs) / 3600000.0f) * SIM_SPEEDUP;  // accelerated hours
  simLastMs = now;
  if (dt_h <= 0.0f) return;

  for (uint8_t n = 0; n < 8; n++) {
    if (!sc[n].present) continue;
    // Coulomb count: + charge, - discharge.
    float dAh = 0.0f;
    if (sc[n].charging) dAh += sc[n].chargeA * dt_h;
    dAh -= sc[n].dischargeA * dt_h;
    sc[n].soc += dAh / SIM_CAP_AH;
    if (sc[n].soc > 1.0f) sc[n].soc = 1.0f;
    if (sc[n].soc < 0.0f) sc[n].soc = 0.0f;

    // Temperature: drift toward ambient + a small rise while active (stays under
    // the 5 C dT fault threshold so normal cycles don't false-trip overtemp).
    float act    = (sc[n].charging ? sc[n].chargeA : 0.0f) + sc[n].dischargeA;
    if (act > 3.0f) act = 3.0f;
    float target = SIM_AMBIENT_C + 3.0f * (act / 3.0f);
    sc[n].tempC += (target - sc[n].tempC) * 0.10f;     // first-order slew
  }
}

#endif // SIM_MODE
