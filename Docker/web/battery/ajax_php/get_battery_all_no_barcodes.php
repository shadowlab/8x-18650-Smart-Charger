<?php
	session_start();	
	include "./ajax_php_session_user.php";
	$arrayBatteryAllNoBarcode = $databaseConnect->getSqlTableData("SELECT tblbattery.BatteryID, CONCAT(COALESCE(`BatteryType`,''), ' - ', COALESCE(`BatteryChemistry`,''), ' - ', COALESCE(`BatteryBrand`,''), ' - ', COALESCE(`BatteryModel`,''), ' - ', COALESCE(`BatteryColour`,''), ' - ', COALESCE(`BatteryRatedCapacity`,''), ' - ', COALESCE(`BatteryFaultType`,''), ' - ', COALESCE(`tblbattery`.`Created`,'')) as BatteryNoBarcode
	FROM tblbattery 
	LEFT JOIN tblbatterytype ON tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID
	LEFT JOIN tblbatteryfaultcode ON tblbattery.BatteryFaultCodeID = tblbatteryfaultcode.BatteryFaultCodeID
	WHERE (BatteryBarcode IS NULL OR BatteryBarcode = '') AND UserID = '$userID'
	ORDER BY tblbattery.Created ASC");
	if (!empty($arrayBatteryAllNoBarcode)) echo json_encode($arrayBatteryAllNoBarcode);
	// tblbatterytype.BatteryType, tblbatterytype.BatteryChemistry, tblbatterytype.BatteryBrand, tblbatterytype.BatteryModel, tblbatterytype.BatteryColour, tblbatterytype.BatteryRatedCapacity, tblbatteryfaultcode.BatteryFaultType, tblbattery.Created 
?>
