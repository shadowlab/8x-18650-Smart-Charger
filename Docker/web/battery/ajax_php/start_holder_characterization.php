<?php
	// start_holder_characterization.php
	// Queues a holder contact-resistance characterization for ONE module and
	// stores the reference cell's known IR (milliohms) for the firmware to
	// subtract. Two writes, atomic from the operator's point of view:
	//
	//   1. tblcdunit.CalibrationReference = <ref mOhm>
	//        Unit-level, same field current-gain/temp reuse. The firmware fetches it
	//        via get_calibration_request.php during recordHolderSample().
	//   2. tblcdmoduleview.PendingAction = 8  (for this CDModuleID)
	//        update_unit_data.php turns a pending value of 8 into protocol code
	//        i+2400, which the firmware maps to cmd 9 (characterizeHolder).
	//        (6 is storage-charge and 7 self-discharge; 8 is the holder slot.)
	//
	// PendingAction is deliberately shared with the Action dropdown: a
	// characterization and a test action are mutually exclusive on a holder, so
	// the single per-module slot prevents both from ever co-firing.
	//
	//   POST CDUnitID, CDModuleID, Reference
	//   Returns: S0 ok | E4 missing args | E3 reference out of range
	session_start();
	include "./ajax_php_session_user.php";

	if (!isset($_POST['CDUnitID'])   || empty($_POST['CDUnitID']) ||
	    !isset($_POST['CDModuleID']) || empty($_POST['CDModuleID'])) { echo "E4"; exit; }

	$CDUnitID   = (int) $_POST['CDUnitID'];
	$CDModuleID = (int) $_POST['CDModuleID'];
	$ref        = isset($_POST['Reference']) ? (float) $_POST['Reference'] : 0.0;

	// Sane 18650 holder + cell IR band; mirrors the firmware's recordHolderSample
	// guard (reject anything that can't be a real reference cell's resistance).
	if ($ref < 5.0 || $ref > 200.0) { echo "E3"; exit; }

	$databaseConnect->updateSqlTableData(
		"UPDATE tblcdunit SET CalibrationReference = $ref WHERE CDUnitID = $CDUnitID");
	$databaseConnect->updateSqlTableData(
		"UPDATE tblcdmoduleview SET PendingAction = 8 WHERE CDModuleID = $CDModuleID");

	echo "S0";
?>
