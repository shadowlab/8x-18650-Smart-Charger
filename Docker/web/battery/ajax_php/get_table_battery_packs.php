<?php
	session_start();	
	include "./ajax_php_session_user.php";
	$arrayOutput = $databaseConnect->getSqlTableData("SELECT `BatteryPackName`, `BatteryPackDescription`, `BatteryPackSeries`, `BatteryPackParallel`, `BatteryPackCapacity`, `BatteryPackTestedCapacity`, `Created`, `Modified` FROM `tblbatterypack` WHERE `UserID` = $userID");
	if(!empty($arrayOutput))echo json_encode($arrayOutput);
?>