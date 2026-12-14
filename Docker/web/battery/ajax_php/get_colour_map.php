<?php
session_start();
include "./ajax_php_session_user.php";
$databaseConnect = new dataBaseClass();
$arrayOutput = $databaseConnect->getSqlTableData("SELECT ColourName, ColorCode FROM tblcolourmap");
if (!empty($arrayOutput)) echo json_encode($arrayOutput);
