<?php
session_start();
include "./ajax_php_session_user.php";
$databaseConnect = new dataBaseClass();
$arrayOutput = $databaseConnect->getSqlTableData("SELECT tblbattery.BatteryID, tblbattery.BatteryBarcode, tblbatterytype.BatteryType, tblbatterytype.BatteryBrand, tblbatterytype.BatteryModel, tblbatterytype.BatteryColour, tblbatterytype.BatteryRingColour, tblbatterydischarge.Capacity, tblbatterytype.BatteryRatedCapacity, ROUND((tblbatterydischarge.Capacity / tblbatterytype.BatteryRatedCapacity) * 100) AS BatteryHealth
FROM tblbattery 
LEFT JOIN tblbatteryassigned ON tblbattery.BatteryID = tblbatteryassigned.BatteryID
LEFT JOIN tblbatterytype ON tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID 
LEFT JOIN tblbatterydischarge ON tblbattery.BatteryID = tblbatterydischarge.BatteryID 
WHERE tblbatteryassigned.BatteryID IS NULL AND tblbattery.UserID = $userID AND tblbattery.BatteryFaultCodeID = 0 AND tblbatterydischarge.Capacity > 0
GROUP BY tblbattery.BatteryBarcode 
ORDER BY tblbatterydischarge.Capacity DESC");
if (!empty($arrayOutput)) echo json_encode($arrayOutput);
