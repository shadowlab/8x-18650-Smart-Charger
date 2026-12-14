<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryBarcode']) && !empty($_POST['BatteryBarcode']) && isset($_POST['BatteryDischargeID']) && !empty($_POST['BatteryDischargeID']))
	{
		$databaseConnection = $databaseConnect->getSqlConnection();
		$batteryBarcode = $_POST['BatteryBarcode'];
		$batteryBarcode = stripslashes($batteryBarcode);
		$batteryBarcode = mysqli_real_escape_string($databaseConnection, $batteryBarcode);
		$batteryDischargeID = $_POST['BatteryDischargeID'];
		$batteryDischargeID = stripslashes($batteryDischargeID);
		$batteryDischargeID = mysqli_real_escape_string($databaseConnection, $batteryDischargeID);		
		$arrayBatteryBarcodeCheck = $databaseConnect->getSqlTableData("SELECT BatteryID FROM tblbattery WHERE `BatteryBarcode` = '$batteryBarcode' AND `UserID` = $userID");
		if (!empty($arrayBatteryBarcodeCheck))
		{
			$batteryID = $arrayBatteryBarcodeCheck[0]["BatteryID"];
			$dateToday = date("Y-m-d H:i:s");
			$databaseConnect->updateSqlTableData("UPDATE tblbatterydischarge SET `BatteryID` = $batteryID, `Modified` = '$dateToday' WHERE `BatteryDischargeID` = $batteryDischargeID");
			echo "1";
		} else {
			echo "0";
		}
	}
?>