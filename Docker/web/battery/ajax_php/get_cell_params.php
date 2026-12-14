<?php
	// get_cell_params.php
	// The analyzer GETs a scanned cell's test parameters:
	//   get_cell_params.php?UserHash=<hash>&barcode=<cell barcode>
	// Returns "0|cutoffV|capacity|chargeV" (raw) on success so the firmware can
	// parse it directly; otherwise an <ERROR_*> tag. Field 0 is a fixed placeholder:
	// the analyzer no longer links charge/discharge RATES (discharge is a fixed
	// resistive load, charge is the TP4056's fixed PROG current), so only cutoff,
	// capacity, and charge-target voltage are sent. <ERROR_NOT_FOUND> is the
	// "No Matching Cell" case the firmware keys on (unknown barcode for this user,
	// or its battery type is not approved / lacks a cut-off value).
	include "../lib/class.database.php";
	if (
		isset($_GET['UserHash']) && $_GET['UserHash'] != "" &&
		isset($_GET['barcode']) && $_GET['barcode'] != ""
	) {
		$databaseConnect = new dataBaseClass();
		$databaseConnection = $databaseConnect->getSqlConnection();

		$userHash = mysqli_real_escape_string($databaseConnection, stripslashes($_GET['UserHash']));
		$barcode  = mysqli_real_escape_string($databaseConnection, stripslashes($_GET['barcode']));

		// Resolve user
		$arrayUser = $databaseConnect->getSqlTableData("SELECT UserID FROM tblusers WHERE UserHash = '$userHash'");
		if (!empty($arrayUser)) {
			$userID = (int) $arrayUser[0]['UserID'];

			// barcode (this user) -> battery -> approved type -> parameters
			$arrayParams = $databaseConnect->getSqlTableData(
				"SELECT t.BatteryCutOffVoltage, t.BatteryRatedCapacity, t.BatteryChargingVoltage " .
				"FROM tblbattery b " .
				"JOIN tblbatterytype t ON b.BatteryTypeID = t.BatteryTypeID " .
				"WHERE b.BatteryBarcode = '$barcode' AND b.UserID = $userID AND t.BatteryTypeApproved = 1 " .
				"LIMIT 1"
			);

			// Cut-off is optional when a type is created, so a matched battery may
			// still lack it. Treat that as no match too. (Discharge amps is no longer
			// required or used -- the discharge rate is fixed by hardware.)
			if (
				!empty($arrayParams) &&
				$arrayParams[0]['BatteryCutOffVoltage'] !== null && $arrayParams[0]['BatteryCutOffVoltage'] !== ""
			) {
				// Success: raw pipe-delimited payload (order matches the firmware parser).
				// Field 0 is a fixed "0" placeholder for the dropped discharge rate.
				// Charge voltage is optional in the type; NULL casts to 0 (charge unavailable).
				printf(
					"0|%.3f|%.0f|%.3f",
					(float) $arrayParams[0]['BatteryCutOffVoltage'],
					(float) $arrayParams[0]['BatteryRatedCapacity'],
					(float) $arrayParams[0]['BatteryChargingVoltage']
				);
			} else {
				echo "<ERROR_NOT_FOUND>";
			}
		} else {
			echo "<ERROR_DATABASE_HASH_INPUT>";
		}
	} else {
		echo "<ERROR_MISSING_DATA>";
	}
?>
