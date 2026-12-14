/*
 * 8-Cell Li-Ion Battery Analyzer — Per-channel calibration
 * --------------------------------------------------------
 * Three independent corrections, each producing per-channel constants that are
 * applied in the live measurement path:
 *
 *   CURRENT OFFSET  (current_offset_mA[ch])  — subtracted from every shunt read
 *   CURRENT GAIN    (current_gain[ch])       — multiplied after offset subtraction
 *   TEMP OFFSET     (temp_offset_C[ch])    — added to every temperature read
 *
 * The corrections are stored in NVS as the device's authoritative copy; results
 * are also POSTed to the dashboard for visibility / drift history. The dashboard
 * triggers a routine by setting tblcdunit.PendingCalibration; update_unit_data.php
 * surfaces it as a 21xx/22xx/23xx code on the next telemetry response, which
 * parseCommands converts into a requestCalibration() call.
 */

#include <Arduino.h>
#include <HTTPClient.h>
#include <WiFi.h>              // WiFi.status() gate on calibration posts
#include <Preferences.h>
#include <time.h>
#include "esp_task_wdt.h"          // feed the watchdog during long blocking cal loops
#include "battery_analyzer.h"

// ---- Public correction tables (read by senseRead and tempScan) ----
float current_offset_mA[8] = {0,0,0,0,0,0,0,0};
float current_gain[8]       = {1.0f,1.0f,1.0f,1.0f,1.0f,1.0f,1.0f,1.0f};
float temp_offset_C[9]   = {0,0,0,0,0,0,0,0,0};   // [0..7] cells, [8] ambient
// Per-bay charge-current (TP4056 PROG sense) calibration, applied by the
// scheduler's PH_CHARGE poll (see battery_analyzer.h).
float charge_offset_mA[8] = {0,0,0,0,0,0,0,0};
float charge_gain[8]      = {1.0f,1.0f,1.0f,1.0f,1.0f,1.0f,1.0f,1.0f};
// Per-holder DCIR contact-resistance offset + re-seat spread (read by the
// scheduler's DCIR path; written by recordHolderSample).
#if STANDALONE
void calRefLoad();                 // defined below, used by nvsLoadCalibration()
#endif

float holder_contact_mOhm[8]        = {0,0,0,0,0,0,0,0};
float holder_contact_spread_mOhm[8] = {0,0,0,0,0,0,0,0};

// ---- Routing ----
static const uint8_t CAL_NVS_VERSION = 4;   // v2 holder offsets; v3 charge PROG cal;
                                            // v4 renames the temp-trim key ntc_off -> temp_off

// Per-holder re-seat sample ring. Each characterization click appends one
// measurement; mean + spread are computed over the buffer so the dashboard can
// show "18 +/- 6 mOhm". RAM-only: run a characterization session (re-seat 3-5x)
// in one sitting -- a reboot starts the ring fresh, but the stored mean/spread
// stay in force as the correction until overwritten.
static const uint8_t HOLDER_CAL_SAMPLES = 5;
static float   holdSamp[8][HOLDER_CAL_SAMPLES];
static uint8_t holdSampCount[8] = {0,0,0,0,0,0,0,0};
static uint8_t holdSampHead[8]  = {0,0,0,0,0,0,0,0};
static volatile uint8_t calReq = 0;              // 0 none / 1 cur_zero / 2 cur_gain / 3 temp_offset / 4 charge_zero
static volatile bool    calRunning = false;      // true from the start of a calibration until it
                                                 // finishes — including the whole non-blocking
                                                 // current-gain sweep, not just an inline routine

void requestCalibration(uint8_t kind) {
  if (kind >= 1 && kind <= 4) calReq = kind;
}
// True from the moment a unit cal is queued until its blocking routine returns —
// used to hold off a Reset Unit reboot until the cal finishes.
bool calibrationActive() { return calReq != 0 || calRunning; }

// ---- NVS persistence ----
// Calibration delivery state -- declared here because nvsLoadCalibration()
// below sets it for the boot resync. The logic lives with calSubmit().
enum : uint8_t {
  CP_CUR_ZERO = 0,     // kind 1
  CP_CUR_GAIN = 1,     // kind 2
  CP_TEMP     = 2,     // kind 3 (9 channels, ambient last)
  CP_HOLDER   = 3,     // kind 4 (+ spread stored as kind 5)
  CP_CHARGE   = 4,     // kind 6 (+ gain stored as kind 7)
  CP_COUNT    = 5
};
static const char* const CP_NAME[CP_COUNT] = {
  "current zero", "current gain", "temperature offset",
  "holder contact", "charge offset/gain"
};
#if !STANDALONE
static uint8_t  calPostPending = 0;              // one bit per CP_* item
static uint16_t calPostTries[CP_COUNT] = {0};    // consecutive failures per item
#endif
static uint32_t calNextTryMs = 0;                // earliest time calRetryTick may post

void nvsLoadCalibration() {
  Preferences p;
  if (!p.begin("batterylab_cal", true)) return;
  uint8_t ver = p.getUChar("ver", 0);
  if (ver == 0) { p.end(); return; }            // nothing stored yet
  // Forward-compatible: load whatever keys exist; getBytes() leaves the buffer
  // (and thus the default) untouched when a key is absent. A v1 store loads the
  // current/temperature tables and leaves holder offsets at 0 until characterized.
  p.getBytes("cur_off",  current_offset_mA, sizeof(current_offset_mA));
  p.getBytes("cur_gn" , current_gain,      sizeof(current_gain));

  // Temperature trim. The key was renamed "ntc_off" -> "temp_off" in v4, when the
  // NTC-era names were retired (there are no NTCs on this board; the sensors are
  // DS18B20s). Read the new key first; fall back to the legacy key for a store
  // written before the rename, so an existing calibration is NOT silently lost
  // and reset to zero. The value is rewritten under the new key on the next
  // nvsStoreCalibration(), so the fallback stops firing once anything is saved.
  if (ver >= 4) {
    p.getBytes("temp_off", temp_offset_C, sizeof(temp_offset_C));
  } else if (p.isKey("ntc_off")) {
    p.getBytes("ntc_off",  temp_offset_C, sizeof(temp_offset_C));
    consolePrintf("[cal] migrated temperature offsets from the legacy \"ntc_off\" key");
  }
  if (ver >= 2) {
    p.getBytes("hold_mO", holder_contact_mOhm,        sizeof(holder_contact_mOhm));
    p.getBytes("hold_sp", holder_contact_spread_mOhm, sizeof(holder_contact_spread_mOhm));
  }
  if (ver >= 3) {
    p.getBytes("chg_off", charge_offset_mA, sizeof(charge_offset_mA));
    p.getBytes("chg_gn",  charge_gain,      sizeof(charge_gain));
  }
  p.end();
  consolePrintf("[cal] loaded from NVS\n");
#if STANDALONE
  // Restore the operator-supplied reference value too. Separate key, separate
  // call, because it is not part of the calibration vectors -- it is an INPUT
  // to the routines that produce them.
  calRefLoad();
#else
  // Push the device's calibration to the dashboard once per boot -- see the note
  // above calSubmit(). Delivered by calRetryTick() as soon as WiFi is up.
  calPostPending = (uint8_t)((1u << CP_COUNT) - 1);
#endif
}

static void nvsStoreCalibration() {
  Preferences p;
  if (!p.begin("batterylab_cal", false)) return;
  p.putUChar("ver", CAL_NVS_VERSION);
  p.putBytes("cur_off",  current_offset_mA, sizeof(current_offset_mA));
  p.putBytes("cur_gn" , current_gain,      sizeof(current_gain));
  p.putBytes("temp_off", temp_offset_C,  sizeof(temp_offset_C));
  // The legacy "ntc_off" key is deliberately NOT removed. Leaving it costs 36
  // bytes of NVS and means a rollback to pre-v4 firmware still finds its trim
  // rather than coming up with every offset at zero. Remove it once the board
  // is out of testing and rollback no longer matters.
  p.putBytes("hold_mO",  holder_contact_mOhm,        sizeof(holder_contact_mOhm));
  p.putBytes("hold_sp",  holder_contact_spread_mOhm, sizeof(holder_contact_spread_mOhm));
  p.putBytes("chg_off",  charge_offset_mA, sizeof(charge_offset_mA));
  p.putBytes("chg_gn",   charge_gain,      sizeof(charge_gain));
  p.end();
  // Stamp the calibration epoch through its single owner in console.cpp,
  // which also keeps the read cache truthful. Writing the NVS key directly
  // from here would leave that cache holding the previous value until the
  // next reboot, and the dashboard would attribute fresh readings to the
  // OLD calibration -- the exact confusion this feature exists to prevent.
  calEpochStamp();
}

// ---- Server I/O ----
// Paths to the calibration endpoints (must match the dashboard deployment).
static const char* CAL_REQ_PATH    = DASH_BASE "/get_calibration_request.php";
static const char* CAL_SUBMIT_PATH = DASH_BASE "/submit_calibration.php";

#if STANDALONE
// The calibration routines need a REFERENCE VALUE supplied by the operator: the
// known internal resistance of a reference cell (holder characterization, mOhm),
// a known current through the loads (current gain, A), or a known ambient
// temperature (temp offset, C). A dashboard build types that figure into
// CalibrationReference and serves it from get_calibration_request.php; with no
// dashboard it lives here instead, in the same NVS namespace as the rest of the
// calibration, settable from the console with `ref <value>`.
//
// ONE value serves all three kinds, exactly as the dashboard field did: the
// operator sets it immediately before starting the routine that consumes it.
// No range check is applied here beyond rejecting a negative, because the three
// consumers want wildly different windows (0.05-1.50 A, 5-60 C, 5-200 mOhm) and
// each already validates and reports its own. Checking an mOhm window here
// would have silently rejected every legitimate current reference.
//
// Kept as a runtime value rather than a #define because it changes with every
// reference cell and every routine; reflashing to characterize a holder would
// be absurd. 0 means "not set", and each consumer rejects it with its own
// message, so an operator who forgets gets told rather than writing a garbage
// offset.
static float g_calRef = 0.0f;

float calRefGet() { return g_calRef; }

bool calRefSet(float v) {
  if (v < 0.0f) return false;
  g_calRef = v;
  Preferences p;
  if (p.begin("batterylab_cal", false)) {
    p.putFloat("cal_ref", v);
    p.end();
  }
  consolePrintf("[cal] reference value set to %.4f "
                "(interpreted as A, C or mOhm by whichever routine runs next)%s\n",
                (double)v, v == 0.0f ? " -- cleared" : "");
  return true;
}

void calRefLoad() {
  Preferences p;
  if (!p.begin("batterylab_cal", true)) return;
  g_calRef = p.getFloat("cal_ref", 0.0f);
  p.end();
  if (g_calRef > 0.0f)
    consolePrintf("[cal] reference value %.4f restored\n", (double)g_calRef);
}

static float fetchCalReference() { return g_calRef; }

#else
static float fetchCalReference() {
  HTTPClient http;
  char url[256];
  snprintf(url, sizeof(url), "http://%s%s?UH=%s&CD=%d",
           dashHost(), CAL_REQ_PATH, USER_HASH, CD_UNIT_ID);
  http.begin(url);
  float ref = 0.0f;
  if (http.GET() == 200) ref = http.getString().toFloat();
  http.end();
  return ref;
}
#endif

// ---------------------------------------------------------------------------
// Delivering calibration to the dashboard -- checked, retried, resynced at boot
// ---------------------------------------------------------------------------
// All three posts below used to call http.GET() and throw the result away. The
// value was already saved in NVS, so the DEVICE was always right -- but if the
// post failed (a -11 read timeout, the dashboard restarting, WiFi dropping) the
// dashboard's copy in tblunitcalibration silently kept the OLD value, while the
// log reported the new gain as though everything had worked.
//
// Now each post is CHECKED -- HTTP 200 and a body starting "S0", which is what
// submit_calibration.php returns on success. A failure is logged and held in
// calPostPending, and calRetryTick() re-sends it, one item at a time, every 30 s
// while WiFi is up. Re-sending is safe: each post carries the FULL current vector
// from RAM and the server REPLACEs by (unit, kind, channel), so a retry simply
// delivers the latest values.
//
// BOOT RESYNC: nvsLoadCalibration() marks everything pending, so every boot pushes
// the device's calibration to the dashboard once. That covers a reboot while a
// retry is still waiting (the pending set is RAM only), and it is always correct
// because nothing reads calibration BACK from the dashboard -- the device is the
// only source of truth. An NVS wipe would therefore show on the dashboard as
// defaults instead of hiding behind stale values.

#if !STANDALONE
// One GET to submit_calibration.php. True only if the server says it stored it.
// codeOut: the HTTP code, -4 for no WiFi, or 1000 for "reached PHP but refused".
static bool calSubmit(const char* url, int &codeOut) {
  codeOut = 0;
  if (WiFi.status() != WL_CONNECTED) { codeOut = -4; return false; }
  HTTPClient http;
  // Bounded, because this runs in loop() alongside the thermal watch: a dead
  // dashboard must cost a few seconds, not the library's default wait.
  http.setConnectTimeout(2000);
  http.setTimeout(3000);
  http.begin(url);
  int code = http.GET();
  bool ok = false;
  if (code == 200) {
    String body = http.getString();
    body.trim();
    ok = body.startsWith("S0");
    if (!ok) code = 1000;
  }
  http.end();
  codeOut = code;
  return ok;
}

// Record one attempt's outcome. Logs the FIRST failure, every 10th after that,
// and the recovery -- visible without flooding the log while a dashboard is down.
// Always printed (not behind DBG_INFO): calibration results are in the category
// that must never be silenced.
static void calPostOutcome(uint8_t item, bool ok, int code) {
  const uint8_t bit = (uint8_t)(1u << item);
  if (ok) {
    if (calPostTries[item] > 0)
      consolePrintf("[cal] %s delivered to the dashboard after %u failed attempt(s)\n",
                    CP_NAME[item], (unsigned) calPostTries[item]);
    calPostPending &= (uint8_t) ~bit;
    calPostTries[item] = 0;
    return;
  }
  calPostPending |= bit;
  // ANY failure starts the 30 s back-off, including one inside a calibration
  // routine -- otherwise calRetryTick would fire again on the very next pass and
  // block for another few seconds straight after the first failure.
  calNextTryMs = millis() + 30000UL;
  if (calPostTries[item] < 0xFFFF) calPostTries[item]++;
  if (calPostTries[item] == 1 || calPostTries[item] % 10 == 0) {
    if (code == 1000)
      consolePrintf("[cal] %s REFUSED by the dashboard (attempt %u) -- saved on the "
                    "device; retrying every 30 s\n", CP_NAME[item], (unsigned) calPostTries[item]);
    else
      consolePrintf("[cal] %s NOT delivered to the dashboard (HTTP %d, attempt %u) -- "
                    "saved on the device; retrying every 30 s\n",
                    CP_NAME[item], code, (unsigned) calPostTries[item]);
  }
}

static bool postCalibrationResults(uint8_t kind, uint8_t channels) {
  char url[1024];
  int p = snprintf(url, sizeof(url),
    "http://%s%s?UH=%s&CD=%d&K=%u",
    dashHost(), CAL_SUBMIT_PATH, USER_HASH, CD_UNIT_ID, kind);
  for (uint8_t i = 0; i < channels && p < (int)sizeof(url) - 32; i++) {
    float v = (kind == 1) ? current_offset_mA[i]
            : (kind == 2) ? current_gain[i]
                          : temp_offset_C[i];
    p += snprintf(url + p, sizeof(url) - p, "&V%u=%.6f", i, v);
  }
  int code; bool ok = calSubmit(url, code);
  calPostOutcome((uint8_t)(kind - 1), ok, code);   // kinds 1..3 -> CP_CUR_ZERO..CP_TEMP
  return ok;
}

// Post all 8 holders' mean + spread to the dashboard (kind 4). One holder is
// updated per characterization, but posting the full vector keeps the dashboard
// copy authoritative without a per-holder protocol. submit_calibration.php stores
// V<i> under kind 4 (mean) and S<i> under kind 5 (spread).
static bool postHolderResults() {
  char url[1024];
  int p = snprintf(url, sizeof(url),
    "http://%s%s?UH=%s&CD=%d&K=4",
    dashHost(), CAL_SUBMIT_PATH, USER_HASH, CD_UNIT_ID);
  for (uint8_t i = 0; i < 8 && p < (int)sizeof(url) - 40; i++)
    p += snprintf(url + p, sizeof(url) - p, "&V%u=%.3f&S%u=%.3f",
                  i, holder_contact_mOhm[i], i, holder_contact_spread_mOhm[i]);
  int code; bool ok = calSubmit(url, code);
  calPostOutcome(CP_HOLDER, ok, code);
  return ok;
}

// Post all 8 bays' charge-current zero offset (mA) + charge gain to the dashboard
// under kind 6. Like the holder post, one bay is updated per event but the whole
// vector is sent so the dashboard copy stays authoritative. submit_calibration.php
// stores V<i> (offset) and G<i> (gain) under kind 6.
static bool postChargeResults() {
  char url[1024];
  int p = snprintf(url, sizeof(url),
    "http://%s%s?UH=%s&CD=%d&K=6",
    dashHost(), CAL_SUBMIT_PATH, USER_HASH, CD_UNIT_ID);
  for (uint8_t i = 0; i < 8 && p < (int)sizeof(url) - 48; i++)
    p += snprintf(url + p, sizeof(url) - p, "&V%u=%.3f&G%u=%.4f",
                  i, charge_offset_mA[i], i, charge_gain[i]);
  int code; bool ok = calSubmit(url, code);
  calPostOutcome(CP_CHARGE, ok, code);
  return ok;
}

// Re-send whatever is still pending. One item per call: 30 s after a failure,
// 1 s after a success -- so a backlog clears quickly once the dashboard is back,
// while a dead one costs at most one bounded attempt every 30 s.
static void calRetryTick() {
  if (!calPostPending || WiFi.status() != WL_CONNECTED) return;
  if ((int32_t)(millis() - calNextTryMs) < 0) return;
  for (uint8_t k = 0; k < CP_COUNT; k++) {
    if (!(calPostPending & (1u << k))) continue;
    bool ok;
    switch (k) {
      case CP_CUR_ZERO: ok = postCalibrationResults(1, 8); break;
      case CP_CUR_GAIN: ok = postCalibrationResults(2, 8); break;
      case CP_TEMP:     ok = postCalibrationResults(3, 9); break;
      case CP_HOLDER:   ok = postHolderResults();          break;
      default:          ok = postChargeResults();          break;
    }
    if (ok) calNextTryMs = millis() + 1000UL;     // a failure already set 30 s
    return;
  }
}
#else
// ---------------------------------------------------------------------------
// STANDALONE: no dashboard to deliver calibration to
// ---------------------------------------------------------------------------
// A dashboard build posts every calibration vector to submit_calibration.php,
// checks the reply, and retries failures from calRetryTick(). The DEVICE was
// always the source of truth -- nothing is ever read back -- so removing the
// transport loses no calibration data: the values still live in NVS exactly as
// before and nvsLoadCalibration() restores them at boot.
//
// These are stubs rather than guarded call sites because the posts are invoked
// from eight places inside the routines themselves (after a zero, after a gain
// sweep, after a holder sample, and so on). Stubbing keeps those routines
// byte-identical between the two builds, so a change to a calibration routine
// cannot accidentally apply to only one of them.
static bool postCalibrationResults(uint8_t, uint8_t) { return true; }
static bool postHolderResults()                      { return true; }
static bool postChargeResults()                      { return true; }
static void calRetryTick()                           { }
#endif  // !STANDALONE

// Put a bay's charge gain back to the default 1.0000 -- bay 0-7, or 0xFF for all.
//
// For discarding a result that is known to be bad without wiping everything else.
// Before this the only ways back were re-running the calibration (which fails the
// same way while the bay's fault persists -- bay 8, whose truncated charges
// produced 1.2910) or erasing NVS, which also takes the DS18B20 bay map, every
// other calibration value, WiFi and the dashboard address with it.
//
// Only the GAIN is reset. The charge zero offset is a separate calibration with a
// separate procedure and is left alone. Saving stamps a new calibration epoch --
// correct, since the calibration did change -- and the dashboard is updated through
// the same checked, retried post as a real calibration result.
bool calChargeGainReset(uint8_t bay) {
  if (calibrationActive()) return false;     // never under a running routine
  if (bay == 0xFF) {
    for (uint8_t i = 0; i < 8; i++) charge_gain[i] = 1.0f;
  } else if (bay < 8) {
    charge_gain[bay] = 1.0f;
  } else {
    return false;
  }
  nvsStoreCalibration();
  if (bay == 0xFF)
    consolePrintf("[chgcal] all bays: charge_gain reset to 1.0000 (default)\n");
  else
    consolePrintf("[chgcal] bay %u: charge_gain reset to 1.0000 (default)\n", bay + 1);
  postChargeResults();
  return true;
}

// ---- Routines ----
// Each routine works against the RAW measurement (existing offset/gain undone
// inline) so re-running the same calibration converges rather than compounding.

// Raw shunt-current readback that bypasses our offset/gain correction.
//   raw_mA = corrected_mA / gain + offset
static bool ina_read_raw(uint8_t n, float &raw_mA) {
  float c_mA, v_V;
  if (!senseRead(n, c_mA, v_V)) return false;
  raw_mA = c_mA / current_gain[n] + current_offset_mA[n];
  return true;
}

// Current-ZERO calibration cannot be measured on this board, so it is defined
// instead of sampled.
//
// The 3.0 R discharge load doubles as the current shunt, so there is no
// operating point with the sense path energised and zero current through it:
//   load ON  -> current flows by definition, so it isn't a zero reading
//   load OFF -> no drop across the load, the sense node is pulled to full cell
//               voltage, and the undivided ADC channel CLIPS at ~2.048 V
// This routine used to average 60 samples with the load off, which sampled that
// clipped state and stored ~500-600 mA as the "zero offset". That offset is then
// subtracted from every real discharge reading, so running this calibration on
// this hardware actively corrupted current measurement, capacity integration and
// DCIR rather than improving them.
//
// The true zero is structural: load open == 0.000 A, and senseRead() now returns
// exactly that. So the correct offset is 0. We write 0, persist it, and say why.
// If the shunt channels ever get the divider the cell channels have, this can go
// back to being a real measurement.
static void runIna_Zero() {
  for (uint8_t n = 0; n < 8; n++) current_offset_mA[n] = 0.0f;
  consolePrintf("[cal] current zero: offsets set to 0.000 mA by definition -- the "
                 "3R load doubles as the shunt, so a zero-current reading cannot be "
                 "taken (see runIna_Zero in battery_analyzer_calibration.cpp)");
  displayMessage("Current zero", "Set to 0 (by design)", 2500);
  nvsStoreCalibration();
  postCalibrationResults(1, 8);
}

// Current-GAIN calibration. Unlike the zero, this one IS measurable -- but only
// with the load engaged, because the 3.0 R load doubles as the shunt and
// senseRead() reports 0 mA whenever it is open.
//
// This routine previously sampled without commanding the load on. Before the
// senseRead clamp that produced a clipped, meaningless reading which was then
// baked into current_gain; after the clamp it would read a clean 0 mA and
// silently skip every bay (the adj > 50 mA guard). Either way it never
// calibrated anything. The load is now switched on for the duration.
//
// SAFETY: this pulls ~1.2 A per bay through real cells for ~3 s each. The loads
// are switched on one bay at a time and turned off again before moving on, so
// only one is ever conducting, and every bay is force-cleared at the end even
// if a read fails partway.
// HOW TO OBTAIN THE REFERENCE (no bench supply needed)
//   The 3.0 R load is also the shunt, so you can measure the real current with
//   nothing but a DMM -- no need to break into the circuit:
//     1. Board unpowered, cell out: measure the load resistor's ACTUAL value.
//        Null the probe leads first (short them, note the 0.1-0.3 R reading and
//        subtract it, or use REL). On a 3 R part unnulled leads are a 5-10%
//        error and would dominate everything else here.
//     2. Cell in, discharge running: measure DC volts across that same resistor,
//        a few seconds in so the reading is stable.
//     3. reference = V_measured / R_measured, entered on the dashboard in AMPS.
//   Expect ~1.2 A (3.7 V / 3.0 R). Accuracy lands within a few percent; the
//   limit is the resistor drifting as it warms (~4.4 W). To tighten it, re-measure
//   R immediately after a run while the part is still hot and use that value.
//
// ⚠ ONE REFERENCE IS APPLIED TO ALL EIGHT BAYS.
//   This routine sweeps bay 1..8 and divides the same ref_mA into each bay's
//   measurement. Current here is Vcell/3.0, so cells at different states of
//   charge draw different currents and a single reference is only right for the
//   bay it was measured on. Load eight cells at CLOSELY MATCHED voltage --
//   freshly charged and rested is easiest -- and take the reference measurement
//   at that same voltage. They then track within about 1%. Calibrating with
//   mismatched cells bakes their voltage spread into the gains as if it were
//   channel error.
// ---------------------------------------------------------------------------
// Current-GAIN calibration — NON-BLOCKING
// ---------------------------------------------------------------------------
// Measurable only with the load engaged, because the 3.0 R load doubles as the
// shunt and senseRead() reports 0 mA whenever it is open.
//
// WHY THIS IS A STATE MACHINE. It used to be a straight loop: 8 bays x 60
// samples x (two ~70 ms MCP3428 one-shot conversions + a 50 ms delay), which is
// roughly 90 SECONDS of solid blocking inside loop(). Everything sharing
// loopTask stalled for the duration -- the OLED, the LEDs, the cell state
// machines, the serial and TCP consoles, the OTA server, and (the one that
// actually matters) the 1 Hz tempScan() that carries the thermal-runaway watch.
// Suspending the sole thermal interlock for a minute and a half while ~1.2 A
// flows through a cell is not a good trade for tidier code.
//
// Now one sample is taken per loop() pass. A pass costs ~140 ms (the two ADC
// conversions), so the display drops to ~7 Hz and the thermal watch still runs
// at its 1 Hz cadence throughout. Sample count is 20 rather than 60: the
// explicit 50 ms delay is gone (the conversion polling already paces the loop
// far past any settling requirement) and 20 averaged 16-bit reads is ample for
// a gain constant. Total is now ~23 s instead of ~90 s, and nothing freezes.
//
// SAFETY: ~1.2 A per bay, one bay at a time, load cleared before moving on and
// force-cleared on completion. analyzerTick() is held off for the whole run (it
// early-returns on calibrationActive()) so the cell state machines cannot switch
// the load on the bay under test mid-sample.
//
// HOW TO OBTAIN THE REFERENCE (no bench supply needed)
//   The 3.0 R load is also the shunt, so a DMM is enough -- no need to break
//   into the circuit:
//     1. Board unpowered, cell out: measure the load resistor's ACTUAL value.
//        Null the probe leads first (short them, note the 0.1-0.3 R reading and
//        subtract it, or use REL). On a 3 R part unnulled leads are a 5-10%
//        error and would dominate everything else here.
//     2. Cell in, discharge running: measure DC volts across that same resistor,
//        a few seconds in so the reading is stable.
//     3. reference = V_measured / R_measured, entered on the dashboard in AMPS.
//   Expect ~1.2 A (3.7 V / 3.0 R).
//
// ⚠ ONE REFERENCE IS APPLIED TO ALL EIGHT BAYS. Current here is Vcell/3.0, so
//   cells at different states of charge draw different currents. Load eight
//   cells at CLOSELY MATCHED voltage and take the reference at that same
//   voltage. A >10% spread across bays is flagged at the end of the run.
static const int      GAIN_SAMPLES   = 20;    // averaged reads per bay
static const uint32_t GAIN_SETTLE_MS = 100;   // after engaging the load, before sampling

enum GainPhase : uint8_t { GP_IDLE, GP_SETTLE, GP_SAMPLE };
static GainPhase gPhase   = GP_IDLE;
static uint8_t   gBay     = 0;
static int       gSample  = 0;
static int       gValid   = 0;
static double    gSum     = 0;
static uint32_t  gNextMs  = 0;
static float     gRef_mA  = 0.0f;
static float     gMeas[8] = {0};

static void gainAllLoadsOff() {
  for (uint8_t n = 0; n < 8; n++) setDischargeCurrent(n, 0.0f);
}

// Validate the reference and arm the sweep. Returns false if the run should not
// start, in which case nothing has changed and no load was engaged.
static bool gainCalStart() {
  float ref_A = fetchCalReference();
  // Upper bound is 1.5 A: the fixed 3.0 R load draws ~1.23 A at a nominal 3.7 V
  // and up to ~1.4 A on a full 4.2 V cell. The old 1.05 A ceiling predated the
  // fixed load (it was sized for the settable-current design) and rejected every
  // legitimate reference this board can produce.
  if (ref_A < 0.05f || ref_A > 1.50f) {
    consolePrintf("[cal] gain: bad reference %.3f A (expected ~1.2 A: measure V "
                  "across the 3R load and divide by its measured resistance)\n", ref_A);
    displayMessage("Bad ref", "Expect ~1.2 A", 2500);
    return false;
  }
  gRef_mA = ref_A * 1000.0f;
  for (uint8_t n = 0; n < 8; n++) gMeas[n] = 0.0f;
  gBay = 0;
  gainAllLoadsOff();
  setDischargeCurrent(gBay, 1.0f);          // any >0 enables the fixed 3R load
  gNextMs = millis() + GAIN_SETTLE_MS;
  gPhase  = GP_SETTLE;
  consolePrintf("[cal] gain sweep starting, ref %.1f mA, %d samples/bay\n",
                gRef_mA, GAIN_SAMPLES);
  return true;
}

// Close out the bay being sampled and advance. True when all eight are done.
static bool gainCalFinishBay() {
  setDischargeCurrent(gBay, 0.0f);          // one bay conducting at a time
  float meas_mA = gValid ? (float)(gSum / gValid) : 0.0f;
  gMeas[gBay] = meas_mA;
  float adj = meas_mA - current_offset_mA[gBay];
  if (adj > 50.0f) current_gain[gBay] = gRef_mA / adj;   // require meaningful current
  else consolePrintf("[cal] cell %u: only %.1f mA under load -- gain left at %.4f "
                     "(no cell in the bay?)\n", gBay + 1, adj, current_gain[gBay]);
  consolePrintf("[cal] cell %u current_gain = %.4f (meas %.1f mA, ref %.1f mA)\n",
                gBay + 1, current_gain[gBay], meas_mA, gRef_mA);
  gBay++;
  return gBay >= 8;
}

// Store results, warn on a mismatched-cell spread, post to the dashboard.
static void gainCalFinish() {
  gainAllLoadsOff();                        // belt-and-braces

  // A single reference is divided into all eight bays, so a wide spread in
  // measured current means the CELLS differed, not the channels -- and that
  // difference has just been written into the gains as if it were channel error.
  // Flag it rather than let a bad run look successful.
  float lo = 1e9f, hi = 0.0f;
  uint8_t counted = 0;
  for (uint8_t n = 0; n < 8; n++) {
    if (gMeas[n] < 50.0f) continue;         // empty bay, already reported
    if (gMeas[n] < lo) lo = gMeas[n];
    if (gMeas[n] > hi) hi = gMeas[n];
    counted++;
  }
  if (counted >= 2 && lo > 0.0f) {
    float spreadPct = (hi - lo) / lo * 100.0f;
    if (spreadPct > 10.0f) {
      consolePrintf("[cal] WARNING: measured current spans %.0f-%.0f mA across %u bays "
                    "(%.0f%%). One reference is applied to all of them, so this spread "
                    "is now baked into the gains. Re-run with cells at matched voltage.\n",
                    lo, hi, counted, spreadPct);
      displayMessage("Cal warning", "Cells mismatched", 3000);
    }
  }
  nvsStoreCalibration();
  postCalibrationResults(2, 8);
}

// One step of the sweep. Called from calibrationTick() every loop() pass.
static void gainCalTick() {
  uint32_t now = millis();

  if (gPhase == GP_SETTLE) {
    if ((int32_t)(now - gNextMs) < 0) return;     // still settling
    gSum = 0; gValid = 0; gSample = 0;
    gPhase = GP_SAMPLE;
    // Progress on the OLED so a 23 s run doesn't look like a hang.
    char l2[20];
    snprintf(l2, sizeof(l2), "Bay %u of 8", gBay + 1);
    displayMessage("Current gain", l2, 0);
    return;
  }

  if (gPhase != GP_SAMPLE) return;

  // Exactly one sample per pass. This is the ~140 ms of ADC conversion that used
  // to be multiplied by 480 inside a single blocking call.
  float raw;
  if (ina_read_raw(gBay, raw)) { gSum += fabsf(raw); gValid++; }
  gSample++;

  if (gSample < GAIN_SAMPLES) return;

  if (gainCalFinishBay()) {
    gPhase = GP_IDLE;
    gainCalFinish();
    displayMessage("Calibrated", "", 1500);
    consolePrintf("[cal] kind 2 complete\n");
    calRunning = false;
    return;
  }
  setDischargeCurrent(gBay, 1.0f);          // engage the next bay
  gNextMs = millis() + GAIN_SETTLE_MS;
  gPhase  = GP_SETTLE;
}

static bool gainCalBusy() { return gPhase != GP_IDLE; }

static void runTemp_Offset() {
  float ref_C = fetchCalReference();
  if (ref_C < 5.0f || ref_C > 60.0f) {
    consolePrintf("[cal] temp: bad reference %.1f C\n", ref_C);
    displayMessage("Bad ref", "", 2000);
    return;
  }
  // Let readings settle (a DS18B20 conversion is ~375 ms; do a few passes).
  for (int i = 0; i < 5; i++) { tempScan(); delay(200); esp_task_wdt_reset(); }
  for (uint8_t n = 0; n < 8; n++) {
    float raw = cells[n].temperature_C - temp_offset_C[n];
    temp_offset_C[n] = ref_C - raw;
    consolePrintf("[cal] cell %u temp_offset = %+.2f C (raw %.1f, ref %.1f)\n",
                  n + 1, temp_offset_C[n], raw, ref_C);
  }
  float amb_raw = ambientTemp_C - temp_offset_C[8];
  temp_offset_C[8] = ref_C - amb_raw;
  consolePrintf("[cal] ambient temp_offset = %+.2f C (raw %.1f, ref %.1f)\n",
                temp_offset_C[8], amb_raw, ref_C);
  nvsStoreCalibration();
  postCalibrationResults(3, 9);
}

// Charge-current zero: with every charger OFF, the PROG-sense chain should read
// ~0; whatever it reads is the op-amp buffer + ADC offset. Capture it per bay so
// the coulombic charge-gain cross-check integrates a true-zero-referenced current.
static void runCharge_Zero() {
  for (uint8_t n = 0; n < 8; n++) chargeEnd(n);     // ensure no charge current anywhere
  delay(300);                                        // let PROG settle to zero
  const int N = 40;                                  // 40 × 25 ms = 1 s/bay
  for (uint8_t n = 0; n < 8; n++) {
    double sum = 0; int valid = 0;
    for (int s = 0; s < N; s++) {
      sum += readChargeCurrentRaw(n); valid++;
      delay(25);
      esp_task_wdt_reset();
    }
    charge_offset_mA[n] = valid ? (float)(sum / valid) : 0.0f;
    consolePrintf("[cal] bay %u charge_offset = %.2f mA (n=%d)\n", n + 1, charge_offset_mA[n], valid);
  }
  nvsStoreCalibration();
  postChargeResults();
}

// Record one holder-characterization sample. `measured_dcir_mOhm` is the raw
// two-point DCIR of a reference cell of known IR sitting in `holder`. The
// reference IR (mOhm) is fetched from the dashboard via the same
// CalibrationReference field the gain/temp routines reuse. contact = measured -
// ref, clamped at 0, appended to the holder's re-seat ring; mean + spread are
// recomputed, persisted, and posted.
void recordHolderSample(uint8_t holder, float measured_dcir_mOhm) {
  if (holder > 7) return;
  float ref_mOhm = fetchCalReference();
  if (ref_mOhm < 5.0f || ref_mOhm > 200.0f) {
    consolePrintf("[holdcal] holder %u: bad reference %.1f mOhm "
                  "(enter the cell's known IR on the dashboard)\n", holder + 1, ref_mOhm);
    displayMessage("Bad ref IR", "Set on dashboard", 2500);
    return;
  }
  // Sanity guard: raw DCIR is cell IR + holder contact, so it can only be >= the
  // reference cell's known IR. A raw reading well below the reference means the
  // wrong cell is seated or the reference was mistyped -- reject so a bad input
  // can't silently write a garbage (zero-clamped) offset. A small tolerance
  // absorbs measurement noise on a near-zero-contact holder.
  const float HOLDER_NEG_TOL_MOHM = 5.0f;
  if (measured_dcir_mOhm < ref_mOhm - HOLDER_NEG_TOL_MOHM) {
    consolePrintf("[holdcal] holder %u: raw %.2f mOhm below ref %.2f (tol %.1f) "
                  "-> wrong cell or bad reference, rejected\n",
                  holder + 1, measured_dcir_mOhm, ref_mOhm, HOLDER_NEG_TOL_MOHM);
    displayMessage("Holder cal", "Check ref/cell", 2500);
    return;
  }
  float contact = measured_dcir_mOhm - ref_mOhm;
  if (contact < 0.0f) contact = 0.0f;            // never a negative offset

  holdSamp[holder][holdSampHead[holder]] = contact;
  holdSampHead[holder] = (holdSampHead[holder] + 1) % HOLDER_CAL_SAMPLES;
  if (holdSampCount[holder] < HOLDER_CAL_SAMPLES) holdSampCount[holder]++;

  uint8_t cnt = holdSampCount[holder];
  float sum = 0, lo = holdSamp[holder][0], hi = holdSamp[holder][0];
  for (uint8_t k = 0; k < cnt; k++) {
    float v = holdSamp[holder][k];
    sum += v;
    if (v < lo) lo = v;
    if (v > hi) hi = v;
  }
  holder_contact_mOhm[holder]        = sum / cnt;
  holder_contact_spread_mOhm[holder] = (hi - lo) * 0.5f;   // half-range = "+/-"

  nvsStoreCalibration();
  postHolderResults();

  consolePrintf("[holdcal] holder %u: sample %.2f mOhm (meas %.2f - ref %.2f) "
                "-> mean %.2f +/- %.2f over %u\n",
                holder + 1, contact, measured_dcir_mOhm, ref_mOhm,
                holder_contact_mOhm[holder], holder_contact_spread_mOhm[holder], cnt);
  char l2[20];
  snprintf(l2, sizeof(l2), "%.1f +/-%.1f mO",
           holder_contact_mOhm[holder], holder_contact_spread_mOhm[holder]);
  displayMessage("Holder cal", l2, 2500);
}

// Coulombic charge-gain cross-check. `discharge_mAh` is a bay's measured discharge
// capacity over a full empty->full->empty window; `rawCharge_mAh` is the offset-
// corrected PROG charge integral over the SAME window (accumulated by the
// scheduler). Charge in = discharge out / CE, so the PROG-path gain that makes the
// two agree is charge_gain = (discharge / CE) / rawCharge. Clamped and floored so a
// bad cycle (no charge, degraded/wrong cell) can't write a garbage gain.
static const float CHARGE_CE = 0.99f;   // assumed coulombic efficiency of a healthy Li-ion cell

void recordChargeGain(uint8_t bay, float discharge_mAh, float rawCharge_mAh) {
  if (bay > 7) return;
  if (rawCharge_mAh < 50.0f || discharge_mAh < 50.0f) {   // nothing meaningful to fit
    consolePrintf("[chgcal] bay %u: insufficient data (chg %.0f, dis %.0f mAh) -- skipped\n",
                  bay + 1, rawCharge_mAh, discharge_mAh);
    displayMessage("Charge cal", "No data", 2500);
    return;
  }
  float g = (discharge_mAh / CHARGE_CE) / rawCharge_mAh;
  if (g < 0.5f || g > 2.0f) {                              // implausible -> reject, keep old gain
    consolePrintf("[chgcal] bay %u: gain %.3f out of range [0.5,2.0] "
                  "(dis %.0f, rawchg %.0f) -- rejected\n", bay + 1, g, discharge_mAh, rawCharge_mAh);
    displayMessage("Charge cal", "Out of range", 2500);
    return;
  }
  charge_gain[bay] = g;
  nvsStoreCalibration();
  // Logged BEFORE the post. This line means "saved on the device" and nothing
  // more; whether the dashboard received it is reported separately by
  // calPostOutcome() -- a "NOT delivered" line follows if it did not.
  consolePrintf("[chgcal] bay %u: charge_gain = %.4f (dis %.0f / CE %.2f / rawchg %.0f)\n",
                bay + 1, g, discharge_mAh, CHARGE_CE, rawCharge_mAh);
  postChargeResults();
  char l2[20];
  snprintf(l2, sizeof(l2), "gain %.3f", g);
  displayMessage("Charge cal", l2, 2500);
}

// Blocking — typical run is 3 s (temp offset) to 25 s (per-channel current loop).
// Called UNCONDITIONALLY from loop() every pass.
//
// Kind 2 (current gain) is a non-blocking state machine -- it needs ~23 s of
// wall time and would otherwise freeze the display, the cell state machines and
// the thermal-runaway watch for the whole run. It advances one sample per call
// and returns immediately.
//
// The other three still run to completion inline, because they are short enough
// that the restructure would not earn its complexity:
//   kind 1 (current zero)  instant -- the zero is defined, not measured
//   kind 3 (temp offset)   ~1 s    -- five 200 ms settle passes
//   kind 4 (charge zero)   ~9 s    -- 8 bays x 40 x 25 ms, no load engaged
// They feed the watchdog internally. If kind 4 ever grows, give it the same
// treatment as kind 2.
void calibrationTick() {
  // A sweep already in flight takes priority; a new request waits for it.
  if (gainCalBusy()) { gainCalTick(); return; }

  // Deliver any calibration the dashboard has not yet acknowledged. Placed AFTER
  // the sweep check so a bounded-but-blocking HTTP attempt can never stall a gain
  // sweep mid-sample, and before a new request so a backlog clears between runs.
  calRetryTick();

  uint8_t kind = calReq;
  if (kind == 0) return;
  calReq = 0;
  calRunning = true;

  consolePrintf("[cal] kind %u starting\n", kind);
  displayMessage("Calibrating", kind == 1 ? "Current zero"
                              : kind == 2 ? "Current gain"
                              : kind == 3 ? "Temp offset"
                              : "Charge zero", 0);

  if (kind == 2) {
    // Arms the sweep; gainCalTick() carries it and clears calRunning at the end.
    if (!gainCalStart()) calRunning = false;    // bad reference: nothing started
    return;
  }

  if      (kind == 1) runIna_Zero();
  else if (kind == 3) runTemp_Offset();
  else if (kind == 4) runCharge_Zero();

  displayMessage("Calibrated", "", 1500);
  consolePrintf("[cal] kind %u complete\n", kind);
  calRunning = false;
}
