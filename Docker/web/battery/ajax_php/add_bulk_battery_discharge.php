<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryBarcodes']) && !empty($_POST['BatteryBarcodes']) && isset($_POST['BatteryMilliAmps']) && !empty($_POST['BatteryMilliAmps']) && isset($_POST['BatteryMilliOhms']) && !empty($_POST['BatteryMilliOhms']) && isset($_POST['CDModuleID']) && !empty($_POST['CDModuleID']))
	{
		$outputReport = array();
		$batteryBarcodes = $_POST['BatteryBarcodes'];
		$batteryBarcodes = stripslashes($batteryBarcodes);
		$batteryBarcodes = json_decode($batteryBarcodes);
		$capacity = $_POST['BatteryMilliAmps'];
		$capacity = stripslashes($capacity);
		$capacity = json_decode($capacity);
		$milliOhms = $_POST['BatteryMilliOhms'];
		$milliOhms = stripslashes($milliOhms);
		$milliOhms = json_decode($milliOhms);
		$CDModuleID = $_POST['CDModuleID'];
		$CDModuleID = stripslashes($CDModuleID);
		//$CDModuleID = json_decode($CDModuleID);
		$dateToday = date("Y-m-d H:i:s");
		$i = 0;
		foreach ($batteryBarcodes as $batteryBarcode)
		{
			if($batteryBarcode !== "")
			{
				$arrayBatteryBarcodeCheck = $databaseConnect->getSqlTableData("SELECT BatteryID FROM tblbattery WHERE `BatteryBarcode` = '$batteryBarcode' AND `UserID` = $userID");
				if (!empty($arrayBatteryBarcodeCheck))
				{	
					$batteryID = $arrayBatteryBarcodeCheck[0]['BatteryID'];
					$newBatteryDischarge = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterydischarge (UserID, BatteryID, CDModuleID, MilliOhms, Capacity, BatteryInitialTemp, BatteryHighestTemp, DischargeMinutes, Created, Modified) VALUES ($userID, $batteryID, $CDModuleID, $milliOhms[$i], $capacity[$i], 0, 0, 0, '$dateToday', '$dateToday')");
					if (!empty($newBatteryDischarge))
					{	
						array_push($outputReport, "Battery Barcode: " . $batteryBarcode . " discharge record added");
					} else {
						array_push($outputReport, "Battery Barcode: " . $batteryBarcode . " ERROR Database: ");
					}
				} else {
				
					array_push($outputReport, "Battery Barcode: " . $batteryBarcode . " not found");					
				}
			}
			$i++;
		}
		if(!empty($outputReport)) echo json_encode($outputReport);
	}
?>