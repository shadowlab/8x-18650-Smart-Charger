<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryBarcode']) && !empty($_POST['BatteryBarcode']))
	{
		$databaseConnection = $databaseConnect->getSqlConnection();
		$batteryBarcode = $_POST['BatteryBarcode'];
		$batteryBarcode = stripslashes($batteryBarcode);
		$batteryBarcode = mysqli_real_escape_string($databaseConnection, $batteryBarcode);
		$arrayBatteryBarcodeCheck = $databaseConnect->getSqlTableData("SELECT BatteryID FROM tblbattery WHERE `BatteryBarcode` = '$batteryBarcode' AND `UserID` = $userID");
		if (!empty($arrayBatteryBarcodeCheck))
		{
			echo $arrayBatteryBarcodeCheck[0]["BatteryID"];
		} else {
			echo "0";
		}
	}
?>