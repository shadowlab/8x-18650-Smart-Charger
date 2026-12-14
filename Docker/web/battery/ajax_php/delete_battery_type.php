<?php
session_start();
include "./ajax_php_session_user.php";
if (isset($_POST['BatteryTypeID']) && $_POST['BatteryTypeID'] != "") {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batteryTypeID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryTypeID"]));
	$arrayBatteryTypeCheck = $databaseConnect->getSqlTableData("SELECT COUNT(BatteryID) AS BatteryIDCount FROM tblbattery WHERE BatteryTypeID = $batteryTypeID");
	$batteryIDCount = $arrayBatteryTypeCheck[0]["BatteryIDCount"];
	if ($batteryIDCount == 0) {
		$databaseConnect->updateSqlTableData("DELETE FROM `tblbatterytype` WHERE `BatteryTypeID` = $batteryTypeID");
		$databaseConnect->updateSqlTableData("ALTER TABLE `tblbatterytype` AUTO_INCREMENT = 1");
		unlink('../battery_type_photo/' . $batteryTypeID . '.jpg'); // Delete Photo File
		echo "S0";
	} else {
		// Battery is assign to batteries. Return Count
		echo $batteryIDCount;
	}
} else {
	echo "E1"; // Missing POST Input
}
