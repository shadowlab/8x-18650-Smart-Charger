<?php
	// stop_all_modules.php
	// Queues a STOP on every bay of one unit that is currently doing something.
	//
	// This is the bulk form of PendingAction = 4 (-> protocol code i+1000 ->
	// firmware stopCell()). It is the "stop the rig" control: whatever each bay
	// is in the middle of -- charging, resting, DCIR, discharging, the closing
	// storage recharge, a self-discharge sit, or a calibration cycle -- it is cut
	// and the bay returns to idle.
	//
	// WHAT IT IS NOT. This is a request, delivered on the next telemetry poll
	// (~5 s), not an emergency stop. It travels dashboard -> database -> device
	// poll -> I2C write, so it cannot be relied on to interrupt a thermal event.
	// The firmware's own thermal interlocks are what protect the cells; this is a
	// convenience control. If you need current to stop NOW, pull the power.
	//
	// PendingAction is a single per-module slot shared with the Action dropdown
	// and the calibration routines. Unlike the bulk charge-gain endpoint -- which
	// deliberately skips a bay that already has something queued rather than
	// discarding it -- STOP intentionally OVERWRITES any pending action. If you
	// are stopping the rig you want it stopped, and a queued "start a cycle"
	// firing moments later is precisely the wrong outcome. Overwriting it is the
	// safer behaviour, and any discarded action is named in the response.
	//
	// Bays already idle (CycleState 0), awaiting a scan (1), completed (7) or
	// interrupted (8) are left alone: there is nothing to stop, and queuing a
	// command the firmware would drop only clutters the report. An interrupted
	// bay is NOT stopped -- it is waiting on a Resume/Cancel decision, which is a
	// different question from "stop what you are doing".
	//
	//   POST CDUnitID
	//   Returns: plain text summary, "S0 " prefix on success, "E4" on bad args
	session_start();
	include "./ajax_php_session_user.php";

	if (!isset($_POST['CDUnitID']) || empty($_POST['CDUnitID'])) { echo "E4"; exit; }

	$CDUnitID = (int) $_POST['CDUnitID'];

	$rows = $databaseConnect->getSqlTableData(
		"SELECT v.CDModuleID, v.CycleState, v.PendingAction, m.CDModuleNumber " .
		"FROM tblcdmoduleview v INNER JOIN tblcdmodule m ON v.CDModuleID = m.CDModuleID " .
		"WHERE v.CDUnitID = $CDUnitID ORDER BY m.CDModuleNumber ASC"
	);

	if (empty($rows)) { echo "E4"; exit; }

	// States worth stopping: 2 charge, 3 DCIR, 4 rest, 5 discharge,
	// 6 recharge-to-storage, 9 self-discharge.
	$ACTIVE = array(2, 3, 4, 5, 6, 9);

	$stopped   = array();
	$displaced = array();
	$idle      = 0;

	foreach ($rows as $r) {
		$modID  = (int) $r["CDModuleID"];
		$bayNum = (int) $r["CDModuleNumber"];
		$cs     = (int) $r["CycleState"];
		$pend   = (int) $r["PendingAction"];

		if (!in_array($cs, $ACTIVE, true)) { $idle++; continue; }

		$databaseConnect->updateSqlTableData(
			"UPDATE tblcdmoduleview SET PendingAction = 4 WHERE CDModuleID = $modID");
		$stopped[] = "B$bayNum";
		if ($pend !== 0 && $pend !== 4) $displaced[] = "B$bayNum";
	}

	$msg = "S0 stop queued on " . count($stopped) . " bay(s)";
	if (!empty($stopped))   $msg .= ": " . implode(", ", $stopped);
	if ($idle > 0)          $msg .= " | " . $idle . " already idle";
	if (!empty($displaced)) $msg .= " | replaced a pending action on: " . implode(", ", $displaced);
	echo $msg;
?>
