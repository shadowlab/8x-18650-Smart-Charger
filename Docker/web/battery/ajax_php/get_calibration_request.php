<?php
	// get_calibration_request.php
	// Plain-text endpoint the firmware GETs after seeing a 2200/2300/2400 trigger
	// to retrieve the reference value the dashboard stored (current-gain ref in A,
	// temp ref in C, or holder ref cell IR in mOhm -- the device interprets it by
	// which routine it is running). Returns the numeric value as the response
	// body (toFloat()-friendly on the device).
	//   ?UH=<userhash>&CD=<unitid>
	session_start();
	include "./ajax_php_session_user.php";
	if (!isset($_GET['CD']) || empty($_GET['CD'])) { echo "0"; exit; }
	$CDUnitID = (int) $_GET['CD'];
	$row = $databaseConnect->getSqlTableData(
		"SELECT CalibrationReference FROM tblcdunit WHERE CDUnitID = $CDUnitID"
	);
	if (!empty($row) && $row[0]["CalibrationReference"] !== null) {
		echo (float) $row[0]["CalibrationReference"];
	} else {
		echo "0";
	}
?>
