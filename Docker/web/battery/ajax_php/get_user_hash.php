<?php
	session_start();	
	include "./ajax_php_session_user.php";
	$arrayUserHash = $databaseConnect->getSqlTableData("SELECT UserHash FROM tblusers WHERE UserID = $userID");
	$userHash = $arrayUserHash[0]['UserHash'];
	echo $userHash;
?>