/*
 * battery_analyzer.ino
 * 8-Cell Li-Ion Battery Analyzer / Cycler — Arduino IDE entry point
 * ================================================================
 * This is a MULTI-FILE sketch. The implementation lives in the
 * battery_analyzer_*.cpp files in this same folder, and setup() / loop() are
 * defined in battery_analyzer_scheduler.cpp. This .ino exists only to mark the
 * folder as an Arduino sketch — the IDE automatically compiles every .cpp and
 * .h file sitting next to it, so nothing here needs to call into them.
 *
 * ----------------------------------------------------------------------------
 * FOLDER LAYOUT (required by the Arduino IDE)
 * ----------------------------------------------------------------------------
 * The sketch folder name MUST match this file. Put ALL of these in one folder
 * named  battery_analyzer/  :
 *
 *   battery_analyzer/
 *     battery_analyzer.ino                <- this file
 *     battery_analyzer.h                  <- site config; read this first
 *     battery_analyzer_firmware_core.cpp  <- MCP3428 sense, MCP23017 I/O, DCIR
 *     battery_analyzer_charge.cpp         <- TP4056 charge control + CHRG poll
 *     battery_analyzer_scheduler.cpp      <- state machine; setup() and loop()
 *     battery_analyzer_display.cpp        <- SSD1309 OLED UI + encoder
 *     battery_analyzer_leds.cpp           <- SK6812 per-bay status LEDs
 *     battery_analyzer_ds18b20.cpp        <- per-bay + ambient temperature
 *     battery_analyzer_calibration.cpp    <- current/temp/holder/charge cal
 *     battery_analyzer_telemetry.cpp      <- WiFi + dashboard push, dash host
 *     battery_analyzer_barcode.cpp        <- USB HID scanner host
 *     battery_analyzer_nvs.cpp            <- reboot-safe cell state persistence
 *     battery_analyzer_results.cpp        <- STANDALONE result history in NVS
 *     battery_analyzer_console.cpp        <- remote TCP console + debug flags
 *     battery_analyzer_ota.cpp            <- HTTP firmware update page
 *     battery_analyzer_sim.cpp            <- stand-ins used when SIM_MODE = 1
 *
 * Do NOT put the PHP/SQL/dashboard files in this folder — the IDE only needs
 * the .ino / .cpp / .h above.
 *
 * Do NOT put the standalone bring-up sketch (battlab_bringup) in this folder
 * either. It is a separate sketch with its own setup()/loop(); adding it here is
 * a duplicate-symbol build failure. Keep it in its own sketch folder and flash
 * it independently.
 *
 * ----------------------------------------------------------------------------
 * BUILD MODES  —  both come from this one source tree
 * ----------------------------------------------------------------------------
 * Two flags at the top of battery_analyzer.h decide what gets built. There is
 * no forked project: a fix to the state machine, the sense path or the thermal
 * interlocks lands in every build at once.
 *
 *   SIM_MODE    0 = real board, 1 = run on a bare devkit against a simulated
 *               cell model (battery_analyzer_sim.cpp). For exercising the state
 *               machine and the dashboard round-trip with no hardware.
 *
 *   STANDALONE  0 = full build: barcode scanner, dashboard telemetry, MariaDB
 *                   history, PHP module view, Docker stack behind it.
 *               1 = bench instrument: no dashboard, no database, no Docker.
 *                   Cell parameters come from the STANDALONE_* profile in the
 *                   header (one profile for all eight bays). Results persist to
 *                   NVS and are read back with the console's `res` command.
 *                   The firmware serves its own UI: /bays (live status plus
 *                   per-bay controls), /results (stored history, CSV
 *                   download), /log (console in a browser), /temps (DS18B20
 *                   bay map), /status (plain text, for scripting) and
 *                   / (OTA update).
 *
 * The two are mutually exclusive and the header enforces it with an #error:
 * SIM_MODE exists to exercise the dashboard round-trip, which STANDALONE
 * removes.
 *
 * STANDALONE keeps WiFi, so the remote console (port 2323), the OTA update page
 * and the built-in module view all still work. What it drops is the 5 s POST to
 * update_unit_data.php, the barcode lookup and the calibration transport.
 *
 * One practical consequence worth knowing: STANDALONE does not call
 * barcodeInit(), so EspUsbHost never switches the USB peripheral into Host
 * mode, so the USB CDC serial port stays alive. A standalone build has a
 * working console over USB and does not need the UART0 header.
 *
 * Calibration still works standalone, but the reference value the routines
 * consume (known cell IR, known current, known ambient temperature) comes from
 * the console's `ref` command instead of the dashboard's CalibrationReference
 * field. Set `ref` immediately before starting the routine that uses it.
 *
 * ----------------------------------------------------------------------------
 * BOARD (Tools menu)  —  module is ESP32-S3-WROOM-1U-N16R8
 * ----------------------------------------------------------------------------
 *   Board:              "ESP32S3 Dev Module"
 *                       Verified building on Arduino-ESP32 core 4.0.0 (and
 *                       earlier on 3.3.11). 4.x is a MAJOR version bump from
 *                       the 3.x this was originally written against; it builds
 *                       clean, but if a future core release breaks something,
 *                       that version jump is the first place to look.
 *   Flash Size:         16MB (128Mb)           (the -N16 = 16 MB flash)
 *   PSRAM:              "OPI PSRAM"            (the -R8 = 8 MB octal PSRAM)
 *                       REQUIRED. Any other setting RTCWDT-boot-loops before
 *                       setup() runs, with no serial output to explain why.
 *   Partition Scheme:   "Minimal SPIFFS (1.9MB APP with OTA/190KB SPIFFS)"
 *                       or any other scheme with TWO app slots — the HTTP
 *                       updater needs somewhere to write the incoming image.
 *                       Measured on core 4.0.0, 1,966,080-byte slots. This is a
 *                       point-in-time figure -- re-measure after adding code:
 *
 *                         STANDALONE=1   1,246,276 B  63%   ~703 KB free
 *                         STANDALONE=0   1,486,660 B  75%   ~469 KB free
 *
 *                       RAM at startup: 94,812 B (28%) standalone,
 *                       107,468 B (32%) dashboard.
 *
 *                       The standalone build saves ~235 KB of flash and ~12 KB
 *                       of RAM by dropping EspUsbHost, the HTTPClient dashboard
 *                       transport and the barcode module.
 *
 *                       Watch the dashboard build's percentage: at 75% a slot
 *                       has ~469 KB left, which is comfortable now but is the
 *                       figure to re-check before adding anything large. Both
 *                       slots must hold the image, so the limit is the SLOT
 *                       size, not the 16 MB chip.
 *   USB CDC On Boot:    see the USB note below — this one is not set-and-forget
 *   USB Mode:           "Hardware CDC and JTAG"
 *   Upload Mode / Speed: defaults are fine
 *
 *   Erase All Flash Before Sketch Upload: "Disabled" for normal work. Enabling
 *   it wipes NVS, losing the DS18B20 bay map, all calibration, the debug-flag
 *   mask, the dashboard address, and the saved WiFi credentials.
 *
 * ----------------------------------------------------------------------------
 * THE USB PORT SERVES TWO MASTERS
 * ----------------------------------------------------------------------------
 * EspUsbHost switches the ESP32-S3's USB peripheral from Device to Host mode so
 * it can talk to the barcode scanner. That kills the CDC serial link to the PC.
 * The two cannot coexist, so pick one:
 *
 *   Flashing / USB console:  USB CDC On Boot = Enabled, scanner UNPLUGGED,
 *                            USB-A to the PC. Comment out barcodeInit() in
 *                            scheduler.cpp setup() or the console dies a second
 *                            after boot.
 *   Scanner in use:          USB CDC On Boot = Disabled, scanner in USB-A.
 *                            Console then comes out of UART0 on the WROOM
 *                            header pads 36 (RX=GPIO44) / 37 (TX=GPIO43) via an
 *                            FTDI/CP2102 adapter.
 *
 * Once WiFi is up, the remote TCP console (port 2323) works in either mode and
 * mirrors everything the serial console prints, which mostly sidesteps this.
 *
 * ----------------------------------------------------------------------------
 * LIBRARIES (Tools > Manage Libraries…)
 * ----------------------------------------------------------------------------
 *   Adafruit SSD1306     (by Adafruit)    — the 2.42" SSD1309 OLED
 *   Adafruit GFX Library (by Adafruit)    — dependency of the above
 *   Adafruit NeoPixel    (by Adafruit)    — SK6812 status LEDs
 *   OneWire              (Paul Stoffregen)— DS18B20 bus
 *   DallasTemperature    (Miles Burton)   — DS18B20 driver
 *   EspUsbHost      2.x  (tanakamasayuki) — USB HID barcode scanner host
 *   WiFiManager          (by tzapu)       — first-boot WiFi provisioning portal
 *
 * The panel is an SSD1309 but is driven by the SSD1306 library on purpose: the
 * two are init-compatible, and Adafruit's init sends the charge-pump enable
 * (0x8D 0x14) that the equivalent U8g2 SSD1309 constructor omits. Without it
 * the panel ACKs on I2C and accepts data but never lights. U8g2 is NOT used.
 *
 * Wire, WiFi, HTTPClient, WebServer, Update, Preferences and esp_task_wdt are
 * part of the ESP32 core — no separate install.
 *
 * ----------------------------------------------------------------------------
 * BEFORE YOU BUILD — set your site configuration
 * ----------------------------------------------------------------------------
 * Everything below lives in battery_analyzer.h. The .cpp files no longer carry
 * their own copies; that used to drift.
 *
 *   SIM_MODE            0 = real analyzer board
 *                       1 = bare ESP32-S3 devkit with simulated cells
 *   DASH_HOST_DEFAULT   dashboard host[:port]. FACTORY DEFAULT ONLY — the live
 *                       address is kept in NVS and can be changed later from
 *                       the OTA page or either console (`dash <host:port>`),
 *                       so this only has to be right on a fresh device.
 *   DASH_BASE           directory holding the firmware-facing .php endpoints
 *   USER_HASH           dashboard account hash
 *   CD_UNIT_ID          which unit row this board is
 *   REMOTE_CONSOLE_PASS password for the TCP console on port 2323
 *   OTA_HTTP_USER/PASS  credentials for the update page on port 80
 *   DEBUG_FLAGS_DEFAULT diagnostic categories; also settable at runtime with
 *                       `dbg <mask>` on either console
 *
 * WiFi credentials are NOT set here. On first boot the device opens an OPEN
 * WiFiManager portal AP; join it and enter your network. `w` on either console
 * clears the credentials and reopens the portal.
 *
 * ----------------------------------------------------------------------------
 * FIRST BRING-UP ON NEW HARDWARE
 * ----------------------------------------------------------------------------
 *   1. Flash battlab_bringup first and work through its checks (I2C scan, OLED,
 *      LEDs, encoder, MCP23017 switch walk) before this sketch.
 *      Its 'd' command walks Bay 1..8 + Ambient and enrolls the DS18B20
 *      sensors, writing the bay->ROM map this firmware needs.
 *      IT IS A SEPARATE SKETCH and deliberately lives OUTSIDE this folder — it
 *      has its own setup()/loop(), so dropping it in here would collide with the
 *      scheduler's and break the build. Open and flash it from its own sketch
 *      folder.
 *      NOTE: ds18b20_enroll.ino is RETIRED — it was the template battlab_bringup
 *      grew out of. Do not reference or use it.
 *   2. The bring-up sketch and this one MUST use the same Partition Scheme
 *      ("Minimal SPIFFS (1.9MB APP with OTA/190KB SPIFFS)" is the
 *      project standard; the IDE stores it per sketch folder, not globally)
 *      and Flash Size, or the NVS partition sits at a different offset and the
 *      map written by one is invisible to the other.
 *   3. Run Current Zero calibration with all bays EMPTY once the board is up.
 * ----------------------------------------------------------------------------
 */

#include "battery_analyzer.h"

// Nothing else goes here. setup() and loop() are in
// battery_analyzer_scheduler.cpp; the IDE links them automatically.
