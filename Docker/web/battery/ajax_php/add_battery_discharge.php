<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryID']) && !empty($_POST['BatteryID']) && isset($_POST['CDModuleID']) && !empty($_POST['CDModuleID']) && isset($_POST['Capacity']) && !empty($_POST['Capacity']) && isset($_POST['MilliOhms']) && isset($_POST['BatteryInitialTemp']) && isset($_POST['BatteryHighestTemp']) && isset($_POST['DischargeMinutes']))
	{
		$databaseConnection = $databaseConnect->getSqlConnection();
		$batteryID = $_POST['BatteryID'];
		$batteryID = stripslashes($batteryID);
		$batteryID = mysqli_real_escape_string($databaseConnection, $batteryID);		
		$CDModuleID = $_POST['CDModuleID'];
		$CDModuleID = stripslashes($CDModuleID);
		$CDModuleID = mysqli_real_escape_string($databaseConnection, $CDModuleID);	
		$capacity = $_POST['Capacity'];
		$capacity = stripslashes($capacity);
		$capacity = mysqli_real_escape_string($databaseConnection, $capacity);			
		$milliOhms = $_POST['MilliOhms'];
		$milliOhms = stripslashes($milliOhms);
		$milliOhms = mysqli_real_escape_string($databaseConnection, $milliOhms);	
		$batteryInitialTemp = $_POST['BatteryInitialTemp'];
		$batteryInitialTemp = stripslashes($batteryInitialTemp);
		$batteryInitialTemp = mysqli_real_escape_string($databaseConnection, $batteryInitialTemp);	
		$batteryHighestTemp = $_POST['BatteryHighestTemp'];
		$batteryHighestTemp = stripslashes($batteryHighestTemp);
		$batteryHighestTemp = mysqli_real_escape_string($databaseConnection, $batteryHighestTemp);	
		$dischargeMinutes = $_POST['DischargeMinutes'];
		$dischargeMinutes = stripslashes($dischargeMinutes);
		$dischargeMinutes = mysqli_real_escape_string($databaseConnection, $dischargeMinutes);	
		if ($milliOhms == "") $milliOhms = "NULL";
		if ($batteryInitialTemp == "") $batteryInitialTemp = "NULL";
		if ($batteryHighestTemp == "") $batteryHighestTemp = "NULL";
		if ($dischargeMinutes == "") $dischargeMinutes = "NULL";
		$dateToday = date("Y-m-d H:i:s");
		$newBatteryDischarge = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterydischarge (UserID, BatteryID, CDModuleID, MilliOhms, Capacity, BatteryInitialTemp, BatteryHighestTemp, DischargeMinutes, Created, Modified) VALUES ($userID, $batteryID, $CDModuleID, $milliOhms, $capacity, $batteryInitialTemp, $batteryHighestTemp, $dischargeMinutes, '$dateToday', '$dateToday')");
		if ($newBatteryDischarge == NULL) 
		{
			echo "An error has occurred updating the Database! -> tblbatterydischarge Table";
		}
	}
?>