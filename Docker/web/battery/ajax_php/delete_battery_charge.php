<?php
session_start();
include "./ajax_php_session_user.php";
if (!isset($_POST["BatteryChargeID"])) {
	echo "Error: Missing Data";
} else {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batteryChargeID = $_POST["BatteryChargeID"];
	$batteryChargeID = stripslashes($batteryChargeID);
	$batteryChargeID = mysqli_real_escape_string($databaseConnection, $batteryChargeID);	
	$databaseConnect->updateSqlTableData("DELETE FROM `tblbatterycharge` WHERE `BatteryChargeID` = $batteryChargeID");
	$databaseConnect->updateSqlTableData("ALTER TABLE `tblbatterycharge` AUTO_INCREMENT = 1");
	echo "Deleted";
}
