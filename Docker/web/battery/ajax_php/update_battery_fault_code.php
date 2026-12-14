<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryID']) && !empty($_POST['BatteryID']) && isset($_POST['BatteryFaultCodeID']))
	{
		$databaseConnection = $databaseConnect->getSqlConnection();
		$batteryID = $_POST['BatteryID'];
		$batteryID = stripslashes($batteryID);
		$batteryID = mysqli_real_escape_string($databaseConnection, $batteryID);		
		$batteryFaultCodeID = $_POST['BatteryFaultCodeID'];
		$batteryFaultCodeID = stripslashes($batteryFaultCodeID);
		$batteryFaultCodeID = mysqli_real_escape_string($databaseConnection, $batteryFaultCodeID);	
		$dateToday = date("Y-m-d H:i:s");
		$databaseConnect->updateSqlTableData("UPDATE tblbattery SET `BatteryFaultCodeID` = $batteryFaultCodeID, `Modified` = '$dateToday' WHERE `BatteryID` = $batteryID");
	}
?>			