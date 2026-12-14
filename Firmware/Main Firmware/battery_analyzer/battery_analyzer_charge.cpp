/*
 * 8-Cell Li-Ion Battery Analyzer — TP4056 Charge Control  (ESP32-S3 variant)
 * =========================================================================
 * Each bay charges with a standalone TP4056 module whose float voltage (4.2 V)
 * and current (Rprog) are FIXED in hardware — there is nothing to program over
 * I2C. Charge is simply switched on and off, and monitored through one status
 * line:
 *
 *   ENABLE : MCP#0 GPA -> CHG_EN[cell]   (gates the TPS22918 feeding the module)
 *   STATUS : MCP#1 GPA -> CHRG[cell]     (TP4056 pin 7, low while charging;
 *            read via mcpReadCharging(), which returns true = charging)
 *
 * Both live in firmware_core (which owns the MCP#0 output cache); this file is
 * pure policy on top of them.
 *
 * CONSEQUENCES for the scheduler (the charge model changed under it):
 *   - `volts`/`amps` passed to chargeBegin are ADVISORY. The TP4056 always does
 *     its own 4.2 V CV at its Rprog current. A charge TARGET below 4.2 V (storage
 *     charge to ~3.86 V, or the self-discharge pre-charge) CANNOT be delegated to
 *     the charger — the scheduler must watch cell V and call chargeEnd() when the
 *     target is reached. A full charge (4.2 V) terminates on its own (CHRG clears).
 *   - There is no rich fault register. chargePoll reports IDLE / ACTIVE / DONE
 *     only; over-voltage, stuck-charge and over-temp faults are the scheduler's
 *     job (voltage + timeout) and the DS18B20 thermal watch — not here.
 */

#include <Arduino.h>
#include "battery_analyzer.h"

#if !SIM_MODE   // real TP4056 driver — simulation provides stand-ins (battery_analyzer_sim.cpp)

static bool chargeOn[8]   = {false};   // did firmware enable this bay's charger
static bool chargeSeen[8] = {false};   // have we observed CHRG active since enabling
static uint8_t chgDoneStreak[8] = {0}; // consecutive at-float polls (voltage fallback)
static uint8_t chgOffStreak[8]  = {0}; // consecutive CHRG-inactive polls after latching
static uint32_t chgStartMs[8]   = {0}; // when this bay's charger was enabled
static bool     chgOpenWarned[8] = {false}; // "CHRG line looks open" logged for this charge

// Did the charge actually START?  Evaluated only while CHRG has never read active.
//
// CHRG alone cannot tell "the module is not charging" from "the module is charging
// but its CHRG signal never reaches the MCP" -- both read inactive. The TP4056 PROG
// pin is a SEPARATE measurement of the real current, so the two together can:
//
//   no current  + CHRG never active -> the bay is not charging at all (no input
//                                      power, enable / load switch, dead module).
//                                      Stop now with a charger fault on the BAY.
//                                      Before this, nothing ended such a charge but
//                                      the 6 h timeout -- which reports code 9 "Not
//                                      Holding Charge" and blames a good CELL.
//   real current + CHRG never active -> charging normally, but the CHRG line is open
//                                      between module and MCP (bay 3 on 2026-09-23:
//                                      0.771 A, red LED lit, read=0). Warn once, with
//                                      where to look. The charge is fine; the 4.10 V
//                                      voltage fallback will end it.
//
// 60 s is long enough for the reading to settle and short enough to catch a dead
// bay before it wastes a session. Uncalibrated charge gain barely matters here: the
// question is "zero or not", and 50 mA / 200 mA sit far either side of it. A deeply
// flat cell is trickle-charged at ~C/10 with CHRG ACTIVE, so it never reaches this.
static const uint32_t CHG_START_CHECK_MS = 60000;
static const float    CHG_NO_CURRENT_MA  = 50.0f;
static const float    CHG_OPEN_WARN_MA   = 200.0f;

// Plausibility window for a requested target. The TP4056 clamps to its own 4.2 V
// regardless; this only rejects a nonsensical request.
static const float CHG_VMIN = 3.40f;
static const float CHG_VMAX = 4.25f;

void chargeInit() {
  for (uint8_t n = 0; n < 8; n++) {
    mcpChargeEnable(n, false);
    chargeOn[n]   = false;
    chargeSeen[n] = false;
  }
}

// Enable charging on `cell`. volts is sanity-checked only; amps is ignored (fixed
// by the module's Rprog). Returns false only on a nonsensical request.
bool chargeBegin(uint8_t n, float volts, float /*amps*/) {
  if (n > 7) return false;
  if (volts < CHG_VMIN || volts > CHG_VMAX) return false;
  chargeSeen[n]    = false;
  chgDoneStreak[n] = 0;
  chgOffStreak[n]  = 0;
  chgStartMs[n]    = millis();
  chgOpenWarned[n] = false;
  chargeOn[n]      = true;
  mcpChargeEnable(n, true);
  return true;
}

void chargeEnd(uint8_t n) {
  if (n > 7) return;
  mcpChargeEnable(n, false);
  chargeOn[n]     = false;
  chargeSeen[n]   = false;
  chgOffStreak[n] = 0;
}

// Infer status from the single CHRG line:
//   not enabled                       -> IDLE
//   enabled, CHRG active              -> ACTIVE   (latches "seen charging")
//   enabled, CHRG inactive, not-yet-seen -> ACTIVE (ramp-up; avoids a false DONE at t0)
//   enabled, CHRG inactive, was-active   -> DONE   (TP4056 terminated)
//
// Fallback: a cell that is already at float voltage when the charge starts can
// terminate before the first poll ever observes CHRG active, so chargeSeen never
// latches and the bay would sit in ACTIVE until the 6 h timeout. If CHRG reads
// inactive AND the cell is at/above the float threshold for several consecutive
// polls, treat it as DONE even without the latch. The consecutive-poll
// requirement keeps a momentary reading from ending a real charge early.
static const float    CHG_DONE_V     = 4.10f;   // at/above this = effectively full
static const uint8_t  CHG_DONE_POLLS = 3;       // consecutive polls required

ChargeStatus chargePoll(uint8_t n) {
  if (n > 7)       return CHG_FAULT;
  if (!chargeOn[n]) return CHG_IDLE;

  bool active = mcpReadCharging(n);
  if (g_debugFlags & DBG_CHARGE) {
    static uint32_t lastDbg[8] = {0};
    if (millis() - lastDbg[n] > 10000) {   // once per 10 s per bay
      lastDbg[n] = millis();
      consolePrintf("[chrg] cell %u: read=%d seen=%d streak=%u off=%u/%u\n",
                    n + 1, active ? 1 : 0, chargeSeen[n] ? 1 : 0,
                    chgDoneStreak[n], chgOffStreak[n], CHG_DONE_POLLS);
    }
  }
  if (active) {
    chargeSeen[n]    = true;
    chgDoneStreak[n] = 0;
    chgOffStreak[n]  = 0;                 // any active read resets the run
    return CHG_ACTIVE;
  }

  // CHRG inactive from here on.
  //
  // DEBOUNCED. This used to declare CHG_DONE on a SINGLE inactive read once
  // chargeSeen had latched, so one glitched sample ended the charge outright.
  // Observed repeatedly: charges stopping hundreds of millivolts below target --
  // 3.535 V against a 4.000 V target on a cell that had just delivered 3207 mAh,
  // and earlier a 79 mAh "capacity" that was really a six-minute charge. Both
  // were read as failing cells for a while.
  //
  // The 100k CHRG series resistor made this input indeterminate and was the first
  // cause; 1k fixed the DC level. What remains is noise -- the same coupling that
  // makes the LEDs flicker when a bay terminal is touched can flip one sample.
  //
  // Requiring CHG_DONE_POLLS consecutive inactive reads costs about three seconds
  // on a real termination and rejects isolated glitches. Note the OPPOSITE
  // direction was already debounced (the voltage fallback below), so this only
  // removes an asymmetry that had no reason to exist.
  if (chargeSeen[n]) {
    chgDoneStreak[n] = 0;
    if (chgOffStreak[n] < 255) chgOffStreak[n]++;
    if (chgOffStreak[n] < CHG_DONE_POLLS) return CHG_ACTIVE;   // await confirmation
    return CHG_DONE;
  }

  // Never saw CHRG active -- check the voltage fallback.
  float i_mA = 0.0f, v_V = 0.0f;
  bool senseOk = senseRead(n, i_mA, v_V);   // kept: the start checks below need it
  if (senseOk && v_V >= CHG_DONE_V) {
    if (chgDoneStreak[n] < 255) chgDoneStreak[n]++;
    if (chgDoneStreak[n] >= CHG_DONE_POLLS) {
      // Deliberately NOT behind DBG_CHARGE: this fires at most once per charge
      // and it changes how that cycle's energy figures should be read (a charge
      // that ended this way may have accumulated almost no energyChargeWh, which
      // makes round-trip efficiency meaningless). Worth keeping in the normal log.
      consolePrintf("[chrg] cell %u: CHRG never latched but cell at %.3f V -- "
                    "treating as DONE (voltage fallback)\n", n + 1, v_V);
      chargeSeen[n] = true;                 // latch so later polls take the fast path
      return CHG_DONE;
    }
  } else {
    chgDoneStreak[n] = 0;

    // Charge-start checks (see CHG_START_CHECK_MS above). Only below the voltage
    // fallback threshold -- a cell at 4.10 V or more is handled by the fallback
    // within three polls -- and only when the voltage read itself SUCCEEDED, so a
    // failed I2C read can never be turned into a fault.
    //
    // cells[].current_mA is the calibrated PROG reading the tile shows, refreshed
    // right after each poll, so it is at most one poll old here. Negative while
    // charging, hence the magnitude.
    uint32_t onFor = millis() - chgStartMs[n];
    if (senseOk && onFor > CHG_START_CHECK_MS) {
      float iA = fabsf(cells[n].current_mA);
      if (iA < CHG_NO_CURRENT_MA) {
        consolePrintf("[chrg] cell %u: charging enabled for %lus but NO charge current "
                      "(%.0f mA) and CHRG never active -- this bay's charger is not "
                      "charging (input power, enable/load switch, or the module). "
                      "Stopping with Charger Fault (bay); the cell is not blamed.\n",
                      n + 1, (unsigned long)(onFor / 1000UL), iA);
        return CHG_FAULT;
      }
      if (iA > CHG_OPEN_WARN_MA && !chgOpenWarned[n]) {
        chgOpenWarned[n] = true;
        consolePrintf("[chrg] cell %u: charging at %.2f A but CHRG has NEVER read active "
                      "-- the CHRG line to the MCP looks open. Check this bay's R4 and its "
                      "wiring. The charge is fine and will end on the 4.10 V fallback.\n",
                      n + 1, iA / 1000.0f);
      }
    }
  }
  return CHG_ACTIVE;
}

#endif // !SIM_MODE
