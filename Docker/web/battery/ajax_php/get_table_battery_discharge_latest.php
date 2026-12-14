<?php
	session_start();	
	include "./ajax_php_session_user.php";
	$arrayOutput = $databaseConnect->getSqlTableData("SELECT tblbatterydischarge.Created, CONCAT(tblcdtype.CDTypeName, ' - ', 'ID:', tblcdmodule.CDUnitID, ' - ', 'Slot:', tblcdmodule.CDModuleNumber) AS Charger,  tblbattery.BatteryBarcode, tblbatterytype.BatteryType, tblbatterytype.BatteryBrand, tblbatterytype.BatteryModel,  tblbatterydischarge.MilliOhms, tblbatterydischarge.Capacity, tblbatterydischarge.DischargeMinutes,  tblbatterydischarge.BatteryInitialTemp, tblbatterydischarge.BatteryHighestTemp, tblbatterydischarge.Modified 
	FROM tblbatterydischarge 
	LEFT JOIN tblbattery ON tblbatterydischarge.BatteryID = tblbattery.BatteryID 
	LEFT JOIN tblbatterytype ON tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID 
	LEFT JOIN tblcdmodule ON tblbatterydischarge.CDModuleID = tblcdmodule.CDModuleID 
	LEFT JOIN tblcdunit ON tblcdmodule.CDUnitID = tblcdunit.CDUnitID 
	LEFT JOIN tblcdtype ON tblcdunit.CDTypeID = tblcdtype.CDTypeID 
	WHERE tblbatterydischarge.UserID = $userID  
	ORDER BY tblbatterydischarge.Created DESC LIMIT 50");
	if(!empty($arrayOutput))echo json_encode($arrayOutput);
?>