<?php
// events_module.php
//
// Server-Sent Events endpoint that streams two payloads to the dashboard:
//
//   event: module_view  → same JSON as get_module_view.php
//   event: unit_data    → same JSON as get_unit_data.php
//
// Server-side polls tblcdmoduleview + tblcdunit every ~250ms and emits an
// event only when the payload's content has changed (compared via hash).
// A keepalive comment is sent every 15s so proxies don't time out idle
// connections.
//
// Browser opens this with:
//   new EventSource('./ajax_php/events_module.php?CDUnitID=N')
// and dispatches to the existing render*() functions.
//
// Notes / caveats:
//   - This script disables max_execution_time (long-running). On Apache+
//     mod_php / PHP-FPM, one open SSE stream ties up one worker. Fine for
//     a single-user LAN dashboard; would need rethinking for many users.
//   - Output buffering is disabled and we flush explicitly after every
//     event so the browser sees changes immediately (rather than waiting
//     for PHP's output buffer to fill).
//   - Disconnect detection: connection_aborted() returns true once the
//     browser closes the tab; we exit the loop and free the worker.

session_start();
include "./ajax_php_session_user.php";

// CRITICAL: release the session write-lock immediately after auth.
//
// PHP's default file-based session handler takes an exclusive write
// lock on the session file from session_start() until the script ends.
// For a long-running SSE stream, that lock is held for the entire
// duration of the open tab — which blocks EVERY OTHER request from
// the same browser session (button clicks, polling, etc.). The user-
// visible symptom is "the dashboard works but clicking anything hangs
// in 'pending' state forever".
//
// session_write_close() releases the lock immediately while leaving
// $_SESSION readable for the rest of this script. We just finished
// the include that consumed $_SESSION for auth, so this is safe.
session_write_close();

// CDUnitID via GET (EventSource is GET-only — no POST option).
if (!isset($_GET['CDUnitID']) || empty($_GET['CDUnitID'])) {
	http_response_code(400);
	echo "CDUnitID required";
	exit;
}

$databaseConnection = $databaseConnect->getSqlConnection();
$CDUnitID = (int) $_GET['CDUnitID'];

// SSE-required headers
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');
header('X-Accel-Buffering: no'); // disables nginx proxy buffering if present
// Tell mod_deflate not to compress this response. Gzip compression
// requires buffering bytes until the chunk boundary, which holds SSE
// events back until many seconds of data accumulate — the browser
// sees the events arrive in big bursts instead of as they're emitted.
// Setting "no-gzip" disables compression; tagging the request as a
// long-running stream prevents Apache's other modules (mod_filter)
// from re-introducing buffering.
header('Content-Encoding: none');
if (function_exists('apache_setenv')) {
	apache_setenv('no-gzip', '1');
	apache_setenv('dont-vary', '1');
}

// Aggressive output flushing: kill all PHP output buffers and disable
// further buffering so writes go straight to the socket.
@ini_set('zlib.output_compression', '0');
@ini_set('output_buffering', '0');
@ini_set('implicit_flush', '1');
while (ob_get_level() > 0) { ob_end_flush(); }
ob_implicit_flush(true);

// Long-running script — disable the default execution timeout.
@set_time_limit(0);
ignore_user_abort(false); // we want connection_aborted() to be detectable

function sse_emit($eventName, $payload) {
	// Apache+mod_php holds output in a chunked-transfer buffer that
	// doesn't flush until it has ~4KB to send. For SSE that means
	// small events get stuck for seconds waiting for the buffer to
	// fill. Padding each emit with ~2KB of ignored comment bytes
	// forces Apache to flush immediately, giving us real-time delivery.
	// The browser silently drops comment lines starting with ':'.
	echo "event: " . $eventName . "\n";
	echo "data: " . $payload . "\n";
	echo ": " . str_repeat('x', 2048) . "\n\n";
	@flush();
}

// One-time large padding right after headers — primes any pre-allocated
// output buffer (some Apache builds reserve a chunk before sending the
// first byte downstream). After this, every subsequent emit has its own
// 2KB padding which keeps the buffer empty.
echo ": " . str_repeat('x', 4096) . "\n\n";
@flush();

// Initial hello so the client knows the stream is alive even before the
// first DB query completes.
sse_emit('hello', json_encode(['CDUnitID' => $CDUnitID, 'ts' => time()]));

$lastModuleViewHash = '';
$lastUnitDataHash = '';
// ACIR resolution state, carried across loop iterations (see the module_view
// block below). $acirLatest is the resolved map; $lastAcirBarcodeKey lets us
// re-query only when the set of barcodes on the unit changes.
$acirLatest = array();
$lastAcirBarcodeKey = null;
// Barcodes that resolve to a usable cell type. Same cache key as the ACIR map,
// since both are keyed on the set of barcodes currently on the unit.
$knownBarcodes = array();

$lastKeepaliveTime = time();
$lastUnitDataEmitTime = 0;  // top-level, not a misplaced `static` in the loop
$forceInitial = true; // emit current state immediately on connect

while (true) {
	if (connection_aborted()) {
		break;
	}

	// --- module_view payload ---
	$arrayModuleView = $databaseConnect->getSqlTableData(
		"SELECT * FROM tblcdmoduleview WHERE CDUnitID = $CDUnitID ORDER BY CDModuleViewID ASC"
	);

	// Resolve ACIR from tblacirlog, mirroring get_module_view.php.
	//
	// This is the path that actually feeds the tiles: the page opens an
	// EventSource here and this loop pushes rows every ~250 ms.
	// get_module_view.php is only the initial/fallback fetch, so a fix applied
	// there alone is invisible in normal operation -- which is exactly what
	// happened when the ACIR resolution was first added.
	//
	// Why resolve at all: tblcdmoduleview.LastACIR_mOhm is a cache written with
	// "WHERE BatteryBarcode = ...", which matches nothing when the reading is
	// entered in bulk with the cells out of the rig. tblacirlog is the real
	// record, so the value follows the barcode into whichever bay it lands in.
	//
	// Cost control: this loop runs ~4x/second, so the lookup is skipped unless
	// the set of barcodes on the unit has actually changed. Steady-state adds
	// nothing; it re-queries only when a cell is inserted, scanned or removed.
	if (!empty($arrayModuleView)) {
		$barcodes = array();
		foreach ($arrayModuleView as $row) {
			$bc = isset($row["BatteryBarcode"]) ? trim($row["BatteryBarcode"]) : "";
			if ($bc !== "") $barcodes[$bc] = $bc;
		}
		ksort($barcodes);
		$barcodeKey = implode(",", $barcodes);

		if ($barcodeKey !== $lastAcirBarcodeKey) {
			$lastAcirBarcodeKey = $barcodeKey;
			$acirLatest = array();
			$knownBarcodes = array();
			if (!empty($barcodes)) {
				$escaped = array();
				foreach ($barcodes as $bc) {
					$escaped[] = mysqli_real_escape_string($databaseConnection, $bc);
				}
				$inList = "'" . implode("','", $escaped) . "'";
				// Oldest-first so the loop keeps the newest per barcode. Sorting
				// by MeasuredAt rather than insert id means a backdated reading
				// typed in later does not displace a more recent measurement.
				$arrayACIR = $databaseConnect->getSqlTableData(
					"SELECT BatteryBarcode, ACIR_mOhm, MeasuredAt FROM tblacirlog " .
					"WHERE UserID = $userID AND BatteryBarcode IN ($inList) " .
					"ORDER BY MeasuredAt ASC, ACIRLogID ASC"
				);
				if (!empty($arrayACIR)) {
					foreach ($arrayACIR as $a) $acirLatest[$a["BatteryBarcode"]] = $a;
				}

				// Which of these barcodes the firmware would accept.
				//
				// The device sets cells[].noMatch when get_cell_params.php answers
				// <ERROR_NOT_FOUND>, but that flag never leaves the firmware -- it
				// is not in the telemetry payload and has no column here. Rather
				// than add a field, a column and a migration for a colour, resolve
				// the same condition from data the dashboard already has.
				//
				// The criteria below MIRROR get_cell_params.php exactly and must be
				// kept in step with it: barcode owned by this user, joined to an
				// APPROVED type, and that type carrying a non-empty cut-off
				// voltage. The last one is easy to miss -- cut-off is optional when
				// a type is created, so a barcode can match a real approved type
				// and still be rejected by the firmware.
				$arrayKnown = $databaseConnect->getSqlTableData(
					"SELECT b.BatteryBarcode FROM tblbattery b " .
					"JOIN tblbatterytype t ON b.BatteryTypeID = t.BatteryTypeID " .
					"WHERE b.UserID = $userID AND b.BatteryBarcode IN ($inList) " .
					"AND t.BatteryTypeApproved = 1 " .
					"AND t.BatteryCutOffVoltage IS NOT NULL AND t.BatteryCutOffVoltage <> ''"
				);
				if (!empty($arrayKnown)) {
					foreach ($arrayKnown as $b) $knownBarcodes[$b["BatteryBarcode"]] = true;
				}
			}
		}

		foreach ($arrayModuleView as $k => $row) {
			$bc = isset($row["BatteryBarcode"]) ? trim($row["BatteryBarcode"]) : "";
			if ($bc !== "" && isset($acirLatest[$bc])) {
				$arrayModuleView[$k]["LastACIR_mOhm"]       = $acirLatest[$bc]["ACIR_mOhm"];
				$arrayModuleView[$k]["LastACIR_MeasuredAt"] = $acirLatest[$bc]["MeasuredAt"];
			}
			// Derived, not stored: a barcode is on the bay but it does not resolve
			// to a usable cell type, so the firmware is showing "No Matching Cell".
			// Only meaningful while the bay is still awaiting a scan (CS 1); once a
			// cycle starts the barcode was obviously accepted.
			$arrayModuleView[$k]["UnknownBarcode"] =
				($bc !== "" && (int)$row["CycleState"] === 1 && !isset($knownBarcodes[$bc])) ? 1 : 0;
		}
	}

	if (!empty($arrayModuleView)) {
		$json = json_encode($arrayModuleView);
		$hash = md5($json);
		if ($forceInitial || $hash !== $lastModuleViewHash) {
			sse_emit('module_view', $json);
			$lastModuleViewHash = $hash;
		}
	}

	// --- unit_data payload (mirror of get_unit_data.php) ---
	$arrayUnitData = $databaseConnect->getSqlTableData(
		"SELECT AmbientTemperature, LastCommunicationTime AS LastCommRaw, " .
		"TIMESTAMPDIFF(SECOND, LastCommunicationTime, NOW()) AS LastCommunicationTime " .
		"FROM tblcdunit WHERE CDUnitID = $CDUnitID"
	);
	if (!empty($arrayUnitData)) {
		if ($arrayUnitData[0]["LastCommRaw"] === null) {
			$arrayUnitData[0]["LastCommunicationTime"] = 999999;
		} else {
			$secs = (int) $arrayUnitData[0]["LastCommunicationTime"];
			if ($secs < 0) $secs = 0;
			$arrayUnitData[0]["LastCommunicationTime"] = $secs;
		}
		unset($arrayUnitData[0]["LastCommRaw"]);
		// Note: LastCommunicationTime is a "seconds-since" counter that
		// ticks every second the device is silent. To avoid emitting an
		// event every single second (which would defeat the diff
		// optimization), we hash the OTHER fields and only emit when
		// they change, or every 5s for the LastCommunicationTime.
		$stableForHash = $arrayUnitData[0];
		unset($stableForHash['LastCommunicationTime']);
		$hash = md5(json_encode($stableForHash));
		$now = time();
		if ($forceInitial || $hash !== $lastUnitDataHash || ($now - $lastUnitDataEmitTime) >= 5) {
			sse_emit('unit_data', json_encode($arrayUnitData));
			$lastUnitDataHash = $hash;
			$lastUnitDataEmitTime = $now;
		}
	}

	$forceInitial = false;

	// Keepalive comment every ~15s so idle proxies don't close the
	// connection. SSE comment lines start with ':' and are ignored by
	// the browser EventSource API.
	$now = time();
	if ($now - $lastKeepaliveTime >= 15) {
		echo ": keepalive " . $now . "\n";
		echo ": " . str_repeat('x', 2048) . "\n\n";
		@flush();
		$lastKeepaliveTime = $now;
	}

	// 250ms server-side poll.
	usleep(250000);
}
