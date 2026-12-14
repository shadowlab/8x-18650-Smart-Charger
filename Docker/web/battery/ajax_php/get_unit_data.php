<?php
	// get_unit_data.php
	// Returns the unit's ambient temperature and "seconds since last
	// communication" for the dashboard's WiFi indicator.
	//
	// The seconds-since computation is done in SQL via TIMESTAMPDIFF so that
	// PHP's default timezone doesn't matter. Both NOW() and
	// LastCommunicationTime are stored/computed in MySQL's session timezone,
	// which is currently America/Los_Angeles — but using TIMESTAMPDIFF means
	// the math works regardless of which timezone is in effect, as long as
	// it's consistent between writes (update_module_live.php) and reads (here).
	session_start();
	include "./ajax_php_session_user.php";
	if (isset($_POST['CDUnitID']) && !empty($_POST['CDUnitID'])) {
		$databaseConnection = $databaseConnect->getSqlConnection();
		$CDUnitID = (int) $_POST['CDUnitID'];
 
		$arrayUnitData = $databaseConnect->getSqlTableData(
			"SELECT AmbientTemperature, LastCommunicationTime AS LastCommRaw, " .
			"TIMESTAMPDIFF(SECOND, LastCommunicationTime, NOW()) AS LastCommunicationTime " .
			"FROM tblcdunit WHERE CDUnitID = $CDUnitID"
		);
		if (!empty($arrayUnitData)) {
			// If LastCommunicationTime is NULL (device has never reported in),
			// TIMESTAMPDIFF returns NULL which (int)-casts to 0 — that would
			// look like "just communicated" to the JS. Detect that case via
			// the raw column and report a large value instead so the dashboard
			// shows "not connected".
			if ($arrayUnitData[0]["LastCommRaw"] === null) {
				$arrayUnitData[0]["LastCommunicationTime"] = 999999;
			} else {
				$secs = (int) $arrayUnitData[0]["LastCommunicationTime"];
				// Clamp negatives to 0 (e.g. if device clock is ahead of server)
				if ($secs < 0) $secs = 0;
				$arrayUnitData[0]["LastCommunicationTime"] = $secs;
			}
			// Don't leak the raw column to the client
			unset($arrayUnitData[0]["LastCommRaw"]);
			echo json_encode($arrayUnitData);
		}
	}
?>
