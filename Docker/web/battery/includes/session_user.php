<?php
// Single-user build: auto-login as the one account in tblusers (seeded by
// bootstrap_user.php at container start). Multi-user auth (login/register/admin)
// has been removed, so there is nothing to redirect to — if no user exists the
// container simply didn't bootstrap correctly.
include_once "./lib/class.database.php";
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
define('SINGLE_USER_ID', 1);

if (!isset($_SESSION['userid']) || (int)$_SESSION['userid'] !== SINGLE_USER_ID) {
	$arrayUser = $databaseConnect->getSqlTableData(
		"SELECT UserID, UserAccessLevel, UserTimeZone FROM tblusers WHERE UserID = " . SINGLE_USER_ID
	);
	if (empty($arrayUser)) {
		// Deliberately fatal and explicit. The alternative -- falling back to
		// whichever user does exist -- is what would silently hide every cell.
		die("No user with UserID " . SINGLE_USER_ID . ". bootstrap_user.php seeds the single "
		  . "account at container start; if you restored a database, restore tblusers with it "
		  . "rather than letting bootstrap create a new account.");
	}
	$_SESSION['userid']           = (int)$arrayUser[0]['UserID'];
	$_SESSION['useraccesslevel']  = $arrayUser[0]['UserAccessLevel'];
	$_SESSION['usertimezone']     = $arrayUser[0]['UserTimeZone'];
}

$userID = $_SESSION['userid'];
date_default_timezone_set("UTC");

$arrayUserDetails = $databaseConnect->getSqlTableData("SELECT UserNickName, CONCAT(UserFirstName, ' ', UserLastName) AS UserFullName FROM tblusers WHERE UserID = $userID");
if (!empty($arrayUserDetails)) {
	if ($userFullName = $arrayUserDetails[0]['UserNickName']) {
		$userFullName = $arrayUserDetails[0]['UserNickName'];
	} else {
		$userFullName = $arrayUserDetails[0]['UserFullName'];
	}
} else {
	$userFullName = '';
}

// User Time Zone
if (isset($_SESSION['usertimezone'])) {
	if ($_SESSION['usertimezone'] !== NULL) date_default_timezone_set($_SESSION['usertimezone']);
}
