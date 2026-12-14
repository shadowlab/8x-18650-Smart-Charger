<?php
session_start();
include "./ajax_php_session_user.php";
if (isset($_POST['CDModuleID']) && !empty($_POST['CDModuleID'])) {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$CDModuleID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["CDModuleID"]));

	$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET RestartCycle = '1' WHERE CDModuleID = '$CDModuleID'");
	// echo json_encode($arrayBatteryBarcodeType);
}
