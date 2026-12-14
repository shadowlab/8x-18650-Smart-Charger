<?php
	session_start();	
	include "./ajax_php_session_user.php";
	$arrayFaultCodes = $databaseConnect->getSqlTableData("SELECT BatteryFaultCodeID, BatteryFaultType FROM tblbatteryfaultcode");
	if(!empty($arrayFaultCodes))echo json_encode($arrayFaultCodes);
?>