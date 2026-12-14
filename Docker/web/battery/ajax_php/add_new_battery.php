<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryBarcode']) && !empty($_POST['BatteryBarcode']) && isset($_POST['BatteryTypeID']) && !empty($_POST['BatteryTypeID']))
	{
		$databaseConnect = new dataBaseClass();
		$batteryBarcode = $_POST['BatteryBarcode'];
		$batteryTypeID = $_POST['BatteryTypeID'];
		$batteryBarcode = stripslashes($batteryBarcode);
		$batteryTypeID = stripslashes($batteryTypeID);
		$dateToday = date("Y-m-d H:i:s");
		$arrayBatteryBarcodeCheck = $databaseConnect->getSqlTableData("SELECT BatteryID FROM tblbattery WHERE `BatteryBarcode` = '$batteryBarcode' AND UserID = $userID");
		if (empty($arrayBatteryBarcodeCheck))
		{
			$newBatteryID = $databaseConnect->insertSqlTableData("INSERT INTO tblbattery (UserID, BatteryTypeID, BatteryBarcode, BatteryFaultCodeID, Created, Modified) VALUES ('$userID', '$batteryTypeID', '$batteryBarcode', 0, '$dateToday', '$dateToday')");
			if ($newBatteryID == NULL) 
			{
				echo "An error has occurred updating the Database!";
			} else {
				//echo "Success";
			}
		} else {
			echo "Battery Barcode: $batteryBarcode already exists!";
		}
	}
?>