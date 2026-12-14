/*
 * 8-Cell Li-Ion Battery Analyzer — Standalone Result History
 * ----------------------------------------------------------
 * STANDALONE builds only. In a dashboard build a completed phase becomes a
 * history row in MariaDB, INSERTed by update_unit_data.php from the telemetry
 * post that markInsert() queued. With no database, the same event is recorded
 * here instead: a small per-bay ring buffer in NVS.
 *
 * Why NVS rather than SPIFFS or an SD card: NVS already holds the cell records
 * and the calibration vectors, it lives outside the app partition so an OTA
 * update does not disturb it, it provides wear-levelling, and it needs no extra
 * hardware. The cost is capacity -- this is deliberately a short history
 * (RESULT_RING_PER_BAY rows per bay), not a log. An operator who needs the full
 * record dumps CSV from the console and keeps it on the host.
 *
 * Keying: one blob per bay under "r0".."r7" in namespace "baresults". Each blob
 * is a RingBlob: a magic marker, a write cursor, a count, and a fixed array of
 * CellResult. Fixed-size means a push is a single read-modify-write of one
 * bay's blob rather than a key per row, which keeps the NVS entry count flat
 * no matter how many cycles the unit runs.
 *
 * RECORD COMPATIBILITY: the magic folds in RESULTS_VERSION and
 * sizeof(RingBlob), exactly as battery_analyzer_nvs.cpp does for CellPersist
 * and for the same reason. Bump RESULTS_VERSION on ANY change to CellResult or
 * to the meaning of its fields. A stale blob is discarded and the bay starts
 * with an empty history -- losing old results on a struct change is correct;
 * showing the operator numbers whose fields have shifted meaning is not.
 *
 * Failure policy: every entry point degrades to a no-op if NVS is unavailable,
 * and resultsGet() reports false rather than handing back a partially filled
 * struct. A result history is a convenience, never an interlock: nothing in the
 * safety path reads it, so a flash problem here must not be able to stop a
 * cycle or mask a fault.
 */

#include "battery_analyzer.h"

#if STANDALONE

#include <Arduino.h>
#include <Preferences.h>
#include <string.h>
#include <time.h>

static Preferences  prefs;
static const char*  NS = "baresults";

// Bump on ANY change to CellResult. See the note above.
#define RESULTS_VERSION 1

struct RingBlob {
  uint32_t   magic;
  uint8_t    head;                          // index the NEXT push writes to
  uint8_t    count;                         // rows valid, saturating at the ring size
  uint8_t    pad[2];                        // keep the array 4-byte aligned
  CellResult row[RESULT_RING_PER_BAY];
};

static const uint32_t RESULTS_MAGIC =
    0x8A77C0DEu ^ ((uint32_t)RESULTS_VERSION << 16) ^ (uint32_t)sizeof(RingBlob);

static bool ready = false;

static void keyFor(uint8_t n, char* out) {  // out must hold >= 4 chars
  out[0] = 'r';
  out[1] = (char)('0' + n);
  out[2] = 0;
}

// Read one bay's ring. Returns false (and leaves *out zeroed with a correct
// magic) when there is no usable blob, so callers never branch on three cases.
static bool ringLoad(uint8_t n, RingBlob* out) {
  memset(out, 0, sizeof(*out));
  out->magic = RESULTS_MAGIC;
  if (!ready || n > 7) return false;

  char key[4];
  keyFor(n, key);
  if (!prefs.begin(NS, true)) return false;        // read-only
  size_t sz = prefs.getBytesLength(key);
  bool   ok = false;
  if (sz == sizeof(RingBlob)) {
    RingBlob tmp;
    if (prefs.getBytes(key, &tmp, sizeof(tmp)) == sizeof(tmp) &&
        tmp.magic == RESULTS_MAGIC &&
        tmp.head < RESULT_RING_PER_BAY &&
        tmp.count <= RESULT_RING_PER_BAY) {
      // head/count are bounds-checked as well as the magic: a blob that passes
      // the magic but carries an out-of-range cursor would index past row[],
      // and a corrupt byte is a cheaper explanation than it sounds.
      memcpy(out, &tmp, sizeof(tmp));
      ok = true;
    }
  }
  prefs.end();
  return ok;
}

static bool ringStore(uint8_t n, const RingBlob* in) {
  if (!ready || n > 7) return false;
  char key[4];
  keyFor(n, key);
  if (!prefs.begin(NS, false)) return false;       // read-write
  size_t w = prefs.putBytes(key, in, sizeof(*in));
  prefs.end();
  return w == sizeof(*in);
}

void resultsInit() {
  // Probe the namespace once so later calls can fail fast instead of each
  // retrying a broken partition. Opening read-write creates it if absent.
  if (prefs.begin(NS, false)) {
    prefs.end();
    ready = true;
  } else {
    ready = false;
    consolePrintf("[results] NVS namespace '%s' unavailable -- result history "
                  "disabled for this boot (cycling is unaffected)\n", NS);
    return;
  }

  uint8_t bays = 0, rows = 0;
  for (uint8_t n = 0; n < 8; n++) {
    RingBlob b;
    if (ringLoad(n, &b) && b.count) { bays++; rows = (uint8_t)(rows + b.count); }
  }
  consolePrintf("[results] history ready: %u row(s) across %u bay(s), %u per bay max\n",
                (unsigned)rows, (unsigned)bays, (unsigned)RESULT_RING_PER_BAY);
}

void resultsPush(uint8_t cell, const CellResult* r) {
  if (!ready || cell > 7 || !r) return;

  RingBlob b;
  ringLoad(cell, &b);            // a miss gives a correctly-initialised empty ring

  b.row[b.head] = *r;
  b.head  = (uint8_t)((b.head + 1) % RESULT_RING_PER_BAY);
  if (b.count < RESULT_RING_PER_BAY) b.count++;

  if (!ringStore(cell, &b)) {
    consolePrintf("[results] bay %u: NVS write failed, result not kept\n",
                  (unsigned)(cell + 1));
    return;
  }
  consolePrintf("[results] bay %u: recorded %s -- %.0f mAh, %.1f mOhm, "
                "%.3f Wh in / %.3f Wh out, %lus, fault %u (%u row(s) held)\n",
                (unsigned)(cell + 1),
                r->kind == 2 ? "charge" : r->kind == 5 ? "discharge" : "recharge",
                (double)r->capacity_mAh, (double)r->dcir_mOhm,
                (double)r->energyChargeWh, (double)r->energyDischargeWh,
                (unsigned long)r->elapsedSec, (unsigned)r->faultCode,
                (unsigned)b.count);
}

uint8_t resultsCount(uint8_t cell) {
  if (cell > 7) return 0;
  RingBlob b;
  if (!ringLoad(cell, &b)) return 0;
  return b.count;
}

// idx 0 = most recent. Walks backwards from the write cursor, so the caller
// never has to know where the ring wrapped.
bool resultsGet(uint8_t cell, uint8_t idx, CellResult* out) {
  if (cell > 7 || !out) return false;
  RingBlob b;
  if (!ringLoad(cell, &b)) return false;
  if (idx >= b.count) return false;
  uint8_t slot = (uint8_t)((b.head + RESULT_RING_PER_BAY - 1 - idx) % RESULT_RING_PER_BAY);
  *out = b.row[slot];
  return true;
}

// cell == 8 clears every bay.
void resultsClear(uint8_t cell) {
  if (!ready) return;
  if (cell == 8) {
    for (uint8_t n = 0; n < 8; n++) resultsClear(n);
    consolePrintf("[results] cleared all bays\n");
    return;
  }
  if (cell > 7) return;
  RingBlob b;
  memset(&b, 0, sizeof(b));
  b.magic = RESULTS_MAGIC;
  if (ringStore(cell, &b))
    consolePrintf("[results] bay %u history cleared\n", (unsigned)(cell + 1));
}

static const char* kindName(uint8_t k) {
  switch (k) {
    case 2:  return "charge";
    case 5:  return "discharge";
    case 6:  return "recharge";
    default: return "unknown";
  }
}

// CSV to the console, newest row first within each bay. Column names are spelled
// out so a pasted dump is self-describing in a spreadsheet months later.
void resultsDumpCsv() {
  consolePrintf("bay,idx,when,time_is_wallclock,kind,elapsed_s,capacity_mAh,"
                "dcir_mOhm,init_v,final_v,peak_c,wh_in,wh_out,fault\n");
  uint32_t total = 0;
  for (uint8_t n = 0; n < 8; n++) {
    uint8_t cnt = resultsCount(n);
    for (uint8_t i = 0; i < cnt; i++) {
      CellResult r;
      if (!resultsGet(n, i, &r)) continue;
      char when[24];
      if (r.epochValid) {
        time_t t = (time_t)r.uptimeSec;
        struct tm tmv;
        if (localtime_r(&t, &tmv)) strftime(when, sizeof(when), "%Y-%m-%d %H:%M:%S", &tmv);
        else snprintf(when, sizeof(when), "%lu", (unsigned long)r.uptimeSec);
      } else {
        // Not a timestamp: seconds of uptime at the moment the phase ended.
        snprintf(when, sizeof(when), "+%lus", (unsigned long)r.uptimeSec);
      }
      consolePrintf("%u,%u,%s,%u,%s,%lu,%.1f,%.1f,%.3f,%.3f,%.1f,%.4f,%.4f,%u\n",
                    (unsigned)(n + 1), (unsigned)i, when,
                    (unsigned)(r.epochValid ? 1 : 0), kindName(r.kind),
                    (unsigned long)r.elapsedSec, (double)r.capacity_mAh,
                    (double)r.dcir_mOhm, (double)r.initV, (double)r.finalV,
                    (double)r.peakT, (double)r.energyChargeWh,
                    (double)r.energyDischargeWh, (unsigned)r.faultCode);
      total++;
    }
  }
  consolePrintf("# %lu row(s)\n", (unsigned long)total);
}

#endif  // STANDALONE
