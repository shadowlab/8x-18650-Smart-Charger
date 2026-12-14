/*
 * 8-Cell Li-Ion Battery Analyzer — HTTP OTA update
 * ------------------------------------------------
 * A password-protected firmware update page on port OTA_HTTP_PORT.
 *
 *     http://<device-ip>/          upload form
 *     POST /update                 multipart .bin upload
 *     http://<device-ip>/status    plain-text readiness check
 *     http://<device-ip>/temps     DS18B20 bay remap (reassign known sensors)
 *     http://<device-ip>/log       live console log in the browser (+ backlog)
 *
 * Browse to the root, authenticate, pick the .bin the Arduino IDE produced
 * (Sketch > Export Compiled Binary), and upload. Or from the command line:
 *
 *     curl -u admin:PASSWORD -F "firmware=@battery_analyzer.ino.bin" \
 *          http://<device-ip>/update
 *
 * WHY THIS EXISTS
 *   Reflashing over USB means unplugging the barcode scanner, changing the
 *   USB CDC board setting, and physically reaching the unit. WiFiManager has
 *   its own /update page, but it only runs while the config portal is up --
 *   once the device joins a network the portal stops, so it isn't available
 *   in normal operation. This one is.
 *
 * SAFETY INTERLOCK
 *   An update reboots the device. Refused while any bay is charging,
 *   discharging, measuring DCIR, resting, or in self-discharge -- either
 *   current is flowing (a reboot leaves the load switch and MOSFET gates in an
 *   undefined state until firmware re-initialises them) or an elapsed timer
 *   lives only in RAM and a reboot silently invalidates the result. The
 *   refusal names the offending bays.
 *
 *   ?force=1 overrides, for when the in-flight results genuinely don't matter.
 *   It does NOT make a mid-discharge update safe; it only says you accept it.
 *   Loads are commanded off before the reboot either way, but that is an I2C
 *   write, not a hardware interlock.
 *
 * SECURITY
 *   HTTP Basic auth over plaintext HTTP on the LAN: it keeps casual access out
 *   and is not protection against someone on your network who is trying.
 *   Change OTA_HTTP_USER / OTA_HTTP_PASS from the defaults.
 */

#include <Arduino.h>
#include <WiFi.h>
#include <WebServer.h>
#include <time.h>        // localtime_r/strftime for the stored-result timestamps
#include <ctype.h>      // isdigit/isxdigit in the /cmd allowlist
#include <Update.h>
#include "battery_analyzer.h"

static WebServer otaServer(OTA_HTTP_PORT);
static bool      otaStarted   = false;   // an upload is in progress
static bool      otaForced    = false;   // this upload used ?force=1
static uint32_t  otaRebootAt  = 0;       // millis() to reboot at, 0 = no reboot pending

// ---------------------------------------------------------------------------
// Auth
// ---------------------------------------------------------------------------
static bool requireAuth() {
  if (otaServer.authenticate(OTA_HTTP_USER, OTA_HTTP_PASS)) return true;
  otaServer.requestAuthentication();
  return false;
}

// ---------------------------------------------------------------------------
// Pages
// ---------------------------------------------------------------------------
static const char PAGE_HEAD[] PROGMEM =
  "<!DOCTYPE html><html><head><meta charset='utf-8'>"
  "<meta name='viewport' content='width=device-width,initial-scale=1'>"
  "<title>Battery Lab WebUI</title><style>"
  "body{background:#111;color:#eee;font-family:system-ui,sans-serif;margin:0;padding:24px}"
  "h1{font-size:20px;margin:0 0 4px}"
  ".sub{color:#888;font-size:13px;margin-bottom:20px}"
  ".card{background:#1c1c1c;border:1px solid #333;border-radius:8px;padding:18px;max-width:520px}"
  ".ok{color:#5cba5c}.warn{color:#e0a030}.err{color:#e05050}"
  "input[type=file]{margin:12px 0;color:#ccc}"
  "button{background:#2a6ea6;color:#fff;border:0;border-radius:5px;padding:9px 16px;font-size:14px;cursor:pointer}"
  "button:disabled{background:#444;cursor:not-allowed}"
  "table{border-collapse:collapse;margin-top:10px;font-size:13px}"
  "td{padding:2px 12px 2px 0}"
  "</style></head><body><h1>Battery Lab</h1>"
  "<div class='card'>";

static const char PAGE_TAIL[] PROGMEM = "</div></body></html>";

static void handleRoot() {
  if (!requireAuth()) return;

  char reason[192];
  uint8_t blocking = otaBlockingBays(reason, sizeof(reason));

  String p = FPSTR(PAGE_HEAD);
  p += "<h1 style='font-size:18px;margin-bottom:4px'>Firmware update</h1>";
  p += "<div class='sub'>upload a new .bin over the air</div>";
  if (blocking) {
    p += "<p class='warn'><b>Update blocked:</b> ";
    p += String(blocking) + (blocking == 1 ? " bay is busy.</p>" : " bays are busy.</p>");
    p += "<p style='font-size:13px;color:#bbb'>";
    p += reason;
    p += "</p><p style='font-size:13px;color:#888'>Updating reboots the unit, which "
         "would interrupt these. Wait for them to finish, stop them from the "
         "dashboard, or override below if the in-flight results don't matter.</p>";
  } else {
    p += "<p class='ok'>All bays idle &mdash; safe to update.</p>";
  }

  p += "<form method='POST' action='/update' enctype='multipart/form-data'>";
  p += "<input type='file' name='firmware' accept='.bin' required><br>";
  if (blocking) {
    p += "<label style='font-size:13px;color:#e0a030'>"
         "<input type='checkbox' name='force' value='1'> "
         "Override the interlock and update anyway</label><br><br>";
  }
  p += "<button type='submit'>Upload &amp; reboot</button></form>";

  p += "<table><tr><td>Running</td><td>";
  p += String(ESP.getSketchSize() / 1024) + " KB</td></tr>";
  p += "<tr><td>Free slot</td><td>";
  p += String(ESP.getFreeSketchSpace() / 1024) + " KB</td></tr>";
  p += "<tr><td>Uptime</td><td>";
  p += String(millis() / 60000) + " min</td></tr></table>";
  p += "</div>";

#if !STANDALONE
  // Dashboard host. Kept on this page because it's the one interface reachable
  // when the device can't talk to the dashboard -- which is exactly when the
  // address needs correcting.
  //
  // The whole card is inside the guard, heading included: guarding only the
  // form left a STANDALONE build rendering an empty "Dashboard address" card
  // advertising an address nothing posts to.
  p += "<div class='card' style='margin-top:16px'>";
  p += "<h1 style='font-size:16px'>Dashboard address</h1>";
  p += "<div class='sub' style='margin-bottom:12px'>currently <b>";
  p += dashHost();
  p += "</b></div>";
  p += "<form method='POST' action='/dashhost'>";
  p += "<input name='host' value='";
  p += dashHost();
  p += "' style='width:260px;padding:6px;background:#111;color:#eee;"
       "border:1px solid #444;border-radius:4px'><br><br>";
  p += "<button type='submit'>Save address</button></form>";
  p += "<p style='font-size:12px;color:#888;margin-bottom:0'>"
       "Host or host:port only &mdash; no <code>http://</code> and no path; "
       "the firmware adds those. Include the port unless the dashboard is on 80. "
       "Takes effect on the next telemetry post; no reboot needed.</p>";
#else
  // PAGE_HEAD opens a div.card that PAGE_TAIL closes, and the status card above
  // closed it early -- so the navigation links below need a card of their own
  // here. In a dashboard build the dashboard-address card above serves that
  // purpose and PAGE_TAIL closes it. Either way exactly one card is left open
  // for PAGE_TAIL; adding a </div> here instead would leave the document with
  // one more close than open.
  p += "<div class='card' style='margin-top:16px'>";
#endif  // !STANDALONE
  p += "<p style='font-size:13px;margin-bottom:4px'>"
       "<a href='/temps' style='color:#5aa0d8'>Temperature sensor map &rarr;</a>"
       "<span style='color:#888'> &mdash; reassign DS18B20s to bays</span></p>";
  p += "<p style='font-size:13px;margin-bottom:0'>"
       "<a href='/log' style='color:#5aa0d8'>Live log &rarr;</a>"
       "<span style='color:#888'> &mdash; console output in the browser</span></p>";
#if STANDALONE
  p += "<p style='font-size:13px;margin-top:8px;margin-bottom:0'>"
       "<a href='/bays' style='color:#5aa0d8'>Bay status &rarr;</a>"
       "<span style='color:#888'> &mdash; live view of all eight bays</span></p>";
#endif

  p += FPSTR(PAGE_TAIL);
  otaServer.send(200, "text/html", p);
}

// Accepts a new dashboard address from the form above. Dashboard builds only:
// in a STANDALONE build there is nothing to point at, the form is not rendered,
// and the route is not registered.
#if !STANDALONE
static void handleDashHost() {
  if (!requireAuth()) return;

  String h = otaServer.arg("host");
  h.trim();

  String p = FPSTR(PAGE_HEAD);
  if (dashHostSet(h.c_str())) {
    p += "<p class='ok'><b>Dashboard address saved.</b></p>";
    p += "<p style='font-size:13px;color:#bbb'>Now posting to <b>";
    p += dashHost();
    p += "</b></p>";
    p += "<p style='font-size:13px;color:#888'>Stored in NVS, so it survives a "
         "reboot. If the device still can't reach the dashboard, check the port "
         "and that the server is up.</p>";
  } else {
    p += "<p class='err'><b>Rejected.</b></p>";
    p += "<p style='font-size:13px;color:#bbb'>Expected a bare host or host:port, "
         "e.g. <code>10.0.1.179:8080</code>. A scheme (<code>http://</code>), a "
         "path, spaces, or an over-long value are all refused. The previous "
         "address is unchanged.</p>";
  }
  p += "<p style='margin-bottom:0'><a href='/' style='color:#5aa0d8'>&larr; back</a></p>";
  otaServer.send(200, "text/html", p + FPSTR(PAGE_TAIL));
}
#endif  // !STANDALONE

// Plain-text readiness check, for scripting a deploy.
// ---------------------------------------------------------------------------
// Live log viewer  (/log)
// ---------------------------------------------------------------------------
// A browser-based view of the same stream the TCP console carries, plus the
// backlog the console can't give you.
//
// WHY THIS EXISTS. The raw-TCP console is awkward in practice: PuTTY in Raw mode
// does no newline translation, only ONE client can hold the slot, and it shows
// nothing that happened before you connected -- so the interesting event is
// usually already gone by the time you attach. This page is read-only, needs no
// password prompt handling (HTTP Basic, same as the rest of the OTA server),
// works from a phone, and starts by showing the last LOG_LINES of history.
//
// Transport: /logtext?since=N returns plain text, one line per line, with a
// header line "SEQ <oldest> <latest>" so the client can spot a gap and know it
// fell behind. The page polls it; no websockets, no libraries, no CDN (the unit
// may be on a LAN with no internet).
static void handleLogText() {
  if (!requireAuth()) return;

  uint32_t oldest = logSeqOldest();
  uint32_t latest = logSeqLatest();
  uint32_t since  = oldest;
  if (otaServer.hasArg("since")) {
    since = (uint32_t) strtoul(otaServer.arg("since").c_str(), nullptr, 10);
    if (since < oldest) since = oldest;      // caller fell behind; resync
    if (since > latest) since = latest;      // device rebooted; seq restarted
  }

  String out = "SEQ " + String(oldest) + " " + String(latest) + "\n";
  char line[132];
  // Cap one response so a client that has been away for a long time can't ask
  // for more than the buffer holds anyway.
  for (uint32_t q = since; q < latest; q++) {
    if (!logGetLine(q, line, sizeof(line))) continue;
    out += line;
    out += '\n';
  }
  otaServer.send(200, "text/plain", out);
}

static void handleLog() {
  if (!requireAuth()) return;

  String p = FPSTR(PAGE_HEAD);
  // PAGE_HEAD opens a 520px card, which is right for the forms but traps log
  // lines in a narrow scroll box: a [sense] line is ~120 characters and the [tx]
  // URL chunks are 200, so almost nothing fits. Promote this one card to full
  // width. Done as a body <style> rather than by closing and reopening the div,
  // which would leave an empty bordered box at the top of the page.
  p += "<style>.card{max-width:none}</style>";
  p += "<h1 style='font-size:16px;margin-bottom:4px'>Live log</h1>";
  p += "<div class='sub'>same stream as the TCP console, with backlog</div>";
  p += "<div style='margin-bottom:8px'>"
       "<button type='button' id='pause'>Pause</button> "
       "<button type='button' id='clear'>Clear</button> "
       "<label style='font-size:13px;color:#bbb;margin-left:10px'>"
       "<input type='checkbox' id='wrap'> wrap long lines</label>"
       "<span id='stat' style='font-size:12px;color:#888;margin-left:10px'></span></div>";
  p += "<pre id='log' style='background:#0c0c0c;border:1px solid #333;border-radius:5px;"
       "padding:10px;height:60vh;overflow:auto;margin:0;font-family:ui-monospace,"
       "SFMono-Regular,Menlo,monospace;font-size:12px;line-height:1.35;color:#d8d8d8;"
       "white-space:pre'></pre>";
  p += "<p style='font-size:12px;color:#888;margin-bottom:0'>Auto-scrolls while "
       "you are at the bottom; scroll up to hold position. Buffer keeps the last "
       "100 lines &mdash; a gap is reported if polling falls behind.</p>";
  // No </div> here: the button row above closes itself inline
  // ("...</span></div>") and PAGE_TAIL closes the card. A stray close used to
  // sit here, which shut the card early and left PAGE_TAIL's </div> unmatched.
  // Browsers ignore that, so it rendered correctly and went unnoticed.

  // Kept deliberately small and dependency-free.
  p += "<script>"
       "var since=null,paused=false,el=document.getElementById('log'),"
       "st=document.getElementById('stat');"
       "document.getElementById('pause').onclick=function(){paused=!paused;"
       "this.textContent=paused?'Resume':'Pause';};"
       "document.getElementById('clear').onclick=function(){el.textContent='';};"
       "document.getElementById('wrap').onchange=function(){"
       "el.style.whiteSpace=this.checked?'pre-wrap':'pre';};"
       "function poll(){"
       "if(paused){setTimeout(poll,1000);return;}"
       "var u='/logtext'+(since===null?'':'?since='+since);"
       "fetch(u,{cache:'no-store'}).then(function(r){return r.text();}).then(function(t){"
       "var i=t.indexOf('\\n');var hdr=t.slice(0,i).split(' ');var body=t.slice(i+1);"
       "var oldest=parseInt(hdr[1]),latest=parseInt(hdr[2]);"
       "if(since!==null&&oldest>since){el.textContent+='--- gap: "
       "'+(oldest-since)+' line(s) lost, poller fell behind ---\\n';}"
       "var atBottom=el.scrollHeight-el.scrollTop-el.clientHeight<40;"
       "if(body)el.textContent+=body;"
       "since=latest;"
       "st.textContent='seq '+latest;"
       "if(atBottom)el.scrollTop=el.scrollHeight;"
       "setTimeout(poll,1000);"
       "}).catch(function(){st.textContent='disconnected';setTimeout(poll,3000);});"
       "}poll();"
       "</script>";

  p += FPSTR(PAGE_TAIL);
  otaServer.send(200, "text/html", p);
}

static void handleStatus() {
  if (!requireAuth()) return;
  char reason[192];
  uint8_t blocking = otaBlockingBays(reason, sizeof(reason));
  String s = blocking ? "BUSY " : "READY ";
  s += String(blocking);
  if (blocking) { s += " "; s += reason; }
  s += "\nsketch=" + String(ESP.getSketchSize());
  s += "\nfree=" + String(ESP.getFreeSketchSpace());
#if STANDALONE
  s += "\nbuild=standalone";
#else
  s += "\ndash=" + String(dashHost());
#endif
  s += "\n";
  otaServer.send(200, "text/plain", s);
}

// ---------------------------------------------------------------------------
// DS18B20 bay remap  (/temps)
// ---------------------------------------------------------------------------
// Reassigns already-known sensors to different bays — the "two bays got
// swapped" case. Each discovered ROM is shown with its LIVE temperature, so you
// identify a sensor by warming it and watching which row climbs.
//
// SAFETY INTERLOCK: refused while any bay is active, and deliberately with NO
// force override (unlike the firmware upload). Remapping mid-cycle would
// re-point the dT and rate-of-rise checks at different physical sensors while
// current is flowing, so a hot cell could be guarded by a sensor sitting in
// another bay. Waiting is always an acceptable alternative here.
static const char* SLOT_NAME[9] = { "Bay 1","Bay 2","Bay 3","Bay 4",
                                    "Bay 5","Bay 6","Bay 7","Bay 8","Ambient" };

static void handleTemps() {
  if (!requireAuth()) return;

  uint8_t found = dsBusScan();

  String p = FPSTR(PAGE_HEAD);
  p += "<h1 style='font-size:16px;margin-bottom:4px'>Temperature sensor map</h1>";
  p += "<div class='sub'>reassign known DS18B20s to bays</div>";

  char reason[192];
  uint8_t blocking = otaBlockingBays(reason, sizeof(reason));

  p += "<p style='font-size:13px;color:#bbb'>Found <b>" + String(found) +
       "</b> sensor(s) on the bus (9 expected: 8 bays + ambient).</p>";
  if (found < 9) {
    p += "<p class='warn' style='font-size:13px'>Fewer than 9 sensors detected. "
         "A missing sensor cannot be assigned &mdash; check wiring and the 4.7k "
         "pull-up before remapping.</p>";
  }

  if (blocking) {
    p += "<p class='err'><b>Remap blocked:</b> ";
    p += reason;
    p += "</p><p style='font-size:13px;color:#888'>Changing the map while current "
         "is flowing would re-point the thermal checks at different sensors "
         "mid-cycle. Stop the bays first &mdash; there is no override.</p>";
    p += FPSTR(PAGE_TAIL);
    otaServer.send(200, "text/html", p);
    return;
  }

  p += "<p style='font-size:13px;color:#888'>Warm a sensor with a finger and "
       "reload to see which reading climbs &mdash; that tells you which ROM is "
       "physically where. Then set each bay below.</p>";

  p += "<form method='POST' action='/tempmap'><table style='font-size:13px'>";
  for (uint8_t s = 0; s < 9; s++) {
    uint8_t cur[8]; char curStr[26] = "";
    bool haveCur = dsMapGet(s, cur);
    if (haveCur) dsRomToStr(cur, curStr, sizeof(curStr));

    p += "<tr><td><b>"; p += SLOT_NAME[s]; p += "</b></td><td>";
    p += "<select name='s"; p += String(s); p += "'>";
    for (uint8_t i = 0; i < found; i++) {
      uint8_t rom[8]; char romStr[26];
      if (!dsBusRom(i, rom)) continue;
      dsRomToStr(rom, romStr, sizeof(romStr));
      float t = dsBusTempC(i);
      p += "<option value='"; p += romStr; p += "'";
      if (haveCur && memcmp(rom, cur, 8) == 0) p += " selected";
      p += ">"; p += romStr;
      if (t > -100.0f) { p += "  ("; p += String(t, 1); p += " C)"; }
      p += "</option>";
    }
    p += "</select></td></tr>";
  }
  p += "</table><br><button type='submit'>Save map</button></form>";
  p += "<p style='font-size:12px;color:#888'>Saved to NVS, so it survives a "
       "reboot. Every slot must get a different sensor; the map is rejected as a "
       "whole if any slot is duplicated or invalid.</p>";
  p += "</div>";

  // Paste form. Faster than nine dropdowns when you already have the map from
  // battlab_bringup, and it does not depend on the sensors being reachable --
  // the dropdowns can only offer ROMs the bus scan found.
  p += "<div class='card' style='margin-top:16px'>";
  p += "<h1 style='font-size:16px'>Paste a map</h1>";
  p += "<div class='sub' style='margin-bottom:12px'>from battlab_bringup&rsquo;s output</div>";
  p += "<form method='POST' action='/tempspaste'>";
  p += "<textarea name='blk' rows='12' style='width:100%;box-sizing:border-box;"
       "background:#111;color:#eee;border:1px solid #444;border-radius:4px;"
       "font-family:ui-monospace,monospace;font-size:12px' "
       "placeholder='Bay 1  : 28:06:5F:47:7E:25:0B:35&#10;"
       "Ambient: 28:9E:95:CE:7C:25:0B:BF&#10;&#10;"
       "...or the DS_BAY_ROM / DS_AMBIENT_ROM block'></textarea><br><br>";
  p += "<button type='submit'>Parse &amp; save</button></form>";
  p += "<p style='font-size:12px;color:#888;margin-bottom:0'>Accepts either form "
       "the bring-up sketch prints &mdash; the <code>Bay n : ..</code> listing or "
       "the <code>DS_BAY_ROM</code> hardcode block. Paste the whole thing; "
       "headers and stray lines are ignored. All nine slots must be present.</p>";
  p += "<p style='margin-bottom:0'><a href='/' style='color:#5aa0d8'>&larr; back</a></p>";
  p += FPSTR(PAGE_TAIL);
  otaServer.send(200, "text/html", p);
}

static void handleTempMap() {
  if (!requireAuth()) return;

  String p = FPSTR(PAGE_HEAD);

  // Re-check the interlock: the form could have been left open while a cycle
  // started, and the GET-time check would then be stale.
  char reason[192];
  if (otaBlockingBays(reason, sizeof(reason))) {
    p += "<p class='err'><b>Rejected &mdash; a bay became active.</b></p>";
    p += "<p style='font-size:13px;color:#bbb'>"; p += reason; p += "</p>";
    p += "<p style='margin-bottom:0'><a href='/temps' style='color:#5aa0d8'>&larr; back</a></p>";
    otaServer.send(200, "text/html", p + FPSTR(PAGE_TAIL));
    return;
  }

  uint8_t rom[9][8];
  bool parsed = true;
  for (uint8_t s = 0; s < 9 && parsed; s++) {
    String v = otaServer.arg(String("s") + s);
    if (!dsStrToRom(v.c_str(), rom[s])) parsed = false;
  }

  if (parsed && dsMapSet(rom)) {
    DBG(DBG_INFO, "[ds18b20] bay map remapped from the web page\n");
    p += "<p class='ok'><b>Map saved.</b></p>";
    p += "<table style='font-size:13px'>";
    for (uint8_t s = 0; s < 9; s++) {
      char romStr[26]; dsRomToStr(rom[s], romStr, sizeof(romStr));
      p += "<tr><td>"; p += SLOT_NAME[s]; p += "</td><td>"; p += romStr; p += "</td></tr>";
    }
    p += "</table>";
    p += "<p style='font-size:13px;color:#888'>Stored in NVS and in use "
         "immediately &mdash; no reboot. The rate-of-rise history was cleared, "
         "since those samples belonged to the previous assignment.</p>";
  } else {
    p += "<p class='err'><b>Rejected &mdash; map unchanged.</b></p>";
    p += "<p style='font-size:13px;color:#bbb'>Every slot needs a different, "
         "valid DS18B20 address (family byte 0x28, correct CRC). The map is "
         "validated as a whole and written only if all nine slots pass, so a "
         "partial map can never leave a bay unmonitored.</p>";
  }
  p += "<p style='margin-bottom:0'><a href='/temps' style='color:#5aa0d8'>&larr; back</a></p>";
  otaServer.send(200, "text/html", p + FPSTR(PAGE_TAIL));
}

static void handleTempsPaste();   // defined below, registered in otaHttpInit()

// ---------------------------------------------------------------------------
// Paste-a-block parsing
// ---------------------------------------------------------------------------
// battlab_bringup's printMap() emits the map in TWO forms, and this accepts
// either (or a mix), so you can paste straight from the serial monitor:
//
//   human form:      Bay 1  : 28:06:5F:47:7E:25:0B:35
//                    Ambient: 28:9E:95:CE:7C:25:0B:BF
//
//   hardcode form:   static const uint8_t DS_BAY_ROM[8][8] = {
//                      {0x28,0x06,0x5F,0x47,0x7E,0x25,0x0B,0x35},   // Bay 1
//                    ...
//                    static const uint8_t DS_AMBIENT_ROM[8] = {0x28,...};
//
// Parsing is line-oriented: work out which slot a line refers to, then pull
// eight bytes out of it. Lines that don't name a slot (headers, blank lines,
// the trailing "};") are skipped, so surrounding noise in the paste is fine.
static int hexNib(char c) {
  if (c >= '0' && c <= '9') return c - '0';
  if (c >= 'a' && c <= 'f') return c - 'a' + 10;
  if (c >= 'A' && c <= 'F') return c - 'A' + 10;
  return -1;
}

// Which slot does this line describe? 0-7 = bays, 8 = ambient, -1 = none.
static int slotFromLine(const String& line) {
  String u = line; u.toUpperCase();
  if (u.indexOf("AMBIENT") >= 0 || u.indexOf("AMB_ROM") >= 0) return 8;
  int at = u.indexOf("BAY");
  while (at >= 0) {
    int i = at + 3;
    while (i < (int) u.length() && (u[i] == ' ' || u[i] == '_')) i++;
    if (i < (int) u.length() && u[i] >= '1' && u[i] <= '8') return u[i] - '1';
    at = u.indexOf("BAY", at + 3);
  }
  return -1;   // e.g. the "DS_BAY_ROM[8][8] = {" header line: no bay NUMBER
}

// Pull eight bytes out of a line. Two shapes, tried in order:
//   "0xHH" tokens          -> the hardcode form
//   "HH:HH:...:HH" run     -> the human form
// The colon form is matched as a whole 8-pair run rather than by collecting
// loose hex pairs, because a label like "Bay" contains valid hex characters
// ("Ba") and would otherwise be read as a byte.
static bool bytesFromLine(const String& line, uint8_t out[8]) {
  int len = line.length();

  if (line.indexOf("0x") >= 0 || line.indexOf("0X") >= 0) {
    uint8_t n = 0;
    for (int i = 0; i + 3 < len && n < 8; ) {
      if (line[i] == '0' && (line[i+1] == 'x' || line[i+1] == 'X')) {
        int h1 = hexNib(line[i+2]), h2 = hexNib(line[i+3]);
        if (h1 >= 0 && h2 >= 0) { out[n++] = (uint8_t)((h1 << 4) | h2); i += 4; continue; }
      }
      i++;
    }
    return n == 8;
  }

  for (int s = 0; s + 22 < len + 1; s++) {          // 8*2 + 7 separators = 23 chars
    bool ok = true;
    uint8_t tmp[8];
    for (uint8_t b = 0; b < 8 && ok; b++) {
      int p = s + b * 3;
      int h1 = (p     < len) ? hexNib(line[p])     : -1;
      int h2 = (p + 1 < len) ? hexNib(line[p + 1]) : -1;
      if (h1 < 0 || h2 < 0) { ok = false; break; }
      tmp[b] = (uint8_t)((h1 << 4) | h2);
      if (b < 7) {
        char sep = (p + 2 < len) ? line[p + 2] : 0;
        if (sep != ':' && sep != '-' && sep != ' ') ok = false;
      }
    }
    if (ok) { memcpy(out, tmp, 8); return true; }
  }
  return false;
}

// Parse a pasted block into all nine slots. `gotMask` reports which slots were
// filled so the page can name the missing ones instead of just failing.
static bool parseMapBlock(const String& text, uint8_t rom[9][8], uint16_t& gotMask) {
  gotMask = 0;
  int start = 0, len = text.length();
  while (start <= len) {
    int nl = text.indexOf('\n', start);
    if (nl < 0) nl = len;
    String line = text.substring(start, nl);
    line.replace("\r", "");
    start = nl + 1;

    int slot = slotFromLine(line);
    if (slot < 0) continue;
    uint8_t b[8];
    if (!bytesFromLine(line, b)) continue;
    memcpy(rom[slot], b, 8);
    gotMask |= (uint16_t)(1u << slot);
  }
  return gotMask == 0x1FF;   // all nine slots present
}

// Handles the pasted-block form on /temps.
static void handleTempsPaste() {
  if (!requireAuth()) return;

  String p = FPSTR(PAGE_HEAD);

  char reason[192];
  if (otaBlockingBays(reason, sizeof(reason))) {
    p += "<p class='err'><b>Rejected &mdash; a bay is active.</b></p>";
    p += "<p style='font-size:13px;color:#bbb'>"; p += reason; p += "</p>";
    p += "<p style='margin-bottom:0'><a href='/temps' style='color:#5aa0d8'>&larr; back</a></p>";
    otaServer.send(200, "text/html", p + FPSTR(PAGE_TAIL));
    return;
  }

  String blk = otaServer.arg("blk");
  uint8_t  rom[9][8];
  memset(rom, 0, sizeof(rom));
  uint16_t got = 0;
  bool complete = parseMapBlock(blk, rom, got);

  if (!complete) {
    p += "<p class='err'><b>Incomplete map &mdash; nothing saved.</b></p>";
    p += "<p style='font-size:13px;color:#bbb'>Missing: ";
    bool first = true;
    for (uint8_t s = 0; s < 9; s++) {
      if (got & (1u << s)) continue;
      if (!first) p += ", ";
      p += SLOT_NAME[s];
      first = false;
    }
    p += "</p><p style='font-size:13px;color:#888'>Each line needs to name its "
         "slot (&ldquo;Bay 3&rdquo; or &ldquo;Ambient&rdquo;) and carry eight "
         "bytes, as either <code>28:06:..</code> or <code>0x28,0x06,..</code>. "
         "All nine are required &mdash; a partial map would leave a bay "
         "unmonitored.</p>";
  } else if (dsMapSet(rom)) {
    DBG(DBG_INFO, "[ds18b20] bay map replaced from a pasted block\n");
    p += "<p class='ok'><b>Map parsed and saved.</b></p><table style='font-size:13px'>";
    for (uint8_t s = 0; s < 9; s++) {
      char romStr[26]; dsRomToStr(rom[s], romStr, sizeof(romStr));
      p += "<tr><td>"; p += SLOT_NAME[s]; p += "</td><td>"; p += romStr; p += "</td></tr>";
    }
    p += "</table><p style='font-size:13px;color:#888'>Stored in NVS and in use "
         "immediately &mdash; no reboot.</p>";
  } else {
    // Parsed cleanly but failed validation inside dsMapSet.
    p += "<p class='err'><b>Rejected &mdash; map unchanged.</b></p>";
    p += "<p style='font-size:13px;color:#bbb'>All nine slots were found, but the "
         "map failed validation: every address must have family byte "
         "<code>0x28</code>, a correct CRC, and appear only once. A mis-typed "
         "byte will fail the CRC, which is exactly what that check is for.</p>";
  }

  p += "<p style='margin-bottom:0'><a href='/temps' style='color:#5aa0d8'>&larr; back</a></p>";
  otaServer.send(200, "text/html", p + FPSTR(PAGE_TAIL));
}

// ---------------------------------------------------------------------------
// Upload
// ---------------------------------------------------------------------------
// Result page, sent after the multipart body has been consumed.
static void handleUpdateDone() {
  if (!requireAuth()) return;

  String p = FPSTR(PAGE_HEAD);
  if (Update.hasError()) {
    p += "<p class='err'><b>Update failed.</b></p><p style='font-size:13px;color:#bbb'>";
    p += Update.errorString();
    p += "</p><p style='font-size:13px;color:#888'>The running firmware is untouched; "
         "the device has NOT rebooted.</p>";
    otaServer.send(200, "text/html", p + FPSTR(PAGE_TAIL));
    return;
  }

  p += "<p class='ok'><b>Update written.</b></p>";
  if (otaForced) {
    p += "<p class='warn' style='font-size:13px'>Interlock was overridden &mdash; "
         "any in-flight cell results are lost.</p>";
  }
  p += "<p style='font-size:13px;color:#888'>Rebooting into the new firmware. "
       "The dashboard will reconnect on its own in a few seconds.</p>";
  otaServer.send(200, "text/html", p + FPSTR(PAGE_TAIL));

  // Defer the reboot so the response actually reaches the browser, and so the
  // loads get commanded off first.
  otaRebootAt = millis() + 1200;
}

// Streams the uploaded .bin into the inactive OTA slot.
static void handleUpdateUpload() {
  HTTPUpload& up = otaServer.upload();

  if (up.status == UPLOAD_FILE_START) {
    if (!otaServer.authenticate(OTA_HTTP_USER, OTA_HTTP_PASS)) return;

    otaForced = otaServer.hasArg("force") || (otaServer.arg("force") == "1");

    char reason[192];
    uint8_t blocking = otaBlockingBays(reason, sizeof(reason));
    if (blocking && !otaForced) {
      consolePrintf("[ota] REFUSED: %u bay(s) busy -- %s\n", blocking, reason);
      // Abort without touching the flash. handleUpdateDone reports the error.
      Update.abort();
      return;
    }
    if (blocking && otaForced) {
      consolePrintf("[ota] FORCED past interlock: %u bay(s) busy -- %s\n", blocking, reason);
    }

    consolePrintf("[ota] starting update: %s\n", up.filename.c_str());
    otaStarted = true;
    if (!Update.begin(UPDATE_SIZE_UNKNOWN)) {
      consolePrintf("[ota] begin failed: %s\n", Update.errorString());
    }
  } else if (up.status == UPLOAD_FILE_WRITE) {
    if (!otaStarted) return;
    if (Update.write(up.buf, up.currentSize) != up.currentSize) {
      consolePrintf("[ota] write failed: %s\n", Update.errorString());
    }
  } else if (up.status == UPLOAD_FILE_END) {
    if (!otaStarted) return;
    otaStarted = false;
    if (Update.end(true)) {
      consolePrintf("[ota] wrote %u bytes OK\n", (unsigned) up.totalSize);
    } else {
      consolePrintf("[ota] end failed: %s\n", Update.errorString());
    }
  } else if (up.status == UPLOAD_FILE_ABORTED) {
    otaStarted = false;
    Update.abort();
    consolePrintf("[ota] upload aborted\n");
  }
}

// ---------------------------------------------------------------------------
// Built-in module view  (/bays, /baysjson)
// ---------------------------------------------------------------------------
// STANDALONE builds only. This is the replacement for the PHP dashboard's
// module_view.php: the firmware renders its own live view of all eight bays, so
// a unit with no Docker stack behind it is still observable from a browser.
//
// Deliberately narrow in scope. It REPORTS; it does not control. Starting and
// stopping tests stays on the OLED/encoder and the console, which already have
// the cross-core command queue (requestCellCommand) and the interlocks that go
// with it. Adding buttons here would mean a second, parallel path into the state
// machine for no gain -- the console is reachable from the same network, and a
// read-only page cannot start a discharge by accident on a page reload.
//
// Structure matches /log and /temps: one HTML shell served once, then a small
// JSON endpoint polled from the page. That keeps the per-poll payload to a few
// hundred bytes rather than re-rendering the whole document, which matters on a
// single-core-ish web server that is also hosting an OTA upload.
#if STANDALONE

static const char* faultText(uint8_t fc) {
  // Mirrors the dashboard's fault-code table. Unknown codes report their number
  // rather than rendering blank -- a blank fault cell is exactly the bug that
  // made a healthy cell read "Completed - Faulty" with no reason shown.
  switch (fc) {
    case 0:  return "none";
    case 1:  return "over temp";
    case 2:  return "charger";
    case 3:  return "open circuit";
    case 4:  return "DCIR unmeasurable";
    case 5:  return "low capacity";
    case 6:  return "thermal runaway";
    case 7:  return "over voltage";
    case 8:  return "under voltage";
    case 9:  return "truncated charge";
    case 10: return "timeout";
    case 11: return "not faulty";
    default: return "other";
  }
}

// ---- Command endpoint (/cmd) ---------------------------------------------
// Posts a console command into handleConsoleCommand(), the SAME dispatcher the
// USB console and the TCP console use. This is a third front end, not a second
// path into the state machine: the start*/stop* helpers it reaches go through
// requestCellCommand()'s cross-core queue exactly as before, and all three
// front ends are serviced sequentially from loop() on core 1 (handleSerial,
// remoteConsoleTick, otaHttpTick), so no new concurrency is introduced.
//
// ALLOWLIST, not a passthrough. The dispatcher also handles `w`, which clears
// the WiFi credentials and reboots into the provisioning portal -- over the web
// that would strand the unit and kill the very interface issuing the command.
// Rather than rely on the UI never offering it, the server refuses anything it
// does not recognise. Adding a command here is deliberate; forgetting to is
// safe.
static bool cmdAllowed(const String& c) {
  if (c.length() == 0 || c.length() > 24) return false;

  // Per-bay actions: <letter><1-8>, exactly two characters.
  if (c.length() == 2) {
    char a = c[0], d = c[1];
    if (d < '1' || d > '8') return false;
    return (a=='c'||a=='r'||a=='g'||a=='y'||a=='s'||a=='h');
  }
  // Whole-word commands and their arguments.
  if (c == "res" || c == "ref" || c == "dbg") return true;
  if (c.startsWith("res clear")) {
    String t = c.substring(9); t.trim();
    if (t.length() == 0) return true;                 // all bays
    return (t.length() == 1 && t[0] >= '1' && t[0] <= '8');
  }
  if (c.startsWith("ref ")) {
    String t = c.substring(4); t.trim();
    if (t.length() == 0 || t.length() > 10) return false;
    for (size_t i = 0; i < t.length(); i++)           // digits and one dot only
      if (!isdigit((int)t[i]) && t[i] != '.') return false;
    return true;
  }
  if (c.startsWith("dbg ")) {
    String t = c.substring(4); t.trim();
    if (t.length() == 0 || t.length() > 6) return false;
    for (size_t i = 0; i < t.length(); i++)
      if (!isdigit((int)t[i]) && t[i] != 'x' && t[i] != 'X' &&
          !isxdigit((int)t[i])) return false;
    return true;
  }
  return false;   // `w`, `dash`, `chgreset`, anything unknown
}

static void handleCmd() {
  if (!requireAuth()) return;
  String c = otaServer.arg("cmd");
  c.trim();
  if (!cmdAllowed(c)) {
    // 400 rather than a silent no-op: a refused command must be visibly
    // refused, or the operator assumes it ran.
    otaServer.send(400, "text/plain",
      String("Refused: \"") + c + "\" is not an allowed web command.\n"
      "Allowed: c/r/g/y/s/h + bay 1-8, res, res clear [n], ref [v], dbg [mask].\n"
      "WiFi reset (w) is console-only by design -- it would strand this page.");
    return;
  }
  const char* reply = handleConsoleCommand(c.c_str());
  consolePrintf("[web] command \"%s\"\n", c.c_str());   // audit trail in the log ring
  otaServer.send(200, "text/plain", reply ? reply : "(accepted)");
}

static void handleBaysJson() {
  if (!requireAuth()) return;

  String j = "{\"bays\":[";
  for (uint8_t n = 0; n < 8; n++) {
    if (n) j += ",";
    char buf[320];
    uint32_t restLeft  = cellRestRemainingSec(n);
    uint32_t restTotal = cellRestTotalSec(n);
    // Current is reported as amps and signed the way the operator thinks about
    // it: senseRead() returns magnitude only (the 3R load IS the shunt), so a
    // discharge is negated here for display rather than in the sense path,
    // which the capacity integrator depends on being unsigned.
    float amps = cells[n].current_mA / 1000.0f;
    if (cells[n].state == CELL_DISCHARGING) amps = -amps;
    snprintf(buf, sizeof(buf),
             "{\"n\":%u,\"present\":%u,\"label\":\"%s\",\"state\":\"%s\","
             "\"v\":%.3f,\"a\":%.3f,\"t\":%.1f,\"cap\":%.0f,\"mo\":%.1f,"
             "\"whin\":%.4f,\"whout\":%.4f,\"el\":%lu,"
             "\"restLeft\":%lu,\"restTotal\":%lu,\"fc\":%u,\"fault\":\"%s\"}",
             (unsigned)(n + 1), (unsigned)(cells[n].present ? 1 : 0),
             cells[n].barcode[0] ? cells[n].barcode : "",
             cellStateName(n),
             (double)cells[n].voltage_V, (double)amps,
             (double)cells[n].temperature_C, (double)cells[n].capacity_mAh,
             (double)cells[n].dcir_mOhm,
             (double)cells[n].energyChargeWh, (double)cells[n].energyDischargeWh,
             (unsigned long)(cells[n].elapsedMs / 1000UL),
             (unsigned long)restLeft, (unsigned long)restTotal,
             (unsigned)cells[n].faultCode, faultText(cells[n].faultCode));
    j += buf;
  }
  j += "],\"amb\":";
  j += String(ambientTemp_C, 1);   // global owned by the temperature module
  j += ",\"up\":";
  j += String((unsigned long)(millis() / 1000UL));
  j += "}";
  otaServer.send(200, "application/json", j);
}

static void handleBays() {
  if (!requireAuth()) return;

  String p = FPSTR(PAGE_HEAD);
  p += "<h1 style='font-size:18px;margin-bottom:4px'>Bay status</h1>";
  p += "<div class='sub'>live view &mdash; standalone build, no dashboard</div>";

  // The card in PAGE_HEAD is capped at 520px, which is too narrow for a
  // ten-column table. Widened locally rather than in PAGE_HEAD so the other
  // pages keep their layout.
  p += "<style>"
       ".card{max-width:1100px}"
       "table{border-collapse:collapse;width:100%;font-size:13px}"
       "th,td{padding:5px 8px;text-align:right;border-bottom:1px solid #2a2a2a}"
       "th{color:#888;font-weight:500;text-align:right}"
       "th:first-child,td:first-child,th:nth-child(2),td:nth-child(2),"
       "th:nth-child(3),td:nth-child(3){text-align:left}"
       "td.em{color:#555}"
       ".bar{height:5px;background:#2a2a2a;border-radius:3px;overflow:hidden;margin-top:3px}"
       ".bar>i{display:block;height:100%;background:#5aa0d8}"
       // Action buttons are small and dense: eight rows of five means a big
       // target area is worse than a precise one, and a misclick here starts
       // a 1.2 A discharge.
       "td.act{white-space:nowrap;text-align:right}"
       "button.a{background:#2a2a2a;border:1px solid #444;color:#ddd;"
         "border-radius:4px;padding:3px 7px;font-size:11px;margin-left:3px;cursor:pointer}"
       "button.a:hover{background:#38383a}"
       "button.a.stop{border-color:#7a3a3a;color:#e39a9a}"
       "button.a:disabled{opacity:.35;cursor:not-allowed}"
       "#msg{min-height:18px;font-size:13px;margin:10px 0 0;font-family:ui-monospace,monospace}"
       "</style>";

  p += "<table><thead><tr>"
       "<th>Bay</th><th>Cell</th><th>State</th><th>V</th><th>A</th>"
       "<th>&deg;C</th><th>mAh</th><th>m&#8486;</th><th>Wh in/out</th>"
       "<th>Elapsed</th><th>Fault</th><th>Actions</th>"
       "</tr></thead><tbody id='rows'></tbody></table>";
  p += "<p id='msg'></p>";
  p += "<p class='sub' id='foot' style='margin:14px 0 0'>connecting&hellip;</p>";

  // Reference value + results, the two things an operator needs alongside the
  // per-bay buttons. `stat` deliberately has no button: this table IS the stat
  // view and it updates itself, whereas the console's `stat` output goes only
  // to the TCP client and would come back empty over HTTP.
  p += "<div style='margin-top:16px;padding-top:14px;border-top:1px solid #2a2a2a'>";
  p += "<span style='font-size:12px;color:#888'>Calibration reference</span><br>";
  p += "<input id='ref' size='8' placeholder='e.g. 138' "
       "style='padding:5px;background:#111;color:#eee;border:1px solid #444;"
       "border-radius:4px;font-size:12px'>";
  // No inline onclick= anywhere on this page -- bound in the script below.
  p += "<button class='a' id='btnSetRef'>Set ref</button>";
  p += "<button class='a' id='btnShowRef'>Show ref</button>";
  p += "<span style='font-size:12px;color:#888;margin-left:10px'>"
       "mOhm for holder cal, A for current gain, C for temp offset &mdash; "
       "set it immediately before the routine that uses it</span>";
  p += "</div>";

  p += "<p style='font-size:12px;color:#888;margin-top:14px;margin-bottom:0'>"
       "<b>Cyc</b> full cycle &middot; <b>Cap</b> capacity test &middot; "
       "<b>DCIR</b> resistance &middot; <b>Chg</b> charge only &middot; "
       "<b>Hld</b> characterize holder (needs a reference cell and the value "
       "above) &middot; <b>Stop</b> cuts the load and ends the test. "
       "Starting actions ask for confirmation; Stop does not.</p>";
  p += "<p style='font-size:13px;margin-top:14px;margin-bottom:0'>"
       "<a href='/results' style='color:#5aa0d8'>Stored results &rarr;</a> &middot; "
       "<a href='/log' style='color:#5aa0d8'>Live log &rarr;</a> &middot; "
       "<a href='/' style='color:#5aa0d8'>Firmware update &rarr;</a></p>";

  // Polls once a second. A rest countdown is the fastest-moving thing on the
  // page and it ticks in whole seconds, so there is nothing to gain from going
  // faster -- and the OTA upload handler shares this server.
  p += "<script>"
       "function fmt(s){var h=Math.floor(s/3600),m=Math.floor(s%3600/60),x=s%60;"
       "return (h?h+':':'')+(h?String(m).padStart(2,'0'):m)+':'+String(x).padStart(2,'0');}"
       "function esc(t){var d=document.createElement('div');d.textContent=t;return d.innerHTML;}"
       "function btn(a,n,label){return '<button class=\"a'+(a==='s'?' stop':'')+"
       "'\" data-a=\"'+a+'\" data-n=\"'+n+'\">'+label+'</button>';}"
       "function poll(){fetch('/baysjson').then(function(r){return r.json();}).then(function(d){"
       "var h='';"
       "d.bays.forEach(function(b){"
       "var em=b.present?'':\" class='em'\";"
       "var rest='';"
       "if(b.restTotal>0){var pc=100-Math.round(100*b.restLeft/b.restTotal);"
       "rest=\"<div class='bar'><i style='width:\"+pc+\"%'></i></div>\";}"
       "h+='<tr'+em+'>'"
       "+'<td>'+b.n+'</td>'"
       "+'<td>'+(b.label?esc(b.label):(b.present?'&mdash;':''))+'</td>'"
       "+'<td>'+esc(b.state)+(b.restTotal>0?' '+fmt(b.restLeft)+rest:'')+'</td>'"
       "+'<td>'+(b.present?b.v.toFixed(3):'')+'</td>'"
       "+'<td>'+(b.present?b.a.toFixed(3):'')+'</td>'"
       "+'<td>'+(b.present?b.t.toFixed(1):'')+'</td>'"
       "+'<td>'+(b.cap>0?b.cap.toFixed(0):'')+'</td>'"
       "+'<td>'+(b.mo>0?b.mo.toFixed(1):'')+'</td>'"
       "+'<td>'+((b.whin>0||b.whout>0)?b.whin.toFixed(3)+' / '+b.whout.toFixed(3):'')+'</td>'"
       "+'<td>'+(b.el>0?fmt(b.el):'')+'</td>'"
       "+'<td>'+(b.fc==11||b.fc==0?'':esc(b.fault))+'</td>'"
       // Buttons only for a populated bay: commanding a test on an empty
       // holder is always an operator error, and the firmware refuses it
       // anyway -- better not to offer it. Built by btn() rather than inline
       // so the C string literal does not need six levels of quote escaping.
       "+'<td class=\"act\">'+(b.present?"
       "btn('y',b.n,'Cyc')+btn('c',b.n,'Cap')+btn('r',b.n,'DCIR')+"
       "btn('g',b.n,'Chg')+btn('h',b.n,'Hld')+btn('s',b.n,'Stop')"
       ":'')+'</td>'"
       "+'</tr>';});"
       "document.getElementById('rows').innerHTML=h;"
       "document.getElementById('foot').textContent="
       "'ambient '+d.amb.toFixed(1)+' °C · uptime '+fmt(d.up)+' · updated '"
       "+new Date().toLocaleTimeString();"
       "setTimeout(poll,1000);"
       "}).catch(function(){"
       "document.getElementById('foot').textContent='disconnected \u2014 retrying';"
       "setTimeout(poll,3000);});}"

       // POST into /cmd, which forwards to the same dispatcher the USB and TCP
       // consoles use. The reply is one line of text; show it verbatim rather
       // than interpreting it, so a refusal from the firmware reads exactly as
       // it would on the console.
       "function cmd(c){var m=document.getElementById('msg');"
       "m.style.color='#888';m.textContent='> '+c;"
       "return fetch('/cmd',{method:'POST',"
       "headers:{'Content-Type':'application/x-www-form-urlencoded'},"
       "body:'cmd='+encodeURIComponent(c)})"
       ".then(function(r){return r.text().then(function(t){"
       "m.style.color=r.ok?'#5cba5c':'#e05050';m.textContent=t.trim();});})"
       ".catch(function(e){m.style.color='#e05050';"
       "m.textContent='request failed: '+e;});}"

       // Confirm anything that ENERGISES a bay. Stop is deliberately not
       // confirmed: a safety action must be one click, and the worst case of an
       // accidental Stop is a test that has to be restarted.
       "var NAMES={y:'full cycle',c:'capacity test',r:'DCIR measurement',"
       "g:'charge',h:'holder characterization',s:'stop'};"
       "function act(a,n){"
       "if(a!=='s'&&!confirm('Bay '+n+': start '+NAMES[a]+'?'))return;"
       "cmd(a+n);}"

       // One delegated listener on the table body, instead of an inline
       // onclick= on every button. Inline handlers evaluate in GLOBAL scope,
       // which is exactly what broke submitACIR() on the PHP dashboard -- the
       // function was defined inside a closure and the attribute could not see
       // it. Rows here are rebuilt every second, so delegation also avoids
       // rebinding 48 listeners a second.
       "document.getElementById('rows').addEventListener('click',function(ev){"
       "var b=ev.target.closest('button[data-a]');if(!b)return;"
       "act(b.getAttribute('data-a'),parseInt(b.getAttribute('data-n'),10));});"

       "function setRef(){var v=document.getElementById('ref').value.trim();"
       "if(!/^[0-9]*\\.?[0-9]+$/.test(v)){var m=document.getElementById('msg');"
       "m.style.color='#e05050';m.textContent='Reference must be a number.';return;}"
       "cmd('ref '+v);}"
       "document.getElementById('btnSetRef').addEventListener('click',setRef);"
       "document.getElementById('btnShowRef').addEventListener('click',"
       "function(){cmd('ref');});"
       "document.getElementById('ref').addEventListener('keydown',function(e){"
       "if(e.key==='Enter')setRef();});"

       "poll();"
       "</script>";

  p += FPSTR(PAGE_TAIL);
  otaServer.send(200, "text/html", p);
}

// ---- Stored results  (/results, /results.csv) ----------------------------
// Renders the NVS result rings directly rather than piping the console's `res`
// CSV through the log ring. The console path works, but it interleaves with
// everything else in the log and has to be read as text; a table is what an
// operator actually wants, and the CSV endpoint covers taking it away.
static void resultWhen(const CellResult& r, char* out, size_t cap) {
  if (r.epochValid) {
    time_t t = (time_t) r.uptimeSec;
    struct tm tmv;
    if (localtime_r(&t, &tmv)) { strftime(out, cap, "%Y-%m-%d %H:%M:%S", &tmv); return; }
  }
  // Not a wall-clock time: seconds of uptime when the phase ended. Marked with
  // a leading + so it can never be mistaken for a timestamp.
  snprintf(out, cap, "+%lus uptime", (unsigned long) r.uptimeSec);
}

static const char* resultKind(uint8_t k) {
  switch (k) { case 2: return "charge"; case 5: return "discharge";
               case 6: return "recharge"; default: return "?"; }
}

static void handleResults() {
  if (!requireAuth()) return;

  String p = FPSTR(PAGE_HEAD);
  p += "<h1 style='font-size:18px;margin-bottom:4px'>Stored results</h1>";
  p += "<div class='sub'>";
  p += String(RESULT_RING_PER_BAY);
  p += " most recent per bay, kept in NVS</div>";

  p += "<style>.card{max-width:1100px}"
       "table{border-collapse:collapse;width:100%;font-size:13px}"
       "th,td{padding:5px 8px;text-align:right;border-bottom:1px solid #2a2a2a}"
       "th{color:#888;font-weight:500}"
       "th:nth-child(2),td:nth-child(2),th:nth-child(3),td:nth-child(3)"
         "{text-align:left}"
       "button.a{background:#2a2a2a;border:1px solid #444;color:#ddd;"
         "border-radius:4px;padding:4px 9px;font-size:12px;cursor:pointer}"
       "#msg{min-height:18px;font-size:13px;margin:10px 0 0;"
         "font-family:ui-monospace,monospace}"
       "</style>";

  uint32_t total = 0;
  for (uint8_t n = 0; n < 8; n++) total += resultsCount(n);

  if (total == 0) {
    p += "<p style='font-size:13px;color:#bbb'>No results stored yet. A row is "
         "written when a charge, discharge or closing recharge phase "
         "<b>completes</b> &mdash; an abandoned phase is not recorded.</p>";
  } else {
    p += "<table><thead><tr><th>Bay</th><th>When</th><th>Phase</th>"
         "<th>Elapsed</th><th>mAh</th><th>m&#8486;</th><th>Start V</th>"
         "<th>End V</th><th>Peak &deg;C</th><th>Wh in</th><th>Wh out</th>"
         "<th>Fault</th></tr></thead><tbody>";
    for (uint8_t n = 0; n < 8; n++) {
      uint8_t cnt = resultsCount(n);
      for (uint8_t i = 0; i < cnt; i++) {
        CellResult r;
        if (!resultsGet(n, i, &r)) continue;
        char when[32]; resultWhen(r, when, sizeof(when));
        char row[480];
        snprintf(row, sizeof(row),
          "<tr><td>%u</td><td>%s</td><td>%s</td><td>%lu s</td>"
          "<td>%.0f</td><td>%.1f</td><td>%.3f</td><td>%.3f</td><td>%.1f</td>"
          "<td>%.4f</td><td>%.4f</td><td>%s</td></tr>",
          (unsigned)(n + 1), when, resultKind(r.kind),
          (unsigned long) r.elapsedSec,
          (double) r.capacity_mAh, (double) r.dcir_mOhm,
          (double) r.initV, (double) r.finalV, (double) r.peakT,
          (double) r.energyChargeWh, (double) r.energyDischargeWh,
          (r.faultCode == 11 || r.faultCode == 0) ? "" : faultText(r.faultCode));
        p += row;
      }
    }
    p += "</tbody></table>";
  }

  p += "<p style='margin-top:14px'>";
  p += "<a href='/results.csv' class='a' style='text-decoration:none;"
       "background:#2a2a2a;border:1px solid #444;color:#ddd;border-radius:4px;"
       "padding:5px 10px;font-size:12px'>Download CSV</a>";
  p += "<button class='a' id='btnClear' style='margin-left:8px'>"
       "Clear all history</button></p>";
  p += "<p id='msg'></p>";
  p += "<p style='font-size:13px;margin-top:14px;margin-bottom:0'>"
       "<a href='/bays' style='color:#5aa0d8'>&larr; Bay status</a></p>";

  // Clearing is irreversible and there is no undo, so it confirms. Posts
  // through /cmd like every other control, so it is audited in the log too.
  p += "<script>"
       "document.getElementById('btnClear').addEventListener('click',function(){"
       "if(!confirm('Erase stored results for ALL bays? This cannot be undone.'))"
       "return;"
       "var m=document.getElementById('msg');"
       "fetch('/cmd',{method:'POST',"
       "headers:{'Content-Type':'application/x-www-form-urlencoded'},"
       "body:'cmd='+encodeURIComponent('res clear')})"
       ".then(function(r){return r.text();}).then(function(t){"
       "m.style.color='#5cba5c';m.textContent=t.trim()+' -- reloading';"
       "setTimeout(function(){location.reload();},700);})"
       ".catch(function(e){m.style.color='#e05050';"
       "m.textContent='request failed: '+e;});});"
       "</script>";

  p += FPSTR(PAGE_TAIL);
  otaServer.send(200, "text/html", p);
}

// Same columns as the console's `res` dump, so a file taken from here and a
// console capture are interchangeable.
static void handleResultsCsv() {
  if (!requireAuth()) return;
  String c = "bay,idx,when,time_is_wallclock,kind,elapsed_s,capacity_mAh,"
             "dcir_mOhm,init_v,final_v,peak_c,wh_in,wh_out,fault\n";
  for (uint8_t n = 0; n < 8; n++) {
    uint8_t cnt = resultsCount(n);
    for (uint8_t i = 0; i < cnt; i++) {
      CellResult r;
      if (!resultsGet(n, i, &r)) continue;
      char when[32]; resultWhen(r, when, sizeof(when));
      char row[256];
      snprintf(row, sizeof(row),
        "%u,%u,%s,%u,%s,%lu,%.1f,%.1f,%.3f,%.3f,%.1f,%.4f,%.4f,%u\n",
        (unsigned)(n + 1), (unsigned) i, when,
        (unsigned)(r.epochValid ? 1 : 0), resultKind(r.kind),
        (unsigned long) r.elapsedSec, (double) r.capacity_mAh,
        (double) r.dcir_mOhm, (double) r.initV, (double) r.finalV,
        (double) r.peakT, (double) r.energyChargeWh,
        (double) r.energyDischargeWh, (unsigned) r.faultCode);
      c += row;
    }
  }
  otaServer.sendHeader("Content-Disposition",
                       "attachment; filename=battlab_results.csv");
  otaServer.send(200, "text/csv", c);
}

#endif  // STANDALONE

// ---------------------------------------------------------------------------
// Lifecycle
// ---------------------------------------------------------------------------
void otaHttpInit() {
  otaServer.on("/",         HTTP_GET,  handleRoot);
  otaServer.on("/status",   HTTP_GET,  handleStatus);
#if STANDALONE
  otaServer.on("/bays",     HTTP_GET,  handleBays);
  otaServer.on("/baysjson", HTTP_GET,  handleBaysJson);
  otaServer.on("/cmd",      HTTP_POST, handleCmd);
  otaServer.on("/results",  HTTP_GET,  handleResults);
  otaServer.on("/results.csv", HTTP_GET, handleResultsCsv);
#else
  otaServer.on("/dashhost", HTTP_POST, handleDashHost);
#endif
  otaServer.on("/temps",    HTTP_GET,  handleTemps);
  otaServer.on("/tempmap",  HTTP_POST, handleTempMap);
  otaServer.on("/tempspaste", HTTP_POST, handleTempsPaste);
  otaServer.on("/log",      HTTP_GET,  handleLog);
  otaServer.on("/logtext",  HTTP_GET,  handleLogText);
  otaServer.on("/update",   HTTP_POST, handleUpdateDone, handleUpdateUpload);
  otaServer.onNotFound([]() { otaServer.send(404, "text/plain", "Not found\n"); });
  otaServer.begin();
  consolePrintf("[ota] update server listening on port %u\n", OTA_HTTP_PORT);
}

// Non-blocking; call from loop().
void otaHttpTick() {
  otaServer.handleClient();

  if (otaRebootAt && millis() >= otaRebootAt) {
    // Command every discharge load off before going down. This is an I2C write
    // rather than a hardware interlock, so it is best-effort -- but it means a
    // clean update doesn't leave a MOSFET conducting across the reboot gap.
    // Goes through loadsHardwareDisable() rather than dischargeAllOff() directly:
    // the former is the build-independent entry point (dischargeAllOff is a real-
    // hardware symbol compiled out under SIM_MODE, so calling it here broke the
    // sim link), and it stays correct if a true hardware kill line is added later.
    consolePrintf("[ota] loads off, rebooting into new firmware\n");
    loadsHardwareDisable();
    delay(80);
    ESP.restart();
  }
}
