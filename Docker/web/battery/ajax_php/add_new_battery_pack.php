<?php
session_start();
include "./ajax_php_session_user.php";
$returnValue = 0;
if (isset($_POST['BatteryPacks']) && !empty($_POST['BatteryPacks'])) {
    $dateToday = date("Y-m-d H:i:s");
    $batteryPacks = json_decode(stripslashes($_POST['BatteryPacks']), true);
    $batteryPackSeries = count($batteryPacks);
    $batteryPackParallel = count($batteryPacks[0]['batteries']);
    // Insert Battery Pack
    $newBatteryPackID = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterypack (UserID, BatteryPackSeries, BatteryPackParallel, Created, Modified) VALUES ($userID, $batteryPackSeries, $batteryPackParallel, '$dateToday', '$dateToday')");
    if ($newBatteryPackID !== NULL) {
        foreach ($batteryPacks as $packsKey => $arrayBatteryPack) {
            $batterySubPackNumber = $packsKey + 1;
            $batterySubPackCapacity = $batteryPacks[$packsKey]['sum'];
            // Insert Battery Sub Pack
            $newBatterySubPackID = $databaseConnect->insertSqlTableData("INSERT INTO tblbatterysubpack (BatteryPackID, BatterySubPackNumber, BatterySubPackCapacity) VALUES ($newBatteryPackID, $batterySubPackNumber, $batterySubPackCapacity)");
            if ($newBatterySubPackID !== NULL) {
                foreach ($arrayBatteryPack as $packKey => $packValue) {
                    if (is_array($packValue)) {
                        foreach ($packValue as $batteryKey => $batteryValue) {
                            // Insert Battery Assigned
                            $batteryID = $packValue[$batteryKey]['BatteryID'];
                            $newBatteryAssignedID = $databaseConnect->insertSqlTableData("INSERT INTO tblbatteryassigned (BatterySubPackID, BatteryID, InUse, Created, Modified) VALUES ($newBatterySubPackID, $batteryID, 1, '$dateToday', '$dateToday')");
                            if ($newBatteryAssignedID !== NULL) {
                                // Successful
                                $returnValue = $newBatteryPackID;
                            } else {
                                // Create Battery Assigned DB Error
                                $returnValue = "E3";
                            }
                        }
                    }
                }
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
