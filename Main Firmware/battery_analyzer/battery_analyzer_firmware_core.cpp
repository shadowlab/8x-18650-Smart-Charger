/*
 * 8-Cell Li-Ion Battery Analyzer — Firmware Core  (ESP32-S3 board variant)
 * =======================================================================
 * This board senses and controls entirely through the public interface here
 * (senseRead / senseInit / setDischargeCurrent / coreInit), which the scheduler,
 * capacity test, DCIR and calibration all go through.
 *
 * SENSING — 4x MCP3428 on I2C0 (Wire, SDA8/SCL9), one chip per bay-pair:
 *   0x68 bays1-2, 0x69 bays3-4, 0x6A bays5-6, 0x6B bays7-8. Each bay uses two
 *   differential channels (V- tied to GND on the schematic, so effectively
 *   single-ended): CH1/3 = cell node through a 10k/6.8k divider (a 4.20 V cell
 *   reads ~1.70 V, inside the +/-2.048 V PGA=1 FSR), CH2/4 = shunt node
 *   (undivided; sits below 1 V during discharge). Discharge current is derived
 *   from the drop across the 3.0 R load:  I = (Vcell - Vshunt) / 3.0.
 *
 * WHY MCP3428 AND WHY THE DIVIDERS: the part was chosen for its SOIC-14 package
 * (hand-solderable, unlike the VSSOP-10 alternative that was considered). Its
 * +/-2.048 V PGA=1 range is narrower than a cell's 4.2 V, which is the reason
 * for the 10k/6.8k divider on every cell-sense channel. The shunt channels have
 * no divider -- see the warning above senseRead for why that matters.
 *
 * CONTROL — 2x MCP23017 on I2C1 (Wire1, SDA10/SCL11):
 *   MCP#0 0x20  GPA = CHG_EN[1-8] (charge.cpp), GPB = DIS_EN[1-8] (here).
 *   MCP#1 0x21  GPA = CHRG[1-8] inputs (TP4056 pin 7, low = charging; IPOL-inverted
 *               so a read gives 1 = charging). INT mirrored to GPIO1.
 *
 * DISCHARGE IS BINARY. The 3.0 R load is switched on/off by Q10 via DIS_EN; there
 * is no settable current. setDischargeCurrent(cell, amps>0) turns the load ON
 * (current = Vcell/3.0, ~0.95-1.4 A, MEASURED); amps==0 turns it OFF. Capacity
 * still integrates the measured current, and DCIR is a rest->load step (see the
 * DCIR_I_* note in the header) — both use measured values, so a fixed load is fine.
 *
 * NOTE: the 3.0 R load carries DISCHARGE current only (charge flows through the
 * TP4056, a separate path), so this sense chain measures discharge but NOT charge
 * current. Charge is tracked by the CHRG status pin, not coulomb-counted.
 */

#include <Wire.h>
#include <Arduino.h>
#include <math.h>
#include "battery_analyzer.h"

// ---------------------------------------------------------------------------
// Configuration
// ---------------------------------------------------------------------------
static const uint8_t I2C0_SDA = 8,  I2C0_SCL = 9;    // MCP3428 sense bus (Wire)
static const uint8_t I2C1_SDA = 10, I2C1_SCL = 11;   // MCP23017 + display bus (Wire1)

// MCP3428 sense — 4x chips at 0x68..0x6B, one per bay-pair. Differential inputs
// with the negative pin tied to GND on the schematic (single-ended in effect).
// PGA=1 (+/-2.048 V FSR); 16-bit @ 15 SPS -> ~62.5 uV/LSB.
// Configuration byte layout (write once per single-shot conversion):
//   bit 7  RDY   =1 to start a one-shot conversion (write side)
//   bit 6-5 CH   0=CH1, 1=CH2, 2=CH3, 3=CH4  (MCP3428 has 4 channels)
//   bit 4   O/C  0 = one-shot (we clear this so each conversion is triggered)
//   bit 3-2 SPS  00=240 (12b), 01=60 (14b), 10=15 (16b), 11=3.75 (18b)
//   bit 1-0 PGA  00=x1, 01=x2, 10=x4, 11=x8
// We use CH<1..4>, one-shot, 16-bit, PGA=x1 -> base config = 0x88 | (ch << 5).
static const uint8_t MCP3428_ADDR_BASE = 0x68;       // bay-pair base; + (cell/2)
static const float   MCP3428_LSB_V     = 0.0000625f; // +/-2.048 V @ 16-bit -> 62.5 uV/LSB
static const uint8_t MCP3428_CFG_BASE  = 0x88;       // start, one-shot, 16-bit, PGA=1 (OR in channel <<5)

// Cell-voltage divider on ADS_CELL_x nets: R_top = 10k (existing series R),
// R_bot = 6.8k (added). Ratio = 6.8/(10+6.8) = 0.4048 at the ADC. Firmware
// scales measured voltage back up by CELL_V_DIVIDER_INV to recover cell V.
static const float   CELL_V_DIVIDER_INV = 16.8f / 6.8f;   // ~= 2.4706

// Shunt-sense divider: 10k/10k, so the ADC sees HALF the node voltage.
//
// This was undocumented and unaccounted for until it was found empirically. The
// comment here used to claim the shunt inputs had no divider "because they read
// below 1 V during discharge" -- true under load, which is exactly why the error
// stayed invisible: with the load conducting the node sits at ~20 mV, so the
// missing factor costs ~10 mV out of a ~3.7 V difference, about 0.25%, buried
// inside the gain calibration.
//
// With the load OFF it dominates. No current flows, so the node is pulled up
// through the 3 R load to full cell voltage; the ADC reports half of that, and
// (Vcell - Vshunt)/3 invents roughly Vcell/6 of current out of nothing. Measured
// on hardware across all eight bays with the loads commanded off:
//
//   bay      1      2      3      4      5      6      7      8
//   ratio  .5019  .5012  .4987  .4995  .0904  .4975  .5015  .5005
//
// Seven channels within 0.4% of exactly half is a divider, not ADC saturation
// (a clipped channel would peg at a fixed VOLTAGE, not track cell voltage). The
// bay-5 outlier was a 1k fitted where the 10k lower leg belongs -- 10k/1k = 11:1,
// matching the 0.0904 -- since corrected on the board.
// ⚠ BOARD-REVISION DEPENDENT. This value must match the resistors actually
// fitted, and the two revisions differ:
//
//     V1  as built          10k / 10k    ratio 0.5000   ->  2.0f
//     V1  AS REWORKED       10k / 6.8k   ratio 0.4048   ->  16.8f / 6.8f  <-- now
//     V2.0                  10k / 6.8k   ratio 0.4048   ->  16.8f / 6.8f
//
// The V1 board was reworked to 6.8k lower legs on the shunt dividers, so both
// revisions now use the same value and the constant is no longer revision
// dependent. The 2.0f case is kept documented only because an un-reworked V1
// board would still need it.
//
// V2.0 changes the shunt divider to match the CELL divider, for two reasons:
// 10k/10k puts a 4.2 V node at 2.100 V, past the MCP3428's 2.048 V limit at
// PGA=1, so a full cell in an idle bay saturates the channel; and identical
// ratios on both channels make their tolerance errors track, so they largely
// cancel in the (vCell - vShunt) subtraction that DCIR depends on.
//
// DO NOT flash the V2.0 value to a V1 board or vice versa -- every off-state
// reading would be wrong by 20%, and since current is a DIFFERENCE of the two
// channels that error lands straight on DCIR.
//
// Verify after any board change with `dbg 8` and the loads open:
//     V1 reads ~0.500     V2.0 reads ~0.405
// A bay reading anything else has the wrong resistor fitted. That is exactly
// how bay 5's 1k-instead-of-10k was found.
static const float   SHUNT_V_DIVIDER_INV = 16.8f / 6.8f;  // 10k/6.8k, matches the cell divider
static const float   SHUNT_OHMS          = DISCHARGE_LOAD_OHMS;  // the load doubles as the shunt

// MCP23017 control (BANK=0 register map)
static const uint8_t MCP0_ADDR = 0x20;               // outputs: GPA=CHG_EN, GPB=DIS_EN (U40)
static const uint8_t MCP1_ADDR = 0x21;               // GPA=CHRG inputs, GPB=charge-sense mux select (U41)
static const uint8_t MCP_IODIRA=0x00, MCP_IODIRB=0x01, MCP_IPOLA=0x02, MCP_IPOLB=0x03,
                     MCP_GPINTENA=0x04, MCP_IOCON=0x0A, MCP_GPPUA=0x0C, MCP_GPPUB=0x0D,
                     MCP_GPIOA=0x12, MCP_GPIOB=0x13;

// Charge-current sense: each TP4056 PROG pin (V proportional to charge current)
// is buffered, muxed (CD74HC4051) and read on the ESP32 SAR ADC. Mux select S0-2
// = MCP#1 GPB0-2; mux common -> CHARGE_ADC_PIN. Per the TP4056 datasheet,
//   I_charge(A) = 1200 * V_PROG(V) / R_PROG(ohm)  ->  I_mA = 1200 * Vprog_mV / R_PROG.
static const uint8_t  CHARGE_ADC_PIN = 2;            // GPIO2 = ADC1_CH1 (mux common)
static const float    R_PROG_OHMS    = 1200.0f;      // SET to your module's PROG resistor (1.2k => 1 A)
static const uint8_t  CHARGE_ADC_AVG = 8;            // ADC reads averaged per sample

// Capacity-test parameters (blocking helper below; the scheduler runs its own
// non-blocking version). DISCHARGE_CURRENT_A is now just "load on" — the real
// current is resistive; the integral uses the measured value.
static const float    DISCHARGE_CURRENT_A = 1.0f;    // >0 => enable the 3.0 R load
static const float    CUTOFF_VOLTAGE_V    = 3.0f;
static const uint32_t SAMPLE_PERIOD_MS    = 200;
static const uint8_t  DCIR_AVG_READS      = 8;       // firmware averaging per DCIR point

#if !SIM_MODE   // real hardware drivers — simulation provides stand-ins (battery_analyzer_sim.cpp)

// ---------------------------------------------------------------------------
// ---------------------------------------------------------------------------
// MCP3428 single-shot read (Wire / I2C0). Blocking ~67 ms per channel @16-bit.
// Protocol:
//   Write one config byte with RDY=1 (start), CH=ch, one-shot, 16-bit, PGA=1.
//   Poll: read 3 bytes (MSB, LSB, echoed config with RDY=0 when done).
//   When RDY bit clears in the echoed config, the value is fresh.
// Differential ADC with V- tied to GND -> single-ended for our purposes.
// Returns cell-input voltage (i.e., what the ADC sees; caller applies divider
// scaling on the cell-V path).
// ---------------------------------------------------------------------------
static float mcp3428ReadVolts(uint8_t addr, uint8_t ch /* 1..4 */) {
  if (ch < 1 || ch > 4) return NAN;
  uint8_t cfg = MCP3428_CFG_BASE | ((ch - 1) << 5);
  Wire.beginTransmission(addr);
  Wire.write(cfg);
  if (Wire.endTransmission() != 0) return NAN;

  // Poll for completion. 16-bit conversion takes ~66.7 ms typ; give it 100 ms max.
  uint32_t t0 = millis();
  int16_t raw = 0;
  while (millis() - t0 < 100) {
    delay(5);
    if (Wire.requestFrom((int)addr, 3) != 3) continue;
    uint8_t hi = Wire.read();
    uint8_t lo = Wire.read();
    uint8_t st = Wire.read();
    if ((st & 0x80) == 0) {                       // RDY cleared -> data valid
      raw = ((int16_t)hi << 8) | lo;
      if (raw < 0) raw = 0;                       // clamp small negatives
      return raw * MCP3428_LSB_V;
    }
  }
  return NAN;                                     // timeout
}

// ---------------------------------------------------------------------------
// MCP23017 control (Wire1 / I2C1). firmware_core owns MCP#0's output caches.
// ---------------------------------------------------------------------------
static uint8_t mcp0_gpa = 0;    // CHG_EN cache (driven by charge.cpp via mcpChargeEnable)
static uint8_t mcp0_gpb = 0;    // DIS_EN cache (driven here)
static uint8_t mcp1_gpb = 0;    // charge-sense mux-select cache (MCP#1 GPB0-2)

static bool mcpW(uint8_t addr, uint8_t reg, uint8_t val) {
  Wire1.beginTransmission(addr); Wire1.write(reg); Wire1.write(val);
  return Wire1.endTransmission() == 0;
}
static bool mcpR(uint8_t addr, uint8_t reg, uint8_t &val) {
  Wire1.beginTransmission(addr); Wire1.write(reg);
  if (Wire1.endTransmission(false) != 0) return false;
  if (Wire1.requestFrom((int)addr, 1) != 1) return false;
  val = Wire1.read();
  return true;
}

static void mcpInit() {
  // MCP#0 — both ports outputs, everything off (chargers disabled, loads off).
  mcpW(MCP0_ADDR, MCP_IODIRA, 0x00);
  mcpW(MCP0_ADDR, MCP_IODIRB, 0x00);
  mcpW(MCP0_ADDR, MCP_GPIOA, 0x00);  mcp0_gpa = 0;
  mcpW(MCP0_ADDR, MCP_GPIOB, 0x00);  mcp0_gpb = 0;
  // MCP#1 — GPA inputs for CHRG: pull-ups on (open-drain source), inverted so a
  // read yields 1 = charging; INT mirrored (INTA=INTB) and interrupt-on-change on
  // so GPIO1 can wake a status re-read (polling via mcpReadCharging also works).
  mcpW(MCP1_ADDR, MCP_IODIRA,   0xFF);
  mcpW(MCP1_ADDR, MCP_GPPUA,    0xFF);
  mcpW(MCP1_ADDR, MCP_IPOLA,    0xFF);
  mcpW(MCP1_ADDR, MCP_IOCON,    0x40);   // MIRROR = 1
  mcpW(MCP1_ADDR, MCP_GPINTENA, 0xFF);
  // MCP#1 GPB is MIXED: GPB0-2 drive the charge-sense mux select (S0-2) as
  // outputs; GPB3 reads the wire-ORed AP2411 fault line as an INPUT.
  //
  // GPB3 MUST be an input. All eight AP2411 FLG pins share that one net
  // (open-drain, wire-OR). Left as an output -- as it was when the whole port
  // was 0x00 -- it would drive high while a faulted switch pulled low, shorting
  // the MCP driver through the AP2411 open-drain stage.
  //
  //   GPPUB bit 3  pull-up, to define the wire-OR's idle-high state. The
  //                internal ~100k is enough for an on-board signal.
  //   IPOLB bit 3  FLG is active LOW; invert so a read gives 1 = faulted,
  //                matching how IPOLA already handles the active-low CHRG lines.
  //
  // V1 BOARDS: GPB3 is unconnected, so this is inert there -- the input just
  // reads its own pull-up and mcpReadFault() returns false. Safe on either
  // revision, which is why it can ship ahead of the V2.0 hardware.
  mcpW(MCP1_ADDR, MCP_IODIRB,   0x08);   // GPB3 in, GPB0-2 out
  mcpW(MCP1_ADDR, MCP_GPPUB,    0x08);
  mcpW(MCP1_ADDR, MCP_IPOLB,    0x08);
  mcpW(MCP1_ADDR, MCP_GPIOB,    0x00);  mcp1_gpb = 0;
}

void mcpChargeEnable(uint8_t cell, bool on) {      // MCP#0 GPA -> CHG_EN
  if (cell > 7) return;
  if (on) mcp0_gpa |= (1u << cell); else mcp0_gpa &= ~(1u << cell);
  mcpW(MCP0_ADDR, MCP_GPIOA, mcp0_gpa);
}

static void mcpDischargeEnable(uint8_t cell, bool on) {   // MCP#0 GPB -> DIS_EN
  if (cell > 7) return;
  if (on) mcp0_gpb |= (1u << cell); else mcp0_gpb &= ~(1u << cell);
  mcpW(MCP0_ADDR, MCP_GPIOB, mcp0_gpb);
}

bool mcpReadCharging(uint8_t cell) {               // MCP#1 GPA -> CHRG (1 = charging)
  if (cell > 7) return false;
  uint8_t g;
  if (!mcpR(MCP1_ADDR, MCP_GPIOA, g)) return false;
  return (g >> cell) & 1u;
}

// Any AP2411 load switch reporting a fault. V2.0 boards only.
//
// This is a WIRE-OR: all eight FLG pins share one line, so it answers "has SOME
// bay latched off", not which one. Deliberate -- only five GPB pins were free,
// and five-individual-plus-three-shared would be an asymmetry to carry forever.
//
// Identifying the bay needs no extra hardware. The AP2411 LATCHES OFF after a
// 7 ms overcurrent, so the faulted bay is the one with CHG_EN commanded on, CHRG
// inactive and no charge current -- all already readable per bay. Clearing the
// latch means toggling that bay's CHG_EN.
//
// Returns false on a bus error, indistinguishable from "no fault". Acceptable:
// a wedged I2C bus has larger consequences that the link-health logging reports.
bool mcpReadFault() {                              // MCP#1 GPB3 -> wire-ORed FLG
  uint8_t g;
  if (!mcpR(MCP1_ADDR, MCP_GPIOB, g)) return false;
  return (g >> 3) & 1u;                            // IPOLB inverts: 1 = faulted
}

// Software load-kill: clear every DIS_EN in one write. NOTE: this is an I2C write,
// so unlike the old DAC-CLR line it is NOT bus-independent. If a wedged-I2C
// backstop is required for the severe-thermal path, wire MCP RESET to a spare
// GPIO with pull-downs on the DIS_EN lines and assert it here as well.
void dischargeAllOff() {
  mcp0_gpb = 0;
  mcpW(MCP0_ADDR, MCP_GPIOB, 0x00);
}

// Charge-current sense (TP4056 PROG pin, buffered -> CD74HC4051 -> ADC). Point the
// mux at `cell`, let it settle, average the SAR ADC, convert to mA, apply the
// per-bay calibration. Returns >= 0 mA (charge current). Blocking ~1 ms.
static void chargeSenseSelect(uint8_t cell) {
  mcp1_gpb = (mcp1_gpb & ~0x07) | (cell & 0x07);   // S0-2 = bay index
  mcpW(MCP1_ADDR, MCP_GPIOB, mcp1_gpb);
}

// Raw PROG-derived charge current (mA), NO offset/gain. Used by the calibration
// routines: charge-zero measures the offset from this, and the coulombic charge-
// gain cross-check integrates (raw - offset) directly.
float readChargeCurrentRaw(uint8_t cell) {
  if (cell > 7) return 0.0f;
  chargeSenseSelect(cell);
  delayMicroseconds(60);                            // mux + buffer settle
  uint32_t acc = 0;
  for (uint8_t k = 0; k < CHARGE_ADC_AVG; k++) acc += analogReadMilliVolts(CHARGE_ADC_PIN);
  float vprog_mV = (float)acc / CHARGE_ADC_AVG;
  return 1200.0f * vprog_mV / R_PROG_OHMS;          // I_mA = 1200 * Vprog(mV) / Rprog
}

// NOTE: there is deliberately no calibrated readChargeCurrent() wrapper. The
// only consumer (the scheduler's PH_CHARGE poll) needs the raw and calibrated
// values from ONE PROG read, so it applies (raw - offset) * gain inline. A
// wrapper here would be a second copy of that formula, free to drift.

// ---------------------------------------------------------------------------
// Public measurement / control primitives (legacy names)
// ---------------------------------------------------------------------------

bool senseInit(uint8_t /*cell*/) { return true; }   // MCP3428 needs no persistent config

// Cell voltage + discharge current for `cell`. Current = (Vcell - Vshunt)/SHUNT_OHMS,
// then the per-channel calibration is applied. bus_V is the cell terminal voltage.
// MCP3428 channel mapping per bay-pair chip (channels are 1..4 in the datasheet):
//   even cell (bay 1, 3, 5, 7):  CH1 = cell V (divider), CH2 = shunt V
//   odd  cell (bay 2, 4, 6, 8):  CH4 = cell V (divider), CH3 = shunt V
// Odd-cell channels are swapped relative to what you'd expect because of the
// PCB routing choice: cell V lands on pin 13 (CH4+) and shunt V on pin 11 (CH3+).
// Cell V is divided 10k/6.8k on the schematic; multiply by CELL_V_DIVIDER_INV
// to recover true cell voltage. Shunt V is NOT divided.
//
// ⚠ THE SHUNT CHANNEL IS ONLY MEANINGFUL WHILE THE LOAD IS ON.
// The 3.0 R load doubles as the shunt, and the sensed node sits between it and
// the discharge MOSFET. With the load ON the node is a few tens of mV -- a real
// measurement. With the load OFF no current flows, so there is no drop across
// the load and the node is simply pulled up to the cell's own voltage: it
// carries no current information at all, whatever the ADC reports.
//
// So when the load is commanded off we return exactly zero rather than deriving
// a number from that node. Zero is the physically correct answer: the load is
// open, so the discharge current IS zero. Charge current does not flow through
// this path -- it is read separately from the TP4056 PROG pin -- so a charging
// cell correctly reports zero discharge current here, which is what the
// scheduler already assumed.
//
// HISTORY, because the wrong explanation was believed for a while: this clamp
// was added when the off-state readings were ~500-600 mA of phantom current,
// which was misdiagnosed as the ADC clipping at its +/-2.048 V FSR. It was
// actually the undocumented 10k/10k shunt divider (see SHUNT_V_DIVIDER_INV
// above) being ignored, so the subtraction used half the node voltage. With the
// divider now applied the off-state reading computes to within a few mA of zero
// on its own, and this clamp is belt-and-braces rather than a workaround --
// worth keeping, since it makes the zero exact instead of merely close, and it
// costs one comparison.
bool senseRead(uint8_t cell, float &current_mA, float &bus_V) {
  if (cell > 7) return false;
  uint8_t addr    = MCP3428_ADDR_BASE + (cell >> 1);
  uint8_t chCell  = (cell & 1) ? 4 : 1;
  uint8_t chShunt = (cell & 1) ? 3 : 2;
  float vc_adc = mcp3428ReadVolts(addr, chCell);
  if (isnan(vc_adc)) return false;
  float vCell  = vc_adc * CELL_V_DIVIDER_INV;      // undo 10k/6.8k divider
  bus_V        = vCell;

  if (!dischargeIsOn(cell)) {
    // Load open -> no discharge current by construction. Optionally read the
    // shunt anyway so the sense path stays observable: a genuinely stuck load,
    // or a scaling error, is still visible in the log.
    //
    // Behind its own DBG_SENSE flag and rate-limited per bay: this condition is
    // true for every idle bay on every pass, so it floods instantly if it rides
    // on DBG_TELEMETRY. The ratio is printed because that is the diagnostic --
    // a shunt node sitting at a clean FRACTION of cell voltage points at divider
    // scaling, while an arbitrary value points at a real fault.
    if (g_debugFlags & DBG_SENSE) {
      static uint32_t lastSenseDbg[8] = {0};
      uint32_t nowMs = millis();
      // Only meaningful with a cell fitted. With the bay EMPTY the cell and shunt
      // nodes float independently, so the ratio is noise -- and noise that looks
      // exactly like a divider fault. Seen in practice: an empty bay reported
      // "shunt 1.258 V / cell 0.744 V, ratio 1.691", putting the shunt node 2.4 V
      // ABOVE the cell node, which cannot happen with a cell in the holder.
      if (cells[cell].present && nowMs - lastSenseDbg[cell] >= DBG_SENSE_MS) {
        float vs_off = mcp3428ReadVolts(addr, chShunt);
        if (!isnan(vs_off)) {
          // Ratio is against the RAW ADC reading, because that is the number that
          // diagnoses divider scaling: with the load open both nodes sit at cell
          // voltage, so the raw shunt reading is that voltage divided once more.
          // A bay reading otherwise has the wrong divider fitted.
          //
          // The expected value is DERIVED, not written in. It was hard-coded as
          // "~0.50" for the original 10k/10k shunt divider and went silently stale
          // when the boards were reworked to 10k/6.8k -- the hint then pointed at
          // the wrong number, which is worse than no hint at all.
          const float expectRatio = 1.0f / SHUNT_V_DIVIDER_INV;
          float ratio   = (vCell > 0.05f) ? (vs_off / vCell) : 0.0f;
          float implied = ((vCell - vs_off * SHUNT_V_DIVIDER_INV) / SHUNT_OHMS) * 1000.0f;
          if (implied > 100.0f || implied < -100.0f) {
            lastSenseDbg[cell] = nowMs;
            DBG(DBG_SENSE, "[sense] cell %u: load off, shunt %.3f V / cell %.3f V "
                           "(raw ratio %.3f, expect ~%.3f) implies %.0f mA after "
                           "divider correction -- reported as 0\n",
                           cell + 1, vs_off, vCell, ratio, expectRatio, implied);
          }
        }
      }
    }
    current_mA = 0.0f;
    return true;
  }

  float vs_adc = mcp3428ReadVolts(addr, chShunt);
  if (isnan(vs_adc)) return false;
  float vShunt = vs_adc * SHUNT_V_DIVIDER_INV;      // undo the 10k/10k shunt divider
  float raw_mA = ((vCell - vShunt) / SHUNT_OHMS) * 1000.0f;
  current_mA = (raw_mA - current_offset_mA[cell]) * current_gain[cell];

  // Load-ON counterpart of the probe above, and the one that actually diagnoses
  // a discharge. The RAW ADC ratio is the discriminator, because it separates
  // the two ways a discharge can read as zero current:
  //
  //   ratio ~0.50  the node is sitting at half cell voltage, which is the
  //                LOAD-OPEN signature -- DIS_EN is set but the MOSFET is not
  //                conducting, so the fault is in the switch or its gate drive
  //   ratio ~0.00  the node is pulled down, so the FET IS conducting and current
  //                really is flowing -- if senseRead still reports ~0 mA the
  //                fault is in the scaling or the calibration, not the hardware
  //
  // Rate-limited per bay like the load-off probe: this runs on every senseRead
  // of every discharging bay, which is several times a second across 8 bays.
  if (g_debugFlags & DBG_SENSE) {
    static uint32_t lastOnDbg[8] = {0};
    uint32_t nowMs = millis();
    if (nowMs - lastOnDbg[cell] >= DBG_SENSE_MS) {
      lastOnDbg[cell] = nowMs;
      DBG(DBG_SENSE, "[sense] cell %u: LOAD ON, shunt %.3f V / cell %.3f V "
                     "(raw ratio %.3f, expect ~0.00) -> raw %.0f mA, reported %.0f mA\n",
                     cell + 1, vs_adc, vCell,
                     (vCell > 0.05f) ? (vs_adc / vCell) : 0.0f, raw_mA, current_mA);
    }
  }
  return true;
}

// Binary discharge: any positive amps turns the fixed 3.0 R load ON via DIS_EN;
// 0 turns it off. The actual current is Vcell/3.0 and is read back by senseRead.
// The commanded state is cached because senseRead needs it: the shunt channel is
// only meaningful while the load is on (see the warning above senseRead).
static bool dischargeOn[8] = {false};

bool dischargeIsOn(uint8_t cell) {
  return (cell < 8) ? dischargeOn[cell] : false;
}

void setDischargeCurrent(uint8_t cell, float amps) {
  if (cell > 7) return;
  dischargeOn[cell] = (amps > 0.0f);
  mcpDischargeEnable(cell, amps > 0.0f);
}

#endif // !SIM_MODE

// ===========================================================================
// Hardware-independent algorithms (compiled in BOTH sim and real builds).
// They call the primitives above, which are either real (this file) or the
// simulated stand-ins in battery_analyzer_sim.cpp.
// ===========================================================================

// Blocking single-cell capacity test — coulomb counting on the MEASURED current
// until the cell reaches cutoff. Correct regardless of the resistive current
// profile, since it integrates what it measures.
float runCapacityTest(uint8_t cell) {
  senseInit(cell);
  setDischargeCurrent(cell, DISCHARGE_CURRENT_A);   // load ON

  float capacity_mAh = 0.0f;
  uint32_t lastSample = millis();
  while (true) {
    float i_mA, v_bus;
    if (!senseRead(cell, i_mA, v_bus)) {
      delay(SAMPLE_PERIOD_MS); lastSample = millis(); continue;
    }
    uint32_t now = millis();
    float dt_ms = (float)(now - lastSample);
    lastSample = now;
    capacity_mAh += fabsf(i_mA) * (dt_ms / 3600000.0f);
    if (v_bus <= CUTOFF_VOLTAGE_V) break;
    delay(SAMPLE_PERIOD_MS);
  }
  setDischargeCurrent(cell, 0.0f);                  // load OFF
  return capacity_mAh;
}

// Average N reads at the current operating point to cut noise.
static bool readAveraged(uint8_t cell, uint8_t n, float &i_mA, float &v_V) {
  float si = 0, sv = 0;
  uint8_t got = 0;
  for (uint8_t k = 0; k < n; k++) {
    float i, v;
    if (senseRead(cell, i, v)) { si += i; sv += v; got++; }
    delay(5);
  }
  if (got == 0) return false;
  i_mA = si / got;
  v_V  = sv / got;
  return true;
}

// Two-point DC internal resistance. On this board i_low_A is 0 (load off, OCV)
// and i_high_A is any >0 (load on). R is computed from the MEASURED current and
// voltage at each point, so it works out to the rest->load step:
//   R = (Vocv - Vloaded) / Iloaded.
float measureDCIR(uint8_t cell, float i_low_A, float i_high_A, uint32_t settle_ms) {
  senseInit(cell);

  setDischargeCurrent(cell, i_low_A);        // baseline (rest when i_low_A == 0)
  delay(settle_ms);
  float i1_mA, v1_V;
  if (!readAveraged(cell, DCIR_AVG_READS, i1_mA, v1_V)) {
    setDischargeCurrent(cell, 0.0f); return -1.0f;
  }

  setDischargeCurrent(cell, i_high_A);       // load on (the pulse)
  delay(settle_ms);
  float i2_mA, v2_V;
  if (!readAveraged(cell, DCIR_AVG_READS, i2_mA, v2_V)) {
    setDischargeCurrent(cell, 0.0f); return -1.0f;
  }

  setDischargeCurrent(cell, 0.0f);           // end pulse immediately

  float dI_A = (i2_mA - i1_mA) / 1000.0f;
  float dV_V = v1_V - v2_V;
  DBG(DBG_DCIR, "[DCIR] cell %u: i1=%.1f mA v1=%.3f V | i2=%.1f mA v2=%.3f V | dI=%.3f A dV=%.3f V\n",
                cell + 1, i1_mA, v1_V, i2_mA, v2_V, dI_A, dV_V);
  if (dI_A < 0.05f) return -1.0f;            // insufficient current step
  return (dV_V / dI_A) * 1000.0f;            // milliohms
}

// Bring up both I2C buses and the expanders. Call FIRST in setup(). The buses are
// brought up in both builds (the OLED lives on Wire1 even under SIM_MODE); only the
// MCP23017 configuration is real-hardware-only.
void coreInit() {
  // Use setPins() + begin() explicitly. The begin(sda, scl) overload has an
  // edge case on the ESP32 Arduino core where the pin assignment doesn't
  // always take effect, leaving Wire1 non-functional (bus never leaves idle,
  // scans return zero devices). Verified on this hardware.
  Wire.setPins(I2C0_SDA, I2C0_SCL);   Wire.begin();    Wire.setClock(400000);    // MCP3428 sense bus
  Wire1.setPins(I2C1_SDA, I2C1_SCL);  Wire1.begin();   Wire1.setClock(400000);   // MCP23017 + display bus
#if !SIM_MODE
  mcpInit();                                                   // expanders up, all loads/chargers off
  analogSetPinAttenuation(CHARGE_ADC_PIN, ADC_6db);           // ~0-1.75 V range for V_PROG (<=1.0 V)
#endif
}