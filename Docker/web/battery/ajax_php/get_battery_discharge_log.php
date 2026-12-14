<?php
	session_start();
	include "./ajax_php_session_user.php";
	if (isset($_POST['BatteryBarcode']) && $_POST['BatteryBarcode'] != "") {
		$conn = $databaseConnect->getSqlConnection();
		$batteryBarcode = mysqli_real_escape_string($conn, $_POST["BatteryBarcode"]);

		// First check: does this barcode exist at all for this user? Lets us
		// distinguish "unknown barcode" from "known barcode but no curve
		// data" so the UI can show a more useful message.
		$arrayBatteryExists = $databaseConnect->getSqlTableData(
			"SELECT BatteryID FROM tblbattery
			 WHERE BatteryBarcode = '$batteryBarcode' AND UserID = $userID
			 LIMIT 1"
		);

		if (empty($arrayBatteryExists)) {
			echo json_encode(array("status" => "NOT_FOUND"));
			exit;
		}

		// Barcode exists — fetch discharge log entries (live-curve cycles).
		// These only get created during an active discharge cycle being
		// pushed by the Arduino; historical summary-only data won't have
		// log entries.
		$arrayBattery = $databaseConnect->getSqlTableData(
			"SELECT tblbatterydischargelog.BatteryDischargeID, tblbattery.BatteryBarcode,
			        tblbatterydischarge.CDModuleID, tblbatterydischarge.MilliOhms,
			        tblbatterydischarge.Capacity, tblbatterydischarge.BatteryInitialTemp,
			        tblbatterydischarge.BatteryHighestTemp, tblbatterydischarge.DischargeMinutes,
			        tblbatterydischarge.Created, tblbatterytype.BatteryPhotoFile,
			        concat(tblbatterytype.BatteryTypeID, ' - ', tblbatterytype.BatteryType, ' - ',
			               tblbatterytype.BatteryBrand, ' - ', tblbatterytype.BatteryModel)
			          AS BatteryTypeList
			 FROM tblbatterydischargelog
			 LEFT JOIN tblbattery ON tblbattery.BatteryID = tblbatterydischargelog.BatteryID
			 LEFT JOIN tblbatterytype ON tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID
			 LEFT JOIN tblbatterydischarge ON tblbatterydischargelog.BatteryDischargeID = tblbatterydischarge.BatteryDischargeID
			 WHERE tblbattery.BatteryBarcode = '$batteryBarcode' AND tblbattery.UserID = $userID
			 GROUP BY tblbatterydischarge.BatteryDischargeID
			 ORDER BY tblbatterydischarge.Created ASC"
		);

		if (empty($arrayBattery)) {
			echo json_encode(array("status" => "NO_LOG_DATA"));
			exit;
		}

		// Return the array of log entries as-is. JS distinguishes this
		// from a status response by checking whether the result is an
		// array vs. a status object.
		echo json_encode($arrayBattery);
	}
?>
