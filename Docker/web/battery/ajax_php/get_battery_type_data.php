<?php
	session_start();	
    include "./ajax_php_session_user.php";
    $arrayBatteryType = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryType FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryType ORDER BY BatteryType ASC");
	$arrayBatteryChemistry = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryChemistry FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryChemistry ORDER BY BatteryChemistry ASC");
	$arrayBatteryBrand = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryBrand FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryBrand ORDER BY BatteryBrand ASC");
	$arrayBatteryModel = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryModel FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryModel ORDER BY BatteryModel ASC");
	$arrayBatteryColour = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryColour FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryColour ORDER BY BatteryColour ASC");
	$arrayBatteryRingColour = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryRingColour FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryRingColour ORDER BY BatteryRingColour ASC");
	$arrayBatteryChargingVoltage = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryChargingVoltage FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryChargingVoltage ORDER BY BatteryChargingVoltage ASC");
	$arrayBatteryChargingAmps = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryChargingAmps FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryChargingAmps ORDER BY BatteryChargingAmps ASC");
	$arrayBatteryMaxChargingAmps = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryMaxChargingAmps FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryMaxChargingAmps ORDER BY BatteryMaxChargingAmps ASC");
	$arrayBatteryNominalVoltage = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryNominalVoltage FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryNominalVoltage ORDER BY BatteryNominalVoltage ASC");
	$arrayBatteryCutOffVoltage = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryCutOffVoltage FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryCutOffVoltage ORDER BY BatteryCutOffVoltage ASC");
	$arrayBatteryDischargeAmps = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryDischargeAmps FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryDischargeAmps ORDER BY BatteryMaxDischargeAmps ASC");
	$arrayBatteryMaxDischargeAmps = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryMaxDischargeAmps FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryMaxDischargeAmps ORDER BY BatteryMaxDischargeAmps ASC");
	$arrayBatteryRatedCapacity = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryRatedCapacity FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryRatedCapacity ORDER BY BatteryRatedCapacity ASC");

    $arrayOutput = array_merge($arrayBatteryType, $arrayBatteryChemistry, $arrayBatteryBrand, $arrayBatteryModel, $arrayBatteryColour, $arrayBatteryRingColour, $arrayBatteryChargingVoltage, $arrayBatteryChargingAmps, $arrayBatteryMaxChargingAmps, $arrayBatteryNominalVoltage, $arrayBatteryCutOffVoltage, $arrayBatteryDischargeAmps, $arrayBatteryMaxDischargeAmps, $arrayBatteryRatedCapacity);
	if(!empty($arrayOutput))echo json_encode($arrayOutput);
?>