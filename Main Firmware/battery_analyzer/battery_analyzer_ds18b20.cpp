/*
 * 8-Cell Li-Ion Battery Analyzer — DS18B20 Temperatures
 * =====================================================
 * The only temperature source on this board. There are no thermistors on this
 * hardware. The entry points were called ntcInit()/ntcScan() until they were
 * renamed tempInit()/tempScan(), so older notes may use either name.
 *
 * The fault logic below the driver is hardware-independent: an absolute
 * temperature ceiling (separate for charge and discharge), a relative
 * dT-over-ambient anomaly check, and a rate-of-rise runaway watch. See the
 * threshold block for why absolute is the primary limit and dT is not.
 *
 * Hardware:
 *   9x DS18B20 on ONE shared OneWire bus  — GPIO7 (net TEMPS), 4.7k pull-up to
 *   3V3, 3-wire powered. 8 per-bay + 1 ambient.
 *
 * Bay -> ROM address map:
 *   Primary  : NVS namespace "batterylab_ds", written by the enrollment sketch.
 *   Fallback : the hardcoded table below. ARMED with this board's ROMs — see the
 *              board-specific warning there before flashing a DIFFERENT unit.
 *   If neither is present (table zeroed AND no NVS map), temps are unavailable
 *   and the fault checks are skipped — the rig runs, but with no thermal
 *   protection, so don't ship a board that hasn't been enrolled.
 *
 *   Enrollment tools (both live OUTSIDE the sketch folder):
 *     battlab_bringup    'd' command — walks Bay 1..8 + Ambient, heat each in
 *                        turn to identify it, writes the map to NVS.
 *     ds18b20_nvs_write  one-shot writer for a map you already have.
 *   (ds18b20_enroll.ino is retired — the template battlab_bringup grew from.)
 *
 * Non-blocking: a 12-bit DS18B20 conversion is ~750 ms; we run the bus at 11-bit
 * (~375 ms, 0.125 C — ample for whole-degree thermal limits) and pace conversions
 * with an internal timer so tempScan() never blocks the scheduler. Whether it's
 * called every loop or on a slow timer, it self-paces to the sensor.
 *
 * Libraries: "OneWire" (Stoffregen) + "DallasTemperature" (Burton).
 */

#include <Arduino.h>
#include <OneWire.h>
#include <DallasTemperature.h>
#include <Preferences.h>
#include <math.h>
#include "battery_analyzer.h"

#if !SIM_MODE   // real DS18B20 driver — simulation provides stand-ins (battery_analyzer_sim.cpp)

float ambientTemp_C = 25.0f;

// ---------------------------------------------------------------------------
// OneWire / DS18B20 bus
// ---------------------------------------------------------------------------
static const uint8_t  ONE_WIRE_PIN  = 7;      // GPIO7 / net TEMPS
static const uint8_t  DS_RESOLUTION = 11;     // 0.125 C, ~375 ms conversion
static const uint32_t DS_CONV_MS    = 375;    // 11-bit worst-case conversion time
static const float    DS_BAD_C      = -100.0f;// getTempC returns -127 when disconnected
static const uint8_t  DS_MAX_SCAN   = 16;     // bus enumeration cap (9 expected: 8 bays + ambient)

static OneWire           oneWire(ONE_WIRE_PIN);
static DallasTemperature ds(&oneWire);

// ---------------------------------------------------------------------------
// Bay -> ROM map  (NVS primary, hardcoded fallback)
// ---------------------------------------------------------------------------
// ⚠ THE TABLE BELOW IS SPECIFIC TO ONE PHYSICAL BOARD.
//
// These are the DS18B20 ROM addresses of the sensors soldered to THIS unit,
// transcribed from ds18b20_nvs_write.ino. Every address was checked against the
// Dallas 1-Wire CRC8 and the DS18B20 family byte (0x28); all nine pass and none
// are duplicated.
//
// WHY IT IS ARMED. The NVS map is still the primary source. This exists so that
// an erased NVS partition — or a partition-scheme/flash-size mismatch between
// the writer sketch and this firmware, which is the classic first-bring-up
// failure — degrades to "temperatures still work" instead of silently to "NO
// THERMAL PROTECTION." That failure is quiet and the rig keeps running, which
// is exactly why it is worth a hardcoded backstop.
//
// IF YOU BUILD A SECOND UNIT: these addresses are WRONG for it, and wrong here
// is worse than absent — the map would load, temperatures would look plausible,
// and every reading would belong to a sensor that isn't in that bay, so the dT
// and rate-of-rise checks would guard the wrong cells. Before flashing another
// board, either re-run the writer sketch for that unit and paste its output
// here, or zero this table back out to make it inert again.
//
// The same applies if sensors are ever re-seated or swapped between bays on
// this unit: re-run the writer and update both the NVS map and this table.
static const uint8_t FALLBACK_BAY_ROM[8][8] = {
  {0x28,0xB7,0xD0,0x46,0xD4,0xB2,0x15,0x9D},   // Bay 1
  {0x28,0x4F,0x0D,0x86,0x00,0x7E,0x61,0x22},   // Bay 2
  {0x28,0xAE,0xEB,0x45,0xD4,0xC4,0x48,0x16},   // Bay 3
  {0x28,0xDA,0xBE,0x46,0xD4,0x24,0x7A,0xEA},   // Bay 4
  {0x28,0x4D,0x0A,0x86,0x00,0xED,0x23,0x71},   // Bay 5
  {0x28,0xB4,0xEF,0x46,0xD4,0x60,0x0F,0x05},   // Bay 6
  {0x28,0x8F,0x6F,0x86,0x00,0xD6,0x3B,0x12},   // Bay 7
  {0x28,0x20,0x3B,0x86,0x00,0x5C,0x1D,0xD6}    // Bay 8
};
static const uint8_t FALLBACK_AMB_ROM[8] = {0x28,0xB2,0x3C,0x45,0xD4,0xF8,0x00,0xDB};

static uint8_t g_bayRom[8][8];
static uint8_t g_ambRom[8];
static bool    g_haveMap = false;

static bool romNonzero(const uint8_t* r) {
  for (uint8_t i = 0; i < 8; i++) if (r[i]) return true;
  return false;
}

// NVS first; hardcoded fallback only if the pasted table is populated.
static void loadMap() {
  g_haveMap = false;

  Preferences p;
  if (p.begin("batterylab_ds", true)) {          // read-only
    uint8_t valid = p.getUChar("valid", 0);
    if (valid == 1) {
      char k[6];
      for (uint8_t n = 0; n < 8; n++) { snprintf(k, sizeof(k), "rom%u", n); p.getBytes(k, g_bayRom[n], 8); }
      p.getBytes("romamb", g_ambRom, 8);
      g_haveMap = true;
      DBG(DBG_INFO, "[ds18b20] bay map loaded from NVS\n");
    } else {
      // Namespace opened but the valid flag isn't set: the partition survived
      // and the namespace exists, but the map was never written or was cleared.
      DBG(DBG_INFO, "[ds18b20] NVS namespace present but valid=%u (expected 1)\n", valid);
    }
    p.end();
  } else {
    // begin() failed: the namespace doesn't exist at all. Usually means the NVS
    // partition was erased or moved -- check that the writer sketch and this
    // firmware use the SAME partition scheme and flash size, and that "Erase All
    // Flash Before Sketch Upload" is disabled.
    DBG(DBG_INFO, "[ds18b20] NVS namespace \"batterylab_ds\" not found\n");
  }

  if (!g_haveMap) {
    bool pop = romNonzero(FALLBACK_AMB_ROM);
    for (uint8_t n = 0; n < 8; n++) pop |= romNonzero(FALLBACK_BAY_ROM[n]);
    if (pop) {
      memcpy(g_bayRom, FALLBACK_BAY_ROM, sizeof(g_bayRom));
      memcpy(g_ambRom, FALLBACK_AMB_ROM, sizeof(g_ambRom));
      g_haveMap = true;
      // Loud on purpose: the fallback is correct only for the board it was
      // transcribed from, so this line is the operator's cue to confirm the
      // firmware matches the unit before trusting any temperature.
      DBG(DBG_INFO, "[ds18b20] NVS map absent — using hardcoded fallback "
                     "(BOARD-SPECIFIC: verify this firmware matches this unit)\n");
    }
  }

  if (!g_haveMap)
    DBG(DBG_INFO, "[ds18b20] NO MAP — temps and thermal protection DISABLED. "
                   "Run battlab_bringup ('d') to find the sensor addresses, then "
                   "ds18b20_nvs_write to store them.\n");
}

// ---------------------------------------------------------------------------
// Fault thresholds — three independent layers
// ---------------------------------------------------------------------------
// (1) ABSOLUTE ceiling      — the real lithium limit, and the primary check
// (2) RELATIVE dT vs ambient — anomaly detection, not a safety limit
// (3) RATE of rise           — the actual runaway detector
//
// WHY ABSOLUTE IS PRIMARY. Lithium damage thresholds are absolute, not relative:
// charging a cell above ~45 C degrades it, and a warm room does not make that
// safe. The original build had only the dT check at 5 C, which gets this exactly
// backwards -- it faults a 25 C cell in a 15 C garage (harmless) while permitting
// a 31 C cell at 26 C ambient (closer to a real concern).
//
// It also became untenable with the sensor mounted through the holder against
// the cell body, which reads true cell temperature with little lag. A healthy
// 18650 charging at ~1 A genuinely rises 5-10 C above ambient, so every charge
// tripped the 5 C limit. The threshold was inherited from a build whose sensor
// was loosely coupled and effectively measured "warm-ish air near the cell".
//
// Charge and discharge get different ceilings because their safe ranges differ:
// charging is the more damaging direction, so it is held tighter. Adjust to your
// cells' datasheet -- some allow 60 C on discharge.
static const float TEMP_MAX_CHARGE_C    = 45.0f;  // absolute ceiling while charging
static const float TEMP_MAX_DISCHARGE_C = 55.0f;  // absolute ceiling while discharging/testing

// Relative check, demoted to what it is actually good at: spotting a cell
// behaving unlike its neighbours in the same ambient. This is NOT the safety
// limit -- the absolute ceiling above is.
//
// SIZING IT MATTERS, and it is easy to get wrong. The two limits interact: in a
// 22 C room a dT of 15 C means an effective ceiling of 37 C, which binds LONG
// before the 45 C charge limit and quietly makes the absolute check dead code --
// reintroducing the original problem in a milder form. For the absolute limit to
// actually be the primary one, dT must exceed (ceiling - typical ambient), so at
// 22 C ambient and a 45 C ceiling that means dT > 23 C.
//
// 25 C is therefore the floor for this to behave as designed. It leaves dT doing
// its real job: catching a cell whose rise is wildly out of proportion to its
// workload, which is a fault signature regardless of the absolute number.
//
// The second gate stops the relative check firing on a cool cell. A 25 C rise
// from a 5 C cold start reaches only 30 C -- perfectly safe, and not worth
// stopping a cycle for. The cell has to be genuinely warm AND anomalously above
// ambient before this trips.
static const float DT_FAULT_C       = 25.0f;  // active cell above ambient by more than this
static const float DT_FAULT_MIN_C   = 35.0f;  // ...and at least this warm in absolute terms

// --- Thermal rate-of-rise (runaway early warning) ---------------------------
static const float    RATE_WARN_C_PER_MIN      = 4.0f;   // stop this cell, latch fault
static const float    RATE_SEVERE_C_PER_MIN    = 10.0f;  // + all loads commanded off (I2C)
static const float    RATE_MIN_ABOVE_AMBIENT_C = 2.0f;   // ignore a cold cell equilibrating
static const uint32_t RATE_SAMPLE_MS = 1000;             // one rate sample / cell / second
static const uint32_t RATE_WINDOW_MS = 10000;            // slope window (~10 s)
static const uint8_t  RATE_BUF       = 12;               // ring depth (> window/sample)

static float    rateTemp[8][RATE_BUF];   // (cell - ambient) degC at each sample
static uint32_t rateTime[8][RATE_BUF];   // millis() timestamp of each sample
static uint8_t  rateHead[8] = {0};
static uint8_t  rateFill[8] = {0};
static uint32_t lastRateSample = 0;

// Latch a cell to the "Abnormal Temp Rise" fault; a SEVERE rate also slams every
// discharge load off (loadsHardwareDisable) and stops the whole rig. NOTE: on
// this board that call is an I2C write, not a bus-independent hardware kill --
// see the loadsHardware* block in battery_analyzer.h. Fault logic is otherwise
// unchanged from the earlier NTC implementation.
static void thermalRateTrip(uint8_t n, float rate_c_min, bool severe) {
  consolePrintf("[THERMAL] cell %u abnormal rise %.1f C/min%s\n",
                n + 1, rate_c_min, severe ? "  SEVERE -> all loads commanded off" : "");
  if (severe) {
    loadsHardwareDisable();
    for (uint8_t c = 0; c < 8; c++) stopCell(c);
  } else {
    stopCell(n);
  }
  cells[n].state     = CELL_FAULT;
  cells[n].faultCode = FAULT_TEMP_RISE;
  rateFill[n] = 0;
}

// ---------------------------------------------------------------------------
// Public API
// ---------------------------------------------------------------------------
void tempInit() {
  ds.begin();
  ds.setResolution(DS_RESOLUTION);
  ds.setWaitForConversion(false);   // async: we pace conversions in tempScan()
  loadMap();
}

// Non-blocking. Paces itself to one DS18B20 conversion; when a conversion is
// ready it reads ambient + all 8 bays by their mapped ROM, runs the dT and
// rate-of-rise checks, then kicks the next conversion. Safe to call as fast or
// as slow as you like.
void tempScan() {
  if (!g_haveMap) return;

  uint32_t now = millis();

  static bool     convInFlight = false;
  static uint32_t convStart    = 0;
  if (!convInFlight) { ds.requestTemperatures(); convInFlight = true; convStart = now; return; }
  if (now - convStart < DS_CONV_MS) return;      // not ready — never block

  // Ambient (temp_offset_C[8] kept for parity with the calibration framework; 0 by default).
  float amb = ds.getTempC(g_ambRom);
  if (amb > DS_BAD_C) ambientTemp_C = amb + temp_offset_C[8];

  // Rate-of-rise sampling gated to ~1 Hz regardless of scan rate.
  bool takeSample = (now - lastRateSample) >= RATE_SAMPLE_MS;
  if (takeSample) lastRateSample = now;

  for (uint8_t n = 0; n < 8; n++) {
    float t = ds.getTempC(g_bayRom[n]);
    if (t <= DS_BAD_C) continue;                 // disconnected sensor — keep last good value
    t += temp_offset_C[n];                        // per-channel trim (DS18B20 is factory-trimmed; ~0)
    cells[n].temperature_C = t;

    bool charging = (cells[n].state == CELL_CHARGING);
    bool loaded   = (cells[n].state == CELL_DISCHARGING || cells[n].state == CELL_TESTING);
    bool active   = charging || loaded;

    // (1) ABSOLUTE ceiling — the real lithium limit. Charging is held tighter
    // than discharging because it is the more damaging direction.
    if (active) {
      float limit = charging ? TEMP_MAX_CHARGE_C : TEMP_MAX_DISCHARGE_C;
      if (t > limit) {
        stopCell(n);
        cells[n].state     = CELL_FAULT;
        cells[n].faultCode = FAULT_OVERTEMP;
        rateFill[n] = 0;
        consolePrintf("[THERMAL] cell %u %s at %.1f C, above the %.0f C %s limit\n",
                      n + 1, charging ? "charging" : "discharging", t, limit,
                      charging ? "charge" : "discharge");
        continue;
      }
    }

    // (2) RELATIVE anomaly: this cell is much hotter than ambient while its
    // neighbours in the same air are not. Not a safety limit -- the absolute
    // ceiling above is -- but a cell running far hotter than the room for its
    // workload is worth stopping and looking at.
    if (active && t > DT_FAULT_MIN_C && (t - ambientTemp_C) > DT_FAULT_C) {
      stopCell(n);
      cells[n].state     = CELL_FAULT;
      cells[n].faultCode = FAULT_OVERTEMP;
      rateFill[n] = 0;
      consolePrintf("[THERMAL] cell %u at %.1f C is %.1f C above ambient %.1f C "
                    "(limit %.0f C above, and above %.0f C absolute) -- "
                    "anomalous for this workload\n",
                    n + 1, t, t - ambientTemp_C, ambientTemp_C,
                    DT_FAULT_C, DT_FAULT_MIN_C);
      continue;
    }

    // (2) Rate-of-rise watch — runs on every present cell (idle included, since a
    // damaged cell can self-heat), sampled at 1 Hz, slope over ~10 s, only allowed
    // to trip once genuinely above ambient.
    if (!cells[n].present || cells[n].state == CELL_FAULT) {
      rateFill[n] = 0;
    } else if (takeSample) {
      uint8_t h = rateHead[n];
      rateTemp[n][h] = t - ambientTemp_C;
      rateTime[n][h] = now;
      rateHead[n] = (h + 1) % RATE_BUF;
      if (rateFill[n] < RATE_BUF) rateFill[n]++;

      uint8_t newest = h, oldest = h;
      bool have = false;
      for (uint8_t k = 1; k < rateFill[n]; k++) {
        uint8_t idx = (newest + RATE_BUF - k) % RATE_BUF;
        if (now - rateTime[n][idx] <= RATE_WINDOW_MS) { oldest = idx; have = true; }
        else break;
      }
      if (have) {
        uint32_t span = rateTime[n][newest] - rateTime[n][oldest];
        if (span >= (RATE_WINDOW_MS * 3) / 4) {
          float rate  = (rateTemp[n][newest] - rateTemp[n][oldest]) / (span / 60000.0f);
          float above = rateTemp[n][newest];
          if (above > RATE_MIN_ABOVE_AMBIENT_C) {
            if      (rate >= RATE_SEVERE_C_PER_MIN) thermalRateTrip(n, rate, true);
            else if (rate >= RATE_WARN_C_PER_MIN)   thermalRateTrip(n, rate, false);
          }
        }
      }
    }
  }

  ds.requestTemperatures();   // kick the next conversion; stays in flight for the next call
  convStart = now;
}

// ---------------------------------------------------------------------------
// Bay -> ROM remapping (used by the /temps page in battery_analyzer_ota.cpp)
// ---------------------------------------------------------------------------
// Reassigns sensors that are already ON the bus to different bays. This is the
// "two sensors got swapped between bays" case: the ROMs are known and correct,
// only the bay assignment is wrong. It does NOT discover new sensors in the
// sense of identifying which is which — for a first enrollment, use
// battlab_bringup's 'd' command, which heats each sensor in turn.
//
// The page pairs each discovered ROM with its LIVE temperature, so you identify
// a sensor by warming it with a finger and watching which row moves.

static uint8_t g_scanCount = 0;
static uint8_t g_scanRom[DS_MAX_SCAN][8];

uint8_t dsBusScan() {
  g_scanCount = 0;
  oneWire.reset_search();
  uint8_t rom[8];
  while (g_scanCount < DS_MAX_SCAN && oneWire.search(rom)) {
    if (OneWire::crc8(rom, 7) != rom[7]) continue;   // bad CRC — noise on the bus
    if (rom[0] != 0x28) continue;                    // not a DS18B20
    memcpy(g_scanRom[g_scanCount], rom, 8);
    g_scanCount++;
  }
  ds.setResolution(DS_RESOLUTION);   // a newly-seen device defaults to 12-bit
  return g_scanCount;
}

uint8_t dsBusCount() { return g_scanCount; }

bool dsBusRom(uint8_t idx, uint8_t rom[8]) {
  if (idx >= g_scanCount) return false;
  memcpy(rom, g_scanRom[idx], 8);
  return true;
}

// Live temperature of a scanned device. Uses the conversion tempScan() already
// keeps in flight, so this never blocks.
float dsBusTempC(uint8_t idx) {
  if (idx >= g_scanCount) return DS_BAD_C;
  return ds.getTempC(g_scanRom[idx]);
}

// slot 0..7 = bays, 8 = ambient.
bool dsMapGet(uint8_t slot, uint8_t rom[8]) {
  if (slot > 8 || !g_haveMap) return false;
  memcpy(rom, (slot == 8) ? g_ambRom : g_bayRom[slot], 8);
  return true;
}

// Replace the whole map (9 slots: 8 bays + ambient) and persist it to NVS, so
// the assignment survives a reboot exactly as if the enroll sketch had written
// it. All-zero entries are rejected: a partial map would silently leave a bay
// unmonitored, and unmonitored is the state this whole subsystem exists to
// prevent. Returns false and changes NOTHING on a bad input.
bool dsMapSet(const uint8_t rom[9][8]) {
  for (uint8_t s = 0; s < 9; s++) {
    if (!romNonzero(rom[s]))                   return false;
    if (rom[s][0] != 0x28)                     return false;
    if (OneWire::crc8(rom[s], 7) != rom[s][7]) return false;
    for (uint8_t o = 0; o < s; o++)            // same sensor on two slots
      if (memcmp(rom[s], rom[o], 8) == 0)      return false;
  }

  Preferences p;
  if (!p.begin("batterylab_ds", false)) {
    DBG(DBG_INFO, "[ds18b20] remap: NVS open failed — map unchanged\n");
    return false;
  }
  char k[6];
  for (uint8_t n = 0; n < 8; n++) {
    snprintf(k, sizeof(k), "rom%u", n);
    p.putBytes(k, rom[n], 8);
  }
  p.putBytes("romamb", rom[8], 8);
  p.putUChar("count", 8);
  p.putUChar("valid", 1);
  p.end();

  memcpy(g_bayRom, rom,    sizeof(g_bayRom));
  memcpy(g_ambRom, rom[8], sizeof(g_ambRom));
  g_haveMap = true;

  // Drop the rate-of-rise history: those samples belong to the OLD assignment,
  // and mixing them with post-remap readings could synthesise a large fake
  // slope and trip the runaway watch on a perfectly healthy cell.
  for (uint8_t n = 0; n < 8; n++) rateFill[n] = 0;

  DBG(DBG_INFO, "[ds18b20] bay map remapped and saved to NVS\n");
  return true;
}

void dsRomToStr(const uint8_t rom[8], char* out, size_t cap) {
  if (!out || cap < 24) { if (out && cap) out[0] = 0; return; }
  snprintf(out, cap, "%02X:%02X:%02X:%02X:%02X:%02X:%02X:%02X",
           rom[0], rom[1], rom[2], rom[3], rom[4], rom[5], rom[6], rom[7]);
}

// Parse "28:06:5F:47:7E:25:0B:35" (separators optional) back into 8 bytes.
bool dsStrToRom(const char* s, uint8_t rom[8]) {
  if (!s) return false;
  uint8_t n = 0, hi = 0; bool half = false;
  for (const char* p = s; *p; p++) {           // consume the WHOLE string
    int v;
    if      (*p >= '0' && *p <= '9') v = *p - '0';
    else if (*p >= 'a' && *p <= 'f') v = *p - 'a' + 10;
    else if (*p >= 'A' && *p <= 'F') v = *p - 'A' + 10;
    else continue;                              // skip ':', '-', spaces
    if (n >= 8) return false;                   // 9th byte -> reject, don't truncate
    if (!half) { hi = (uint8_t) v; half = true; }
    else       { rom[n++] = (uint8_t)((hi << 4) | v); half = false; }
  }
  return (n == 8 && !half);
}

#endif // !SIM_MODE
