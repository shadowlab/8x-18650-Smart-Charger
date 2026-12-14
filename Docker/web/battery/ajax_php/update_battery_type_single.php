<?php
session_start();
include "./ajax_php_session_user.php";
if (isset($_POST['BatteryTypeID']) && !empty($_POST['BatteryTypeID']) && isset($_POST['BatteryID']) && !empty($_POST['BatteryID'])) {
	$databaseConnect = new dataBaseClass();
	$batteryTypeID = $_POST['BatteryTypeID'];
	$batteryID = $_POST['BatteryID'];
	$batteryTypeID = stripslashes($batteryTypeID);
	$batteryID = stripslashes($batteryID);
	$dateToday = date("Y-m-d H:i:s");
	$databaseConnect->updateSqlTableData("UPDATE tblbattery SET BatteryTypeID = $batteryTypeID, Modified = '$dateToday' WHERE BatteryID = $batteryID");
}
