<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryBarcodes']) && !empty($_POST['BatteryBarcodes']))
	{
		$outputReport = array();
		$databaseConnection = $databaseConnect->getSqlConnection();
		$batteryBarcodes = $_POST['BatteryBarcodes'];
		$batteryBarcodes = stripslashes($batteryBarcodes);
		$batteryBarcodes = json_decode($batteryBarcodes);
		foreach ($batteryBarcodes as $batteryBarcode)
		{
			if($batteryBarcode !== "")
			{
				$arrayBatteryBarcodeCheck = $databaseConnect->getSqlTableData("SELECT BatteryID FROM tblbattery WHERE `BatteryBarcode` = '$batteryBarcode' AND `UserID` = $userID");
				if (empty($arrayBatteryBarcodeCheck))
				{
					array_push($outputReport ,0);
				} else {
					array_push($outputReport ,1);					
				}
			}
		}
		if(!empty($outputReport)) echo json_encode($outputReport);
	}
?>