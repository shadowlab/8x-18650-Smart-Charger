<?php
session_start();
include "./ajax_php_session_user.php";
if (isset($_POST['BatteryBarcode']) && !empty($_POST['BatteryBarcode']) && isset($_POST['CDModuleID']) && !empty($_POST['CDModuleID']) && isset($_POST['CDUnitID']) && !empty($_POST['CDUnitID'])) {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batteryBarcode = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryBarcode"]));
	$CDModuleID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["CDModuleID"]));
	$CDUnitID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["CDUnitID"]));
	// Check for Duplicate Battery Barcodes
	$arrayBatteryBarcodeDuplicates = $databaseConnect->getSqlTableData("SELECT CDModuleID FROM tblcdmoduleview WHERE CDUnitID = $CDUnitID AND BatteryBarcode = '$batteryBarcode' AND CDModuleID <> $CDModuleID");
	if (empty($arrayBatteryBarcodeDuplicates)) {
		$arrayBatteryBarcodeType = $databaseConnect->getSqlTableData("SELECT concat(tblbatterytype.BatteryType, ' - ', tblbatterytype.BatteryBrand, ' - ', tblbatterytype.BatteryModel) as BatteryTypeList  
		FROM tblbattery
		LEFT JOIN tblbatterytype 
		ON tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID 
		WHERE BatteryBarcode = '$batteryBarcode' AND UserID = $userID");
		if (!empty($arrayBatteryBarcodeType)) {
			$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET BatteryBarcode = '$batteryBarcode' WHERE CDModuleID = '$CDModuleID'");
			echo json_encode($arrayBatteryBarcodeType);
		} else {
			echo "1"; // Battery Not Found
		}
	} else {
		echo "2"; // Battery Barcode Duplicate Found
	}
}
