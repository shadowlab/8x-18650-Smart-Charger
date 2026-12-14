<?php
	// update_module_live.php
	// Arduino posts one module's live state here every ~10 seconds (or on change).
	// Also updates tblcdunit's LastCommunicationTime on every call so the dashboard
	// can show the "online" indicator.
	include "../lib/class.database.php";
	if (
		isset($_GET['UserHash']) && $_GET['UserHash'] != "" &&
		isset($_GET['CDUnitID']) && $_GET['CDUnitID'] != "" &&
		isset($_GET['CDModuleNumber']) && $_GET['CDModuleNumber'] != "" &&
		isset($_GET['CycleState']) &&
		isset($_GET['CycleTime']) &&
		isset($_GET['BatteryBarcode']) &&
		isset($_GET['MilliOhms']) &&
		isset($_GET['Capacity']) &&
		isset($_GET['BatteryInitialTemp']) &&
		isset($_GET['BatteryHighestTemp']) &&
		isset($_GET['BatteryCurrentTemp']) &&
		isset($_GET['DischargeAmps']) &&
		isset($_GET['BatteryInitialVoltage']) &&
		isset($_GET['BatteryCurrentVoltage']) &&
		isset($_GET['BatteryFaultCodeID']) &&
		isset($_GET['AmbientTemperature'])
	) {
		$databaseConnect = new dataBaseClass();
		$databaseConnection = $databaseConnect->getSqlConnection();

		$userHash = mysqli_real_escape_string($databaseConnection, stripslashes($_GET['UserHash']));
		$CDUnitID = (int) $_GET['CDUnitID'];
		$CDModuleNumber = (int) $_GET['CDModuleNumber'];
		$cycleState = (int) $_GET['CycleState'];
		$cycleTime = (int) $_GET['CycleTime'];
		$batteryBarcode = mysqli_real_escape_string($databaseConnection, stripslashes($_GET['BatteryBarcode']));
		$milliOhms = (int) $_GET['MilliOhms'];
		$capacity = (int) $_GET['Capacity'];
		$batteryInitialTemp = (float) $_GET['BatteryInitialTemp'];
		$batteryHighestTemp = (float) $_GET['BatteryHighestTemp'];
		$batteryCurrentTemp = (float) $_GET['BatteryCurrentTemp'];
		$dischargeAmps = (float) $_GET['DischargeAmps'];
		$batteryInitialVoltage = (float) $_GET['BatteryInitialVoltage'];
		$batteryCurrentVoltage = (float) $_GET['BatteryCurrentVoltage'];
		$batteryFaultCodeID = (int) $_GET['BatteryFaultCodeID'];
		$ambientTemperature = (float) $_GET['AmbientTemperature'];

		// Resolve user
		$arrayUser = $databaseConnect->getSqlTableData("SELECT UserID, UserTimeZone FROM tblusers WHERE UserHash = '$userHash'");
		if (!empty($arrayUser)) {
			$userID = (int) $arrayUser[0]['UserID'];
			$userTimeZone = $arrayUser[0]['UserTimeZone'];
			date_default_timezone_set($userTimeZone);
			$dateNow = date('Y-m-d H:i:s');

			// Resolve CDModuleID from (CDUnitID, CDModuleNumber)
			$arrayModule = $databaseConnect->getSqlTableData(
				"SELECT CDModuleID FROM tblcdmodule WHERE CDUnitID = $CDUnitID AND CDModuleNumber = $CDModuleNumber"
			);
			if (!empty($arrayModule)) {
				$CDModuleID = (int) $arrayModule[0]['CDModuleID'];

				// Update module row. Always write the Arduino's value (Arduino wins).
				// Also clear RestartCycle — if it was set, the Arduino has now seen/acted
				// on it (state transition will reflect on next post).
				$sql =
					"UPDATE tblcdmoduleview SET " .
					"CycleState = '$cycleState', " .
					"CycleTime = '$cycleTime', " .
					"BatteryBarcode = '$batteryBarcode', " .
					"MilliOhms = '$milliOhms', " .
					"Capacity = '$capacity', " .
					"BatteryInitialTemp = '$batteryInitialTemp', " .
					"BatteryHighestTemp = '$batteryHighestTemp', " .
					"BatteryCurrentTemp = '$batteryCurrentTemp', " .
					"DischargeAmps = '$dischargeAmps', " .
					"BatteryInitialVoltage = '$batteryInitialVoltage', " .
					"BatteryCurrentVoltage = '$batteryCurrentVoltage', " .
					"BatteryFaultCodeID = '$batteryFaultCodeID', " .
					"RestartCycle = 0, " .
					"LastCommunicationTime = '$dateNow' " .
					"WHERE CDModuleID = $CDModuleID";
				$databaseConnect->updateSqlTableData($sql);

				// Update unit heartbeat and ambient temperature
				$databaseConnect->updateSqlTableData(
					"UPDATE tblcdunit SET AmbientTemperature = '$ambientTemperature', " .
					"LastCommunicationTime = '$dateNow' WHERE CDUnitID = $CDUnitID"
				);

				echo "<SUCCESSFUL>";
			} else {
				echo "<ERROR_DATABASE>";
			}
		} else {
			echo "<ERROR_DATABASE_HASH_INPUT>";
		}
	} else {
		echo "<ERROR_MISSING_DATA>";
	}
?>
