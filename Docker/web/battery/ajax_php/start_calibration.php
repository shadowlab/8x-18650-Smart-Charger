<?php
	// start_calibration.php
	// Receives a calibration trigger from the dashboard. The unit's next
	// telemetry poll will see PendingCalibration and emit the 21xx/22xx/23xx/25xx
	// code that tells the firmware which routine to run. Reference value is
	// stored for the device to fetch via get_calibration_request.php.
	//   Kind: 1 = current zero, 2 = current gain, 3 = temp offset, 4 = charge zero
	//   Reference required for kinds 2 and 3 (current in A, temp in C).
	//   Kinds 1 and 4 take no reference (measured with no external stimulus).
	session_start();
	include "./ajax_php_session_user.php";
	if (
		!isset($_POST['CDUnitID']) || empty($_POST['CDUnitID']) ||
		!isset($_POST['Kind'])
	) {
		echo "E4"; // ERROR: missing inputs
		exit;
	}
	$CDUnitID = (int) $_POST['CDUnitID'];
	$kind     = (int) $_POST['Kind'];
	if ($kind < 1 || $kind > 4) {
		echo "E3"; // ERROR: bad kind
		exit;
	}
	// Kinds 1 (current zero) and 4 (charge zero) are measured with no external
	// stimulus, so they carry no reference -- store NULL like current zero does.
	$ref = ($kind == 1 || $kind == 4) ? "NULL" : (string)(float) ($_POST['Reference'] ?? 0);
	// Range-check reference values.
	// Kind 2 upper bound is 1.5 A to match the firmware. The discharge load is a
	// fixed 3.0 ohm, so the real current is Vcell/3.0 -- about 1.23 A at a nominal
	// 3.7 V and up to ~1.4 A on a full 4.2 V cell. The old 1.05 A ceiling predated
	// the fixed load (it was sized for the settable-current design) and rejected
	// every legitimate reference this hardware can produce. Keep this in step with
	// runIna_Gain() in battery_analyzer_calibration.cpp.
	if ($kind == 2 && ((float)$ref < 0.05 || (float)$ref > 1.50)) { echo "E5"; exit; }
	if ($kind == 3 && ((float)$ref < 5.0  || (float)$ref > 60.0)) { echo "E5"; exit; }

	$databaseConnect->updateSqlTableData(
		"UPDATE tblcdunit SET PendingCalibration = $kind, CalibrationReference = $ref WHERE CDUnitID = $CDUnitID"
	);
	echo "S0";
?>
