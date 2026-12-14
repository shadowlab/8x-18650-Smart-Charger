<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryID']) && $_POST['BatteryID'] != "") 
	{	
		$batteryID = $_POST["BatteryID"];
		$arrayBattery = $databaseConnect->getSqlTableData("SELECT BatteryAssignedID FROM tblbatteryassigned WHERE BatteryID = '$batteryID' AND UserID = '$userID'");
		if(!empty($arrayBattery)) echo json_encode($arrayBattery);

	}
?>