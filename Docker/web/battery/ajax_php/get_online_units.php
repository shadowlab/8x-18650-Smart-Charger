<?php
	//get_online_units.php
	session_start();
	include "./ajax_php_session_user.php";
	$databaseConnection = $databaseConnect->getSqlConnection();
	$arrayOnlineUnits = $databaseConnect->getSqlTableData("SELECT tblcdunit.CDUnitID, tblcdunit.LastCommunicationTime, tblcdtype.CDTypeName FROM tblcdunit, tblcdtype WHERE tblcdtype.CDTypeID = tblcdunit.CDTypeID AND tblcdtype.CDTypeAuto = 1 AND tblcdtype.CDApproved = 1 AND tblcdunit.UserID = $userID");
	$arrayCDUnitID = array();
	if(!empty($arrayOnlineUnits))
	{
		//echo json_encode($arrayOnlineUnits);
		$currentTime = time();
		$i = 0;
		foreach ($arrayOnlineUnits as $arrayOnlineUnit)
		{
			if ($arrayOnlineUnit['LastCommunicationTime'] !== NULL)
			{
				$lastCommunicationTime = strtotime($arrayOnlineUnit["LastCommunicationTime"]);
				$lastCommunicationTimeSeconds = $currentTime - $lastCommunicationTime;
				if ($lastCommunicationTimeSeconds <= 60000000)
				{
					$arrayCDUnitID[$i]['CDUnitID'] = $arrayOnlineUnit['CDUnitID'];
					$arrayCDUnitID[$i]['CDTypeName'] = $arrayOnlineUnit['CDTypeName'];
					$i++;
				}
			}
		}
	}
	if(!empty($arrayCDUnitID))
	{
		echo json_encode($arrayCDUnitID);
	}
?>