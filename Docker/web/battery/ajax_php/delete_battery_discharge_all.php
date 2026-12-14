<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryID']) && $_POST['BatteryID'] != "") 
	{	
		$batteryID = $_POST["BatteryID"];
		$arrayBattery = $databaseConnect->getSqlTableData("SELECT BatteryDischargeID FROM tblbatterydischarge WHERE BatteryID = '$batteryID' AND UserID = '$userID'");
		foreach ($arrayBattery as $index => $itemSearch) 
		{
			$batteryDischargeID = $arrayBattery[$index]['BatteryDischargeID'];
			$databaseConnect->updateSqlTableData("DELETE FROM `tblbatterydischarge` WHERE `BatteryDischargeID` = $batteryDischargeID");
		}
		$databaseConnect->updateSqlTableData("ALTER TABLE `tblbatterydischarge` AUTO_INCREMENT = 1");
		echo "Successful";
	}	
?>