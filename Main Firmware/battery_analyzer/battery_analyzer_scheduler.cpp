/*
 * 8-Cell Li-Ion Battery Analyzer — Scheduler / Test State Machine
 * ---------------------------------------------------------------
 * Non-blocking coordination layer. Each cell runs an independent state
 * machine advanced incrementally by analyzerTick(), so all 8 cells can test
 * concurrently while the encoder and OLED stay responsive.
 *
 * Integration accuracy notes:
 *   - Coulomb counting uses the MEASURED elapsed time per cell, so the
 *     round-robin service cadence does not affect the mAh result.
 *   - The MCP3428s sit directly on the bus at 0x68-0x6B; there is no I2C mux,
 *     so bay sensing, the MCP23017 expanders and the OLED all share one trunk
 *     bus and are reachable at any time. Servicing and display never collide.
 *
 * This file owns cells[] and provides the real setup()/loop(). When wiring the
 * project together, disable the example setup()/loop() in the core file and
 * the DISPLAY_STANDALONE_DEMO block in the display file.
 */

#include <Arduino.h>
#include <Wire.h>
#include <string.h>
#include <math.h>
#include <time.h>     // time() for STANDALONE result timestamps
#include "esp_task_wdt.h"
#include "battery_analyzer.h"

// Owned here; declared extern in the shared header.
CellData cells[8] = {};

// --- Test parameters (defaults; per-cell values can be set by a barcode scan) ---
static const float    CAP_DISCHARGE_A = 1.23f;   // nominal capacity-test current: 3.0 Ω load @ 3.7 V nominal cell
static const float    CAP_CUTOFF_V    = 3.0f;    // default discharge cutoff
// Capacity grading: after a capacity discharge, a cell whose measured capacity
// is below this fraction of its rated capacity is flagged "Low Amp Hours".
static const float    LOW_CAP_FRACTION = 0.80f;  // < 80% of rated -> degraded
// Open-circuit guard during discharge: if load is commanded but no current
// flows while terminal voltage is still healthy, the cell/contact is open.
static const uint32_t NO_CURRENT_WIN_MS = 2000;  // settle time before judging
static const float    NO_CURRENT_MIN_MA = 50.0f; // below this = "no current"
static const float    NO_CURRENT_V_MARGIN = 0.10f; // V must exceed cutoff by this
// DCIR_I_LOW_A / DCIR_I_HIGH_A / DCIR_SETTLE_MS now live in battery_analyzer.h
// (shared with measureDCIR in the core so the two paths can never drift).
static const uint32_t CHARGE_POLL_MS  = 1000;    // TP4056 CHRG status poll cadence
#if SIM_MODE
static const uint32_t REST_MS         = 15000;   // short rest for fast simulation cycles
#else
static const uint32_t REST_MS         = 300000;  // charge->discharge settle (5 min, tunable)
#endif

// Self-discharge test: full charge -> settle (let surface charge relax) -> record
// OCV_start -> open-circuit rest -> record OCV_end -> dV / mV-per-day. Times are
// powered-elapsed: off-time during a reboot is not counted, and the dV is measured
// between the two actual OCV readings. SIM_MODE shortens them for quick exercise.
#if SIM_MODE
static const uint32_t SD_SETTLE_MS    = 10000;     // 10 s settle (sim)
static const uint32_t SD_REST_MS      = 60000;     // 60 s rest (sim)
#else
static const uint32_t SD_SETTLE_MS    = 3600000UL;  // 1 h post-charge relaxation
static const uint32_t SD_REST_MS      = 86400000UL; // 24 h open-circuit rest
#endif
// When a self-discharge rest finishes, bring the cell back down to storage SoC so
// it isn't left parked at full charge. Set to 0 to leave it at full.
#define SD_RETURN_TO_STORAGE 1

// Sanity bounds for parameters arriving from the dashboard. Discharge is a fixed
// resistive load (binary on/off) and charge is the TP4056's fixed PROG current, so
// neither current is settable -- the current windows from the earlier settable-
// current revision are gone. Only the discharge cutoff voltage is bounded, to avoid
// over-discharging a cell. MIN_DISCHARGE_A is kept solely as the "was a discharge
// actually commanded" gate for open-circuit detection, not as an accept/reject limit.
static const float    MIN_DISCHARGE_A = 0.1f;
static const float    MIN_CUTOFF_V    = 2.7f;    // don't terminate discharge below a safe floor
static const float    MAX_CUTOFF_V    = 3.6f;

// Cell-presence detection thresholds (bus voltage at the slot).
static const float    PRESENT_V       = 2.5f;    // above this, a cell is present
static const float    ABSENT_V        = 1.0f;    // below this, the slot is vacant
static const uint32_t PRES_DEBOUNCE_MS = 750;    // must hold to commit a change

// Per-cell test parameters (filled from a barcode lookup, else defaults).
// Charge target-voltage bounds. Charge current is the TP4056's fixed PROG current
// (not settable), so it isn't validated.
static const float    MIN_CHARGE_V    = 3.40f;
static const float    MAX_CHARGE_V    = 4.20f;   // hard ceiling for any cell
// Closing charge of a full cycle. Cells come off the rig ready to STORE, not at
// 4.2 V -- a cell left full ages noticeably faster than one part-charged.
//
// ⚠ THIS IS A LOADED-TERMINAL TARGET, NOT A RESTING OCV.
// PH_CHARGE stops a sub-float charge when the measured terminal voltage reaches
// the target, and during charge that reads ABOVE the cell's true OCV by roughly
// I x R_internal. At the TP4056's ~1 A and the ~60-80 mOhm this rig measures
// (cell + holder), that is 60-80 mV, with no CV taper to soften it because the
// module is still in constant-current down here. The cell then relaxes DOWN when
// charging stops.
//
// So the number below is chosen ~60 mV high to land where it is meant to:
//   target 4.00 V loaded  ->  rests ~3.93-3.95 V  ->  ~72-77% SoC
// Adjust if your cells' internal resistance is very different; the resting
// voltage is what matters, and it is what the tile shows once the cell settles.
//
// Rough 18650 OCV/SoC reference: 4.20=100%  4.08=90%  4.00=80%  3.95=75%
//                                3.87=60%   3.82=50%  3.75=40%
static const float    CYCLE_END_CHARGE_V = 4.04f;

// Closing-charge VERIFY. After the closing charge ends, the cell sits open
// circuit for CLOSE_VERIFY_MS and is then re-read; if its rested voltage is
// below CLOSE_VERIFY_MIN_V the charge did not stick and the cycle is flagged.
//
// WHY THIS EXISTS. The charge terminates on the LOADED terminal voltage, which
// sits I x R above the cell's true OCV. For a healthy cell that gap is 60-80 mV
// and CYCLE_END_CHARGE_V lands where intended. For a cell with badly elevated
// resistance the gap can be volts: the terminal reaches 4.00 V almost entirely
// as I x R drop, the charger stops, and the cell collapses straight back.
// Observed on real hardware -- a bay charged for 136 minutes, terminated at
// exactly 4.000 V, and rested at 3.03 V. The rig reported "cycle complete".
//
// 3.80 V allows a generous 200 mV of settle below the ~3.94 V a healthy cell
// rests at, so ordinary IR spread never trips it; the failure mode this catches
// misses by a volt or more, not by millivolts.
//
// 60 s is enough for the surface charge to dissipate. A failing cell collapses
// in seconds; waiting longer would only delay the result.
static const uint32_t CLOSE_VERIFY_MS    = 60000;

// How far below its target a charge may end before it counts as TRUNCATED.
// A genuine TP4056 termination lands within a few tens of millivolts of 4.2 V
// and the voltage fallback needs 4.10 V, so 0.30 V (a 3.90 V threshold on a
// full charge) cannot be reached by a real termination and cannot be missed by
// a truncated one: bay 8's ended at 3.253 V, nearly a full volt short.
static const float OPEN_CHARGE_TRUNC_V = 0.30f;
static const float    CLOSE_VERIFY_MIN_V = 3.80f;

static const float    STORAGE_CHARGE_V = 3.856f; // Li-ion storage SoC (~55-60%). The TP4056 can't
                                                 // regulate to this (it always floats at 4.2 V), so
                                                 // PH_CHARGE stops early when the cell reaches it.
static const float    TP4056_FLOAT_V  = 4.20f;   // the module's fixed CV; charge targets below
                                                 // this (storage) are enforced by firmware cutoff
static const uint32_t CHARGE_TIMEOUT_MS = 21600000UL;  // 6 h stuck-charge guard (the TP4056's own
                                                       // safety timer isn't readable over the wire)

struct CellParams {
  float dischargeA;
  float cutoffV;
  float capacity_mAh;
  float chargeV;
  float chargeA;
  bool  valid;          // discharge parameters valid
  bool  chargeValid;    // charge parameters valid (enables the charge phase)
};
static CellParams params[8];

static void persistCell(uint8_t n);   // forward declaration (defined below)

// Store dashboard-supplied parameters for a cell. The cell type's rated charge and
// discharge RATES are not linked: discharge is a fixed resistive load and charge is
// the TP4056's fixed PROG current, so those rates drive nothing. Only the discharge
// cutoff, rated capacity (for grading), and charge target voltage are applied; the
// apply fails only if the cutoff is out of range.
bool applyCellParams(uint8_t n, float cutoffV, float capacityMah, float chargeV) {
  if (n > 7) return false;
  if (cutoffV < MIN_CUTOFF_V || cutoffV > MAX_CUTOFF_V) return false;
  params[n].dischargeA   = CAP_DISCHARGE_A;   // fixed resistive-load nominal (display / open-circuit gate)
  params[n].cutoffV      = cutoffV;
  params[n].capacity_mAh = capacityMah;
  params[n].chargeV      = chargeV;
  params[n].chargeA      = 0.0f;              // TP4056 fixed PROG current; rate not linked
  params[n].chargeValid  = (chargeV >= MIN_CHARGE_V && chargeV <= MAX_CHARGE_V);
  params[n].valid        = true;
  cells[n].awaitScan     = false;            // now configured
  persistCell(n);                            // remember this cell across reboots
  return true;
}

// --- Per-cell control (internal, not shown on the display) ---
// APPEND ONLY. A stored CellPersist holds a raw CellPhase value, so inserting an
// entry anywhere but the end shifts every later value and a resuming cell would
// come back in the wrong phase. See the header comment in battery_analyzer_nvs.cpp.
enum CellPhase {
  PH_IDLE, PH_CHARGE, PH_REST, PH_CAP_DISCHARGE, PH_DCIR_LOW, PH_DCIR_HIGH, PH_DONE,
  PH_SD_SETTLE, PH_SD_REST,
  PH_CLOSING_CHARGE,         // closing recharge of a full cycle -> the cell's full
                             // charge voltage. Renamed from PH_STORAGE_CHARGE when
                             // the target changed from storage SoC to full.
  PH_CLOSE_VERIFY            // open-circuit settle AFTER the closing charge, to
                             // confirm the cell actually held it. Appended last,
                             // per the rule in battery_analyzer_nvs.cpp: every
                             // existing code keeps its value. PERSIST_VERSION is
                             // still bumped, because the ENUM changed.
};

struct CellCtrl {
  CellPhase phase;
  uint32_t  phaseStart;     // millis() when the current phase began
  uint32_t  startMillis;    // millis() when the whole test started
  uint32_t  lastSample;     // for coulomb-count dt
  uint32_t  lastEnergyMs;   // for energy (Wh) integration dt
  uint32_t  presCandSince;  // debounce timer for a pending presence change
  float     dcir_i1_mA;     // captured low-point current
  float     dcir_v1_V;      // captured low-point voltage
  float     chargeTargetV;  // CV target of the in-flight charge (full vs storage)
  float     closeEndV;      // terminal voltage when the closing charge ended.
                            // Lets PH_CLOSE_VERIFY tell a TRUNCATED charge (ended
                            // short of target) from a cell that reached target and
                            // then sagged. RAM only -- not in CellPersist, so a
                            // reboot mid-verify loses it and the phase falls back
                            // to the plain rested-voltage test. Acceptable: the
                            // verify is 60 s and adding a field would bump
                            // PERSIST_VERSION again.
  bool      cycle;          // running a full charge->rest->discharge cycle
  bool      selfDischarge;  // running a self-discharge test (charge->settle->rest)
  bool      recharge;       // this PH_CHARGE is a RETURN-TO-STORAGE after a
                            // discharge, not the charge that opens a cycle.
                            // Reported as CycleState 6 ("recharge") instead of 2
                            // so the dashboard tile distinguishes the two; the
                            // history row is identical either way (both insert
                            // into tblbatterycharge). Cleared whenever a charge
                            // starts for any other reason.
  float     sdStartV;       // OCV captured at the start of the open-circuit rest
  uint32_t  sdElapsedMs;    // reboot-safe powered elapsed within the current SD phase
};
static CellCtrl ctrl[8];

// ---------------------------------------------------------------------------
// Persistence (NVS) state
// ---------------------------------------------------------------------------
static const uint32_t PERSIST_INTERVAL_MS = 30000;  // periodic progress save
static const uint32_t PENDING_GRACE_MS    = 20000;  // drop pending if slot stays empty

static CellPersist pendingRestore[8];   // records loaded at boot, awaiting a cell
static bool        hasPending[8]   = {false};
static uint32_t    lastPersist[8]  = {0};
// What persistCell() last wrote, so a NEW terminal state can be detected and saved
// wherever it came from. See "Save on reaching a terminal state" in serviceCell().
static uint8_t     savedState[8]   = {0xFF,0xFF,0xFF,0xFF,0xFF,0xFF,0xFF,0xFF};
static uint8_t     savedFault[8]   = {0};
static uint32_t    bootMs          = 0;
static volatile uint8_t cmdReq[8]  = {0}; // 0=none 1=resume 2=cancel 3=restart 4=reset
                                          // 5=capacity 6=DCIR 7=charge 8=stop
                                          // 9=characterize-holder 10=storage 11=self-discharge
                                          // 12=characterize-charge-gain (cross-core)
// Charge-gain calibration state (RAM-only, so a reboot mid-cal simply abandons it).
// The cross-check needs charge and discharge to span the same empty<->full window,
// so an armed cal first conditions the cell (discharge to cutoff, chargeGainPre),
// then runs the measured charge->discharge cycle (chargeGainArm) while the charge
// phase integrates rawChargeMah = offset-corrected PROG charge, empty->full.
static bool  chargeGainPre[8] = {false};  // running the conditioning discharge
static bool  chargeGainArm[8] = {false};  // running the measured cycle (accumulate + compute)
static float rawChargeMah[8]  = {0};      // offset-corrected PROG charge integral (mAh)
#if SIM_MODE
static volatile uint8_t debugFaultReq[8] = {0}; // sim-only: dashboard debug-panel fault
                                                // injection; payload is the fault code,
                                                // queued on core 0, applied on core 1
#endif
static InsertSnap snap[8];                // pending history inserts for telemetry

static bool phaseActive(CellPhase p) {
  return p != PH_IDLE && p != PH_DONE;
}

// ---- OTA safety interlock -------------------------------------------------
// Reports whether it is safe to reboot into a firmware update, and if not,
// which bays object. Writes a human-readable summary into `reason`.
//
// Blocked, current is flowing or a measurement is mid-flight -- a reboot here
// leaves the hardware in an undefined state or corrupts the reading:
//   PH_CHARGE, PH_CAP_DISCHARGE, PH_DCIR_LOW, PH_DCIR_HIGH
// Blocked, no current flows but the elapsed timer is only held in RAM, so a
// reboot silently invalidates the result:
//   PH_REST, PH_SD_SETTLE, PH_SD_REST
// Allowed: PH_IDLE and PH_DONE.
//
// Returns the number of blocking bays (0 = safe to proceed).
uint8_t otaBlockingBays(char* reason, size_t reasonLen) {
  uint8_t count = 0;
  size_t  used  = 0;
  if (reason && reasonLen) reason[0] = 0;

  for (uint8_t n = 0; n < 8; n++) {
    const char* why = nullptr;
    switch (ctrl[n].phase) {
      case PH_CHARGE:         why = "charging";        break;
      case PH_CLOSING_CHARGE: why = "recharging after discharge"; break;
      case PH_CLOSE_VERIFY:   why = "verifying the charge held"; break;
      case PH_CAP_DISCHARGE:  why = "discharging";     break;
      case PH_DCIR_LOW:
      case PH_DCIR_HIGH:      why = "DCIR measuring";  break;
      case PH_REST:           why = "resting";         break;
      case PH_SD_SETTLE:
      case PH_SD_REST:        why = "self-discharge";  break;
      default:                why = nullptr;           break;
    }
    if (!why) continue;
    count++;
    if (reason && used + 24 < reasonLen) {
      used += snprintf(reason + used, reasonLen - used,
                       "%sB%u (%s)", used ? ", " : "", n + 1, why);
    }
  }
  return count;
}

// Capture a completed phase for the dashboard's permanent-history insert.
// cs = 2 (charge), 5 (discharge) or 6 (return-to-storage recharge; stored in the
// same table as 2). Uses the phase's own duration
// (now - phaseStart), so call BEFORE repurposing phaseStart for the next phase.
static void markInsert(uint8_t n, uint8_t cs) {
  snap[n].cs         = cs;
  snap[n].elapsedSec = (millis() - ctrl[n].phaseStart) / 1000UL;
  snap[n].initV      = cells[n].initialVoltage_V;
  snap[n].initT      = cells[n].initialTemp_C;
  snap[n].peakT      = cells[n].peakTemp_C;
  snap[n].finalV     = cells[n].voltage_V;
  snap[n].finalT     = cells[n].temperature_C;
  snap[n].milliohms  = cells[n].dcir_mOhm;
  snap[n].dcirTempC  = cells[n].dcirTemp_C;
  snap[n].capacity   = cells[n].capacity_mAh;
  snap[n].dischargeA = params[n].valid ? params[n].dischargeA : CAP_DISCHARGE_A;
  snap[n].energyChargeWh    = cells[n].energyChargeWh;
  snap[n].energyDischargeWh = cells[n].energyDischargeWh;

#if STANDALONE
  // No telemetry task will ever drain snap[], so record the completed phase to
  // the local NVS history instead. This is deliberately the SAME hook a
  // dashboard build uses to queue its history row: both builds therefore record
  // the same events at the same instants, and a phase that was abandoned rather
  // than completed is recorded by neither.
  //
  // snap[] is still filled above even in this build. It costs a few hundred
  // bytes of RAM and keeps one code path for composing a result, rather than
  // two that can drift.
  {
    CellResult r;
    memset(&r, 0, sizeof(r));
    time_t nowSec = time(nullptr);
    // Same synced test the console's log timestamps use: below this the clock
    // has not been set by SNTP, so uptime is the only honest reading.
    r.epochValid = (nowSec > 1600000000);
    r.uptimeSec  = r.epochValid ? (uint32_t)nowSec : (uint32_t)(millis() / 1000UL);
    r.kind       = cs;
    r.faultCode  = cells[n].faultCode;
    r.elapsedSec = snap[n].elapsedSec;
    r.capacity_mAh = snap[n].capacity;
    r.dcir_mOhm    = snap[n].milliohms;
    r.initV        = snap[n].initV;
    r.finalV       = snap[n].finalV;
    r.peakT        = snap[n].peakT;
    r.energyChargeWh    = snap[n].energyChargeWh;
    r.energyDischargeWh = snap[n].energyDischargeWh;
    resultsPush(n, &r);
  }
#endif
}

// Compose and write this slot's persistent record from current state.
static void persistCell(uint8_t n) {
  CellPersist r;
  memset(&r, 0, sizeof(r));
  strncpy(r.barcode, cells[n].barcode, sizeof(r.barcode) - 1);
  r.paramsValid      = params[n].valid;
  r.chargeValid      = params[n].chargeValid;
  r.dischargeA       = params[n].dischargeA;
  r.cutoffV          = params[n].cutoffV;
  r.ratedCap_mAh     = params[n].capacity_mAh;
  r.chargeV          = params[n].chargeV;
  r.chargeA          = params[n].chargeA;
  r.chargeTargetV    = ctrl[n].chargeTargetV;   // survive power loss so resume hits the same CV
  r.phase            = (uint8_t)ctrl[n].phase;
  r.cycle            = ctrl[n].cycle;
  r.measured_mAh     = cells[n].capacity_mAh;
  r.energyChargeWh    = cells[n].energyChargeWh;
  r.energyDischargeWh = cells[n].energyDischargeWh;
  r.elapsedMs        = cells[n].elapsedMs;
  r.initialVoltage_V = cells[n].initialVoltage_V;
  r.initialTemp_C    = cells[n].initialTemp_C;
  r.peakTemp_C       = cells[n].peakTemp_C;
  r.faultCode        = cells[n].faultCode;
  r.selfDischarge    = ctrl[n].selfDischarge;
  r.sdStartV         = ctrl[n].sdStartV;
  r.sdElapsedMs      = ctrl[n].sdElapsedMs;   // reboot-safe SD phase timer
  r.state            = (uint8_t)cells[n].state;
  r.dcir_mOhm        = cells[n].dcir_mOhm;
  nvsStore(n, &r);
  lastPersist[n]     = millis();
  savedState[n]      = (uint8_t)cells[n].state;
  savedFault[n]      = cells[n].faultCode;
}

// ---------------------------------------------------------------------------
// Test commands
// ---------------------------------------------------------------------------
// Snapshot the cell's starting condition and reset per-cycle tracking.
// voltage_V/temperature_C hold the most recent sampled values from the tick.
static void captureStart(uint8_t n) {
  cells[n].initialVoltage_V = cells[n].voltage_V;
  cells[n].initialTemp_C    = cells[n].temperature_C;
  cells[n].peakTemp_C       = cells[n].temperature_C;
  cells[n].faultCode        = FAULT_NOT_FAULTY;
  cells[n].energyChargeWh    = 0.0f;   // fresh Wh-in / Wh-out for this operation;
  cells[n].energyDischargeWh = 0.0f;   // in a full cycle the charge phase fills
  ctrl[n].lastEnergyMs       = millis(); // Wh-in, the discharge phase fills Wh-out
}

// After a capacity discharge, auto-flag a cell that came in under threshold.
// Only grades when the rated capacity is known (from the barcode lookup); an
// unscanned/default test leaves the verdict at "Not Faulty". Does not change
// the cell's DONE state — the test completed; this is the grading conclusion.
static void gradeCapacity(uint8_t n) {
  if (!params[n].valid || params[n].capacity_mAh <= 0.0f) return;
  float frac = cells[n].capacity_mAh / params[n].capacity_mAh;
  if (frac < LOW_CAP_FRACTION) {
    cells[n].faultCode = FAULT_LOW_CAPACITY;     // "Low Amp Hours" (dashboard 5)
    consolePrintf("[grade] cell %u: %.0f / %.0f mAh (%.0f%%) -> Low Amp Hours\n",
                  n + 1, cells[n].capacity_mAh, params[n].capacity_mAh, frac * 100.0f);
  }
}

void startCapacityTest(uint8_t n) {
  if (n > 7) return;
  chargeEnd(n);                       // mutual exclusion: never charge + discharge
  ctrl[n].cycle         = false;      // standalone discharge, not a full cycle
  senseInit(n);
  captureStart(n);
  cells[n].capacity_mAh = 0.0f;
  cells[n].elapsedMs    = 0;
  cells[n].state        = CELL_DISCHARGING;
  ctrl[n].startMillis   = millis();
  ctrl[n].lastSample    = millis();
  ctrl[n].phaseStart    = millis();
  ctrl[n].phase         = PH_CAP_DISCHARGE;
  float amps = params[n].valid ? params[n].dischargeA : CAP_DISCHARGE_A;
  setDischargeCurrent(n, amps);
  persistCell(n);
}

void startDCIR(uint8_t n) {
  if (n > 7) return;
  chargeEnd(n);                       // mutual exclusion
  ctrl[n].cycle      = false;
  senseInit(n);
  captureStart(n);
  cells[n].elapsedMs = 0;
  cells[n].state     = CELL_TESTING;
  ctrl[n].startMillis= millis();
  ctrl[n].phaseStart = millis();
  ctrl[n].phase      = PH_DCIR_LOW;
  setDischargeCurrent(n, DCIR_I_LOW_A);
  persistCell(n);
}

// Shared charge-start logic used by the standalone charge command, the storage
// charge, and the full cycle. Caller sets ctrl[n].cycle first and passes the CV
// target (full vs storage). Returns true if charging began.
// isRecharge = true only for the return-to-storage charge that follows a
// completed discharge/self-discharge. Every other entry point leaves it false,
// so a charge is reported as CS=2 unless explicitly marked otherwise — a new
// caller cannot accidentally inherit "recharge".
static bool beginChargePhase(uint8_t n, float targetV, bool isRecharge = false) {
  if (!params[n].chargeValid) {       // no usable charge profile for this cell type
    displayMessage("No Charge Data", "Set type charge V/A", 4000);
    consolePrintf("[charge] cell %u: no valid charge profile\n", n + 1);
    return false;
  }
  setDischargeCurrent(n, 0.0f);       // mutual exclusion: load off before charging
  senseInit(n);
  captureStart(n);
  cells[n].elapsedMs  = 0;
  ctrl[n].startMillis = millis();
  ctrl[n].phaseStart  = millis();
  ctrl[n].recharge      = isRecharge;
  ctrl[n].chargeTargetV = targetV;    // remembered so a power-loss resume hits the same target
  if (chargeBegin(n, targetV, params[n].chargeA)) {
    cells[n].state = CELL_CHARGING;
    ctrl[n].phase  = PH_CHARGE;
    persistCell(n);                   // record the running test
    consolePrintf("[charge] cell %u: %.3fV %.2fA%s\n", n + 1,
                  targetV, params[n].chargeA,
                  isRecharge ? " (recharge to storage)" :
                  ctrl[n].cycle ? " (cycle)" : "");
    return true;
  }
  cells[n].state = CELL_FAULT;
  ctrl[n].phase  = PH_DONE;
  consolePrintf("[charge] cell %u: chargeBegin failed\n", n + 1);
  return false;
}

void startCharge(uint8_t n) {
  if (n > 7) return;
  ctrl[n].cycle = false;              // charge only, stop when full
  beginChargePhase(n, params[n].chargeV);
}

// Storage charge: bring a cell to the Li-ion storage SoC and stop, for cells that
// will sit before going into packs. Same path as a normal charge but targets
// STORAGE_CHARGE_V; since the TP4056 always floats at 4.2 V, PH_CHARGE enforces the
// lower target by watching cell voltage and cutting the charger off when it's
// reached. cycle stays false (no discharge follows).
void startStorageCharge(uint8_t n) {
  if (n > 7) return;
  ctrl[n].cycle = false;
  beginChargePhase(n, STORAGE_CHARGE_V);
}

// Self-discharge test: full charge -> 1 h settle (surface-charge relaxation) ->
// record OCV_start -> 24 h open-circuit rest -> record OCV_end -> dV / mV-per-day.
// Screens recycled cells for micro-shorts / leakage. Begins as a full charge
// flagged self-discharge; the charge-complete handler routes it into the settle
// phase instead of stopping. cycle stays false (no capacity discharge follows).
void startSelfDischarge(uint8_t n) {
  if (n > 7) return;
  if (!params[n].chargeValid) {       // needs a charge profile to reach full
    displayMessage("No Charge Data", "Set type charge V/A", 4000);
    consolePrintf("[selfdis] cell %u: no valid charge profile\n", n + 1);
    return;
  }
  ctrl[n].cycle            = false;
  ctrl[n].selfDischarge    = true;
  ctrl[n].sdStartV         = 0.0f;
  ctrl[n].sdElapsedMs      = 0;
  cells[n].sdResultPending = false;
  cells[n].sdStartV    = 0.0f; cells[n].sdEndV      = 0.0f;
  cells[n].sdDeltaMv   = 0.0f; cells[n].sdMvPerDay  = 0.0f;
  cells[n].sdRestHours = 0.0f;
  if (!beginChargePhase(n, params[n].chargeV)) ctrl[n].selfDischarge = false;
}

// Full cycle: charge to full -> rest (settle) -> discharge to cutoff (capacity).
void startCycle(uint8_t n) {
  if (n > 7) return;
  if (!params[n].valid) {             // need discharge params for the second half
    displayMessage("No Cell Data", "Scan barcode first", 4000);
    consolePrintf("[cycle] cell %u: no discharge profile\n", n + 1);
    return;
  }
  ctrl[n].cycle = true;
  if (!beginChargePhase(n, params[n].chargeV)) ctrl[n].cycle = false;   // charge failed to start
}

// Abort whatever this cell is doing and return it to idle.
//
// ⚠ CALLERS MARKING A FAULT: this resets phase, state AND faultCode. To end up
// faulted rather than idle, set cells[n].state = CELL_FAULT and
// cells[n].faultCode AFTER calling this, in that order -- the values assigned
// here are deliberately the "nothing wrong, nothing running" ones.
//
// You do NOT also need to set ctrl[n].phase: cellTelemetryState() keys terminal
// states off cells[].state precisely so a caller that leaves the phase at
// PH_IDLE still reports correctly. That was previously required and easy to
// forget, and forgetting it silently reported a faulted bay as "awaiting
// barcode".
void stopCell(uint8_t n) {
  if (n > 7) return;
  setDischargeCurrent(n, 0.0f);
  chargeEnd(n);                       // ensure charger is off too
  ctrl[n].cycle  = false;            // abort any running cycle
  ctrl[n].selfDischarge = false;     // ...and any running self-discharge test
  ctrl[n].recharge      = false;     // ...and the return-to-storage marker
  chargeGainPre[n] = false;          // ...and any running charge-gain calibration
  chargeGainArm[n] = false;
  ctrl[n].phase  = PH_IDLE;
  cells[n].state = CELL_IDLE;
  cells[n].faultCode = FAULT_NOT_FAULTY;
  persistCell(n);                     // clear in-flight progress (keeps params)
}

// Resume an interrupted test from its persisted progress. Runs on core 1
// (encoder path, or the scheduler consuming a dashboard command) so all I2C
// stays on one core. Continues capacity integration from where it left off;
// the off-time gap is not counted (the load was disabled while powered down).
void resumeCell(uint8_t n) {
  if (n > 7 || cells[n].state != CELL_INTERRUPTED || !hasPending[n]) return;
  CellPersist* r = &pendingRestore[n];
  uint32_t now = millis();

  cells[n].capacity_mAh    = r->measured_mAh;
  cells[n].energyChargeWh    = r->energyChargeWh;
  cells[n].energyDischargeWh = r->energyDischargeWh;
  cells[n].initialVoltage_V= r->initialVoltage_V;
  cells[n].initialTemp_C   = r->initialTemp_C;
  cells[n].peakTemp_C      = r->peakTemp_C;
  cells[n].faultCode       = r->faultCode;
  cells[n].elapsedMs       = r->elapsedMs;
  ctrl[n].cycle            = r->cycle;
  ctrl[n].selfDischarge    = r->selfDischarge;
  // `recharge` is deliberately NOT in CellPersist. It only selects the label the
  // dashboard shows for an in-flight charge (CS 6 "recharge" vs CS 2 "charge");
  // the hardware action and the history row are identical either way. Adding a
  // field to CellPersist changes sizeof, which is folded into PERSIST_MAGIC and
  // therefore invalidates every stored record — every cell mid-test at update
  // time would come back idle. Not worth it for a tile label. Consequence: a
  // reboot during a return-to-storage charge resumes it reported as CS 2.
  ctrl[n].recharge         = false;
  ctrl[n].sdStartV         = r->sdStartV;
  ctrl[n].sdElapsedMs      = r->sdElapsedMs;   // continue the SD timer where it left off
  ctrl[n].startMillis      = now - r->elapsedMs;   // keep total run time continuous
  ctrl[n].lastSample       = now;                  // don't integrate the off-time gap
  ctrl[n].lastEnergyMs     = now;                  // (same, for the Wh integrator)
  ctrl[n].phaseStart       = now;                  // restart this phase's settle window

  CellPhase ph = (CellPhase)r->phase;
  switch (ph) {
    case PH_CLOSE_VERIFY:
      // Nothing to restart: the cell is open circuit by definition. Re-time the
      // settle from now rather than trusting a phaseStart written before the
      // reboot -- millis() restarted, so the stored value is meaningless.
      setDischargeCurrent(n, 0.0f);
      ctrl[n].phase      = PH_CLOSE_VERIFY;
      ctrl[n].phaseStart = millis();
      cells[n].state     = CELL_TESTING;
      // closeEndV is RAM-only and did not survive the reboot. Seed it to the
      // target so the truncation test cannot fire on a value we never measured --
      // ctrl[] zero-initialises, and 0.0 would report EVERY resumed verify as a
      // truncated charge. The plain rested-voltage test still applies.
      ctrl[n].closeEndV  = CYCLE_END_CHARGE_V;
      break;

    case PH_CHARGE:
    case PH_CLOSING_CHARGE: {
      setDischargeCurrent(n, 0.0f);
      senseInit(n);
      // Resume at the persisted CV target (storage vs full). Older records that
      // predate the field hold 0/garbage there, so fall back to the cell's full
      // charge voltage when the saved target is out of range.
      float tv = (r->chargeTargetV >= MIN_CHARGE_V && r->chargeTargetV <= MAX_CHARGE_V)
                   ? r->chargeTargetV : params[n].chargeV;
      ctrl[n].chargeTargetV = tv;
      if (chargeBegin(n, tv, params[n].chargeA)) {
        // Come back in the SAME phase we went down in. Restoring the closing
        // charge as a plain PH_CHARGE would send it through the opening-charge
        // completion branch, which starts a rest -- and the cell would silently
        // run a second full test. This is exactly why the closing charge is its
        // own phase rather than a non-persisted flag on PH_CHARGE.
        ctrl[n].phase  = ph;
        cells[n].state = CELL_CHARGING;
      } else {
        ctrl[n].phase = PH_DONE; cells[n].state = CELL_FAULT;
        cells[n].faultCode = FAULT_BAY_CHARGER; ctrl[n].cycle = false;   // charge would not start
      }
      break;
    }
    case PH_REST:                                  // re-rest, then discharge as usual
      chargeEnd(n); setDischargeCurrent(n, 0.0f);
      ctrl[n].phase = PH_REST; cells[n].state = CELL_TESTING;
      break;
    case PH_CAP_DISCHARGE: {
      chargeEnd(n); senseInit(n);
      float amps = params[n].valid ? params[n].dischargeA : CAP_DISCHARGE_A;
      setDischargeCurrent(n, amps);
      ctrl[n].phase = PH_CAP_DISCHARGE; cells[n].state = CELL_DISCHARGING;
      break;
    }
    case PH_SD_SETTLE:
    case PH_SD_REST:
      // Open circuit (charger + load both off); the persisted sdElapsedMs carries
      // the powered timer forward, so the 1 h settle / 24 h rest continues.
      chargeEnd(n); setDischargeCurrent(n, 0.0f);
      ctrl[n].phase = ph; cells[n].state = CELL_TESTING;
      break;
    default:                                       // DCIR (or anything else): restart DCIR
      chargeEnd(n); senseInit(n);
      setDischargeCurrent(n, DCIR_I_LOW_A);
      ctrl[n].phase = PH_DCIR_LOW; cells[n].state = CELL_TESTING;
      break;
  }
  hasPending[n] = false;
  persistCell(n);
  consolePrintf("[resume] cell %u: phase %u, %.0f mAh so far\n",
                n + 1, r->phase, cells[n].capacity_mAh);
  displayMessage("Resumed", "", 1500);
}

// Discard an interrupted test. Keeps the cell's scanned parameters (no re-scan)
// but clears all progress and returns the slot to idle.
void cancelCell(uint8_t n) {
  if (n > 7 || cells[n].state != CELL_INTERRUPTED) return;
  setDischargeCurrent(n, 0.0f);
  chargeEnd(n);
  cells[n].capacity_mAh = 0.0f;
  cells[n].dcir_mOhm    = 0.0f;
  cells[n].dcirTemp_C   = 0.0f;
  cells[n].elapsedMs    = 0;
  cells[n].faultCode    = FAULT_NOT_FAULTY;
  ctrl[n].cycle         = false;
  ctrl[n].selfDischarge = false;
  ctrl[n].phase         = PH_IDLE;
  cells[n].state        = CELL_IDLE;
  hasPending[n]         = false;
  persistCell(n);
  consolePrintf("[cancel] cell %u: interrupted test discarded\n", n + 1);
  displayMessage("Cancelled", "", 1500);
}

// Dashboard "Reset Cell": purge this slot's persisted record so the cell
// re-enters the adopt flow on its next report (mirrors onCellRemoved but
// keeps `present` so detection isn't lost). Used when stale NVS state is
// pinning a cell as configured-and-idle.
void resetCell(uint8_t n) {
  if (n > 7) return;
  stopCell(n);                          // cut load / end test (also sets CELL_IDLE)
  nvsErase(n);                          // forget this cell's persisted record
  savedState[n] = 0xFF;                       // record gone: next terminal state must save
  hasPending[n]      = false;
  params[n].valid    = false;
  params[n].chargeValid = false;
  cells[n].barcode[0]   = 0;            // drop the barcode so adopt re-runs
  cells[n].awaitScan    = true;         // re-arm the adopt flow
  cells[n].faultCode    = FAULT_NOT_FAULTY;
  cells[n].capacity_mAh = 0.0f;
  cells[n].dcir_mOhm    = 0.0f;
  cells[n].dcirTemp_C   = 0.0f;
  cells[n].elapsedMs    = 0;
  ctrl[n].cycle         = false;
  ctrl[n].selfDischarge = false;
  ctrl[n].phase         = PH_IDLE;
  consolePrintf("[reset] cell %u: NVS purged, awaiting re-scan\n", n + 1);
  displayMessage("Reset", "", 1500);
}

// Dashboard "Characterize Holder": with a reference cell of known IR seated in
// this slot, run a raw two-point DCIR at the SAME currents as a live DCIR, then
// hand it to the calibration module, which subtracts the known cell IR to
// isolate this holder's contact + trace resistance. Blocking (~0.3 s, fine on
// the loop watchdog). Append-and-average: click once per re-seat, 3-5x/holder.
void characterizeHolder(uint8_t n) {
  if (n > 7) return;
  if (phaseActive(ctrl[n].phase)) {            // never disturb a running test
    displayMessage("Holder cal", "Cell is busy", 2000);
    consolePrintf("[holdcal] holder %u busy (phase %u) -- skipped\n", n + 1, ctrl[n].phase);
    return;
  }
  if (!cells[n].present) {
    displayMessage("Holder cal", "No cell in slot", 2000);
    consolePrintf("[holdcal] holder %u: no cell present\n", n + 1);
    return;
  }
  displayMessage("Holder cal", "measuring...", 0);
  float raw = measureDCIR(n, DCIR_I_LOW_A, DCIR_I_HIGH_A, DCIR_SETTLE_MS);
  setDischargeCurrent(n, 0.0f);                // belt-and-braces: load off
  if (raw <= 0.0f) {                            // open / insufficient step
    displayMessage("Holder cal", "No current", 2500);
    consolePrintf("[holdcal] holder %u: measureDCIR returned %.1f (open or tiny step)\n", n + 1, raw);
    return;
  }
  recordHolderSample(n, raw);                  // fetch ref, compute, store, post
}

// Arm a coulombic charge-gain calibration on bay n. The cross-check is only valid
// when charge and discharge cover the same SoC window, so we don't trust the cell's
// current state: we condition it (discharge to cutoff) first, then run the measured
// charge->discharge cycle. Needs a full discharge profile AND a charge profile, and
// an idle bay. Fires from the dashboard (cmd 12) or the local menu.
void startChargeGainCal(uint8_t n) {
  if (n > 7) return;
  if (phaseActive(ctrl[n].phase)) {
    displayMessage("Charge cal", "Cell is busy", 2000);
    consolePrintf("[chgcal] bay %u busy (phase %u) -- skipped\n", n + 1, ctrl[n].phase);
    return;
  }
  if (!cells[n].present) {
    displayMessage("Charge cal", "No cell in slot", 2500);
    consolePrintf("[chgcal] bay %u: no cell present\n", n + 1);
    return;
  }
  if (!params[n].valid || !params[n].chargeValid) {   // need both halves of the cycle
    displayMessage("Charge cal", "Scan a cell first", 3000);
    consolePrintf("[chgcal] bay %u: missing discharge/charge profile\n", n + 1);
    return;
  }
  chargeGainPre[n] = true;                     // condition first (discharge to cutoff)
  chargeGainArm[n] = false;
  rawChargeMah[n]  = 0.0f;
  displayMessage("Charge cal", "Emptying cell", 2500);
  consolePrintf("[chgcal] bay %u: conditioning discharge, then measured cycle\n", n + 1);
  startCapacityTest(n);                        // discharge to cutoff; completion chains the cycle
}

// True while any bay is mid charge-gain calibration (the conditioning discharge or
// the measured charge->discharge cycle). The Reset Unit reboot waits on this so a
// multi-hour cal cycle isn't thrown away by a remote restart. RAM flags only, so a
// power-cycle would abandon the cal anyway -- this only guards the graceful path.
bool chargeGainCalActive() {
  for (uint8_t n = 0; n < 8; n++)
    if (chargeGainPre[n] || chargeGainArm[n]) return true;
  return false;
}

// Cross-core entry point: the telemetry task (core 0) requests resume/cancel/
// restart/reset; the scheduler tick (core 1) performs it so all hardware
// access stays on core 1.
void requestCellCommand(uint8_t n, uint8_t cmd) {
  if (n > 7) return;
  cmdReq[n] = cmd;                    // 1=resume 2=cancel 3=restart 4=reset 5=cap
                                      // 6=dcir 7=charge 8=stop 9=characterize-holder
                                      // 10=storage 11=self-discharge 12=charge-gain-cal
}

#if SIM_MODE
// Sim-only: queue a debug fault injection from the dashboard debug panel. Runs on
// core 0 (telemetry task); the scheduler tick applies it on core 1, exactly like
// the other cross-core commands. Lets the LED strobe, OLED blink, telemetry report
// and (later) Telegram notice be exercised without provoking a real condition.
void requestDebugFault(uint8_t n, uint8_t faultCode) {
  if (n > 7) return;
  debugFaultReq[n] = faultCode;       // 0 = none; else the fault code to force
}
#endif

int firstInterruptedCell() {
  for (uint8_t n = 0; n < 8; n++)
    if (cells[n].state == CELL_INTERRUPTED) return n;
  return -1;
}

// Canonical update_unit_data.php CycleState code for this slot.
// 0 idle/empty, 1 present-awaiting-scan, 2 charge, 3 resistance, 4 rest,
// 5 discharge, 7 completed (+fault code), 8 interrupted,
// 9 self-discharge (settle / open-circuit rest),
// 6 recharge — the return-to-storage charge that follows a discharge, as opposed
//   to code 2, the charge that opens a cycle. Same hardware action and same
//   history table; the distinction exists so the dashboard tile can label it.
uint8_t cellTelemetryState(uint8_t n) {
  if (n > 7) return 0;
  if (cells[n].state == CELL_INTERRUPTED) return 8;

  // Terminal states are decided by cells[].state, NOT by the phase, because a
  // cell can reach them with the phase already reset to PH_IDLE.
  //
  // stopCell() sets phase = PH_IDLE, state = CELL_IDLE and faultCode =
  // FAULT_NOT_FAULTY. Several fault paths -- the over-temp and thermal
  // rate-of-rise trips in _ds18b20.cpp, and the sim's over-temp -- call
  // stopCell() to kill the load and then override state and faultCode, but not
  // the phase. The OLED and the LEDs read state directly and correctly showed
  // FAULT; this function read only the phase, fell through the switch to
  // "return 1", and told the dashboard the bay was idle and awaiting a barcode.
  // The tile reverted to "Pending Barcode Input", the CS=1 payload carries no
  // FC field so the fault code never left the device, and the action controls
  // were replaced by a barcode box -- which is why commands looked ignored
  // until the slot was manually reset.
  //
  // Checking state here fixes every such path at once, including any added
  // later, rather than relying on each one to remember to set the phase.
  if (cells[n].state == CELL_FAULT) return 7;   // completed, FC carries the reason
  if (cells[n].state == CELL_DONE)  return 7;   // completed cleanly

  switch (ctrl[n].phase) {
    case PH_CHARGE:        return ctrl[n].recharge ? 6 : 2;   // 6 = return-to-storage recharge
    case PH_CLOSING_CHARGE: return 6;   // closing recharge of a full cycle
    case PH_CLOSE_VERIFY:   return 4;   // open-circuit settle -> reads as a rest
    case PH_DCIR_LOW:
    case PH_DCIR_HIGH:     return 3;
    case PH_REST:          return 4;
    case PH_CAP_DISCHARGE: return 5;
    case PH_SD_SETTLE:
    case PH_SD_REST:       return 9;     // self-discharge (settle / open-circuit rest)
    case PH_DONE:          return 7;
    default:               break;     // PH_IDLE
  }
  if (!cells[n].present) return 0;     // empty slot
  return 1;                            // present, idle/ready (preserves barcode)
}

// Powered elapsed (seconds) within the current self-discharge phase (settle or
// rest). Read by the telemetry task for the live dashboard tile.
uint32_t cellSdElapsedSec(uint8_t n) {
  if (n > 7) return 0;
  return ctrl[n].sdElapsedMs / 1000UL;
}

// True while the cell is in a self-discharge phase (settle or open-circuit rest).
// Lets the OLED label/detail screen distinguish it from a generic test state.
bool cellIsSelfDischarge(uint8_t n) {
  if (n > 7) return false;
  return ctrl[n].phase == PH_SD_SETTLE || ctrl[n].phase == PH_SD_REST;
}

// True while the cell is in the charge->discharge settle rest (PH_REST).
bool cellIsResting(uint8_t n) {
  if (n > 7) return false;
  return ctrl[n].phase == PH_REST;
}

// Seconds left in the PH_REST settle window, 0 if not resting. Used by the OLED
// detail screen and the overview countdown bar.
// Seconds remaining in whichever timed settle the cell is sitting in.
//
// Covers BOTH open-circuit waits, because cellTelemetryState() reports each of
// them as CS=4 and the dashboard shows its rest countdown for that state:
//
//   PH_REST          REST_MS          the inter-phase rest
//   PH_CLOSE_VERIFY  CLOSE_VERIFY_MS  the post-closing-charge hold
//
// PH_CLOSE_VERIFY was missing here when it was added, so the tile displayed a
// live rest row stuck at 00:00:00 for the whole 60 s settle and then advanced
// normally. The dashboard was behaving correctly -- it hides the row only when
// the field is NULL (older firmware), and 0 is a legitimate value meaning "the
// window has expired".
//
// Any future timed settle reported as CS=4 must be added here too, or it will
// reproduce the same symptom.
uint32_t cellRestRemainingSec(uint8_t n) {
  if (n > 7) return 0;
  uint32_t window;
  switch (ctrl[n].phase) {
    case PH_REST:          window = REST_MS;          break;
    case PH_CLOSE_VERIFY:  window = CLOSE_VERIFY_MS;  break;
    default:               return 0;
  }
  uint32_t elapsed = millis() - ctrl[n].phaseStart;
  if (elapsed >= window) return 0;
  return (window - elapsed) / 1000UL;
}

// Which settle a cell is in -- see REST_KIND_* in battery_analyzer.h.
// Like cellRestRemainingSec() above, any FUTURE settle reported as CS=4 must be
// added here too, or it will be labelled as a pre-discharge rest by default.
uint8_t cellRestKind(uint8_t n) {
  if (n > 7) return REST_KIND_NONE;
  switch (ctrl[n].phase) {
    case PH_REST:          return REST_KIND_DISCHARGE;
    case PH_CLOSE_VERIFY:  return REST_KIND_FINALIZE;
    default:               return REST_KIND_NONE;
  }
}

// Total length of the settle window in seconds, so the display can compute a
// fraction without knowing the constants. Must agree with the phase mapping
// above or a progress bar would be scaled against the wrong total.
uint32_t cellRestTotalSec(uint8_t n) {
  if (n > 7) return REST_MS / 1000UL;
  switch (ctrl[n].phase) {
    case PH_CLOSE_VERIFY:  return CLOSE_VERIFY_MS / 1000UL;
    default:               return REST_MS / 1000UL;
  }
}

// Pull (and clear) a pending history-insert snapshot. Called by the telemetry
// task on core 0; the write side (markInsert on core 1) sets it at completion.
// A rare cross-core overlap is harmless: update_unit_data.php de-dupes inserts.
// Read a pending history insert WITHOUT clearing it. Telemetry stages the record
// into its URL, sends it, and only calls commitInsertSnap() once the dashboard
// has acknowledged the insert (code i+200). Until then the snapshot stays here
// and is re-sent on the next post.
//
// This used to be a single destructive consumeInsertSnap(): the record was
// cleared before http.GET() even ran, so a rejected or lost post (bad
// USER_HASH, dashboard down, 500) silently destroyed the only copy of a
// completed cycle's result. Hours of discharge, no history row, no error.
bool peekInsertSnap(uint8_t n, InsertSnap* out) {
  if (n > 7 || snap[n].cs == 0) return false;
  *out = snap[n];
  return true;
}

// Discard a staged insert. Called on dashboard acknowledgement, or by telemetry
// when a record has failed too many times to keep retrying.
void commitInsertSnap(uint8_t n) {
  if (n > 7) return;
  snap[n].cs = 0;
}

// ---------------------------------------------------------------------------
// Cell insertion / removal (driven by slot voltage)
// ---------------------------------------------------------------------------
static void onCellInserted(uint8_t n) {
  cells[n].present   = true;
  cells[n].noMatch   = false;

  // If we have a persisted record for this slot, restore it instead of treating
  // the cell as brand new. Identity + parameters always come back (no re-scan);
  // a record captured mid-test puts the slot into INTERRUPTED for a resume/cancel
  // decision, with its progress staged in pendingRestore until that choice.
  if (hasPending[n] && pendingRestore[n].paramsValid) {
    CellPersist* r = &pendingRestore[n];
    strncpy(cells[n].barcode, r->barcode, sizeof(cells[n].barcode) - 1);
    cells[n].barcode[sizeof(cells[n].barcode) - 1] = 0;
    params[n].dischargeA   = r->dischargeA;
    params[n].cutoffV      = r->cutoffV;
    params[n].capacity_mAh = r->ratedCap_mAh;
    params[n].chargeV      = r->chargeV;
    params[n].chargeA      = r->chargeA;
    params[n].chargeValid  = r->chargeValid;
    params[n].valid        = true;
    cells[n].awaitScan     = false;
    cells[n].faultCode     = r->faultCode;

    if (phaseActive((CellPhase)r->phase)) {        // was running -> ask the operator
      setDischargeCurrent(n, 0.0f);                // hold safe while awaiting the
      chargeEnd(n);                                // resume/cancel decision (resume re-arms)
      cells[n].state = CELL_INTERRUPTED;           // keep pendingRestore for resume
      consolePrintf("[slot %u] restored %s — test was interrupted\n", n + 1, r->barcode);
    } else if (r->state == CELL_DONE || r->state == CELL_FAULT) {
      // FINISHED before the power went -> comes back FINISHED.
      //
      // It used to come back IDLE with its fault code cleared ("start clean; prior
      // result is in the dashboard"). But an idle bay with a cell in it reports
      // CS=1, which the dashboard shows as "Pending Barcode Input" -- so every
      // finished cell asked to be re-scanned after an outage, although the device
      // knew exactly which cell it was. It also turned the LEDs off, wiped the
      // tile's Completed/Drift (the CS=7 -> CS=1 transition clears them), and
      // forgot any fault -- a thermal trip came back looking clean.
      //
      // The saved STATE is restored, not inferred from the fault code, so a fault
      // keeps its blink code rather than softening to a solid "done" amber.
      ctrl[n].phase          = PH_DONE;            // cellTelemetryState() -> 7
      ctrl[n].cycle          = false;
      ctrl[n].selfDischarge  = false;
      cells[n].state         = (CellState) r->state;
      cells[n].capacity_mAh  = r->measured_mAh;
      cells[n].dcir_mOhm     = r->dcir_mOhm;
      hasPending[n]          = false;
      savedState[n]          = r->state;          // record already matches: no rewrite
      savedFault[n]          = r->faultCode;
      consolePrintf("[slot %u] restored %s -- %s before power loss (fault code %u)\n",
                    n + 1, r->barcode,
                    r->state == CELL_FAULT ? "FAULTED" : "finished", (unsigned) r->faultCode);
    } else {                                       // was idle -> just reconfigured
      cells[n].state     = CELL_IDLE;
      cells[n].faultCode = FAULT_NOT_FAULTY;
      hasPending[n]      = false;
      persistCell(n);                              // rewrite as a clean idle record
      consolePrintf("[slot %u] restored %s (configured)\n", n + 1, r->barcode);
    }
    displaySelectCell(n);
    return;
  }

#if STANDALONE
  // No database, so no barcode to look a profile up by: configure the bay from
  // the compiled-in STANDALONE_* profile and let it run. Without this the bay
  // would sit in awaitScan forever, because applyCellParams() is reached only
  // from the barcode module in a dashboard build and that module is compiled
  // out here -- params[n].valid could never become true and nothing would ever
  // charge or discharge.
  if (!params[n].valid) {
    snprintf(cells[n].barcode, sizeof(cells[n].barcode),
             STANDALONE_BAY_LABEL_FMT, (unsigned)(n + 1));
    if (applyCellParams(n, STANDALONE_CUTOFF_V, STANDALONE_RATED_MAH,
                        STANDALONE_CHARGE_V)) {
      // applyCellParams() has set valid/chargeValid, cleared awaitScan and
      // persisted the record, so the bay is ready for a cycle immediately.
      consolePrintf("[slot %u] cell inserted -- %s, profile %.2fV cutoff / "
                    "%.0f mAh / %.2fV charge\n",
                    n + 1, cells[n].barcode, (double)STANDALONE_CUTOFF_V,
                    (double)STANDALONE_RATED_MAH, (double)STANDALONE_CHARGE_V);
    } else {
      // Rejected: the profile is outside the safe cutoff/charge windows. Loud,
      // because the only symptom otherwise is a bay that silently refuses to
      // start and an operator with no idea why.
      cells[n].barcode[0] = 0;
      consolePrintf("[slot %u] cell inserted but the STANDALONE profile was "
                    "REJECTED: cutoff %.2fV must be %.2f-%.2fV and charge "
                    "%.2fV must be %.2f-%.2fV. Fix the STANDALONE_* defines "
                    "in battery_analyzer.h -- this bay cannot run.\n",
                    n + 1, (double)STANDALONE_CUTOFF_V,
                    (double)MIN_CUTOFF_V, (double)MAX_CUTOFF_V,
                    (double)STANDALONE_CHARGE_V,
                    (double)MIN_CHARGE_V, (double)MAX_CHARGE_V);
    }
  }
  cells[n].awaitScan = false;                // never waits for a scan in this build
  cells[n].state     = CELL_IDLE;
  cells[n].faultCode = FAULT_NOT_FAULTY;     // fresh cell starts healthy
  // Re-persist AFTER the state fields are set. applyCellParams() above already
  // wrote a record, but it ran before state/faultCode were assigned, so that
  // record carries whatever this slot held previously. Rewriting here means a
  // power loss seconds after insertion restores a clean idle bay rather than a
  // record whose state field predates the insertion.
  if (params[n].valid) persistCell(n);
  displaySelectCell(n);
#else
  cells[n].awaitScan = !params[n].valid;     // prompt a scan if not configured
  cells[n].state     = CELL_IDLE;
  cells[n].faultCode = FAULT_NOT_FAULTY;     // fresh cell starts healthy
  displaySelectCell(n);                       // auto-target this slot for the scan
  consolePrintf("[slot %u] cell inserted%s\n", n + 1,
                cells[n].awaitScan ? " — scan barcode" : "");
#endif
}

static void onCellRemoved(uint8_t n) {
  stopCell(n);                                // cut any load, end any test
  nvsErase(n);                                // forget this cell's persisted record
  savedState[n] = 0xFF;                       // record gone: next terminal state must save
  hasPending[n]         = false;
  params[n].valid       = false;
  cells[n].present      = false;
  cells[n].awaitScan    = false;
  cells[n].noMatch      = false;
  cells[n].barcode[0]   = 0;
  cells[n].capacity_mAh = 0.0f;
  cells[n].dcir_mOhm    = 0.0f;
  cells[n].dcirTemp_C   = 0.0f;
  cells[n].elapsedMs    = 0;
  cells[n].state        = CELL_IDLE;
  consolePrintf("[slot %u] cell removed\n", n + 1);
}

// ---------------------------------------------------------------------------
// Per-cell service step (advances one cell's state machine by one increment)
// ---------------------------------------------------------------------------
static void serviceCell(uint8_t n) {
  float i_mA, v_V;
  bool ok = senseRead(n, i_mA, v_V);   // MCP3428 shunt-drop: cell V + discharge current
  if (ok) {
    cells[n].voltage_V  = v_V;
    cells[n].current_mA = i_mA;

    // Presence detection with hysteresis (PRESENT_V / ABSENT_V) + debounce.
    if (!cells[n].present) {
      if (v_V > PRESENT_V) {
        if (ctrl[n].presCandSince == 0) ctrl[n].presCandSince = millis();
        else if (millis() - ctrl[n].presCandSince > PRES_DEBOUNCE_MS) {
          onCellInserted(n); ctrl[n].presCandSince = 0;
        }
      } else ctrl[n].presCandSince = 0;
    } else {
      if (v_V < ABSENT_V) {
        if (ctrl[n].presCandSince == 0) ctrl[n].presCandSince = millis();
        else if (millis() - ctrl[n].presCandSince > PRES_DEBOUNCE_MS) {
          onCellRemoved(n); ctrl[n].presCandSince = 0;
        }
      } else ctrl[n].presCandSince = 0;
    }
  }
  uint32_t now = millis();

  // Consume a resume/cancel command queued by the telemetry task (core 0). Run
  // here on core 1 so resume/cancel hardware access never races the scheduler.
  if (cmdReq[n]) {
    uint8_t c = cmdReq[n]; cmdReq[n] = 0;
    if      (c == 1) resumeCell(n);
    else if (c == 2) cancelCell(n);
    else if (c == 3) startCycle(n);    // dashboard "restart" = run a fresh cycle
    else if (c == 4) resetCell(n);     // dashboard "reset"  = purge NVS, await re-scan
    else if (c == 5) startCapacityTest(n);  // dashboard Action: capacity test
    else if (c == 6) startDCIR(n);          // dashboard Action: DCIR
    else if (c == 7) startCharge(n);        // dashboard Action: charge only
    else if (c == 8) stopCell(n);           // dashboard Action: stop
    else if (c == 9) characterizeHolder(n); // dashboard: characterize holder contact R
    else if (c == 10) startStorageCharge(n); // dashboard Action: storage charge
    else if (c == 11) startSelfDischarge(n); // dashboard Action: self-discharge test
    else if (c == 12) startChargeGainCal(n); // dashboard: characterize charge gain (coulombic)

    // Return without running the phase switch this tick.
    //
    // TWO reasons, and the first was a real bug that made EVERY dashboard command
    // fail while the serial console worked:
    //
    //  1. `now` was sampled at the top of this function, BEFORE the command ran.
    //     The start* helpers set ctrl[n].phaseStart = millis(), which is LATER
    //     than `now`. The phase handlers then evaluate `now - phaseStart` in
    //     uint32 arithmetic, which underflows to ~4.29e9 -- instantly past every
    //     settle window. PH_CAP_DISCHARGE's open-circuit test fired immediately
    //     and declared the cell open about a microsecond after commanding the
    //     load on.
    //
    //  2. i_mA / v_V were read at the top of this function too, before the
    //     command changed the hardware state, so the switch would judge a brand
    //     new phase using measurements from the previous one.
    //
    // The serial console escaped both because handleConsoleCommand() runs from
    // loop(), so the next serviceCell() tick samples a fresh `now` and fresh
    // readings. The cmdReq path -- every dashboard and Telegram command -- did
    // not. Returning here gives the new phase the same clean start.
    return;
  }

#if SIM_MODE
  // Sim-only: apply a debug fault queued from the dashboard debug panel. Mirrors a
  // real trap (stop the cell, mark it done + faulted) so the whole response chain
  // runs. Latches like any fault; clear it from the dashboard with Reset/Cancel.
  if (debugFaultReq[n]) {
    uint8_t fc = debugFaultReq[n]; debugFaultReq[n] = 0;
    stopCell(n);                            // end any running test cleanly
    cells[n].present   = true;              // ensure it shows on LED/OLED/telemetry
    cells[n].awaitScan = false;             // otherwise LED short-circuits to white-breathe
    cells[n].noMatch   = false;             // and the "no-approved-match" amber path
    ctrl[n].phase      = PH_DONE;           // cellTelemetryState() -> 7 (completed + fault)
    cells[n].state     = CELL_FAULT;
    cells[n].faultCode = fc;
    DBG(DBG_INFO, "[sim] DEBUG inject fault %u on cell %u\n", fc, n + 1);
  }
#endif

  // Drop a stale pending record for a slot that never showed a cell after boot
  // (the cell was removed while powered down): nothing to resume.
  if (hasPending[n] && !cells[n].present && (now - bootMs) > PENDING_GRACE_MS) {
    nvsErase(n); hasPending[n] = false;
    savedState[n] = 0xFF;                       // record gone: next terminal state must save
  }

  // Periodically persist an in-flight test so progress survives a power loss.
  if (phaseActive(ctrl[n].phase) && (now - lastPersist[n]) > PERSIST_INTERVAL_MS)
    persistCell(n);

  // Save on reaching a TERMINAL state (done or faulted), or when its fault code
  // changes. The periodic save above only runs while a test is ACTIVE, and nine of
  // the paths that end a test -- including every thermal trip in _ds18b20.cpp --
  // never call persistCell() themselves. Their record was left holding the last
  // mid-test snapshot, so a power cut brought the bay back INTERRUPTED instead of
  // finished. One rule here covers them all, and any path added later. It costs one
  // flash write per test, at the moment it ends.
  if ((cells[n].state == CELL_DONE || cells[n].state == CELL_FAULT) &&
      cells[n].present &&
      (savedState[n] != (uint8_t)cells[n].state || savedFault[n] != cells[n].faultCode))
    persistCell(n);

  // Keep total elapsed time current while a test is running.
  if (ctrl[n].phase != PH_IDLE && ctrl[n].phase != PH_DONE) {
    cells[n].elapsedMs = now - ctrl[n].startMillis;
    if (cells[n].temperature_C > cells[n].peakTemp_C)
      cells[n].peakTemp_C = cells[n].temperature_C;   // track highest temp
  }

  // Energy (Wh) integration for the DISCHARGE phase: integral of V*I dt in
  // parallel with the coulomb count. lastEnergyMs advances every tick so dt stays
  // one sample wide. Charge-side energy is integrated in the PH_CHARGE poll below
  // from the TP4056 PROG-pin sense (readChargeCurrentRaw + inline calibration),
  // since the discharge shunt
  // never sees charge current.
  {
    float dtH = (float)(now - ctrl[n].lastEnergyMs) / 3600000.0f;   // ms -> hours
    ctrl[n].lastEnergyMs = now;
    if (ok && ctrl[n].phase == PH_CAP_DISCHARGE)
      cells[n].energyDischargeWh += v_V * fabsf(i_mA) / 1000.0f * dtH;   // V * A * h = Wh
  }

  switch (ctrl[n].phase) {

    case PH_CHARGE:
    case PH_CLOSING_CHARGE: {
      // Both charge flavours run identical hardware handling; only the
      // completion branch below differs (see PH_CLOSING_CHARGE there).
      // The TP4056 runs its own 4.2 V CV + termination. Firmware adds the two
      // things the module can't: a stop for sub-4.2 V targets (storage / partial),
      // since the module always floats at 4.2 V, and a stuck-charge timeout (its
      // own timer isn't readable). CHRG (via chargePoll) gives native done/charging.
      // Charge current is NOT on the discharge shunt, so senseRead's i_mA reads ~0
      // here; the charge-side figure comes from the TP4056 PROG sense below.
      if (now - ctrl[n].phaseStart >= CHARGE_TIMEOUT_MS) {   // stuck-charge guard
        chargeEnd(n);
        ctrl[n].cycle = false; ctrl[n].selfDischarge = false;
        ctrl[n].phase = PH_DONE; cells[n].state = CELL_FAULT;
        cells[n].faultCode = FAULT_CHARGER;
        persistCell(n);
        consolePrintf("[charge] cell %u: timeout (%luh) -> charger fault\n",
                      n + 1, (unsigned long)(CHARGE_TIMEOUT_MS / 3600000UL));
        break;
      }
      // Sub-float target (storage / partial): stop when the loaded terminal
      // voltage reaches it, since the module would otherwise carry on to 4.2 V.
      bool partial = ctrl[n].chargeTargetV < (TP4056_FLOAT_V - 0.05f);
      bool reached = partial && ok && (v_V >= ctrl[n].chargeTargetV);

      static uint32_t chgPollAt[8]   = {0};
      static float    chgCache_mA[8] = {0};                 // last PROG-sense reading, held between polls
      ChargeStatus cs = CHG_ACTIVE;                         // default between polls
      if (now - chgPollAt[n] >= CHARGE_POLL_MS) {
        uint32_t dtms = now - chgPollAt[n];
        chgPollAt[n] = now;
        cs = chargePoll(n);
        float rawmA = readChargeCurrentRaw(n);              // one PROG read, used two ways
        float calmA = (rawmA - charge_offset_mA[n]) * charge_gain[n];  // calibrated (energy/display)
        if (calmA < 0.0f) calmA = 0.0f;
        chgCache_mA[n] = calmA;
        if (ok && dtms < 5000) {                            // skip the first/huge interval
          float dtH = dtms / 3600000.0f;
          cells[n].energyChargeWh += v_V * calmA / 1000.0f * dtH;
          if (chargeGainArm[n])                             // coulombic cross-check: integrate raw-offset
            rawChargeMah[n] += (rawmA - charge_offset_mA[n]) * dtH;
        }
      }
      cells[n].current_mA = -chgCache_mA[n];                // negative = charging (live view)

      if (cs == CHG_FAULT) {
        chargeEnd(n);
        ctrl[n].cycle  = false;       // cycle aborted by charge fault
        ctrl[n].selfDischarge = false;
        ctrl[n].phase  = PH_DONE;
        cells[n].state = CELL_FAULT;
        cells[n].faultCode = FAULT_BAY_CHARGER;   // charger fault, or enabled with no
                                                  // current -- see the start check in chargePoll
        persistCell(n);
      } else if (reached || cs == CHG_DONE) {
        chargeEnd(n);                 // load/charger both off during rest
        // 2 = charge, 6 = recharge. Both insert into tblbatterycharge; the code
        // only selects which update_unit_data.php branch writes it, so the stored
        // row is identical and the live tile can tell them apart.
        // 6 for either recharge flavour: the self-discharge return-to-storage
        // (flagged) or the closing charge of a full cycle (its own phase).
        markInsert(n, (ctrl[n].recharge || ctrl[n].phase == PH_CLOSING_CHARGE) ? 6 : 2);
        // TRUNCATED CHARGE -> stop, and do NOT grade the cell.
        //
        // A TP4056 only terminates on its own in the CV stage, at about 4.2 V with
        // the current tapering off; the voltage fallback in chargePoll needs 4.10 V;
        // a sub-float target ends on `reached`. So a CHG_DONE arriving well BELOW
        // target cannot be a real termination. It means the CHRG input was misread or
        // the module stopped -- either way the BAY failed, not the cell.
        //
        // Before this check the cycle carried on regardless -- rest, DCIR, a capacity
        // discharge of whatever little had gone in -- and then graded the CELL "Low
        // Amp Hours". That is how B023, a 3184 mAh cell, got a Low Amp Hours grade
        // from bay 8: 42 mAh in, 54 mAh out, verdict against the cell. Stopping here
        // means no discharge record and no grade -- only a charger fault on the bay.
        //
        // `ok` is required: if the voltage read itself failed, v_V is not a
        // measurement, and a failed I2C read must not be reported as a truncation.
        // The closing charge is excluded because PH_CLOSE_VERIFY already judges it
        // after an open-circuit settle. The charge record queued above is kept on
        // purpose -- its final voltage is the evidence.
        bool truncated = (ctrl[n].phase != PH_CLOSING_CHARGE) && ok && !reached &&
                         (v_V < ctrl[n].chargeTargetV - OPEN_CHARGE_TRUNC_V);

        if (truncated) {
          ctrl[n].cycle         = false;
          ctrl[n].selfDischarge = false;
          ctrl[n].phase         = PH_DONE;
          cells[n].state        = CELL_FAULT;
          cells[n].faultCode    = FAULT_BAY_CHARGER;
          persistCell(n);
          consolePrintf("[cycle] cell %u: charge TRUNCATED -- ended at %.3fV, target "
                        "%.3fV. Stopped before discharging, so the cell is NOT graded: "
                        "this is a charger fault in the bay, not evidence the cell is "
                        "bad.\n", n + 1, v_V, ctrl[n].chargeTargetV);
        } else if (ctrl[n].phase == PH_CLOSING_CHARGE) {
          // Closing charge finished. Do NOT declare the cycle complete yet: sit
          // open circuit and confirm the cell actually held the charge. See
          // CLOSE_VERIFY_MS above for why terminating on a loaded voltage is not
          // proof that any energy went in.
          //
          // ctrl[n].cycle stays TRUE so the run is still owned by the cycle, and
          // faultCode is untouched -- a "Low Amp Hours" grade from the discharge
          // must survive this.
          ctrl[n].phase       = PH_CLOSE_VERIFY;
          ctrl[n].phaseStart  = now;
          ctrl[n].closeEndV   = v_V;      // where the charge actually stopped
          cells[n].state     = CELL_TESTING;   // quiet purple on the LED
          setDischargeCurrent(n, 0.0f);        // open circuit: OCV, not loaded V
          persistCell(n);
          consolePrintf("[cycle] cell %u: charge ended at %.3fV, settling %us to "
                        "verify it held\n", n + 1, v_V, (unsigned)(CLOSE_VERIFY_MS / 1000));
        } else if (ctrl[n].selfDischarge) {
          ctrl[n].phase       = PH_SD_SETTLE;
          ctrl[n].phaseStart  = now;
          ctrl[n].sdElapsedMs = 0;    // start the (reboot-safe) settle timer
          cells[n].state      = CELL_TESTING;
          persistCell(n);
          consolePrintf("[selfdis] cell %u: charged full, settling %lus\n",
                        n + 1, (unsigned long)(SD_SETTLE_MS / 1000));
        } else if (ctrl[n].cycle) {
          ctrl[n].phase      = PH_REST;
          ctrl[n].phaseStart = now;   // start the settle timer
          cells[n].state     = CELL_TESTING;   // "busy, between phases"
          persistCell(n);
          // Log the voltage the charge REACHED, alongside what it aimed for.
          // Without it a truncated charge is invisible until the discharge
          // returns a tiny capacity or the closing verify flags it -- hours
          // later. Cells were written off as bad on exactly that delay. The
          // two numbers side by side make it obvious immediately.
          consolePrintf("[cycle] cell %u: charged to %.3fV (target %.3fV), resting %lus\n",
                        n + 1, v_V, ctrl[n].chargeTargetV,
                        (unsigned long)(REST_MS / 1000));
        } else {
          ctrl[n].phase  = PH_DONE;
          cells[n].state = CELL_DONE;
          persistCell(n);
        }
      } else {
        cells[n].state = CELL_CHARGING;
      }
      break;
    }

    case PH_REST:
      // Charger and load are both off; let the cell relax after charge
      // termination so capacity is measured from a true rested-full state.
      if (now - ctrl[n].phaseStart >= REST_MS) {
        cells[n].capacity_mAh = 0.0f;     // measure capacity from full
        ctrl[n].lastSample    = now;
        ctrl[n].phaseStart    = now;      // restart the phase timer

        if (ctrl[n].cycle) {
          // Full cycle: measure DCIR here, on a rested, full cell, before the
          // capacity discharge. This is the best point in the cycle for it --
          // the cell is at a known, settled state -- and it means the discharge
          // history record carries a real MO instead of the 0 it logged when a
          // cycle never ran DCIR at all. PH_DCIR_HIGH chains into the discharge.
          ctrl[n].dcir_i1_mA = 0.0f;
          ctrl[n].dcir_v1_V  = 0.0f;
          setDischargeCurrent(n, DCIR_I_LOW_A);
          ctrl[n].phase  = PH_DCIR_LOW;
          cells[n].state = CELL_TESTING;
          persistCell(n);
          consolePrintf("[cycle] cell %u: rest done, measuring DCIR\n", n + 1);
          break;
        }

        ctrl[n].phase         = PH_CAP_DISCHARGE;
        cells[n].state        = CELL_DISCHARGING;
        float amps = params[n].valid ? params[n].dischargeA : CAP_DISCHARGE_A;
        setDischargeCurrent(n, amps);
        persistCell(n);
        // Report the current that will ACTUALLY flow, not params[].dischargeA.
        // The load is a fixed resistor, so the rate is Vcell/R and the cell
        // type's requested rate is advisory only. Printing the request here read
        // as a setpoint and disagreed with the dashboard, which shows the
        // measured value: 1.23 A logged against 1.30 A on the tile, both right.
        consolePrintf("[cycle] cell %u: rest done, discharging through the fixed "
                      "%.0fR load (~%.2fA at %.3fV)\n",
                      n + 1, DISCHARGE_LOAD_OHMS, v_V / DISCHARGE_LOAD_OHMS, v_V);
      }
      break;

    case PH_CAP_DISCHARGE:
      if (!ok) break;
      {
        float cutoff = params[n].valid ? params[n].cutoffV    : CAP_CUTOFF_V;
        float cmd    = params[n].valid ? params[n].dischargeA : CAP_DISCHARGE_A;
        // Open circuit: load commanded and settled, voltage clearly above
        // cutoff, yet no current flows -> dead/open cell or bad holder contact.
        //
        // dischargeIsOn() is checked as well as `cmd`, and the distinction
        // matters: `cmd` comes from the cell-type CONFIG, so it only says the
        // profile asks for a discharge -- not that the load is actually
        // energised. senseRead() returns exactly 0 mA whenever the load is open,
        // so without this the test is guaranteed to trip any time the load is
        // off for any reason, blaming the cell for a state the firmware created.
        // That is what happened when a stale `now` let this run on the very tick
        // the phase started, before the load was switched on.
        if (cmd >= MIN_DISCHARGE_A &&
            dischargeIsOn(n) &&
            now - ctrl[n].phaseStart > NO_CURRENT_WIN_MS &&
            v_V > cutoff + NO_CURRENT_V_MARGIN &&
            fabsf(i_mA) < NO_CURRENT_MIN_MA) {
          setDischargeCurrent(n, 0.0f);
          ctrl[n].cycle  = false;
          ctrl[n].phase  = PH_DONE;
          cells[n].state = CELL_FAULT;
          cells[n].faultCode = FAULT_OPEN_CIRCUIT;
          persistCell(n);
          consolePrintf("[fault] cell %u: load on, no current at %.2fV -> open circuit\n",
                        n + 1, v_V);
          break;
        }
        // Integrate measured current over measured elapsed time.
        cells[n].capacity_mAh +=
            fabsf(i_mA) * ((float)(now - ctrl[n].lastSample) / 3600000.0f);
        ctrl[n].lastSample = now;
        if (v_V <= cutoff) {              // discharge complete
          setDischargeCurrent(n, 0.0f);
          // Charge-gain cal, phase 1: this was the conditioning discharge (cell now
          // at cutoff = empty). Chain straight into the measured charge->discharge
          // cycle without logging a history record for the conditioning pass.
          if (chargeGainPre[n]) {
            chargeGainPre[n] = false;
            chargeGainArm[n] = true;
            rawChargeMah[n]  = 0.0f;       // integrate charge over the empty->full window only
            consolePrintf("[chgcal] bay %u: emptied, running measured charge->discharge cycle\n", n + 1);
            startCycle(n);                 // PH_CHARGE accumulates raw; this discharge measures capacity
            break;
          }
          markInsert(n, 5);               // log the discharge record (capacity, mΩ, etc.)
          gradeCapacity(n);               // auto-flag "Low Amp Hours" if degraded
          // Charge-gain cal, phase 2: this discharge closed the measured empty->full
          // ->empty window, so capacity_mAh (full discharge) and rawChargeMah (full
          // charge) span the same range -> compute the gain.
          bool wasChargeGain = chargeGainArm[n];
          if (chargeGainArm[n]) {
            recordChargeGain(n, cells[n].capacity_mAh, rawChargeMah[n]);
            chargeGainArm[n] = false;
          }

          // Close a full cycle by recharging, so a tested cell is not left
          // sitting at cutoff. The capacity record and the grade are already
          // logged above, so a failure to start the recharge costs the closing
          // charge but never the test result.
          //
          // Skipped for a charge-gain calibration run: that path chains cycles
          // itself and expects the discharge to be the end of one, so an extra
          // phase would confuse its sequencing for no benefit.
          if (ctrl[n].cycle && !wasChargeGain) {
            // Closing charge goes to CYCLE_END_CHARGE_V (~75% SoC once the cell
            // relaxes), not to full and not to the deeper STORAGE_CHARGE_V.
            // These cells sit before use, and a cell stored full ages faster.
            // See the constant for why the target is a LOADED voltage set above
            // the intended resting one.
            if (beginChargePhase(n, CYCLE_END_CHARGE_V)) {
              ctrl[n].phase  = PH_CLOSING_CHARGE;   // beginChargePhase set PH_CHARGE
              cells[n].state = CELL_CHARGING;
              persistCell(n);
              consolePrintf("[cycle] cell %u: discharged, recharging to %.3fV loaded "
                            "(~75%% SoC once rested)\n", n + 1, CYCLE_END_CHARGE_V);
              break;
            }
            // Couldn't start (no valid charge profile, or chargeBegin refused).
            // The cycle's results stand; just finish without the closing charge.
            consolePrintf("[cycle] cell %u: closing recharge did not start -- "
                          "cell left at cutoff\n", n + 1);
          }

          ctrl[n].cycle  = false;         // full cycle complete (if it was one)
          ctrl[n].phase  = PH_DONE;
          if (cells[n].state != CELL_FAULT) cells[n].state = CELL_DONE;
          persistCell(n);
        }
      }
      break;

    case PH_CLOSE_VERIFY: {
      // Open-circuit settle after the closing charge. Load off and charger off,
      // so v_V here is the cell's own RESTED voltage, not a loaded terminal.
      if (now - ctrl[n].phaseStart < CLOSE_VERIFY_MS) break;
      if (!ok) break;                       // bad read: wait for a good one

      ctrl[n].cycle = false;
      ctrl[n].phase = PH_DONE;

      // A charge that stopped WELL BELOW its target was truncated -- the cell was
      // never filled, so its resting voltage says nothing about whether it holds
      // charge. Reporting that as "did not hold" sent us hunting failing cells
      // when the real fault was a charge ending early (a glitched CHRG read; see
      // the debounce note in chargePoll). Name the two separately.
      //
      // The 100 mV allowance covers the normal overshoot/settle of a charge that
      // legitimately reached target, so only a real shortfall trips it.
      if (ctrl[n].closeEndV < CYCLE_END_CHARGE_V - 0.100f) {
          // FAULT_BAY_CHARGER, not 9: code 9 reads "Not Holding Charge", which
          // flatly contradicted the log line below saying the cell is fine.
        if (cells[n].faultCode == FAULT_NOT_FAULTY)
          cells[n].faultCode = FAULT_BAY_CHARGER;
        if (cells[n].state != CELL_FAULT) cells[n].state = CELL_DONE;
        consolePrintf("[cycle] cell %u: closing charge TRUNCATED -- ended at %.3fV, "
                      "target %.3fV, rested %.3fV. The charge stopped early; this is "
                      "NOT evidence the cell is bad.\n",
                      n + 1, ctrl[n].closeEndV, CYCLE_END_CHARGE_V, v_V);
      } else if (v_V < CLOSE_VERIFY_MIN_V) {
        // The charge did not stick. Reported as a COMPLETED test carrying a
        // fault code rather than a hard fault: this cycle's capacity and DCIR
        // figures are real and worth keeping, and the cell is not dangerous --
        // it is finished, and graded bad.
        //
        // Only set the code if nothing has already flagged. A "Low Amp Hours"
        // grade from the discharge is the more specific finding and must not be
        // overwritten by this one.
        if (cells[n].faultCode == FAULT_NOT_FAULTY)
          cells[n].faultCode = FAULT_CHARGER;    // dashboard: "Not Holding Charge"
        if (cells[n].state != CELL_FAULT) cells[n].state = CELL_DONE;
        consolePrintf("[cycle] cell %u: charged to %.3fV but rested at %.3fV "
                      "(min %.2fV) -- did not hold the charge\n",
                      n + 1, CYCLE_END_CHARGE_V, v_V, CLOSE_VERIFY_MIN_V);
      } else {
        if (cells[n].state != CELL_FAULT) cells[n].state = CELL_DONE;
        consolePrintf("[cycle] cell %u: rested at %.3fV, cycle complete\n", n + 1, v_V);
      }
      persistCell(n);
      break;
    }

    case PH_DCIR_LOW:
      if (now - ctrl[n].phaseStart >= DCIR_SETTLE_MS && ok) {
        ctrl[n].dcir_i1_mA = i_mA;        // capture low point
        ctrl[n].dcir_v1_V  = v_V;
        setDischargeCurrent(n, DCIR_I_HIGH_A);
        ctrl[n].phase      = PH_DCIR_HIGH;
        ctrl[n].phaseStart = now;
      }
      break;

    case PH_DCIR_HIGH:
      if (now - ctrl[n].phaseStart >= DCIR_SETTLE_MS && ok) {
        float i2_mA = i_mA;                          // current under the strong load
        float dI_A  = (i2_mA - ctrl[n].dcir_i1_mA) / 1000.0f;
        float dV_V  = ctrl[n].dcir_v1_V - v_V;
        setDischargeCurrent(n, 0.0f);                // end the pulse

        // Same probe measureDCIR() emits, on the path that actually runs during a
        // DCIR test. measureDCIR() is only reached by holder characterization, so
        // before this existed `dbg 2` produced nothing at all for a normal test.
        DBG(DBG_DCIR, "[DCIR] cell %u: i1=%.1f mA v1=%.3f V | i2=%.1f mA v2=%.3f V | "
                      "dI=%.3f A dV=%.3f V\n",
                      n + 1, ctrl[n].dcir_i1_mA, ctrl[n].dcir_v1_V, i2_mA, v_V, dI_A, dV_V);

        // dischargeIsOn() is checked for the same reason as the capacity-phase
        // test below: senseRead() returns exactly 0 mA whenever the load is
        // open, so without it a load that is off for any reason reads as a
        // dead cell rather than as a firmware state.
        if (dischargeIsOn(n) && fabsf(i2_mA) < NO_CURRENT_MIN_MA) {
          // Commanded a strong load but almost no current flowed -> open path
          // (dead/open cell or bad holder contact), not a measurable resistance.
          cells[n].state     = CELL_FAULT;
          cells[n].faultCode = FAULT_OPEN_CIRCUIT;
          consolePrintf("[dcir] cell %u: no current under load -> open circuit\n", n + 1);
        } else if (dI_A > 0.05f) {
          // Current flowed and stepped enough to compute internal resistance.
          // Subtract this holder's characterized contact + trace offset (0 until
          // characterized); clamp so a slightly over-subtracted reading never
          // reports negative.
          float raw_mOhm = (dV_V / dI_A) * 1000.0f;
          float corr     = raw_mOhm - holder_contact_mOhm[n];
          cells[n].dcir_mOhm = corr > 0.0f ? corr : 0.0f;
          // Captured in the same instant as the resistance, not later: the cell
          // cools during the rest and warms again under the capacity discharge
          // that follows, so any other reading would describe a different moment.
          cells[n].dcirTemp_C = cells[n].temperature_C;
          cells[n].state     = CELL_DONE;
          // Logged unconditionally: a successful measurement used to leave no
          // trace anywhere, so "reads 0" was indistinguishable from "never ran".
          // Reporting raw AND corrected separates a measurement problem from an
          // over-subtracted holder offset clamping a good reading to zero.
          consolePrintf("[dcir] cell %u: raw %.1f mOhm - holder %.1f = %.1f mOhm "
                        "(dI %.3f A, dV %.1f mV)\n",
                        n + 1, raw_mOhm, holder_contact_mOhm[n],
                        cells[n].dcir_mOhm, dI_A, dV_V * 1000.0f);
          if (corr <= 0.0f) {
            consolePrintf("[dcir] cell %u: CLAMPED TO ZERO -- the characterized "
                          "holder offset (%.1f mOhm) is >= the measured resistance. "
                          "Re-run holder characterization for this bay.\n",
                          n + 1, holder_contact_mOhm[n]);
          }
        } else {
          // Current flowed but the step was too small to resolve -> high resistance.
          cells[n].state     = CELL_FAULT;
          cells[n].faultCode = FAULT_DCIR_MEAS;
          consolePrintf("[dcir] cell %u: current step too small -> high resistance\n", n + 1);
        }

        // In a full cycle the DCIR is a step, not the end: chain into the
        // capacity discharge. A FAULT here aborts the cycle -- an open circuit
        // or an unmeasurable step means the following discharge would produce a
        // meaningless capacity, so don't run it.
        if (ctrl[n].cycle && cells[n].state != CELL_FAULT) {
          cells[n].capacity_mAh = 0.0f;   // measure capacity from full
          ctrl[n].lastSample    = now;
          ctrl[n].phaseStart    = now;    // restart the open-circuit window
          ctrl[n].phase         = PH_CAP_DISCHARGE;
          cells[n].state        = CELL_DISCHARGING;
          float amps = params[n].valid ? params[n].dischargeA : CAP_DISCHARGE_A;
          setDischargeCurrent(n, amps);
          persistCell(n);
          // See the note at the PH_REST site: the fixed load sets the rate, so
          // report Vcell/R rather than the requested dischargeA.
          consolePrintf("[cycle] cell %u: DCIR done, discharging through the fixed "
                        "%.0fR load (~%.2fA at %.3fV)\n",
                        n + 1, DISCHARGE_LOAD_OHMS, v_V / DISCHARGE_LOAD_OHMS, v_V);
          break;
        }
        if (ctrl[n].cycle) {
          ctrl[n].cycle = false;          // faulted out of the cycle
          consolePrintf("[cycle] cell %u: aborted at DCIR\n", n + 1);
        }
        ctrl[n].phase = PH_DONE;
        persistCell(n);
      }
      break;

    case PH_SD_SETTLE:
      // Charger + load are off. Let surface charge relax before taking the OCV
      // baseline, so post-charge voltage sag isn't mistaken for self-discharge.
      // Reboot-safe powered timer: accumulate, advancing phaseStart each service.
      ctrl[n].sdElapsedMs += (now - ctrl[n].phaseStart);
      ctrl[n].phaseStart   = now;
      if (ctrl[n].sdElapsedMs >= SD_SETTLE_MS) {
        ctrl[n].sdStartV    = v_V;        // rested open-circuit OCV baseline
        cells[n].sdStartV   = v_V;
        ctrl[n].phase       = PH_SD_REST;
        ctrl[n].sdElapsedMs = 0;          // start the rest window
        ctrl[n].phaseStart  = now;
        cells[n].state      = CELL_TESTING;
        persistCell(n);
        consolePrintf("[selfdis] cell %u: settled, OCV start %.4fV, resting %luh\n",
                      n + 1, v_V, (unsigned long)(SD_REST_MS / 3600000UL));
      }
      break;

    case PH_SD_REST: {
      // Open-circuit rest. Reboot-safe powered timer. OCV is the live sampled
      // voltage (charger + load both off). When the window elapses, capture
      // OCV_end and compute dV plus the normalized mV/day rate.
      ctrl[n].sdElapsedMs += (now - ctrl[n].phaseStart);
      ctrl[n].phaseStart   = now;
      if (ctrl[n].sdElapsedMs >= SD_REST_MS) {
        float endV    = v_V;
        float hours   = (float)ctrl[n].sdElapsedMs / 3600000.0f;
        float deltaMv = (ctrl[n].sdStartV - endV) * 1000.0f;
        cells[n].sdEndV          = endV;
        cells[n].sdDeltaMv       = deltaMv;
        cells[n].sdRestHours     = hours;
        cells[n].sdMvPerDay      = (hours > 0.0f) ? (deltaMv * 24.0f / hours) : 0.0f;
        cells[n].sdResultPending = true;   // telemetry sends the SD record
        ctrl[n].selfDischarge    = false;
        consolePrintf("[selfdis] cell %u: OCV %.4f->%.4f, dV %.1fmV / %.1fh -> %.1f mV/day\n",
                      n + 1, ctrl[n].sdStartV, endV, deltaMv, hours, cells[n].sdMvPerDay);
#if SD_RETURN_TO_STORAGE
        // Park the cell at storage SoC. beginChargePhase sets PH_CHARGE; with
        // selfDischarge/cycle both false it terminates natively at PH_DONE.
        if (!beginChargePhase(n, STORAGE_CHARGE_V, true)) {   // true = recharge -> CS 6
          ctrl[n].phase = PH_DONE; cells[n].state = CELL_DONE; persistCell(n);
        } else {
          consolePrintf("[selfdis] cell %u: returning to storage SoC\n", n + 1);
        }
#else
        ctrl[n].phase  = PH_DONE;
        cells[n].state = CELL_DONE;
        persistCell(n);
#endif
      }
      break;
    }

    case PH_IDLE:
    case PH_DONE:
    default:
      break;                              // just monitoring voltage/current
  }
}

// ---------------------------------------------------------------------------
// Scheduler
// ---------------------------------------------------------------------------
void analyzerInit() {
  bootMs = millis();
  nvsInit();
  nvsLoadCalibration();             // restore current/temperature corrections from NVS
  for (uint8_t n = 0; n < 8; n++) {
    ctrl[n].phase  = PH_IDLE;
    ctrl[n].cycle  = false;
    ctrl[n].selfDischarge = false;
    cells[n].state = CELL_IDLE;
    cells[n].faultCode = FAULT_NOT_FAULTY;   // valid FK before first telemetry post
    hasPending[n]  = nvsLoad(n, &pendingRestore[n]);  // restored on cell detection
  }
}

// Services one cell per call (round-robin) to spread I2C load.
void analyzerTick() {
  // Hold off while a unit calibration is running. The current-gain sweep drives
  // the discharge load on one bay at a time and reads its shunt; letting the
  // cell state machines run concurrently would let them switch that same load
  // mid-sample and corrupt the reading. Nothing is lost by pausing -- before the
  // sweep became non-blocking these ticks were frozen anyway, along with
  // everything else on loopTask.
  if (calibrationActive()) return;
  static uint8_t cur = 0;
  serviceCell(cur);
  cur = (cur + 1) & 7;
}

// ---------------------------------------------------------------------------
// Simple serial command interface:  c<n> capacity, r<n> dcir, g<n> charge,
// s<n> stop  (n = 1..8). Example: "c3" starts a capacity test on cell 3.
// ---------------------------------------------------------------------------
// Shared command dispatcher for BOTH consoles (USB/UART serial and the remote
// TCP console). Takes a command string, acts on it, and returns a short reply
// for the caller to display -- or nullptr if the command wasn't recognised.
// Keeping one implementation means the two consoles can't drift apart as
// commands are added.
//
// Format is the original two-character form: a command letter followed by a
// bay digit 1-8, e.g. "c3" = capacity test on bay 3. 'w' takes any second
// character and clears the WiFi credentials.
const char* handleConsoleCommand(const char* line) {
  static char reply[96];
  if (!line || !line[0]) return nullptr;

  // `dbg`        -> report the current mask
  // `dbg <mask>` -> set it (decimal, or 0x-prefixed hex) and persist to NVS.
  // Takes effect immediately; survives reboot.
  if (strncmp(line, "dbg", 3) == 0 && (line[3] == 0 || line[3] == ' ')) {
    const char* arg = line + 3;
    while (*arg == ' ') arg++;
    if (*arg) {
      uint8_t m = (uint8_t) strtoul(arg, nullptr, 0);
      debugFlagsSet(m);
    }
    snprintf(reply, sizeof(reply),
             "debug flags = 0x%02X  [%s%s%s%s%s]",
             g_debugFlags,
             (g_debugFlags & DBG_TELEMETRY) ? "telemetry " : "",
             (g_debugFlags & DBG_DCIR)      ? "dcir "      : "",
             (g_debugFlags & DBG_CHARGE)    ? "charge "    : "",
             (g_debugFlags & DBG_SENSE)     ? "sense "     : "",
             (g_debugFlags & DBG_INFO)      ? "info "      : "");   // was missing: "dbg 16" reported [ ]
    return reply;
  }

#if STANDALONE
  // `res`         -> CSV dump of the stored result history for every bay
  // `res clear`   -> wipe every bay's history
  // `res clear <n>` -> wipe bay n (1-8)
  // Replaces "go look at the dashboard history table" in this build.
  if (strncmp(line, "res", 3) == 0 && (line[3] == 0 || line[3] == ' ')) {
    const char* arg = line + 3;
    while (*arg == ' ') arg++;
    if (strncmp(arg, "clear", 5) == 0) {
      const char* bayArg = arg + 5;
      while (*bayArg == ' ') bayArg++;
      if (*bayArg) {
        int b = atoi(bayArg);
        if (b < 1 || b > 8) return "Rejected: bay must be 1-8.";
        resultsClear((uint8_t)(b - 1));
        snprintf(reply, sizeof(reply), "bay %d history cleared", b);
      } else {
        resultsClear(8);                     // 8 = all bays
        snprintf(reply, sizeof(reply), "all bay histories cleared");
      }
      return reply;
    }
    // The dump goes straight to the console because it is many lines; the
    // single-line reply below just reports how much was written.
    resultsDumpCsv();
    uint32_t total = 0;
    for (uint8_t n = 0; n < 8; n++) total += resultsCount(n);
    snprintf(reply, sizeof(reply), "%lu result row(s) dumped above",
             (unsigned long) total);
    return reply;
  }

  // `ref`       -> report the operator-supplied calibration reference
  // `ref <val>` -> set it (amps, degrees C or milliohms, depending on which
  //                routine consumes it next) and persist to NVS. 0 clears it.
  if (strncmp(line, "ref", 3) == 0 && (line[3] == 0 || line[3] == ' ')) {
    const char* arg = line + 3;
    while (*arg == ' ') arg++;
    if (*arg) {
      if (!calRefSet((float) atof(arg)))
        return "Rejected: reference must be >= 0.";
    }
    float v = calRefGet();
    if (v <= 0.0f)
      return "calibration reference = not set (holder/gain/temp cal will refuse)";
    snprintf(reply, sizeof(reply),
             "calibration reference = %.4f (A / C / mOhm per routine)", (double) v);
    return reply;
  }
#endif

#if !STANDALONE
  // `dash`        -> report the current dashboard address
  // `dash <host>` -> set it (bare host[:port]) and persist to NVS.
  // Available on the serial console too, so the address can be corrected over
  // the UART header when WiFi or the dashboard link is the thing that's broken.
  if (strncmp(line, "dash", 4) == 0 && (line[4] == 0 || line[4] == ' ')) {
    const char* arg = line + 4;
    while (*arg == ' ') arg++;
    if (*arg) {
      if (!dashHostSet(arg)) {
        return "Rejected: expected bare host[:port], no scheme or path.";
      }
    }
    snprintf(reply, sizeof(reply), "dashboard host = %s", dashHost());
    return reply;
  }
#endif  // !STANDALONE

  // `chgreset <n>` / `chgreset all` -> put charge gain back to 1.0000.
  // MUST sit above the single-letter dispatch below: "chgreset" starts with 'c',
  // which is the capacity-test command, so "chgreset 8" would otherwise start a
  // capacity test on bay 8.
  if (strncmp(line, "chgreset", 8) == 0 && (line[8] == 0 || line[8] == ' ')) {
    const char* arg = line + 8;
    while (*arg == ' ') arg++;
    uint8_t bay;
    if (strcmp(arg, "all") == 0) {
      bay = 0xFF;
      for (uint8_t i = 0; i < 8; i++)
        if (chargeGainArm[i]) return "Refused: a charge-gain run is in progress.";
    } else {
      int b = atoi(arg);
      if (b < 1 || b > 8) return "Usage: chgreset <1-8>  |  chgreset all";
      bay = (uint8_t)(b - 1);
      // A run in progress would simply overwrite the reset when it finishes.
      if (chargeGainArm[bay]) return "Refused: a charge-gain run is in progress on that bay.";
    }
    if (!calChargeGainReset(bay))
      return "Refused: a calibration routine is running -- try again when it finishes.";
    if (bay == 0xFF) return "All charge gains reset to 1.0000.";
    snprintf(reply, sizeof(reply), "Bay %u charge gain reset to 1.0000.", (unsigned)(bay + 1));
    return reply;
  }

  char cmd = line[0];
  if (cmd == 'w') { wifiPortalReset(); return "WiFi credentials cleared; re-provisioning."; }

  char dig = line[1];
  if (dig < '1' || dig > '8') return nullptr;
  uint8_t n = dig - '1';

  switch (cmd) {
    case 'c': startCapacityTest(n);  snprintf(reply, sizeof(reply), "Cell %u: capacity test", n+1); return reply;
    case 'r': startDCIR(n);          snprintf(reply, sizeof(reply), "Cell %u: DCIR", n+1);          return reply;
    case 'g': startCharge(n);        snprintf(reply, sizeof(reply), "Cell %u: charge", n+1);        return reply;
    case 'y': startCycle(n);         snprintf(reply, sizeof(reply), "Cell %u: full cycle", n+1);    return reply;
    case 's': stopCell(n);           snprintf(reply, sizeof(reply), "Cell %u: stopped", n+1);       return reply;
    case 'h': characterizeHolder(n); snprintf(reply, sizeof(reply), "Cell %u: characterize holder", n+1); return reply;
    default:  return nullptr;
  }
}

// Human-readable state name for a bay. Used by the remote console's `stat`
// command; kept here next to the state machine so it stays in step with it.
const char* cellStateName(uint8_t n) {
  if (n > 7) return "?";
  if (!cells[n].present)      return "empty";
  if (cells[n].awaitScan)     return "awaiting";
  if (cells[n].noMatch)       return "no-id";
  if (cellIsSelfDischarge(n)) return "self-dis";
  switch (cells[n].state) {
    case CELL_CHARGING:    return "charging";
    case CELL_DISCHARGING: return "dischg";
    case CELL_TESTING:     return "resting";
    case CELL_DONE:        return "done";
    case CELL_FAULT:       return "fault";
    case CELL_INTERRUPTED: return "interrupt";
    default:               return "idle";
  }
}

// Serial console. Reads a whole line so it accepts the same commands as the
// remote console (including multi-character ones like `dbg 6`), rather than
// the fixed two characters it used to take.
static void handleSerial() {
  static char buf[48];
  static uint8_t len = 0;
  while (Serial.available()) {
    char c = Serial.read();
    if (c == '\n' || c == '\r') {
      if (len == 0) continue;
      buf[len] = 0;
      const char* reply = handleConsoleCommand(buf);
      consolePrintf("%s\n", reply ? reply : "Unknown command.");
      len = 0;
    } else if (len < sizeof(buf) - 1) {
      buf[len++] = c;
    }
  }
}

// ---------------------------------------------------------------------------
// Integrated entry points (the real setup/loop for the project)
// ---------------------------------------------------------------------------
static const uint32_t WDT_TIMEOUT_MS = 15000;  // loop() hang -> reset (> any blocking HTTP)

// --- Discharge load kill (MCP23017 DIS_EN) -----------------------------------
// This board has no dedicated, I2C-independent load-kill line. GPIO38, which an
// earlier design reserved for that purpose, is now the OLED reset. "All loads off" means clearing every DIS_EN on
// MCP#0 GPB, which is dischargeAllOff() in firmware_core (an I2C write). Boot-safety
// is a HARDWARE property here: the MCP powers up with its pins as inputs (high-Z)
// and external pull-downs on the DIS_EN lines hold every Q10 gate off through the
// reset/brownout window, until coreInit()->mcpInit() drives them low explicitly.
// NOTE: because the kill is now an I2C write it is NOT bus-independent; if a
// wedged-I2C backstop is needed for the severe-thermal path, wire MCP RESET to a
// spare GPIO with the DIS_EN pull-downs and assert it inside dischargeAllOff().
void loadsHardwareInit()    { /* no dedicated kill line; DIS_EN pull-downs + MCP POR hold loads off */ }
void loadsHardwareEnable()  { /* no global gate; discharge is enabled per-bay via DIS_EN */ }
void loadsHardwareDisable() {
#if !SIM_MODE
  dischargeAllOff();                // clear all DIS_EN (I2C)
#endif
}

void setup() {
  Serial.begin(115200);
  delay(2000);  // Let USB CDC enumerate + stabilize before WiFi power spike
                // hits, otherwise the CDC device can drop off the PC entirely.

  // Boot-safe "loads off" is held by the DIS_EN pull-downs + MCP power-on reset
  // until coreInit() runs, so there is nothing to force here; loadsHardwareInit()
  // is a no-op kept for call-site compatibility.
  loadsHardwareInit();
  debugFlagsLoad();                 // restore persisted DBG_* mask from NVS
  dashHostLoad();                   // restore dashboard host before any URL is built

  coreInit();                       // brings up I2C0 (MCP3428) + I2C1 (MCP23017 + OLED),
                                    // configures both expanders, all chargers/loads OFF
  Wire.setTimeOut(50);              // don't block forever on a wedged bus...
  Wire1.setTimeOut(50);             // ...on either one

  // Belt-and-suspenders: explicitly clear every DIS_EN and disable every charger,
  // even though mcpInit() already left them off. The MCP is not power-cycled on a
  // software reset, so re-asserting a known state is still worthwhile.
  for (uint8_t n = 0; n < 8; n++) setDischargeCurrent(n, 0.0f);
  chargeInit();                     // disable all TP4056 chargers (safe boot state)
  for (uint8_t n = 0; n < 8; n++) senseInit(n);   // MCP3428: no-op, kept for structure
  displayInit();
  encoderInit();
  analyzerInit();
#if STANDALONE
  resultsInit();                    // local result history (after analyzerInit -> nvsInit)
#endif
  tempInit();                        // ambient + per-bay DS18B20 sensing
  ledInit();                        // SK6812 status LEDs
#if STANDALONE
  telemetryInit();                  // WiFi only in this build: no dashboard push task
#else
  telemetryInit();                  // WiFi + dashboard push (own task)
#endif
  remoteConsoleInit();              // TCP console (needs WiFi; safe if not yet up)
  otaHttpInit();                    // HTTP update page + built-in module view
#if !STANDALONE
  barcodeInit();                    // USB HID host for the cell scanner
  // Deliberately NOT called in a STANDALONE build. EspUsbHost switches the USB
  // peripheral from Device to Host mode, which kills the CDC serial port -- the
  // reason the TCP console exists at all. With no barcode lookup to perform,
  // leaving USB in Device mode means the console works over USB again and the
  // UART0 header is optional rather than required.
#endif

  // Hang protection: the discharge cutoff is enforced in loop() (analyzerTick).
  // If loop() stalls (wedged I2C, stalled HTTP, crash) the cutoff stops running
  // and any enabled load holds. The watchdog resets the MCU on a stall; on reboot
  // the DIS_EN pull-downs re-establish loads-off before firmware runs. Only the
  // loop task is watched — the telemetry task (core 0) is allowed to block on HTTP.
#if defined(ESP_ARDUINO_VERSION_MAJOR) && ESP_ARDUINO_VERSION_MAJOR >= 3
  esp_task_wdt_config_t wdtCfg = { .timeout_ms = WDT_TIMEOUT_MS, .idle_core_mask = 0, .trigger_panic = true };
  esp_task_wdt_reconfigure(&wdtCfg);
#else
  esp_task_wdt_init(WDT_TIMEOUT_MS / 1000, true);
#endif
  esp_task_wdt_add(NULL);

  // Loads sit off here (all DIS_EN low). setDischargeCurrent() drives DIS_EN per
  // bay from now on; on a later reset the MCP outputs go high-Z and the DIS_EN
  // pull-downs re-assert loads-off before this code runs again.

  consolePrintf("Analyzer ready. Commands: c<n> capacity, r<n> dcir, s<n> stop (n=1..8)\n");
}

void loop() {
  esp_task_wdt_reset();             // feed the hang-protection watchdog
#if SIM_MODE
  simModelTick();                   // advance simulated cells before sampling
#endif
  // encoderPoll() now runs in its own high-frequency task on Core 0, spawned
  // by encoderInit(). Do not call it here -- the loop() cadence is too slow.
  analyzerTick();                   // advance one cell's state machine
  ledTick();                        // step the status LEDs round-robin
#if !STANDALONE
  barcodeTick();                    // service a completed barcode scan
#endif
  calibrationTick();                // advances the gain sweep / runs a short cal inline

  static uint32_t lastDisp = 0;
  if (millis() - lastDisp > 60) {   // ~16 Hz refresh
    lastDisp = millis();
    displayUpdate();
  }

  static uint32_t lastTempScan = 0;
  if (millis() - lastTempScan > 1000) {  // 1 Hz: temps change slowly, but the rate-of-rise
    lastTempScan = millis();             // runaway watch (now the sole thermal interlock) wants
    tempScan();                      // ~1 Hz samples. The DS18B20 driver self-paces internally.
  }

  handleSerial();                   // test control (USB/UART)
  remoteConsoleTick();              // test control + log streaming (TCP)
  otaHttpTick();                    // firmware update server + deferred reboot
}
