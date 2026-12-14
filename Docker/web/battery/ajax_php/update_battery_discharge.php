<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if (isset($_POST["BatteryDischargeID"]) && isset($_POST["MilliOhms"]) && isset($_POST["Capacity"]) && isset($_POST["BatteryInitialTemp"]) && isset($_POST["BatteryHighestTemp"]) && isset($_POST["DischargeMinutes"]))
	{
		$databaseConnection = $databaseConnect->getSqlConnection();
		$dateToday = date("Y-m-d H:i:s");
		$batteryDischargeID = $_POST["BatteryDischargeID"];
		$batteryDischargeID = stripslashes($batteryDischargeID);
		$batteryDischargeID = mysqli_real_escape_string($databaseConnection, $batteryDischargeID);
		$milliOhms = $_POST["MilliOhms"];
		$milliOhms = stripslashes($milliOhms);
		$milliOhms = mysqli_real_escape_string($databaseConnection, $milliOhms);
		if ($milliOhms == "") $milliOhms = "NULL";
		$capacity = $_POST["Capacity"];
		$capacity = stripslashes($capacity);
		$capacity = mysqli_real_escape_string($databaseConnection, $capacity);
		if ($capacity == "") $capacity = "NULL";
		$batteryInitialTemp = $_POST["BatteryInitialTemp"];
		$batteryInitialTemp = stripslashes($batteryInitialTemp);
		$batteryInitialTemp = mysqli_real_escape_string($databaseConnection, $batteryInitialTemp);
		if ($batteryInitialTemp == "") $batteryInitialTemp = "NULL";
		$batteryHighestTemp = $_POST["BatteryHighestTemp"];
		$batteryHighestTemp = stripslashes($batteryHighestTemp);
		$batteryHighestTemp = mysqli_real_escape_string($databaseConnection, $batteryHighestTemp);
		if ($batteryHighestTemp == "") $batteryHighestTemp = "NULL";
		$dischargeMinutes = $_POST["DischargeMinutes"];
		$dischargeMinutes = stripslashes($dischargeMinutes);
		$dischargeMinutes = mysqli_real_escape_string($databaseConnection, $dischargeMinutes);
		if ($dischargeMinutes == "") $dischargeMinutes = "NULL";
		$databaseConnect->updateSqlTableData("UPDATE tblbatterydischarge SET `MilliOhms` = $milliOhms, `Capacity` = $capacity, `BatteryInitialTemp` = $batteryInitialTemp, `BatteryHighestTemp` = $batteryHighestTemp, `DischargeMinutes` = $dischargeMinutes, `Modified` = '$dateToday' WHERE `BatteryDischargeID` = $batteryDischargeID");
		echo "Updated";
	}
?>