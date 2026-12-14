<?php
include_once "../lib/class.database.php";
if (isset($_POST['MD5Hash']) && !empty($_POST['MD5Hash'])) {
    $databaseConnect = new dataBaseClass();
    $databaseConnection = $databaseConnect->getSqlConnection();
    $MD5Hash = $_POST['MD5Hash'];
    $MD5Hash = stripslashes($MD5Hash);
    $MD5Hash = mysqli_real_escape_string($databaseConnection, $MD5Hash);
    $arrayMD5Hash = $databaseConnect->getSqlTableData("SELECT UserID, EmailVerified FROM tblusers WHERE `RandomHashMD5` = '$MD5Hash'");
    if (!empty($arrayMD5Hash)) {
                $userID = $arrayMD5Hash[0]["UserID"];
        $emailVerified = $arrayMD5Hash[0]["EmailVerified"];
        if ($emailVerified == 0) {
            $dateToday = date("Y-m-d H:i:s");
            $databaseConnect->updateSqlTableData("UPDATE tblusers SET `EmailVerified` = 1, `RandomHashMD5` = '', `Modified` = '$dateToday' WHERE `UserID` = $userID");
            echo "0";
        } else {
            echo "1";
        }
    } else {
        echo "2";
    }
}
