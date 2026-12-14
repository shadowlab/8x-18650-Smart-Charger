<?php
// Single-user mode: auto-login the first user if there's no session
// yet. Same logic as includes/session_user.php but with the lib path
// adjusted for /ajax_php/ being one level deeper than the docroot.
include_once "../lib/class.database.php";
$databaseConnect = new dataBaseClass();

// SINGLE_USER_ID pins this build to one account.
//
// It used to take "ORDER BY UserID ASC LIMIT 1" -- the LOWEST existing id --
// which is emergent rather than guaranteed. All data is stamped with the session
// UserID and every read filters on it, so if the resolved id ever stopped
// matching the id the data was written under, the dashboard would come up EMPTY
// with nothing deleted and no error anywhere.
//
// That is not hypothetical: tblusers carries AUTO_INCREMENT=3, so a second row
// existed at some point. Restoring data onto a fresh volume would have bootstrap
// mint a NEW user, quite possibly id 3, while the restored rows still say 1.
//
// Pinning makes the invariant explicit and fails loudly instead of silently.
if (!defined('SINGLE_USER_ID')) define('SINGLE_USER_ID', 1);

if (!isset($_SESSION['userid']) || (int)$_SESSION['userid'] !== SINGLE_USER_ID) {
	$arrayUser = $databaseConnect->getSqlTableData(
		"SELECT UserID, UserAccessLevel, UserTimeZone FROM tblusers WHERE UserID = " . SINGLE_USER_ID
	);
	if (empty($arrayUser)) {
		http_response_code(503);
		echo "no user with UserID " . SINGLE_USER_ID . " — see bootstrap_user.php";
		exit;
	}
	$_SESSION['userid']           = (int)$arrayUser[0]['UserID'];
	$_SESSION['useraccesslevel']  = $arrayUser[0]['UserAccessLevel'];
	$_SESSION['usertimezone']     = $arrayUser[0]['UserTimeZone'];
}

$userID = $_SESSION['userid'];
date_default_timezone_set("UTC");

// User Time Zone
if (isset($_SESSION['usertimezone'])) {
	if ($_SESSION['usertimezone'] !== NULL) date_default_timezone_set($_SESSION['usertimezone']);
}
?>
