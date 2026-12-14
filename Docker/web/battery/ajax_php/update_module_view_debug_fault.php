<?php
// update_module_view_debug_fault.php   (place in ajax_php/)
//
// DEBUG / TEST ONLY. Queues a fault injection for one slot so the device's fault
// response (SK6812 strobe, OLED blink) and the dashboard tile + notifications can
// be exercised without provoking a real condition.
//
// update_unit_data.php drains PendingDebugFault on the device's next poll and
// emits code 5000 + FaultCode*10 + slot. The device applies it ONLY in SIM/debug
// firmware builds — production firmware has no such command and ignores it. Clear
// a stuck injected fault with that slot's Reset.
//
// POST: CDModuleID — tblcdmoduleview.CDModuleID of the target slot
//       FaultCode   — tblbatteryfaultcode.BatteryFaultCodeID to inject
//                     (3,5,7,9,10,12 — the debug panel's buttons)

session_start();
include "./ajax_php_session_user.php";

if (isset($_POST['CDModuleID']) && !empty($_POST['CDModuleID']) && isset($_POST['FaultCode'])) {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$CDModuleID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["CDModuleID"]));
	$faultCode  = (int) $_POST["FaultCode"];

	// Only the known trouble codes the panel offers.
	$allowed = array(3, 5, 7, 9, 10, 12);
	if (in_array($faultCode, $allowed, true)) {
		$databaseConnect->updateSqlTableData(
			"UPDATE tblcdmoduleview SET PendingDebugFault = $faultCode WHERE CDModuleID = '$CDModuleID'"
		);
		echo "S0";
	} else {
		echo "ERROR: bad FaultCode";
	}
} else {
	echo "ERROR: CDModuleID and FaultCode required";
}
