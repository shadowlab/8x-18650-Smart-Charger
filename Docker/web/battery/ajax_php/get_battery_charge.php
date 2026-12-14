<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryBarcode']) && $_POST['BatteryBarcode'] != "") 
	{	
		$batteryBarcode = $_POST["BatteryBarcode"];
		$arrayBattery = $databaseConnect->getSqlTableData("SELECT tblbatterycharge.BatteryChargeID, tblbattery.BatteryBarcode, tblbatterycharge.CDModuleID, tblbatterycharge.BatteryInitialVoltage, tblbatterycharge.BatteryFinalVoltage, tblbatterycharge.BatteryInitialTemp, tblbatterycharge.BatteryHighestTemp, tblbatterycharge.ChargeMinutes, tblbatterycharge.Created, tblbatterytype.BatteryPhotoFile, concat(tblbatterytype.BatteryTypeID, ' - ', tblbatterytype.BatteryType, ' - ', tblbatterytype.BatteryBrand, ' - ', tblbatterytype.BatteryModel) as BatteryTypeList FROM tblbatterycharge, tblbattery, tblbatterytype WHERE tblbattery.BatteryID = tblbatterycharge.BatteryID AND tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID AND tblbattery.BatteryBarcode = '$batteryBarcode' AND tblbattery.UserID = $userID");
		if(!empty($arrayBattery)) echo json_encode($arrayBattery);

	}
?>