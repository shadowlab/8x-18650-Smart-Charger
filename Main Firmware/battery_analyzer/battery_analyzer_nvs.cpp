/*
 * 8-Cell Li-Ion Battery Analyzer — Non-Volatile Storage Module
 * ------------------------------------------------------------
 * Persists each slot's identity, parameters, and in-flight test progress to
 * the ESP32-S3's NVS flash partition (via the Arduino Preferences library) so
 * they survive a reboot or power loss. The scheduler composes a CellPersist
 * record and hands it here; this module only reads/writes opaque blobs.
 *
 * Keying: one blob per slot under keys "c0".."c7" in namespace "bacells".
 * A magic marker validates a record before it is trusted on load.
 *
 * RECORD COMPATIBILITY — read this before changing CellPersist or CellPhase.
 * A stored record is trusted when the magic matches AND the byte count matches
 * sizeof(CellPersist). That catches a struct that grows or shrinks, but NOT a
 * same-size change of meaning. The dangerous one is `phase`: it holds a raw
 * CellPhase value, so inserting an entry anywhere but the END of that enum
 * shifts every later value. Size and magic both still match, and a cell that
 * was resting would resume as something else entirely.
 *
 * That used to require a reflash, where NVS was often erased anyway. With HTTP
 * OTA it can now reach a running unit with cells in it, so:
 *
 *     BUMP PERSIST_VERSION whenever CellPersist OR CellPhase changes.
 *
 * The version and sizeof are folded into the magic, so a bump invalidates every
 * stored record and the slots come back as idle rather than as garbage. Losing
 * in-flight progress on an update is the correct outcome; resuming into a
 * misinterpreted phase is not.
 *
 * Flash wear: the scheduler is responsible for *when* to store (on change and
 * on a slow timer), not this module. Preferences/NVS provides wear-levelling.
 */

#include <Preferences.h>
#include "battery_analyzer.h"

static Preferences   prefs;
static const char*   NS = "bacells";

// Bump on ANY change to CellPersist or to the CellPhase enum. See above.
//
// v2: CellPhase gained PH_STORAGE_CHARGE, since renamed PH_CLOSING_CHARGE when
//     the closing charge's target moved from storage SoC to ~75%. A rename does
//     not change the stored value, so that part needed no bump of its own.
// v3: CellPhase gained PH_CLOSE_VERIFY, the 60 s open-circuit settle after the
//     closing charge.
// v4: CellPersist gained `state` and `dcir_mOhm`, so a bay that FINISHED before a
//     power loss comes back finished -- tile, LEDs and fault intact -- instead of
//     idle and asking to be re-scanned. The struct grew, so records written by v3
//     fail validation: cells in the rig at flash time come back UNCONFIGURED and
//     need scanning once. Flash with the rig empty to avoid that.
//
// Both were APPENDED, so every pre-existing code kept its value and, strictly,
// an old record could still be read correctly. The bump happens anyway because
// the rule above is about the ENUM CHANGING, not about whether values moved:
// deciding case by case is exactly the judgement call that eventually gets made
// wrong, and the cost of being wrong is a cell resuming into the wrong phase.
// Losing in-flight progress on an update is the cheaper failure.
#define PERSIST_VERSION 4

// Layout-sensitive marker: base ^ version ^ struct size. Records written by a
// build with a different version or struct size fail validation and are
// ignored, so the slot starts clean instead of resuming from a record whose
// fields no longer mean what they did when it was written.
static const uint32_t PERSIST_MAGIC =
    0xB17C0DE1u ^ ((uint32_t)PERSIST_VERSION << 16) ^ (uint32_t)sizeof(CellPersist);

static bool          ready = false;

static void keyFor(uint8_t n, char* out) {   // out must hold >=4 chars
  out[0] = 'c';
  out[1] = '0' + (n & 7);
  out[2] = 0;
}

void nvsInit() {
  ready = prefs.begin(NS, false);            // read/write namespace
  if (!ready) DBG(DBG_INFO, "[nvs] Preferences.begin failed\n");
}

bool nvsLoad(uint8_t n, CellPersist* out) {
  if (n > 7 || !out || !ready) return false;
  char k[4]; keyFor(n, k);
  size_t got = prefs.getBytes(k, out, sizeof(CellPersist));
  if (got == 0) return false;                       // no record: normal, silent
  if (got != sizeof(CellPersist)) {
    // Written by a build with a different struct size. Say so -- after an OTA
    // this is expected and explains why slots came back idle, but if it shows
    // up unexpectedly it means something else is writing this namespace.
    DBG(DBG_INFO, "[nvs] slot %u: record is %u bytes, expected %u -- ignored\n",
                  n + 1, (unsigned)got, (unsigned)sizeof(CellPersist));
    return false;
  }
  if (out->magic != PERSIST_MAGIC) {
    DBG(DBG_INFO, "[nvs] slot %u: record magic 0x%08X != 0x%08X "
                  "(PERSIST_VERSION bumped?) -- ignored\n",
                  n + 1, (unsigned)out->magic, (unsigned)PERSIST_MAGIC);
    return false;
  }
  return true;
}

void nvsStore(uint8_t n, const CellPersist* in) {
  if (n > 7 || !in || !ready) return;
  char k[4]; keyFor(n, k);
  CellPersist rec = *in;
  rec.magic = PERSIST_MAGIC;
  prefs.putBytes(k, &rec, sizeof(CellPersist));
}

void nvsErase(uint8_t n) {
  if (n > 7 || !ready) return;
  char k[4]; keyFor(n, k);
  prefs.remove(k);
}
