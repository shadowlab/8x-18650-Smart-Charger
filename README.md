# Battery Lab — 8-Bay 18650 Analyzer / Cycler

## Original design and idea by Brett Watt - https://github.com/brettwatty/Arduino-8x-PCB-Smart-Charger-Discharger

An eight-bay lithium-ion cell analyzer built around an ESP32-S3. It charges,
rests, measures internal resistance, discharges into a fixed load to measure
true capacity, recharges, and grades each cell — eight at a time, unattended.

It runs in two modes from **one source tree**:

| | **Standalone** | **Dashboard** |
|---|---|---|
| Needs a server | No | Docker: MariaDB + PHP |
| Cell identity | Compiled-in profile | Barcode scan → database lookup |
| Results | NVS ring, CSV export | Full history, grading, PDF reports |
| UI | Built into the firmware | Web dashboard + Telegram bot |
| Good for | A bench instrument you plug in and use | Tracking a fleet of cells over time |

A single `#define` picks between them. A fix to the state machine, the sense
path or the thermal interlocks lands in both builds at once — there is no fork.

---

## What it measures

- **Capacity (mAh / Wh)** — coulomb-counted through a real discharge into a
  fixed 3.0 Ω load, not estimated from voltage.
- **DCIR (mΩ)** — pulsed DC internal resistance, taken at the one point in the
  cycle where the baseline is a true open-circuit voltage: rested and full.
  Per-holder contact resistance is characterized separately and subtracted, so
  the figure is the cell's, not the fixture's.
- **Round-trip efficiency** — energy out ÷ energy in across a full cycle.
- **Self-discharge** — 24 h open-circuit rest with before/after voltage.
- **Per-cell temperature** — a DS18B20 through each holder, against the cell
  body, plus one ambient reference.

---

## How a cycle runs

```
CHARGE → REST (5 min) → DCIR → CAPACITY DISCHARGE → CLOSING RECHARGE → DONE
```

The rest exists so capacity is measured from a genuinely rested-full state, and
it is where DCIR is taken. Any phase can also be run on its own — capacity test,
DCIR, charge, or holder characterization — per bay, from the UI or the console.

Each bay is independent. Insert and remove cells while other bays are mid-test;
state persists to NVS, so a power cut resumes rather than restarts.

---

## Hardware

| Function | Part |
|---|---|
| MCU | ESP32-S3-WROOM-1U-N16R8 (16 MB flash, 8 MB OPI PSRAM) |
| Sense | 4 × MCP3428 16-bit ΔΣ ADC, ±2.048 V, I²C @ 0x68–0x6B |
| Charge | 8 × TP4056 modules, gated by TPS22918 load switches |
| Discharge | Fixed 3.0 Ω power resistor per bay, switched by IRLR7843 |
| I/O expansion | 2 × MCP23017 — 0x20 outputs (CHG_EN / DIS_EN), 0x21 inputs (CHRG, mux select) |
| Charge current | TP4056 PROG → MCP6004 buffer → CD74HC4051 8:1 mux → ADC |
| Temperature | 9 × DS18B20 on one OneWire bus (8 per-bay + ambient) |
| Display | 2.42" SSD1309 OLED, 128×64 |
| Status | 8 × SK6812 RGBW, one per bay |
| Input | EC11 rotary encoder with push |

The discharge load is **fixed, not programmable** — current is whatever
`V_cell / 3.0 Ω` gives (~1.2 A at 3.7 V) and is measured rather than commanded.
Charge current is set by each TP4056's PROG resistor.

**Pin map:** see [`docs/pin_map_ESP32S3.md`](<docs/pin_map_ESP32S3.md>).

---

## Standalone mode

Set `#define STANDALONE 1` in `battery_analyzer.h`. No server, no database, no
Docker — just the board, mains power, and a browser if you want one.

### Cell parameters

With no database there is nothing to look a barcode up against, so the cell type
is compiled in and applies to all eight bays:

```c
#define STANDALONE_CUTOFF_V   3.00f   // discharge termination
#define STANDALONE_RATED_MAH  2600.0f // datasheet capacity, for grading (0 = off)
#define STANDALONE_CHARGE_V   4.20f   // CV target
```

A bay configures itself the moment a cell is inserted and is ready immediately —
it never waits for a scan. Run a batch of matching cells, change the profile when
you change cell type.

### Built-in web UI

WiFi stays up in standalone mode, and the firmware serves its own pages:

| Route | What it does |
|---|---|
| `/bays` | Live status for all eight bays, 1 s refresh, **with per-bay controls** |
| `/results` | Stored result history as a table, with CSV download |
| `/log` | The console in a browser, with backlog |
| `/temps` | DS18B20 sensor map — which ROM is bound to which bay, with live readings |
| `/` | OTA firmware update |
| `/status` | Plain text, for scripting a deploy — build mode, uptime, blocking bays |

`/bays` gives each populated bay **Cyc / Cap / DCIR / Chg / Hld / Stop**.
Starting actions confirm first; Stop is deliberately one click.

All pages sit behind HTTP Basic auth. The command endpoint is an **allowlist**,
not a passthrough — notably, the WiFi-reset command is console-only, because
issuing it over the web would strand the unit and kill the page sending it.

### Results

Each completed phase writes a row to a per-bay ring buffer in NVS (8 rows per
bay), holding capacity, DCIR, start/end voltage, peak temperature, energy in and
out, elapsed time and fault code. NVS lives outside the app partition, so results
survive an OTA update. Rows carry a real timestamp once SNTP has synced and
uptime otherwise, with a flag saying which — a row is never ambiguous.

Read them back with `res` on the console, or from `/results`.

### Console

Over USB (standalone keeps the CDC port alive — see below), or over TCP on port
2323:

```
c<n>  capacity test      r<n>  DCIR              g<n>  charge
y<n>  full cycle         s<n>  stop              h<n>  characterize holder
stat  all bays           res   dump results      ref   calibration reference
dbg   debug mask         w     re-provision WiFi
```

### A useful side effect

Standalone never initializes the USB HID host, and `EspUsbHost` is what switches
the ESP32-S3's USB peripheral into Host mode and kills the CDC serial port. So a
standalone build **keeps a working serial console over USB** and does not need
the UART0 header that the dashboard build requires once a scanner is attached.

---

## Dashboard mode

Set `#define STANDALONE 0`. The board POSTs telemetry every 5 s to a PHP
endpoint and reads commands back from the response. See
[`Docker/docker_README.md`](Docker/docker_README.md) for deployment.

What the server adds over standalone:

- **Cell identity and history** — scan a barcode, the firmware fetches that
  cell's parameters, and every cycle is logged against it over its whole life.
- **Grading** — capacity, DCIR, ACIR and self-discharge rolled into A/B/C/Fail
  bands per cell.
- **ACIR entry** — log 1 kHz AC resistance readings from a bench meter and
  correlate DCIR ↔ ACIR across the fleet.
- **PDF cell reports** via mPDF, soft-gated on a recent ACIR reading.
- **Telegram bot** — mirrors the dashboard controls and pushes a notification on
  every cell state change.
- **Fleet views** — packs, sub-packs, cell types, discharge logs, bulk entry.

Stack: MariaDB 11 + PHP 8.3/Apache, three services (`db`, `web`, `bot`), 20
tables, ~100 AJAX endpoints. Single-user mode with an auto-seeded admin account,
so there is no registration step.

---

## Calibration

Four routines, all persisted to NVS:

1. **Current zero** — offset with no load applied.
2. **Current gain** — against a known reference current through the loads.
3. **Temperature offset** — per sensor, against a known ambient.
4. **Holder characterization** — measures each holder's contact + trace
   resistance with a reference cell of known internal resistance, so DCIR
   reports the cell rather than the fixture.

In dashboard mode the reference value comes from the web UI. In standalone it
comes from the console's `ref` command — one value, interpreted as amps, °C or
mΩ by whichever routine runs next. Set it immediately before starting that
routine.

If a holder's characterized offset is larger than the resistance being measured,
the corrected figure clamps at zero and the firmware says so explicitly rather
than silently reporting 0 mΩ. A bay reading 0 mΩ with a `CLAMPED TO ZERO` line
in the log means the holder needs re-characterizing, not that the cell is
perfect.

---

## Safety

Lithium-ion cells are being charged and discharged unattended. The interlocks:

- **Absolute temperature ceilings** — 45 °C charging, 55 °C discharging. Charging
  is held tighter because it is the more damaging direction.
- **Abnormal rise detection** — a cell rising wildly out of proportion to its
  workload is faulted even below the ceiling. This is a *fault signature*
  detector, not the safety limit; the absolute ceiling is.
- **Charge timeout** — 6 h stuck-charge guard behind the TP4056's own timer.
- **Open-circuit detection** — load applied, voltage present, no current means a
  dead cell or bad contact, and the test stops.
- **Cutoff clamped** to 2.7–3.6 V; a profile outside that range is refused at
  entry with a loud message, not silently accepted.
- **OTA refuses to flash** while any bay is charging or discharging, and names
  which bays are busy.
- Faults, grades and thermal events **always print**, regardless of debug flags.

Fault codes: over-temperature, abnormal temp rise, not holding charge, charger
fault, low capacity, high resistance, open circuit.

**This is a hobby project, not a certified instrument. Build and run it at your
own risk, and do not leave cells cycling unattended without appropriate fire
precautions.**

---

## Building

Arduino IDE, with the ESP32 core (verified on 4.0.0; earlier on 3.3.11).

**Libraries:** Adafruit SSD1306, Adafruit GFX, Adafruit NeoPixel, OneWire,
DallasTemperature, WiFiManager, EspUsbHost (2.x, dashboard build only).

**Tools menu:**

| Setting | Value |
|---|---|
| Board | ESP32S3 Dev Module |
| Flash Size | 16MB (128Mb) |
| PSRAM | **OPI PSRAM** — required, or it RTCWDT-boot-loops with no serial output |
| Partition Scheme | **Minimal SPIFFS (1.9MB APP with OTA/190KB SPIFFS)** — the project standard. Any two-slot scheme works, but use this one everywhere so NVS stays at one offset |
| USB Mode | Hardware CDC and JTAG |
| Erase All Flash | **Disabled** — erasing wipes the DS18B20 map, calibration and WiFi credentials |

Footprint as measured on core 4.0.0, 1,966,080-byte app slots:

| Build | Flash | RAM |
|---|---|---|
| Standalone | 1,246,276 B (63%) | 94,812 B (28%) |
| Dashboard | 1,486,660 B (75%) | 107,468 B (32%) |

These are a point-in-time measurement, not a guarantee — re-measure after any
change that adds code. The limit is the **slot** size, not the 16 MB chip: both
slots must hold the image for OTA to work.

---

## Repository layout

```
README.md                     this file
LICENSE                       MIT
front.png  rear.png           board renders
ibom.html                     interactive BOM (open in a browser)

docs/
  pin_map_ESP32S3.md          full pin map and net assignments
  BOM_8x 18650 Smart Charger V2.5.csv     EasyEDA BOM export
  BOM_US_cross_reference.xlsx             US sourcing cross-reference

Firmware/
  Main Firmware/battery_analyzer/         the analyzer firmware (one sketch)
    battery_analyzer.ino                    entry point; read its header first
    battery_analyzer.h                      site config - build flags, profile, pins
    *_scheduler.cpp                         state machine, setup(), loop()
    *_firmware_core.cpp                     MCP3428 sense, MCP23017 I/O, DCIR
    *_charge.cpp                            TP4056 control
    *_display.cpp  *_leds.cpp               OLED UI + encoder, SK6812 status
    *_ds18b20.cpp                           temperature + thermal interlocks
    *_calibration.cpp                       current / temp / holder / charge cal
    *_telemetry.cpp                         WiFi, dashboard transport
    *_results.cpp                           standalone result history
    *_console.cpp  *_ota.cpp                TCP console, web UI + OTA
    *_nvs.cpp                               reboot-safe state persistence
    *_barcode.cpp  *_sim.cpp                scanner host, simulated cell model

  Configuration-Testing Sketch/
    battlab_bringup_standalone/             board bring-up smoke tests
      battlab_bringup_standalone.ino
      bringup_README.md

Layout/
  EasyEDA/                    EasyEDA Pro project
  Kicad 10/                   KiCad schematic sheets (1 main + 8 per-cell) and PCB

Docker/
  docker_README.md            deploying and operating the dashboard
  TELEGRAM_BOT.md             the Telegram bot
  docker-compose.yml  env.example  .gitignore
  db/init/                    01_schema.sql (20 tables), 02_seed.sql (reference data)
  web/battery/                the PHP app
```

Each Arduino sketch needs **its own folder matching its `.ino` filename**, which is
why the bring-up sketch sits one level deeper than its parent folder suggests.
Putting it beside the main firmware would be a duplicate-symbol build failure.

Several folder names contain spaces (`Main Firmware`, `Kicad 10`). That is fine
for the IDE, but a Markdown link to anything inside them needs the spaces encoded
(`%20`) or the whole target wrapped in angle brackets.

## Bring-up

`tools/battlab_bringup_standalone/` is a separate sketch to flash when a board
comes back from fab, before the main firmware. Serial Monitor at 115200:

```
i  I²C scan, both buses        o  OLED test pattern
l  SK6812 walk, all 8 bays     r  encoder test
w  MCP23017 switch walk        p  which expander is the output chip
d  DS18B20 enrollment          s/v/c  list / verify / clear the stored map
a  run i + o + l in sequence
```

DS18B20 enrollment is interactive: warm each sensor in turn and the sketch binds
it to that bay, then writes the map to NVS where the main firmware reads it at
boot.

---

## Status

Working: all eight bays charge and discharge, cycle end-to-end, report to both
the built-in UI and the dashboard. Temperature, LEDs, OLED and encoder all
functional. OTA and the remote console are in use.

Known issues are tracked in the issue tracker.

---

## License

[MIT](LICENSE) — for the firmware, the dashboard application code, the SQL
schema and seed data, the documentation and the board design files in this
repository.

### Third-party components

MIT covers this project's own work. Some files in `Docker/web/battery/assets/`
come from elsewhere and keep their own licences — check these before
redistributing:

| Component | Files | Note |
|---|---|---|
| **Klorofil Pro** admin template | `assets/scripts/klorofilpro-common*.js`, `assets/css/main.*`, `assets/css/demo.*`, `assets/css/skins/*`, several `assets/img/*` | **A paid commercial template.** Its licence governs these files, not MIT, and it generally does not permit redistribution of the template source. Confirm your licence terms before publishing, or replace the theme. |
| Animate.css | `assets/css/vendor/animate/*` | MIT (Daniel Eden) |
| Chartist | `assets/css/vendor/chartist/*` | MIT / WTFPL |
| jQuery Mockjax, jqvmap sample data | `assets/scripts/jquery.mockjax.min.js`, `assets/scripts/jquery.vmap.sampledata.js` | MIT; theme demo leftovers, removable |
| mPDF | not committed — installed by Composer at image build | GPL-2.0-or-later |

`assets/vendor/` **is** committed, pruned to the 14 library directories the app
references (bootstrap, jquery, jquery-ui, pace, datatables and two of its
extensions, chart-js, dropify, font-awesome, font-awesome-new, nouislider,
themify-icons, wnumb). Each keeps its own licence — mostly MIT, except
`font-awesome-new` and `themify-icons`, which arrived with the Klorofil template
and should be checked alongside it. A clone therefore works offline; nothing is
fetched at build time.

Cell-type reference data in `db/init/02_seed.sql` (143 types, with photos in
`battery_type_photo/`) describes commercially available cells and is published
as part of this project.
