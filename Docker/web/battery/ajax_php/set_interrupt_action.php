<?php
	// set_interrupt_action.php
	// Records the operator's Resume / Cancel decision for a slot that came back
	// INTERRUPTED after a power loss.
	//
	// This file did not exist. module_view.php has always POSTed here from the
	// Resume/Cancel buttons, so every attempt returned 404, jQuery's error
	// handler fired, and the dashboard reported "Failed to send RESUME" -- the
	// decision never reached the database at all.
	//
	// The rest of the chain was already in place and is unchanged:
	//   this file            -> tblcdmoduleview.InterruptAction = 1 (resume) or 2 (cancel)
	//   update_unit_data.php -> case 8 reads it, emits i+400 / i+500, clears it
	//   firmware             -> requestCellCommand(n, 1|2) -> resumeCell / cancelCell
	//
	// The column is cleared by update_unit_data.php once the code has been sent,
	// so it is a one-shot request rather than a persistent state. Setting it
	// twice before the device polls is harmless; the last write wins.
	session_start();
	include "./ajax_php_session_user.php";

	if (!isset($_POST['CDModuleID']) || empty($_POST['CDModuleID']) || !isset($_POST['Action'])) {
		http_response_code(400);
		echo "ERROR_MISSING_DATA";
		return;
	}

	$databaseConnection = $databaseConnect->getSqlConnection();
	$CDModuleID = mysqli_real_escape_string($databaseConnection, stripslashes($_POST["CDModuleID"]));

	// The page sends the words; the protocol uses 1/2. Map here rather than
	// putting magic numbers in the JS, and reject anything else outright so a
	// typo cannot write a value update_unit_data.php would silently ignore.
	$action = strtoupper(trim($_POST['Action']));
	if ($action === "RESUME") {
		$interruptAction = 1;
	} else if ($action === "CANCEL") {
		$interruptAction = 2;
	} else {
		http_response_code(400);
		echo "ERROR_BAD_ACTION";
		return;
	}

	// Only act on a slot that is actually interrupted. Without this a stale
	// button press -- the device having already resumed on its own, or the
	// operator hitting Resume twice -- would queue a command for a running
	// cell, and the firmware would drop it with no explanation visible here.
	$arrayModule = $databaseConnect->getSqlTableData(
		"SELECT CycleState FROM tblcdmoduleview WHERE CDModuleID = '$CDModuleID'"
	);
	if (empty($arrayModule)) {
		http_response_code(404);
		echo "ERROR_NOT_FOUND";
		return;
	}
	if ((int) $arrayModule[0]["CycleState"] !== 8) {
		echo "ERROR_NOT_INTERRUPTED";
		return;
	}

	$databaseConnect->updateSqlTableData(
		"UPDATE tblcdmoduleview SET InterruptAction = $interruptAction WHERE CDModuleID = '$CDModuleID'"
	);

	echo "OK";
?>
