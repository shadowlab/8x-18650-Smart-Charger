<?php
session_start();
include "./ajax_php_session_user.php";
if (isset($_POST['BatterySubPackID']) && !empty($_POST['BatterySubPackID']) && isset($_POST['BatterySubPackCapacity'])) {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batterySubPackID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST['BatterySubPackID']));
	$batterySubPackCapacity = mysqli_real_escape_string($databaseConnection, stripslashes($_POST['BatterySubPackCapacity']));
	$dateToday = date("Y-m-d H:i:s");
	$databaseConnect->updateSqlTableData("UPDATE tblbatterysubpack SET BatterySubPackCapacity = $batterySubPackCapacity, Modified = '$dateToday' WHERE BatterySubPackID = $batterySubPackID");
	echo "Successful";
} else {
	// Missing POST Input
}
