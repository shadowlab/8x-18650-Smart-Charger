<?php
	session_start();	
	include "./ajax_php_session_user.php";
	$arrayOutput = $databaseConnect->getSqlTableData("SELECT tblbatterycharge.Created, CONCAT(tblcdtype.CDTypeName, ' - ', 'ID:', tblcdmodule.CDUnitID, ' - ', 'Slot:', tblcdmodule.CDModuleNumber) AS Charger, tblbattery.BatteryBarcode, tblbatterytype.BatteryType, tblbatterytype.BatteryBrand, tblbatterytype.BatteryModel, tblbatterycharge.BatteryInitialVoltage, tblbatterycharge.BatteryFinalVoltage, tblbatterycharge.ChargeMinutes, tblbatterycharge.BatteryInitialTemp, tblbatterycharge.BatteryHighestTemp, tblbatterycharge.Modified 
	FROM tblbatterycharge 
	LEFT JOIN tblbattery ON tblbatterycharge.BatteryID = tblbattery.BatteryID 
	LEFT JOIN tblbatterytype ON tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID 
	LEFT JOIN tblcdmodule ON tblbatterycharge.CDModuleID = tblcdmodule.CDModuleID 
	LEFT JOIN tblcdunit ON tblcdmodule.CDUnitID = tblcdunit.CDUnitID 
	LEFT JOIN tblcdtype ON tblcdunit.CDTypeID = tblcdtype.CDTypeID 
	WHERE tblbatterycharge.UserID = $userID 
	ORDER BY tblbatterycharge.Created DESC LIMIT 50");
	if(!empty($arrayOutput))echo json_encode($arrayOutput);
?>