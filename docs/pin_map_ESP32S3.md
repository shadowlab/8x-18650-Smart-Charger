# Battery Lab — ESP32-S3 pin map & net assignments

Single-board ESP32-S3-WROOM-1U-**N16R8** (octal flash + octal PSRAM). Drives the shared
sheet and the firmware HAL. Charger status is **polled over I²C** (MCP#1 INT on GPIO1 is wired
but unused); board is **fully passive (no fans)**.

## Silicon carve-outs (not available as I/O)
- **Flash:** GPIO26–32 (internal SPI flash)
- **Octal PSRAM (R8):** GPIO33–37
- **USB PHY:** GPIO19/20 — committed to the USB HID barcode scanner host in the
  dashboard build. A `STANDALONE` build never starts EspUsbHost, so the port stays
  in Device mode and the USB CDC serial console works; the pins are still not
  available as general I/O either way.
- **Strapping / eFuse — avoid:** GPIO0 (boot), 3, 45 (VDD_SPI eFuse), 46

## ESP32-S3 GPIO assignments

| Function | Pin(s) | Notes |
|---|---|---|
| I²C0 — 4× MCP3428 (analog sense) | SDA **8**, SCL **9** | dedicated quiet bus; 1 pull-up pair to 3.3 V |
| I²C1 — 2× MCP23017 + display | SDA **10**, SCL **11** | **SSD1309 2.42″ 128×64 OLED** (0x3C 7-bit / 0x78 8-bit) at 3.3 V; 1 pull-up pair to 3.3 V |
| SSD1309 reset (OLED_RES) | **38** | host-driven RES + 10 k pull-up to 3.3 V |
| MCP#1 status interrupt | **1** | IOCON.MIRROR=1 (INTA⊕INTB), active-low, 10 k pull-up; configured in firmware but polled today (ISR optional) |
| USB host (scanner dongle) | D− **19**, D+ **20** | fixed by silicon; EspUsbHost |
| Charge-current sense (ADC) | **2** | ADC1_CH1; CD74HC4051 mux common (8× buffered TP4056 PROG). Mux select S0–2 = MCP#1 GPB0–2 |
| Rotary encoder — **EC11E09244BS** | CLK **4**, DT **5**, SW **6** | one push switch; board supplies 3× 10 k pull-ups + RC debounce; encoder C and switch-return → GND |
| DS18B20 OneWire (×9) | **7** | single bus (net **TEMPS**), 4.7 k pull-up; **8 per-bay + 1 ambient**, wired direct to GPIO7 (no header) |
| Per-bay status LEDs (8× SK6812) | L1 **15**, L2 **16**, L3 **17**, L4 **18**, L5 **12**, L6 **13**, L7 **14**, L8 **21** | one data line per bay (not daisy-chained); GPIOs drive a **74HCT245** (3.3→5 V), then 330 Ω + 0.1 µF per LED. Only 4 RMT TX ch on S3 → drive sequentially in firmware |
| Console / debug (UART0) | TX **43**, RX **44** | USB PHY is taken by the host |
| Boot / program | **0** | keep accessible |
| Spare / expansion | 39–42, 47, 48 | (2 now = charge-sense ADC; 12–18, 21 = per-bay SK6812 LEDs; 39–42 are JTAG) |

## Module pad map (WROOM-1U physical pins)

The GPIO table above is by **GPIO number**; the schematic symbol uses the module's **physical pad numbers** (datasheet Table 3-1). For the signals in use:

- **Power / GND:** 3V3 = pad 2 · EN = pad 3 · GND = pads 1, 40, **41 (EP — solder to GND pour)**
- **I²C0:** IO8 = pad 12 · IO9 = pad 17 — **I²C1:** IO10 = pad 18 · IO11 = pad 19
- **USB host:** IO19 = pad 13 · IO20 = pad 14 — **Encoder:** IO4/5/6 = pads 4/5/6 — **OneWire:** IO7 = pad 7
- **MCP INT:** IO1 = pad 39 — **Boot:** IO0 = pad 27 — **OLED reset:** IO38 = pad 31
- **UART0 pads are crossed:** RXD0 (GPIO44) = pad **36** · TXD0 (GPIO43) = pad **37**
- **PSRAM-reserved (N16R8):** pads 28/29/30 = IO35/36/37 — leave open, never route
- EN reset: 10 kΩ pull-up + **1 µF** to GND (datasheet RC delay)

## I²C device addressing

| Device | Addr | Strap | Role |
|---|---|---|---|
| MCP3428 #0 (U35) | 0x68 | ADR0/1 = 000 (both to GND) | bays 1–2 sense |
| MCP3428 #1 (U36) | 0x69 | ADR0/1 = 001 | bays 3–4 sense |
| MCP3428 #2 (U12) | 0x6A | ADR0/1 = 010 | bays 5–6 sense |
| MCP3428 #3 (U42) | 0x6B | ADR0/1 = 011 | bays 7–8 sense |
| MCP23017 #0 | 0x20 | A2A1A0=000 | outputs: CHG_EN[1–8] on GPA, DIS_EN[1–8] on GPB |
| MCP23017 #1 | 0x21 | A2A1A0=001 | GPA = CHRG[1–8] inputs; GPB0–2 = charge-sense mux select |
| Display — **SSD1309 OLED** | **0x3C** (7-bit; = 0x78 8-bit) | — | on I²C1; firmware/Wire uses 0x3C; no conflict with 0x20/0x21 |

## Per-bay map (the firmware indexing crux)

Differential MCP3428 reads with V- tied to GND (single-ended in effect); current = (cell V − shunt-node V) / 3.0 Ω, computed in firmware. Cell V is divided 10k/6.8k (top R already present as an isolation R; 6.8k added to GND) — firmware scales the ADC reading by `16.8/6.8 ≈ 2.4706` to recover cell V. Shunt V is not divided.

| Bay | MCP3428 addr | cell V | shunt V | CHG_EN | DIS_EN | CHRG |
|----:|:------------:|:------:|:-------:|:------:|:------:|:--------:|
| 1 | 0x68 (U35) | CH1 | CH2 | M0.GPA0 | M0.GPB0 | M1.GPA0 |
| 2 | 0x68 (U35) | **CH4** | **CH3** | M0.GPA1 | M0.GPB1 | M1.GPA1 |
| 3 | 0x69 (U36) | CH1 | CH2 | M0.GPA2 | M0.GPB2 | M1.GPA2 |
| 4 | 0x69 (U36) | **CH4** | **CH3** | M0.GPA3 | M0.GPB3 | M1.GPA3 |
| 5 | 0x6A (U12) | CH1 | CH2 | M0.GPA4 | M0.GPB4 | M1.GPA4 |
| 6 | 0x6A (U12) | **CH4** | **CH3** | M0.GPA5 | M0.GPB5 | M1.GPA5 |
| 7 | 0x6B (U42) | CH1 | CH2 | M0.GPA6 | M0.GPB6 | M1.GPA6 |
| 8 | 0x6B (U42) | **CH4** | **CH3** | M0.GPA7 | M0.GPB7 | M1.GPA7 |

> **The even bays are not CH3/CH4 — they are CH4/CH3, and the order matters.**
> This table previously had them the other way round, which is the error that made
> every even bay fail DCIR while the odd bays passed. The cause is physical: on the
> SOIC-14 MCP3428, pin 11 is CH3+ and pin 13 is CH4+ (pin 13 is *not* ADR1), and the
> board routes the even bay's **cell** sense to pin 13 and its **shunt** sense to
> pin 11. The firmware matches the board:
>
> ```c
> uint8_t chCell  = (cell & 1) ? 4 : 1;   // cell is 0-based: bays 2,4,6,8
> uint8_t chShunt = (cell & 1) ? 3 : 2;
> ```
>
> If you swap these back, `senseRead()` returns the shunt node as the cell voltage
> and the DCIR step collapses to near zero — which reads as a dead cell, not as a
> wiring error.

> `CHRG` = the charge-in-progress tap (TP4056 **IC pin 7**, open-drain, **low while charging**). One per module. MCP#1 Port B (GPB0–2) drives the charge-sense mux select; STDBY/pin 6 unused.

Closed-form (bay `n`, 1-based):
- MCP3428 address = `0x68 + (n-1)//2`; channel pair = `CH1/CH2` if `n` odd else `CH3/CH4`
- expander bit = `(n-1)` on the relevant port (MCP#0 GPA=charge, GPB=discharge; MCP#1 GPA=CHRG)

## PROG-line taps (charge-current sense)

Each TP4056's PROG pin (a voltage proportional to charge current) is buffered through one channel of a **quad MCP6004** (RRIO op-amp as follower), then routed to one input of a **CD74HC4051** 8:1 mux. Mux output → **GPIO2** (ADC1_CH1). Mux select is MCP#1 GPB0-2 (binary bay index).

| Bay | PROG net | Buffer chip.channel | Mux input | Select bits (S2 S1 S0) |
|----:|:---------|:--------------------|:---------:|:----------------------:|
| 1 | PROG1 | U38.1 (MCP6004) | X0 | 0 0 0 |
| 2 | PROG2 | U38.2 (MCP6004) | X1 | 0 0 1 |
| 3 | PROG3 | U38.3 (MCP6004) | X2 | 0 1 0 |
| 4 | PROG4 | U38.4 (MCP6004) | X3 | 0 1 1 |
| 5 | PROG5 | U39.1 (MCP6004) | X4 | 1 0 0 |
| 6 | PROG6 | U39.2 (MCP6004) | X5 | 1 0 1 |
| 7 | PROG7 | U39.3 (MCP6004) | X6 | 1 1 0 |
| 8 | PROG8 | U39.4 (MCP6004) | X7 | 1 1 1 |

Select bits map cleanly: MCP#1 GPB0 = S0, GPB1 = S1, GPB2 = S2, so the bay index `(n-1)` is written directly into the low 3 bits of MCP#1 Port B before each ADC read. Firmware inserts a ≥1 µs settle delay after switching to accommodate the mux propagation + buffer step. R_PROG is 1.2 kΩ per TP4056 → 1 A charge = 1.2 V at the PROG pin (buffered, then read at GPIO2 through ADC_6db attenuation for ~0-1.75 V range).

## Notes / consequences
- **No fan hardware** → firmware drops the fan subsystem; dashboard RPM tiles N/A for this unit. With no fan interlock, **all run-time thermal protection is the DS18B20 path** (absolute dT-over-ambient + rate-of-rise runaway watch), so the discharge hardware must shed its worst-case dissipation passively.
- **Discharge kill is now MCP-based** — there is no dedicated CLR line (the old DAC7578 CLR pin, GPIO38, is now the OLED reset). Boot-safe "loads off" relies on **pull-downs on the 8 DIS_EN lines + MCP power-on reset** (pins default to inputs) holding every Q10 gate off until `coreInit()`→`mcpInit()` drives them low. `loadsHardwareDisable()`→`dischargeAllOff()` clears all DIS_EN, but as an **I²C write it is not bus-independent**; for a wedged-I²C severe-thermal backstop, wire **MCP RESET to a spare GPIO** (2, 47, 48…) alongside those pull-downs.
- **Charge current via TP4056 PROG sense.** The 3.0 Ω shunt carries discharge only, so charge current is read from each module's PROG pin (V ∝ current): 8× buffered (RRIO follower) → CD74HC4051 8:1 mux (select = MCP#1 GPB0–2) → GPIO2 ADC. Firmware: `I_mA = 1200 × V_PROG(mV) / R_PROG`, per-bay `charge_gain`/`charge_offset_mA` calibration (NVS v3). This restores `energyChargeWh` and round-trip efficiency (~5–10% without cal, better with). Buffers isolate PROG (a charge-regulation node) from the mux/ADC. **Discharge capacity/energy remains the graded metric and is directly measured.** See the PROG-line taps table below for the per-bay mapping.
- **Discharge is a fixed 3.0 Ω load switched on/off** (no settable current); capacity integrates the *measured* current, and DCIR is a rest→load step (`DCIR_I_LOW_A = 0`).
- Each I²C bus carries its own pull-up pair (≈2.2–4.7 k to 3.3 V) on the shared sheet — separate from the per-bay CHRG series resistors (100 k) in the bay block.
- MCP3428 PGA: fixed +/-2.048 V reference (unlike ADS1115's selectable +/-4.096 V), so cell V is divided 10k/6.8k → 4.20 V cell → 1.70 V at ADC input. Firmware multiplies by 16.8/6.8 to recover cell V. Shunt V (<1 V during discharge) needs no divider.
- MCP3428 conversion timing: 16-bit @ 15 SPS ≈ 67 ms/channel → ~1.1 s for a full 16-channel sweep. If that's too slow for a given phase, dropping to 14-bit (60 SPS, ~17 ms/channel → ~270 ms full sweep) is a one-constant change in firmware (`MCP3428_CFG_BASE = 0x84`, `MCP3428_LSB_V = 0.00025f`).
- Console on UART0 (USB CDC on Boot: Disabled), since the USB PHY hosts the scanner.
