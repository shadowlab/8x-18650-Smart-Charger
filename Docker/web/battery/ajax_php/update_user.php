<?php
session_start();
include "./ajax_php_session_user.php";
$databaseConnection = $databaseConnect->getSqlConnection();
$dateToday = date("Y-m-d H:i:s");
if (isset($_POST['UpdateName']) && !empty($_POST['UpdateName'])) {
	if (isset($_POST['FirstName']) && isset($_POST['LastName']) && isset($_POST['NickName'])) {
		$firstName = $_POST['FirstName'];
		$lastName = $_POST['LastName'];
		$nickName = $_POST['NickName'];
		$firstName = stripslashes($firstName);
		$lastName = stripslashes($lastName);
		$nickName = stripslashes($nickName);
		$firstName = mysqli_real_escape_string($databaseConnection, $firstName);
		$lastName = mysqli_real_escape_string($databaseConnection, $lastName);
		$nickName = mysqli_real_escape_string($databaseConnection, $nickName);
		$databaseConnect->updateSqlTableData("UPDATE tblusers SET `UserFirstName` = '$firstName', `UserLastName` = '$lastName', `UserNickName` = '$nickName', `Modified` = '$dateToday' WHERE `UserID` = $userID");
		echo "0"; // Successfully Updated
	} else {
		echo "1"; // Error missing data
	}
} else if (isset($_POST['ChangeEmail']) && !empty($_POST['ChangeEmail'])) {
	if (isset($_POST['EmailAddress'])) {
		$emailAddress = $_POST['EmailAddress'];
		$emailAddress = stripslashes($emailAddress);
		$emailAddress = mysqli_real_escape_string($databaseConnection, $emailAddress);
		$randomHashMD5 = md5(uniqid(rand(), true));
		$databaseConnect->updateSqlTableData("UPDATE tblusers SET `UserEmailAddress` = '$emailAddress',`EmailVerified` = 0, `RandomHashMD5` = '$randomHashMD5', `Modified` = '$dateToday' WHERE `UserID` = $userID");
		sendMail($emailAddress, $firstName, $lastName, $randomHashMD5);	
		echo "0"; // Successfully Updated
	} else {
		echo "1"; // Error missing data
	}
} else if (isset($_POST['ChangeLocation']) && !empty($_POST['ChangeLocation'])) {
	if (isset($_POST['Country']) && isset($_POST['TimeZone'])) {
		$country = $_POST['Country'];
		$timeZone = $_POST['TimeZone'];
		$country = stripslashes($country);
		$timeZone = stripslashes($timeZone);
		$country = mysqli_real_escape_string($databaseConnection, $country);
		$timeZone = mysqli_real_escape_string($databaseConnection, $timeZone);
		$databaseConnect->updateSqlTableData("UPDATE tblusers SET `UserCountry` = '$country', `UserTimeZone` = '$timeZone', `Modified` = '$dateToday' WHERE `UserID` = $userID");
		echo "0"; // Successfully Updated
	} else {
		echo "1"; // Error missing data
	}
} else if (isset($_POST['ChangePassword']) && !empty($_POST['ChangePassword'])) {
	if (isset($_POST['Password']) && isset($_POST['NewPassword'])) {
		$password = $_POST['Password'];
		$newPassword = $_POST['NewPassword'];
		$password = stripslashes($password);
		$newPassword = stripslashes($newPassword);
		$password = mysqli_real_escape_string($databaseConnection, $password);
		$newPassword = mysqli_real_escape_string($databaseConnection, $newPassword);
		$arrayUserDetails = $databaseConnect->getSqlTableData("SELECT `UserPassword` FROM tblusers WHERE `UserID` = '$userID'");
		if (!empty($arrayUserDetails)) {
			$passwordHash = $arrayUserDetails[0]['UserPassword'];
			if (password_verify($password, $passwordHash)) {
			
					$newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
					$databaseConnect->updateSqlTableData("UPDATE tblusers SET `UserPassword` = '$newPasswordHash', `Modified` = '$dateToday' WHERE `UserID` = $userID");
					echo "0";
			
			} else {
				echo "2"; // Invalid Current Password!
			}
		}
	} else {
		echo "1"; // Error missing data
	}
}

function sendMail($emailAddress, $firstName, $lastName, $randomHashMD5)
{
	$to = $emailAddress;
	$serverHostname = $_SERVER['SERVER_NAME'];
	$subject = "Verify Email Address for Battery Lab";
	$message = "<html>
	<body>
		<p>Hi $firstName $lastName<strong></strong></p>
		<p>Help us secure your Battery Lab account by verifying your email address ($emailAddress).<p><a
					href='http://$serverHostname/verify_email.php?ResetHash=$randomHashMD5'>Click here to verify</a>
				<p>If the link above does not work paste this into your browser:
					http://$serverHostname/verify_email.php?ResetHash=$randomHashMD5</p>
			</p>This lets you access the Battery Lab.</p>
		<p></p>
		<hr>
		<p>You&#8217;re receiving this email because you recently created a new Battery Lab account or added a
			new email address. If this wasn&#8217;t you, please ignore this email.</p>
	</body>
	</html>";   
	$headers  = 'From: noreply@batterylab.local' ."\r\n";
	$headers  .= 'MIME-Version: 1.0' . "\r\n";
	$headers .= 'Content-type: text/html; charset=iso-8859-1' . "\r\n";   
	mail($to, $subject, $message, $headers);
}
?>