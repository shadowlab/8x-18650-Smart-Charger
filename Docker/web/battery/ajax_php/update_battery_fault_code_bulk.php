<?php
	session_start();	
	include "./ajax_php_session_user.php";
	 if(isset($_POST['ArrayBatteryID']) && isset($_POST['BatteryFaultCodeID']))
	 {
		$databaseConnection = $databaseConnect->getSqlConnection();
		$arrayBatteryID = $_POST['ArrayBatteryID'];
		$arrayBatteryID = stripslashes($arrayBatteryID);
		$arrayBatteryID = json_decode($arrayBatteryID);
		$batteryFaultCodeID = $_POST['BatteryFaultCodeID'];
		$batteryFaultCodeID = stripslashes($batteryFaultCodeID);
		$batteryFaultCodeID = mysqli_real_escape_string($databaseConnection, $batteryFaultCodeID);	
				
		$dateToday = date("Y-m-d H:i:s");
	
		foreach ($arrayBatteryID as $batteryID)
		{
			if($batteryID !== "")
			{
				$databaseConnect->updateSqlTableData("UPDATE tblbattery SET `BatteryFaultCodeID` = $batteryFaultCodeID, `Modified` = '$dateToday' WHERE `BatteryID` = $batteryID");
			}
		}
		echo "Updated";
		
	 } else {

	}
?>