<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if (isset($_POST["BatteryPackID"]) && isset($_POST["BatteryPackID"]))
	{
		$databaseConnection = $databaseConnect->getSqlConnection();
		$dateToday = date("Y-m-d H:i:s");
		$batteryPackID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryPackID"]));
		$batteryPackName = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryPackName"]));
		$batteryPackDescription = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryPackDescription"]));
		$batteryPackBarcode = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryPackBarcode"]));
		$batteryPackCapacity = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryPackCapacity"]));
		$batteryPackTestedCapacity = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryPackTestedCapacity"]));
		if(!$batteryPackCapacity) $batteryPackCapacity = 0;
		if(!$batteryPackTestedCapacity) $batteryPackTestedCapacity = 0;
		$databaseConnect->updateSqlTableData("UPDATE tblbatterypack SET `BatteryPackName` = '$batteryPackName', `BatteryPackDescription` = '$batteryPackDescription', `BatteryPackBarcode` = '$batteryPackBarcode', `BatteryPackCapacity` = $batteryPackCapacity, `BatteryPackTestedCapacity` = $batteryPackTestedCapacity, `Modified` = '$dateToday' WHERE `BatteryPackID` = $batteryPackID");
		echo "Updated";
	}
