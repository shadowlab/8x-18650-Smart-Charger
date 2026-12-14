<?php
session_start();
include "./ajax_php_session_user.php";
if (isset($_POST['BatteryDischargeID']) && $_POST['BatteryDischargeID'] != "") {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batteryDischargeID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST['BatteryDischargeID']));
	$arrayBatteryDischargeLogData = $databaseConnect->getSqlTableData("SELECT tblbatterydischargelogdata.mAh ,tblbatterydischargelogdata.Amps ,tblbatterydischargelogdata.Voltage ,tblbatterydischargelogdata.Temperature ,tblbatterydischargelogdata.Seconds 
		FROM tblbatterydischargelogdata 
		LEFT JOIN tblbatterydischargelog ON tblbatterydischargelog.BatteryDischargeLogID = tblbatterydischargelogdata.BatteryDischargeLogID
		WHERE BatteryDischargeID = $batteryDischargeID");
	if (!empty($arrayBatteryDischargeLogData)) echo json_encode($arrayBatteryDischargeLogData);
}
