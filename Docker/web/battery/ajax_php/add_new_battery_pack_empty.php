<?php
session_start();
include "./ajax_php_session_user.php";
$returnValue = 0;
if (isset($_POST['Series']) && !empty($_POST['Series']) && isset($_POST['Parallel']) && !empty($_POST['Parallel'])) {
    $batterySubPackNumber = 0;
    $dateToday = date("Y-m-d H:i:s");
    $databaseConnection = $databaseConnect->getSqlConnection();
    $batteryPackSeries = mysqli_real_escape_string($databaseConnection, stripslashes($_POST['Series']));
    $batteryPackParallel = mysqli_real_escape_string($databaseConnection, stripslashes($_POST['Parallel']));
    // Insert Battery Pack
    $newBatteryPackID = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterypack (UserID, BatteryPackSeries, BatteryPackParallel, Created, Modified) VALUES ($userID, $batteryPackSeries, $batteryPackParallel, '$dateToday', '$dateToday')");
    if ($newBatteryPackID !== NULL) {
        for ($i = 0; $i < $batteryPackSeries; $i++) {
            $batterySubPackNumber = $i + 1;
            $batterySubPackCapacity = 0;
            // Insert Battery Sub Pack
            $newBatterySubPackID = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterysubpack (BatteryPackID, BatterySubPackNumber, BatterySubPackCapacity) VALUES ($newBatteryPackID, $batterySubPackNumber, $batterySubPackCapacity)");
            if ($newBatterySubPackID !== NULL) {
                // Successfull
                $returnValue = $newBatteryPackID;
            } else {
                // Create Battery Sub Pack DB Error
                $returnValue = "E2";
            }
        }
    } else {
        // Create Battery Pack DB Error
        $returnValue = "E1";
    }
} else {
    // Missing POST Input
    $returnValue = "E4";
}
echo $returnValue;
