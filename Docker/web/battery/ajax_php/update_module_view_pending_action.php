<?php
	// update_module_view_pending_action.php
	//
	// Queues a per-cell test action requested from the dashboard's Action
	// dropdown. update_unit_data.php drains the flag on the next telemetry
	// poll and emits the corresponding protocol code, which the firmware
	// dispatches to startCapacityTest / startDCIR / startCharge / stopCell.
	//   action = 1 capacity  2 DCIR  3 charge  4 stop  5 normal cycle  6 storage charge  7 self-discharge
	session_start();
	include "./ajax_php_session_user.php";
	if (
		isset($_POST['CDUnitID'])   && !empty($_POST['CDUnitID'])   &&
		isset($_POST['CDModuleID']) && !empty($_POST['CDModuleID']) &&
		isset($_POST['Action'])
	) {
		$CDUnitID   = (int) $_POST['CDUnitID'];
		$CDModuleID = (int) $_POST['CDModuleID'];
		$action     = (int) $_POST['Action'];
		if ($action < 1 || $action > 7) {
			echo "E3"; // ERROR: bad action code
			exit;
		}
		// Belongs-to check: prevent crafted POSTs targeting another unit's module.
		$arrayCheck = $databaseConnect->getSqlTableData(
			"SELECT tblcdmoduleview.CDModuleViewID FROM tblcdmoduleview " .
			"INNER JOIN tblcdmodule ON tblcdmoduleview.CDModuleID = tblcdmodule.CDModuleID " .
			"WHERE tblcdmoduleview.CDModuleID = $CDModuleID AND tblcdmodule.CDUnitID = $CDUnitID"
		);
		if (empty($arrayCheck)) {
			echo "E2"; // ERROR: module does not belong to this unit
			exit;
		}
		$databaseConnect->updateSqlTableData(
			"UPDATE tblcdmoduleview SET PendingAction = $action WHERE CDModuleID = $CDModuleID"
		);
		echo "S0"; // SUCCESS
	} else {
		echo "E4"; // ERROR: Missing AJAX inputs
	}
?>
