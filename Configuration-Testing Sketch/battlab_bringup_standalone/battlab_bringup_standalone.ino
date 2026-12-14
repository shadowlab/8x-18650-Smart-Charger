/*
 * Battery Lab — Board Bring-Up Utility (ESP32-S3)
 * ================================================================
 * Standalone bench sketch. Flash it once a new board comes back from fab, run
 * the checks that matter for your populated components, then flash the main
 * firmware. This is not meant to replace the main firmware's SIM_MODE — it's a
 * hardware smoke test that exercises only the pieces of the board that don't
 * depend on cells, TP4056 modules, or the discharge resistors.
 *
 * WHAT IT COVERS
 *   1. I2C bus scans (both buses, expected addresses called out).
 *   2. SSD1309 OLED — test pattern + text on all 128x64 pixels.
 *   3. 8x SK6812 RGBW LEDs — colour walk + brightness ramp, one bay at a time.
 *   4. EC11 rotary encoder — CW/CCW + button click reflected on serial + OLED.
 *   5. DS18B20 enrollment (folded in from ds18b20_enroll.ino) — bay <-> ROM
 *      binding + NVS storage the main firmware reads at boot.
 *
 *   6. MCP23017 outputs (CHG_EN + DIS_EN sequential walk) -- exercises each
 *      of the 16 switch outputs one at a time so you can watch each TP4056's
 *      charge LED light and meter each IRLR7843 gate/drain in turn.
 *
 * WHAT IT DOES NOT COVER
 *   - MCP3428 ADC reads (they'll show up in the I2C scan but calibrated reads
 *     against a live cell are the main firmware's job).
 *   - The USB HID barcode scanner. Removed deliberately: the STANDALONE build
 *     of the main firmware has no dashboard to look a barcode up against, so
 *     it never calls barcodeInit() and the scanner is not part of that rig.
 *
 *     That removal has a second benefit worth knowing. EspUsbHost is what puts
 *     the ESP32-S3's USB peripheral into HOST mode, which kills the CDC serial
 *     port -- the reason the main firmware grew a TCP console and the reason
 *     this sketch used to need the UART0 header once the scanner test had run.
 *     With EspUsbHost gone, USB stays in Device mode for the whole session and
 *     the Serial Monitor over native USB keeps working through every test.
 *
 *     If you need to test a scanner, use the dashboard-build bring-up sketch
 *     (the version of this file that still has the 'b' command).
 *
 * HARDWARE
 *   I2C0 (Wire)   SDA=8   SCL=9    - MCP3428 sense bus (4x chips 0x68..0x6B)
 *   I2C1 (Wire1)  SDA=10  SCL=11   - MCP23017 (0x20, 0x21) + SSD1309 OLED (0x3C)
 *   OneWire       GPIO7            - 9x DS18B20 (8 per-bay + 1 ambient)
 *   Encoder       CLK=4 DT=5 SW=6  - EC11 quadrature + push
 *   SK6812 data   15,16,17,18,12,13,14,21 - one line per bay (not daisy-chained)
 *   OLED reset    GPIO38           - active-low, hold low then release at boot
 *
 * LIBRARIES (Arduino Library Manager)
 *   "OneWire" (Paul Stoffregen)
 *   "DallasTemperature" (Miles Burton)
 *   "Adafruit NeoPixel"
 *   "Adafruit SSD1306" + "Adafruit GFX Library"
 *     -- SSD1306 lib is used to drive the SSD1309 panel; the two chips share
 *        the same basic init sequence and the SSD1306 lib explicitly enables
 *        the module's internal charge pump (command 0x8D 0x14), which the
 *        equivalent U8g2 constructor for SSD1309 does NOT do on the
 *        NFP1309-02B module. Verified on this hardware.
 *
 * BOARD SETTINGS (Arduino IDE)
 *   Board: "ESP32S3 Dev Module"
 *   PSRAM: "OPI PSRAM"   <-- REQUIRED for N16R8 module or you'll RTCWDT-loop
 *   Flash Size: 16MB
 *   Flash Mode: QIO 80MHz
 *   USB CDC On Boot: Enabled (so Serial works over the ESP32-S3's native USB)
 *
 * USE
 *   Open Serial Monitor @ 115200. Works over native USB throughout, now that
 *   nothing switches the USB peripheral into host mode. Commands:
 *     ?  = help
 *     i  = I2C scan on both buses
 *     o  = OLED test pattern (checkerboard + text + inverse)
 *     l  = LED walk (colour + brightness on all 8 bays)
 *     r  = encoder test (real-time CW/CCW/click reporting for 20 s)
 *     w  = MCP23017 switch walk (CHG_EN + DIS_EN, one bay at a time)
 *     p  = MCP23017 minimal probe (which chip is the output expander)
 *     d  = DS18B20 enrollment (walks Bay 1..8 + Ambient, heat each in turn)
 *     s  = list DS18B20 sensors on the bus (raw addresses + live temps)
 *     v  = verify stored DS18B20 map
 *     c  = clear stored DS18B20 map
 *     a  = run ALL non-interactive tests in sequence (i + o + l)
 *
 *   This list previously omitted w and p and advertised a barcode command;
 *   it is now kept in step with cmdHelp() below.
 */

#include <Wire.h>
#include <OneWire.h>
#include <DallasTemperature.h>
#include <Preferences.h>
#include <Adafruit_NeoPixel.h>
#include <Adafruit_GFX.h>
#include <Adafruit_SSD1306.h>

// ============================================================================
//  PINS  --  keep in sync with pin_map_ESP32S3.md
// ============================================================================
static const uint8_t I2C0_SDA = 8,  I2C0_SCL = 9;
static const uint8_t I2C1_SDA = 10, I2C1_SCL = 11;
static const uint8_t OLED_RES_PIN = 38;
static const uint8_t ONE_WIRE_PIN = 7;
static const uint8_t ENC_CLK = 4, ENC_DT = 5, ENC_SW = 6;
static const uint8_t LED_PINS[8] = { 15, 16, 17, 18, 12, 13, 14, 21 };

// ============================================================================
//  Peripherals
// ============================================================================
// SSD1309 panel driven via the SSD1306 library (register-compatible init;
// SSD1306 enables the internal charge pump via 0x8D 0x14, which U8g2's
// SSD1309 init omits on this specific module).
static const uint8_t OLED_ADDR = 0x3C;
Adafruit_SSD1306 oled(128, 64, &Wire1, -1);   // -1 = we handle reset manually
// One NeoPixel object per bay, so each has its own dedicated RMT channel.
// This avoids any pin-retargeting quirks that may leave the RMT peripheral
// in a partial state where only the first byte transmits cleanly.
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
OneWire            oneWire(ONE_WIRE_PIN);
DallasTemperature  ds(&oneWire);
Preferences        prefs;

// ============================================================================
//  I2C SCAN
// ============================================================================
static const char* addrHint0(uint8_t a) {
    if (a >= 0x68 && a <= 0x6B) return "MCP3428";
    return "";
}
static const char* addrHint1(uint8_t a) {
    if (a == 0x20 || a == 0x21) return "MCP23017";
    if (a == 0x3C)              return "SSD1309 OLED";
    return "";
}
static void scanBus(TwoWire& bus, const char* name,
                    const char* (*hint)(uint8_t)) {
    Serial.printf("\n[i2c] %s scan:\n", name);
    uint8_t count = 0;
    for (uint8_t a = 1; a < 127; a++) {
        bus.beginTransmission(a);
        if (bus.endTransmission() == 0) {
            Serial.printf("  0x%02X  %s\n", a, hint(a));
            count++;
        }
    }
    Serial.printf("[i2c] %s: %u device(s) found.\n", name, count);
}
static void cmdI2CScan() {
    scanBus(Wire,  "Wire (I2C0)",  addrHint0);
    scanBus(Wire1, "Wire1 (I2C1)", addrHint1);
    Serial.println("\n[i2c] expected on I2C0: 0x68, 0x69, 0x6A, 0x6B");
    Serial.println("[i2c] expected on I2C1: 0x20, 0x21, 0x3C");
    Serial.println("[i2c] anything missing = check strap resistors + solder joints on that IC.");
}

// ============================================================================
//  OLED TEST PATTERN
//  Uses Adafruit_SSD1306 on Wire1. Init is lazy so we don't clobber Wire1
//  before the I2C scan has a chance to run cleanly.
// ============================================================================
static bool oledReady = false;
static void ensureOLEDInit() {
    if (oledReady) return;
    // Reset pulse before init.
    pinMode(OLED_RES_PIN, OUTPUT);
    digitalWrite(OLED_RES_PIN, HIGH);   delay(1);
    digitalWrite(OLED_RES_PIN, LOW);    delay(20);
    digitalWrite(OLED_RES_PIN, HIGH);   delay(50);
    if (!oled.begin(SSD1306_SWITCHCAPVCC, OLED_ADDR)) {
        Serial.println("[oled] begin() FAILED -- not initializing further.");
        return;
    }
    oled.setTextColor(SSD1306_WHITE);
    oledReady = true;
}
static void cmdOLED() {
    ensureOLEDInit();
    if (!oledReady) return;

    Serial.println("[oled] pattern 1: checkerboard");
    oled.clearDisplay();
    for (int16_t y = 0; y < 64; y += 4)
        for (int16_t x = 0; x < 128; x += 4)
            if (((x + y) / 4) & 1) oled.fillRect(x, y, 4, 4, SSD1306_WHITE);
    oled.display();
    delay(1500);

    Serial.println("[oled] pattern 2: text");
    oled.clearDisplay();
    oled.setTextSize(1);
    oled.setCursor(0, 0);   oled.println(F("Battery Lab"));
    oled.setCursor(0, 12);  oled.println(F("Board bring-up OK"));
    oled.setCursor(0, 24);  oled.println(F("SSD1309 128x64"));
    oled.setCursor(0, 36);  oled.println(F("I2C1 @ 0x3C"));
    oled.drawRect(0, 0, 128, 64, SSD1306_WHITE);
    oled.display();
    delay(2000);

    Serial.println("[oled] pattern 3: inverse (full-white flash)");
    oled.clearDisplay();
    oled.fillRect(0, 0, 128, 64, SSD1306_WHITE);
    oled.display();
    delay(800);

    oled.clearDisplay();
    oled.display();
    Serial.println("[oled] done. Screen cleared.");
}

// ============================================================================
//  SK6812 LED WALK
// ============================================================================
static bool stripsInit = false;
static void initStripsIfNeeded() {
    if (stripsInit) return;
    for (uint8_t i = 0; i < 8; i++) strips[i].begin();
    stripsInit = true;
}
static void writePixel(uint8_t bay, uint8_t r, uint8_t g, uint8_t b, uint8_t w) {
    initStripsIfNeeded();
    strips[bay].setPixelColor(0, strips[bay].Color(r, g, b, w));
    strips[bay].show();
    delayMicroseconds(80);   // WS/SK latch
}
static void cmdLEDs() {
    Serial.println("[leds] walking each bay through R -> G -> B -> W -> off");
    Serial.println("[leds] watch that each bay's LED responds in order 1..8");
    const uint8_t brightness = 32;   // dim -- don't cook eyes at close range
    for (uint8_t bay = 0; bay < 8; bay++) {
        Serial.printf("  bay %u  RED\n",   bay + 1); writePixel(bay, brightness, 0, 0, 0); delay(400);
        Serial.printf("  bay %u  GREEN\n", bay + 1); writePixel(bay, 0, brightness, 0, 0); delay(400);
        Serial.printf("  bay %u  BLUE\n",  bay + 1); writePixel(bay, 0, 0, brightness, 0); delay(400);
        Serial.printf("  bay %u  WHITE\n", bay + 1); writePixel(bay, 0, 0, 0, brightness); delay(400);
        writePixel(bay, 0, 0, 0, 0);
        delay(150);
    }
    Serial.println("[leds] brightness ramp on all bays simultaneously (white)");
    for (int b = 0; b <= 60; b += 4) {
        for (uint8_t bay = 0; bay < 8; bay++) writePixel(bay, 0, 0, 0, b);
        delay(40);
    }
    for (int b = 60; b >= 0; b -= 4) {
        for (uint8_t bay = 0; bay < 8; bay++) writePixel(bay, 0, 0, 0, b);
        delay(40);
    }
    Serial.println("[leds] done. All off.");
}

// ============================================================================
//  ENCODER TEST
//  Full-quadrature LUT decoder: sums +/-1 for every state transition (four
//  transitions per detent = +/-4 accum), then emits one CW/CCW event per
//  detent by dividing by 4. Works for both 1-detent-per-cycle and
//  1-detent-per-half-cycle EC11 variants.
// ============================================================================
static void cmdEncoder() {
    ensureOLEDInit();
    pinMode(ENC_CLK, INPUT_PULLUP);
    pinMode(ENC_DT,  INPUT_PULLUP);
    pinMode(ENC_SW,  INPUT_PULLUP);

    Serial.println("[enc] 20 s window -- turn the encoder + press the button.");
    Serial.println("[enc] expect: CW / CCW lines per detent, CLICK on press.");
    if (oledReady) {
        oled.clearDisplay();
        oled.setTextSize(1);
        oled.setCursor(0, 0);   oled.println(F("Encoder test"));
        oled.setCursor(0, 12);  oled.println(F("turn + click"));
        oled.display();
    }

    static const int8_t LUT[16] = {0,-1,1,0, 1,0,0,-1, -1,0,0,1, 0,1,-1,0};
    int32_t count  = 0;
    int8_t  accum  = 0;
    uint8_t prevAB = (digitalRead(ENC_CLK) << 1) | digitalRead(ENC_DT);
    bool    lastSW = digitalRead(ENC_SW);
    uint32_t t0 = millis();
    uint32_t lastDraw = 0;
    while (millis() - t0 < 20000) {
        uint8_t ab = (digitalRead(ENC_CLK) << 1) | digitalRead(ENC_DT);
        accum += LUT[((prevAB << 2) | ab) & 0x0F];
        prevAB = ab;
        if (accum >= 2) { count--; accum = 0; Serial.println("CCW"); }
        else if (accum <= -2) { count++; accum = 0; Serial.println("CW"); }

        bool sw = digitalRead(ENC_SW);
        if (sw == 0 && lastSW == 1) { Serial.println("CLICK"); }
        lastSW = sw;

        if (oledReady && millis() - lastDraw > 200) {
            lastDraw = millis();
            oled.clearDisplay();
            oled.setCursor(0, 0);   oled.println(F("Encoder test"));
            char line[32];
            snprintf(line, sizeof(line), "count = %ld", (long)count);
            oled.setCursor(0, 18);  oled.println(line);
            snprintf(line, sizeof(line), "SW = %s", sw ? "up" : "DOWN");
            oled.setCursor(0, 34);  oled.println(line);
            snprintf(line, sizeof(line), "%lu s left", (20000 - (millis() - t0)) / 1000);
            oled.setCursor(0, 50);  oled.println(line);
            oled.display();
        }
        delay(2);
    }
    Serial.printf("[enc] done. Final count = %ld\n", (long)count);
    if (oledReady) {
        oled.clearDisplay();
        oled.display();
    }
}

// ============================================================================
//  MCP23017 OUTPUT SWITCH CHECK  (charge + discharge enables, sequential)
//  ---------------------------------------------------------------------------
//  Blips each CHG_EN and DIS_EN line for a moment, one bay at a time.
//  For CHG_EN: watch each TP4056 module's on-board CHARGE LED light up while
//  its bay is active, and confirm the CHRG line reads back "charging" (only
//  meaningful when a supply feeds the TP4056; with no cell inserted, CHRG
//  will normally stay 0 which is fine -- the walk still exercises the switch).
//  For DIS_EN: meter each IRLR7843 Q10 drain -- with the load resistor across
//  drain-to-GND, the drain node goes low when DIS_EN is asserted.
//
//  Addresses (verified empirically -- U40 GPA0 goes to U18 pin 3):
//    MCP0 @ 0x20 -- U40, GPA = CHG_EN[0..7], GPB = DIS_EN[0..7]
//    MCP1 @ 0x21 -- U41, GPA = CHRG[0..7] inputs, GPB0..2 = mux select
// ============================================================================
static const uint8_t MCP_ADDR_OUTPUTS = 0x20;    // U40 (verified: GPA0 -> U18 pin 3)
static const uint8_t MCP_ADDR_INPUTS  = 0x21;    // U41 (CHRG inputs, mux select)
static const uint8_t MCP_IODIRA_REG = 0x00, MCP_IODIRB_REG = 0x01;
static const uint8_t MCP_GPPUA_REG  = 0x0C, MCP_IPOLA_REG  = 0x02;
static const uint8_t MCP_GPIOA_REG  = 0x12, MCP_GPIOB_REG  = 0x13;

static bool mcpW(uint8_t addr, uint8_t reg, uint8_t val) {
    Wire1.beginTransmission(addr);
    Wire1.write(reg); Wire1.write(val);
    return Wire1.endTransmission() == 0;
}
static bool mcpR(uint8_t addr, uint8_t reg, uint8_t &val) {
    Wire1.beginTransmission(addr);
    Wire1.write(reg);
    if (Wire1.endTransmission(false) != 0) return false;
    if (Wire1.requestFrom((int)addr, 1) != 1) return false;
    val = Wire1.read();
    return true;
}

static const uint8_t MCP_IOCON_SEQ  = 0x0A;    // sequential-mode IOCON address (BANK=0)
static const uint8_t MCP_IOCON_BANK = 0x05;    // banked-mode IOCON address (BANK=1)
static const uint8_t MCP_OLATA_REG  = 0x14;
static const uint8_t MCP_OLATB_REG  = 0x15;

static void mcpBringUp() {
    // Force both possible IOCON addresses to 0 first. If the chip is in
    // banked mode from a prior configuration, this writes IOCON at 0x05 and
    // clears BANK back to 0. If it's already in sequential mode, both writes
    // just clear IOCON to 0. Either way, subsequent register addressing works.
    mcpW(MCP_ADDR_OUTPUTS, MCP_IOCON_BANK, 0x00);
    mcpW(MCP_ADDR_OUTPUTS, MCP_IOCON_SEQ,  0x00);
    mcpW(MCP_ADDR_INPUTS,  MCP_IOCON_BANK, 0x00);
    mcpW(MCP_ADDR_INPUTS,  MCP_IOCON_SEQ,  0x00);

    // MCP0 (outputs): both ports as outputs, everything off. Write both the
    // OLAT and GPIO registers -- OLAT is the actual output latch; GPIO writes
    // update OLAT under the hood but writing OLAT directly is defensive.
    mcpW(MCP_ADDR_OUTPUTS, MCP_OLATA_REG,  0x00);
    mcpW(MCP_ADDR_OUTPUTS, MCP_OLATB_REG,  0x00);
    mcpW(MCP_ADDR_OUTPUTS, MCP_IODIRA_REG, 0x00);
    mcpW(MCP_ADDR_OUTPUTS, MCP_IODIRB_REG, 0x00);
    mcpW(MCP_ADDR_OUTPUTS, MCP_GPIOA_REG,  0x00);
    mcpW(MCP_ADDR_OUTPUTS, MCP_GPIOB_REG,  0x00);

    // Read back IOCON + IODIR to confirm configuration
    uint8_t iocon = 0xFF, iodira = 0xFF, iodirb = 0xFF;
    mcpR(MCP_ADDR_OUTPUTS, MCP_IOCON_SEQ,  iocon);
    mcpR(MCP_ADDR_OUTPUTS, MCP_IODIRA_REG, iodira);
    mcpR(MCP_ADDR_OUTPUTS, MCP_IODIRB_REG, iodirb);
    // Label built from the constant actually read, not typed by hand. It used
    // to read MCP_ADDR_OUTPUTS (0x20) while printing "MCP@0x21" -- a mislabel
    // in exactly the place the 0x20/0x21 question was being investigated.
    Serial.printf("[sw] MCP@0x%02X IOCON=0x%02X IODIRA=0x%02X IODIRB=0x%02X (want 0x00/0x00/0x00)\n",
                  MCP_ADDR_OUTPUTS, iocon, iodira, iodirb);

    // MCP1 (CHRG inputs on GPA): input, pull-up, inverted so 1 = charging.
    mcpW(MCP_ADDR_INPUTS,  MCP_IODIRA_REG, 0xFF);
    mcpW(MCP_ADDR_INPUTS,  MCP_GPPUA_REG,  0xFF);
    mcpW(MCP_ADDR_INPUTS,  MCP_IPOLA_REG,  0xFF);
}

static void probeChip(uint8_t addr) {
    Serial.printf("\n[probe] === testing chip at 0x%02X ===\n", addr);
    mcpW(addr, 0x05, 0x00);   // if in banked mode, this is IOCON
    mcpW(addr, 0x0A, 0x00);   // if in sequential mode, this is IOCON
    delay(50);

    uint8_t iocon = 0xFF, iodira = 0xFF, gpioa = 0xFF, olata = 0xFF;
    mcpR(addr, 0x0A, iocon);
    mcpR(addr, 0x00, iodira);
    mcpR(addr, 0x12, gpioa);
    mcpR(addr, 0x14, olata);
    Serial.printf("[probe] before: IOCON=0x%02X IODIRA=0x%02X GPIOA=0x%02X OLATA=0x%02X\n",
                  iocon, iodira, gpioa, olata);

    Serial.println("[probe] setting IODIRA=0 (outputs)");
    mcpW(addr, 0x00, 0x00);
    delay(50);

    Serial.println("[probe] setting OLATA=0x01 (GPA0 HIGH) -- meter GPA0 of BOTH chips");
    mcpW(addr, 0x14, 0x01);
    delay(3000);

    Serial.println("[probe] setting OLATA=0x00 (LOW)");
    mcpW(addr, 0x14, 0x00);
    delay(1000);
}

static void cmdMcpProbe() {
    probeChip(0x20);
    probeChip(0x21);
    Serial.println("\n[probe] done -- whichever chip's GPA0 toggled 3.3V is the OUTPUT chip.");
    Serial.println("[probe] if 0x20 toggled, our address mapping is BACKWARDS in the sketch.");
}

static void cmdSwitches() {
    Serial.println("[sw] initializing MCP23017 outputs (all off)...");
    mcpBringUp();
    delay(200);

    Serial.println("[sw] CHG_EN walk -- each TP4056's charge LED should light in turn.");
    Serial.println("[sw]   (also reads back CHRG; with no cell inserted, CHRG will stay 0)");
    Serial.println("[sw]   watching for TP4056 LED persistence -- if all LEDs stay on");
    Serial.println("[sw]   after their bay's window, that's TP4056 latch behavior (open BAT+)");
    for (uint8_t bay = 0; bay < 8; bay++) {
        uint8_t mask = 1u << bay;
        mcpW(MCP_ADDR_OUTPUTS, MCP_GPIOA_REG, mask);       // only this bay's CHG_EN on
        Serial.printf("  bay %u  wrote GPIOA=0x%02X   ", bay + 1, mask);
        // Read back GPIOA to confirm the write took effect on the output register
        uint8_t gpioA = 0;
        mcpR(MCP_ADDR_OUTPUTS, MCP_GPIOA_REG, gpioA);
        Serial.printf("readback GPIOA=0x%02X %s\n",
                      gpioA, (gpioA == mask) ? "OK" : "*** MISMATCH ***");
        delay(1000);
        uint8_t chrg = 0;
        mcpR(MCP_ADDR_INPUTS, MCP_GPIOA_REG, chrg);
        Serial.printf("    CHRG readback = 0x%02X\n", chrg);
        mcpW(MCP_ADDR_OUTPUTS, MCP_GPIOA_REG, 0x00);       // all off
        mcpR(MCP_ADDR_OUTPUTS, MCP_GPIOA_REG, gpioA);
        Serial.printf("    cleared GPIOA=0x00, readback=0x%02X %s\n",
                      gpioA, (gpioA == 0) ? "OK" : "*** NOT CLEARED ***");
        delay(2000);
    }

    Serial.println("[sw] DIS_EN walk -- IRLR7843 gates fire; meter each Q10 drain going low.");
    for (uint8_t bay = 0; bay < 8; bay++) {
        uint8_t mask = 1u << bay;
        mcpW(MCP_ADDR_OUTPUTS, MCP_GPIOB_REG, mask);
        Serial.printf("  bay %u DIS_EN ON\n", bay + 1);
        delay(400);
        mcpW(MCP_ADDR_OUTPUTS, MCP_GPIOB_REG, 0x00);
        delay(200);
    }

    Serial.println("[sw] done. All outputs OFF.");
    mcpW(MCP_ADDR_OUTPUTS, MCP_GPIOA_REG, 0x00);
    mcpW(MCP_ADDR_OUTPUTS, MCP_GPIOB_REG, 0x00);
}

// ============================================================================
//  DS18B20 ENROLLMENT  --  folded in verbatim from ds18b20_enroll.ino
//  (behaviour unchanged; just wrapped for the command dispatcher below)
// ============================================================================
static const uint8_t  N_BAYS       = 8;
static const uint8_t  N_EXPECTED   = N_BAYS + 1;
static const uint8_t  DS_RESOLUTION = 11;
static const float    RISE_LOCK_C   = 4.0f;
static const float    RISE_MARGIN_C = 2.0f;
static const uint8_t  STABLE_READS  = 3;
static const uint32_t POLL_MS       = 500;
static const char*    NVS_NS = "batterylab_ds";

static const uint8_t MAX_SENSORS = 16;
DeviceAddress romList[MAX_SENSORS];
uint8_t       nFound = 0;
bool          assigned[MAX_SENSORS];
DeviceAddress bayRom[N_BAYS];
DeviceAddress ambientRom;
bool          gAbort = false;

static void printRom(const uint8_t* a) {
    for (uint8_t i = 0; i < 8; i++) { if (a[i] < 16) Serial.print('0'); Serial.print(a[i], HEX); if (i < 7) Serial.print(':'); }
}
static void scanOneWire() {
    nFound = 0;
    oneWire.reset_search();
    DeviceAddress a;
    while (oneWire.search(a) && nFound < MAX_SENSORS) {
        if (a[0] == 0x28 && OneWire::crc8(a, 7) == a[7]) {
            memcpy(romList[nFound], a, 8);
            nFound++;
        }
    }
    ds.setResolution(DS_RESOLUTION);
}
static void readAllDS(float* out) {
    ds.requestTemperatures();
    for (uint8_t i = 0; i < nFound; i++) out[i] = ds.getTempC(romList[i]);
}
static void cmdListDS() {
    scanOneWire();
    Serial.printf("\n[ds] %u DS18B20 found (expected %u)\n", nFound, N_EXPECTED);
    if (nFound != N_EXPECTED)
        Serial.println("[ds] WARNING: count != expected -- check wiring / pull-up before enrolling.");
    float t[MAX_SENSORS]; readAllDS(t);
    for (uint8_t i = 0; i < nFound; i++) {
        Serial.printf("  [%u] ", i); printRom(romList[i]); Serial.printf("   %.2f C\n", t[i]);
    }
}
static bool enrollTarget(const char* label, uint8_t* outRom) {
    float base[MAX_SENSORS], t[MAX_SENSORS];
    readAllDS(base);
    Serial.printf("\n>> Heat the %s sensor now -- warm it ~%.0f C above room (a fingertip on the probe does it).\n",
                  label, RISE_LOCK_C);
    Serial.println("   [s]=skip this one   [a]=abort enrollment");
    int lastBest = -1;  uint8_t stable = 0;  uint32_t lastNudge = millis();
    for (;;) {
        while (Serial.available()) {
            char c = Serial.read();
            if (c == 's') { Serial.printf("   [skip] %s left unmapped\n", label); return false; }
            if (c == 'a') { gAbort = true; Serial.println("   [abort]"); return false; }
        }
        readAllDS(t);
        int best = -1;  float bestRise = -1e9f, second = -1e9f;
        for (uint8_t i = 0; i < nFound; i++) {
            if (assigned[i]) continue;
            float rise = t[i] - base[i];
            if      (rise > bestRise) { second = bestRise; bestRise = rise; best = i; }
            else if (rise > second)   { second = rise; }
        }
        if (best >= 0 && bestRise >= RISE_LOCK_C && (bestRise - second) >= RISE_MARGIN_C) {
            if (best == lastBest) stable++; else { lastBest = best; stable = 1; }
            if (stable >= STABLE_READS) {
                memcpy(outRom, romList[best], 8);
                assigned[best] = true;
                Serial.printf("   [locked] %s -> ", label); printRom(outRom);
                Serial.printf("   (rise %.1f C, lead %.1f C)\n", bestRise, bestRise - second);
                return true;
            }
        } else { lastBest = -1; stable = 0; }
        if (millis() - lastNudge > 8000) {
            lastNudge = millis();
            Serial.printf("   ...waiting for a clear rise on %s (best so far %.1f C -- heat it more/closer)\n",
                          label, bestRise < -1e8f ? 0.0f : bestRise);
        }
        delay(POLL_MS);
    }
}
static void printMap() {
    Serial.println("\n===== DS18B20 bay map =====");
    for (uint8_t n = 0; n < N_BAYS; n++) { Serial.printf("Bay %u  : ", n + 1); printRom(bayRom[n]); Serial.println(); }
    Serial.print("Ambient: "); printRom(ambientRom); Serial.println();
    Serial.println("\n// --- hardcode form (paste into main firmware if you prefer) ---");
    Serial.println("static const uint8_t DS_BAY_ROM[8][8] = {");
    for (uint8_t n = 0; n < N_BAYS; n++) {
        Serial.print("  {");
        for (uint8_t i = 0; i < 8; i++) { Serial.printf("0x%02X", bayRom[n][i]); if (i < 7) Serial.print(","); }
        Serial.printf("}%s   // Bay %u\n", n < N_BAYS - 1 ? "," : " ", n + 1);
    }
    Serial.println("};");
    Serial.print("static const uint8_t DS_AMBIENT_ROM[8] = {");
    for (uint8_t i = 0; i < 8; i++) { Serial.printf("0x%02X", ambientRom[i]); if (i < 7) Serial.print(","); }
    Serial.println("};");
}
static void storeMap() {
    prefs.begin(NVS_NS, false);
    prefs.putUChar("valid", 1);
    prefs.putUChar("count", N_BAYS);
    char k[6];
    for (uint8_t n = 0; n < N_BAYS; n++) { snprintf(k, sizeof(k), "rom%u", n); prefs.putBytes(k, bayRom[n], 8); }
    prefs.putBytes("romamb", ambientRom, 8);
    prefs.end();
    Serial.println("[nvs] map written to \"batterylab_ds\" -- main firmware will pick it up at boot.");
}
static void cmdEnrollDS() {
    scanOneWire();
    Serial.printf("\n[ds] %u sensors on the bus (expected %u).\n", nFound, N_EXPECTED);
    if (nFound < N_EXPECTED) {
        Serial.println("[ds] Fewer than expected -- you can still enroll what's present.");
    }
    for (uint8_t i = 0; i < MAX_SENSORS; i++) assigned[i] = false;
    gAbort = false;
    bool baysDone[N_BAYS] = {false};
    char label[12];
    for (uint8_t n = 0; n < N_BAYS && !gAbort; n++) {
        snprintf(label, sizeof(label), "Bay %u", n + 1);
        baysDone[n] = enrollTarget(label, bayRom[n]);
    }
    bool ambDone = false;
    if (!gAbort) ambDone = enrollTarget("Ambient", ambientRom);
    if (gAbort) { Serial.println("\n[ds] aborted -- nothing written."); return; }
    bool allBays = true;
    for (uint8_t n = 0; n < N_BAYS; n++) allBays &= baysDone[n];
    if (allBays && ambDone) { printMap(); storeMap(); Serial.println("\n[ds] complete."); }
    else                    { printMap(); Serial.println("\n[ds] some skipped -- map NOT written."); }
}
static void cmdVerifyDS() {
    prefs.begin(NVS_NS, true);
    if (prefs.getUChar("valid", 0) != 1) { prefs.end(); Serial.println("[ds] no stored map."); return; }
    char k[6];
    for (uint8_t n = 0; n < N_BAYS; n++) { snprintf(k, sizeof(k), "rom%u", n); prefs.getBytes(k, bayRom[n], 8); }
    prefs.getBytes("romamb", ambientRom, 8);
    prefs.end();
    scanOneWire();
    float t[MAX_SENSORS]; readAllDS(t);
    Serial.println("\n[ds] stored bay -> live temperature:");
    auto tempOf = [&](const uint8_t* rom) -> float {
        for (uint8_t i = 0; i < nFound; i++) if (memcmp(rom, romList[i], 8) == 0) return t[i];
        return NAN;
    };
    for (uint8_t n = 0; n < N_BAYS; n++) {
        float tv = tempOf(bayRom[n]);
        Serial.printf("  Bay %u  : ", n + 1); printRom(bayRom[n]);
        if (isnan(tv)) Serial.println("   *** NOT ON BUS ***"); else Serial.printf("   %.2f C\n", tv);
    }
    float av = tempOf(ambientRom);
    Serial.print("  Ambient: "); printRom(ambientRom);
    if (isnan(av)) Serial.println("   *** NOT ON BUS ***"); else Serial.printf("   %.2f C\n", av);
}
static void cmdClearDS() {
    prefs.begin(NVS_NS, false); prefs.clear(); prefs.end();
    Serial.println("[nvs] stored DS18B20 map cleared.");
}

// ============================================================================
//  ALL (non-interactive) -- one-button smoke test for a quick pass/fail
// ============================================================================
static void cmdAll() {
    Serial.println("\n========================================");
    Serial.println("  running non-interactive tests in order");
    Serial.println("========================================");
    cmdI2CScan();
    delay(500);
    cmdOLED();
    delay(500);
    cmdLEDs();
    Serial.println("\n[all] done. Now try interactive ones: 'r' encoder, 'd' DS enroll.");
}

// ============================================================================
//  HELP
// ============================================================================
static void cmdHelp() {
    Serial.println();
    Serial.println("Commands:");
    Serial.println("  ?  = help");
    Serial.println("  i  = I2C scan (both buses)");
    Serial.println("  o  = OLED test pattern");
    Serial.println("  l  = SK6812 LED walk (8 bays)");
    Serial.println("  r  = encoder test (20 s)");
    Serial.println("  w  = MCP23017 switch walk (CHG_EN + DIS_EN sequential)");
    Serial.println("  p  = MCP23017 minimal probe (isolate stuck-output diagnosis)");
    Serial.println("  d  = DS18B20 enrollment (interactive)");
    Serial.println("  s  = list DS18B20 sensors + live temps");
    Serial.println("  v  = verify stored DS18B20 map");
    Serial.println("  c  = clear stored DS18B20 map");
    Serial.println("  a  = run I2C + OLED + LED tests in sequence");
}

// ============================================================================
//  Arduino entry points
// ============================================================================
void setup() {
    Serial.begin(115200);
    delay(400);
    Serial.println("\n=== Battery Lab bring-up ===");

    // OLED reset: hold low, then release. The init sequence itself runs later,
    // in ensureOLEDInit(), via Adafruit_SSD1306.
    pinMode(OLED_RES_PIN, OUTPUT);
    digitalWrite(OLED_RES_PIN, LOW);   delay(20);
    digitalWrite(OLED_RES_PIN, HIGH);  delay(20);

    // I2C buses -- use setPins() + begin() explicitly. The begin(sda, scl)
    // overload has an edge case on the ESP32 Arduino core where the pin
    // assignment doesn't always take effect, leaving the bus non-functional.
    Wire.setPins(I2C0_SDA, I2C0_SCL);
    Wire.begin();
    Wire.setClock(400000);

    Wire1.setPins(I2C1_SDA, I2C1_SCL);
    Wire1.begin();
    Wire1.setClock(400000);

    // OLED init is deferred to the 'o' command, so an I2C scan can run before
    // anything touches the panel. The original reason was U8g2 reconfiguring
    // Wire (not Wire1) with pins 11/10 and wrecking both buses; this sketch no
    // longer uses U8g2, but the deferral is kept because Adafruit_SSD1306's
    // begin() also calls wire->begin() by default, and re-running it after the
    // explicit setPins()+begin() above is a risk with no upside here.

    // OneWire
    ds.begin();
    ds.setWaitForConversion(true);

    Serial.println("[note] OLED not initialized in setup -- run 'o' to test it.");
    cmdHelp();
}

void loop() {
    if (!Serial.available()) return;
    char c = Serial.read();
    switch (c) {
        case '?':          cmdHelp();       break;
        case 'i': case 'I': cmdI2CScan();   break;
        case 'o': case 'O': cmdOLED();      break;
        case 'l': case 'L': cmdLEDs();      break;
        case 'r': case 'R': cmdEncoder();   break;
        case 'w': case 'W': cmdSwitches();  break;
        case 'p': case 'P': cmdMcpProbe();  break;
        case 'd': case 'D': cmdEnrollDS();  break;
        case 's': case 'S': cmdListDS();    break;
        case 'v': case 'V': cmdVerifyDS();  break;
        case 'c': case 'C': cmdClearDS();   break;
        case 'a': case 'A': cmdAll();       break;
        default: break;    // ignore stray CR/LF/whitespace
    }
}
