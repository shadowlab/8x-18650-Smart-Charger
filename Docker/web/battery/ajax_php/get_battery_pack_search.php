<?php
	session_start();	
	include "./ajax_php_session_user.php";
	$databaseConnect = new dataBaseClass();
	if(isset($_POST['BatteryPackSearch']) && !empty($_POST['BatteryPackSearch']))
	{
		$batteryPackSearch = $_POST['BatteryPackSearch'];
		$batteryPackSearch = stripslashes($batteryPackSearch);
		$arrayBatteryPackSearch = $databaseConnect->getSqlTableData("SELECT *, CONCAT(COALESCE(`BatteryPackID`,''), ' - S', COALESCE(`BatteryPackSeries`,''), 'P', COALESCE(`BatteryPackParallel`,''), ' - ', COALESCE(`BatteryPackName`,''), ' - ', COALESCE(`BatteryPackDescription`,'')) as BatteryPackList FROM tblbatterypack WHERE UserID = $userID AND (`BatteryPackName` LIKE '%$batteryPackSearch%' OR `BatteryPackDescription` LIKE '%$batteryPackSearch%' OR `BatteryPackBarcode` LIKE '%$batteryPackSearch%') ORDER BY BatteryPackID ASC");	
	} else {
		$arrayBatteryPackSearch = $databaseConnect->getSqlTableData("SELECT *, CONCAT(COALESCE(`BatteryPackID`,''), ' - S', COALESCE(`BatteryPackSeries`,''), 'P', COALESCE(`BatteryPackParallel`,''), ' - ', COALESCE(`BatteryPackName`,''), ' - ', COALESCE(`BatteryPackDescription`,'')) as BatteryPackList FROM tblbatterypack WHERE UserID = $userID ORDER BY BatteryPackID ASC");
	}
	if(!empty($arrayBatteryPackSearch))echo json_encode($arrayBatteryPackSearch);
?>