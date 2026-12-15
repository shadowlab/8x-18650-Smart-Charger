/*
 * 8-Cell Li-Ion Battery Analyzer — SK6812 Status LEDs
 * ---------------------------------------------------
 * One SKC6812RGBW per cell (L1-8), each on its own data line through the single
 * 74HCT245 octal level shifter (3.3->5 V, independent, NOT daisy-chained).
 *
 * Driver strategy: 8 independent NeoPixel objects, one per bay. NOTE: this does
 * NOT mean 8 simultaneous RMT TX channels -- the ESP32-S3 has only 4, and an
 * earlier version of this comment wrongly claimed it "has plenty". It works
 * because ledTick() transmits to exactly ONE strip per call (see its comment
 * below), so only one RMT channel is ever in flight. Do not "optimise" this by
 * showing all eight in one pass; on a 4-channel part that will not fit.
 *
 * The earlier "one shared
 * NeoPixel object + strip.setPin() to retarget" approach doesn't work on
 * this platform -- retargeting mid-runtime leaves the RMT peripheral in a
 * partial state where only the first byte of the frame transmits cleanly,
 * so the LED latches on that byte and shows a single-color garbage frame.
 * Per-bay strips avoid the retarget entirely; verified on real hardware.
 *
 * Library: Adafruit_NeoPixel ("Adafruit NeoPixel" via Library Manager) — has
 * native RGBW support, which FastLED handles less cleanly.
 *
 * COLOUR SCHEME — designed for identification ACROSS THE ROOM.
 *
 * At distance hue discrimination collapses (six or seven hues, optimistically)
 * but RHYTHM survives almost intact. So pattern carries urgency and hue only
 * carries category:
 *
 *   PATTERN          MEANING                      states
 *   off              nothing there                empty, idle
 *   solid            FINISHED, no action running  done (pass / flagged)
 *   breathe 2 s      busy, leave it alone         charging, discharging, resting
 *   slow blink 1 Hz  A HUMAN IS NEEDED            awaiting scan, unknown ID,
 *                                                 interrupted
 *   counted blink    faulted, N encodes which     fault codes 1-5
 *   strobe 4 Hz      urgent                       thermal runaway
 *
 * Nothing but a finished bay is SOLID, so "is anything done?" is answered before
 * you have registered a colour. Nothing but a bay needing attention BLINKS
 * slowly, so "does anything want me?" is answered the same way. Green-vs-amber
 * on the solid pair and hue-vs-pattern throughout means the scheme still works
 * for a red-green colour-blind viewer.
 *
 * Charging is BLUE and discharging MAGENTA: the most separable unused pair, a
 * natural energy-in / energy-out metaphor, and it retires the old warm cluster
 * (orange charge, yellow discharge phase, amber flagged, amber/white unknown)
 * that was four warm hues doing four different jobs — the exact thing that
 * blurs at ten feet.
 *
 * BRIGHTNESS. ledInit() caps output at 120/255 (~47%) so the bench is not
 * glaring. Quiet states keep that cap. States that need attention bypass it by
 * using full-scale channel values, the way the thermal strobe always has: the
 * library multiplies by the cap, so 255 in gives ~120 out, still the brightest
 * thing the panel can show. Fully saturated hues are used throughout because
 * the cap costs precision at the dim end and a three-channel mixed colour loses
 * its ratios there — which is why the old 130/69/163 purple read washed out.
 */

#include <Adafruit_NeoPixel.h>
#include "battery_analyzer.h"

// Per-LED data-line GPIOs (through the 74HCT245). Index 0 = L1 ... 7 = L8.
//   L1=IO15  L2=IO16  L3=IO17  L4=IO18  L5=IO12  L6=IO13  L7=IO14  L8=IO21
#if SIM_MODE
// SIM only: route cell 1 to the ESP32-S3 dev kit's onboard addressable RGB LED
// (GPIO48) so the progressive status patterns are visible with no hardware wired.
// The onboard part is a 3-byte WS2812 (GRB); driving it as GRBW is fine — it
// latches the first three bytes (G,R,B map 1:1) and the trailing W byte is
// harmless, so colors are correct but the white channel won't show.
static const uint8_t LED_PINS[8] = { 48, 16, 17, 18, 12, 13, 14, 21 };
#else
static const uint8_t LED_PINS[8] = { 15, 16, 17, 18, 12, 13, 14, 21 };
#endif

static const uint8_t LED_UPDATE_MS = 8;     // per-LED cadence (~64 ms full ring)

// noMatch alternation: ms per colour, so the full amber->white->amber cycle is
// twice this. Kept well above the ~64 ms ring refresh so every LED lands on the
// same phase and the eight bays stay visually in step.
static const uint32_t NOMATCH_PHASE_MS = 1000;

// Shared cadence for every ATTENTION state (awaiting scan, unknown ID,
// interrupted): ms per phase, so a 2 s full cycle at 0.5 Hz. One rhythm for one
// meaning -- "a human is needed" -- so the three are recognisable as a family
// even when the hue is hard to judge. Kept well above the ~64 ms ring refresh so
// all eight bays stay in step rather than drifting against each other.
static const uint32_t ATTENTION_PHASE_MS = 1000;

// One dedicated NeoPixel object per bay. NEO_GRBW is the SK6812 RGBW order.
static Adafruit_NeoPixel strips[8] = {
  Adafruit_NeoPixel(1, LED_PINS[0], NEO_GRBW + NEO_KHZ800),
  Adafruit_NeoPixel(1, LED_PINS[1], NEO_GRBW + NEO_KHZ800),
  Adafruit_NeoPixel(1, LED_PINS[2], NEO_GRBW + NEO_KHZ800),
  Adafruit_NeoPixel(1, LED_PINS[3], NEO_GRBW + NEO_KHZ800),
  Adafruit_NeoPixel(1, LED_PINS[4], NEO_GRBW + NEO_KHZ800),
  Adafruit_NeoPixel(1, LED_PINS[5], NEO_GRBW + NEO_KHZ800),
  Adafruit_NeoPixel(1, LED_PINS[6], NEO_GRBW + NEO_KHZ800),
  Adafruit_NeoPixel(1, LED_PINS[7], NEO_GRBW + NEO_KHZ800),
};

// Compute the colour for cell n, including time-based breathing / blink.
static uint32_t colorForCell(uint8_t n) {
  uint32_t t = millis();

  // Breathing scale 0.25..1.0 over a 2 s triangle (for active states).
  uint32_t ph  = t % 2000;
  float    tri = (ph < 1000) ? ph / 1000.0f : (2000 - ph) / 1000.0f;
  float    br  = 0.25f + 0.75f * tri;

  uint8_t r = 0, g = 0, b = 0, w = 0;
  if (!cells[n].present)                          // empty slot -> off
    return strips[0].Color(0, 0, 0, 0);
  if (cells[n].noMatch) {
    // Barcode scanned but no approved match in the dashboard -> slow alternation
    // between amber (219,128,31) and white.
    //
    // Alternating between two COLOURS rather than blinking one on and off is
    // deliberate: an on/off blink reads as "this bay is trying to get your
    // attention urgently", which is the vocabulary the fault codes already use.
    // A steady two-colour alternation says "this bay is waiting on you" without
    // competing with a genuine fault several bays away.
    //
    // 1 s per colour (2 s full cycle) -- slow enough to be calm, fast enough not
    // to be mistaken for a solid colour at a glance.
    // ATTENTION state: full-scale values, so it is as bright as the panel gets.
    // White uses the dedicated W element rather than an RGB mix -- cleaner, and
    // it makes the amber/white contrast obvious at distance.
    bool amberPhase = ((millis() / NOMATCH_PHASE_MS) & 1) == 0;
    return amberPhase ? strips[0].Color(255, 140, 0, 0)
                      : strips[0].Color(0, 0, 0, 255);
  }
  if (cells[n].awaitScan) {
    // ATTENTION state -> slow WHITE BLINK, full scale. Was a gentle breathe,
    // which read as "busy" from across the room; blinking now means one thing
    // only, that a bay wants a human. W element for a clean white.
    bool on = ((millis() / ATTENTION_PHASE_MS) & 1) == 0;
    return strips[0].Color(0, 0, 0, on ? 255 : 0);
  }

  switch (cells[n].state) {
    case CELL_CHARGING:
      // BLUE, breathing. Blue is perceptually dimmer than green or red at equal
      // drive, so it runs at full 255 on its channel to look comparable to the
      // other busy states -- it is still scaled by `br` and by the 120 cap, so
      // it does not compete with the attention states.
      b = (uint8_t)(255 * br); break;
    case CELL_DISCHARGING:
      // MAGENTA, breathing. Replaces the old red/yellow alternation, which was
      // doing two jobs badly: the yellow phase collided with the amber warning
      // hues, and the red phase collided with faults. A single steady hue for a
      // steady state is easier to read, and the alternation's information value
      // was nil -- it did not encode anything.
      r = (uint8_t)(255 * br); b = (uint8_t)(255 * br); break;
    case CELL_TESTING:
      // Two sub-states here that read very differently from across the room:
      //   Self-discharge (multi-hour open-circuit sit) -> dim breathing WHITE.
      //     The cell is genuinely just observing; a quiet white lets the eye
      //     skip past this bay ("nothing to do here").
      //   Between-phase rest (short pauses, DCIR settle) -> breathing PURPLE.
      //     Actively in a test sequence; visually distinct from both the
      //     amber/red-yellow active-cycle colors and the quiet white above.
      // Both sub-states now read as DIM BREATHING WHITE. They mean the same
      // thing to someone across the room -- the bay is waiting, nothing to do --
      // and the distinction between a 60 s DCIR settle and a 24 h open-circuit
      // sit is a detail for the OLED and the dashboard, not for a light.
      //
      // This retires the purple. It was a good hue on paper but at 58%
      // saturation under the 120 cap it read washed out, and it spent a distinct
      // colour on a state that needs no action.
      w = (uint8_t)(30 + 40 * br);
      break;
    case CELL_DONE:                            // green if clean, amber flash if flagged
      // SOLID is reserved for finished bays, and nothing else in the scheme is
      // solid -- so "is anything done?" is answered before the colour registers.
      // Hue then says clean or flagged.
      //
      // The flagged case was a brisk amber FLASH, which put it in the same
      // pattern family as the fault codes and made a completed-but-graded cell
      // look like something had gone wrong mid-test. It is finished either way;
      // only the verdict differs.
      if (cells[n].faultCode != FAULT_NOT_FAULTY) {
        r = 255; g = 140;                                   // flagged -> solid amber
      } else {
        g = 220;                                            // clean pass -> solid green
      }
      break;
    case CELL_FAULT:
      if (cells[n].faultCode == FAULT_TEMP_RISE) {
        // Abnormal temp rise -> fire-engine RED/WHITE rapid alternation (~4 Hz),
        // full brightness for urgency. White uses the dedicated W element so it
        // reads as a clean, bright strobe rather than RGB-mixed white.
        if ((t / 120) & 1) r = 255;
        else               w = 255;
      } else {
        // Blink codes: N red flashes -> pause -> repeat. N encodes the fault so
        // the bay is diagnosable from across the room without walking to the OLED.
        //   1 = low capacity      (FAULT_LOW_CAPACITY)
        //   2 = high resistance   (FAULT_DCIR_MEAS)
        //   3 = open circuit      (FAULT_OPEN_CIRCUIT)
        //   4 = over-temperature  (FAULT_OVERTEMP)
        //   5 = charging problem  (FAULT_CHARGER = cell, FAULT_BAY_CHARGER = bay)
        // Timing: 200 ms on + 200 ms off per blink, then 2500 ms group pause.
        // The long dark pause is what your eye uses to reset the count between
        // groups -- it must be substantially longer than the 5-blink train (2 s)
        // or 4- and 5-blink patterns blur together at a distance.
        uint8_t blinks;
        switch (cells[n].faultCode) {
          case FAULT_LOW_CAPACITY: blinks = 1; break;
          case FAULT_DCIR_MEAS:    blinks = 2; break;
          case FAULT_OPEN_CIRCUIT: blinks = 3; break;
          case FAULT_OVERTEMP:     blinks = 4; break;
          case FAULT_CHARGER:      blinks = 5; break;
          // Same five blinks as FAULT_CHARGER on purpose: from across the room,
          // "5 = something is wrong with charging" is the useful message. The tile
          // and the bot say WHICH -- the bay's charger (13) or the cell (9).
          case FAULT_BAY_CHARGER:  blinks = 5; break;
          default:                 blinks = 1; break;   // unknown -> shortest code
        }
        // Group cycle = N blinks (400 ms each) + 2500 ms pause.
        uint32_t group_ms = (uint32_t)blinks * 400u + 2500u;
        uint32_t phase    = t % group_ms;
        uint32_t on_win   = (uint32_t)blinks * 400u;    // window containing the flashes
        if (phase < on_win && (phase / 200u) % 2u == 0u) r = 255;
      }
      break;
    case CELL_INTERRUPTED:
      // ATTENTION state -> slow AMBER blink at the same 1 Hz as awaiting-scan
      // and unknown-ID, because it means the same thing: this bay is stopped and
      // waiting on a human decision. It was a 1.5 Hz cyan blink, unrelated in
      // both hue and rhythm to the other two states that also want you.
      // Full scale, like the other attention states.
      if (((t / ATTENTION_PHASE_MS) & 1) == 0) { r = 255; g = 140; }
      break;
    default: break;                            // IDLE -> off
  }
  return strips[0].Color(r, g, b, w);
}

void ledInit() {
  for (uint8_t n = 0; n < 8; n++) {
    strips[n].begin();
    strips[n].setBrightness(120);              // overall cap; tune to taste
    strips[n].setPixelColor(0, 0);             // clear
    strips[n].show();
  }
}

// Non-blocking — call from loop(). Updates one LED per LED_UPDATE_MS, cycling
// through all eight so breathing/blink stays smooth without ever driving more
// than one line (one RMT channel) at a time.
void ledTick() {
  static uint32_t last = 0;
  static uint8_t  idx  = 0;
  if (millis() - last < LED_UPDATE_MS) return;
  last = millis();

  strips[idx].setPixelColor(0, colorForCell(idx));
  strips[idx].show();
  idx = (idx + 1) & 7;
}
