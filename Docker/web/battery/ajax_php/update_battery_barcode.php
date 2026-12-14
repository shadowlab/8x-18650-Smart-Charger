<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['NewBatteryBarcode']) && !empty($_POST['NewBatteryBarcode']) && isset($_POST['BatteryID']) && !empty($_POST['BatteryID']))
	{
		$databaseConnect = new dataBaseClass();
		$batteryBarcode = $_POST['NewBatteryBarcode'];
		$batteryID = $_POST['BatteryID'];
		$batteryBarcode = stripslashes($batteryBarcode);
		$batteryID = stripslashes($batteryID);
		$dateToday = date("Y-m-d H:i:s");
		$arrayBatteryBarcodeCheck = $databaseConnect->getSqlTableData("SELECT BatteryID FROM tblbattery WHERE BatteryBarcode = '$batteryBarcode' AND UserID = $userID");
		if (empty($arrayBatteryBarcodeCheck))
		{
			$databaseConnect->updateSqlTableData("UPDATE tblbattery SET BatteryBarcode = '$batteryBarcode', Modified = '$dateToday' WHERE tblbattery.BatteryID = $batteryID");
		} else {
			echo "Battery Barcode: $batteryBarcode already exists!";
		}
	}
?>