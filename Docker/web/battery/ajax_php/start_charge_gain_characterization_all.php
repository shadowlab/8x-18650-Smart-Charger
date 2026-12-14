<?php
	// start_charge_gain_characterization_all.php
	// Queues a coulombic charge-gain characterization for EVERY eligible bay on
	// one unit, in a single request.
	//
	// The per-bay routine is start_charge_gain_characterization.php; this is the
	// same thing eight times. It is safe to run them together: unlike the
	// current-GAIN sweep -- which drives the discharge load and reads the shunt,
	// so only one bay may conduct at a time -- charge-gain rides on the ordinary
	// cycle machinery. Each bay charges through its own TP4056 and discharges
	// through its own 3R load, and the firmware keeps per-bay state throughout
	// (chargeGainPre[8], chargeGainArm[8], rawChargeMah[8], codes 2600-2607).
	// Eight concurrent calibrations therefore take about as long as one.
	//
	// ELIGIBILITY. A bay is skipped rather than armed when:
	//   - no cell is seated (CycleState 0), or
	//   - no barcode has been adopted, so the firmware has no charge/discharge
	//     profile and startChargeGainCal() would refuse with "Scan a cell first",
	//     or
	//   - the bay already has a PendingAction queued -- PendingAction is a single
	//     per-module slot shared with the Action dropdown and the holder cal, so
	//     overwriting it would silently discard whatever was already requested.
	//
	// Skipped bays are named in the response. Arming seven of eight and saying
	// which one was missed is far more useful than refusing the lot, because the
	// usual cause is one empty bay.
	//
	//   POST CDUnitID
	//   Returns: plain text summary, "S0 " prefix on success, "E4" on bad args
	session_start();
	include "./ajax_php_session_user.php";

	if (!isset($_POST['CDUnitID']) || empty($_POST['CDUnitID'])) { echo "E4"; exit; }

	$CDUnitID = (int) $_POST['CDUnitID'];

	$rows = $databaseConnect->getSqlTableData(
		"SELECT v.CDModuleID, v.CycleState, v.BatteryBarcode, v.PendingAction, m.CDModuleNumber " .
		"FROM tblcdmoduleview v INNER JOIN tblcdmodule m ON v.CDModuleID = m.CDModuleID " .
		"WHERE v.CDUnitID = $CDUnitID ORDER BY m.CDModuleNumber ASC"
	);

	if (empty($rows)) { echo "E4"; exit; }

	$armed   = array();
	$skipped = array();

	foreach ($rows as $r) {
		$modID  = (int) $r["CDModuleID"];
		$bayNum = (int) $r["CDModuleNumber"];
		$cs     = (int) $r["CycleState"];
		$bc     = trim((string) $r["BatteryBarcode"]);
		$pend   = (int) $r["PendingAction"];

		if ($cs === 0)      { $skipped[] = "B$bayNum (empty)";            continue; }
		if ($bc === "")     { $skipped[] = "B$bayNum (no barcode)";       continue; }
		if ($pend !== 0)    { $skipped[] = "B$bayNum (action pending)";   continue; }

		$databaseConnect->updateSqlTableData(
			"UPDATE tblcdmoduleview SET PendingAction = 9 WHERE CDModuleID = $modID");
		$armed[] = "B$bayNum";
	}

	$msg = "S0 queued on " . count($armed) . " bay(s)";
	if (!empty($armed))   $msg .= ": " . implode(", ", $armed);
	if (!empty($skipped)) $msg .= " | skipped: " . implode(", ", $skipped);
	echo $msg;
?>
