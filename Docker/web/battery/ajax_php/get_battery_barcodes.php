<?php
session_start();
include "./ajax_php_session_user.php";
$sqlQuery = "";
if (isset($_POST['Filter']) && $_POST['Filter'] != "") {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$filter = mysqli_real_escape_string($databaseConnection, stripslashes($_POST['Filter']));
	switch ($filter) {
		case "Charge":
			$sqlQuery = "SELECT DISTINCT tblbattery.BatteryBarcode 
			FROM tblbatterycharge 
			LEFT JOIN tblbattery ON tblbattery.BatteryID = tblbatterycharge.BatteryID 
			WHERE tblbattery.UserID = $userID AND tblbattery.BatteryBarcode <> '' AND tblbattery.BatteryBarcode <> 'NO_BARCODE'
			ORDER BY tblbattery.BatteryBarcode ASC";
			break;
		case "Discharge":
			$sqlQuery = "SELECT DISTINCT tblbattery.BatteryBarcode 
			FROM tblbatterydischarge 
			LEFT JOIN tblbattery ON tblbattery.BatteryID = tblbatterydischarge.BatteryID 
			WHERE tblbattery.UserID = $userID AND tblbattery.BatteryBarcode <> '' AND tblbattery.BatteryBarcode <> 'NO_BARCODE'
			ORDER BY tblbattery.BatteryBarcode ASC";
			break;
		case "DischargeLog":
			$sqlQuery = "SELECT DISTINCT tblbattery.BatteryBarcode 
			FROM tblbatterydischargelog 
			LEFT JOIN tblbattery ON tblbattery.BatteryID = tblbatterydischargelog.BatteryID 
			WHERE tblbattery.UserID = $userID AND tblbattery.BatteryBarcode <> '' AND tblbattery.BatteryBarcode <> 'NO_BARCODE' 
			ORDER BY tblbattery.BatteryBarcode ASC";
			break;
		case "NotAssigned":
			$sqlQuery = "SELECT tblbattery.BatteryBarcode
			FROM tblbattery 
			LEFT JOIN tblbatteryassigned ON tblbattery.BatteryID = tblbatteryassigned.BatteryID
			LEFT JOIN tblbatterydischarge ON tblbattery.BatteryID = tblbatterydischarge.BatteryID 
			WHERE tblbatteryassigned.BatteryID IS NULL AND tblbattery.UserID = $userID AND tblbattery.BatteryFaultCodeID = 0 AND tblbatterydischarge.Capacity > 0
			GROUP BY tblbattery.BatteryBarcode 
			ORDER BY tblbattery.BatteryBarcode ASC";
			break;
	}
} else {
	$sqlQuery = "SELECT BatteryBarcode 
	FROM tblbattery
	WHERE UserID = $userID AND BatteryBarcode <> '' AND BatteryBarcode <> 'NO_BARCODE' 
	ORDER BY tblbattery.BatteryBarcode ASC";
}
$arrayBatteryBarcodes = $databaseConnect->getSqlTableData($sqlQuery);
if (!empty($arrayBatteryBarcodes)) echo json_encode($arrayBatteryBarcodes);
