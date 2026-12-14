<?php
	session_start();	
    include "./ajax_php_session_user.php";
    
	$arrayBatteryPackName = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryPackName FROM tblbatterypack WHERE UserID = $userID GROUP BY BatteryPackName ORDER BY BatteryPackName ASC");
	$arrayBatteryPackDescription = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryPackDescription FROM tblbatterypack WHERE UserID = $userID GROUP BY BatteryPackDescription ORDER BY BatteryPackDescription ASC");
	$arrayBatteryPackBarcode = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryPackBarcode FROM tblbatterypack WHERE UserID = $userID GROUP BY BatteryPackBarcode ORDER BY BatteryPackBarcode ASC");
	
    $arrayOutput = array_merge($arrayBatteryPackName, $arrayBatteryPackDescription, $arrayBatteryPackBarcode);
	if(!empty($arrayOutput))echo json_encode($arrayOutput);
?>