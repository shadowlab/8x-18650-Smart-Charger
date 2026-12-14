<?php
// update_module_view_reset_state.php
//
// Force a slot's tblcdmoduleview row back to state 0 (idle).
// Used when a slot shows stale data — e.g., the cell was physically
// removed but the dashboard still shows it mid-cycle, or the device
// stopped reporting and left a frozen state.
//
// This clears the dashboard view AND tells the device to purge its NVS for
// this slot (ResetCycle=1 -> update_unit_data.php emits i+600 -> resetCell).
// The device stops/erases/re-arms the slot, so a still-present cell drops its
// stored barcode instead of re-reporting it and resurrecting the cleared row.
// (A truly removed cell simply reports state 0 either way.)
//
// POST: CDModuleID — the tblcdmoduleview.CDModuleID to clear

session_start();
include "./ajax_php_session_user.php";

if (isset($_POST['CDModuleID']) && !empty($_POST['CDModuleID'])) {
	$databaseConnection = $databaseConnect->getSqlConnection();
	$CDModuleID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["CDModuleID"]));

	// Clear the row back to idle state. Null out the per-cycle fields
	// so they don't keep displaying stale values; leave LastCommunicationTime
	// alone since that tracks the device-level connectivity (separate concept).
	$databaseConnect->updateSqlTableData(
		"UPDATE tblcdmoduleview SET " .
		"  CycleState = 0, " .
		"  CycleTime = NULL, " .
		"  BatteryBarcode = NULL, " .
		"  MilliOhms = NULL, " .
		"  Capacity = NULL, " .
		"  BatteryInitialTemp = NULL, " .
		"  BatteryHighestTemp = NULL, " .
		"  BatteryCurrentTemp = NULL, " .
		"  DischargeAmps = NULL, " .
		"  BatteryInitialVoltage = NULL, " .
		"  BatteryCurrentVoltage = NULL, " .
		"  BatteryFaultCodeID = NULL, " .
		"  EnergyChargeWh = NULL, " .
		"  EnergyDischargeWh = NULL, " .
		// Clearing the ACIR cache here is now cosmetic: get_module_view.php
		// resolves the value from tblacirlog by barcode, so a reading re-appears
		// as soon as the same cell is scanned into a bay again. That is the
		// intended behaviour -- an ACIR measurement belongs to the CELL, not to
		// the bay it happened to be sitting in. The reading itself is never
		// deleted by a reset; only this cached copy is.
		"  LastACIR_mOhm = NULL, " .
		"  LastACIR_MeasuredAt = NULL, " .
		// The completion-voltage reference MUST be cleared, and unlike the ACIR
		// cache above this is NOT cosmetic. It is captured once per cycle (first
		// CS=7 post, after PH_CLOSE_VERIFY's open-circuit settle) and is keyed to
		// the BAY, not the cell -- nothing re-derives it from a barcode. Left
		// behind, the next cell in this bay would be compared against the previous
		// cell's rested voltage and the tile would show invented drift.
		"  CompletionSeenAt = NULL, " .
		"  CompletedVoltage = NULL, " .
		"  CompletedAt = NULL, " .
		"  RestartCycle = 0, " .
		// Also tell the DEVICE to purge its NVS for this slot: update_unit_data.php
		// turns ResetCycle=1 into protocol code i+600, which the firmware maps to
		// resetCell() (stopCell + nvsErase + barcode cleared + awaitScan=true).
		// Without this the row clears but a still-present cell keeps re-reporting
		// its stored barcode, and update_unit_data case 1 writes it straight back.
		"  ResetCycle = 1 " .
		"WHERE CDModuleID = '$CDModuleID'"
	);
	echo "OK";
} else {
	echo "ERROR: CDModuleID required";
}
