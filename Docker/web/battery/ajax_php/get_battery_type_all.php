<?php
	session_start();	
    include "./ajax_php_session_user.php";
	if (isset($_POST['BatteryTypeApproved']) && $_POST['BatteryTypeApproved'] != "") 
	{
		$arrayBatteryBrand = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryBrand FROM tblbatterytype GROUP BY BatteryBrand ORDER BY BatteryBrand ASC");
		$arrayBatteryModel = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryModel FROM tblbatterytype GROUP BY BatteryModel ORDER BY BatteryModel ASC");
		$arrayBatteryColour = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryColour FROM tblbatterytype GROUP BY BatteryColour ORDER BY BatteryColour ASC");
		$arrayBatteryRingColour = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryRingColour FROM tblbatterytype GROUP BY BatteryRingColour ORDER BY BatteryRingColour ASC");
	} else {
		$arrayBatteryBrand = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryBrand FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryBrand ORDER BY BatteryBrand ASC");
		$arrayBatteryModel = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryModel FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryModel ORDER BY BatteryModel ASC");
		$arrayBatteryColour = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryColour FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryColour ORDER BY BatteryColour ASC");
		$arrayBatteryRingColour = $databaseConnect->getSqlTableData("SELECT DISTINCT BatteryRingColour FROM tblbatterytype WHERE BatteryTypeApproved = 1 GROUP BY BatteryRingColour ORDER BY BatteryRingColour ASC");
	}
    $arrayOutput = array_merge($arrayBatteryBrand, $arrayBatteryModel, $arrayBatteryColour, $arrayBatteryRingColour);
	if(!empty($arrayOutput))echo json_encode($arrayOutput);
?>