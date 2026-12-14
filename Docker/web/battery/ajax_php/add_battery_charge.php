<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryID']) && !empty($_POST['BatteryID']) && isset($_POST['CDModuleID']) && !empty($_POST['CDModuleID']) && isset($_POST['BatteryInitialVoltage']) && !empty($_POST['BatteryInitialVoltage']) && isset($_POST['BatteryFinalVoltage']) && isset($_POST['BatteryInitialTemp']) && isset($_POST['BatteryHighestTemp']) && isset($_POST['ChargeMinutes']))
	{
		$databaseConnection = $databaseConnect->getSqlConnection();
		$batteryID = $_POST['BatteryID'];
		$batteryID = stripslashes($batteryID);
		$batteryID = mysqli_real_escape_string($databaseConnection, $batteryID);		
		$CDModuleID = $_POST['CDModuleID'];
		$CDModuleID = stripslashes($CDModuleID);
		$CDModuleID = mysqli_real_escape_string($databaseConnection, $CDModuleID);	
		$batteryInitialVoltage = $_POST['BatteryInitialVoltage'];
		$batteryInitialVoltage = stripslashes($batteryInitialVoltage);
		$batteryInitialVoltage = mysqli_real_escape_string($databaseConnection, $batteryInitialVoltage);			
		$batteryFinalVoltage = $_POST['BatteryFinalVoltage'];
		$batteryFinalVoltage = stripslashes($batteryFinalVoltage);
		$batteryFinalVoltage = mysqli_real_escape_string($databaseConnection, $batteryFinalVoltage);	
		$batteryInitialTemp = $_POST['BatteryInitialTemp'];
		$batteryInitialTemp = stripslashes($batteryInitialTemp);
		$batteryInitialTemp = mysqli_real_escape_string($databaseConnection, $batteryInitialTemp);	
		$batteryHighestTemp = $_POST['BatteryHighestTemp'];
		$batteryHighestTemp = stripslashes($batteryHighestTemp);
		$batteryHighestTemp = mysqli_real_escape_string($databaseConnection, $batteryHighestTemp);	
		$chargeMinutes = $_POST['ChargeMinutes'];
		$chargeMinutes = stripslashes($chargeMinutes);
		$chargeMinutes = mysqli_real_escape_string($databaseConnection, $chargeMinutes);	
		if ($batteryFinalVoltage == "") $batteryFinalVoltage = "NULL";
		if ($batteryInitialTemp == "") $batteryInitialTemp = "NULL";
		if ($batteryHighestTemp == "") $batteryHighestTemp = "NULL";
		if ($chargeMinutes == "") $chargeMinutes = "NULL";
		$dateToday = date("Y-m-d H:i:s");
		$newBatteryDischarge = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterycharge (UserID, BatteryID, CDModuleID, BatteryFinalVoltage, BatteryInitialVoltage, BatteryInitialTemp, BatteryHighestTemp, ChargeMinutes, Created, Modified) VALUES ($userID, $batteryID, $CDModuleID, $batteryFinalVoltage, $batteryInitialVoltage, $batteryInitialTemp, $batteryHighestTemp, $chargeMinutes, '$dateToday', '$dateToday')");
		if ($newBatteryDischarge == NULL) 
		{
			echo "An error has occurred updating the Database! -> tblbatterycharge Table";
		}
	}
?>