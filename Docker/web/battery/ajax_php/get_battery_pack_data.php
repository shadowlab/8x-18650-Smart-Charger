<?php
session_start();
include "./ajax_php_session_user.php";
if (isset($_POST['SearchInput']) && !empty($_POST['SearchInput'])) {
    $databaseConnect = new dataBaseClass();
    $databaseConnection = $databaseConnect->getSqlConnection();
    $searchInput = $_POST['SearchInput'];
    $searchInput = stripslashes($searchInput);
    $searchInput = mysqli_real_escape_string($databaseConnection, $searchInput);

    if (isset($_POST['BatteryType']) && !empty($_POST['BatteryType'])) {
        $batteryType = $_POST['BatteryType'];
        $batteryType = stripslashes($batteryType);
        $batteryType = mysqli_real_escape_string($databaseConnection, $batteryType);
    }
    switch ($searchInput) {
        case "All":
            $arrayOutput = $databaseConnect->getSqlTableData("SELECT count(tblbattery.BatteryID) AS BatteriesAvaliable, tblbatterytype.BatteryType, MIN(tblbatterydischarge.Capacity) AS MinCapacity, MAX(tblbatterydischarge.Capacity) AS MaxCapacity FROM tblbattery LEFT JOIN tblbatteryassigned ON tblbattery.BatteryID = tblbatteryassigned.BatteryID LEFT JOIN tblbatterytype ON tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID LEFT JOIN tblbatterydischarge ON tblbattery.BatteryID = tblbatterydischarge.BatteryID WHERE tblbatteryassigned.BatteryID IS NULL AND tblbattery.UserID = $userID AND tblbattery.BatteryFaultCodeID = 0 AND tblbatterydischarge.Capacity > 0 GROUP BY tblbatterytype.BatteryType ORDER BY BatteriesAvaliable DESC");
            break;
        case "Brand":
            $arrayOutput = $databaseConnect->getSqlTableData("SELECT DISTINCT tblbatterytype.BatteryBrand, count(tblbattery.BatteryID) AS BatteriesAvaliable, MIN(tblbatterydischarge.Capacity) AS MinCapacity, MAX(tblbatterydischarge.Capacity) AS MaxCapacity FROM tblbattery LEFT JOIN tblbatteryassigned ON tblbattery.BatteryID = tblbatteryassigned.BatteryID LEFT JOIN tblbatterytype ON tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID LEFT JOIN tblbatterydischarge ON tblbattery.BatteryID = tblbatterydischarge.BatteryID WHERE tblbatteryassigned.BatteryID IS NULL AND tblbattery.UserID = $userID AND tblbattery.BatteryFaultCodeID = 0 AND tblbatterytype.BatteryType = '$batteryType' AND tblbatterydischarge.Capacity > 0 GROUP BY tblbatterytype.BatteryBrand ORDER BY BatteriesAvaliable DESC");
            break;
        case "Model":
            $arrayOutput = $databaseConnect->getSqlTableData("SELECT DISTINCT tblbatterytype.BatteryModel, count(tblbattery.BatteryID) AS BatteriesAvaliable, MIN(tblbatterydischarge.Capacity) AS MinCapacity, MAX(tblbatterydischarge.Capacity) AS MaxCapacity FROM tblbattery LEFT JOIN tblbatteryassigned ON tblbattery.BatteryID = tblbatteryassigned.BatteryID LEFT JOIN tblbatterytype ON tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID LEFT JOIN tblbatterydischarge ON tblbattery.BatteryID = tblbatterydischarge.BatteryID WHERE tblbatteryassigned.BatteryID IS NULL AND tblbattery.UserID = $userID AND tblbattery.BatteryFaultCodeID = 0 AND tblbatterytype.BatteryType = '$batteryType' AND tblbatterydischarge.Capacity > 0 GROUP BY tblbatterytype.BatteryModel ORDER BY BatteriesAvaliable DESC");
            break;
        case "Colour":
            $arrayOutput = $databaseConnect->getSqlTableData("SELECT DISTINCT tblbatterytype.BatteryColour, count(tblbattery.BatteryID) AS BatteriesAvaliable, MIN(tblbatterydischarge.Capacity) AS MinCapacity, MAX(tblbatterydischarge.Capacity) AS MaxCapacity FROM tblbattery LEFT JOIN tblbatteryassigned ON tblbattery.BatteryID = tblbatteryassigned.BatteryID LEFT JOIN tblbatterytype ON tblbattery.BatteryTypeID = tblbatterytype.BatteryTypeID LEFT JOIN tblbatterydischarge ON tblbattery.BatteryID = tblbatterydischarge.BatteryID WHERE tblbatteryassigned.BatteryID IS NULL AND tblbattery.UserID = $userID AND tblbattery.BatteryFaultCodeID = 0 AND tblbatterytype.BatteryType = '$batteryType' AND tblbatterydischarge.Capacity > 0 GROUP BY tblbatterytype.BatteryColour ORDER BY BatteriesAvaliable DESC");
            break;
    }

    if (!empty($arrayOutput)) echo json_encode($arrayOutput);
}
