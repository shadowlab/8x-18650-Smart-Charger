/*
 * 8-Cell Li-Ion Battery Analyzer — Remote console (TCP)
 * -----------------------------------------------------
 * A password-protected TCP console on port REMOTE_CONSOLE_PORT. Connect with
 * any raw-TCP terminal:
 *
 *     PuTTY   : session type "Raw", host <device-ip>, port 2323
 *     netcat  : nc <device-ip> 2323
 *     telnet  : telnet <device-ip> 2323      (works; we speak no telnet IAC)
 *
 * WHY THIS EXISTS
 *   The USB-A port is claimed by the barcode scanner (EspUsbHost switches the
 *   USB peripheral from Device to Host mode, which kills the CDC console), so
 *   with the scanner attached the only wired console is the UART0 header. This
 *   gives a console over WiFi instead, so the scanner and the log can coexist.
 *
 * MIRRORING
 *   consolePrintf() writes to BOTH Serial and the connected TCP client, so
 *   nothing is lost when no one is connected. Existing Serial.printf() calls
 *   are untouched and remain USB/UART-only; anything that should also reach
 *   the network goes through consolePrintf(). logMirrorWrite() is available if
 *   a whole subsystem's output should be tee'd.
 *
 * SECURITY
 *   One client at a time. A new connection must send the password (from
 *   REMOTE_CONSOLE_PASS) as its first line before any command is accepted or
 *   any log is streamed. Wrong password disconnects immediately. This is a
 *   LAN tool and the transport is plaintext -- it keeps casual access out, it
 *   is not protection against someone on your network who is trying.
 *
 * COMMANDS
 *   Same two-character set as the serial console (see handleConsoleCommand in
 *   the scheduler), plus:
 *     ?      help
 *     stat   one-line summary of all eight bays
 *     quit   disconnect
 */

#include <Arduino.h>
#include <WiFi.h>
#include <Preferences.h>
#include <time.h>        // localtime_r/strftime for the log timestamps
#include <string.h>      // strchr/memcpy in consolePrintf
#include "battery_analyzer.h"

// ---------------------------------------------------------------------------
// Runtime debug flags
// ---------------------------------------------------------------------------
// Live mask consulted by the DBG() macro. Persisted in the same NVS namespace
// as the calibration data so there's one place holding device settings.
// Changing it takes effect on the very next log call -- no reboot, no reflash,
// which is the whole point: you can turn a probe on while a cycle is running
// and turn it off again when you've seen enough.
uint8_t g_debugFlags = DEBUG_FLAGS_DEFAULT;

void debugFlagsLoad() {
  Preferences p;
  if (!p.begin("batterylab_cal", true)) return;
  g_debugFlags = p.getUChar("dbgflags", DEBUG_FLAGS_DEFAULT);
  p.end();
  if (g_debugFlags) consolePrintf("[dbg] debug flags restored: 0x%02X\n", g_debugFlags);
}

void debugFlagsSet(uint8_t m) {
  g_debugFlags = m;
  Preferences p;
  if (p.begin("batterylab_cal", false)) {
    p.putUChar("dbgflags", m);
    p.end();
  }
  consolePrintf("[dbg] debug flags set: 0x%02X\n", m);
}

// ---------------------------------------------------------------------------
// Provenance helpers (see battery_analyzer.h)
// ---------------------------------------------------------------------------
// Normalise the compiler's date/time into a URL-safe token. Built once on first
// use: __DATE__ is "Sep 16 2026" (note the DOUBLE space before a single-digit
// day) and __TIME__ is "18:04:12", neither of which survives a query string.
// Every run of non-alphanumeric characters collapses to a single '-', so the
// awkward double space does not produce an empty segment.
const char* fwBuildTag() {
  static char tag[28];
  if (tag[0]) return tag;
  const char* src = FW_BUILD_RAW;
  size_t o = 0; bool lastDash = true;          // leading dash suppressed
  for (size_t i = 0; src[i] && o < sizeof(tag) - 1; i++) {
    char c = src[i];
    bool alnum = (c >= '0' && c <= '9') || (c >= 'A' && c <= 'Z') || (c >= 'a' && c <= 'z');
    if (alnum)            { tag[o++] = c; lastDash = false; }
    else if (!lastDash)   { tag[o++] = '-'; lastDash = true; }
  }
  while (o && tag[o-1] == '-') o--;            // no trailing dash
  tag[o] = 0;
  return tag;
}

// CACHED. The telemetry task reads this on every post -- once per 5 s -- and an
// NVS open/read for a value that changes only when calibration is saved is pure
// overhead on a task that also does HTTP. Reads are not flash wear, but the
// latency lands on the posting path.
//
// -1 means "not loaded yet"; 0 is a legitimate value (no wall clock when the
// calibration was saved), so it cannot double as the sentinel.
static int64_t calEpochCache = -1;

uint32_t calEpochGet() {
  if (calEpochCache >= 0) return (uint32_t) calEpochCache;
  Preferences p;
  if (!p.begin("batterylab_cal", true)) return 0;   // do NOT cache a failed open
  calEpochCache = (int64_t) p.getULong("calepoch", 0);
  p.end();
  return (uint32_t) calEpochCache;
}

void calEpochStamp() {
  Preferences p;
  if (!p.begin("batterylab_cal", false)) return;
  uint32_t now = (uint32_t) time(nullptr);
  p.putULong("calepoch", now);
  p.end();
  calEpochCache = (int64_t) now;                    // keep the cache truthful
  consolePrintf("[cal] calibration epoch stamped: %lu\n", (unsigned long) now);
}

static WiFiServer  consoleServer(REMOTE_CONSOLE_PORT);
static WiFiClient  consoleClient;
static bool        clientAuthed = false;
static uint32_t    clientSince  = 0;
static char        rxLine[64];
static uint8_t     rxLen = 0;

// Unauthenticated connections are dropped after this long, so a half-open
// connection can't hold the single client slot indefinitely.
static const uint32_t AUTH_TIMEOUT_MS = 15000;

// ---------------------------------------------------------------------------
// Output
// ---------------------------------------------------------------------------
// Mirror a formatted line to Serial and (if authenticated) the TCP client.
// ---------------------------------------------------------------------------
// Log ring buffer  (feeds the /log page on the OTA server)
// ---------------------------------------------------------------------------
// Every line consolePrintf() emits is also kept here, so the web log viewer can
// show recent history to a browser that connects after the interesting thing
// already happened -- which the TCP console cannot: it only streams live, and
// only to the one client holding the slot.
//
// Lines are addressed by a monotonically increasing sequence number rather than
// a ring index, so a poller can ask for "everything after N" and detect (by the
// gap) that it fell behind and lines were overwritten.
//
// Thread-safety: consolePrintf() is called from loopTask AND the telemetry task,
// so the append runs inside a portMUX critical section. It is short and does no
// allocation, so holding the spinlock is cheap.
// Raised from 100. Every Serial.print* site in the sketch was converted to
// consolePrintf, so this ring now receives ALL log output -- boot messages,
// WiFi/NVS/DS18B20 chatter and the sim's periodic dumps -- not just the
// operational tags it used to see. At 100 lines the interesting history was
// being pushed out within seconds of a busy moment.
//
// Cost is LOG_LINES x LOG_COLS bytes of static RAM: 300 x 128 = 38 KB. The
// ESP32-S3-WROOM-1U-N16R8 has 8 MB of PSRAM and 512 KB internal SRAM, so this
// is affordable; drop it back if internal SRAM ever gets tight.
static const uint16_t LOG_LINES = 300;
static const uint8_t  LOG_COLS  = 128;
static char           logRing[LOG_LINES][LOG_COLS];
static uint32_t       logSeqNext = 0;             // total lines ever written
static char           logPend[LOG_COLS];          // partial line awaiting its newline
static uint8_t        logPendLen = 0;
static portMUX_TYPE   logMux = portMUX_INITIALIZER_UNLOCKED;

static void logCommitLine() {                     // caller holds logMux
  logPend[logPendLen] = 0;
  char* slot = logRing[logSeqNext % LOG_LINES];
  memcpy(slot, logPend, logPendLen + 1);
  logSeqNext++;
  logPendLen = 0;
}

static void logPush(const char* s) {
  portENTER_CRITICAL(&logMux);
  for (const char* p = s; *p; p++) {
    char c = *p;
    if (c == '\r') continue;                      // normalise; we re-add CR on output
    if (c == '\n') { logCommitLine(); continue; }
    if (logPendLen >= LOG_COLS - 1) logCommitLine();   // hard-wrap an overlong line
    logPend[logPendLen++] = c;
  }
  portEXIT_CRITICAL(&logMux);
}

uint32_t logSeqLatest() { return logSeqNext; }

uint32_t logSeqOldest() {
  return (logSeqNext > LOG_LINES) ? (logSeqNext - LOG_LINES) : 0;
}

// Copy the line with sequence number `seq` into out[]. False if that line has
// already been overwritten or has not been written yet.
bool logGetLine(uint32_t seq, char* out, size_t cap) {
  if (!out || cap == 0) return false;
  bool ok = false;
  portENTER_CRITICAL(&logMux);
  if (seq < logSeqNext && seq >= ((logSeqNext > LOG_LINES) ? logSeqNext - LOG_LINES : 0)) {
    strncpy(out, logRing[seq % LOG_LINES], cap - 1);
    out[cap - 1] = 0;
    ok = true;
  }
  portEXIT_CRITICAL(&logMux);
  return ok;
}

// Write to the TCP client translating LF -> CRLF.
//
// WHY: the firmware's log lines end in a bare "\n", which is right for a serial
// terminal but not for a raw TCP socket. PuTTY in Raw mode performs no newline
// translation, so a bare LF moves down a row WITHOUT returning to column 0 and
// the output stair-steps off the right edge. netcat on a Unix terminal happens
// to cope; PuTTY does not. Translating here fixes every raw client and leaves
// the Serial output untouched.
static void clientWriteCrLf(const char* s) {
  if (!consoleClient || !consoleClient.connected()) return;
  const char* start = s;
  for (const char* p = s; *p; p++) {
    if (*p == '\n') {
      if (p > start) consoleClient.write((const uint8_t*)start, p - start);
      consoleClient.write((const uint8_t*)"\r\n", 2);
      start = p + 1;
    }
  }
  if (*start) consoleClient.print(start);
}

// ---------------------------------------------------------------------------
// Log timestamps
// ---------------------------------------------------------------------------
// Every line consolePrintf() emits is prefixed with the time.
//
//   "09-15 11:53:19 "  wall clock, once SNTP has synced
//   "+00:04:12.318 "   uptime, before sync and whenever the unit is offline
//
// The uptime fallback matters more than it looks. This rig runs unattended for
// hours and is often on a LAN with no internet; a log where some lines had no
// time at all would be worse than one with a consistent relative clock. The
// leading '+' makes the two impossible to confuse.
//
// Sync is detected by reading the clock, not a flag, so a LATE sync is picked up
// automatically -- lines before it read as uptime, lines after as wall clock,
// with no restart needed.
static void logTimestamp(char* out, size_t cap) {
  time_t nowSec = time(nullptr);
  struct tm tmv;
  if (nowSec > 1600000000 && localtime_r(&nowSec, &tmv)) {
    strftime(out, cap, "%m-%d %H:%M:%S ", &tmv);
    return;
  }
  uint32_t ms = millis();
  snprintf(out, cap, "+%02u:%02u:%02u.%03u ",
           (unsigned)(ms / 3600000UL),
           (unsigned)((ms / 60000UL) % 60UL),
           (unsigned)((ms / 1000UL) % 60UL),
           (unsigned)(ms % 1000UL));
}

// True when the next character written begins a new line. Tracked ACROSS calls
// because consolePrintf() is used for partial lines too -- several call sites
// build one line from multiple calls, and stamping each fragment would litter
// the timestamp through the middle of the text.
static bool atLineStart = true;

void consolePrintf(const char* fmt, ...) {
  char buf[256];
  va_list ap;
  va_start(ap, fmt);
  int n = vsnprintf(buf, sizeof(buf), fmt, ap);
  va_end(ap);
  if (n <= 0) return;

  // Walk the text, inserting a stamp at the start of every line it contains --
  // not just at the start of this call. A single printf carrying embedded
  // newlines is common here (help text, multi-line summaries), and those inner
  // lines deserve stamps too.
  char stamp[24];
  const char* p = buf;
  while (*p) {
    if (atLineStart) {
      logTimestamp(stamp, sizeof(stamp));
      Serial.print(stamp);
      logPush(stamp);
      if (consoleClient && consoleClient.connected() && clientAuthed) {
        consoleClient.print(stamp);
      }
      atLineStart = false;
    }
    const char* nl = strchr(p, '\n');
    size_t seg = nl ? (size_t)(nl - p + 1) : strlen(p);
    char chunk[257];
    memcpy(chunk, p, seg);
    chunk[seg] = 0;
    Serial.print(chunk);
    logPush(chunk);
    if (consoleClient && consoleClient.connected() && clientAuthed) {
      clientWriteCrLf(chunk);
    }
    if (nl) atLineStart = true;
    p += seg;
  }
}

// Write straight to the client only (used for command replies and the banner,
// which would be noise on the serial console).
static void clientPrintf(const char* fmt, ...) {
  if (!consoleClient || !consoleClient.connected()) return;
  char buf[256];
  va_list ap;
  va_start(ap, fmt);
  int n = vsnprintf(buf, sizeof(buf), fmt, ap);
  va_end(ap);
  if (n > 0) consoleClient.print(buf);
}

bool consoleClientConnected() {
  return consoleClient && consoleClient.connected() && clientAuthed;
}

// ---------------------------------------------------------------------------
// Command handling
// ---------------------------------------------------------------------------
static void printHelp() {
  clientPrintf("\r\nCommands (bay is 1-8):\r\n");
  clientPrintf("  c<n>   capacity test        r<n>   DCIR\r\n");
  clientPrintf("  g<n>   charge               y<n>   full cycle\r\n");
  clientPrintf("  s<n>   stop                 h<n>   characterize holder\r\n");
  clientPrintf("  w*     clear WiFi creds and re-provision\r\n");
  clientPrintf("  stat   summary of all bays\r\n");
  clientPrintf("  dbg    show debug mask;  dbg <n>  set it\r\n");
  clientPrintf("         bits: 1=telemetry 2=dcir 4=charge 8=sense 16=info\r\n");
  clientPrintf("         sum the bits you want -- 6=dcir+charge, 31=all, 0=off\r\n");
  clientPrintf("         16=info is boot/status chatter and defaults ON;\r\n");
  clientPrintf("         faults, grades and thermal events always print\r\n");
  clientPrintf("         (replaces the mask, does not add to it; persists in NVS)\r\n");
#if STANDALONE
  clientPrintf("  res    dump stored results as CSV;  res clear [n]  wipe history\r\n");
  clientPrintf("  ref    show calibration reference;  ref <v>  set it\r\n");
  clientPrintf("         these are also on the web UI: /bays has per-bay\r\n");
  clientPrintf("         buttons, /results the stored history\r\n");
  clientPrintf("         one value, read as A (current gain), C (temp offset)\r\n");
  clientPrintf("         or mOhm (holder cal) by whichever routine runs next\r\n");
#else
  clientPrintf("  dash   show dashboard address;  dash <host[:port]>  set it\r\n");
#endif
  clientPrintf("  chgreset <n>|all   reset charge gain to 1.0000 (e.g. after a bad cal)\r\n");
  clientPrintf("  ?      this help            quit   disconnect\r\n\r\n");
}

// Which cell is in a bay, for the stat table.
//
// An EMPTY barcode reliably means "nothing scanned": onCellRemoved() and
// resetCell() both clear the field, so a stale code cannot survive a cell being
// pulled or a bay being reset. That is what makes <UNSCANNED> trustworthy rather
// than merely probable.
//
// noMatch gets its own marker. The barcode WAS scanned -- it is sitting right
// there -- but the dashboard had no approved cell type for it, so the bay is
// stalled waiting on a human. Showing the code alone would read as "configured"
// and hide the reason nothing is happening.
static const char* cellBarcodeName(uint8_t n) {
  static char buf[16];
#if STANDALONE
  // Nothing is ever scanned in this build, so <UNSCANNED> would read as a fault.
  // An empty label here means the bay is genuinely unconfigured -- which in a
  // STANDALONE build only happens when the STANDALONE_* profile was rejected.
  if (cells[n].barcode[0] == 0) return cells[n].present ? "<NO PROFILE>" : "<EMPTY>";
#else
  if (cells[n].barcode[0] == 0) return "<UNSCANNED>";
#endif
  if (cells[n].noMatch) {
    snprintf(buf, sizeof(buf), "%s?", cells[n].barcode);   // scanned, no match
    return buf;
  }
  return cells[n].barcode;
}

static void printStatus() {
  clientPrintf("\r\nbay  cell         state       V       I(A)     cap(mAh)  DCIR(mO)  T(C)\r\n");
  for (uint8_t n = 0; n < 8; n++) {
    clientPrintf("B%u   %-11s  %-10s  %6.3f  %7.3f  %8.0f  %8.1f  %4.1f\r\n",
                 n + 1,
                 cellBarcodeName(n),
                 cellStateName(n),
                 cells[n].voltage_V,
                 cells[n].current_mA / 1000.0f,
                 cells[n].capacity_mAh,
                 cells[n].dcir_mOhm,
                 cells[n].temperature_C);
  }
  clientPrintf("ambient %.1f C    ? = scanned but no approved match\r\n", ambientTemp_C);
  {
    uint32_t e = calEpochGet();
    char when[24] = "never";
    if (e) {
      time_t t = (time_t) e; struct tm tmv;
      if (localtime_r(&t, &tmv)) strftime(when, sizeof(when), "%Y-%m-%d %H:%M", &tmv);
    }
    clientPrintf("fw %s   calibrated %s\r\n\r\n", fwBuildTag(), when);
  }
}

// Handle one complete line from the client.
static void handleLine(char* line) {
  // Trim trailing CR/LF/space.
  int len = strlen(line);
  while (len > 0 && (line[len-1] == '\r' || line[len-1] == '\n' || line[len-1] == ' ')) {
    line[--len] = 0;
  }
  if (len == 0) return;

  if (!clientAuthed) {
    if (strcmp(line, REMOTE_CONSOLE_PASS) == 0) {
      clientAuthed = true;
      clientPrintf("\r\nBattery Lab remote console. Type ? for help.\r\n\r\n");
      DBG(DBG_INFO, "[console] client authenticated from %s\n",
                    consoleClient.remoteIP().toString().c_str());
    } else {
      clientPrintf("Authentication failed.\r\n");
      DBG(DBG_INFO, "[console] failed auth from %s\n",
                    consoleClient.remoteIP().toString().c_str());
      consoleClient.stop();
    }
    return;
  }

  if (strcmp(line, "?") == 0 || strcmp(line, "help") == 0) { printHelp();   return; }
  if (strcmp(line, "stat") == 0)                           { printStatus(); return; }
  if (strcmp(line, "quit") == 0 || strcmp(line, "exit") == 0) {
    clientPrintf("Bye.\r\n");
    consoleClient.stop();
    return;
  }

  // Everything else goes to the shared two-character command dispatcher, so the
  // serial and remote consoles can never drift apart.
  const char* reply = handleConsoleCommand(line);
  clientPrintf("%s\r\n", reply ? reply : "Unknown command. Type ? for help.");
}

// ---------------------------------------------------------------------------
// Lifecycle
// ---------------------------------------------------------------------------
void remoteConsoleInit() {
  consoleServer.begin();
  consoleServer.setNoDelay(true);
  DBG(DBG_INFO, "[console] remote console listening on port %u\n", REMOTE_CONSOLE_PORT);
  // Unconditional, not DBG_INFO: the build stamp is the first thing you want
  // when a log is pasted into a bug report weeks later.
  consolePrintf("[fw] build %s, calibration epoch %lu\n",
                fwBuildTag(), (unsigned long) calEpochGet());
}

// Non-blocking; call from loop().
void remoteConsoleTick() {
  // Accept a new client only when the slot is free. A second connection while
  // one is active is refused with a note rather than silently dropped, so it's
  // obvious why it didn't work.
  if (consoleServer.hasClient()) {
    if (consoleClient && consoleClient.connected()) {
      WiFiClient reject = consoleServer.accept();
      reject.print("Console busy: another client is connected.\r\n");
      reject.stop();
    } else {
      consoleClient = consoleServer.accept();
      consoleClient.setNoDelay(true);
      clientAuthed = false;
      clientSince  = millis();
      rxLen = 0;
      consoleClient.print("Password: ");
      DBG(DBG_INFO, "[console] connection from %s\n",
                    consoleClient.remoteIP().toString().c_str());
    }
  }

  if (!consoleClient || !consoleClient.connected()) {
    if (clientAuthed) {                      // just dropped
      clientAuthed = false;
      DBG(DBG_INFO, "[console] client disconnected\n");
    }
    return;
  }

  // Drop a connection that never authenticates.
  if (!clientAuthed && (millis() - clientSince > AUTH_TIMEOUT_MS)) {
    consoleClient.print("\r\nTimed out waiting for password.\r\n");
    consoleClient.stop();
    DBG(DBG_INFO, "[console] auth timeout\n");
    return;
  }

  while (consoleClient.available()) {
    char c = consoleClient.read();
    if (c == '\n' || c == '\r') {
      if (rxLen > 0) {
        rxLine[rxLen] = 0;
        handleLine(rxLine);
        rxLen = 0;
      }
    } else if (rxLen < sizeof(rxLine) - 1) {
      rxLine[rxLen++] = c;
    }
    // Overlong lines are truncated rather than wrapped, so a runaway paste
    // can't spill into the next command.
  }
}
