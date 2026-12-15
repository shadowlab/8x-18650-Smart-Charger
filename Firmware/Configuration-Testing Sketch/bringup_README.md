# Board Bring-Up Utility

A standalone bench sketch for a freshly assembled Battery Lab board. Flash it
**before** the main firmware, confirm each subsystem responds, enroll the
DS18B20 sensors, then flash the real thing.

For what the project is and how to build the main firmware, see the
[root README](../../../README.md).

---

## Why it's a separate sketch

It has its own `setup()` and `loop()`. Putting it in the main firmware's folder
is a duplicate-symbol build failure. Keep it in its own folder, named to match
the `.ino`, and flash it independently.

It is also **not** the main firmware's `SIM_MODE`. Sim mode exercises the state
machine and the dashboard round-trip with no hardware; this exercises the
hardware with no state machine. Different jobs.

## Setup

**Libraries:** Adafruit SSD1306, Adafruit GFX, Adafruit NeoPixel, OneWire,
DallasTemperature. No `EspUsbHost` — see *Serial console*, below.

**Tools menu** — same as the main firmware:

| Setting | Value |
|---|---|
| Board | ESP32S3 Dev Module |
| Flash Size | 16MB (128Mb) |
| PSRAM | **OPI PSRAM** |
| Partition Scheme | **Minimal SPIFFS (1.9MB APP with OTA/190KB SPIFFS)** — same as the main firmware, see below |
| USB CDC On Boot | Enabled |

> **The partition scheme must match the main firmware**, or the DS18B20 map you
> enroll here lands at a different flash offset and the main firmware won't find
> it. This is not theoretical — it is why the map appeared to vanish on every
> reflash during the original bring-up.
>
> The project standard is **Minimal SPIFFS (1.9MB APP with OTA/190KB SPIFFS)**, for the main firmware and every utility sketch
> alike. Set it once per sketch folder; the IDE remembers it per sketch, not
> globally, so it is easy to flash one of them under the wrong scheme.

### Serial console

Open the Serial Monitor at **115200** over native USB. Unlike the dashboard
build of the main firmware, this sketch never initializes the USB HID host, so
the USB peripheral stays in Device mode and the CDC port keeps working through
every test. No UART0 header needed.

## Suggested order

Cheapest and most diagnostic first — each step's failure explains the next:

1. **`i`** — I²C scan. If a chip is missing here, nothing that depends on it can
   pass, so fix this before anything else.
2. **`o`** — OLED. Proves the display and I²C1 together.
3. **`l`** — LED walk. No I²C involved; isolates the RMT/data lines.
4. **`r`** — encoder. Confirms direction and detent counting.
5. **`p`** then **`w`** — MCP23017 probe, then the switch walk. Needs the TP4056
   modules and shunts populated.
6. **`d`** — DS18B20 enrollment. Do this last: it is interactive, takes a few
   minutes, and writes NVS.

`a` runs `i` + `o` + `l` back to back for a quick smoke test.

## Commands

| Cmd | Test | What a pass looks like |
|---|---|---|
| `?` | Help | Command list |
| `i` | I²C scan, both buses | I²C0: `0x68 0x69 0x6A 0x6B` (MCP3428). I²C1: `0x20 0x21` (MCP23017) + `0x3C` (OLED) |
| `o` | OLED pattern | Checkerboard → text → full-white flash → clear |
| `l` | SK6812 walk | Each bay in turn: red, green, blue, white; then a white ramp on all eight |
| `r` | Encoder, 20 s | One `CW`/`CCW` line per detent, `CLICK` on press, live count on the OLED |
| `w` | MCP23017 switch walk | Each TP4056's charge LED lights in turn; then each `DIS_EN` fires. Readback is printed and flagged `*** MISMATCH ***` if the write didn't take |
| `p` | MCP23017 probe | Toggles `GPA0` on each chip for 3 s so you can meter which one is the output expander |
| `d` | DS18B20 enrollment | Interactive — see below |
| `s` | List DS18B20 | Every ROM on the bus with a live temperature |
| `v` | Verify stored map | Each bay's stored ROM with its live temperature, or `*** NOT ON BUS ***` |
| `c` | Clear stored map | Wipes the `batterylab_ds` namespace |
| `a` | `i` + `o` + `l` | Non-interactive smoke test |

### Pins exercised

```
I2C0 (Wire)   SDA=8   SCL=9     MCP3428 sense bus
I2C1 (Wire1)  SDA=10  SCL=11    MCP23017 + OLED
OneWire       GPIO7             9x DS18B20 (8 bay + 1 ambient)
Encoder       CLK=4 DT=5 SW=6
SK6812        15,16,17,18,12,13,14,21   one line per bay, not daisy-chained
OLED reset    GPIO38            active-low
```

## DS18B20 enrollment (`d`)

Nine sensors on one bus have no inherent order, so the sketch binds each ROM to
a bay by watching which one warms up.

It walks Bay 1 → Bay 8 → Ambient. At each step, **warm that sensor** — a
fingertip on the probe is enough. A ROM locks when it has risen **≥ 4 °C** above
its own baseline *and* leads the next-warmest by **≥ 2 °C**, held stable for
**3 consecutive reads**. The two-part test is what stops a neighbouring sensor
picking up your body heat and claiming the slot.

- `s` — skip the current target, leave it unmapped
- `a` — abort; nothing is written

The map is written to NVS namespace `batterylab_ds` **only if all eight bays and
ambient locked**. A partial run prints the map but writes nothing, deliberately —
a half-written map is worse than none. Verify afterwards with `v`.

## Troubleshooting

These are the failures actually hit during the first bring-up, with their real
causes. Most look like dead hardware and aren't.

**Nothing on serial at all.** The BOOT button (GPIO0) is held or stuck. If GPIO0
is low when the chip comes out of reset it enters download mode and never runs
the sketch. Release BOOT and tap **EN** to reset. If it still does not run, meter
the BOOT switch — it should read open at rest; a shorted switch holds the board
in download mode permanently.

**An upload will not start.** Normally the native-USB CDC port auto-resets into
the bootloader and no button press is needed. When it does not, force it by hand:
hold **BOOT**, tap **EN**, release **BOOT**, then upload. Tap **EN** again
afterwards to run the sketch.

**Boot-loops before any output.** PSRAM is not set to **OPI**. Any other setting
RTCWDT-loops before `setup()`, with no serial output to explain why.

**A whole I²C bus scans as 0 devices.** The `Wire.begin(sda, scl)` overload has
an edge case on the ESP32 core where the pin assignment silently doesn't take.
This sketch uses `setPins()` + `begin()` for exactly that reason. If you have
copied the init into your own test, check that first — ahead of pull-ups, trace
breaks or a damaged chip.

**OLED responds at 0x3C but stays dark.** The NFP1309-02B module needs its
internal charge pump enabled (`0x8D 0x14`). U8g2's SSD1309 constructor omits it;
Adafruit_SSD1306 issues it. That is why this sketch drives an SSD1309 panel with
the SSD1306 library — the two are register-compatible for this init.

**All LEDs show one colour only.** Retargeting a single `Adafruit_NeoPixel`
object with `setPin()` leaves the RMT peripheral in a partial state on the
ESP32-S3, so only the first byte transmits cleanly. This sketch uses eight
dedicated objects, one per bay.

**Encoder counts two detents per step, or runs backwards.** The LUT threshold is
`±2` and the direction is inverted here, matching the EC11 variant on this board.
A different encoder may need `±4` or the opposite sign.

**`w` shows the TP4056 red LEDs latching on and staying on.** Expected with no
cell inserted — the TP4056 latches with an open BAT+. The walk still proves the
switch; watch the printed readback rather than the LEDs.

**Switch walk writes seem to go nowhere.** The output expander is **0x20**
(U40 — `GPA0` goes to U18 pin 3, verified by meter), inputs are **0x21** (U41).
If your board differs, run `p`: whichever chip's `GPA0` toggles 3.3 V is the
output chip.

**DS18B20 count is wrong.** `s` lists what is actually on the bus. Fewer than
nine means wiring or the pull-up; enroll anyway if you want, but `v` will report
the gaps.

**The enrolled map disappears after reflashing.** Partition scheme mismatch — see
the warning at the top.

## What it does not cover

- **MCP3428 reads.** The chips appear in the I²C scan, but calibrated voltage and
  current measurement against a live cell is the main firmware's job.
- **Charge or discharge of a real cell.** `w` toggles the switches with no cell
  present. Never leave a cell in a holder during the switch walk.
- **The barcode scanner.** Removed from this sketch — the standalone firmware has
  no dashboard to look a barcode up against, and keeping `EspUsbHost` out is what
  preserves the USB serial console. Use the dashboard-build bring-up sketch if
  you need to test a scanner.
