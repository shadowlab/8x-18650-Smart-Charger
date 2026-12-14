<?php
	session_start();	
	include "./ajax_php_session_user.php";	
	if ($_SERVER["REQUEST_METHOD"] == "POST") 
	{
		if(isset($_POST['BatteryBarcode']) && $_POST['BatteryBarcode'] != "") 
		{
			$databaseConnect = new dataBaseClass();
			$batteryBarcode = $_POST['BatteryBarcode'];
			$arrayBattery = $databaseConnect->getSqlTableData("SELECT tblbattery.BatteryID, tblbattery.BatteryBarcode, tblbatteryfaultcode.BatteryFaultCodeID, tblbatteryfaultcode.BatteryFaultType, tblbatterydischarge.Capacity, tblbatterydischarge.MilliOhms, tblbatterytype.BatteryType,tblbatterytype.BatteryBrand, tblbatterytype.BatteryModel, tblbatterytype.BatteryColour, tblbatterytype.BatteryRingColour, tblbatterytype.BatteryRatedCapacity,tblbatterytype.BatteryCutOffVoltage, tblbatterytype.BatteryPhotoFile, tblbatteryassigned.BatteryPackID, concat(tblbatterytype.BatteryTypeID, ' - ', tblbatterytype.BatteryType, ' - ', tblbatterytype.BatteryBrand, ' - ', tblbatterytype.BatteryModel) as BatteryTypeList  
			FROM tblbattery
			LEFT JOIN tblbatterytype 
			ON tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID 
			LEFT JOIN tblbatterydischarge 
			ON tblbattery.BatteryID = tblbatterydischarge.BatteryID 
			LEFT JOIN tblbatteryassigned 
			ON tblbattery.BatteryID = tblbatteryassigned.BatteryID
			LEFT JOIN tblbatteryfaultcode 
			ON tblbattery.BatteryFaultCodeID = tblbatteryfaultcode.BatteryFaultCodeID
			WHERE BatteryBarcode = '$batteryBarcode' AND tblbattery.UserID = $userID");
			if(!empty($arrayBattery))echo json_encode($arrayBattery);
		}
	}
?>