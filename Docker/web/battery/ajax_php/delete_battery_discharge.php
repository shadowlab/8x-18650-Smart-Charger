<?php
session_start();
include "./ajax_php_session_user.php";
$returnValue = "";
if (isset($_POST['BatteryDischargeID']) && !empty($_POST['BatteryDischargeID'])) {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batteryDischargeID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryDischargeID"]));

	$arrayBatteryDischargeLogs = $databaseConnect->getSqlTableData("SELECT BatteryDischargeLogID FROM tblbatterydischargelog WHERE BatteryDischargeID = $batteryDischargeID");
	if ($arrayBatteryDischargeLogs !== NULL) {
		$batteryDischargeLogID = $arrayBatteryDischargeLogs[0]['BatteryDischargeLogID'];
		$arrayBatteryDischargeDataLogs = $databaseConnect->getSqlTableData("SELECT BatteryDischargeDataLogID FROM tblbatterydischargelogdata WHERE BatteryDischargeLogID = $batteryDischargeLogID");
		if ($arrayBatteryDischargeLogs !== NULL) {
			$databaseConnect->updateSqlTableData("DELETE FROM `tblbatterydischargelogdata` WHERE `BatteryDischargeLogID` = $batteryDischargeLogID");
		}
		$databaseConnect->updateSqlTableData("DELETE FROM `tblbatterydischargelog` WHERE `BatteryDischargeLogID` = $batteryDischargeLogID");
	}
	$databaseConnect->updateSqlTableData("DELETE FROM `tblbatterydischarge` WHERE `BatteryDischargeID` = $batteryDischargeID");
	$databaseConnect->updateSqlTableData("ALTER TABLE `tblbatterydischarge` AUTO_INCREMENT = 1");
	$databaseConnect->updateSqlTableData("ALTER TABLE `tblbatterydischargelog` AUTO_INCREMENT = 1");
	$databaseConnect->updateSqlTableData("ALTER TABLE `tblbatterydischargelogdata` AUTO_INCREMENT = 1");
	echo "S0";
}else {
    // Missing POST Input
    // $returnValue = "E4";
}
echo $returnValue;
