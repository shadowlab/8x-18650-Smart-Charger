/*
 * 8-Cell Li-Ion Battery Analyzer — shared definitions
 * ---------------------------------------------------
 * Single source of truth for the cross-module contract. Include this from
 * the core, display, and scheduler translation units so they agree on the
 * cell-data types and each other's entry points.
 */
#pragma once
#include <stdint.h>
#include <stddef.h>   // size_t (used by otaBlockingBays)

// ---------------------------------------------------------------------------
// SIMULATION MODE
// Set to 1 to run the full firmware on a bare ESP32-S3 devkit with NO analyzer
// board: the hardware drivers (MCP3428 sense, TP4056 chargers, MOSFET load, DS18B20s) are
// replaced by a coulomb-counting cell model in battery_analyzer_sim.cpp, so the
// state machine, telemetry, dashboard round-trip, NVS, resume/cancel, barcode
// adoption, OLED and LEDs all run against simulated cells. Leave at 0 for the
// real board — the production build is then completely unaffected.
#define SIM_MODE 0

// ---------------------------------------------------------------------------
// STANDALONE MODE
// ---------------------------------------------------------------------------
// Set to 1 to run the analyzer with NO dashboard, NO database and NO Docker
// stack: a bench instrument that cycles cells and reports results on the OLED,
// the console and its own built-in web page. Set to 0 for the full
// dashboard-backed build. Both builds come from this one source tree so a fix
// lands in both; nothing below is duplicated into a forked project.
//
// What STANDALONE changes:
//   - Cell parameters come from the STANDALONE_* profile below instead of a
//     barcode lookup against get_cell_params.php. A bay therefore never waits
//     in AWAIT SCAN: an inserted cell is configured and ready immediately.
//   - Cycle results persist to NVS (battery_analyzer_results.cpp) instead of
//     being INSERTed as dashboard history rows. Read them back with the
//     console's `res` command or the web module view.
//   - The telemetry task and its 5 s POST to update_unit_data.php are gone.
//     WiFi itself stays up, because the remote console, the OTA update page
//     and the module view all need it.
//   - The barcode module is compiled out entirely. That has a useful side
//     effect: EspUsbHost is what puts the USB peripheral into Host mode and
//     kills the CDC serial port, so a STANDALONE build keeps a working console
//     over USB and does not need the UART0 header.
//   - Calibration keeps its local NVS values and its console-triggered
//     characterization routines, but loses the dashboard transport that
//     supplied reference values and collected results.
//
// What STANDALONE does NOT change: the state machine, the sense and charge
// drivers, thermal protection, the OLED UI, the LEDs, NVS cell persistence,
// the remote console and the OTA updater all behave identically.
// Wrapped in #ifndef so a build script can override it with -DSTANDALONE=0/1
// without editing this file -- that is what lets both builds be checked in one
// pass. Editing the value here works exactly as before when nothing passes -D.
#ifndef STANDALONE
#define STANDALONE 1
#endif

#if STANDALONE && SIM_MODE
#error "STANDALONE and SIM_MODE are both 1: the sim build exists to exercise the dashboard round-trip, which STANDALONE removes. Pick one."
#endif

// ---- Standalone default cell profile -------------------------------------
// Applied to every bay on insertion when STANDALONE is 1 and NVS holds no
// record for that slot. One profile for all eight bays by design: with no
// database there is no per-cell identity to look a profile up by, so the
// operator sets the cell type here at compile time and runs a batch of
// matching cells.
//
// CUTOFF must sit inside [MIN_CUTOFF_V, MAX_CUTOFF_V] and CHARGE_V inside
// [MIN_CHARGE_V, MAX_CHARGE_V] (both in battery_analyzer_scheduler.cpp) or
// applyCellParams() rejects it and the bay stays unconfigured -- the standalone
// insert path logs loudly if that happens rather than failing silently.
//
// RATED_MAH only feeds capacity grading ("Low Amp Hours"); set it to the cell's
// datasheet figure, or 0 to disable grading entirely.
#define STANDALONE_CUTOFF_V   3.00f   // discharge termination voltage
#define STANDALONE_RATED_MAH  2600.0f // datasheet capacity, for grading only (0 = no grading)
#define STANDALONE_CHARGE_V   4.20f   // CV target; the TP4056 floats here anyway

// Synthetic per-bay identity used in place of a scanned barcode, so NVS
// records, console lines and result rows still carry a label. Produces
// "BAY1".."BAY8" -- deliberately not barcode-shaped, so a standalone record can
// never be mistaken for a real scanned cell if the unit is later rejoined to a
// dashboard.
#define STANDALONE_BAY_LABEL_FMT "BAY%u"

// ---- Remote console (TCP over WiFi) --------------------------------------
// A password-protected console on this port, mirroring the USB/UART log and
// accepting the same commands. Exists because the barcode scanner claims the
// USB-A port (EspUsbHost puts the USB peripheral in Host mode, killing CDC),
// so without this the only console with the scanner attached is the UART
// header. Connect with PuTTY in "Raw" mode, netcat, or telnet.
//
// The transport is plaintext on the LAN: the password keeps casual access out,
// it is not real protection. Change it from the default.
// ---------------------------------------------------------------------------
// Log timestamps
// ---------------------------------------------------------------------------
// consolePrintf() prefixes every line with the time. Once SNTP has synced that
// is local wall-clock; before then (and whenever the unit is offline) it is
// uptime, so a line is never left without a time reference.
//
// LOG_TZ is a POSIX TZ string and carries the DST rules with it, which is why
// it looks inside-out: "PST8PDT,M3.2.0,M11.1.0" means standard time is UTC-8,
// daylight time exists, and it runs from the 2nd Sunday in March to the 1st
// Sunday in November. Change this if the rig moves.
#define LOG_TZ        "PST8PDT,M3.2.0,M11.1.0"
#define NTP_SERVER_1  "pool.ntp.org"
#define NTP_SERVER_2  "time.nist.gov"

// Discharge load. This board switches a FIXED resistor, so discharge current is
// NOT commandable -- it is always Vcell / this. The cell type's dischargeA from
// the dashboard is advisory only; setDischargeCurrent() uses its argument purely
// as on/off. Anything that reports a discharge rate must derive it from the
// present cell voltage, not from the requested rate, or it will print a number
// the hardware cannot honour.
//
// The same resistor doubles as the current shunt (see senseRead), which is why
// firmware_core's SHUNT_OHMS is defined from this.
static const float DISCHARGE_LOAD_OHMS = 3.0f;

// ---------------------------------------------------------------------------
// Provenance: which firmware, and which calibration, produced a measurement
// ---------------------------------------------------------------------------
// Every history row gets stamped with these so a reading can be traced back to
// the conditions that produced it.
//
// WHY THIS EXISTS. Several months of capacity and charge-gain figures turned out
// to be untrustworthy -- charges truncated by an indeterminate CHRG input, and a
// shunt divider that clipped above 4.096 V -- but nothing in the database marks
// them. Suspect rows sit alongside good ones and look identical, so excluding
// them means remembering a date. Stamped rows can be filtered mechanically, and
// the question "was this taken before or after the rework?" stays answerable
// once the reasoning has faded.
//
// FW_BUILD is the compiler's own date and time, so it cannot drift from the
// binary the way a hand-maintained version string does. It is normalised to a
// token with no spaces or colons because it travels in a URL query string.
#define FW_BUILD_RAW  (__DATE__ " " __TIME__)
const char* fwBuildTag();                      // e.g. "Sep-16-2026-18-04-12"

// Calibration epoch: a unix timestamp written whenever calibration is SAVED.
// Two readings taken under the same epoch are directly comparable; a change of
// epoch means the sense path was re-characterised in between. Zero means the
// device had no wall clock at the time (SNTP had not synced), which is itself
// worth recording rather than hiding.
uint32_t calEpochGet();
void     calEpochStamp();                      // called by the calibration save

#define REMOTE_CONSOLE_PORT 2323
// CHANGE THESE before putting a unit on a network you do not control. They are
// placeholders, published in the repo, and the OTA endpoint they guard can
// flash arbitrary firmware onto the board.
#define REMOTE_CONSOLE_PASS "battlab"

// ---- HTTP firmware update (OTA) ------------------------------------------
// Password-protected update page at http://<device-ip>:<port>/. Requires a
// dual-slot OTA partition scheme. The project standard is
// "Minimal SPIFFS (1.9MB APP with OTA/190KB SPIFFS)" -- use it for the main
// firmware AND every utility sketch, or NVS lands at a different offset; or
// similar. Refuses to update while any bay is mid-cycle; see
// battery_analyzer_ota.cpp for the interlock rules.
//
// HTTP Basic auth over plaintext on the LAN. Change these from the defaults.
#define OTA_HTTP_PORT 80
#define OTA_HTTP_USER "admin"
#define OTA_HTTP_PASS "battlab"

// ---- Optional diagnostic output -----------------------------------------
// Bitmask of debug categories to print on the console. These are the probes
// used during board bring-up; all are OFF by default because several are
// verbose enough to bury the ordinary log.
//
// The mask is a RUNTIME value persisted in NVS, not a compile-time constant:
// toggle it from either console with `dbg <mask>` and it takes effect on the
// next log call, no reflash and no reboot. `dbg` with no argument prints the
// current mask. DEBUG_FLAGS_DEFAULT is only used the first time, before
// anything has been stored.
//
//   DBG_TELEMETRY  full outgoing URL + response of each dashboard post.
//                  Throttled to DBG_TELEMETRY_MS so it doesn't flood at the
//                  5 s post cadence. Use when the dashboard disagrees with
//                  the OLED about a cell's state.
//   DBG_DCIR       per-measurement i1/v1/i2/v2/dI/dV from measureDCIR().
//                  Use when DCIR returns 0 or implausible milliohms.
//   DBG_SENSE      shunt-channel reading while the discharge load is OFF, when
//                  it implies a current it cannot be carrying. Rate-limited to
//                  one line per bay per DBG_SENSE_MS -- it would otherwise fire
//                  on every senseRead of every idle bay, which is most of them,
//                  most of the time. Diagnostic for the sense-path scaling; not
//                  something to leave on.
//   DBG_INFO       boot and status chatter: DS18B20 enumeration, NVS record
//                  validity, console connect/auth, dashboard host, simulator
//                  output. ON by default. Faults, grades, thermal events and
//                  calibration results are NOT in this category -- they always
//                  print (see the note at DEBUG_FLAGS_DEFAULT).
//
//   DBG_CHARGE     CHRG-line read/seen/streak per bay. Use when a bay won't
//                  leave the charge phase.
#define DBG_TELEMETRY  0x01
#define DBG_DCIR       0x02
#define DBG_CHARGE     0x04
#define DBG_SENSE      0x08
#define DBG_INFO       0x10
#define DBG_ALL        0xFF

// DBG_INFO defaults ON. Every Serial.print* site in the sketch now routes through
// consolePrintf, so this category carries the boot and status chatter that used to
// be UART-only: DS18B20 enumeration, NVS record validity, console connections,
// dashboard host resolution and the simulator's dumps. Losing it silently would
// make a boot problem much harder to diagnose over WiFi, which is the whole point
// of having mirrored the output.
//
// What is deliberately NOT in this category, and prints unconditionally:
//   [cycle] [charge] [chrg] [dcir] [selfdis] [grade] [fault] [THERMAL]
//   [cal] [chgcal] [holdcal] [ota] [resume] [cancel] [reset] [dbg]
// Those report faults, grades, thermal events, calibration results, refused OTA
// attempts and the debug mask itself. A flag that can hide a thermal runaway
// warning or a Low Amp Hours grade is a flag that will eventually hide one.
//
// UPGRADE NOTE: debugFlagsLoad() only falls back to this default when NVS holds
// no value. A unit that has ever had `dbg <n>` run on it has a stored mask, so
// INFO will be OFF after flashing until you set it -- add 16 to your current
// mask (`dbg 16` for INFO alone, `dbg 24` for INFO + sense).
#define DEBUG_FLAGS_DEFAULT DBG_INFO

extern uint8_t g_debugFlags;       // live mask; see debugFlagsSet()
void     debugFlagsLoad();         // restore from NVS at boot
void     debugFlagsSet(uint8_t m); // set + persist, effective immediately

// Throttle for DBG_TELEMETRY (ms between dumps; the post cadence itself is
// UNIT_POST_INTERVAL_MS). Ignored in SIM_MODE, which prints every post.
#define DBG_TELEMETRY_MS 30000

// Throttle for DBG_SENSE (ms between lines PER BAY).
#define DBG_SENSE_MS 10000

// DBG(cat, ...) prints only when that category is enabled. Mirrors to the
// remote console as well as Serial, so diagnostics are visible over WiFi.
#define DBG(cat, ...) do { if (g_debugFlags & (cat)) consolePrintf(__VA_ARGS__); } while (0)

// ---- Dashboard connection: SINGLE source of truth ------------------------
// Telemetry, barcode, and calibration all build their endpoint URLs from these.
// DASH_BASE is the server directory that holds every firmware-facing .php — set
// it ONCE here; the .cpp files concatenate the filename onto it, so the device
// and the deployed files can never drift to different directories again.
// DASH_HOST_DEFAULT is the FACTORY default only. The live address is a runtime
// value in NVS, settable from the OTA page (http://<device-ip>/) or either
// console with `dash <host[:port]>`. This one is used on a fresh device, or
// after an NVS erase, and is what a first flash needs to be correct.
// Empty by default so a published source tree carries nobody's LAN topology.
// A unit flashed with this blank skips telemetry entirely and says so once per
// boot, instead of retrying http:/// every 5 s. Set the live address either
// from the firmware's own update page (the Dashboard address form) or with the
// console's `dash <host[:port]>` -- it persists in NVS and survives OTA.
//
// Put your own address here only if you are flashing a fleet and want it
// pre-seeded; it is the FACTORY default, not the live value.
#define DASH_HOST_DEFAULT ""   // host[:port], e.g. "192.168.1.50:8080" -- no http://, no path
#define DASH_BASE   "/battery/ajax_php"  // dir holding ALL firmware-facing endpoints (no trailing slash)
#define USER_HASH   "c4ca4238"          // tblusers.UserHash for this account
#define CD_UNIT_ID  1                   // this unit's tblcdunit.CDUnitID

// Per-cell status (the scheduler writes these; the display reads them).
enum CellState {
  CELL_IDLE, CELL_CHARGING, CELL_DISCHARGING, CELL_TESTING, CELL_DONE, CELL_FAULT,
  CELL_INTERRUPTED   // a test was running at power-loss; awaiting resume/cancel
};

enum ChargeStatus { CHG_IDLE, CHG_ACTIVE, CHG_DONE, CHG_FAULT };

// Fault codes reported to the dashboard (BatteryFaultCodeID, FK into
// tblbatteryfaultcode). Values are the dashboard's actual row IDs so the field
// can be sent verbatim. "Healthy" maps to 11 (Not Faulty), not 0 — there is no
// row 0, so 0 would be a dangling foreign key.
enum FaultCode {
  FAULT_NOT_FAULTY  = 11,  // tblbatteryfaultcode 11 "Not Faulty" (healthy/passed)
  FAULT_OVERTEMP    = 7,   // 7  "High Temperature"  — cell temp over ambient+threshold
  FAULT_CHARGER     = 9,   // 9  "Not Holding Charge" -- the CELL did not keep the
                           //    charge it was given (reached target, then sagged).
                           //    A verdict on the cell. NOT for bay-side problems:
                           //    see FAULT_BAY_CHARGER.
  FAULT_BAY_CHARGER = 13,  // 13 "Charger Fault" -- the BAY'S charger stopped early,
                           //    never started, or reported a fault. NOT a verdict on
                           //    the cell. Split from 9, which used to serve both
                           //    meanings, so a truncated charge was reported as
                           //    "Not Holding Charge" and good cells were blamed.
                           //    charge: chargeBegin() refused, CHRG line never
                           //    asserted before CHARGE_TIMEOUT_MS, or chargePoll()
                           //    reported CHG_FAULT (bad contact, missing input, or
                           //    unresponsive module).
  FAULT_LOW_CAPACITY= 5,   // 5  "Low Amp Hours"     — measured < fraction of rated
  FAULT_DCIR_MEAS   = 3,   // 3  "High Resistance"   — DCIR current step too small
  FAULT_OPEN_CIRCUIT= 10,  // 10 "Open Circuit"      — load applied, no current, V present
  FAULT_TEMP_RISE   = 12   // 12 "Abnormal Temp Rise"— dT/dt runaway early-warning.
                           //    Row 12 EXISTS in tblbatteryfaultcode (verified against
                           //    the live DB and db/init/02_seed.sql). Every ID in this
                           //    enum has a matching seed row; there is no FK, so any
                           //    future addition here MUST get a row added there too or
                           //    the fault stores fine and displays as a blank name.
};

struct CellData {
  float     voltage_V;
  float     current_mA;
  float     capacity_mAh;
  float     energyChargeWh;        // Wh into the cell during its charge phase
  float     energyDischargeWh;     // Wh out of the cell during its discharge phase
  float     dcir_mOhm;
  float     dcirTemp_C;            // cell temperature AT THE MOMENT DCIR was measured.
                                   // DCIR is strongly temperature dependent (commonly
                                   // 1-2% per degree C near room temperature, chemistry
                                   // specific), so a resistance is only comparable with
                                   // another taken at a similar temperature. Recorded
                                   // rather than compensated: a coefficient is
                                   // cell-specific, and a wrong one adds error that
                                   // LOOKS like precision. With this stored, one fitted
                                   // to your own cells can be applied later.
                                   // Same lifetime as dcir_mOhm -- NOT in CellPersist,
                                   // so like the resistance itself it is lost if the
                                   // device reboots mid-cycle.
  float     temperature_C;
  uint32_t  elapsedMs;             // total time since the current test started
  char      barcode[12];           // scanned cell-type code (e.g. "B001")
  bool      present;               // a cell is detected in this slot (by voltage)
  bool      awaitScan;             // present but not yet configured by a scan
  bool      noMatch;               // scanned barcode had no approved match
  CellState state;
  // --- per-cycle captured values (for telemetry / dashboard history) ---
  float     initialVoltage_V;      // bus voltage at the start of the operation
  float     initialTemp_C;         // cell temp at the start of the operation
  float     peakTemp_C;            // highest cell temp seen during the operation
  uint8_t   faultCode;             // FaultCode enum; FAULT_NOT_FAULTY (11) when
                                   // healthy -- NOT 0, which is a dangling FK
  // --- self-discharge results (filled when a self-discharge test completes) ---
  float     sdStartV;              // OCV at the start of the open-circuit rest
  float     sdEndV;                // OCV at the end of the rest
  float     sdDeltaMv;             // (start - end) in mV
  float     sdMvPerDay;            // self-discharge rate normalized to mV/day
  float     sdRestHours;           // measured (powered) rest duration in hours
  bool      sdResultPending;       // a completed SD result is awaiting telemetry send
};

extern CellData cells[8];          // owned by the scheduler
extern float    ambientTemp_C;     // owned by the temperature module (_ds18b20.cpp)

// Persistent per-slot record written to NVS (flash). Survives power loss so a
// scanned cell keeps its parameters and an in-flight test can be resumed.
// POD only (no pointers) — stored/read as a raw blob.
struct CellPersist {
  uint32_t magic;                  // validity marker
  char     barcode[12];
  bool     paramsValid;
  bool     chargeValid;
  float    dischargeA, cutoffV, ratedCap_mAh, chargeV, chargeA;
  float    chargeTargetV;          // CV target of an in-flight charge (storage vs full)
  uint8_t  phase;                  // scheduler CellPhase at save time
  bool     cycle;                  // was this a full charge->discharge cycle
  float    measured_mAh;           // accumulated discharge capacity
  float    energyChargeWh;         // accumulated charge energy (Wh in)
  float    energyDischargeWh;      // accumulated discharge energy (Wh out)
  uint32_t elapsedMs;              // accumulated test time
  float    initialVoltage_V, initialTemp_C, peakTemp_C;
  uint8_t  faultCode;
  bool     selfDischarge;          // an in-flight self-discharge test
  float    sdStartV;               // OCV captured at rest start (survive reboot)
  uint32_t sdElapsedMs;            // reboot-safe powered elapsed in the current SD phase
  // Added in PERSIST_VERSION 4, so a FINISHED bay survives a power loss as finished.
  uint8_t  state;                  // CellState at save time -- DONE vs FAULT. Cannot be
                                   // inferred from faultCode: 13 ends in EITHER state
                                   // (faulted after a truncated opening charge, done
                                   // after a truncated closing one).
  float    dcir_mOhm;              // last DCIR. A restored bay reports it with CS=7,
                                   // and the dashboard writes whatever arrives -- without
                                   // this it would overwrite the stored value with 0.
};

#if STANDALONE
// --- Standalone result history (battery_analyzer_results.cpp) -------------
// With no database to INSERT history rows into, a completed phase is recorded
// here instead: a small per-bay ring in NVS that survives reboots and reflashes
// (NVS lives outside the app partition). Sized so eight bays fit comfortably in
// the stock nvs partition alongside the cell records and calibration vectors.
//
// A result is written when a phase COMPLETES, which is the same moment
// markInsert() would have queued a dashboard row -- so the two builds record
// the same events at the same points, and neither records a partial phase.
#define RESULT_RING_PER_BAY 8        // results kept per bay; oldest is overwritten

struct CellResult {
  uint32_t uptimeSec;     // seconds since boot when the phase finished. Wall-clock
                          // if SNTP had synced by then, else uptime -- epochValid
                          // says which, so a row is never silently ambiguous.
  bool     epochValid;    // true => uptimeSec is a real UNIX timestamp
  uint8_t  kind;          // 2 = charge, 5 = discharge, 6 = closing recharge (matches InsertSnap.cs)
  uint8_t  faultCode;     // FAULT_* at completion
  uint32_t elapsedSec;    // how long the phase took
  float    capacity_mAh;  // measured discharge capacity (0 for a charge row)
  float    dcir_mOhm;     // corrected DCIR, 0 if never measured
  float    initV, finalV; // cell voltage at phase start / end
  float    peakT;         // highest cell temperature seen during the phase
  float    energyChargeWh, energyDischargeWh;
};

void resultsInit();                                  // call in setup(), after nvsInit()
void resultsPush(uint8_t cell, const CellResult* r); // record one completed phase
uint8_t resultsCount(uint8_t cell);                  // how many rows this bay holds (<= RESULT_RING_PER_BAY)
bool resultsGet(uint8_t cell, uint8_t idx, CellResult* out);  // idx 0 = most recent
void resultsClear(uint8_t cell);                     // 8 = all bays
void resultsDumpCsv();                               // CSV for every bay to the console

// Operator-supplied calibration reference (battery_analyzer_calibration.cpp).
// One value, interpreted by whichever routine consumes it next: amps for the
// current-gain sweep, degrees C for the temperature offset, milliohms for
// holder characterization. Replaces the dashboard's CalibrationReference field.
float calRefGet();
bool  calRefSet(float v);      // false if negative; 0 clears it
void  calRefLoad();            // restore from NVS (called by nvsLoadCalibration)
#endif  // STANDALONE

// --- Non-volatile storage (battery_analyzer_nvs.cpp) ---
void nvsInit();
bool nvsLoad(uint8_t cell, CellPersist* out);   // true if a valid record exists
void nvsStore(uint8_t cell, const CellPersist* in);
void nvsErase(uint8_t cell);

// Snapshot of a completed phase, captured by the scheduler for the dashboard's
// permanent-history insert (update_unit_data.php case 2/5 with the ID flag).
struct InsertSnap {
  uint8_t  cs;            // 0 = none pending, 2 = charge record, 5 = discharge record,
                          // 6 = recharge record (return-to-storage; same table as 2)
  uint32_t elapsedSec;    // duration of the completed phase
  float    initV, initT, peakT, finalV, finalT;
  float    milliohms, capacity, dischargeA;
  float    dcirTempC;                  // cell temp when the DCIR above was measured
  float    energyChargeWh, energyDischargeWh;   // Wh in / out for the history record
};

// --- Hardware primitives (battery_analyzer_firmware_core.cpp) ---
void coreInit();                   // brings up both I2C buses + MCP23017; call first in setup()
bool senseInit(uint8_t cell);    // MCP3428 sense: no persistent config; returns true
bool senseRead(uint8_t cell, float &current_mA, float &bus_V);  // MCP3428 shunt-drop: I=(Vcell-Vshunt)/3.0
                                                                // Returns 0 mA whenever the load is off: the
                                                                // 3R load IS the shunt, so with it open the
                                                                // sense node sits at full cell voltage and
                                                                // clips the ADC. See the note above senseRead.
bool dischargeIsOn(uint8_t cell);              // commanded load state (cached by setDischargeCurrent)
void setDischargeCurrent(uint8_t cell, float amps);  // binary: >0 = 3.0R load ON via MCP DIS_EN

// MCP23017 expander helpers (firmware_core owns MCP#0 outputs on I2C1):
void mcpChargeEnable(uint8_t cell, bool on);   // MCP#0 GPA -> CHG_EN (used by charge.cpp)
bool mcpReadCharging(uint8_t cell);            // MCP#1 GPA -> CHRG  (true = charging)
bool mcpReadFault();                           // MCP#1 GPB3 -> wire-ORed AP2411 FLG.
                                               // True = SOME bay's load switch has
                                               // latched off (not which one).
                                               // V2.0 hardware; reads false on V1,
                                               // where GPB3 is unconnected.
void dischargeAllOff();                        // clear all DIS_EN (software load-kill)
float readChargeCurrentRaw(uint8_t cell);      // TP4056 PROG sense (mA), raw: no offset/gain
                                               // Calibration is applied by the caller -- see the
                                               // charge_offset_mA/charge_gain note below.

// --- Discharge load global off (MCP23017 DIS_EN) -----------------------------
// ⚠ THERE IS NO I2C-INDEPENDENT LOAD KILL ON THIS BOARD. GPIO38, which an earlier
// design reserved for that purpose, is now the OLED reset, so "all loads off" means clearing every
// DIS_EN on MCP#0 GPB — an I2C write, and therefore best-effort: it does NOT
// work if the bus is wedged. Callers on safety paths (the severe thermal-rate
// trip in _ds18b20.cpp, the pre-reboot cleanup in _ota.cpp) should treat this
// as a command, not a guarantee.
//
// Boot safety IS still a hardware property: the MCP powers up with its pins as
// inputs (high-Z) and external pull-downs on the DIS_EN lines hold every gate
// off through the reset/brownout window until mcpInit() drives them explicitly.
// That is why loadsHardwareInit() has nothing to do.
//
// If a bus-independent backstop is needed, wire MCP RESET to a spare GPIO and
// assert it inside loadsHardwareDisable(); the call sites are already correct.
// (Defined in the scheduler TU next to setup().)
void loadsHardwareInit();          // no-op: pull-downs + MCP POR already hold loads off
void loadsHardwareEnable();        // no-op: no global gate; discharge is per-bay via DIS_EN
void loadsHardwareDisable();       // clear all DIS_EN via I2C — global, but NOT bus-independent

// ---- DCIR measurement parameters: SINGLE source of truth -----------------
// The live DCIR state machine (scheduler) and measureDCIR (core) MUST use the
// same current step and settle, or a characterized holder offset will not match
// the conditions it is later subtracted under. Defined once here so the two
// translation units can never drift.
// This board discharges through a FIXED 3.0 R load switched on/off (no settable
// current), so DCIR is a REST->LOAD step: baseline = load off (OCV, ~0 A), pulse
// = load on (I = Vcell/3.0, ~1.0-1.4 A, MEASURED). measureDCIR derives R from the
// measured current/voltage at each point, so a fixed load is fine. I_HIGH is just
// a ">0 means load on" flag; the real pulse current is resistive, not this value.
#define DCIR_I_LOW_A    0.0f    // baseline = load OFF (rest / OCV)
#define DCIR_I_HIGH_A   1.0f    // >0 => load ON (actual current = Vcell/3.0, measured)
#define DCIR_SETTLE_MS  100     // settle per step before reading (ms)

// Blocking two-point DC internal-resistance measurement. Returns milliohms, or
// -1.0 on error / insufficient current step. Used by the DCIR command path and
// by holder characterization (same currents -> identical measurement conditions).
float measureDCIR(uint8_t cell, float i_low_A, float i_high_A, uint32_t settle_ms);

// --- Charge control (battery_analyzer_charge.cpp) ---
void         chargeInit();                                  // disable all chargers at boot
bool         chargeBegin(uint8_t cell, float volts, float amps);  // configure + enable
void         chargeEnd(uint8_t cell);                       // disable charging
ChargeStatus chargePoll(uint8_t cell);                      // status + faults

// --- Display + encoder (battery_analyzer_display.cpp) ---
void displayInit();
void displayUpdate();
void encoderInit();
void encoderPoll();

// --- Scheduler / test control (battery_analyzer_scheduler.cpp) ---
void analyzerInit();
void analyzerTick();               // call frequently from loop()
void startCapacityTest(uint8_t cell);
void startDCIR(uint8_t cell);
void startCharge(uint8_t cell);
void startStorageCharge(uint8_t cell);  // charge to Li-ion storage SoC (~3.86 V) and stop
void startSelfDischarge(uint8_t cell);  // full charge -> settle -> 24h open-circuit rest -> dV
uint32_t cellSdElapsedSec(uint8_t cell);// powered elapsed in the current self-discharge phase
bool cellIsSelfDischarge(uint8_t cell); // true while in a self-discharge phase (settle/rest)
bool cellIsResting(uint8_t cell);       // true while in the charge->discharge settle (PH_REST)
// Timed open-circuit settles. BOTH functions cover PH_REST and PH_CLOSE_VERIFY,
// because cellTelemetryState() reports each as CS=4 and the dashboard shows its
// rest countdown for that state. The window is picked from the live phase
// (REST_MS or CLOSE_VERIFY_MS), so a caller never needs to know which.
//
// PH_CLOSE_VERIFY was omitted when it was added, and the tile sat at 00:00:00
// for the whole 60 s settle. Any future settle reported as CS=4 must be added
// to both, in battery_analyzer_scheduler.cpp.
uint32_t cellRestRemainingSec(uint8_t cell); // seconds left in the current settle, else 0

// WHICH settle a CS=4 cell is in. Both PH_REST and PH_CLOSE_VERIFY report CS=4,
// so the dashboard cannot tell them apart from the state alone -- it showed
// "Resting the Battery before Discharge" during the post-charge verify, which
// comes AFTER the discharge. Only the firmware knows the phase, so it says so
// rather than the dashboard guessing from the window length (which would break
// the moment either constant was tuned).
#define REST_KIND_NONE      0   // not in a settle
#define REST_KIND_DISCHARGE 1   // PH_REST: settling before the capacity discharge
#define REST_KIND_FINALIZE  2   // PH_CLOSE_VERIFY: settling after the closing charge
uint8_t  cellRestKind(uint8_t cell);

// Reset a bay's charge gain to the default 1.0000 (bay 0-7, or 0xFF for all).
// False if a calibration routine is running. Console: "chgreset <n>|all".
bool     calChargeGainReset(uint8_t bay);
uint32_t cellRestTotalSec(uint8_t cell);     // length of the current settle window, seconds
void startCycle(uint8_t cell);
void stopCell(uint8_t cell);
void resumeCell(uint8_t cell);     // resume an interrupted test (local, core 1)
void cancelCell(uint8_t cell);     // discard an interrupted test, keep params
void resetCell(uint8_t cell);      // dashboard Reset: purge NVS, re-arm scan
void characterizeHolder(uint8_t cell);  // measure this holder's contact-R offset (reference cell seated)
void requestCellCommand(uint8_t cell, uint8_t cmd);
        // cross-core safe. 1=resume 2=cancel 3=restart 4=reset 5=cap 6=dcir
        // 7=charge 8=stop 9=characterize-holder 10=storage-charge
        // 11=self-discharge 12=characterize-charge-gain (coulombic)
#if SIM_MODE
void requestDebugFault(uint8_t cell, uint8_t faultCode);  // sim-only: force a fault
        // from the dashboard debug panel (UI/notification testing). Cross-core safe.
#endif
int  firstInterruptedCell();       // lowest interrupted slot, or -1 if none
uint8_t cellTelemetryState(uint8_t cell);          // canonical CS code 0-9 for telemetry
                                                   // (9 = self-discharge; 6 never emitted)
// Pending history insert, two-step. peek stages the record; commit discards it
// once the dashboard has acknowledged the insert (i+200). Never commit an
// unacknowledged record — the snapshot is the ONLY copy of a completed cycle's
// result, and telemetry re-sends it until it lands or the retry cap is hit.
bool peekInsertSnap(uint8_t cell, InsertSnap* out);
void commitInsertSnap(uint8_t cell);
bool applyCellParams(uint8_t cell, float cutoffV, float capacityMah, float chargeV);
                     // charge/discharge RATES are not linked (fixed hardware);
                     // returns false only if the cutoff voltage is out of range

// --- Display selection (battery_analyzer_display.cpp) ---
uint8_t displaySelectedCell();     // which cell the encoder currently points at
void    displaySelectCell(uint8_t cell);  // set selection (e.g. on insertion)
void    displayMessage(const char* line1, const char* line2, uint32_t ms); // transient banner
void    displayBannerNow(const char* line1, const char* line2); // immediate (pre-loop) banner

// --- Barcode (battery_analyzer_barcode.cpp) ---
void barcodeInit();
void barcodeTick();                // call frequently from loop()
void barcodeAdoptRequest(uint8_t cell); // adopt a web-typed barcode for this slot
void simModelTick();               // SIM_MODE only: advance the simulated cells

// --- Web dashboard telemetry (battery_analyzer_telemetry.cpp) ---
void telemetryInit();              // call once from setup(); runs its own task
void wifiPortalReset();            // clear WiFi creds and reboot into the config portal

// ---- Dashboard host (runtime, persisted in NVS) ---------------------------
const char* dashHost();                  // live host[:port] used to build URLs
void        dashHostLoad();              // restore from NVS at boot
bool        dashHostSet(const char* h);  // set + persist; false if malformed

// ---- Remote console -------------------------------------------------------
void remoteConsoleInit();                       // start the TCP listener
void remoteConsoleTick();                       // non-blocking; call from loop()
void consolePrintf(const char* fmt, ...);       // mirror a line to Serial + TCP client
bool consoleClientConnected();                  // true when an authed client is attached

// Log ring buffer, feeding the /log page on the OTA server. Every consolePrintf()
// line is retained (last LOG_LINES), addressed by a monotonic sequence number so
// a poller can request "everything after N" and notice if it fell behind.
uint32_t logSeqLatest();                        // seq that the NEXT line will get
uint32_t logSeqOldest();                        // oldest seq still in the buffer
bool     logGetLine(uint32_t seq, char* out, size_t cap);
const char* handleConsoleCommand(const char* line);  // shared dispatcher (serial + TCP)
const char* cellStateName(uint8_t cell);        // short state word for `stat`

// ---- HTTP OTA -------------------------------------------------------------
void otaHttpInit();                             // start the update server
void otaHttpTick();                             // non-blocking; call from loop()
// Bays that block a firmware update (mid-cycle). Writes a summary into
// `reason`; returns the count, 0 meaning safe to update.
uint8_t otaBlockingBays(char* reason, size_t reasonLen);

// --- Temperatures (battery_analyzer_ds18b20.cpp) ---
void tempInit();
void tempScan();                    // reads 8 bay sensors + ambient, checks dT fault

// Bay -> ROM remapping, used by the /temps page on the OTA server. For
// REASSIGNING sensors already on the bus (two bays swapped), not for first
// enrollment — to identify an unknown sensor, use battlab_bringup's 'd'
// command, which heats each one in turn.
//   dsBusScan()   re-enumerate the OneWire bus; returns the device count
//   dsBusTempC()  live temperature of a scanned device, for identifying it by
//                 warming it and watching which row moves
//   dsMapSet()    replace all 9 slots (0-7 = bays, 8 = ambient) and persist to
//                 NVS. Validates family byte, CRC, and duplicates; returns
//                 false and changes NOTHING if the map is not fully valid.
uint8_t dsBusScan();
uint8_t dsBusCount();
bool    dsBusRom(uint8_t idx, uint8_t rom[8]);
float   dsBusTempC(uint8_t idx);
bool    dsMapGet(uint8_t slot, uint8_t rom[8]);      // slot 0-7 bays, 8 ambient
bool    dsMapSet(const uint8_t rom[9][8]);
void    dsRomToStr(const uint8_t rom[8], char* out, size_t cap);
bool    dsStrToRom(const char* s, uint8_t rom[8]);

// --- SK6812 status LEDs (battery_analyzer_leds.cpp) ---
void ledInit();
void ledTick();                    // call frequently from loop()

// --- Calibration (battery_analyzer_calibration.cpp) ---
// Per-channel corrections applied in senseRead and tempScan.
//   corrected_mA  = (raw_mA - current_offset_mA[ch]) * current_gain[ch]
//   corrected_C   = raw_C + temp_offset_C[ch]          (ch 0..7 bay, 8 ambient)
extern float current_offset_mA[8];
extern float current_gain[8];
extern float temp_offset_C[9];
// Per-bay charge-current (TP4056 PROG sense) calibration:
//   corrected_mA = (raw_mA - charge_offset_mA[ch]) * charge_gain[ch]
// Applied by the caller, at the scheduler's PH_CHARGE poll -- the single site
// that consumes readChargeCurrentRaw() for coulometry. It needs both the raw and
// the corrected value from one read, so there is no calibrated wrapper function.
extern float charge_offset_mA[8];
extern float charge_gain[8];
// Per-holder DCIR contact-resistance offset (holder springs + PCB trace),
// characterized with a reference cell of known IR and subtracted from raw DCIR
// in the scheduler. Defaults to 0 (no-op) until characterized.
extern float holder_contact_mOhm[8];          // mean offset per holder
extern float holder_contact_spread_mOhm[8];   // +/- spread across re-seats (trust indicator)
void requestCalibration(uint8_t kind);   // 1=cur_zero 2=cur_gain 3=temp_offset 4=charge_zero
bool calibrationActive();                // queued OR mid blocking routine (Reset Unit waits on this)
void calibrationTick();                  // call from loop() EVERY pass, not only when pending:
                                         // kind 2 (current gain) is a non-blocking sweep that
                                         // advances one sample per call. Kinds 1/3/4 still run
                                         // inline (instant, ~1 s, ~9 s respectively).
void nvsLoadCalibration();               // call once at boot
// Record one holder-characterization sample (raw DCIR of a known-IR reference
// cell sitting in `holder`): fetches the reference IR, updates the running
// mean/spread over re-seats, persists, and posts to the dashboard.
void recordHolderSample(uint8_t holder, float measured_dcir_mOhm);
// Coulombic charge-gain cross-check: given a bay's measured discharge capacity
// and the raw (offset-corrected) charge capacity integrated over the SAME empty->
// full window, compute charge_gain[bay] = (discharge_mAh / CE) / rawCharge_mAh,
// sanity-clamp it, persist, and post. Rejects implausible fits (keeps old gain).
void recordChargeGain(uint8_t bay, float discharge_mAh, float rawCharge_mAh);
bool chargeGainCalActive();              // any bay mid charge-gain cal cycle (Reset Unit waits on this)
