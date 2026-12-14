<?php
session_start();
include "./ajax_php_session_user.php";

$arrayTotalMilliAmpHours = $databaseConnect->getSqlTableData("SELECT ROUND(SUM(Capacity) / 1000, 2) AS TotalAmpHours FROM tblbatterydischarge WHERE UserID = $userID");
$arrayTotalKillaWattHours = $databaseConnect->getSqlTableData("SELECT ROUND(((SUM(tblbatterydischarge.Capacity) * (SUM(tblbatterytype.BatteryNominalVoltage) / COUNT(tblbatterydischarge.BatteryID))) / 1000000), 2) AS TotalKillaWattHours FROM tblbatterydischarge, tblbattery, tblbatterytype WHERE tblbattery.BatteryID = tblbatterydischarge.BatteryID AND tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID AND tblbatterydischarge.UserID = $userID");
$arrayTotalNumberOfBatteries = $databaseConnect->getSqlTableData("SELECT COUNT(BatteryID) AS TotalNumberOfBatteries FROM tblbattery WHERE UserID = $userID");
// $arrayTotalNumberOfBatteryTypes = $databaseConnect->getSqlTableData("SELECT COUNT(BatteryType) AS TotalNumberOfBatteryTypes FROM tblbatterytype");
$arrayTotalNumberOfBatteryTypes = $databaseConnect->getSqlTableData("SELECT COUNT(DISTINCT(BatteryTypeID)) AS TotalNumberOfBatteryTypes FROM tblbattery WHERE UserID = $userID");
$arrayTotalNumberOfBatteriesTested = $databaseConnect->getSqlTableData("SELECT COUNT(DISTINCT(tblbatterydischarge.BatteryID)) AS TotalNumberOfBatteriesTestedCount FROM tblbatterydischarge WHERE UserID = $userID");
// $arrayTotalNumberOfBatteriesAssignedToPacks = $databaseConnect->getSqlTableData("SELECT COUNT(BatteryID) AS TotalNumberOfBatteriesAssignedToPacks FROM tblbatteryassigned WHERE UserID = $userID");
$arrayTotalNumberOfBatteriesAssignedToPacks = $databaseConnect->getSqlTableData("SELECT COUNT(tblbatteryassigned.BatteryID) AS TotalNumberOfBatteriesAssignedToPacks FROM tblbatteryassigned
    LEFT JOIN tblbatterysubpack ON tblbatteryassigned.BatterySubPackID = tblbatterysubpack.BatterySubPackID
    LEFT JOIN tblbatterypack ON tblbatterysubpack.BatteryPackID = tblbatterypack.BatteryPackID
    WHERE tblbatterypack.UserID = $userID");
$arrayTotalNumberOfBatteriesFaulty = $databaseConnect->getSqlTableData("SELECT COUNT(BatteryID) AS TotalNumberOfBatteriesFaulty FROM tblbattery WHERE BatteryFaultCodeID <> 0 AND UserID = $userID");
$arrayTotoalPercentageOfOriginalCapacity = $databaseConnect->getSqlTableData("SELECT ROUND(((SUM(tblbatterydischarge.Capacity) / SUM(tblbatterytype.BatteryRatedCapacity)) * 100), 2) AS TotoalPercentageOfOriginalCapacity FROM tblbatterydischarge, tblbattery, tblbatterytype WHERE tblbattery.BatteryID = tblbatterydischarge.BatteryID AND tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID AND tblbatterydischarge.UserID = $userID");

$arrayTopUsersBatteryCount = $databaseConnect->getSqlTableData("SELECT CONCAT(UserFirstName,  ' ', UserLastName) as UserName, COUNT(tblbattery.BatteryTypeID) AS BatteryTotal FROM tblbattery, tblusers WHERE tblbattery.UserID = tblusers.UserID GROUP BY UserName ORDER BY BatteryTotal DESC LIMIT 10");
$arrayTopUsersBatteryTestedCount = $databaseConnect->getSqlTableData("SELECT CONCAT(UserFirstName,  ' ', UserLastName) as UserNameTested, COUNT(DISTINCT(tblbatterydischarge.BatteryID)) AS TotalNumberOfBatteriesTested FROM tblbatterydischarge, tblusers WHERE tblbatterydischarge.UserID = tblusers.UserID GROUP BY UserNameTested ORDER BY TotalNumberOfBatteriesTested DESC LIMIT 10");
$arrayBatteryBrand = $databaseConnect->getSqlTableData("SELECT tblbatterytype.BatteryBrand, COUNT(*) as BatteryBrandAllUsersCount, SUM(IF(tblbattery.UserID = $userID, 1, 0)) AS BatteryBrandUserCount FROM tblbattery, tblbatterytype WHERE tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID AND tblbatterytype.BatteryBrand <>'Unknown' GROUP BY tblbatterytype.BatteryBrand ORDER BY BatteryBrandUserCount DESC LIMIT 10");
$arrayBatteryModel = $databaseConnect->getSqlTableData("SELECT tblbatterytype.BatteryModel, COUNT(*) as BatteryModelAllUsersCount, SUM(IF(tblbattery.UserID = $userID, 1, 0)) AS BatteryModelUserCount FROM tblbattery, tblbatterytype WHERE tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID AND tblbatterytype.BatteryModel <>'Unknown' GROUP BY tblbatterytype.BatteryModel ORDER BY BatteryModelUserCount DESC LIMIT 10");
$arrayOutput = array_merge($arrayTotalMilliAmpHours, $arrayTotalKillaWattHours, $arrayTotalNumberOfBatteries, $arrayTotalNumberOfBatteryTypes, $arrayTotalNumberOfBatteriesTested, $arrayTotalNumberOfBatteriesAssignedToPacks, $arrayTotalNumberOfBatteriesFaulty, $arrayTotoalPercentageOfOriginalCapacity, $arrayTopUsersBatteryCount, $arrayTopUsersBatteryTestedCount, $arrayBatteryBrand, $arrayBatteryModel);
if (!empty($arrayOutput)) echo json_encode($arrayOutput);
