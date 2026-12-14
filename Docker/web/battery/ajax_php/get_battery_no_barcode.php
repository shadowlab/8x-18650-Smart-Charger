<?php
	session_start();	
	include "./ajax_php_session_user.php";
	$arrayBatteryNoBarcode = $databaseConnect->getSqlTableData("SELECT BatteryID FROM tblbattery WHERE BatteryBarcode = 'NO_BARCODE' AND UserID = '$userID'");
	if(!empty($arrayBatteryNoBarcode))
	{	
		echo $arrayBatteryNoBarcode[0]["BatteryID"];
	} else {
		$dateToday = date("Y-m-d H:i:s");
		$newBatteryID = $databaseConnect->insertSqlTableData("INSERT INTO tblbattery (UserID, BatteryTypeID, BatteryBarcode, BatteryFaultCodeID, Created, Modified) VALUES ('$userID', 270, 'NO_BARCODE', 0, '$dateToday', '$dateToday')");
		if ($newBatteryID == NULL) 
		{
			echo "An error has occurred updating the Database!";
		} else {
			echo $newBatteryID;
		}
	}
?>