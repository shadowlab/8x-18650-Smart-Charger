<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if (isset($_POST["BatteryChargeID"]) && isset($_POST["BatteryInitialVoltage"]) && isset($_POST["BatteryFinalVoltage"]) && isset($_POST["BatteryInitialTemp"]) && isset($_POST["BatteryHighestTemp"]) && isset($_POST["ChargeMinutes"]))
	{
		$databaseConnection = $databaseConnect->getSqlConnection();
		$dateToday = date("Y-m-d H:i:s");
		$batteryChargeID = $_POST["BatteryChargeID"];
		$batteryChargeID = stripslashes($batteryChargeID);
		$batteryChargeID = mysqli_real_escape_string($databaseConnection, $batteryChargeID);
		$batteryInitialVoltage = $_POST["BatteryInitialVoltage"];
		$batteryInitialVoltage = stripslashes($batteryInitialVoltage);
		$batteryInitialVoltage = mysqli_real_escape_string($databaseConnection, $batteryInitialVoltage);
		if ($batteryInitialVoltage == "") $batteryInitialVoltage = "NULL";
		$batteryFinalVoltage = $_POST["BatteryFinalVoltage"];
		$batteryFinalVoltage = stripslashes($batteryFinalVoltage);
		$batteryFinalVoltage = mysqli_real_escape_string($databaseConnection, $batteryFinalVoltage);
		if ($batteryFinalVoltage == "") $batteryFinalVoltage = "NULL";
		$batteryInitialTemp = $_POST["BatteryInitialTemp"];
		$batteryInitialTemp = stripslashes($batteryInitialTemp);
		$batteryInitialTemp = mysqli_real_escape_string($databaseConnection, $batteryInitialTemp);
		if ($batteryInitialTemp == "") $batteryInitialTemp = "NULL";
		$batteryHighestTemp = $_POST["BatteryHighestTemp"];
		$batteryHighestTemp = stripslashes($batteryHighestTemp);
		$batteryHighestTemp = mysqli_real_escape_string($databaseConnection, $batteryHighestTemp);
		if ($batteryHighestTemp == "") $batteryHighestTemp = "NULL";
		$chargeMinutes = $_POST["ChargeMinutes"];
		$chargeMinutes = stripslashes($chargeMinutes);
		$chargeMinutes = mysqli_real_escape_string($databaseConnection, $chargeMinutes);
		if ($chargeMinutes == "") $chargeMinutes = "NULL";
		$databaseConnect->updateSqlTableData("UPDATE tblbatterycharge SET `BatteryInitialVoltage` = $batteryInitialVoltage, `BatteryFinalVoltage` = $batteryFinalVoltage, `BatteryInitialTemp` = $batteryInitialTemp, `BatteryHighestTemp` = $batteryHighestTemp, `ChargeMinutes` = $chargeMinutes, `Modified` = '$dateToday' WHERE `BatteryChargeID` = $batteryChargeID");
		echo "Updated";
	}
?>