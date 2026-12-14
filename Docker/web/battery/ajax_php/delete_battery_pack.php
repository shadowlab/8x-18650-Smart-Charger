<?php
session_start();
include "./ajax_php_session_user.php";
$returnValue = "";
if (isset($_POST['BatteryPackID']) && $_POST['BatteryPackID'] != "") {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batteryPackID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST['BatteryPackID']));
	$arrayBatterySubPacks = $databaseConnect->getSqlTableData("SELECT BatterySubPackID FROM tblbatterysubpack WHERE BatteryPackID = $batteryPackID");
	if ($arrayBatterySubPacks !== NULL) {
		foreach ($arrayBatterySubPacks as $subPackKey => $subPackValue) {
			$batterySubPackID = $arrayBatterySubPacks[$subPackKey]["BatterySubPackID"];
			$arrayBatteryAssigned = $databaseConnect->getSqlTableData("SELECT BatteryAssignedID FROM tblbatteryassigned WHERE BatterySubPackID = $batterySubPackID");
			if ($arrayBatteryAssigned !== NULL) {
				foreach ($arrayBatteryAssigned as $assignedKey => $assignedValue) {
					$batteryAssignedID = $arrayBatteryAssigned[$assignedKey]["BatteryAssignedID"];
					// Delete Battery Assigned 
					$databaseConnect->updateSqlTableData("DELETE FROM `tblbatteryassigned` WHERE `BatteryAssignedID` = $batteryAssignedID");
				}
			} else {
				// SQL Error - Get Battery Assigned 
				$returnValue = "E1";
			}
			$databaseConnect->updateSqlTableData("DELETE FROM `tblbatterysubpack` WHERE `BatterySubPackID` = $batterySubPackID");
			// Delete Sub Pack 
		}
		// Delete Pack and AutoIncrement All tables
		$databaseConnect->updateSqlTableData("DELETE FROM `tblbatterypack` WHERE `BatteryPackID` = $batteryPackID");
		$databaseConnect->updateSqlTableData("ALTER TABLE `tblbatteryassigned` AUTO_INCREMENT = 1");
		$databaseConnect->updateSqlTableData("ALTER TABLE `tblbatterysubpack` AUTO_INCREMENT = 1");
		$databaseConnect->updateSqlTableData("ALTER TABLE `tblbatterypack` AUTO_INCREMENT = 1");
		// Successfull
		$returnValue = "S0";
	} else {
		$databaseConnect->updateSqlTableData("DELETE FROM `tblbatterypack` WHERE `BatteryPackID` = $batteryPackID");
		$databaseConnect->updateSqlTableData("ALTER TABLE `tblbatterypack` AUTO_INCREMENT = 1");
		// SQL Error - Get Battery Sub Packs
		$returnValue = "E2";
	}
} else {
	// Missing POST Input
	$returnValue = "E4";
}
echo $returnValue;
