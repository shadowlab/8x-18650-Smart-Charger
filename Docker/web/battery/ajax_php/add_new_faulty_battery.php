<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryTypeID']) && isset($_POST['BatteryQuantity']) && isset($_POST['BatteryFaultCodeID']))
	{
		$databaseConnection = $databaseConnect->getSqlConnection();
		$batteryTypeID = $_POST['BatteryTypeID'];
		$batteryTypeID = stripslashes($batteryTypeID);
		$batteryTypeID = mysqli_real_escape_string($databaseConnection, $batteryTypeID);		
		$batteryQuantity = $_POST['BatteryQuantity'];
		$batteryQuantity = stripslashes($batteryQuantity);
		$batteryQuantity = mysqli_real_escape_string($databaseConnection, $batteryQuantity);	
		$batteryFaultCodeID = $_POST['BatteryFaultCodeID'];
		$batteryFaultCodeID = stripslashes($batteryFaultCodeID);
		$batteryFaultCodeID = mysqli_real_escape_string($databaseConnection, $batteryFaultCodeID);			
		$dateToday = date("Y-m-d H:i:s");
		for ($i = 0; $i < $batteryQuantity; $i++) {
			$newFaultyBatteryID = $databaseConnect->insertSqlTableData("INSERT INTO tblbattery (UserID, BatteryTypeID, BatteryFaultCodeID, Created, Modified) VALUES ($userID, '$batteryTypeID', '$batteryFaultCodeID', '$dateToday', '$dateToday')");
			if ($newFaultyBatteryID == NULL) 
			{
				echo "An error has occurred updating the Database! -> tblbattery Table";
			} else {

			}
		}
	}
?>