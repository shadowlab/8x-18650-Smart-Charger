<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryID']) && $_POST['BatteryID'] != "") 
	{	
		$batteryID = $_POST["BatteryID"];
		$arrayBattery = $databaseConnect->getSqlTableData("SELECT tblbatterydischarge.BatteryDischargeID, tblbattery.BatteryBarcode, tblbatterydischarge.CDModuleID, tblbatterydischarge.MilliOhms, tblbatterydischarge.Capacity, tblbatterydischarge.BatteryInitialTemp, tblbatterydischarge.BatteryHighestTemp, tblbatterydischarge.DischargeMinutes, tblbatterydischarge.Created, tblbatterytype.BatteryPhotoFile FROM tblbatterydischarge, tblbattery, tblbatterytype WHERE tblbattery.BatteryID = tblbatterydischarge.BatteryID AND tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID AND tblbattery.BatteryID = '$batteryID' AND tblbattery.UserID = $userID");
		if(!empty($arrayBattery)) echo json_encode($arrayBattery);

	}
?>