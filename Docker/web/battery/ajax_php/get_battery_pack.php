<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['BatteryPackID']) && $_POST['BatteryPackID'] != "") 
	{	
		$arrayOutput = array();
		$databaseConnection = $databaseConnect->getSqlConnection();
		$batteryPackID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST['BatteryPackID']));
		$arrayBatteryPack = $databaseConnect->getSqlTableData("SELECT * FROM tblbatterypack WHERE BatteryPackID = $batteryPackID");
	
		if(!empty($arrayBatteryPack)) echo json_encode($arrayBatteryPack);
	}
?>