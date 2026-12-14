<?php
	// reset_unit.php
	// Queues a whole-unit reboot. Sets tblcdunit.ResetUnit = 1; the unit's next
	// telemetry poll (update_unit_data.php) sees it, emits protocol code 10, and
	// clears the flag (one-shot). The firmware reboots via ESP.restart() once no
	// calibration cycle is in progress -- a charge-gain cal (hours) or a running
	// unit cal is allowed to finish first. Cells persist to NVS and resume as
	// interrupted (CS=8) after the reboot.
	//   POST CDUnitID
	//   Returns: S0 ok | E4 missing args
	session_start();
	include "./ajax_php_session_user.php";
	if (!isset($_POST['CDUnitID']) || empty($_POST['CDUnitID'])) { echo "E4"; exit; }
	$CDUnitID = (int) $_POST['CDUnitID'];
	$databaseConnect->updateSqlTableData(
		"UPDATE tblcdunit SET ResetUnit = 1 WHERE CDUnitID = $CDUnitID");
	echo "S0";
?>
