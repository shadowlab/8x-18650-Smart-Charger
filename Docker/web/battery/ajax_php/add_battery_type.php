<?php
session_start();
include "./ajax_php_session_user.php";
if (
	isset($_POST['BatteryType']) && !empty($_POST['BatteryType'])
	&& isset($_POST['BatteryChemistry']) && !empty($_POST['BatteryChemistry'])
	&& isset($_POST['BatteryBrand']) && !empty($_POST['BatteryBrand'])
	&& isset($_POST['BatteryModel']) && !empty($_POST['BatteryModel'])
	&& isset($_POST['BatteryColour']) && !empty($_POST['BatteryColour'])
	&& isset($_POST['BatteryRingColour']) && !empty($_POST['BatteryRingColour'])
	&& isset($_POST['BatteryNominalVoltage']) && !empty($_POST['BatteryNominalVoltage'])
	&& isset($_POST['BatteryRatedCapacity']) && !empty($_POST['BatteryRatedCapacity'])
	&& isset($_POST['TempFileName']) && !empty($_POST['TempFileName'])
) {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batteryType = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryType"]));
	$batteryChemistry = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryChemistry"]));
	$batteryBrand = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryBrand"]));
	$batteryModel = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryModel"]));
	$batteryColour = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryColour"]));
	$batteryRingColour = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryRingColour"]));
	$batteryNominalVoltage = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryNominalVoltage"]));
	$batteryRatedCapacity = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryRatedCapacity"]));
	$batteryChargingVoltage = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryChargingVoltage"]));
	$batteryChargingAmps = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryChargingAmps"]));
	$batteryMaxChargingAmps = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryMaxChargingAmps"]));
	$batteryCutOffVoltage = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryCutOffVoltage"]));
	$batteryDischargeAmps = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryDischargeAmps"]));
	$batteryMaxDischargeAmps = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryMaxDischargeAmps"]));
	$tempFileName = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["TempFileName"]));

	if ($batteryChargingVoltage == "") $batteryChargingVoltage = "NULL";
	if ($batteryChargingAmps == "") $batteryChargingAmps = "NULL";
	if ($batteryMaxChargingAmps == "") $batteryMaxChargingAmps = "NULL";
	if ($batteryCutOffVoltage == "") $batteryCutOffVoltage = "NULL";
	if ($batteryDischargeAmps == "") $batteryDischargeAmps = "NULL";
	if ($batteryMaxDischargeAmps == "") $batteryMaxDischargeAmps = "NULL";

	$userAccessLevel = $_SESSION['useraccesslevel'];
	if ($userAccessLevel > 1) {
		$batteryTypeApproved = 0;
	} else {
		$batteryTypeApproved = 1;
	}
	$dateToday = date("Y-m-d H:i:s");
	$newBatteryType = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterytype (BatteryType, BatteryChemistry, BatteryBrand, BatteryModel, BatteryColour, BatteryRingColour, BatteryNominalVoltage, BatteryRatedCapacity, BatteryChargingVoltage, BatteryChargingAmps, BatteryMaxChargingAmps, BatteryCutOffVoltage, BatteryDischargeAmps, BatteryMaxDischargeAmps, BatteryPhotoFile, BatteryTypeApproved, Created, Modified) VALUES ('$batteryType', '$batteryChemistry', '$batteryBrand', '$batteryModel', '$batteryColour', '$batteryRingColour', $batteryNominalVoltage, $batteryRatedCapacity, $batteryChargingVoltage, $batteryChargingAmps, $batteryMaxChargingAmps, $batteryCutOffVoltage, $batteryDischargeAmps, $batteryMaxDischargeAmps, '', $batteryTypeApproved, '$dateToday', '$dateToday')");
	if (!empty($newBatteryType)) {
		$newBatteryPhotoFile = $newBatteryType . ".jpg";
		if (!copy('../upload/' . $tempFileName . '.jpg', '../battery_type_photo/' . $newBatteryType . '.jpg')) {
			echo "E2"; // ERROR: Copy Battery Photo
		}
		$databaseConnect->updateSqlTableData("UPDATE tblbatterytype SET `BatteryPhotoFile` = '$newBatteryPhotoFile' WHERE `BatteryTypeID` = $newBatteryType");
		unlink('../upload/' . $tempFileName . '.jpg'); // Delete Temp Photo File
		if($batteryTypeApproved == 0) {
			echo "S1"; // Pending Approval - Successful
		} else {
			echo "S0"; // Approved - Successful
		}
	} else { 
		echo "E3"; // ERROR: SQL Insert Failed
	}
} else {
	echo "E4"; // ERROR: Missing AJAX Inputs
}
