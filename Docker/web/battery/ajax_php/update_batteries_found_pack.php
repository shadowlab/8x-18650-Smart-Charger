<?php
session_start();
include "./ajax_php_session_user.php";
if (isset($_POST['BatteryData']) && $_POST['BatteryData'] != "") {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batteryData = $_POST['BatteryData'];
	$arrayBatteryData = json_decode($batteryData, true);
	// print_r($arrayBatteryData);
	if (!empty($arrayBatteryData)) {
		$dateToday = date("Y-m-d H:i:s");
		foreach ($arrayBatteryData as $batteryFoundData){
			$batteryID = $batteryFoundData['BatteryID'];
			$batteryFound = $batteryFoundData['BatteryFound'];
			$databaseConnect->updateSqlTableData("UPDATE tblbatteryassigned SET `BatteryFound` = $batteryFound, `Modified` = '$dateToday' WHERE `BatteryID` = $batteryID");
		}
		echo "0";
	} else {
		echo "1";
	}
}
