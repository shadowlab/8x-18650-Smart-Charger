<?php
	session_start();
	//add change no change flag to speed up returns	
	include "./ajax_php_session_user.php";
	if(isset($_POST['CDUnitID']) && !empty($_POST['CDUnitID']))
	{
		$databaseConnection = $databaseConnect->getSqlConnection();
		$CDUnitID = $_POST['CDUnitID'];
		$CDUnitID = stripslashes($CDUnitID);
		$CDUnitID = mysqli_real_escape_string($databaseConnection, $CDUnitID);		
		$arrayModuleView = $databaseConnect->getSqlTableData("SELECT * FROM tblcdmoduleview WHERE CDUnitID = $CDUnitID ORDER BY CDModuleViewID ASC");

		// ------------------------------------------------------------------
		// Resolve ACIR from tblacirlog rather than trusting the cached columns.
		// ------------------------------------------------------------------
		// tblcdmoduleview.LastACIR_mOhm is a cache, written by insert_acir.php
		// and add_bulk_battery_acir.php with "WHERE BatteryBarcode = ...". That
		// only lands if the cell happens to be sitting in a bay at the moment
		// the reading is entered:
		//
		//   - single entry from a tile: the cell IS in a bay, so it works
		//   - BULK entry: the cells are on the bench, no tblcdmoduleview row
		//     carries those barcodes, the UPDATE matches zero rows, and the
		//     readings never appear on a tile afterwards
		//   - update_module_view_reset_state.php NULLs the cache on reset, so
		//     even a previously-cached value is lost when the bay is recycled
		//
		// So the cache is correct in only one of those three cases. tblacirlog
		// is the real record; reading from it makes the value follow the barcode
		// wherever it goes. Costs one extra query per poll over at most 8
		// barcodes.
		//
		// The cache columns are still written by the insert paths and remain the
		// fallback below, so nothing breaks if this returns nothing.
		if (!empty($arrayModuleView))
		{
			$barcodes = array();
			foreach ($arrayModuleView as $row) {
				$bc = isset($row["BatteryBarcode"]) ? trim($row["BatteryBarcode"]) : "";
				if ($bc !== "") {
					$barcodes[$bc] = mysqli_real_escape_string($databaseConnection, $bc);
				}
			}

			if (!empty($barcodes))
			{
				$inList = "'" . implode("','", $barcodes) . "'";

				// Ordered oldest-first so the loop below naturally keeps the
				// newest row per barcode. Sorting by MeasuredAt (not by insert
				// id) means a backdated reading typed in later does NOT displace
				// a more recent measurement; ACIRLogID only breaks ties between
				// two readings sharing a timestamp.
				$arrayACIR = $databaseConnect->getSqlTableData(
					"SELECT BatteryBarcode, ACIR_mOhm, MeasuredAt FROM tblacirlog " .
					"WHERE UserID = $userID AND BatteryBarcode IN ($inList) " .
					"ORDER BY MeasuredAt ASC, ACIRLogID ASC"
				);

				$latest = array();
				if (!empty($arrayACIR)) {
					foreach ($arrayACIR as $a) {
						$latest[$a["BatteryBarcode"]] = $a;   // later rows overwrite earlier
					}
				}

				// Which barcodes the FIRMWARE would accept. Mirrors
				// get_cell_params.php exactly and must be kept in step with it:
				// owned by this user, joined to an APPROVED type, and that type
				// carrying a non-empty cut-off voltage. The cut-off condition is
				// easy to overlook -- it is optional when a type is created, so a
				// barcode can match a real approved type and still be refused.
				//
				// A barcode present on the bay that fails this is the condition the
				// firmware calls noMatch and shows as amber/white on the LED. It is
				// derived here rather than stored, so no column or migration.
				$arrayKnown = $databaseConnect->getSqlTableData(
					"SELECT b.BatteryBarcode FROM tblbattery b " .
					"JOIN tblbatterytype t ON b.BatteryTypeID = t.BatteryTypeID " .
					"WHERE b.UserID = $userID AND b.BatteryBarcode IN ($inList) " .
					"AND t.BatteryTypeApproved = 1 " .
					"AND t.BatteryCutOffVoltage IS NOT NULL AND t.BatteryCutOffVoltage <> ''"
				);
				$knownBarcodes = array();
				if (!empty($arrayKnown)) {
					foreach ($arrayKnown as $b) $knownBarcodes[$b["BatteryBarcode"]] = true;
				}

				foreach ($arrayModuleView as $k => $row) {
					$bc = isset($row["BatteryBarcode"]) ? trim($row["BatteryBarcode"]) : "";
					if ($bc !== "" && isset($latest[$bc])) {
						$arrayModuleView[$k]["LastACIR_mOhm"]       = $latest[$bc]["ACIR_mOhm"];
						$arrayModuleView[$k]["LastACIR_MeasuredAt"] = $latest[$bc]["MeasuredAt"];
					}
				}
			}

			// Set UnknownBarcode on EVERY row, outside the barcode block above.
			// $knownBarcodes only exists when at least one bay carried a barcode,
			// so it is defaulted here -- otherwise a unit with all bays empty would
			// emit rows with the field missing entirely, and the tile's
			// String(...) === '1' test would be comparing against "undefined"
			// rather than a clean 0.
			if (!isset($knownBarcodes)) $knownBarcodes = array();
			foreach ($arrayModuleView as $k => $row) {
				$bc = isset($row["BatteryBarcode"]) ? trim($row["BatteryBarcode"]) : "";
				$arrayModuleView[$k]["UnknownBarcode"] =
					($bc !== "" && (int)$row["CycleState"] === 1 && !isset($knownBarcodes[$bc])) ? 1 : 0;
			}
		}

		if(!empty($arrayModuleView)) echo json_encode($arrayModuleView);
	}
?>