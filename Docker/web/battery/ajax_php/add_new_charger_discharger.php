<?php
	session_start();	
	include "./ajax_php_session_user.php";
	if(isset($_POST['CDTypeID']) && !empty($_POST['CDTypeID']))
	{
		include_once "../lib/class.database.php";		
		$databaseConnect = new dataBaseClass();
		$databaseConnection = $databaseConnect->getSqlConnection();
		$CDTypeID = $_POST['CDTypeID'];
		$CDTypeID = stripslashes($CDTypeID);
		$CDTypeID = mysqli_real_escape_string($databaseConnection, $CDTypeID);	
		$arrayCDType = $databaseConnect->getSqlTableData("SELECT CDTypeNumberModules, CDTypeAuto FROM tblcdtype WHERE CDTypeID = $CDTypeID");
		if (!empty($arrayCDType))
		{
			$dateToday = date("Y-m-d H:i:s");	
			$newCDUnitID = $databaseConnect->insertSqlTableData("INSERT INTO tblcdunit (UserID, CDTypeID, Created, Modified) VALUES ('$userID', '$CDTypeID', '$dateToday', '$dateToday')");
			if ($newCDUnitID == NULL) 
			{
				echo "An error has occurred updating the Database! -> tblcdunit Table";
			} else {
				$CDTypeAuto = $arrayCDType[0]["CDTypeAuto"];
				$CDTypeNumberModules = $arrayCDType[0]["CDTypeNumberModules"];
				$errorModules = 0;
				if ($CDTypeAuto == 1)
				{
					for($i = 1; $i <= $CDTypeNumberModules; $i++) 
					{
						$newCDModuleID = $databaseConnect->insertSqlTableData("INSERT INTO tblcdmodule (UserID, CDUnitID, CDModuleNumber, Created, Modified) VALUES ('$userID', '$newCDUnitID', $i, '$dateToday', '$dateToday')");
						if ($newCDModuleID == NULL) 
						{
							echo "An error has occurred updating the Database! -> tblcdmodule Table -> Module $i";
							$errorModules++;
						} else {
							$newCDModuleViewID = $databaseConnect->insertSqlTableData("INSERT INTO tblcdmoduleview (CDUnitID, CDModuleID) VALUES ('$newCDUnitID', '$newCDModuleID')");
							if ($newCDModuleViewID == NULL) 
							{
								echo "An error has occurred updating the Database! -> tblcdmoduleview Table -> Module $i";
								$errorModules++;
							}
						}
					}
				} else {
					for($i = 1; $i <= $CDTypeNumberModules; $i++) 
					{
						$newCDModuleID = $databaseConnect->insertSqlTableData("INSERT INTO tblcdmodule (UserID, CDUnitID, CDModuleNumber, Created, Modified) VALUES ('$userID', '$newCDUnitID', $i, '$dateToday', '$dateToday')");
						if ($newCDModuleID == NULL) 
						{
							echo "An error has occurred updating the Database! -> tblcdmodule Table -> Module $i";
							$errorModules++;
						}
					}
				}
				if ($errorModules == 0) echo "Success";
			}	

		} else {
			echo "EMPTY";	
		}
	}
