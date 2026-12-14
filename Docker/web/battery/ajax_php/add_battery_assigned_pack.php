<?php
session_start();
include "./ajax_php_session_user.php";
$returnValue = "";
if (isset($_POST['BatteryBarcode']) && !empty($_POST['BatteryBarcode']) && isset($_POST['BatterySubPackID']) && !empty($_POST['BatterySubPackID'])) {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batteryBarcode = mysqli_real_escape_string($databaseConnection, stripslashes($_POST['BatteryBarcode']));
	$batterySubPackID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST['BatterySubPackID']));
	$arrayBatteryBarcodeCheck = $databaseConnect->getSqlTableData("SELECT tblbattery.BatteryID, tblbatteryassigned.BatterySubPackID, tblbatterydischarge.Capacity
		FROM tblbatteryassigned 
		RIGHT JOIN tblbattery ON tblbatteryassigned.BatteryID = tblbattery.BatteryID
		LEFT JOIN tblbatterydischarge ON tblbatterydischarge.BatteryID = tblbattery.BatteryID 
		WHERE tblbattery.BatteryBarcode = '$batteryBarcode' AND tblbattery.UserID = $userID");
	if (!empty($arrayBatteryBarcodeCheck)) {
		$capacity = $arrayBatteryBarcodeCheck[0]["Capacity"];
		if ($capacity != NULL) {
			if ($arrayBatteryBarcodeCheck[0]["BatterySubPackID"] == NULL) {
				// Add to Assigned
				$dateToday = date("Y-m-d H:i:s");
				$batteryID = $arrayBatteryBarcodeCheck[0]["BatteryID"];
				$newBatteryAssignedID = $databaseConnect->insertSqlTableData("INSERT INTO tblbatteryassigned (BatterySubPackID, BatteryID, InUse, Created, Modified) VALUES ($batterySubPackID, $batteryID, 1, '$dateToday', '$dateToday')");
				if ($newBatteryAssignedID !== NULL) {
					$arraySubPackCapacity = $databaseConnect->getSqlTableData("SELECT BatterySubPackCapacity FROM tblbatterysubpack WHERE BatterySubPackID = $batterySubPackID");
					if (!empty($arraySubPackCapacity) && $arraySubPackCapacity[0]['BatterySubPackCapacity'] != NULL) {
						$newSubPackCapacity = $arraySubPackCapacity[0]['BatterySubPackCapacity'] + $capacity;
						$databaseConnect->updateSqlTableData("UPDATE tblbatterysubpack SET BatterySubPackCapacity = $newSubPackCapacity WHERE BatterySubPackID = $batterySubPackID");
						// Successful
						$returnValue = "S0";
					} else {
						// Sub Pack Capacity Missing
						$returnValue = "E6";
					}
				} else {
					// Create Battery Assigned SQL Error
					$returnValue = "E3";
				}
			} else {
				// Battery Already Assigned to a Pack
				$returnValue = "E1";
			}
		} else {
			// Battery does not have a discharge record
			$returnValue = "E5";
		}
	} else {
		// Battery Barcode does not exist
		$returnValue = "E2";
	}
} else {
	// Missing POST Input
	$returnValue = "E4";
}
echo $returnValue;
