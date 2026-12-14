<?php
	// start_charge_gain_characterization.php
	// Queues a coulombic charge-gain characterization for ONE bay.
	//
	// Unlike the holder routine, the charge-gain cross-check needs NO external
	// reference: the firmware derives its reference from the bay's own measured
	// discharge capacity and a fixed coulombic efficiency (CE=0.99), so there is
	// no CalibrationReference to stage. This only sets the pending action.
	//
	//   tblcdmoduleview.PendingAction = 9  (for this CDModuleID)
	//     update_unit_data.php turns a pending 9 into protocol code i+2600, which
	//     the firmware maps to cmd 12 (startChargeGainCal). It shares the single
	//     per-module PendingAction slot with the Action dropdown and the holder
	//     cal, so a charge-gain characterization and any other per-bay action are
	//     mutually exclusive -- they can never co-fire on one holder.
	//
	// The firmware conditions the seated cell (discharge to cutoff) and then runs
	// a full charge->discharge cycle to fit the gain, so this is an unattended
	// pass that takes hours; a healthy, known-good cell must be seated.
	//
	//   POST CDUnitID, CDModuleID
	//   Returns: S0 ok | E4 missing args
	session_start();
	include "./ajax_php_session_user.php";

	if (!isset($_POST['CDUnitID'])   || empty($_POST['CDUnitID']) ||
	    !isset($_POST['CDModuleID']) || empty($_POST['CDModuleID'])) { echo "E4"; exit; }

	$CDUnitID   = (int) $_POST['CDUnitID'];
	$CDModuleID = (int) $_POST['CDModuleID'];

	$databaseConnect->updateSqlTableData(
		"UPDATE tblcdmoduleview SET PendingAction = 9 WHERE CDModuleID = $CDModuleID");

	echo "S0";
?>
