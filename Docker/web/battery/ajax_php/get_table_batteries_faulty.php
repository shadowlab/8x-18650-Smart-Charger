<?php
	session_start();	
	include "./ajax_php_session_user.php";
	$arrayOutput = $databaseConnect->getSqlTableData("SELECT tblbattery.BatteryBarcode, tblbatterytype.BatteryType, tblbatterytype.BatteryChemistry, tblbatterytype.BatteryBrand, tblbatterytype.BatteryModel, tblbatterytype.BatteryColour, tblbatterytype.BatteryRatedCapacity, tblbatteryfaultcode.BatteryFaultType, tblbattery.Created FROM tblbattery, tblbatterytype, tblbatteryfaultcode WHERE tblbattery.UserID = $userID AND tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID AND tblbattery.BatteryFaultCodeID = tblbatteryfaultcode.BatteryFaultCodeID AND tblbattery.BatteryFaultCodeID <> 0");
	if(!empty($arrayOutput))echo json_encode($arrayOutput);
?>