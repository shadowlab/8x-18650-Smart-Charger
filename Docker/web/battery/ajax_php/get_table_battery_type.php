<?php
	session_start();	
	include "./ajax_php_session_user.php";
	$arrayOutput = $databaseConnect->getSqlTableData("SELECT `BatteryType`, `BatteryChemistry`, `BatteryBrand`, `BatteryModel`, `BatteryColour`, `BatteryRingColour`, `BatteryChargingVoltage`, `BatteryChargingAmps`, `BatteryMaxChargingAmps`, `BatteryNominalVoltage`, `BatteryCutOffVoltage`, `BatteryDischargeAmps`, `BatteryMaxDischargeAmps`, `BatteryRatedCapacity`, `Created`, `Modified` FROM `tblbatterytype` WHERE BatteryTypeApproved = 1");
	if(!empty($arrayOutput))echo json_encode($arrayOutput);
?>