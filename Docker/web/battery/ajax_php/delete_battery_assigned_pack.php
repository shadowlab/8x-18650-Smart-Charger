<?php
session_start();
include "./ajax_php_session_user.php";
if (isset($_POST['BatteryID']) && $_POST['BatteryID'] != "" && isset($_POST['Capacity']) && $_POST['Capacity'] != "") {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$batteryID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["BatteryID"]));
	$capacity = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["Capacity"]));
	$arraySubPack = $databaseConnect->getSqlTableData("SELECT tblbatterysubpack.BatterySubPackCapacity, tblbatterysubpack.BatterySubPackID
		FROM tblbatteryassigned
		LEFT JOIN tblbatterysubpack ON tblbatterysubpack.BatterySubPackID = tblbatteryassigned.BatterySubPackID
		WHERE tblbatteryassigned.BatteryID = $batteryID");
	if (!empty($arraySubPack)) {
		$batterySubPackID = $arraySubPack[0]['BatterySubPackID'];
		$batterySubPackCapacity = $arraySubPack[0]['BatterySubPackCapacity'];
		if (($batterySubPackID != 0 || $batterySubPackID != NULL) && ($batterySubPackCapacity - $capacity) > 0) {
			$newBatterySubPackCapacity = $batterySubPackCapacity - $capacity;
		} else { 
			$newBatterySubPackCapacity = 0;
		}
		$databaseConnect->updateSqlTableData("UPDATE tblbatterysubpack SET BatterySubPackCapacity = '$newBatterySubPackCapacity' WHERE BatterySubPackID = $batterySubPackID");
	}
	$databaseConnect->updateSqlTableData("DELETE FROM `tblbatteryassigned` WHERE `BatteryID` = $batteryID");
	$databaseConnect->updateSqlTableData("ALTER TABLE `tblbatteryassigned` AUTO_INCREMENT = 1");
	echo "Successful";
}
