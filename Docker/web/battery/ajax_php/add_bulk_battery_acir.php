<?php
	// add_bulk_battery_acir.php
	// Batch-log manual ACIR (1 kHz AC internal resistance) readings.
	//
	// The single-reading sibling is insert_acir.php, driven by the "Enter ACIR"
	// button on a module tile. This one takes a pasted block, for the normal
	// workflow of measuring a tray of cells with a handheld meter and typing the
	// numbers in afterwards.
	//
	// POST params (JSON-encoded arrays, index-parallel):
	//   BatteryBarcodes — cell identities
	//   ACIRmOhm        — integer milliohms per cell
	//   MeasuredAt      — optional ISO datetime per cell; blank = now
	//   Notes           — optional free text per cell; blank = NULL
	//
	// Response: JSON array of per-line result strings, same shape as the other
	// bulk endpoints so the page can print them straight into the warning panel.
	//
	// Each row is validated and reported independently: one bad barcode or a
	// value outside the sanity window does NOT abort the batch. Typing thirty
	// readings and losing all of them to a typo on line 12 would be worse than
	// the partial insert, and every skipped line is named in the response.
	session_start();
	include "./ajax_php_session_user.php";

	if (
		!isset($_POST['BatteryBarcodes']) || empty($_POST['BatteryBarcodes']) ||
		!isset($_POST['ACIRmOhm'])        || empty($_POST['ACIRmOhm'])
	) {
		echo json_encode(array("ERROR: missing barcode or ACIR data"));
		return;
	}

	$databaseConnection = $databaseConnect->getSqlConnection();

	$batteryBarcodes = json_decode(stripslashes($_POST['BatteryBarcodes']));
	$acirValues      = json_decode(stripslashes($_POST['ACIRmOhm']));
	$measuredAtList  = isset($_POST['MeasuredAt']) ? json_decode(stripslashes($_POST['MeasuredAt'])) : array();
	$notesList       = isset($_POST['Notes'])      ? json_decode(stripslashes($_POST['Notes']))      : array();

	if (!is_array($batteryBarcodes) || !is_array($acirValues)) {
		echo json_encode(array("ERROR: malformed request"));
		return;
	}

	$outputReport = array();
	$added = 0;
	$i = 0;

	foreach ($batteryBarcodes as $batteryBarcode) {
		$batteryBarcode = trim($batteryBarcode);
		if ($batteryBarcode === "") { $i++; continue; }

		$barcodeSql = mysqli_real_escape_string($databaseConnection, stripslashes($batteryBarcode));
		$acir = isset($acirValues[$i]) ? (int) $acirValues[$i] : 0;

		// Same sanity window as insert_acir.php. Healthy 18650s run ~15-30 mOhm,
		// worn ones up to ~100; above 500 is a measurement error or a cell that
		// shouldn't be graded from one reading. Kept identical to the single-entry
		// path on purpose -- two different windows would mean the same reading is
		// accepted or rejected depending on which screen you typed it into.
		if ($acir <= 0 || $acir > 500) {
			array_push($outputReport, "Battery Barcode: " . $batteryBarcode . " ACIR " . $acir . " out of range (1-500) - skipped");
			$i++;
			continue;
		}

		// Confirm the barcode belongs to this user before logging, so a typo
		// can't create an orphan log row.
		$arrayBatteryCheck = $databaseConnect->getSqlTableData(
			"SELECT BatteryID FROM tblbattery WHERE `BatteryBarcode` = '$barcodeSql' AND `UserID` = $userID"
		);
		if (empty($arrayBatteryCheck)) {
			array_push($outputReport, "Battery Barcode: " . $batteryBarcode . " not found - skipped");
			$i++;
			continue;
		}

		// Optional per-row measurement timestamp, for readings taken earlier and
		// typed in later. Unparseable values fall back to now rather than
		// rejecting the row -- the reading itself is still worth keeping.
		$measuredAt = "NOW()";
		if (isset($measuredAtList[$i]) && trim($measuredAtList[$i]) !== "") {
			$ts = strtotime(trim($measuredAtList[$i]));
			if ($ts !== false) {
				$measuredAt = "'" . date('Y-m-d H:i:s', $ts) . "'";
			} else {
				array_push($outputReport, "Battery Barcode: " . $batteryBarcode . " unreadable date, used current time");
			}
		}

		$notes = "NULL";
		if (isset($notesList[$i]) && trim($notesList[$i]) !== "") {
			$n = mysqli_real_escape_string($databaseConnection, stripslashes(substr(trim($notesList[$i]), 0, 255)));
			$notes = "'$n'";
		}

		$logID = $databaseConnect->insertSqlTableData(
			"INSERT INTO tblacirlog (UserID, BatteryBarcode, ACIR_mOhm, MeasuredAt, Notes) " .
			"VALUES ($userID, '$barcodeSql', $acir, $measuredAt, $notes)"
		);

		if (!empty($logID)) {
			// Refresh the cached most-recent value so tiles and the cell report
			// pick it up without a lookup, exactly as insert_acir.php does.
			$databaseConnect->updateSqlTableData(
				"UPDATE tblcdmoduleview SET " .
				"  LastACIR_mOhm       = $acir, " .
				"  LastACIR_MeasuredAt = $measuredAt " .
				"WHERE BatteryBarcode = '$barcodeSql'"
			);
			array_push($outputReport, "Battery Barcode: " . $batteryBarcode . " ACIR " . $acir . " mOhm added");
			$added++;
		} else {
			array_push($outputReport, "Battery Barcode: " . $batteryBarcode . " ERROR Database");
		}
		$i++;
	}

	array_push($outputReport, "--- " . $added . " of " . count($batteryBarcodes) . " reading(s) added ---");
	echo json_encode($outputReport);
?>
