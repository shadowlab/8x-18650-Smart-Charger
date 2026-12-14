<?php
	session_start();	
	include "./ajax_php_session_user.php";
	$arrayDischargers = $databaseConnect->getSqlTableData("SELECT tblcdmodule.CDModuleID, CONCAT('ID:', tblcdmodule.CDUnitID, ' - ', 'Module:', tblcdmodule.CDModuleNumber , ' - ',tblcdtype.CDTypeName) AS Charger FROM tblcdunit, tblcdtype, tblcdmodule WHERE tblcdmodule.CDUnitID = tblcdunit.CDUnitID AND tblcdunit.CDTypeID = tblcdtype.CDTypeID AND tblcdunit.UserID = $userID AND (tblcdtype.CDTypeFunction = 1 OR tblcdtype.CDTypeFunction = 3)");
	if(!empty($arrayDischargers)) echo json_encode($arrayDischargers);
?>