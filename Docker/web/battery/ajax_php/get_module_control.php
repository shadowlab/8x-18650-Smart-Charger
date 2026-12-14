<?php
	// get_module_control.php
	// Arduino polls this every ~5 seconds to find out if the web dashboard has
	// issued any commands:
	//   - A barcode typed for a module in state 1 (Arduino should adopt if its
	//     own batteryBarcode is empty)
	//   - RestartCycle=1 flag (Arduino should restart that module's cycle)
	// Response format: compact pipe-delimited string wrapped in < >:
	//   <mod1barcode,restart|mod2barcode,restart|...|mod8barcode,restart>
	// Empty barcode = "", restart = "0" or "1"
	// Example: <,0|B003,0|,1|,0|,0|,0|,0|,0>
	//   Module 2 has barcode B003 pending, module 3 has restart flag pending.
	include "../lib/class.database.php";
	if (
		isset($_GET['UserHash']) && $_GET['UserHash'] != "" &&
		isset($_GET['CDUnitID']) && $_GET['CDUnitID'] != ""
	) {
		$databaseConnect = new dataBaseClass();
		$databaseConnection = $databaseConnect->getSqlConnection();

		$userHash = mysqli_real_escape_string($databaseConnection, stripslashes($_GET['UserHash']));
		$CDUnitID = (int) $_GET['CDUnitID'];

		$arrayUser = $databaseConnect->getSqlTableData("SELECT UserID FROM tblusers WHERE UserHash = '$userHash'");
		if (!empty($arrayUser)) {
			// Fetch all 8 module states in one query
			$arrayModules = $databaseConnect->getSqlTableData(
				"SELECT tblcdmodule.CDModuleNumber, tblcdmoduleview.CycleState, " .
				"tblcdmoduleview.BatteryBarcode, tblcdmoduleview.RestartCycle " .
				"FROM tblcdmoduleview " .
				"INNER JOIN tblcdmodule ON tblcdmoduleview.CDModuleID = tblcdmodule.CDModuleID " .
				"WHERE tblcdmoduleview.CDUnitID = $CDUnitID " .
				"ORDER BY tblcdmodule.CDModuleNumber ASC"
			);

			// Build one segment per module (up to 8). Empty/missing → just a ",0" segment.
			// Each segment = "<barcode>,<restart>". Segments separated by |.
			$segments = array();
			$moduleData = array();
			if (!empty($arrayModules)) {
				foreach ($arrayModules as $row) {
					$idx = (int) $row['CDModuleNumber'] - 1;
					$moduleData[$idx] = $row;
				}
			}
			for ($i = 0; $i < 8; $i++) {
				if (isset($moduleData[$i])) {
					$state = (int) $moduleData[$i]['CycleState'];
					$barcode = trim((string) $moduleData[$i]['BatteryBarcode']);
					$restart = (int) $moduleData[$i]['RestartCycle'];
					// Only expose barcode if module is in state 1 (waiting for barcode).
					// Otherwise the Arduino's own value is authoritative.
					if ($state != 1) $barcode = '';
					$segments[] = $barcode . ',' . $restart;
				} else {
					$segments[] = ',0';
				}
			}
			echo '<' . implode('|', $segments) . '>';
		} else {
			echo '<ERROR_DATABASE_HASH_INPUT>';
		}
	} else {
		echo '<ERROR_MISSING_DATA>';
	}
?>
