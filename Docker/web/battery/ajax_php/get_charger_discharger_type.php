<?php
	//include_once "../lib/class.database.php";
	session_start();	
	include "./ajax_php_session_user.php";
	$databaseConnect = new dataBaseClass();
	$arrayCDType = $databaseConnect->getSqlTableData("SELECT CDTypeID, CDTypeName, CDTypeDescription, CDTypeNumberModules, CDTypeFunction, CDTypeAuto FROM tblcdtype WHERE CDApproved = 1");
	if(!empty($arrayCDType)) echo json_encode($arrayCDType);
?>