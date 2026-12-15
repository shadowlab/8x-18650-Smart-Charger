/*
 * 8-Cell Li-Ion Battery Analyzer — Web Dashboard Telemetry
 * --------------------------------------------------------
 * Reports all 8 modules to the dashboard's canonical ingest endpoint,
 * update_unit_data.php, in one batched request per interval. That endpoint
 * updates the live view (tblcdmoduleview) AND writes the permanent history
 * (tblbatterycharge / tblbatterydischarge / tblbatterydischargelogdata), using
 * the canonical CycleState codes 0-9: 6 = recharge is sent for the
 * return-to-storage charge after a discharge, 8 = interrupted, 9 = self-discharge.
 *
 * Per-module fields use the documented CS{i}/TI{i}/IT{i}/... naming. The ID{i}
 * flag marks the one report where a phase finished, which triggers the permanent
 * record insert; periodic discharge reports (CS=5 without ID) build the
 * discharge-curve time series. The scheduler stages those completion snapshots;
 * we peek at them with peekInsertSnap() and only commitInsertSnap() once the
 * dashboard acknowledges the insert with code i+200, so a rejected or lost post
 * cannot destroy a completed cycle's result.
 *
 * The response is "<code:code:...>"; codes i+300/i+400/i+500 are restart /
 * resume / cancel commands for module i. We pass them to the scheduler via a
 * request flag so the actual work (I2C) runs on core 1, never on this task.
 * Three replies mean the post was NOT stored and are logged as failures:
 *   <7>   UserHash not recognised by the dashboard
 *   <6>   UH and/or CD missing or empty in the request
 *   ""    empty body (pre-fix dashboards had no else branch on the outer guard)
 *
 * Runs on its own FreeRTOS task (core 0) so blocking HTTP never stalls the
 * measurement scheduler / display on the main loop (core 1).
 *
 * DEPLOYMENT — set these to match your dashboard and database:
 *   - WiFi credentials
 *   - DASH_HOST       : dashboard server IP/host
 *   - UNIT_DATA_PATH  : path to update_unit_data.php on that host (CONFIRM)
 *   - USER_HASH       : the account hash from tblusers
 *   - CD_UNIT_ID      : this unit's tblcdunit.CDUnitID
 * Module index i (CS0..CS7) maps to tblcdmodule.CDModuleNumber i+1, matching the
 * endpoint's "ORDER BY CDModuleNumber" handling.
 */

#include <WiFi.h>
#include <HTTPClient.h>
#include <WiFiManager.h>
#include <Preferences.h>
#include <math.h>          // fabsf() for the CA charge-current field
#include "battery_analyzer.h"

// --- WiFi ---
// WiFi credentials are NOT hardcoded. On first boot (or after a reset) the device
// brings up an OPEN WiFiManager captive-portal AP named WIFI_AP_NAME: join it from
// a phone/laptop, pick your network and enter its password, and the credentials are
// saved to NVS and reused automatically on every later boot.
static const char*    WIFI_AP_NAME          = "BatteryAnalyzer-Setup"; // open config AP
static const uint32_t WIFI_PORTAL_TIMEOUT_S = 180;  // if unprovisioned, give up and run offline

// --- Dashboard / account --- (USER_HASH / CD_UNIT_ID in header)
static const char* UNIT_DATA_PATH = DASH_BASE "/update_unit_data.php";

// ---------------------------------------------------------------------------
// Dashboard host (runtime, persisted)
// ---------------------------------------------------------------------------
// DASH_HOST_DEFAULT in the header is only the factory value. The live address
// lives here and in NVS, so the device can be repointed at a different server
// from the OTA page or either console without a reflash.
//
// This exists because the dashboard-side mechanism it replaced had a
// chicken-and-egg problem. The dashboard used to stage a new address as
// PendingServer in tblcdunit for the device to collect on its next settings
// poll -- which only worked if the device was already reaching the dashboard.
// When the server moved, or the compiled-in address was wrong, that path was
// unusable and the only fix was a reflash.
//
// Setting it from the OTA page or a console breaks that loop: both are reachable
// with no dashboard at all. The PendingServer path has since been removed from
// the dashboard and the bot entirely; this is now the only way to repoint a unit.
static char g_dashHost[48] = DASH_HOST_DEFAULT;

const char* dashHost() { return g_dashHost; }

void dashHostLoad() {
  Preferences p;
  if (!p.begin("batterylab_cal", true)) return;
  String s = p.getString("dashhost", "");
  p.end();
  if (s.length() > 0 && s.length() < sizeof(g_dashHost)) {
    strncpy(g_dashHost, s.c_str(), sizeof(g_dashHost) - 1);
    g_dashHost[sizeof(g_dashHost) - 1] = 0;
    DBG(DBG_INFO, "[dash] host restored from NVS: %s\n", g_dashHost);
  }
}

bool dashHostSet(const char* h) {
  if (!h) return false;
  size_t len = strlen(h);
  // Reject anything that can't be a bare host[:port]. A scheme or path is the
  // most likely mistake -- the firmware adds "http://" and the path itself, so
  // pasting a full URL would produce "http://http://host/..." and fail in a
  // way that's tedious to diagnose from the field.
  if (len == 0 || len >= sizeof(g_dashHost))        return false;
  if (strstr(h, "://") || strchr(h, '/'))           return false;
  if (strchr(h, ' '))                               return false;

  strncpy(g_dashHost, h, sizeof(g_dashHost) - 1);
  g_dashHost[sizeof(g_dashHost) - 1] = 0;

  Preferences p;
  if (p.begin("batterylab_cal", false)) {
    p.putString("dashhost", g_dashHost);
    p.end();
  }
  DBG(DBG_INFO, "[dash] host set to %s\n", g_dashHost);
  return true;
}

static const uint32_t UNIT_POST_INTERVAL_MS = 5000;   // batched report period

#define APP(...) do { if (p < cap) { int _w = snprintf(url + p, cap - p, __VA_ARGS__); if (_w > 0) p += _w; } } while (0)

// Parse "<c:c:...>" and forward command codes to the scheduler / barcode module.
//   i+100 = adopt the web-typed barcode for module i, i+300 = restart (fresh
//   cycle), i+400 = resume, i+500 = cancel.
// Code 10 = Reset Unit: reboot the whole device, deferred until no calibration
//   cycle is in progress. Other codes (i+200 insert-ok, 3/5 errors) are
//   acknowledgements we don't need to act on here.

// Set when the dashboard requests a whole-unit reboot (code 10). The reboot is
// deferred in telemetryTask until no calibration cycle is running, so a multi-hour
// charge-gain cal (or a shorter unit cal) is allowed to finish first.
#if !STANDALONE
static volatile bool resetUnitPending    = false;
static bool          resetPostponeLogged = false;   // log the "postponed" notice once
#endif

// Returns a bitmask of slots the dashboard acknowledged a history insert for
// (code i+200). Telemetry uses it to decide which staged InsertSnaps are safe
// to discard; anything unacknowledged stays staged and is re-sent.
//
// `tag` is the contents of the reply's "<...>" tag, already extracted by the
// caller -- NOT the whole body. The endpoint can emit other text around the tag:
// the ?JB=1 debug switch prints a per-module insert log containing bare numbers
// like battery and record IDs. Scanning the whole body would read "Battery ID
// found: 405" as command 405 (resume module 5). Parsing only the tag makes any
// surrounding text inert by construction, rather than relying on the server to
// keep it digit-free.
#if !STANDALONE
// ---------------------------------------------------------------------------
// Dashboard transport -- dashboard builds only
// ---------------------------------------------------------------------------
// Everything from here to telemetryTask() exists to talk to
// update_unit_data.php: the 5 s batched POST, the <code:code> command parser it
// feeds, the history-insert retry counters and the link-failure reporting.
// STANDALONE has no dashboard, so all of it is compiled out.
//
// What deliberately stays OUTSIDE this guard: WiFi bring-up and the reconnect
// loop (telemetryInit / telemetryTask), SNTP, dashHost() and wifiPortalReset().
// The remote console, the OTA updater and the built-in module view all need the
// radio up, so a STANDALONE build still joins the network -- it simply has
// nothing to report to.

static uint8_t parseCommands(const String& tag) {
  uint8_t acked = 0;
  int i = 0, n = tag.length();
  const String& resp = tag;
  while (i < n) {
    while (i < n && (resp[i] < '0' || resp[i] > '9')) i++;
    if (i >= n) break;
    int val = 0;
    while (i < n && resp[i] >= '0' && resp[i] <= '9') { val = val * 10 + (resp[i] - '0'); i++; }
    if      (val >= 200 && val <= 207) { acked |= (uint8_t)(1u << (val - 200)); }  // insert accepted
    else if (val >= 400 && val <= 407) { requestCellCommand(val - 400, 1);  // resume
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] slot %d: RESUME\n", val - 400 + 1);
#endif
    }
    else if (val >= 500 && val <= 507) { requestCellCommand(val - 500, 2);  // cancel
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] slot %d: CANCEL\n", val - 500 + 1);
#endif
    }
    else if (val >= 300 && val <= 307) { requestCellCommand(val - 300, 3);  // restart
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] slot %d: RESTART\n", val - 300 + 1);
#endif
    }
    else if (val >= 600 && val <= 607) { requestCellCommand(val - 600, 4);  // reset (purge NVS + re-arm scan)
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] slot %d: RESET (purge NVS)\n", val - 600 + 1);
#endif
    }
    else if (val >= 700 && val <= 707) { requestCellCommand(val - 700, 5);   // capacity test
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] slot %d: CAPACITY\n", val - 700 + 1);
#endif
    }
    else if (val >= 800 && val <= 807) { requestCellCommand(val - 800, 6);   // DCIR
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] slot %d: DCIR\n", val - 800 + 1);
#endif
    }
    else if (val >= 900 && val <= 907) { requestCellCommand(val - 900, 7);   // charge only
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] slot %d: CHARGE\n", val - 900 + 1);
#endif
    }
    else if (val >= 1000 && val <= 1007) { requestCellCommand(val - 1000, 8); // stop
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] slot %d: STOP\n", val - 1000 + 1);
#endif
    }
    else if (val >= 1100 && val <= 1107) { requestCellCommand(val - 1100, 10); // storage charge
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] slot %d: STORAGE CHARGE\n", val - 1100 + 1);
#endif
    }
    else if (val >= 1200 && val <= 1207) { requestCellCommand(val - 1200, 11); // self-discharge test
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] slot %d: SELF-DISCHARGE\n", val - 1200 + 1);
#endif
    }
    // Unit-level calibration triggers (no per-cell offset; one code each).
    else if (val == 2100) { requestCalibration(1);                          // current zero
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] CALIBRATE CURRENT ZERO\n");
#endif
    }
    else if (val == 2200) { requestCalibration(2);                          // current gain
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] CALIBRATE CURRENT GAIN\n");
#endif
    }
    else if (val == 2300) { requestCalibration(3);                          // temp offset
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] CALIBRATE TEMP OFFSET\n");
#endif
    }
    else if (val >= 2400 && val <= 2407) { requestCellCommand(val - 2400, 9); // characterize holder contact R
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] slot %d: CHARACTERIZE HOLDER\n", val - 2400 + 1);
#endif
    }
    else if (val == 2500) { requestCalibration(4);                          // charge-current zero (all bays)
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] CALIBRATE CHARGE ZERO\n");
#endif
    }
    else if (val >= 2600 && val <= 2607) { requestCellCommand(val - 2600, 12); // characterize charge gain (coulombic)
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] slot %d: CHARACTERIZE CHARGE GAIN\n", val - 2600 + 1);
#endif
    }
#if SIM_MODE
    // DEBUG (sim builds only): inject a fault for response / notification testing.
    // Encoding: 5000 + faultCode*10 + slot  (e.g. 5072 = fault code 7 on cell 3).
    else if (val >= 5000 && val <= 5997) {
      int fc = (val - 5000) / 10, slot = (val - 5000) % 10;
      if (slot < 8) {
        requestDebugFault(slot, (uint8_t)fc);
        DBG(DBG_INFO, "[sim/cmd] slot %d: DEBUG INJECT FAULT %d\n", slot + 1, fc);
      }
    }
#endif
    else if (val == 10) { resetUnitPending = true;                          // Reset Unit (deferred reboot)
      consolePrintf("[telemetry] Reset Unit requested (reboot deferred until no cal is running)\n");
    }
    else if (val >= 100 && val <= 107) { barcodeAdoptRequest(val - 100);    // adopt web barcode
#if SIM_MODE
      DBG(DBG_INFO, "[sim/cmd] slot %d: ADOPT WEB BARCODE\n", val - 100 + 1);
#endif
    }
  }
  return acked;
}

// ---------------------------------------------------------------------------
// Staged history inserts: retry accounting
// ---------------------------------------------------------------------------
// A completed cycle's record is held by the scheduler until the dashboard
// acknowledges it. If it can't be delivered we keep re-sending, but not
// forever: some rejections are permanent (the cell's barcode isn't in the
// database -> reply code 5), and an undeliverable record would otherwise be
// retried every 5 s for the life of the unit while blocking nothing but itself.
// After the cap we drop it with a loud, specific log line -- losing the record
// is bad, but doing it silently is what this whole change exists to prevent.
static const uint8_t INSERT_MAX_TRIES = 12;      // ~1 minute at a 5 s post interval
static uint8_t insertTries[8] = {0};

// ---------------------------------------------------------------------------
// Link health
// ---------------------------------------------------------------------------
// Before this existed, the only failure the firmware logged was a non-200 HTTP
// code. A dashboard that answered 200 with "<7>" (UserHash not recognised) or
// with an empty body looked identical to success: the device posted every 5 s,
// forever, and nothing was stored. These two helpers make every failure mode
// say so once, then stay quiet, then announce recovery.
static uint32_t linkFailCount = 0;

static void telemetryFailure(const String& why) {
  linkFailCount++;
  // First failure, then every 60th (~5 min at a 5 s interval). Loud enough to
  // notice, quiet enough to leave the log readable during an outage.
  if (linkFailCount == 1 || (linkFailCount % 60) == 0) {
    consolePrintf("[telemetry] POST NOT ACCEPTED (%lu in a row): %s\n",
                  (unsigned long) linkFailCount, why.c_str());
  }
}

static void telemetryRecovered() {
  if (linkFailCount) {
    consolePrintf("[telemetry] dashboard link recovered after %lu failed post(s)\n",
                  (unsigned long) linkFailCount);
    linkFailCount = 0;
  }
}

// Build and send one batched report for all 8 modules.
static void postUnitData() {
  // No dashboard address configured (the factory default is deliberately
  // empty). Posting would build "http:///battery/..." and fail every 5 s, so
  // skip it and say so ONCE per boot -- a fresh unit should report that it
  // needs an address, not bury the operator in connection errors.
  if (dashHost()[0] == '\0') {
    static bool told = false;
    if (!told) {
      told = true;
      consolePrintf("[dash] no dashboard address set -- telemetry disabled. "
                    "Set one with `dash <host[:port]>` or on the update page.\n");
    }
    return;
  }
  char url[2048];
  int  p = 0;
  const int cap = (int) sizeof(url);

  // FW and CE are PROVENANCE, sent once per post at the unit level because they
  // are properties of the device, not of a bay. The dashboard stores them on
  // tblcdunit and copies them into each history row as it is inserted, so every
  // measurement carries the firmware build and calibration epoch that produced
  // it. See the note in battery_analyzer.h for why.
  //
  // Cost is ~35 bytes per post. The alternative -- per-cell fields -- would be
  // eight times that for values that cannot differ between bays.
  APP("http://%s%s?UH=%s&CD=%d&AT=%.1f&FW=%s&CE=%lu",
      dashHost(), UNIT_DATA_PATH, USER_HASH, CD_UNIT_ID, ambientTemp_C,
      fwBuildTag(), (unsigned long) calEpochGet());

  uint8_t stagedIns = 0;                // slots whose history insert is in this post

  for (uint8_t i = 0; i < 8; i++) {
    InsertSnap is;
    bool hasIns = peekInsertSnap(i, &is);   // NOT consumed -- see the ack handling below
    if (hasIns) stagedIns |= (uint8_t)(1u << i);
    uint8_t cs = hasIns ? is.cs : cellTelemetryState(i);
    APP("&CS%u=%u", i, cs);

    // Self-discharge completion: a one-shot result record, emitted independent of
    // the cell's current CycleState (it may already be charging back to storage
    // when this fires). SF=1 tells the dashboard to insert a self-discharge row.
    if (cells[i].sdResultPending) {
      APP("&O1%u=%.4f&O2%u=%.4f&DV%u=%.1f&MD%u=%.1f&RH%u=%.2f&SF%u=1",
          i, cells[i].sdStartV, i, cells[i].sdEndV, i, cells[i].sdDeltaMv,
          i, cells[i].sdMvPerDay, i, cells[i].sdRestHours, i);
      cells[i].sdResultPending = false;   // consume-once
    }

    if (hasIns) {                         // one-shot completion report -> history insert
      uint32_t ti = is.elapsedSec;
      if (cs == 2 || cs == 6) {           // charge record (6 = return-to-storage recharge)
        APP("&TI%u=%lu&IT%u=%.1f&IV%u=%.3f&CT%u=%.1f&CV%u=%.3f&HT%u=%.1f&WI%u=%.3f&ID%u=1",
            i, (unsigned long) ti, i, is.initT, i, is.initV,
            i, is.finalT, i, is.finalV, i, is.peakT, i, is.energyChargeWh, i);
      } else {                            // cs == 5: discharge record
        // DT = cell temperature at the moment DCIR was measured, sent beside MO
        // because a resistance is only comparable with one taken at a similar
        // temperature. See dcirTemp_C in battery_analyzer.h.
        APP("&TI%u=%lu&IT%u=%.1f&IV%u=%.3f&CT%u=%.1f&CV%u=%.3f&HT%u=%.1f"
            "&MO%u=%.0f&DT%u=%.1f&MA%u=%.0f&DA%u=%.3f&WO%u=%.3f&WI%u=%.3f&ID%u=1",
            i, (unsigned long) ti, i, is.initT, i, is.initV,
            i, is.finalT, i, is.finalV, i, is.peakT,
            i, is.milliohms, i, is.dcirTempC, i, is.capacity, i, is.dischargeA,
            i, is.energyDischargeWh, i, is.energyChargeWh, i);
      }
      continue;
    }

    uint32_t ti = cells[i].elapsedMs / 1000UL;

    // Barcode goes out in EVERY active state, not just case 1. The dashboard's
    // update_unit_data.php gates its discharge (CS=5) update behind a lookup of
    // tblcdmoduleview.BatteryBarcode; if the cell was adopted between two posts
    // the barcode never shipped, that column stayed empty, and the discharge
    // state/time silently stopped updating. Sending it every time keeps the
    // module row self-healing regardless of which state a post lands in.
    if (cs != 0 && cells[i].barcode[0]) APP("&BC%u=%s", i, cells[i].barcode);

    switch (cs) {
      case 1:                             // present, awaiting scan
        break;
      case 6:                             // recharging to storage after a discharge
      case 2:                             // charging
        // CA = charge current in amps, the charge-side counterpart of DA.
        // cells[].current_mA is NEGATIVE while charging (the live view uses the
        // sign to say "into the cell"), so send the magnitude -- the CycleState
        // already tells the dashboard which direction it is flowing.
        //
        // This comes from the TP4056 PROG-pin sense, not the discharge shunt:
        // charge current does not flow through the 3R load, so senseRead()
        // reports ~0 during a charge. It is the same calibrated figure the
        // scheduler integrates into energyChargeWh, so the amps shown and the
        // Wh accumulated can never disagree.
        APP("&TI%u=%lu&IT%u=%.1f&IV%u=%.3f&CT%u=%.1f&CV%u=%.3f&HT%u=%.1f&WI%u=%.3f&CA%u=%.3f",
            i, (unsigned long) ti, i, cells[i].initialTemp_C, i, cells[i].initialVoltage_V,
            i, cells[i].temperature_C, i, cells[i].voltage_V, i, cells[i].peakTemp_C,
            i, cells[i].energyChargeWh, i, fabsf(cells[i].current_mA) / 1000.0f);
        break;
      case 3:                             // resistance / DCIR
        APP("&MO%u=%.0f&CV%u=%.3f", i, cells[i].dcir_mOhm, i, cells[i].voltage_V);
        break;
      case 4:                             // rest -- PH_REST or PH_CLOSE_VERIFY
        // RR = seconds remaining in the settle window. Sent rather than having
        // the dashboard subtract TI from a hardcoded duration, so tuning the
        // firmware constants can't silently desync the dashboard's countdown.
        //
        // TWO phases report CS=4, and cellRestRemainingSec() picks the right
        // window (REST_MS or CLOSE_VERIFY_MS) from the live phase, and
        // cellRestKind() says which it is. Nothing is needed here when another
        // settle is added -- only in those two functions.
        // RK = which settle (REST_KIND_*): 1 before the discharge, 2 after the
        // closing charge. Needed because both report CS=4.
        APP("&TI%u=%lu&RR%u=%lu&RK%u=%u&CT%u=%.1f&CV%u=%.3f",
            i, (unsigned long) ti, i, (unsigned long) cellRestRemainingSec(i),
            i, (unsigned) cellRestKind(i),
            i, cells[i].temperature_C, i, cells[i].voltage_V);
        break;
      case 5:                             // discharging (periodic -> time series)
        APP("&TI%u=%lu&IT%u=%.1f&IV%u=%.3f&CT%u=%.1f&CV%u=%.3f&HT%u=%.1f"
            "&MO%u=%.0f&MA%u=%.0f&DA%u=%.3f&WO%u=%.3f&WI%u=%.3f",
            i, (unsigned long) ti, i, cells[i].initialTemp_C, i, cells[i].initialVoltage_V,
            i, cells[i].temperature_C, i, cells[i].voltage_V, i, cells[i].peakTemp_C,
            i, cells[i].dcir_mOhm, i, cells[i].capacity_mAh, i, cells[i].current_mA / 1000.0f,
            i, cells[i].energyDischargeWh, i, cells[i].energyChargeWh);
        break;
      case 7:                             // completed (+ fault code)
      case 8:                             // interrupted (+ fault code, awaiting choice)
        // MO rides along here as well as in CS=3. A standalone DCIR test computes
        // its result at the very END of the high phase and then goes straight to
        // PH_DONE, so the only CS=3 posts that ever go out carry the pre-test zero
        // -- and the DCIR phases last DCIR_SETTLE_MS (100 ms) against a 5 s post
        // interval, so usually no CS=3 post goes out at all. Without MO here the
        // measured resistance was computed, stored in RAM, and never transmitted:
        // the dashboard showed 0 mOhm on every bay, every time.
        APP("&CV%u=%.3f&FC%u=%u&MO%u=%.0f",
            i, cells[i].voltage_V, i, cells[i].faultCode, i, cells[i].dcir_mOhm);
        break;
      case 9:                             // self-discharge (settle / open-circuit rest)
        // ST = elapsed in the current SD phase; O1 = OCV baseline (0 until the
        // rest starts, so the dashboard can show "Settling" vs "Resting").
        APP("&ST%u=%lu&CT%u=%.1f&CV%u=%.3f&O1%u=%.4f",
            i, (unsigned long) cellSdElapsedSec(i), i, cells[i].temperature_C,
            i, cells[i].voltage_V, i, cells[i].sdStartV);
        break;
      default:                            // 0 = idle / empty
        break;
    }
  }

  HTTPClient http;
  if (!http.begin(url)) return;
  http.setConnectTimeout(2000);
  http.setTimeout(3000);
  // Dump the outgoing report when DBG_TELEMETRY is enabled. In SIM every post
  // is printed; on the real board that would flood at the 5 s cadence, so it's
  // throttled to DBG_TELEMETRY_MS.
  bool dumpNow = false;
#if SIM_MODE
  dumpNow = (g_debugFlags & DBG_TELEMETRY) != 0;
#else
  if (g_debugFlags & DBG_TELEMETRY) {
    static uint32_t lastTxDump = 0;
    if (millis() - lastTxDump >= DBG_TELEMETRY_MS) {
      lastTxDump = millis();
      dumpNow = true;
    }
  }
#endif
  // Printed in chunks: consolePrintf() formats into a 256-byte buffer and
  // vsnprintf silently truncates past that, so a ~600-character URL was being
  // cut mid-token in the log. The request itself was always complete -- url[] is
  // 2048 -- but the dump hid the tail, which is exactly where a missing field
  // would show. Chunking keeps the whole thing visible without enlarging the
  // shared buffer (consolePrintf is called from two tasks).
  if (dumpNow) {
    const size_t CH = 200;
    size_t len = strlen(url);
    for (size_t off = 0; off < len; off += CH) {
      char part[CH + 1];
      size_t k = (len - off > CH) ? CH : (len - off);
      memcpy(part, url + off, k);
      part[k] = 0;
      consolePrintf(off == 0 ? "[tx] %s\n" : "[tx+] %s\n", part);
    }
  }
  int code = http.GET();

  // Outcome of this post. `delivered` gates the staged history inserts: they are
  // only discarded once the dashboard says it stored them.
  bool    delivered = false;
  uint8_t acked     = 0;

  if (code == 200) {
    String resp = http.getString();       // "<c:c:...>", "<0>", or a failure tag
    if (dumpNow) DBG(DBG_INFO, "[rx] HTTP 200: %s\n", resp.c_str());
    resp.trim();

    if (resp.length() == 0) {
      // Pre-fix dashboards: update_unit_data.php's outer guard had no else
      // branch, so absent or empty UH/CD produced an empty 200 -- which is
      // indistinguishable from success at the HTTP layer.
      telemetryFailure("dashboard returned an EMPTY reply -- UH/CD missing or "
                       "empty in the request URL");
    } else {
      // Everything the firmware acts on lives inside the "<...>" tag. Other
      // text may surround it (?JB=1 debug output), so locate the tag rather
      // than treating the whole body as the reply.
      int open  = resp.indexOf('<');
      int close = (open >= 0) ? resp.indexOf('>', open + 1) : -1;

      if (open < 0 || close < 0) {
        telemetryFailure("dashboard reply has no <...> tag -- not the expected "
                         "endpoint, or a PHP error/warning was emitted instead");
      } else {
        String tag = resp.substring(open + 1, close);
        tag.trim();

        if (tag == "6") {
          telemetryFailure("dashboard says UH/CD are MISSING (<6>) -- USER_HASH "
                           "or CD_UNIT_ID is empty in battery_analyzer.h");
        } else if (tag == "7") {
          // No user resolved for this UserHash. Permanent until the config is
          // corrected: nothing this device sends will ever be stored.
          telemetryFailure("dashboard REJECTED our UserHash (<7>) -- USER_HASH in "
                           "battery_analyzer.h does not match any dashboard user. "
                           "Nothing is being recorded");
        } else {
          acked     = parseCommands(tag);
          delivered = true;
          telemetryRecovered();
        }
      }
    }
  } else {
    telemetryFailure(String("HTTP ") + code + " from dashboard");
  }

  // Resolve the staged history inserts.
  for (uint8_t i = 0; i < 8; i++) {
    if (!(stagedIns & (1u << i))) continue;
    if (delivered && (acked & (1u << i))) {
      commitInsertSnap(i);                       // stored -- safe to drop
      insertTries[i] = 0;
      continue;
    }
    // Not acknowledged: keep it staged and try again on the next post.
    if (insertTries[i] < 255) insertTries[i]++;
    if (insertTries[i] >= INSERT_MAX_TRIES) {
      consolePrintf("[telemetry] GIVING UP on cell %u history record after %u "
                    "attempts -- the completed cycle's result is LOST. Check the "
                    "cell's barcode exists in the dashboard database.\n",
                    i + 1, insertTries[i]);
      commitInsertSnap(i);
      insertTries[i] = 0;
    } else if (insertTries[i] == 1) {
      consolePrintf("[telemetry] cell %u history record not acknowledged -- "
                    "holding it for retry\n", i + 1);
    }
  }

  http.end();
}

#endif  // !STANDALONE -- end of dashboard transport


// In a dashboard build this is the reporting task. In a STANDALONE build it
// keeps its other job -- holding the WiFi link up so the console, the OTA page
// and the module view stay reachable -- and does nothing else. The reconnect
// branch below is the reason it is not simply compiled out: without it an AP
// blip would leave the unit unreachable until someone power-cycled it.
static void telemetryTask(void* arg) {
  for (;;) {
    if (WiFi.status() == WL_CONNECTED) {
#if !STANDALONE
      postUnitData();

      // Deferred Reset Unit: reboot once no calibration cycle is in progress, so a
      // charge-gain cal (hours) or a running unit cal finishes first. The post above
      // has already delivered any pending result, and cells persist to NVS and
      // resume as interrupted (CS=8) after the reboot.
      if (resetUnitPending) {
        if (!chargeGainCalActive() && !calibrationActive()) {
          consolePrintf("[telemetry] Reset Unit: no cal running, rebooting now\n");
          delay(300);                       // let the serial line + any I2C write drain
          ESP.restart();
        } else if (!resetPostponeLogged) {
          consolePrintf("[telemetry] Reset Unit: postponed until calibration finishes\n");
          resetPostponeLogged = true;
        }
      }
#endif
      vTaskDelay(pdMS_TO_TICKS(UNIT_POST_INTERVAL_MS));
    } else {
      WiFi.reconnect();
      vTaskDelay(pdMS_TO_TICKS(2000));
    }
  }
}

void telemetryInit() {
  WiFi.mode(WIFI_STA);
  WiFi.persistent(true);            // keep credentials in NVS across reboots
  WiFi.setAutoReconnect(true);

  WiFiManager wm;
  wm.setConfigPortalTimeout(WIFI_PORTAL_TIMEOUT_S);  // don't block forever if offline
  wm.setAPCallback([](WiFiManager*) {
    // Portal is up. loop()/displayUpdate() aren't running yet (we're still in
    // setup()), so draw the prompt straight to the panel.
    displayBannerNow("WiFi Setup", WIFI_AP_NAME);
    consolePrintf("[telemetry] config portal up - join open AP \"%s\", browse to 192.168.4.1\n",
                  WIFI_AP_NAME);
  });
  // Connects with stored credentials if present; otherwise opens the portal. A
  // single-argument autoConnect() creates an AP with NO password (open).
  bool ok = wm.autoConnect(WIFI_AP_NAME);
  consolePrintf("%s\n", ok ? "[telemetry] WiFi connected"
                    : "[telemetry] no WiFi - running offline (task will keep retrying)");

  // Wall-clock time for the log timestamps. Non-blocking: configTzTime() only
  // starts the SNTP client, it does not wait. Until the first packet lands,
  // logTimestamp() falls back to uptime, so nothing depends on this succeeding.
  //
  // The POSIX TZ string carries the DST rules, so local time stays correct
  // across the changeover without any further work. LOG_TZ lives in the header.
  if (ok) {
    configTzTime(LOG_TZ, NTP_SERVER_1, NTP_SERVER_2);
    consolePrintf("[telemetry] SNTP started (%s, %s) tz=%s\n",
                  NTP_SERVER_1, NTP_SERVER_2, LOG_TZ);
  }

  // Pin to core 0; the Arduino loop() runs on core 1. Still created in a
  // STANDALONE build: it is the WiFi reconnect keeper there (see the note above
  // the task). The stack stays at 8192 because HTTPClient in the dashboard
  // build needs it and a smaller figure here would only differ between builds
  // for no measurable gain.
  xTaskCreatePinnedToCore(telemetryTask, "telemetry", 8192, nullptr, 1, nullptr, 0);

#if STANDALONE
  consolePrintf("[telemetry] STANDALONE build: WiFi up for console/OTA/module view, "
                "no dashboard reporting\n");
#endif
}

// Clear stored WiFi credentials and reboot straight into the config portal. Wired
// to the serial 'w' command — handy when moving the unit to a new network.
void wifiPortalReset() {
  consolePrintf("[telemetry] clearing WiFi credentials, rebooting into setup portal\n");
  WiFiManager wm;
  wm.resetSettings();
  delay(200);
  ESP.restart();
}
