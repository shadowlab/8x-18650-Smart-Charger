<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryBarcode']) && $_POST['BatteryBarcode'] != "") 
	{	
		$databaseConnection = $databaseConnect->getSqlConnection();
		$batteryBarcode = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryBarcode"]));
		$arrayBattery = $databaseConnect->getSqlTableData("SELECT tblbatterydischarge.BatteryDischargeID, tblbattery.BatteryBarcode, tblbatterydischarge.CDModuleID, tblbatterydischarge.MilliOhms, tblbatterydischarge.Capacity, tblbatterydischarge.BatteryInitialTemp, tblbatterydischarge.BatteryHighestTemp, tblbatterydischarge.DischargeMinutes, tblbatterydischarge.Created, tblbatterytype.BatteryPhotoFile, concat(tblbatterytype.BatteryTypeID, ' - ', tblbatterytype.BatteryType, ' - ', tblbatterytype.BatteryBrand, ' - ', tblbatterytype.BatteryModel) AS BatteryTypeList, tblbatteryassigned.BatteryAssignedID 
		FROM tblbatterydischarge 
		LEFT JOIN tblbattery ON tblbattery.BatteryID = tblbatterydischarge.BatteryID
		LEFT JOIN tblbatterytype ON tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID
		LEFT JOIN tblbatteryassigned ON tblbattery.BatteryID = tblbatteryassigned.BatteryID
		WHERE tblbattery.BatteryBarcode = '$batteryBarcode' AND tblbattery.UserID = $userID");
		if(!empty($arrayBattery)) echo json_encode($arrayBattery);
	}
?>