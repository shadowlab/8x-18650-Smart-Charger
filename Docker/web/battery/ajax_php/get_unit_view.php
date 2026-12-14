<?php
	session_start();
	include "./ajax_php_session_user.php";
	if(isset($_POST['CDUnitID']) && !empty($_POST['CDUnitID']))
	{
		$databaseConnection = $databaseConnect->getSqlConnection();
		$CDUnitID = $_POST['CDUnitID'];
		$CDUnitID= stripslashes($CDUnitID);
		$CDUnitID= mysqli_real_escape_string($databaseConnection, $CDUnitID);		
		$arrayUnitView = $databaseConnect->getSqlTableData("SELECT CDModuleID FROM tblcdmodule WHERE CDUnitID = $CDUnitID ORDER BY CDModuleNumber ASC");
		if(!empty($arrayUnitView)) echo json_encode($arrayUnitView);
	}
?>