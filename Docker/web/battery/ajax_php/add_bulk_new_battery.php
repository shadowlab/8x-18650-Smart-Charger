<?php
session_start();
include "./ajax_php_session_user.php";
if (isset($_POST['BatteryBarcodes']) && !empty($_POST['BatteryBarcodes']) && isset($_POST['BatteryTypeID']) && !empty($_POST['BatteryTypeID'])) {
	$outputReport = array();
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batteryBarcodes = $_POST['BatteryBarcodes'];
	$batteryTypeID = $_POST['BatteryTypeID'];
	$batteryTypeID = stripslashes($batteryTypeID);
	$batteryTypeID = mysqli_real_escape_string($databaseConnection, $batteryTypeID);
	$batteryBarcodes = stripslashes($batteryBarcodes);
	$batteryBarcodes = json_decode($batteryBarcodes);
	$dateToday = date("Y-m-d H:i:s");
	foreach ($batteryBarcodes as $batteryBarcode) {
		if ($batteryBarcode !== "") {
			if (!preg_match('/^.*[^a-zA-Z0-9].*$/', $batteryBarcode)) {
				$arrayBatteryBarcodeCheck = $databaseConnect->getSqlTableData("SELECT BatteryID FROM tblbattery WHERE `BatteryBarcode` = '$batteryBarcode' AND UserID = $userID");
				if (empty($arrayBatteryBarcodeCheck)) {
					$newBatteryID = $databaseConnect->insertSqlTableData("INSERT INTO tblbattery (UserID, BatteryTypeID, BatteryBarcode, BatteryFaultCodeID, Created, Modified) VALUES ('$userID', '$batteryTypeID', '$batteryBarcode', 0, '$dateToday', '$dateToday')");
					if ($newBatteryID == NULL) {
						//echo "Battery: $batteryBarcode An error has occurred updating the Database! -> tblbattery Table ";
						array_push($outputReport, "Battery: $batteryBarcode An error has occurred updating the Database! -> tblbattery Table");
					} else {
						//echo "Battery: $batteryBarcode Added";
						array_push($outputReport, "Added - Battery: $batteryBarcode");
					}
				} else {
					//echo "Battery: $batteryBarcode already exists!";
					array_push($outputReport, "Already Exists - Battery: $batteryBarcode");
				}
			} else { 
				array_push($outputReport, "Contains Non Alpha Numeric Characters - Battery: $batteryBarcode");
			}
		}
	}
	if (!empty($outputReport)) echo json_encode($outputReport);
}
