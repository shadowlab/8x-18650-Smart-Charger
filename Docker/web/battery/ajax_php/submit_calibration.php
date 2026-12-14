<?php
	// submit_calibration.php
	// Receives per-channel calibration results from the firmware after a routine
	// completes. Stores each value as a row in tblunitcalibration (UPSERT via
	// REPLACE on the composite primary key (CDUnitID, Kind, Channel)).
	//   ?UH=<hash>&CD=<unit>&K=<kind>&V0=<v0>&V1=<v1>...
	// Kind map:  1 current zero (mA)    2 current gain     3 temp offset (C, 9ch: +ambient)
	//            4 holder contact mean (mOhm) [+S<i> spread -> kind 5]
	//            6 charge zero offset (mA)     [+G<i> gain   -> kind 7]
	session_start();
	include "./ajax_php_session_user.php";
	if (!isset($_GET['CD']) || !isset($_GET['K'])) { echo "E4"; exit; }
	$CDUnitID = (int) $_GET['CD'];
	$kind     = (int) $_GET['K'];
	// Accepted kinds: 1 current zero, 2 current gain, 3 temp offset, 4 holder contact
	// (mean; per-holder re-seat spread stored as kind 5), 6 charge-current zero
	// offset (per-bay charge gain stored as kind 7). Kinds 5 and 7 are internal
	// sub-kinds written as a side-effect of 4 and 6, never accepted directly.
	if (!in_array($kind, array(1, 2, 3, 4, 6), true)) { echo "E3"; exit; }
	$max_ch = ($kind == 3) ? 9 : 8;   // temp offset has an extra channel (ambient = 8)

	for ($i = 0; $i < $max_ch; $i++) {
		$key = "V" . $i;
		if (isset($_GET[$key])) {
			$v = (float) $_GET[$key];
			$databaseConnect->updateSqlTableData(
				"REPLACE INTO tblunitcalibration (CDUnitID, Kind, Channel, Value) " .
				"VALUES ($CDUnitID, $kind, $i, $v)"
			);
		}
		// Holder characterization (kind 4) also carries the per-holder re-seat
		// spread in S<i>. Store it under kind 5 so the dashboard can render
		// "mean +/- spread" with no schema change (same composite-key table).
		if ($kind == 4) {
			$skey = "S" . $i;
			if (isset($_GET[$skey])) {
				$s = (float) $_GET[$skey];
				$databaseConnect->updateSqlTableData(
					"REPLACE INTO tblunitcalibration (CDUnitID, Kind, Channel, Value) " .
					"VALUES ($CDUnitID, 5, $i, $s)"
				);
			}
		}
		// Charge-current calibration (kind 6) carries the per-bay charge gain in
		// G<i> alongside the zero offset in V<i>. Store the gain under kind 7
		// (mirrors the holder mean/spread split) so the dashboard renders
		// "offset / gain" with no schema change (same composite-key table).
		if ($kind == 6) {
			$gkey = "G" . $i;
			if (isset($_GET[$gkey])) {
				$g = (float) $_GET[$gkey];
				$databaseConnect->updateSqlTableData(
					"REPLACE INTO tblunitcalibration (CDUnitID, Kind, Channel, Value) " .
					"VALUES ($CDUnitID, 7, $i, $g)"
				);
			}
		}
	}
	echo "S0";
?>
