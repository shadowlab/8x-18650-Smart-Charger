<?php

// Minutes to wait after a cycle completes before capturing the self-discharge
// reference voltage. See the DEFERRED capture note in case 7.
if (!defined('SELFDIS_SETTLE_MIN')) define('SELFDIS_SETTLE_MIN', 30);
error_reporting(E_ALL);
ini_set('display_errors', 1);
include "../lib/class.database.php";
if (isset($_GET['UH']) && $_GET['UH'] != "" && isset($_GET['CD']) && $_GET['CD'] != "") {
	$databaseConnect = new dataBaseClass();
	$userHash = cleanGET("UH");
	$CDUnitID = cleanGET("CD");
	$arrayUser = $databaseConnect->getSqlTableData("SELECT tblusers.UserID, tblusers.UserTimeZone FROM tblusers WHERE tblusers.UserHash = '$userHash'");
	if (!empty($arrayUser)) {
		// PROVENANCE, sent once per post at the unit level (see battery_analyzer.h).
		// FW is the firmware build token, CE the unix time of the last calibration
		// save. Both are copied onto every history row as it is inserted, so a
		// reading can always be traced to the firmware and calibration that made it.
		//
		// Older firmware sends neither. Treat that as unknown provenance rather
		// than an error: '' and 0 are stored, and a report can then distinguish
		// "measured under an unrecorded build" from "measured under build X".
		// WHITELIST, not escape. cleanGET() only stripslashes -- it does NOT make a
		// value safe for SQL -- and $databaseConnection does not exist this early in
		// the file, so mysqli_real_escape_string is not available either. Every
		// other field here is numeric and survives that; FW is the first
		// device-supplied STRING to reach a query, so it gets filtered instead.
		//
		// fwBuildTag() only ever emits [A-Za-z0-9-], so anything else is either a
		// corrupted post or an attempt at something, and dropping it costs nothing.
		$fwBuild  = preg_replace('/[^A-Za-z0-9\-]/', '', (string) cleanGET("FW"));
		$fwBuild  = substr($fwBuild, 0, 32);
		$calEpoch = (int) cleanGET("CE");

		$ambientTemperature = cleanGET("AT");
		if (!$ambientTemperature) {
			$ambientTemperature = -127;
		}
		$arrayCDModuleID = $databaseConnect->getSqlTableData("SELECT CDModuleID, CDModuleNumber FROM tblcdmodule WHERE CDUnitID = $CDUnitID ORDER BY CDModuleNumber ASC");
		$userID = $arrayUser[0]["UserID"];
		$userTimeZone = $arrayUser[0]["UserTimeZone"];
		date_default_timezone_set($userTimeZone);
		$dateToday = date("Y-m-d H:i:s");
		$countModules = 0;
		$output = array();
		$arrayResetUnit = $databaseConnect->getSqlTableData("SELECT ResetUnit FROM tblcdunit WHERE CDUnitID = $CDUnitID");
		if (!empty($arrayResetUnit) && $arrayResetUnit[0]["ResetUnit"] == 1) {
			array_push($output, 10); // Reset Unit
		}
		$databaseConnect->updateSqlTableData("UPDATE tblcdunit SET AmbientTemperature = $ambientTemperature, FirmwareBuild = '$fwBuild', CalEpoch = $calEpoch, LastCommunicationTime = '$dateToday', ResetUnit = 0 WHERE CDUnitID = $CDUnitID");
		// Unit-level calibration request from the dashboard.
		//   1 INA zero offset -> 2100   2 INA gain -> 2200   3 NTC offset -> 2300
		//   4 charge zero offset -> 2500
		// One-shot: emit the code and clear the flag so it doesn't re-fire.
		$arrayCal = $databaseConnect->getSqlTableData("SELECT PendingCalibration FROM tblcdunit WHERE CDUnitID = $CDUnitID");
		if (!empty($arrayCal)) {
			$kind = (int) $arrayCal[0]["PendingCalibration"];
			if ($kind >= 1 && $kind <= 4) {
				$base = array(1 => 2100, 2 => 2200, 3 => 2300, 4 => 2500);
				array_push($output, $base[$kind]);
				$databaseConnect->updateSqlTableData("UPDATE tblcdunit SET PendingCalibration = 0 WHERE CDUnitID = $CDUnitID");
			}
		}
		for ($i = 0; $i < count($arrayCDModuleID); $i++) {
			$CDModuleID = $arrayCDModuleID[$i]["CDModuleID"];
			$cycleState = cleanGET("CS" . $i); // Charge Cycle CS(x)
			$insertData = cleanGET("ID" . $i); // Insert Data Flag ID(x)
			$insertDataLog = "";
			if ($cycleState !== false) {
				// Set when a Reset is processed this poll (below). Guards the case-1
				// barcode write-back so the device's still-reported BC -- it has not
				// yet processed the i+600 reset -- can't immediately resurrect the
				// barcode we just cleared. Without this, a Reset never sticks while a
				// cell stays present (e.g. always-present sim cells: CS never hits 0,
				// so case 0's clear never runs and case 1 keeps writing BC back).
				$resetThisPoll = false;
				// Dashboard "Reset Cell" — one-shot, works in every state.
				// Tell the device to purge its NVS for this slot (code i+600);
				// the device responds with stopCell + nvsErase + awaitScan=true
				// so the cell re-enters the adopt flow on next cycle.
				$arrayResetCycle = $databaseConnect->getSqlTableData("SELECT ResetCycle FROM tblcdmoduleview WHERE CDModuleID = $CDModuleID");
				if (!empty($arrayResetCycle) && (int) $arrayResetCycle[0]["ResetCycle"] === 1) {
					array_push($output, $i + 600);
					$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET ResetCycle = 0, BatteryBarcode = '' WHERE CDModuleID = '$CDModuleID'");
					$resetThisPoll = true;
				}
				// Per-cell test action queued from the dashboard's Action dropdown.
				// Maps the stored intent to the protocol code the firmware expects:
				//   1 capacity -> i+700   2 DCIR -> i+800
				//   3 charge   -> i+900   4 stop -> i+1000
				//   5 normal cycle -> i+300 (same handler as Restart Cycle button)
				//   6 storage charge -> i+1100   7 self-discharge -> i+1200
				//   8 characterize holder -> i+2400 (per-cell calibration; requires a
				//     reference cell seated and its known IR staged in CalibrationReference
				//     so get_calibration_request.php can serve it to the device)
				//   9 characterize charge gain -> i+2600 (per-bay; coulombic, needs no
				//     reference -- firmware conditions the cell then runs a full cycle)
				$arrayPending = $databaseConnect->getSqlTableData("SELECT PendingAction FROM tblcdmoduleview WHERE CDModuleID = $CDModuleID");
				if (!empty($arrayPending)) {
					$pa = (int) $arrayPending[0]["PendingAction"];
					if ($pa >= 1 && $pa <= 9) {
						$base = array(1 => 700, 2 => 800, 3 => 900, 4 => 1000, 5 => 300, 6 => 1100, 7 => 1200, 8 => 2400, 9 => 2600);
						array_push($output, $i + $base[$pa]);
						$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET PendingAction = 0 WHERE CDModuleID = '$CDModuleID'");
					}
				}
				// Debug fault injection from the Device Settings debug panel. One-shot:
				// emit code 5000 + faultCode*10 + slot, then clear. Sim/debug firmware
				// applies it; production firmware has no such command and ignores it.
				$arrayDebugFault = $databaseConnect->getSqlTableData("SELECT PendingDebugFault FROM tblcdmoduleview WHERE CDModuleID = $CDModuleID");
				if (!empty($arrayDebugFault)) {
					$df = (int) $arrayDebugFault[0]["PendingDebugFault"];
					if ($df > 0) {
						array_push($output, 5000 + $df * 10 + $i);
						$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET PendingDebugFault = 0 WHERE CDModuleID = '$CDModuleID'");
					}
				}
				// A queued resume/cancel only applies while interrupted (state 8),
				// where case 8 consumes it. Any other reported state clears a stale
				// InterruptAction so it can't auto-fire on a later interruption.
				if ((int) $cycleState !== 8) {
					$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET InterruptAction = 0 WHERE CDModuleID = '$CDModuleID' AND InterruptAction <> 0");
				}
				// Self-discharge completion (SF=1): a one-shot result record. Emitted
				// independent of CycleState (the cell may already be charging back to
				// storage when it fires), so it's handled here, before the switch.
				$sdFlag = cleanGET("SF" . $i);
				if ($sdFlag !== false && (int) $sdFlag === 1) {
					$sdStart = (float) cleanGET("O1" . $i);
					$sdEnd   = (float) cleanGET("O2" . $i);
					$sdDelta = (float) cleanGET("DV" . $i);
					$sdRate  = (float) cleanGET("MD" . $i);
					$sdHours = (float) cleanGET("RH" . $i);
					$arrayBarcode = $databaseConnect->getSqlTableData("SELECT BatteryBarcode FROM tblcdmoduleview WHERE CDModuleID = $CDModuleID");
					if (!empty($arrayBarcode) && $arrayBarcode[0]["BatteryBarcode"] !== "") {
						$batteryBarcode = $arrayBarcode[0]["BatteryBarcode"];
						$arrayBatteryID = $databaseConnect->getSqlTableData("SELECT BatteryID FROM tblbattery WHERE BatteryBarcode = '$batteryBarcode' AND UserID = $userID");
						if (!empty($arrayBatteryID)) {
							$sdBatteryID = $arrayBatteryID[0]["BatteryID"];

							// Rig-drain correction (see ocvSlopeMvPerPct). Capacity from the
							// cell's latest discharge; rated capacity if it has none yet. With
							// neither, or no usable rest length, the corrected columns stay
							// NULL and the report falls back to the raw figure, saying so.
							$sdRigMah = "NULL"; $sdRigMv = "NULL"; $sdRateCorr = "NULL";
							$capMah = 0.0;
							$arrCap = $databaseConnect->getSqlTableData(
								"SELECT Capacity FROM tblbatterydischarge WHERE BatteryID = '$sdBatteryID' " .
								"AND Capacity > 0 ORDER BY BatteryDischargeID DESC LIMIT 1");
							if (!empty($arrCap)) $capMah = (float) $arrCap[0]["Capacity"];
							if ($capMah <= 0) {
								$arrCap = $databaseConnect->getSqlTableData(
									"SELECT t.BatteryRatedCapacity FROM tblbattery b " .
									"JOIN tblbatterytype t ON b.BatteryTypeID = t.BatteryTypeID " .
									"WHERE b.BatteryID = '$sdBatteryID' LIMIT 1");
								if (!empty($arrCap)) $capMah = (float) $arrCap[0]["BatteryRatedCapacity"];
							}
							if ($capMah > 0 && $sdHours > 0 && $sdStart > 0 && $sdEnd > 0) {
								$vAvg  = ($sdStart + $sdEnd) / 2.0;
								$rigMah = $vAvg / RIG_IDLE_OHMS * 1000.0 * $sdHours;
								$rigMv  = $rigMah / ($capMah / 100.0) * ocvSlopeMvPerPct($vAvg);
								// Not clamped at zero: a negative result means the drain
								// estimate exceeded the measured drop, which says the estimate
								// is off for this cell -- worth seeing, not worth hiding.
								$rateCorr = ($sdDelta - $rigMv) / $sdHours * 24.0;
								$sdRigMah   = round($rigMah, 2);
								$sdRigMv    = round($rigMv, 2);
								$sdRateCorr = round($rateCorr, 2);
							}
							$databaseConnect->insertSqlTableData("INSERT INTO tblbatteryselfdischarge (BatteryID, UserID, CDModuleID, OCVStart, OCVEnd, DeltaMv, MvPerDay, RestHours, RigDrainMah, RigDrainMv, MvPerDayCorrected, FirmwareBuild, CalEpoch, Created, Modified) VALUES ('$sdBatteryID', $userID, '$CDModuleID', '$sdStart', '$sdEnd', '$sdDelta', '$sdRate', '$sdHours', $sdRigMah, $sdRigMv, $sdRateCorr, '$fwBuild', $calEpoch, '$dateToday', '$dateToday')");
						}
					}
				}
				// The firmware sends BC(x) in every active state, not just CS=1.
				// Several branches below (notably the CS=5 discharge update) look
				// up tblcdmoduleview.BatteryBarcode and silently skip their work
				// when it is empty -- which happens if the cell was adopted
				// between two telemetry posts, so the CS=1 post carrying the
				// barcode was never sent. Persisting it here, before the switch,
				// keeps the module row correct regardless of which state the
				// post lands in. Only writes when the value actually changes.
				$incomingBarcode = cleanGET("BC" . $i);
				if ($incomingBarcode !== false && $incomingBarcode !== "") {
					$arrayExistingBC = $databaseConnect->getSqlTableData(
						"SELECT BatteryBarcode FROM tblcdmoduleview WHERE CDModuleID = $CDModuleID");
					$existingBC = !empty($arrayExistingBC) ? $arrayExistingBC[0]["BatteryBarcode"] : "";
					if ($existingBC !== $incomingBarcode) {
						$databaseConnect->updateSqlTableData(
							"UPDATE tblcdmoduleview SET BatteryBarcode = '$incomingBarcode' " .
							"WHERE CDModuleID = '$CDModuleID'");
					}
				}
				// The rest countdown only means anything while CS=4. Clear it on
				// every other state so a tile that has moved on to discharge can't
				// keep rendering the last countdown value it saw.
				if ($cycleState != 4) {
					$databaseConnect->updateSqlTableData(
						"UPDATE tblcdmoduleview SET RestRemainingSec = NULL " .
						"WHERE CDModuleID = '$CDModuleID' AND RestRemainingSec IS NOT NULL");
				}
				switch ($cycleState) {
					case 0:
						// Check Cycle - Idle Start waiting for battery to be inserted 
						// http://your-server/update_unit_data.php?UH=c4ca4238&CD=2&CS0=0&CS1=0&CS2=0&CS3=0&CS4=0&CS5=0&CS6=0&CS7=0
						$arrayCycleState = $databaseConnect->getSqlTableData("SELECT CycleState FROM tblcdmoduleview WHERE CDModuleID = $CDModuleID");
						if (empty($arrayCycleState)) {
							// No tblcdmoduleview row for this module — seed a minimal one
							// so subsequent telemetry updates succeed. This handles the
							// case where tblcdmodule has rows but tblcdmoduleview does
							// not (schema/seed drift).
							$databaseConnect->insertSqlTableData("INSERT INTO tblcdmoduleview (CDModuleID, CycleState, LastCommunicationTime) VALUES ('$CDModuleID', 0, '$dateToday')");
						} else if ($arrayCycleState[0]["CycleState"] !== 0) {
							// The bay just went empty, so clear the completion-voltage
							// reference too. This is the path that matters most: pulling a
							// cell is far more common than a manual reset, and the reference
							// is keyed to the BAY, not the cell. Left behind, the next cell
							// would be compared against the previous one's rested voltage.
							// Set to NULL (not 0) so the tile shows a dash rather than a
							// nonsense drift from zero volts.
							$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET CycleState = 0, CycleTime = 0, BatteryBarcode = '', RestartCycle = 0, MilliOhms = 0, Capacity = 0, BatteryInitialTemp = 0, BatteryHighestTemp = 0, BatteryCurrentTemp = 0, DischargeAmps = 0, BatteryInitialVoltage = 0, BatteryCurrentVoltage = 0, batteryFaultCodeID = 0, CompletionSeenAt = NULL, CompletedVoltage = NULL, CompletedAt = NULL, LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");
						} else {
							$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET RestartCycle = 0, LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");
						}
						$countModules++;
						break;
					// CS=1 CLEARS the completion reference too.
					//
					// This was the gap: the reference was cleared on CS=0 (bay
					// emptied), CS=2 (new cycle) and manual reset, but a bay going
					// COMPLETE -> AWAITING SCAN passes through none of those. The
					// stale CompletedVoltage survived and the tile compared it against
					// the now-empty bay's ~0.004 V, reporting a -3948 mV drift on a
					// bay with nothing in it.
					//
					// At CS=1 the bay is waiting for a barcode, so by definition any
					// previous completion belongs to a cell that is no longer the
					// subject. Clearing here is correct regardless of how it arrived.
					case 1:
						// Barcode
						// Idle - Pending Barcode or Skip
						// http://your-server/update_unit_data.php?UH=c4ca4238&CD=2&CS0=1&BC0=B000999&CS1=1&BC1=A000001
						$arrayBarcode = $databaseConnect->getSqlTableData("SELECT BatteryBarcode FROM tblcdmoduleview WHERE CDModuleID = $CDModuleID");
						$batteryBarcode = $arrayBarcode[0]["BatteryBarcode"];
						if ($batteryBarcode != '') {
							$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET CycleState = 1, RestartCycle = 0, CompletionSeenAt = NULL, CompletedVoltage = NULL, CompletedAt = NULL, LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");
							array_push($output, $i + 100);
						} else {
							$batteryBarcode = cleanGET("BC" . $i);
							if ($batteryBarcode !== false && !$resetThisPoll) {
								$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET CycleState = 1, RestartCycle = 0, CompletionSeenAt = NULL, CompletedVoltage = NULL, CompletedAt = NULL, BatteryBarcode = '$batteryBarcode', LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");
								// Need to echo barcode to the Arduino and get barcode
								//echo "<BARCODE#" . $i . "_" . $batteryBarcode . ">";
							} else {
								$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET CycleState = 1, RestartCycle = 0, CompletionSeenAt = NULL, CompletedVoltage = NULL, CompletedAt = NULL, LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");
							}
						}
						$countModules++;
						break;
					case 2:
						// Charge Cycle				
						// http://your-server/update_unit_data.php?UH=c4ca4238&CD=2&CS0=2&TI0=55&IT0=21&IV0=3.21&CT0=23&CV0=4.12&HT0=55
						// Time, Initial Temp & Voltage, Current Temp & Voltage, Highest Temp
						// TI(x), IT(x), IV(x), CT(x), CV(x), HT(x)
						$cycleTime = cleanGET("TI" . $i);
						$batteryInitialTemp = cleanGET("IT" . $i);
						$batteryInitialVoltage = cleanGET("IV" . $i);
						$batteryCurrentTemp = cleanGET("CT" . $i);
						$batteryCurrentVoltage = cleanGET("CV" . $i);
						$batteryHighestTemp = cleanGET("HT" . $i);
						$countModules++;
						if ($insertData !== false) {
							$insertDataLog = "Charge Insert Initialized ";
							$arrayBarcode = $databaseConnect->getSqlTableData("SELECT BatteryBarcode FROM tblcdmoduleview WHERE CDModuleID = '$CDModuleID'");
							if (!empty($arrayBarcode)) {
								$batteryBarcode = $arrayBarcode[0]["BatteryBarcode"];
								$insertDataLog .= "Barcode found: " . $batteryBarcode . " ";
								$chargeMinutes = round($cycleTime / 60);
								$arrayBatteryID = $databaseConnect->getSqlTableData("SELECT BatteryID FROM tblbattery WHERE BatteryBarcode = '$batteryBarcode' AND UserID = $userID");
								if (!empty($arrayBatteryID)) {
									$batteryID = $arrayBatteryID[0]["BatteryID"];
									$insertDataLog .= "Battery ID found: " . $batteryID . " ";
									$arrayDuplicateCharge = $databaseConnect->getSqlTableData("SELECT BatteryChargeID FROM tblbatterycharge WHERE BatteryID = '$batteryID' AND CDModuleID = '$CDModuleID' AND BatteryInitialVoltage = '$batteryInitialVoltage' AND ChargeMinutes = '$chargeMinutes' AND BatteryInitialTemp = '$batteryInitialTemp' AND BatteryHighestTemp = '$batteryHighestTemp'");
									if (empty($arrayDuplicateCharge)) {
										$newChargeRecordID = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterycharge (UserID, BatteryID, CDModuleID, BatteryInitialVoltage, BatteryFinalVoltage, ChargeMinutes, BatteryInitialTemp, BatteryHighestTemp, FirmwareBuild, CalEpoch, Created, Modified) VALUES ('$userID', '$batteryID', '$CDModuleID', '$batteryInitialVoltage', '$batteryCurrentVoltage', '$chargeMinutes', '$batteryInitialTemp', '$batteryHighestTemp', '$fwBuild', $calEpoch, '$dateToday', '$dateToday')");
										if ($newChargeRecordID == NULL) {
											$insertDataLog .= "ERROR Database Insert NULL ";
											array_push($output, 3); // Data inserted ERROR_DATABASE
										} else {
											$insertDataLog .= "Database Insert Charge ID: " . $newChargeRecordID . " ";
											array_push($output, $i + 200); // Data inserted INSERT_DATA_SUCCESSFUL_$i
										}
									} else {
										$insertDataLog .= "Duplicate Charge record found ";
										array_push($output, $i + 200); // Duplicate found INSERT_DATA_SUCCESSFUL_$i
									}
								} else {
									// NO Battery ID
									$insertDataLog .= "ERROR No Battery ID found: " . $batteryBarcode . " ";
									array_push($output, 5); // Data inserted ERROR_NO_BARCODE_DB
								}
							} else {
								$insertDataLog .= "ERROR No Barcode found: " . $batteryBarcode . " ";
								// NO batteryBarcode
								array_push($output, 5); // Data inserted ERROR_NO_BARCODE_DB
							}
							// $databaseConnect->insertSqlTableData("INSERT INTO tblcdlog (UserID, CDModuleID, CycleState, LogDescription, Created) VALUES ('$userID', '$CDModuleID', '$cycleState', '$insertDataLog', '$dateToday')");
						} else {
							$energyChargeWh = cleanGET("WI" . $i);
							// CA = live charge current in amps (TP4056 PROG sense). Sent
							// only while charging, so it is read here rather than with the
							// shared fields. Blank/absent -> store NULL so the tile hides
							// the row instead of showing a stale value from a past charge.
							$chargeAmps = cleanGET("CA" . $i);
							$sqlChargeAmps = ($chargeAmps !== false && $chargeAmps !== "")
								? "'" . (float) $chargeAmps . "'" : "NULL";
							// A NEW cycle is starting, so the previous cycle's completion
							// reference is stale -- clear it. Without this a cell that is
							// re-cycled in place keeps the OLD reference (the bay never went
							// empty and no manual reset happened), so the tile would compare
							// a fresh charge against a rested voltage from hours or days ago.
							$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET CycleState = 2, RestartCycle = 0, CompletionSeenAt = NULL, CompletedVoltage = NULL, CompletedAt = NULL, ChargeAmps = $sqlChargeAmps, CycleTime = '$cycleTime', BatteryInitialTemp = '$batteryInitialTemp', BatteryInitialVoltage = '$batteryInitialVoltage', BatteryCurrentTemp = '$batteryCurrentTemp', BatteryCurrentVoltage = '$batteryCurrentVoltage', BatteryHighestTemp = '$batteryHighestTemp', EnergyChargeWh = '$energyChargeWh', LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");
						}
						break;
					case 3:
						// Milli Ohms check Cycle
						// http://your-server/update_unit_data.php?UH=c4ca4238&CD=2&CS0=3&MO0=123&CV0=4.12
						// milliohms
						// MO(x)
						$milliOhms = cleanGET("MO" . $i);
						$batteryCurrentVoltage = cleanGET("CV" . $i);
						$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET CycleState = 3, RestartCycle = 0, MilliOhms = '$milliOhms', LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");
						if ($insertData !== false) {
							// (A commented-out INSERT into tblbatteryresistance lived here.
							// That table was never populated -- MilliOhms is carried on
							// tblcdmoduleview and in the discharge record -- so it has been
							// dropped from the schema and the dead code removed with it.)
						}
						$countModules++;
						break;
					case 4:
						// Resting Cycle
						// http://your-server/update_unit_data.php?UH=c4ca4238&CD=2&CS0=4&TI0=55&RR0=245&CT0=23&CV0=4.12
						// Time, Rest-remaining, Voltage, Temp
						// TI(x), RR(x), CV(x), CT(x)
						$cycleTime = cleanGET("TI" . $i);
						$batteryCurrentTemp = cleanGET("CT" . $i);
						$batteryCurrentVoltage = cleanGET("CV" . $i);
						// RR is seconds left in the settle window. Older firmware
						// doesn't send it, so fall back to NULL rather than 0 --
						// the dashboard renders NULL as "no countdown available"
						// instead of a misleading 00:00.
						$restRemaining = cleanGET("RR" . $i);
						$restRemainingSql = ($restRemaining === false || $restRemaining === "")
						                    ? "NULL" : (string)(int) $restRemaining;
						// RK = which settle this CS=4 cell is in (REST_KIND_* in the
						// firmware): 1 before the capacity discharge, 2 after the closing
						// charge. Both report CS=4, so without this the tile showed
						// "before Discharge" during the post-charge verify. Older firmware
						// sends nothing -> 1, which is what it always displayed anyway.
						$restKind = (int) cleanGET("RK" . $i);
						if ($restKind < 1 || $restKind > 2) $restKind = 1;
						$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET CycleState = 4, RestartCycle = 0, CycleTime = '$cycleTime', RestRemainingSec = $restRemainingSql, RestKind = $restKind, BatteryCurrentTemp = '$batteryCurrentTemp', BatteryCurrentVoltage = '$batteryCurrentVoltage', LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");
						$countModules++;
						break;
					case 5:
						// Discharge Cycle
						// http://your-server/update_unit_data.php?UH=c4ca4238&CD=2&CS0=5&TI0=55&IT0=21&IV0=3.21&CT0=23&CV0=4.12&HT0=55&MA0=2154&DA0=1.12&MO0=123
						// http://your-server/update_unit_data.php?UH=c4ca4238&CD=27&CS3=5&TI3=1680&IT3=21&IV3=3.21&CT3=23&CV3=4.12&HT3=55&MA3=2154&DA3=1.12&MO3=123
						// Time, Initial Temp & Voltage, Current Temp & Voltage, Highest Temp, MilliAmps, Discharge Amps
						// TI(x), IT(x), IV(x), CT(x), CV(x), HT(x), MA(x), DA(x)
						$cycleTime = cleanGET("TI" . $i);
						$batteryInitialTemp = cleanGET("IT" . $i);
						$batteryInitialVoltage = cleanGET("IV" . $i);
						$batteryCurrentTemp = cleanGET("CT" . $i);
						$batteryCurrentVoltage = cleanGET("CV" . $i);
						$batteryHighestTemp = cleanGET("HT" . $i);
						$milliOhms = cleanGET("MO" . $i);
						// DT = cell temperature at the moment DCIR was measured (firmware
						// dcirTemp_C). Cast to float: it goes into SQL unquoted-safe, and older
						// firmware sends nothing, which casts to 0 = "not recorded".
						$dcirTempC = (float) cleanGET("DT" . $i);
						$capacity = cleanGET("MA" . $i);
						$dischargeAmps = cleanGET("DA" . $i);
						$energyChargeWh = cleanGET("WI" . $i);
						$energyDischargeWh = cleanGET("WO" . $i);
						$countModules++;
						// ***********************************************************************************************************************************
						// Insert Discharge Record

						$insertDataLog = "Discharge Insert Initialized ";
						$insertDataLog .= $_SERVER['QUERY_STRING'] . " ";
						$arrayBarcode = $databaseConnect->getSqlTableData("SELECT BatteryBarcode FROM tblcdmoduleview WHERE CDModuleID = $CDModuleID");
						if (!empty($arrayBarcode)) {
							$batteryBarcode = $arrayBarcode[0]["BatteryBarcode"];
							$insertDataLog .= "Barcode found: " . $batteryBarcode . " ";
							$dischargeMinutes = round($cycleTime / 60);
							$arrayBatteryID = $databaseConnect->getSqlTableData("SELECT BatteryID FROM tblbattery WHERE BatteryBarcode = '$batteryBarcode' AND UserID = '$userID'");
							if (!empty($arrayBatteryID)) {
								$batteryID = $arrayBatteryID[0]["BatteryID"];
								$insertDataLog .= "Battery ID found: " . $batteryID . " ";
								if ($insertData !== false) {
									$insertDataLog .= "Discharge Insert Data = TRUE | ";
									$arrayDuplicateDischarge = $databaseConnect->getSqlTableData("SELECT BatteryDischargeID FROM tblbatterydischarge WHERE BatteryID = '$batteryID' AND CDModuleID = '$CDModuleID' AND MilliOhms = '$milliOhms' AND Capacity = '$capacity' AND BatteryInitialTemp = '$batteryInitialTemp' AND BatteryHighestTemp = '$batteryHighestTemp' AND DischargeMinutes = '$dischargeMinutes'");
									if (empty($arrayDuplicateDischarge)) {
										$insertDataLog .= "No Discharge Duplicates | ";

										// SANITY CHECKS, evaluated at the moment of storage.
										//
										// Each of these was arithmetically detectable and each was missed by
										// eye for days: a 217% round-trip, a 79 mAh "capacity" from a cell
										// rated 3000, a charge that ended 465 mV below target. The row was
										// stored silently and looked exactly like a good one.
										//
										// Nothing is REJECTED. A refused insert loses the only record of
										// something having gone wrong, which is the opposite of useful. The
										// row is stored and FLAGGED, so it can be excluded from a trend and
										// still be there to investigate.
										$dq = array();
										$ratedCap = 0.0;
										$arrayRated = $databaseConnect->getSqlTableData(
											"SELECT t.BatteryRatedCapacity FROM tblbattery b " .
											"JOIN tblbatterytype t ON b.BatteryTypeID = t.BatteryTypeID " .
											"WHERE b.BatteryID = '$batteryID' LIMIT 1");
										if (!empty($arrayRated)) $ratedCap = (float) $arrayRated[0]["BatteryRatedCapacity"];

										// Capacity far below rated usually means the CHARGE was truncated, not
										// that the cell is dead -- that misreading cost several cells their
										// reputation before the CHRG input was fixed.
										if ($ratedCap > 0 && $capacity > 0 && ($capacity / $ratedCap) < 0.25)
											$dq[] = "capacity " . round($capacity) . " is " .
											        round($capacity / $ratedCap * 100) . "% of rated " . round($ratedCap);

										// NO ROUND-TRIP CHECK. There was one here (energy out / in > 105%), and it
										// flagged EVERY healthy cycle -- 158% and 107% on cells that delivered 3194
										// and 3221 mAh -- because Energy IN depends on the charge gain, which has never
										// been successfully calibrated. That is the same reason round-trip was removed
										// from the tile and the report; checking it here quietly reintroduced it as a
										// warning. A flag that fires on good records trains everyone to ignore flags.
										// Restore this only once charge-gain calibration has actually completed.

										// A discharge over in minutes did not measure a cell's capacity.
										if ($dischargeMinutes > 0 && $dischargeMinutes < 10)
											$dq[] = "discharge only " . $dischargeMinutes . " min";

										// DCIR outside anything physical for an 18650 in this rig.
										if ($milliOhms > 0 && ($milliOhms < 5 || $milliOhms > 500))
											$dq[] = "DCIR " . round($milliOhms) . " mOhm implausible";

										$dqFlags = count($dq) ? substr(implode("; ", $dq), 0, 255) : "";
										$dqFlags = preg_replace('/[^A-Za-z0-9 %;,.()\-]/', '', $dqFlags);
										if ($dqFlags !== "")
											$insertDataLog .= "DATA QUALITY: " . $dqFlags . " | ";
										$newBatteryDischargeID = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterydischarge (BatteryID, UserID, CDModuleID, MilliOhms, Capacity, BatteryInitialTemp, BatteryHighestTemp, DischargeMinutes, EnergyChargeWh, EnergyDischargeWh, DcirTempC, FirmwareBuild, CalEpoch, DataQualityFlags, Created, Modified) VALUES ('$batteryID', $userID, '$CDModuleID', '$milliOhms', '$capacity', '$batteryInitialTemp', '$batteryHighestTemp', '$dischargeMinutes', '$energyChargeWh', '$energyDischargeWh', $dcirTempC, '$fwBuild', $calEpoch, '$dqFlags', '$dateToday', '$dateToday')");
										if ($newBatteryDischargeID == NULL) {
											$insertDataLog .= "ERROR Database Insert NULL | ";
											array_push($output, 3); // Data inserted ERROR_DATABASE
										} else {
											$arrayTestDischargeID = $databaseConnect->getSqlTableData("SELECT BatteryDischargeID FROM tblbatterydischarge WHERE BatteryDischargeID = $newBatteryDischargeID");
											if (!empty($arrayTestDischargeID)) {
												$insertDataLog .= "Database Insert Charge ID: " . $newBatteryDischargeID . " | ";
												array_push($output, $i + 200); // Data inserted INSERT_DATA_SUCCESSFUL_$i
											} else {
												array_push($output, 3); // Data inserted ERROR_DATABASE
											}
										}
									} else {
										$newBatteryDischargeID = $arrayDuplicateDischarge[0]['BatteryDischargeID'];
										$insertDataLog .= "Duplicate Discharge record found | ";
										array_push($output, $i + 200); // Duplicate found INSERT_DATA_SUCCESSFUL_$i
									}
									$databaseConnect->updateSqlTableData("UPDATE tblbatterydischargelog SET BatteryDischargeID = $newBatteryDischargeID, Completed = 1 WHERE BatteryID = $batteryID AND Completed = 0 AND CDModuleID = $CDModuleID");
									$databaseConnect->insertSqlTableData("INSERT INTO tblcdlog (UserID, CDModuleID, CycleState, LogDescription, Created) VALUES ('$userID', '$CDModuleID', '$cycleState', '$insertDataLog', '$dateToday')");
								} else {
									// The device sends MO on every CS=5 post, but this live UPDATE never took
									// it -- $milliOhms was used only for the history insert and the duplicate
									// check -- so the tile read 0 for the whole discharge. Invisible until now,
									// because a full cycle never ran DCIR and there was no value to lose; the
									// rest -> DCIR -> discharge sequence produces one.
									//
									// RETENTION: MilliOhms is only ever written when a value is actually sent
									// (here, CS=3, and CS=7/8 below). CS=2/4/6 leave the column untouched, so
									// the last real measurement stays on the tile through the rest, the closing
									// storage recharge and completion, instead of blanking to 0. Only case 0 --
									// bay empty -- clears it, which is correct: no cell, no resistance.
									$sqlMilliOhmsLive = ($milliOhms !== false && $milliOhms !== "")
										? ", MilliOhms = '" . (int) $milliOhms . "'" : "";
									$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET CycleState = 5, RestartCycle = 0, CycleTime = '$cycleTime', BatteryInitialTemp = '$batteryInitialTemp', BatteryInitialVoltage = '$batteryInitialVoltage', BatteryCurrentTemp = '$batteryCurrentTemp', BatteryCurrentVoltage = '$batteryCurrentVoltage', BatteryHighestTemp = '$batteryHighestTemp', Capacity = '$capacity'" . $sqlMilliOhmsLive . ", DischargeAmps = '$dischargeAmps', EnergyChargeWh = '$energyChargeWh', EnergyDischargeWh = '$energyDischargeWh', LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");
									// Battery Discharge Log
									$arrayBatteryDischargeLogID = $databaseConnect->getSqlTableData("SELECT BatteryDischargeLogID FROM tblbatterydischargelog WHERE BatteryID = $batteryID AND Completed = 0 AND CDModuleID = $CDModuleID"); // AND CreatedSystemDateTime >= now() - INTERVAL ($dischargeMinutes + 1) MINUTE
									if (!empty($arrayBatteryDischargeLogID)) {
										// Found Battery Discharge Log ID
										$batteryDischargeLogID = $arrayBatteryDischargeLogID[0]["BatteryDischargeLogID"];
										$arrayLastSeconds = $databaseConnect->getSqlTableData("SELECT Seconds FROM tblbatterydischargelogdata WHERE BatteryDischargeLogID = $batteryDischargeLogID ORDER BY Seconds DESC LIMIT 1");
										if (!empty($arrayLastSeconds)) {
											$lastSeconds = $arrayLastSeconds[0]["Seconds"];
											if ($cycleTime >= ($lastSeconds + 60)) {
												$newBatteryDischargeDataLogID = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterydischargelogdata (BatteryDischargeLogID, mAh, Amps, Voltage, Temperature, Seconds) VALUES ('$batteryDischargeLogID', $capacity, '$dischargeAmps', '$batteryCurrentVoltage', '$batteryCurrentTemp', '$cycleTime')");
											}
										}
									} else {
										// Did not find Battery Discharge Log ID -> Creating new one in tblbatterydischargelog
										$newBatteryDischargeLogID = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterydischargelog (BatteryID, UserID, CDModuleID) VALUES ('$batteryID', $userID, '$CDModuleID')");
										$newBatteryDischargeDataLogID = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterydischargelogdata (BatteryDischargeLogID, mAh, Amps, Voltage, Temperature, Seconds) VALUES ('$newBatteryDischargeLogID', $capacity, '$dischargeAmps', '$batteryCurrentVoltage', '$batteryCurrentTemp', '$cycleTime')");
									}
									// $newDischargeRecordID = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterydischargelogdata (BatteryID, UserID, CDModuleID, MilliOhms, Capacity, BatteryInitialTemp, BatteryHighestTemp, DischargeMinutes, Created, Modified) VALUES ('$batteryID', $userID, '$CDModuleID', '$milliOhms', '$capacity', '$batteryInitialTemp', '$batteryHighestTemp', '$dischargeMinutes', '$dateToday', '$dateToday')");
								}
							} else {
								// NO Battery ID
								$insertDataLog .= "ERROR No Battery ID found: " . $batteryBarcode . " | ";
								array_push($output, 5); // Data inserted ERROR_NO_BARCODE_DB
							}
						} else {
							$insertDataLog .= "ERROR No Barcode found: " . $batteryBarcode . " | ";
							// NO batteryBarcode
							array_push($output, 5); // Data inserted ERROR_NO_BARCODE_DB
						}
						// ***********************************************************************************************************************************
						// Debug: dump this module's insert log into the response.
						// Wrapped in [JB]...[/JB] and stripped of angle brackets so it can
						// never be mistaken for the "<code:code>" command tag the device
						// parses. The firmware reads ONLY the contents of that tag, so this
						// text is inert to it and still readable in a browser or curl.
						//
						// NOTE: the log contains bare numbers -- battery IDs, record IDs.
						// Unwrapped, a line like "Battery ID found: 405" would be scanned as
						// command 405, which is "resume module 5". Do not remove the wrapper
						// or the angle-bracket strip.
						if (isset($_GET['JB']) && $_GET['JB'] != "") {
							print("[JB]" . str_replace(array("<", ">"), array("(", ")"), $insertDataLog) . "[/JB]");
						}
						break;
					case 6:
						// Recharge Cycle
						// http://your-server/update_unit_data.php?UH=c4ca4238&CD=2&CS0=6&TI0=55&IT0=21&IV0=3.21&CT0=23&CV0=4.12&HT0=55
						// Time, Initial Temp & Voltage, Current Temp & Voltage, Highest Temp
						// TI(x), IT(x), IV(x), CT(x), CV(x), HT(x)
						$cycleTime = cleanGET("TI" . $i);
						$batteryInitialTemp = cleanGET("IT" . $i);
						$batteryInitialVoltage = cleanGET("IV" . $i);
						$batteryCurrentTemp = cleanGET("CT" . $i);
						$batteryCurrentVoltage = cleanGET("CV" . $i);
						$batteryHighestTemp = cleanGET("HT" . $i);
						$countModules++;
						if ($insertData !== false) {
							// Insert Charge Record	
							$insertDataLog = "Re-charge Insert Initialized ";
							$arrayBarcode = $databaseConnect->getSqlTableData("SELECT BatteryBarcode FROM tblcdmoduleview WHERE CDModuleID = $CDModuleID");
							if (!empty($arrayBarcode)) {
								$batteryBarcode = $arrayBarcode[0]["BatteryBarcode"];
								$insertDataLog .= "Barcode found: " . $batteryBarcode . " ";
								$chargeMinutes = round($cycleTime / 60);
								$arrayBatteryID = $databaseConnect->getSqlTableData("SELECT BatteryID FROM tblbattery WHERE BatteryBarcode = '$batteryBarcode' AND UserID = '$userID'");
								if (!empty($arrayBatteryID)) {
									$batteryID = $arrayBatteryID[0]["BatteryID"];
									$insertDataLog .= "Battery ID found: " . $batteryID . " ";
									$arrayDuplicateCharge = $databaseConnect->getSqlTableData("SELECT BatteryChargeID FROM tblbatterycharge WHERE BatteryID = '$batteryID' AND CDModuleID = '$CDModuleID' AND BatteryInitialVoltage = '$batteryInitialVoltage' AND ChargeMinutes = '$chargeMinutes' AND BatteryInitialTemp = '$batteryInitialTemp' AND BatteryHighestTemp = '$batteryHighestTemp'");
									if (empty($arrayDuplicateCharge)) {
										$newChargeRecordID = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterycharge (UserID, BatteryID, CDModuleID, BatteryInitialVoltage, BatteryFinalVoltage, ChargeMinutes, BatteryInitialTemp, BatteryHighestTemp, FirmwareBuild, CalEpoch, Created, Modified)	VALUES ('$userID', '$batteryID', '$CDModuleID', '$batteryInitialVoltage', '$batteryCurrentVoltage', '$chargeMinutes', '$batteryInitialTemp', '$batteryHighestTemp', '$fwBuild', $calEpoch, '$dateToday', '$dateToday')");
										if ($newChargeRecordID == NULL) {
											$insertDataLog .= "ERROR Database Insert NULL ";
											array_push($output, 3); // Data inserted ERROR_DATABASE
										} else {
											$insertDataLog .= "Database Insert Re-charge ID: " . $newChargeRecordID . " ";
											array_push($output, $i + 200); // Data inserted INSERT_DATA_SUCCESSFUL_$i
										}
									} else {
										$insertDataLog .= "Duplicate Charge record found ";
										array_push($output, $i + 200); // Duplicate found INSERT_DATA_SUCCESSFUL_$i
									}
								} else {
									// NO Battery ID
									$insertDataLog .= "ERROR No Battery ID found: " . $batteryBarcode . " ";
									array_push($output, 5); // Data inserted ERROR_NO_BARCODE_DB
								}
							} else {
								// NO batteryBarcode
								$insertDataLog .= "ERROR No Barcode found: " . $batteryBarcode . " ";
								array_push($output, 5); // Data inserted ERROR_NO_BARCODE_DB
							}
							// $databaseConnect->insertSqlTableData("INSERT INTO tblcdlog (UserID, CDModuleID, CycleState, LogDescription, Created) VALUES ('$userID', '$CDModuleID', '$cycleState', '$insertDataLog', '$dateToday')");
						} else {
							// See the CA note in case 2 -- same field, closing recharge.
							$chargeAmps = cleanGET("CA" . $i);
							$sqlChargeAmps = ($chargeAmps !== false && $chargeAmps !== "")
								? "'" . (float) $chargeAmps . "'" : "NULL";
							$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET CycleState = 6, RestartCycle = 0, ChargeAmps = $sqlChargeAmps, CycleTime = '$cycleTime', BatteryInitialTemp = '$batteryInitialTemp', BatteryInitialVoltage = '$batteryInitialVoltage', BatteryCurrentTemp = '$batteryCurrentTemp', BatteryCurrentVoltage = '$batteryCurrentVoltage', BatteryHighestTemp = '$batteryHighestTemp', LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");
						}
						break;
					case 7:
						// Completed Cycle
						// http://your-server/update_unit_data.php?UH=c4ca4238&CD=2&CS0=7&CV0=4.18&FC0=3
						// Voltage, Fault code
						// CV(x), FC(x)
						$batteryCurrentVoltage = cleanGET("CV" . $i);
						$batteryFaultCodeID = cleanGET("FC" . $i);
						// MO is accepted here too. A STANDALONE DCIR run never posts CS=5: the
						// two DCIR phases last DCIR_SETTLE_MS (100 ms) each against a 5 s post
						// interval, so the CS=3 post that would carry the value usually never
						// goes out, and the cell reports CS=7 immediately afterwards. Without
						// this the tile would show 0 for a DCIR-only test even though the
						// measurement succeeded.
						//
						// Only written when actually sent, so a completion post without MO
						// leaves the existing reading in place (see the retention note in
						// case 5).
						$milliOhmsDone = cleanGET("MO" . $i);
						$sqlMilliOhmsDone = ($milliOhmsDone !== false && $milliOhmsDone !== "")
							? ", MilliOhms = '" . (int) $milliOhmsDone . "'" : "";
						// CAPTURE-ONCE completion voltage, for the quick self-discharge estimate
						// on the tile.
						//
						// Why the first CS=7 post is the right moment: PH_CLOSE_VERIFY has just
						// held the cell OPEN CIRCUIT for 60 s before advancing to PH_DONE, so
						// this voltage is a properly rested OCV, not a loaded terminal reading.
						// No new telemetry field is needed -- the value is already in CV.
						//
						// "CompletedVoltage IS NULL" is what makes it capture-once. A cell sits
						// at CS=7 for hours or days, posting every 5 s; without that guard each
						// post would overwrite the reference with the present voltage and the
						// drift would always read zero. Cleared on bay reset / cell removal, the
						// same way the ACIR cache is.
						// ORDER MATTERS. MySQL evaluates SET assignments LEFT TO RIGHT, and a
						// later expression sees the value a previous one just wrote (this is a
						// documented MySQL deviation from standard SQL). So CompletedAt is set
						// FIRST, while CompletedVoltage still holds its old value; if the order
						// were reversed, CompletedAt would test the voltage that had just been
						// written, find it non-NULL, and the timestamp would never be stored.
						// DEFERRED capture. The reference is NOT taken on the first CS=7
						// post -- it is taken on the first one at least SELFDIS_SETTLE_MIN
						// minutes after the cycle ended.
						//
						// WHY: PH_CLOSE_VERIFY settles the cell for only 60 s. That is long
						// enough to shed the loaded IR offset, but nowhere near long enough
						// for internal concentration gradients to even out -- that takes
						// hours. Capturing at 60 s therefore recorded a voltage still well
						// above the true OCV, and the "drift" that followed was mostly the
						// cell finishing its relaxation. Observed: 3.949 -> 3.927 V in 64
						// minutes, which the tile extrapolated to 487 mV/day, implying the
						// cell would be flat in about a day. It was perfectly healthy.
						//
						// Waiting SELFDIS_SETTLE_MIN puts the reference much closer to a
						// settled OCV, so the subsequent drop is more genuinely leakage.
						// Cells sit in the rig for hours after a cycle, so the later start
						// costs nothing in practice.
						//
						// CompletionSeenAt is written on the FIRST CS=7 post and is what the
						// delay is measured from; CompletedVoltage/CompletedAt are filled in
						// later, once that delay has elapsed.
						$sqlCompletedOnce =
							", CompletionSeenAt = CASE WHEN CompletionSeenAt IS NULL"
							. " THEN '$dateToday' ELSE CompletionSeenAt END"
							. ", CompletedAt = CASE WHEN CompletedVoltage IS NULL"
							. " AND CompletionSeenAt IS NOT NULL"
							. " AND CompletionSeenAt <= DATE_SUB('$dateToday', INTERVAL " . SELFDIS_SETTLE_MIN . " MINUTE)"
							. " THEN '$dateToday' ELSE CompletedAt END"
							. ", CompletedVoltage = CASE WHEN CompletedVoltage IS NULL"
							. " AND CompletionSeenAt IS NOT NULL"
							. " AND CompletionSeenAt <= DATE_SUB('$dateToday', INTERVAL " . SELFDIS_SETTLE_MIN . " MINUTE)"
							. " THEN '" . (float) $batteryCurrentVoltage . "' ELSE CompletedVoltage END";

						$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET CycleState = 7, BatteryCurrentVoltage = '$batteryCurrentVoltage', BatteryFaultCodeID = '$batteryFaultCodeID'" . $sqlMilliOhmsDone . $sqlCompletedOnce . ", LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");

						$arrayRestartCycle = $databaseConnect->getSqlTableData("SELECT RestartCycle FROM tblcdmoduleview WHERE CDModuleID = $CDModuleID");
						$restartCycle = $arrayRestartCycle[0]["RestartCycle"];
						if ($restartCycle != 0) {
							// $databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET CycleState = 7, LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");
							array_push($output, $i + 300);
							// One-shot: clear the flag so it can't re-fire on the next completion.
							$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET RestartCycle = 0 WHERE CDModuleID = '$CDModuleID'");
						}
						$countModules++;
						break;
					case 8:
						// Interrupted Cycle - test was running at power-loss; awaiting resume/cancel
						// Voltage, Fault code (CV, FC)
						$batteryCurrentVoltage = cleanGET("CV" . $i);
						$batteryFaultCodeID = cleanGET("FC" . $i);
						// See the MO note in case 7 -- an interrupted cell keeps its reading.
						$milliOhmsDone = cleanGET("MO" . $i);
						$sqlMilliOhmsDone = ($milliOhmsDone !== false && $milliOhmsDone !== "")
							? ", MilliOhms = '" . (int) $milliOhmsDone . "'" : "";
						$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET CycleState = 8, BatteryCurrentVoltage = '$batteryCurrentVoltage', BatteryFaultCodeID = '$batteryFaultCodeID'" . $sqlMilliOhmsDone . ", LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");

						$arrayInterruptAction = $databaseConnect->getSqlTableData("SELECT InterruptAction FROM tblcdmoduleview WHERE CDModuleID = $CDModuleID");
						$interruptAction = $arrayInterruptAction[0]["InterruptAction"];
						if ($interruptAction == 1) {
							array_push($output, $i + 400); // RESUME module i
							$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET InterruptAction = 0 WHERE CDModuleID = '$CDModuleID'");
						} else if ($interruptAction == 2) {
							array_push($output, $i + 500); // CANCEL module i
							$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET InterruptAction = 0 WHERE CDModuleID = '$CDModuleID'");
						}
						$countModules++;
						break;
					case 9:
						// Self-discharge in progress (settle or open-circuit rest).
						// ST = elapsed in the SD phase, O1 = OCV baseline (0 while
						// settling), CV = current OCV, CT = temperature.
						$sdElapsed = (int) cleanGET("ST" . $i);
						$sdStartV  = (float) cleanGET("O1" . $i);
						$sdCurrentV = cleanGET("CV" . $i);
						$sdCurrentT = cleanGET("CT" . $i);
						$databaseConnect->updateSqlTableData("UPDATE tblcdmoduleview SET CycleState = 9, RestartCycle = 0, BatteryCurrentVoltage = '$sdCurrentV', BatteryCurrentTemp = '$sdCurrentT', SelfDischargeStartV = '$sdStartV', SelfDischargeElapsedSec = '$sdElapsed', LastCommunicationTime = '$dateToday' WHERE CDModuleID = '$CDModuleID'");
						$countModules++;
						break;
				}
			}
		}

		if (!empty($output)) {
			$outputReply = "";
			for ($i = 0; $i < count($output); $i++) {
				if ((count($output) - 1) == $i) {
					$outputReply .= $output[$i];
				} else {
					$outputReply .= $output[$i] . ":";
				}
			}
			echo "<" . $outputReply . ">";
		} else {
			echo "<0>";
		}
	} else {
		// UserHash did not resolve to a user. Permanent until the device's
		// USER_HASH is corrected; the firmware logs this explicitly and stops
		// pretending the link is healthy.
		echo "<7>";
	}
} else {
	// UH and/or CD absent or empty. This branch used to be missing entirely, so a
	// malformed request got HTTP 200 with an EMPTY body -- which the firmware
	// could not tell apart from a successful post with no pending commands. The
	// device would post every 5 s forever, storing nothing, and report no error.
	// Answer explicitly instead; the firmware maps <6> to "UH/CD are MISSING".
	echo "<6>";
}

// ---------------------------------------------------------------------------
// Self-discharge: remove the rig's own drain from the measured voltage drop
// ---------------------------------------------------------------------------
// An idle cell in a bay is NOT isolated. Both measurement dividers hang across it:
//   cell divider   10k + 6.8k from B+ to ground, always connected
//   shunt divider  10k + 6.8k on the discharge MOSFET's drain -- with the load
//                  OFF that node floats up to B+ through the 3 ohm load, so this
//                  divider sits across the cell too (why the load-off sense probe
//                  reads ~0.405 x Vcell)
// Two 16.8 k paths in parallel = 8.4 k, about 0.47 mA at 3.9 V -- roughly 11 mAh a
// day, which is 4-5x a HEALTHY cell's whole self-discharge (2-3 %/month). The
// 24 h test therefore measured the rig more than the cell.
//
// The drain is known exactly from the cell voltage, so the charge it removed over
// the rest can be computed and converted to millivolts via the slope of the
// open-circuit-voltage curve at that voltage, then subtracted.
//
// APPROXIMATE, and stated as such wherever it is shown: the OCV curve is typical
// for NMC/NCA 18650s rather than measured for each cell, and capacity comes from
// the cell's latest test. Treat the corrected figure as good to perhaps +/-30 %.
// The raw figure is always kept alongside it.
//
// V1 (reworked) and V2 use the same 10k/6.8k dividers. If they ever change,
// change RIG_IDLE_OHMS -- the correction is only as right as this number.
define('RIG_IDLE_OHMS', 8400.0);

// Slope of a typical NMC/NCA 18650 OCV curve, in mV per 1 % state of charge, at
// open-circuit voltage $v. Steepest near full (~13 mV/% above 4.07 V) and
// flattest mid-range (~5 mV/%), which is why the correction is largest for the
// full-charge rest this test uses.
function ocvSlopeMvPerPct($v) {
	$t = array(array(3.00, 0), array(3.45, 5), array(3.55, 10), array(3.62, 20),
	           array(3.68, 30), array(3.73, 40), array(3.78, 50), array(3.83, 60),
	           array(3.90, 70), array(3.97, 80), array(4.07, 90), array(4.20, 100));
	if ($v <= $t[0][0]) $v = $t[0][0] + 0.001;
	if ($v >= $t[count($t) - 1][0]) $v = $t[count($t) - 1][0] - 0.001;
	for ($k = 1; $k < count($t); $k++) {
		if ($v <= $t[$k][0]) {
			return ($t[$k][0] - $t[$k - 1][0]) * 1000.0 / ($t[$k][1] - $t[$k - 1][1]);
		}
	}
	return 10.0;
}

function cleanGET($getString)
{

	if (isset($_GET[$getString])) {
		$tempString = $_GET[$getString];
		$tempString = stripslashes($tempString);
		return $tempString;
	} else {
		return false;
	}
}
