/*
 * 8-Cell Li-Ion Battery Analyzer — OLED Display Module - All bays shown
 * ----------------------------------------------------
 * Display:  NFP1309-02B, 2.42" 128x64 SSD1309, on I2C1 (Wire1, SDA10/SCL11;
 *           addr 0x3C), shared with the two MCP23017s; RES host-driven on GPIO38.
 *           Library: Adafruit_SSD1306 + Adafruit_GFX.
 *
 *           Note: uses the SSD1306 library on an SSD1309 chip -- the two are
 *           init-compatible for the basic sequence, and Adafruit's init
 *           explicitly enables the module's internal charge pump (command
 *           0x8D 0x14) which the equivalent U8g2 SSD1309 init omits on this
 *           specific module. Panels lit up only after this swap.
 *
 * UI model:
 *   Overview - all 8 bays on one screen, one row each; encoder moves the highlight.
 *              Page auto-scrolls when the selected bay changes pages.
 *              Each 16-px strip: text row (bay#, V, I, state code) plus a
 *              progress bar whose meaning depends on state.
 *   Drilldown - full readout for one bay: size-2 BAY N + size-1 metrics.
 *
 * Encoder:
 *   rotate       - overview: move the highlight through all 8 bays
 *                  drilldown: cycle which bay is shown
 *   single press - overview -> drilldown of selected bay
 *   double-tap   - drilldown -> overview
 *
 * Reads the shared cells[] / ambientTemp_C (owned by the scheduler).
 */

#include <Wire.h>
#include <Adafruit_GFX.h>
#include <Adafruit_SSD1306.h>
#include <string.h>        // strlen/strncpy for the barcode row
#include "battery_analyzer.h"

// SSD1309 2.42" 128x64 on I2C1 (Wire1, SDA10/SCL11, addr 0x3C)
static const uint8_t OLED_ADDR    = 0x3C;
static const uint8_t OLED_RES_PIN = 38;
Adafruit_SSD1306 oled(128, 64, &Wire1, -1);   // -1 = we handle reset manually

// EC11 encoder pins: CLK/DT/SW on IO4/5/6.
static const uint8_t ENC_A_PIN  = 4;
static const uint8_t ENC_B_PIN  = 5;
static const uint8_t ENC_SW_PIN = 6;

static const uint32_t DOUBLE_TAP_MS = 400;

// UI state
static uint8_t selectedCell = 0;
static bool    detailView   = false;

// Auto-prompt state. A bay that becomes "seated but unscanned" pulls the display
// to its full-screen SCAN prompt, because the operator has just put a cell in
// and the next thing they need is to scan it -- but the grid overview only shows
// a four-character code, so nothing draws the eye.
//
// It yields to the operator: any encoder movement inside AUTO_PROMPT_IDLE_MS
// suppresses it, so it cannot fight someone who is deliberately looking at
// another bay. It also fires only on the EDGE of a bay entering awaitScan, so
// after it has been dismissed by a knob turn it stays dismissed until the next
// cell is inserted.
static uint32_t lastEncMs      = 0;      // last encoder movement or press
static uint8_t  prevAwait      = 0;      // awaitScan bitmask on the previous pass
static int8_t   autoPromptCell = -1;     // bay the display was pulled to, -1 = none
static const uint32_t AUTO_PROMPT_IDLE_MS = 10000;

// ---------------------------------------------------------------------------
// State labels
// ---------------------------------------------------------------------------
static const char* stateCode(uint8_t n) {
  if (!cells[n].present) return "----";
  if (cells[n].awaitScan) return "SCAN";
  if (cells[n].noMatch)   return "NoID";
  if (cellIsSelfDischarge(n)) return "SDIS";
  switch (cells[n].state) {
    case CELL_CHARGING:    return "CHG ";
    case CELL_DISCHARGING: return "DIS ";
    case CELL_TESTING:     return "REST";
    case CELL_DONE:        return "PASS";
    case CELL_FAULT:       return "FAIL";
    case CELL_INTERRUPTED: return "INTR";
    default:               return "IDLE";
  }
}

// Detail-header state word. MAXIMUM 10 CHARACTERS.
//
// The header puts "BAY N" on the left at size 2 (5 chars x 12 px = 60 px) and
// this word right-aligned at size 1, clamped to x=66 so it cannot collide. That
// leaves 62 px -- ten characters at the 6 px size-1 advance. Anything longer is
// drawn off the right edge and silently clipped by the GFX library, with no
// warning at build or run time.
//
// Several labels were over that limit and had been displaying truncated:
//   "SELF-DISCHARGE"  showed as "SELF-DISCH"
//   "COMPLETE - PASS" showed as "COMPLETE -"   (indistinguishable from FAIL)
//   "COMPLETE - FAIL" showed as "COMPLETE -"
//   "DISCHARGING"     showed as "DISCHARGIN"
//   "INTERRUPTED"     showed as "INTERRUPTE"
// The PASS/FAIL pair was the damaging one: the two outcomes rendered
// identically, so the header could not tell you whether a cell had passed.
static const char* stateWord(uint8_t n) {
  if (!cells[n].present) return "EMPTY";
  if (cells[n].awaitScan) return "AWAIT SCAN";
  if (cells[n].noMatch)   return "UNKNOWN ID";
  if (cellIsSelfDischarge(n)) return "SELF-DISCH";
  switch (cells[n].state) {
    case CELL_CHARGING:    return "CHARGING";
    case CELL_DISCHARGING: return "DISCHARGE";
    case CELL_TESTING:     return "RESTING";
    case CELL_DONE:        return "DONE PASS";
    case CELL_FAULT:       return "DONE FAIL";
    case CELL_INTERRUPTED: return "INTERRUPT";
    default:               return "IDLE";
  }
}

// ---------------------------------------------------------------------------
// Progress bar computation
// ---------------------------------------------------------------------------
// Returns pct 0..100, is_countdown (right-to-left drain if true), and has_bar.
// TODO: replace voltage/time approximations with real scheduler-provided
// percentages when those accessors exist (rest deadline, target-capacity ratio).
static void barFor(uint8_t n, uint8_t &pct, bool &countdown, bool &hasBar) {
  hasBar = false; countdown = false; pct = 0;
  if (!cells[n].present) return;
  const float VMIN = 2.85f, VMAX = 4.20f;

  if (cellIsSelfDischarge(n)) {
    uint32_t se = cellSdElapsedSec(n);
    uint32_t total = 24UL * 3600UL;                 // nominal 24h hold
    uint32_t clamped = se > total ? total : se;
    pct = (uint8_t)((clamped * 100UL) / (total ? total : 1));
    hasBar = true;
    return;
  }
  switch (cells[n].state) {
    case CELL_CHARGING: {
      float f = (cells[n].voltage_V - VMIN) / (VMAX - VMIN);
      if (f < 0) f = 0; if (f > 1) f = 1;
      pct = (uint8_t)(f * 100.0f);
      hasBar = true;
      break;
    }
    case CELL_DISCHARGING: {
      float f = (cells[n].voltage_V - VMIN) / (VMAX - VMIN);
      if (f < 0) f = 0; if (f > 1) f = 1;
      pct = (uint8_t)(f * 100.0f);
      hasBar = true;
      break;
    }
    case CELL_TESTING: {
      // Rest phase: bar starts full and drains right-to-left as the timer runs
      // out, so pct here is "% remaining", not "% complete".
      uint32_t total = cellRestTotalSec(n);
      uint32_t left  = cellRestRemainingSec(n);
      if (total == 0) { hasBar = false; break; }
      if (left > total) left = total;
      pct = (uint8_t)((left * 100UL) / total);
      countdown = true;
      hasBar = true;
      break;
    }
    case CELL_DONE:  pct = 100; hasBar = true; break;
    case CELL_FAULT: pct = 0;   hasBar = true; break;
    default: hasBar = false;
  }
}

// ---------------------------------------------------------------------------
// Overview: all 8 bays on one screen, one 8 px row each
// ---------------------------------------------------------------------------
// 64 px / 8 bays = 8 px -- exactly one row of the size-1 font -- so every bay
// gets a single line:
//
//     "1 PASS 3.95"  [==========          ]
//      ^ 11 chars = 66 px   ^ level bar, x = 70..126
//
// This REPLACES the earlier 4-per-page view: 16 px strips with the bar on a
// second line, where the encoder flipped between bays 1-4 and 5-8 and half the
// rig was never on screen at once.
//
// Given up for the space: the charge/discharge CURRENT, which the 16 px strip
// had room for. It is still on the detail screen, one press away.
//
// The bar is barFor() unchanged -- level while charging or discharging, a
// draining countdown during a rest, full when done, an empty outline on a
// fault, and no bar for an empty bay or one awaiting a scan.
static void drawBayRow(uint8_t n, bool selected) {
  const int16_t y  = (int16_t) n * 8;
  uint16_t      fg = selected ? SSD1306_BLACK : SSD1306_WHITE;
  if (selected) oled.fillRect(0, y, 128, 8, SSD1306_WHITE);

  // Clamped so the text can never grow past 11 characters and run into the bar:
  // a sense fault reading 10 V or more would otherwise print "12.34" and
  // collide with it at x = 70.
  float v = cells[n].voltage_V;
  if (v < 0.0f)  v = 0.0f;
  if (v > 9.99f) v = 9.99f;

  char buf[16];
  if (!cells[n].present)
    snprintf(buf, sizeof(buf), "%u %s", (unsigned)(n + 1), stateCode(n));
  else
    snprintf(buf, sizeof(buf), "%u %s %.2f", (unsigned)(n + 1), stateCode(n), v);
  oled.setTextSize(1);
  oled.setTextColor(fg);
  oled.setCursor(0, y);
  oled.print(buf);

  uint8_t pct = 0;
  bool countdown = false, hasBar = false;
  barFor(n, pct, countdown, hasBar);
  if (hasBar) {
    const int16_t bx = 70, bw = 57, by = y + 1, bh = 6;
    oled.drawRect(bx, by, bw, bh, fg);
    int16_t fill_w = (int16_t)((int32_t)(bw - 2) * pct / 100);
    if (fill_w > 0) oled.fillRect(bx + 1, by + 1, fill_w, bh - 2, fg);
  }
}

static void drawOverview() {
  for (uint8_t n = 0; n < 8; n++) drawBayRow(n, n == selectedCell);
}

// ---------------------------------------------------------------------------
// Drilldown: full readout for one bay
// ---------------------------------------------------------------------------
// Barcode, right-aligned in the free column of the detail screen.
//
// The five body rows already fill the 64 px height, so this uses the free WIDTH
// beside them rather than taking a row of its own.
//
// SIZE 2 for the normal case. Barcodes here are 4 characters, which at size 2 is
// 4 x 12 = 48 px, right-aligned to x=80. Large enough to read across the bench,
// which is the point -- identifying a bay at a glance.
//
// PLACEMENT IS CONSTRAINED. A size-2 block is 16 px tall, so at y=20 it spans
// rows one and two. Those rows ("V ..." and "I ...") are both 72 px wide, well
// clear of x=80. It must NOT sit lower: the third row can hold
// "Rest 04:29 left" at 90 px, which would run straight through it.
//
// SIZE 1 FALLBACK for anything longer than 4 characters. Not expected, but a
// cell type registered with a longer code should degrade to something readable
// rather than being silently cut to 4. Then up to 8 characters fit from x=78,
// truncated from the LEFT with a leading '<' -- batches share a prefix and
// differ at the tail, so the tail is the identifying part.
static const uint8_t BC_BIG_CHARS = 4;          // 48 px at size 2, from x=80
static const uint8_t BC_MAX_CHARS = 8;          // 50 px at size 1, from x=78

static void drawCellBarcode(uint8_t n, int16_t y) {
  const char* bc = cells[n].barcode;
  if (!bc || bc[0] == 0) return;                // nothing scanned yet -- draw nothing

  size_t len = strlen(bc);

  if (len <= BC_BIG_CHARS) {
    int16_t w = (int16_t) len * 12;             // size-2 advance is 12 px
    int16_t x = 128 - w;
    if (x < 80) x = 80;
    oled.setTextSize(2);
    oled.setCursor(x, y);
    oled.print(bc);
    oled.setTextSize(1);                        // restore for the caller's rows
    return;
  }

  char shown[BC_MAX_CHARS + 1];
  if (len <= BC_MAX_CHARS) {
    strncpy(shown, bc, sizeof(shown) - 1);
    shown[sizeof(shown) - 1] = 0;
  } else {
    shown[0] = '<';                              // truncated from the left
    strncpy(shown + 1, bc + (len - (BC_MAX_CHARS - 1)), BC_MAX_CHARS - 1);
    shown[BC_MAX_CHARS] = 0;
  }

  int16_t w = (int16_t) strlen(shown) * 6;
  int16_t x = 128 - w;
  if (x < 78) x = 78;
  oled.setTextSize(1);
  oled.setCursor(x, y);
  oled.print(shown);
}

// Full-screen prompt for a bay that is seated but has no barcode yet.
//
// The normal detail layout is nearly empty in this state -- no capacity, no
// DCIR, no elapsed time, nothing to count down -- so it spends the whole panel
// saying almost nothing while the one fact that matters (this bay needs you to
// scan a cell) is a small word in the corner. This replaces it with a prompt
// legible from across the bench.
//
// Layout, 128x64, all centred:
//   y=0   size 2  "BAY N"        confirms which bay before you scan
//   y=22  size 2  "AWAITING"
//   y=40  size 2  "SCAN"
//   y=56  size 1  terminal voltage -- proof a cell is actually seated and
//                 making contact, which the word alone does not tell you
static void drawAwaitScan(uint8_t n) {
  char buf[24];
  oled.setTextColor(SSD1306_WHITE);

  oled.setTextSize(2);
  snprintf(buf, sizeof(buf), "BAY %u", (unsigned)(n + 1));
  oled.setCursor((128 - (int16_t)strlen(buf) * 12) / 2, 0);
  oled.print(buf);

  oled.setCursor((128 - 8 * 12) / 2, 22);   // "AWAITING" = 8 chars
  oled.print("AWAITING");

  oled.setCursor((128 - 4 * 12) / 2, 40);   // "SCAN" = 4 chars
  oled.print("SCAN");

  oled.setTextSize(1);
  snprintf(buf, sizeof(buf), "%.3f V", cells[n].voltage_V);
  oled.setCursor((128 - (int16_t)strlen(buf) * 6) / 2, 56);
  oled.print(buf);
}

static void drawCellDetail(uint8_t n) {
  char buf[24];

  // A bay awaiting a barcode gets the whole panel -- see drawAwaitScan.
  if (cells[n].present && cells[n].awaitScan) { drawAwaitScan(n); return; }

  // Header: size-2 "BAY N" left; size-1 state word top-right (auto-fit).
  oled.setTextSize(2);
  oled.setTextColor(SSD1306_WHITE);
  snprintf(buf, sizeof(buf), "BAY %u", (unsigned)(n + 1));
  oled.setCursor(0, 0);
  oled.print(buf);

  const char* word = stateWord(n);
  oled.setTextSize(1);
  int16_t sw_w = strlen(word) * 6;       // size 1 advance = 6 px
  int16_t sx = 128 - sw_w;
  if (sx < 66) sx = 66;                  // keep clear of size-2 header
  oled.setCursor(sx, 4);
  oled.print(word);

  oled.drawFastHLine(0, 16, 128, SSD1306_WHITE);

  // Body rows (size 1)
  oled.setTextSize(1);
  int16_t y = 20;

  // Drawn beside the FIRST two body rows (see the placement note in
  // drawCellBarcode -- a size-2 block cannot sit any lower without colliding
  // with the "Rest mm:ss left" row). Called before the layout branch so it
  // appears on the normal and self-discharge screens alike: knowing WHICH cell
  // you are looking at matters at least as much during a multi-hour
  // self-discharge sit.
  drawCellBarcode(n, y);

  if (cellIsSelfDischarge(n)) {
    uint32_t se = cellSdElapsedSec(n);
    if (cells[n].sdStartV > 0.0f) {
      snprintf(buf, sizeof(buf), "OCV0 %.3f V", cells[n].sdStartV);
      oled.setCursor(0, y); oled.print(buf); y += 9;
      snprintf(buf, sizeof(buf), "OCV  %.3f V", cells[n].voltage_V);
      oled.setCursor(0, y); oled.print(buf); y += 9;
      snprintf(buf, sizeof(buf), "dV   %+.0f mV",
               (cells[n].sdStartV - cells[n].voltage_V) * 1000.0f);
      oled.setCursor(0, y); oled.print(buf); y += 9;
      snprintf(buf, sizeof(buf), "Temp %.1f C", cells[n].temperature_C);
      oled.setCursor(0, y); oled.print(buf); y += 9;
      snprintf(buf, sizeof(buf), "Rest %02lu:%02lu:%02lu",
               (unsigned long)(se/3600), (unsigned long)((se%3600)/60),
               (unsigned long)(se%60));
      oled.setCursor(0, y); oled.print(buf);
    } else {
      oled.setCursor(0, y); oled.print("Settling"); y += 9;
      snprintf(buf, sizeof(buf), "OCV  %.3f V", cells[n].voltage_V);
      oled.setCursor(0, y); oled.print(buf); y += 9;
      snprintf(buf, sizeof(buf), "Temp %.1f C", cells[n].temperature_C);
      oled.setCursor(0, y); oled.print(buf); y += 9;
      snprintf(buf, sizeof(buf), "Time %02lu:%02lu",
               (unsigned long)(se/60), (unsigned long)(se%60));
      oled.setCursor(0, y); oled.print(buf);
    }
    return;
  }

  snprintf(buf, sizeof(buf), "V    %.3f V", cells[n].voltage_V);
  oled.setCursor(0, y); oled.print(buf); y += 9;
  snprintf(buf, sizeof(buf), "I    %.3f A", cells[n].current_mA / 1000.0f);
  oled.setCursor(0, y); oled.print(buf); y += 9;

  // While sitting in ANY timed open-circuit settle, the countdown is the most
  // useful thing on the screen -- show it in place of the capacity row.
  //
  // Keyed on the remaining seconds rather than cellIsResting(), which is
  // PH_REST-only by design: its name means specifically "the charge-to-discharge
  // settle", and widening it would make that lie. cellRestRemainingSec() already
  // covers PH_REST and PH_CLOSE_VERIFY, so testing it directly means the row
  // appears whenever there genuinely is a countdown -- including any settle added
  // later, with no change needed here.
  uint32_t rs = cellRestRemainingSec(n);
  if (rs > 0) {
    snprintf(buf, sizeof(buf), "Rest %02lu:%02lu left",
             (unsigned long)(rs / 60), (unsigned long)(rs % 60));
    oled.setCursor(0, y); oled.print(buf); y += 9;
  } else {
    snprintf(buf, sizeof(buf), "Cap  %.0f mAh", cells[n].capacity_mAh);
    oled.setCursor(0, y); oled.print(buf); y += 9;
  }

  snprintf(buf, sizeof(buf), "DCIR %.1f mO", cells[n].dcir_mOhm);
  oled.setCursor(0, y); oled.print(buf); y += 9;

  uint32_t s = cells[n].elapsedMs / 1000;
  snprintf(buf, sizeof(buf), "T %02lu:%02lu:%02lu %.1fC",
           (unsigned long)(s/3600), (unsigned long)((s%3600)/60),
           (unsigned long)(s%60), cells[n].temperature_C);
  oled.setCursor(0, y); oled.print(buf);
}

// ---------------------------------------------------------------------------
// Banner (deferred) + immediate banner (used before loop() is running)
// ---------------------------------------------------------------------------
static char     msgL1[20] = "";
static char     msgL2[20] = "";
static uint32_t msgUntil  = 0;

void displayMessage(const char* line1, const char* line2, uint32_t ms) {
  strncpy(msgL1, line1 ? line1 : "", sizeof(msgL1) - 1);
  strncpy(msgL2, line2 ? line2 : "", sizeof(msgL2) - 1);
  msgL1[sizeof(msgL1) - 1] = 0;
  msgL2[sizeof(msgL2) - 1] = 0;
  msgUntil = millis() + ms;
}

void displayBannerNow(const char* line1, const char* line2) {
  oled.clearDisplay();
  oled.drawRect(0, 0, 128, 64, SSD1306_WHITE);
  oled.setTextColor(SSD1306_WHITE);

  oled.setTextSize(2);
  const char* s1 = line1 ? line1 : "";
  int16_t w1 = strlen(s1) * 12;
  oled.setCursor((128 - w1) / 2, 20);
  oled.print(s1);

  oled.setTextSize(1);
  const char* s2 = line2 ? line2 : "";
  int16_t w2 = strlen(s2) * 6;
  oled.setCursor((128 - w2) / 2, 44);
  oled.print(s2);

  oled.display();
}

// Banner text is AUTO-FITTED, not assumed to fit.
//
// Line 1 was drawn at size 2 unconditionally: 12 px per character, so only ten
// characters fit across 128 px. Everything longer ran off the edge and the GFX
// library wrapped it onto the next row, landing on top of line 2. Four of the
// five existing banners were affected -- "No Matching Cell", "Unsafe Params",
// "Lookup Error" and "Scanner Battery" -- so this had been wrong for a while and
// only became obvious when a banner appeared with a line 2 to collide with.
//
// Dropping to size 1 doubles the capacity to 21 characters. Size 2 is still used
// whenever it fits, because a short banner is far more readable large, and short
// banners are the common case.
static void drawBanner() {
  oled.drawRect(0, 0, 128, 64, SSD1306_WHITE);
  oled.setTextColor(SSD1306_WHITE);

  uint8_t len1 = strlen(msgL1);
  uint8_t sz1  = (len1 * 12 <= 124) ? 2 : 1;      // 124 leaves the border clear
  oled.setTextSize(sz1);
  int16_t w1 = len1 * 6 * sz1;
  int16_t y1 = (sz1 == 2) ? 18 : 22;              // keep it optically centred
  oled.setCursor((128 - w1) / 2, y1);
  oled.print(msgL1);

  if (msgL2[0]) {
    oled.setTextSize(1);
    int16_t w2 = strlen(msgL2) * 6;
    oled.setCursor((128 - w2) / 2, 42);
    oled.print(msgL2);
  }
}

// ---------------------------------------------------------------------------
// Interrupted-test prompt (modal): Resume / Cancel
// ---------------------------------------------------------------------------
static int     promptCell   = -1;
static uint8_t promptChoice = 0;      // 0 = Resume, 1 = Cancel

static void promptSync() {
  if (promptCell >= 0 && cells[promptCell].state == CELL_INTERRUPTED) return;
  promptCell   = firstInterruptedCell();
  promptChoice = 0;
}

static void drawPrompt() {
  oled.drawRect(0, 0, 128, 64, SSD1306_WHITE);
  oled.setTextColor(SSD1306_WHITE);
  oled.setTextSize(1);

  const char* t = "Test Interrupted";
  int16_t tw = strlen(t) * 6;
  oled.setCursor((128 - tw) / 2, 4);
  oled.print(t);

  char buf[20];
  snprintf(buf, sizeof(buf), "Bay %d", promptCell + 1);
  int16_t bw = strlen(buf) * 6;
  oled.setCursor((128 - bw) / 2, 16);
  oled.print(buf);

  const char* q = "Resume or Cancel?";
  int16_t qw = strlen(q) * 6;
  oled.setCursor((128 - qw) / 2, 28);
  oled.print(q);

  const int16_t by = 44, bh = 14, btnw = 52;
  const int16_t rx = 8, cx = 68;
  for (int i = 0; i < 2; i++) {
    int16_t bx = i == 0 ? rx : cx;
    const char* lab = i == 0 ? "Resume" : "Cancel";
    bool sel = (promptChoice == i);
    if (sel) {
      oled.fillRect(bx, by, btnw, bh, SSD1306_WHITE);
      oled.setTextColor(SSD1306_BLACK);
    } else {
      oled.drawRect(bx, by, btnw, bh, SSD1306_WHITE);
      oled.setTextColor(SSD1306_WHITE);
    }
    int16_t lw = strlen(lab) * 6;
    oled.setCursor(bx + (btnw - lw) / 2, by + 4);
    oled.print(lab);
  }
  oled.setTextColor(SSD1306_WHITE);
}

// ---------------------------------------------------------------------------
// Public display API
// ---------------------------------------------------------------------------
void displayInit() {
  pinMode(OLED_RES_PIN, OUTPUT);
  digitalWrite(OLED_RES_PIN, HIGH);   delay(1);
  digitalWrite(OLED_RES_PIN, LOW);    delay(20);
  digitalWrite(OLED_RES_PIN, HIGH);   delay(50);
  // SSD1306_SWITCHCAPVCC = internal charge pump on (essential for the SSD1309
  // module -- U8g2's init omitted this, verified on NFP1309-02B).
  oled.begin(SSD1306_SWITCHCAPVCC, OLED_ADDR);
  oled.clearDisplay();
  oled.display();
}

// The bay a SCAN is adopted into.
//
// While the full-screen "AWAITING SCAN" prompt is showing, this is the PROMPTED
// bay, not the encoder selection. It used to return selectedCell unconditionally,
// so the screen could say "BAY 5" while the barcode went into whichever bay the
// encoder last pointed at: "Bay Busy" if that one was running, or -- worse -- a
// SILENT adoption into a different waiting bay, giving a cell the wrong identity
// and filing every result it produced under someone else's barcode.
//
// The screen is what the operator is looking at when they pull the trigger, so
// the screen is the source of truth. When no prompt is up, the encoder decides,
// as before. Called from the USB HID task; reading one int8_t is atomic here.
uint8_t displaySelectedCell() {
  int8_t p = autoPromptCell;
  return (p >= 0 && p < 8) ? (uint8_t) p : selectedCell;
}
void    displaySelectCell(uint8_t n) { if (n < 8) selectedCell = n; }

// Pull the display to a bay that has just become seated-but-unscanned.
//
// Edge-triggered on the awaitScan bitmask, so it fires once per insertion rather
// than continuously re-grabbing the display. Cleared as soon as the bay leaves
// awaitScan (scanned, or the cell removed), or when the operator touches the
// encoder -- their intent wins.
//
// Deliberately does NOT set detailView: that is the operator's own view state,
// and clobbering it would leave them somewhere they did not choose once the
// prompt clears. The prompt is an overlay decided here, at draw time.
static void autoPromptSync() {
  uint8_t await = 0;
  for (uint8_t i = 0; i < 8; i++)
    if (cells[i].present && cells[i].awaitScan) await |= (uint8_t)(1u << i);

  uint8_t fresh = (uint8_t)(await & ~prevAwait);   // newly waiting this pass
  prevAwait = await;

  // The operator touching the encoder always wins: drop the prompt and let them
  // drive. A fresh insertion while they are busy is not queued for later -- it
  // is still visible on the overview, and re-grabbing the display after they
  // have moved on would be the prompt fighting them.
  if ((millis() - lastEncMs) < AUTO_PROMPT_IDLE_MS) { autoPromptCell = -1; return; }

  if (autoPromptCell >= 0) {
    // HOLD while the prompted bay is still waiting, even if another cell is
    // inserted meanwhile. Letting a new insertion steal the screen would move the
    // prompt -- and therefore the scan target -- out from under someone who is
    // mid-scan. The newcomer is picked up by the advance below.
    if (await & (1u << autoPromptCell)) return;

    // The prompted bay was just scanned (or its cell pulled). ADVANCE to the next
    // waiting bay, in bay order after this one and wrapping, so a row of freshly
    // inserted cells can be scanned straight through without touching the
    // encoder. This is what the old comment here promised ("the rest are picked
    // up as each is scanned") but never did: only NEWLY waiting bays could
    // trigger a prompt, and the others had stopped being new.
    int8_t from = autoPromptCell;
    autoPromptCell = -1;
    for (uint8_t k = 1; k <= 8; k++) {
      uint8_t i = (uint8_t)((from + k) & 7);
      if (await & (1u << i)) { autoPromptCell = (int8_t) i; break; }
    }
    return;
  }

  // No prompt up: a fresh insertion starts one. Lowest-numbered wins if several
  // land together; the advance above walks the rest.
  if (fresh) {
    for (uint8_t i = 0; i < 8; i++) {
      if (fresh & (1u << i)) { autoPromptCell = (int8_t) i; break; }
    }
  }
}

void displayUpdate() {
  promptSync();
  autoPromptSync();
  oled.clearDisplay();
  if (millis() < msgUntil)        drawBanner();
  else if (promptCell >= 0)       drawPrompt();
  else if (autoPromptCell >= 0)   drawAwaitScan((uint8_t)autoPromptCell);
  else if (detailView)            drawCellDetail(selectedCell);
  else                            drawOverview();
  oled.display();
}

// ---------------------------------------------------------------------------
// EC11 encoder (polled quadrature + single-press / double-tap button)
// ---------------------------------------------------------------------------
// Dedicated encoder polling task. Runs on Core 0 (opposite of Arduino's Core 1)
// at 1 ms cadence, so encoder input tracks smoothly no matter how long the main
// loop's state machine or display update takes. Without this dedication, slow
// I2C/OLED/DS18B20 blocks in loop() cause missed quadrature transitions.
static void encoderTask(void*) {
  for (;;) {
    encoderPoll();
    vTaskDelay(1);   // 1 tick = 1 ms on the default 1 kHz FreeRTOS tick
  }
}

void encoderInit() {
  pinMode(ENC_A_PIN,  INPUT_PULLUP);
  pinMode(ENC_B_PIN,  INPUT_PULLUP);
  pinMode(ENC_SW_PIN, INPUT_PULLUP);
  // 4096, up from 2048. The old size was adequate only while this task did
  // nothing but read pins; it overflowed the moment the button handler called
  // into the scheduler. That call is gone (see encoderPoll), but the headroom is
  // ~2 KB of RAM against a class of failure that presents as an unexplained
  // reboot -- cheap insurance for anything this task touches later.
  xTaskCreatePinnedToCore(encoderTask, "encoder", 4096, nullptr, 3, nullptr, 0);
}

void encoderPoll() {
  static const int8_t LUT[16] = {0,-1,1,0, 1,0,0,-1, -1,0,0,1, 0,1,-1,0};
  static uint8_t prevAB = 0;
  static int8_t  accum  = 0;

  promptSync();
  bool inPrompt = (promptCell >= 0);

  uint8_t ab = (digitalRead(ENC_A_PIN) << 1) | digitalRead(ENC_B_PIN);
  accum += LUT[((prevAB << 2) | ab) & 0x0F];
  prevAB = ab;
  if (accum >= 2 || accum <= -2) {
    // Direction inverted: this encoder's CW physical rotation produces
    // a negative accum; flip so CW turns advance the selection.
    int8_t dir = (accum >= 2) ? -1 : 1;
    accum = 0;
    lastEncMs = millis();              // operator is driving; suppress auto-prompt
    if (inPrompt) promptChoice ^= 1;
    else          selectedCell = (selectedCell + (dir > 0 ? 1 : 7)) & 7;
  }

  static bool     lastSw    = HIGH;
  static uint32_t lastEdge  = 0;
  static uint32_t lastPress = 0;
  bool sw = digitalRead(ENC_SW_PIN);
  if (sw != lastSw && (millis() - lastEdge) > 30) {
    lastEdge = millis();
    if (sw == LOW) {
      uint32_t now = millis();
      lastEncMs = now;                   // operator is driving; suppress auto-prompt
      if (inPrompt) {
        // Queue the decision instead of executing it here.
        //
        // This used to call resumeCell()/cancelCell() directly, and doing so
        // REBOOTED THE UNIT. Both are heavy: chargeBegin(), senseInit(), I2C
        // traffic, Serial output and persistCell() -- an NVS flash write, which
        // alone wants well over 2 KB of stack. This runs in encoderTask, created
        // with a 2048-byte stack, so the task blew its stack and the panic
        // handler restarted the ESP32.
        //
        // There is a second reason regardless of stack size: encoderTask is
        // pinned to core 0 while the scheduler owns the I2C bus on core 1.
        // Driving the bus from both without a mutex is a latent corruption bug.
        //
        // requestCellCommand() only sets a byte; serviceCell() picks it up on
        // core 1 and does the work there. This is exactly how the telemetry task
        // dispatches the same two commands (i+400 / i+500), so the encoder and
        // dashboard paths are now identical.
        requestCellCommand(promptCell, promptChoice == 0 ? 1 : 2);   // 1 resume, 2 cancel
        promptCell = -1;
      } else if (!detailView) {
        detailView = true;
      } else if (now - lastPress < DOUBLE_TAP_MS) {
        detailView = false;
      }
      lastPress = now;
    }
    lastSw = sw;
  }
}
