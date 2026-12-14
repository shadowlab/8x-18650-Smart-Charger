<?php
session_start();
include "./ajax_php_session_user.php";
if (
	isset($_POST['BatteryType']) && !empty($_POST['BatteryType'])
	&& isset($_POST['BatteryTypeID']) && !empty($_POST['BatteryTypeID'])
	&& isset($_POST['BatteryChemistry']) && !empty($_POST['BatteryChemistry'])
	&& isset($_POST['BatteryBrand']) && !empty($_POST['BatteryBrand'])
	&& isset($_POST['BatteryModel']) && !empty($_POST['BatteryModel'])
	&& isset($_POST['BatteryColour']) && !empty($_POST['BatteryColour'])
	&& isset($_POST['BatteryRingColour']) && !empty($_POST['BatteryRingColour'])
	&& isset($_POST['BatteryNominalVoltage']) && !empty($_POST['BatteryNominalVoltage'])
	&& isset($_POST['BatteryRatedCapacity']) && !empty($_POST['BatteryRatedCapacity'])
) {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batteryType = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryType"]));
	$batteryTypeID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryTypeID"]));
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
	$batteryTypeApproved = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryTypeApproved"]));

	if ($batteryChargingVoltage == "") $batteryChargingVoltage = "NULL";
	if ($batteryChargingAmps == "") $batteryChargingAmps = "NULL";
	if ($batteryMaxChargingAmps == "") $batteryMaxChargingAmps = "NULL";
	if ($batteryCutOffVoltage == "") $batteryCutOffVoltage = "NULL";
	if ($batteryDischargeAmps == "") $batteryDischargeAmps = "NULL";
	if ($batteryMaxDischargeAmps == "") $batteryMaxDischargeAmps = "NULL";

	$dateToday = date("Y-m-d H:i:s");
	$databaseConnect->updateSqlTableData("UPDATE tblbatterytype SET `BatteryType` = '$batteryType', `BatteryChemistry` = '$batteryChemistry', `BatteryBrand` = '$batteryBrand', `BatteryModel` = '$batteryModel', `BatteryColour` = '$batteryColour', `BatteryRingColour` = '$batteryRingColour', `BatteryNominalVoltage` = $batteryNominalVoltage, `BatteryRatedCapacity` = $batteryRatedCapacity, `BatteryChargingVoltage` = $batteryChargingVoltage, `BatteryChargingAmps` = $batteryChargingAmps, `BatteryMaxChargingAmps` = $batteryMaxChargingAmps, `BatteryCutOffVoltage` = $batteryCutOffVoltage, `BatteryDischargeAmps` = $batteryDischargeAmps, `BatteryMaxDischargeAmps` = $batteryMaxDischargeAmps, `BatteryTypeApproved` = $batteryTypeApproved, `Modified` = '$dateToday' WHERE `BatteryTypeID` = $batteryTypeID");
	if ($tempFileName != "") {
		if (!copy('../upload/' . $tempFileName . '.jpg', '../battery_type_photo/' . $batteryTypeID . '.jpg')) {
			echo "E2"; // ERROR: Copy Battery Photo
		}
		unlink('../upload/' . $tempFileName . '.jpg'); // Delete Temp Photo File
	}
	echo "S0";
} else {
	echo "E4"; // ERROR: Missing AJAX Inputs
}
