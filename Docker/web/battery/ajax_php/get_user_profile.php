<?php
	session_start();	
	include "./ajax_php_session_user.php";
	$arrayUserProfile = $databaseConnect->getSqlTableData("SELECT UserFirstName, UserLastName, UserNickName, UserEmailAddress, UserCountry, UserTimeZone, UserHash FROM tblusers WHERE UserID = '$userID'");
	if(!empty($arrayUserProfile))echo json_encode($arrayUserProfile);
?>