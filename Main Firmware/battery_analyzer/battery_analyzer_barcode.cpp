/*
 * 8-Cell Li-Ion Battery Analyzer — Barcode Subsystem (USB HID host)
 * ----------------------------------------------------------------
 * The cell scanner is a 2.4 GHz wireless unit whose USB dongle plugs into the
 * ESP32-S3's USB host port (GPIO19 = D-, GPIO20 = D+). The dongle presents as a
 * standard USB HID keyboard, so the ESP32-S3 runs a USB HID HOST: it enumerates
 * the dongle, decodes its keystrokes into a barcode string (terminated by Enter),
 * then looks up that cell-type's test parameters from the dashboard and applies
 * them to the currently-selected cell.
 *
 * Why USB, not BLE: the ESP32 shares ONE 2.4 GHz radio between WiFi and BLE.
 * Running a BLE HID host for the scanner alongside the WiFi telemetry link caused
 * coexistence problems (late/dropped telemetry, scanner disconnects). The dongle
 * does its own RF on a separate radio and reaches us over wired USB, so the ESP32
 * radio is free for WiFi only. Console therefore stays on UART0 (USB PHY is busy
 * hosting the scanner) — set "USB CDC On Boot: Disabled" in Tools.
 *
 * Flow:  select slot on the encoder -> scan cell -> "B001" assembled here ->
 *        GET get_cell_params.php?barcode=B001 -> applyCellParams(selected, ...).
 *
 * Library: EspUsbHost (tanakamasayuki) — USB HID host for ESP32-S2/S3.
 *           Uses the 2.x callback API (registered lambdas, no inheritance),
 *           which spawns its own FreeRTOS task — no polling call needed
 *           from loop() as the 1.x API required.
 *
 * VERIFY on hardware:
 *   - the dongle enumerates as a boot-protocol HID keyboard (most do)
 *   - the scanner appends Enter (CR) after each barcode (configure it if not)
 *   - 5 V VBUS is supplied to the USB host port for the dongle
 * Keep dashHost() / USER_HASH in sync with the telemetry module.
 */

#include "battery_analyzer.h"           // defines SIM_MODE — must be included BEFORE any #if SIM_MODE guard

// STANDALONE builds have no dashboard to look a barcode up against: cell
// parameters come from the compiled-in STANDALONE_* profile, applied by
// onCellInserted(). The entire module is therefore compiled out rather than
// left in as dead weight, which also keeps EspUsbHost out of the binary -- it
// is what puts the USB peripheral into Host mode and kills the CDC console.
//
// Callers (barcodeInit, barcodeTick, barcodeAdoptRequest) are guarded at their
// call sites, so nothing here needs a stub.
#if !STANDALONE
#if !SIM_MODE
#include <EspUsbHost.h>                 // USB HID host — real hardware only (SIM adopts via dashboard)
#endif
#include <WiFi.h>
#include <HTTPClient.h>
#include <string.h>

// dashHost() / USER_HASH / CD_UNIT_ID live in the header (single source of truth)
static const char* PARAM_PATH   = DASH_BASE "/get_cell_params.php";
static const char* CONTROL_PATH = DASH_BASE "/get_module_control.php";

#if !SIM_MODE
// --- barcode assembly (written in the USB HID key callback) ---
//
// SCAN_MAX was 12, which held only 11 characters plus the terminator. Cell
// barcodes here are 4 characters so it was never hit in normal use -- but the
// scanner's own command barcodes emit longer strings, and "%%SPECCODE1" landed
// at exactly 11, silently truncated with no way to tell from the log. Ordinary
// 1D symbologies run to 20-30 characters, so 48 removes the question entirely
// at a cost of a few dozen bytes.
#define SCAN_MAX 48

// Completed lines are held in a small RING, not a single slot.
//
// The old code captured a finished line only `if (!pending)`, so when the
// scanner emitted two lines back to back -- an echo followed by its answer, a
// few milliseconds apart -- the SECOND was dropped without trace. barcodeTick()
// runs from loop() and cannot possibly drain the first in that window. That is
// almost certainly why a battery-level query showed the echo and nothing else.
//
// Four slots is ample: the producer is a human with a scanner, the consumer runs
// every loop iteration. Overflow drops the OLDEST and says so, because silently
// losing a scan is what caused this.
#define SCAN_QUEUE 4
static char          scanBuf[SCAN_MAX];
static uint8_t       scanLen     = 0;
static char          scanQueue[SCAN_QUEUE][SCAN_MAX];
static uint8_t       scanCell[SCAN_QUEUE];
static volatile uint8_t scanHead = 0;          // next slot to write
static volatile uint8_t scanTail = 0;          // next slot to read
static volatile bool scanOverflow = false;
static volatile bool scanTruncated = false;

// --- USB HID host: decode keystrokes into a barcode terminated by Enter -------
// In the 2.x EspUsbHost API, we instantiate the host directly and register a
// lambda via onKeyboard(). The callback fires from the library's own FreeRTOS
// task on both key-press and key-release, so we filter on event.pressed to
// stay 1.x-compatible in behaviour. We consume event.ascii for printable
// characters and the raw HID keycode (0x28) for the Enter terminator so we
// don't depend on how Enter maps to ASCII.
//
// Thread-safety note: this callback runs on a different task than barcodeTick().
// The ring is a single-producer / single-consumer queue -- this callback is the
// only writer of scanHead, barcodeTick() the only writer of scanTail -- and the
// slot contents are filled BEFORE scanHead advances. A reader that sees the new
// head therefore sees a complete line. Safe on ESP32 without an explicit mutex,
// given aligned byte indices and the volatile head/tail.
static EspUsbHost usbHost;
static void scannerKeyboardCallback(const EspUsbHostKeyboardEvent &event) {
  if (!event.pressed) return;                    // ignore key-up (2.x fires both)
  if (event.keycode == 0x28) {                   // HID Enter -> end of barcode
    if (scanLen > 0) {
      scanBuf[scanLen] = 0;
      uint8_t next = (uint8_t)((scanHead + 1) % SCAN_QUEUE);
      if (next == scanTail) {                    // full -- drop the oldest
        scanTail = (uint8_t)((scanTail + 1) % SCAN_QUEUE);
        scanOverflow = true;
      }
      strncpy(scanQueue[scanHead], scanBuf, SCAN_MAX - 1);
      scanQueue[scanHead][SCAN_MAX - 1] = 0;
      // Target = the bay on SCREEN: the auto-prompted bay while the full-screen
      // AWAITING SCAN prompt is up, otherwise the encoder selection. Captured
      // at Enter time, so what the operator was looking at is what it hits.
      scanCell[scanHead] = displaySelectedCell();
      scanHead = next;
    }
    scanLen = 0;
  } else if (event.ascii >= 0x20 && event.ascii < 0x7F) {  // printable barcode character
    if (scanLen < SCAN_MAX - 1) scanBuf[scanLen++] = (char)event.ascii;
    else scanTruncated = true;                   // say so rather than silently clip
  }
  // everything else (modifiers, function keys, dead keys with ascii==0) is ignored
}
#endif  // !SIM_MODE — USB scanner is real-hardware only

void barcodeInit() {
#if !SIM_MODE
  usbHost.onKeyboard(scannerKeyboardCallback);   // register handler before begin()
  if (!usbHost.begin()) {                        // start USB host stack (GPIO19/20)
    consolePrintf("[barcode] EspUsbHost begin failed: %s\n", usbHost.lastErrorName());
  }
#endif
}

// --- parameter lookup: runs in loop() context ---
static bool fetchAndApply(const char* code, uint8_t cell) {
  if (WiFi.status() != WL_CONNECTED) return false;
  bool ok = false;
  HTTPClient http;
  String url = String("http://") + dashHost() + PARAM_PATH +
               "?UserHash=" + USER_HASH + "&barcode=" + code;
  if (!http.begin(url)) return false;
  http.setConnectTimeout(2000);
  http.setTimeout(3000);                 // bounded so a stall can't freeze the loop/cutoff
  int rc = http.GET();
  if (rc == 200) {
    String body = http.getString();               // "dischargeA|cutoffV|capacity[|chargeV[|chargeA]]" or <ERROR_*>
    int p1 = body.indexOf('|');
    int p2 = body.indexOf('|', p1 + 1);
    if (p1 > 0 && p2 > p1) {                        // success payload
      // Field 0 (dischargeA) and any trailing chargeA are the cell type's rated
      // charge/discharge RATES. This board's discharge is a fixed resistive load and
      // charge is the TP4056's fixed PROG current, so those rates aren't linked --
      // only cutoff, capacity, and the charge target voltage are applied. (Parse is
      // tolerant of the payload carrying or omitting the trailing chargeA field.)
      float cV  = body.substring(p1 + 1, p2).toFloat();
      int   p3  = body.indexOf('|', p2 + 1);
      float cap, chgV = 0;
      if (p3 > p2) {                                // charge target present
        int p4 = body.indexOf('|', p3 + 1);
        cap  = body.substring(p2 + 1, p3).toFloat();
        chgV = (p4 > p3) ? body.substring(p3 + 1, p4).toFloat()
                         : body.substring(p3 + 1).toFloat();
      } else {
        cap = body.substring(p2 + 1).toFloat();
      }
      if (applyCellParams(cell, cV, cap, chgV)) {
        ok = true;
        cells[cell].noMatch = false;
        strncpy(cells[cell].barcode, code, sizeof(cells[cell].barcode) - 1);
        cells[cell].barcode[sizeof(cells[cell].barcode) - 1] = 0;
        consolePrintf("[barcode] cell %u <- %s : cutoff %.2fV cap %.0f chg %.2fV (rates hardware-fixed)\n",
                      cell + 1, code, cV, cap, chgV);
      } else {                                       // cutoff voltage out of range
        displayMessage("Unsafe Params", "Check cutoff V", 4000);
        consolePrintf("[barcode] %s rejected: cutoff %.2fV out of range\n",
                      code, cV);
      }
    } else if (body.indexOf("ERROR_NOT_FOUND") >= 0) {
      cells[cell].noMatch = true;                    // unverified — do not act
      displayMessage("No Matching Cell", "Add via dashboard", 4000);
      consolePrintf("[barcode] %s: no approved match — register on dashboard\n", code);
    } else {
      displayMessage("Lookup Error", "", 4000);
      consolePrintf("[barcode] %s: %s\n", code, body.c_str());
    }
  } else {
    displayMessage("Lookup Error", "", 4000);
    consolePrintf("[barcode] lookup HTTP %d\n", rc);
  }
  http.end();
  return ok;
}

// --- web-typed barcode adoption (driven by the dashboard) ---
// The telemetry channel flags "module n has a web-typed barcode pending" via the
// i+100 response code (set from core 0); the actual string is fetched here.
static volatile bool adoptReq[8]  = {false};
static uint32_t      lastAdopt[8] = {0};

void barcodeAdoptRequest(uint8_t n) {            // called from the telemetry task
  if (n < 8) adoptReq[n] = true;
}

// Fetch the web-typed barcode (if any) for module n from the dashboard.
// Response: "<bc,restart|bc,restart|...>" (8 segments; the endpoint only exposes
// a barcode for slots in state 1). The restart field is ignored — restart is
// handled via the i+300 command on the telemetry channel. Returns true and fills
// out[] when slot n has a non-empty barcode.
static bool fetchWebBarcode(uint8_t n, char* out, size_t cap) {
  if (WiFi.status() != WL_CONNECTED) return false;
  HTTPClient http;
  String url = String("http://") + dashHost() + CONTROL_PATH +
               "?UserHash=" + USER_HASH + "&CDUnitID=" + String(CD_UNIT_ID);
  if (!http.begin(url)) return false;
  http.setConnectTimeout(2000);
  http.setTimeout(3000);                 // bounded so a stall can't freeze the loop/cutoff
  bool got = false;
  int rc = http.GET();
#if SIM_MODE
  DBG(DBG_INFO, "[sim/bc] slot %u GET get_module_control -> HTTP %d\n", n + 1, rc);
#endif
  if (rc == 200) {
    String body = http.getString();              // "<bc,restart|bc,restart|...>"
#if SIM_MODE
    DBG(DBG_INFO, "[sim/bc] slot %u body: %s\n", n + 1, body.c_str());
#endif
    int lt = body.indexOf('<'), gt = body.indexOf('>');
    if (lt >= 0 && gt > lt) {
      String inner = body.substring(lt + 1, gt);
      int seg = 0, from = 0;                      // walk to the n-th segment
      while (seg < n && from >= 0) {
        int bar = inner.indexOf('|', from);
        from = (bar < 0) ? -1 : bar + 1;
        seg++;
      }
      if (from >= 0) {
        int    barEnd  = inner.indexOf('|', from);
        String segment = (barEnd < 0) ? inner.substring(from) : inner.substring(from, barEnd);
        int    comma   = segment.indexOf(',');
        String code    = (comma < 0) ? segment : segment.substring(0, comma);
        code.trim();
        if (code.length() > 0) {
          strncpy(out, code.c_str(), cap - 1);
          out[cap - 1] = 0;
          got = true;
        }
      }
    }
  }
#if SIM_MODE
  DBG(DBG_INFO, "[sim/bc] slot %u parsed barcode: %s\n", n + 1, got ? out : "(none for this slot)");
#endif
  http.end();
  return got;
}

// Is this scan the SCANNER reporting its own battery level, rather than a cell?
//
// The handheld answers its %%SPECCODE1 command barcode by typing the result as
// ordinary keystrokes -- observed as "Battery:  70%" (13 chars, two spaces). It
// arrives through exactly the same HID path as a cell barcode, so without this
// it goes to get_cell_params.php as a lookup, which fails twice over: no cell
// matches, and the '%' and spaces are not URL-encoded, so the request itself
// came back HTTP 400.
//
// Matching is deliberately loose -- case-insensitive "batt" anywhere, then the
// first run of digits -- because the exact wording is firmware-dependent on the
// scanner and a stricter match would break on the next model. A cell barcode
// containing "batt" would be misread, which is why the caller logs the raw line
// either way and this only fires when digits follow.
static bool parseScannerBattery(const char* code, int* pctOut) {
  if (!code || !pctOut) return false;
  const char* p = code;
  bool found = false;
  for (; *p; p++) {
    if ((p[0]=='B'||p[0]=='b') && (p[1]=='A'||p[1]=='a') &&
        (p[2]=='T'||p[2]=='t') && (p[3]=='T'||p[3]=='t')) { found = true; break; }
  }
  if (!found) return false;
  for (; *p && (*p < '0' || *p > '9'); p++) { }   // skip to the first digit
  if (!*p) return false;
  int v = 0;
  for (; *p >= '0' && *p <= '9'; p++) v = v * 10 + (*p - '0');
  if (v < 0 || v > 100) return false;             // not a percentage
  *pctOut = v;
  return true;
}

void barcodeTick() {
#if !SIM_MODE
  // Note: no usbHost.task() here — EspUsbHost 2.x runs its own FreeRTOS task,
  // and the keyboard callback fires from that task directly into our globals.

  // Drain every queued scan (HTTP runs here, in loop() context).
  //
  // EVERY completed line is logged before anything else happens to it, whether or
  // not it resolves to a cell. The scanner's own command barcodes -- battery
  // level, config queries -- come back as ordinary keystrokes, and without this
  // there was no way to see what they returned: the reply either failed lookup
  // with a generic message, or was dropped entirely as a second line.
  if (scanOverflow) {
    scanOverflow = false;
    consolePrintf("[barcode] scan queue overflowed -- oldest line(s) dropped\n");
  }
  if (scanTruncated) {
    scanTruncated = false;
    consolePrintf("[barcode] a scan hit the %d-char limit and was truncated\n",
                  SCAN_MAX - 1);
  }
  while (scanTail != scanHead) {
    char  code[SCAN_MAX];
    strncpy(code, scanQueue[scanTail], SCAN_MAX - 1);
    code[SCAN_MAX - 1] = 0;
    uint8_t cell = scanCell[scanTail];
    scanTail = (uint8_t)((scanTail + 1) % SCAN_QUEUE);

    consolePrintf("[barcode] scanned (%u chars): \"%s\"\n",
                  (unsigned) strlen(code), code);

    // Scanner battery report -- show it and stop. Deliberately BEFORE the cell
    // lookup: this is not a cell, so it must not mark a bay noMatch, and its
    // '%' would break the query URL anyway.
    int battPct;
    if (parseScannerBattery(code, &battPct)) {
      char line[24];
      snprintf(line, sizeof(line), "%d%% remaining", battPct);
      displayMessage("Scanner Battery", line, 5000);
      consolePrintf("[barcode] scanner battery: %d%%\n", battPct);
      continue;
    }

    // The selected bay must actually be WAITING for a barcode.
    //
    // Without this a scan landed on whatever bay the encoder happened to be
    // pointing at, running or not, and a failed lookup set noMatch on it. Seen
    // in practice: scanning an unrelated code while bay 1 was mid-charge as B045
    // left that bay displaying "No ID" for the rest of its cycle -- the cell was
    // fine, the cycle was fine, only the flag was wrong.
    //
    // The WEB adoption path further down has always had this guard
    // (`if (!cells[n].awaitScan) continue;`). The USB scan path never did, which
    // is the whole bug: two routes to the same action, only one of them checked.
    if (!cells[cell].awaitScan) {
      // Self-heal a bay wrongly flagged by an earlier stray scan. A configured
      // cell cannot legitimately be noMatch -- that flag only means "a barcode
      // was scanned and did not resolve", which by definition is not true of a
      // bay already running under a known barcode.
      if (cells[cell].noMatch) {
        cells[cell].noMatch = false;
        consolePrintf("[barcode] cell %u: cleared a stale No-ID flag\n", cell + 1);
      }
      displayMessage("Bay Busy", "Not awaiting a scan", 3000);
      consolePrintf("[barcode] cell %u is not awaiting a scan -- \"%s\" ignored\n",
                    cell + 1, code);
      continue;
    }

    if (fetchAndApply(code, cell))                 // configured -> begin cycling,
      startCycle(cell);                            // same as web-barcode adoption
  }
#endif  // !SIM_MODE — USB scanner is real-hardware only

  // Service a web-typed barcode the dashboard flagged (i+100): same lookup+apply
  // path as a scan, then auto-start the cycle so the dashboard's barcode field
  // drives the device. Cooldown avoids hammering on an unrecognised barcode.
  for (uint8_t n = 0; n < 8; n++) {
    if (!adoptReq[n]) continue;
    adoptReq[n] = false;
    if (!cells[n].awaitScan) continue;             // already configured -> ignore
    if (millis() - lastAdopt[n] < 15000) continue; // recently attempted -> back off
    lastAdopt[n] = millis();
    char code[12];
    if (fetchWebBarcode(n, code, sizeof(code)) && fetchAndApply(code, n))
      startCycle(n);                               // configured -> begin cycling
  }
}

#endif  // !STANDALONE
