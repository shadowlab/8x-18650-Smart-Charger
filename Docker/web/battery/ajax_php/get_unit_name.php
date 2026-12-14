<?php
session_start();
include "./ajax_php_session_user.php";
if (isset($_POST['CDUnitID']) && !empty($_POST['CDUnitID'])) {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$CDUnitID = $_POST['CDUnitID'];
	$CDUnitID = stripslashes($CDUnitID);
	$CDUnitID = mysqli_real_escape_string($databaseConnection, $CDUnitID);
	$arrayUnitName = $databaseConnect->getSqlTableData("SELECT tblcdtype.CDTypeName, tblcdunit.UserDescription FROM tblcdtype, tblcdunit WHERE tblcdunit.CDTypeID = tblcdtype.CDTypeID AND tblcdunit.CDUnitID = $CDUnitID");
	if (!empty($arrayUnitName)) {
		if (is_null($arrayUnitName[0]["UserDescription"]) || $arrayUnitName[0]["UserDescription"] == "") {
			$unitName = $arrayUnitName[0]["CDTypeName"];
		} else {
			$unitName = $arrayUnitName[0]["CDTypeName"] . " - " . ($arrayUnitName[0]["UserDescription"]);
		}
		echo $unitName;
	} else {
		echo "ERROR";
	}
}
