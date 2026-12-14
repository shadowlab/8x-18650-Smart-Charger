<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryID']) && $_POST['BatteryID'] != "") 
	{	
		$batteryID = $_POST["BatteryID"];
		$databaseConnect->updateSqlTableData("DELETE FROM `tblbattery` WHERE `BatteryID` = $batteryID");
		$databaseConnect->updateSqlTableData("ALTER TABLE `tblbattery` AUTO_INCREMENT = 1");
		echo "Successful";
	}	
?>