<?php
// get_default_unit.php
// Returns the lowest non-decommissioned CDUnitID for the logged-in user, as
// plain text. Used by module_view.php to auto-select a unit when none is given
// in the URL, so the dashboard survives DB re-seeds (where the unit's
// auto-increment ID may differ) without a hardcoded value.
session_start();
include "./ajax_php_session_user.php";
$arrayUnit = $databaseConnect->getSqlTableData(
    "SELECT MIN(CDUnitID) AS CDUnitID FROM tblcdunit
     WHERE UserID = $userID AND (Decommissioned IS NULL OR Decommissioned = 0)"
);
if (!empty($arrayUnit) && !is_null($arrayUnit[0]['CDUnitID'])) {
    echo $arrayUnit[0]['CDUnitID'];
}
