<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryBarcodes']) && !empty($_POST['BatteryBarcodes']) && isset($_POST['CDModuleID']) && !empty($_POST['CDModuleID']) && isset($_POST['BatteryInitialVoltage']) && !empty($_POST['BatteryInitialVoltage']) && isset($_POST['BatteryFinalVoltage']) && !empty($_POST['BatteryFinalVoltage']) && isset($_POST['ChargeMinutes']) && !empty($_POST['ChargeMinutes']) && isset($_POST['BatteryInitialTemp']) && !empty($_POST['BatteryInitialTemp']) && isset($_POST['BatteryHighestTemp']) && !empty($_POST['BatteryHighestTemp']))
	{
		$outputReport = array();
		$batteryBarcodes = $_POST['BatteryBarcodes'];
		$batteryBarcodes = stripslashes($batteryBarcodes);
		$batteryBarcodes = json_decode($batteryBarcodes);
		$CDModuleID = $_POST['CDModuleID'];
		$CDModuleID = stripslashes($CDModuleID);
		//$CDModuleID = json_decode($CDModuleID);
		$batteryInitialVoltage = $_POST['BatteryInitialVoltage'];
		$batteryInitialVoltage = stripslashes($batteryInitialVoltage);
		$batteryInitialVoltage = json_decode($batteryInitialVoltage);
		$batteryFinalVoltage = $_POST['BatteryFinalVoltage'];
		$batteryFinalVoltage = stripslashes($batteryFinalVoltage);
		$batteryFinalVoltage = json_decode($batteryFinalVoltage);
		$chargeMinutes = $_POST['ChargeMinutes'];
		$chargeMinutes = stripslashes($chargeMinutes);
		$chargeMinutes = json_decode($chargeMinutes);
		$batteryInitialTemp = $_POST['BatteryInitialTemp'];
		$batteryInitialTemp = stripslashes($batteryInitialTemp);
		$batteryInitialTemp = json_decode($batteryInitialTemp);
		$batteryHighestTemp = $_POST['BatteryHighestTemp'];
		$batteryHighestTemp = stripslashes($batteryHighestTemp);
		$batteryHighestTemp = json_decode($batteryHighestTemp);					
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
					if ($batteryInitialVoltage[$i] == "") $batteryInitialVoltage[$i] = "NULL";
					if ($batteryFinalVoltage[$i] == "") $batteryFinalVoltage[$i] = "NULL";					
					if ($chargeMinutes[$i] == "") $chargeMinutes[$i] = "NULL";					
					if ($batteryInitialTemp[$i] == "") $batteryInitialTemp[$i] = "NULL";					
					if ($batteryHighestTemp[$i] == "") $batteryHighestTemp[$i] = "NULL";						
					$newBatteryCharge = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterycharge (UserID, BatteryID, CDModuleID, BatteryInitialVoltage, BatteryFinalVoltage, ChargeMinutes, BatteryInitialTemp, BatteryHighestTemp, Created, Modified) VALUES ($userID, $batteryID, $CDModuleID, $batteryInitialVoltage[$i], $batteryFinalVoltage[$i], $chargeMinutes[$i], $batteryInitialTemp[$i], $batteryHighestTemp[$i], '$dateToday', '$dateToday')");
					if (!empty($newBatteryCharge))
					{	
						array_push($outputReport, "Battery Barcode: " . $batteryBarcode . " charge record added");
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