<?php
session_start();
include "./ajax_php_session_user.php";
$databaseConnect = new dataBaseClass();
if ((isset($_POST['BatteryType']) && !empty($_POST['BatteryType'])) || $_POST['BatteryTypeApproved'] == "0") {
	$batteryType = stripslashes($_POST['BatteryType']);
	if (isset($_POST['BatteryTypeApproved']) && $_POST['BatteryTypeApproved'] != "0") {
		$arrayBatteryType = $databaseConnect->getSqlTableData("SELECT *, CONCAT(`BatteryTypeID`, ' - ', `BatteryType`, ' - ', `BatteryBrand`, ' - ', `BatteryModel`) AS BatteryTypeList FROM tblbatterytype WHERE (`BatteryType` LIKE '%$batteryType%' OR `BatteryBrand` LIKE '%$batteryType%' OR `BatteryModel` LIKE '%$batteryType%' OR `BatteryColour` LIKE '%$batteryType%' OR `BatteryRatedCapacity` LIKE '%$batteryType%')");
	} else if (isset($_POST['BatteryTypeApproved']) && $_POST['BatteryTypeApproved'] == "0") {
		$arrayBatteryType = $databaseConnect->getSqlTableData("SELECT *, CONCAT(`BatteryTypeID`, ' - ', `BatteryType`, ' - ', `BatteryBrand`, ' - ', `BatteryModel`) AS BatteryTypeList FROM tblbatterytype WHERE BatteryTypeApproved = 0 ORDER BY BatteryBrand ASC");
	} else {
		$arrayBatteryType = $databaseConnect->getSqlTableData("SELECT *, CONCAT(`BatteryTypeID`, ' - ', `BatteryType`, ' - ', `BatteryBrand`, ' - ', `BatteryModel`) AS BatteryTypeList FROM tblbatterytype WHERE BatteryTypeApproved = 1 AND (`BatteryType` LIKE '%$batteryType%' OR `BatteryBrand` LIKE '%$batteryType%' OR `BatteryModel` LIKE '%$batteryType%' OR `BatteryColour` LIKE '%$batteryType%' OR `BatteryRatedCapacity` LIKE '%$batteryType%')");
	}
} else {
	$arrayBatteryType = $databaseConnect->getSqlTableData("SELECT *, CONCAT(`BatteryTypeID`, ' - ', `BatteryType`, ' - ', `BatteryBrand`, ' - ', `BatteryModel`) AS BatteryTypeList FROM tblbatterytype WHERE BatteryTypeApproved = 1 ORDER BY BatteryBrand ASC");
}
if (!empty($arrayBatteryType)) echo json_encode($arrayBatteryType);
