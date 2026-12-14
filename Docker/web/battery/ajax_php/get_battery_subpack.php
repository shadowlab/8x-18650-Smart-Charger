<?php
session_start();
include "./ajax_php_session_user.php";
if (isset($_POST['BatteryPackID']) && $_POST['BatteryPackID'] != "") {
	$arrayOutput = array();
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batteryPackID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST['BatteryPackID']));
	$arrayBatterySubPack = $databaseConnect->getSqlTableData("SELECT BatterySubPackID, BatterySubPackCapacity FROM tblbatterysubpack WHERE BatteryPackID = $batteryPackID ORDER BY BatterySubPackNumber ASC");
	if (!empty($arrayBatterySubPack)) {
		foreach ($arrayBatterySubPack as $subPackKey => $subPackValue) {
			$subPackID = $arrayBatterySubPack[$subPackKey]['BatterySubPackID'];
			$subPackCapacity = $arrayBatterySubPack[$subPackKey]['BatterySubPackCapacity'];
			$arrayOutput[$subPackKey]['sum'] = $subPackCapacity;
			$arrayOutput[$subPackKey]['BatterySubPackID'] = $subPackID;
			$arrayBatteryAssigned = $databaseConnect->getSqlTableData("SELECT tblbattery.BatteryBarcode, tblbatterytype.BatteryBrand, tblbatterytype.BatteryColour, tblbattery.BatteryID, tblbatterytype.BatteryModel, tblbatterytype.BatteryRatedCapacity, tblbatterytype.BatteryRingColour, tblbatterytype.BatteryType ,tblbatterydischarge.Capacity, tblbatteryassigned.BatteryFound
			FROM tblbatteryassigned 
			LEFT JOIN tblbattery ON tblbatteryassigned.BatteryID = tblbattery.BatteryID 
			LEFT JOIN tblbatterytype ON tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID 
			LEFT JOIN tblbatterydischarge ON tblbatterydischarge.BatteryID = tblbatteryassigned.BatteryID 
			WHERE BatterySubPackID = $subPackID 
			GROUP BY tblbatteryassigned.BatteryID 
			ORDER BY tblbatterydischarge.Capacity DESC");
			$arrayOutput[$subPackKey]['batteries'] = $arrayBatteryAssigned;
		}
	}
	if (!empty($arrayOutput)) echo json_encode($arrayOutput);
}
