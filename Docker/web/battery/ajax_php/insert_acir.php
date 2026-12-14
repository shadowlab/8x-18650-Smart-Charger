<?php
	// insert_acir.php
	// Log a single manual ACIR (1 kHz AC internal resistance) reading for a cell,
	// then update the cached most-recent value on tblcdmoduleview so the tile
	// display and cell report see it immediately.
	//
	// POST params:
	//   barcode     — required, cell identity
	//   acir_mohm   — required, integer milliohms (0 < value <= 500)
	//   measured_at — optional, ISO datetime string; defaults to NOW()
	//   notes       — optional, free text (<=255 chars)
	//
	// Response:
	//   OK|<ACIRLogID>            — success, returns the new log row id
	//   <ERROR_MISSING_DATA>      — barcode or acir_mohm not provided
	//   <ERROR_OUT_OF_RANGE>      — acir_mohm outside sanity window
	//   <ERROR_BATTERY_NOT_FOUND> — barcode isn't in tblbattery for this user
	//   <ERROR_DATABASE>          — insert or update failed

	include "./ajax_php_session_user.php";   // provides $databaseConnect + $userID

	if (
		!isset($_POST['barcode'])    || $_POST['barcode']    === "" ||
		!isset($_POST['acir_mohm'])  || $_POST['acir_mohm']  === ""
	) {
		echo "<ERROR_MISSING_DATA>";
		return;
	}

	$databaseConnection = $databaseConnect->getSqlConnection();

	$barcode = mysqli_real_escape_string($databaseConnection, stripslashes(trim($_POST['barcode'])));
	$acir    = (int) $_POST['acir_mohm'];

	// Sanity range: healthy 18650s run ~15-30 mΩ, worn ones up to ~100, above
	// 500 is either a measurement error or a genuinely dead cell that shouldn't
	// be graded from a single reading. 0 is nonsensical.
	if ($acir <= 0 || $acir > 500) {
		echo "<ERROR_OUT_OF_RANGE>";
		return;
	}

	// Optional: user-supplied measurement timestamp (for entries taken earlier
	// and typed in after the fact). Fall back to NOW() if absent or unparseable.
	$measuredAt = "NOW()";
	if (isset($_POST['measured_at']) && $_POST['measured_at'] !== "") {
		$ts = strtotime($_POST['measured_at']);
		if ($ts !== false) {
			$measuredAt = "'" . date('Y-m-d H:i:s', $ts) . "'";
		}
	}

	// Optional free-text notes (truncated to column width).
	$notes = "NULL";
	if (isset($_POST['notes']) && $_POST['notes'] !== "") {
		$n = mysqli_real_escape_string($databaseConnection, stripslashes(substr($_POST['notes'], 0, 255)));
		$notes = "'$n'";
	}

	// Confirm the barcode belongs to this user before logging (prevents typo'd
	// barcodes silently creating orphan log rows).
	$check = $databaseConnect->getSqlTableData(
		"SELECT BatteryID FROM tblbattery " .
		"WHERE BatteryBarcode = '$barcode' AND UserID = $userID LIMIT 1"
	);
	if (empty($check)) {
		echo "<ERROR_BATTERY_NOT_FOUND>";
		return;
	}

	// Insert the log row. insertSqlTableData executes the INSERT and returns the
	// new row's AUTO_INCREMENT id (or dies on failure with mysqli_error).
	$logID = $databaseConnect->insertSqlTableData(
		"INSERT INTO tblacirlog (UserID, BatteryBarcode, ACIR_mOhm, MeasuredAt, Notes) " .
		"VALUES ($userID, '$barcode', $acir, $measuredAt, $notes)"
	);
	if (!$logID) {
		echo "<ERROR_DATABASE>";
		return;
	}

	// Update the cache on tblcdmoduleview so tiles and reports see it without
	// a lookup. All rows for this barcode (there may be more than one over
	// time as the cell is retested in different bays).
	$databaseConnect->updateSqlTableData(
		"UPDATE tblcdmoduleview SET " .
		"  LastACIR_mOhm       = $acir, " .
		"  LastACIR_MeasuredAt = $measuredAt " .
		"WHERE BatteryBarcode = '$barcode'"
	);

	echo "OK|$logID";
?>
