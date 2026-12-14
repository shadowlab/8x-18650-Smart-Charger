<?php
	// get_calibration.php
	// Returns the unit's stored calibration values as JSON for the dashboard's
	// calibration display panel.
	//   POST CDUnitID
	//   Returns: [ {Kind, Channel, Value, CalibratedAt}, ... ]
	session_start();
	include "./ajax_php_session_user.php";
	if (!isset($_POST['CDUnitID']) || empty($_POST['CDUnitID'])) {
		echo "[]"; exit;
	}
	$CDUnitID = (int) $_POST['CDUnitID'];
	$rows = $databaseConnect->getSqlTableData(
		"SELECT Kind, Channel, Value, " .
		"DATE_FORMAT(CalibratedAt, '%Y-%m-%d %H:%i') AS CalibratedAt " .
		"FROM tblunitcalibration WHERE CDUnitID = $CDUnitID " .
		"ORDER BY Kind ASC, Channel ASC"
	);
	echo json_encode($rows ?: []);
?>
