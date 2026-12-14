<?php
	include "../lib/class.database.php";
	if(isset($_GET['BatteryBarcode']) && $_GET['BatteryBarcode'] != "" && isset($_GET['UserHash']) && $_GET['UserHash'] != "")
	{	
		$databaseConnect = new dataBaseClass();
		$databaseConnection = $databaseConnect->getSqlConnection();
		$batteryBarcode = $_GET['BatteryBarcode'];
		$userHash = $_GET['UserHash'];
		$batteryBarcode = stripslashes($batteryBarcode);
		$batteryBarcode = mysqli_real_escape_string($databaseConnection, $batteryBarcode);
		$userHash = stripslashes($userHash);
		$userHash = mysqli_real_escape_string($databaseConnection, $userHash);
		$arrayBattery = $databaseConnect->getSqlTableData("SELECT tblbatterytype.BatteryCutOffVoltage FROM tblbattery, tblbatterytype, tblusers WHERE tblbattery.BatteryBarcode = '$batteryBarcode' AND tblbatterytype.BatteryTypeID = tblbattery.BatteryTypeID AND tblusers.UserHash = '$userHash'");
		if (!empty($arrayBattery))
		{ 
			$batteryCutOffVoltage= $arrayBattery[0]["BatteryCutOffVoltage"];
			echo "<CUT_OFF_VOLTAGE_" . $batteryCutOffVoltage . ">";
		} else {
			echo "<ERROR_NO_BARCODE_DB>";
		}
	} else {
		echo "<ERROR_NO_BARCODE_INPUT>";
	}
?>