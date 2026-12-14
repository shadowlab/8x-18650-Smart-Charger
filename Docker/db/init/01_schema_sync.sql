-- MIGRATION_schema_sync.sql
-- Idempotent: brings a drifted database up to the current Battery Lab schema.
-- Adds any missing tables/columns; existing ones are left untouched (IF NOT EXISTS).
-- NOT NULL adds without a schema default get DEFAULT 0 so they're safe on populated tables.
-- Safe to run repeatedly. Example:
--   mariadb -uroot -p<pw> <db> < MIGRATION_schema_sync.sql
SET FOREIGN_KEY_CHECKS=0;

-- ---- tblbattery ----
CREATE TABLE IF NOT EXISTS `tblbattery` (
  `BatteryID` int(11) NOT NULL AUTO_INCREMENT,
  `UserID` int(11) NOT NULL,
  `BatteryTypeID` int(11) DEFAULT NULL,
  `BatteryBarcode` tinytext DEFAULT NULL,
  `BatteryFaultCodeID` tinyint(1) DEFAULT 0,
  `Created` datetime DEFAULT NULL,
  `Modified` datetime DEFAULT NULL,
  PRIMARY KEY (`BatteryID`) USING BTREE,
  KEY `IDX_UserID` (`UserID`) USING BTREE,
  KEY `IDX_BatteryTypeID` (`BatteryTypeID`) USING BTREE,
  KEY `IDX_BatteryFaultCodeID` (`BatteryFaultCodeID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblbattery` ADD COLUMN IF NOT EXISTS `BatteryID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblbattery` ADD COLUMN IF NOT EXISTS `UserID` int(11) NOT NULL DEFAULT 0;
ALTER TABLE `tblbattery` ADD COLUMN IF NOT EXISTS `BatteryTypeID` int(11) DEFAULT NULL;
ALTER TABLE `tblbattery` ADD COLUMN IF NOT EXISTS `BatteryBarcode` tinytext DEFAULT NULL;
ALTER TABLE `tblbattery` ADD COLUMN IF NOT EXISTS `BatteryFaultCodeID` tinyint(1) DEFAULT 0;
ALTER TABLE `tblbattery` ADD COLUMN IF NOT EXISTS `Created` datetime DEFAULT NULL;
ALTER TABLE `tblbattery` ADD COLUMN IF NOT EXISTS `Modified` datetime DEFAULT NULL;

-- ---- tblbatteryassigned ----
CREATE TABLE IF NOT EXISTS `tblbatteryassigned` (
  `BatteryAssignedID` int(11) NOT NULL AUTO_INCREMENT,
  `UserID` int(11) DEFAULT NULL,
  `BatteryPackID` int(11) DEFAULT NULL,
  `BatterySubPackID` int(11) DEFAULT NULL,
  `BatteryID` int(11) DEFAULT NULL,
  `InUse` tinyint(1) DEFAULT NULL,
  `BatteryFound` tinyint(1) NOT NULL DEFAULT 0,
  `Created` datetime DEFAULT NULL,
  `Modified` datetime DEFAULT NULL,
  PRIMARY KEY (`BatteryAssignedID`) USING BTREE,
  KEY `IDX_UserID` (`UserID`) USING BTREE,
  KEY `IDX_BatteryPackID` (`BatteryPackID`) USING BTREE,
  KEY `IDX_BatterySubPackID` (`BatterySubPackID`) USING BTREE,
  KEY `IDX_BatteryID` (`BatteryID`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblbatteryassigned` ADD COLUMN IF NOT EXISTS `BatteryAssignedID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblbatteryassigned` ADD COLUMN IF NOT EXISTS `UserID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatteryassigned` ADD COLUMN IF NOT EXISTS `BatteryPackID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatteryassigned` ADD COLUMN IF NOT EXISTS `BatterySubPackID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatteryassigned` ADD COLUMN IF NOT EXISTS `BatteryID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatteryassigned` ADD COLUMN IF NOT EXISTS `InUse` tinyint(1) DEFAULT NULL;
ALTER TABLE `tblbatteryassigned` ADD COLUMN IF NOT EXISTS `BatteryFound` tinyint(1) NOT NULL DEFAULT 0;
ALTER TABLE `tblbatteryassigned` ADD COLUMN IF NOT EXISTS `Created` datetime DEFAULT NULL;
ALTER TABLE `tblbatteryassigned` ADD COLUMN IF NOT EXISTS `Modified` datetime DEFAULT NULL;

-- ---- tblbatterycharge ----
CREATE TABLE IF NOT EXISTS `tblbatterycharge` (
  `BatteryChargeID` int(11) NOT NULL AUTO_INCREMENT,
  `UserID` int(11) NOT NULL,
  `BatteryID` int(11) DEFAULT NULL,
  `CDModuleID` int(11) DEFAULT NULL,
  `BatteryInitialVoltage` double DEFAULT NULL,
  `BatteryFinalVoltage` double DEFAULT NULL,
  `ChargeMinutes` int(11) DEFAULT NULL,
  `MilliOhms` int(11) DEFAULT 0,
  `FaultCode` tinyint(4) DEFAULT 0,
  `BatteryInitialTemp` int(11) DEFAULT NULL,
  `BatteryHighestTemp` int(11) DEFAULT NULL,
  `InitialCharge` tinyint(1) DEFAULT NULL,
  `Created` datetime DEFAULT NULL,
  `Modified` datetime DEFAULT NULL,
  PRIMARY KEY (`BatteryChargeID`) USING BTREE,
  KEY `IDX_UserID` (`UserID`) USING BTREE,
  KEY `IDX_BatteryID` (`BatteryID`) USING BTREE,
  KEY `IDX_CDModuleID` (`CDModuleID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=80 DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `BatteryChargeID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `UserID` int(11) NOT NULL DEFAULT 0;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `BatteryID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `CDModuleID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `BatteryInitialVoltage` double DEFAULT NULL;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `BatteryFinalVoltage` double DEFAULT NULL;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `ChargeMinutes` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `MilliOhms` int(11) DEFAULT 0;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `FaultCode` tinyint(4) DEFAULT 0;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `BatteryInitialTemp` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `BatteryHighestTemp` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `InitialCharge` tinyint(1) DEFAULT NULL;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `Created` datetime DEFAULT NULL;
ALTER TABLE `tblbatterycharge` ADD COLUMN IF NOT EXISTS `Modified` datetime DEFAULT NULL;

-- ---- tblbatterydischarge ----
CREATE TABLE IF NOT EXISTS `tblbatterydischarge` (
  `BatteryDischargeID` int(11) NOT NULL AUTO_INCREMENT,
  `UserID` int(11) NOT NULL,
  `BatteryID` int(11) DEFAULT NULL,
  `CDModuleID` int(11) DEFAULT NULL,
  `MilliOhms` int(11) DEFAULT NULL,
  `Capacity` int(11) DEFAULT NULL,
  `BatteryInitialTemp` int(11) DEFAULT NULL,
  `BatteryHighestTemp` int(11) DEFAULT NULL,
  `DischargeMinutes` int(11) DEFAULT NULL,
  `Created` datetime DEFAULT NULL,
  `Modified` datetime DEFAULT NULL,
  `EnergyChargeWh` float DEFAULT NULL,
  `EnergyDischargeWh` float DEFAULT NULL,
  PRIMARY KEY (`BatteryDischargeID`) USING BTREE,
  KEY `IDX_UserID` (`UserID`) USING BTREE,
  KEY `IDX_CDModuleID` (`CDModuleID`) USING BTREE,
  KEY `IDX_BatteryID` (`BatteryID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=63 DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblbatterydischarge` ADD COLUMN IF NOT EXISTS `BatteryDischargeID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblbatterydischarge` ADD COLUMN IF NOT EXISTS `UserID` int(11) NOT NULL DEFAULT 0;
ALTER TABLE `tblbatterydischarge` ADD COLUMN IF NOT EXISTS `BatteryID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischarge` ADD COLUMN IF NOT EXISTS `CDModuleID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischarge` ADD COLUMN IF NOT EXISTS `MilliOhms` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischarge` ADD COLUMN IF NOT EXISTS `Capacity` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischarge` ADD COLUMN IF NOT EXISTS `BatteryInitialTemp` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischarge` ADD COLUMN IF NOT EXISTS `BatteryHighestTemp` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischarge` ADD COLUMN IF NOT EXISTS `DischargeMinutes` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischarge` ADD COLUMN IF NOT EXISTS `Created` datetime DEFAULT NULL;
ALTER TABLE `tblbatterydischarge` ADD COLUMN IF NOT EXISTS `Modified` datetime DEFAULT NULL;
ALTER TABLE `tblbatterydischarge` ADD COLUMN IF NOT EXISTS `EnergyChargeWh` float DEFAULT NULL;
ALTER TABLE `tblbatterydischarge` ADD COLUMN IF NOT EXISTS `EnergyDischargeWh` float DEFAULT NULL;

-- ---- tblbatterydischargelog ----
CREATE TABLE IF NOT EXISTS `tblbatterydischargelog` (
  `BatteryDischargeLogID` int(11) NOT NULL AUTO_INCREMENT,
  `BatteryID` int(11) DEFAULT NULL,
  `UserID` int(11) DEFAULT NULL,
  `CDModuleID` int(11) DEFAULT NULL,
  `BatteryDischargeID` int(11) DEFAULT NULL,
  `Completed` tinyint(1) DEFAULT 0,
  `CreatedSystemDateTime` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`BatteryDischargeLogID`) USING BTREE,
  KEY `IDX_BatteryID` (`BatteryID`) USING BTREE,
  KEY `IDX_CDModuleID` (`CDModuleID`) USING BTREE,
  KEY `IDX_UserID` (`UserID`) USING BTREE,
  KEY `IDX_BatteryDischargeID` (`BatteryDischargeID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=66 DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblbatterydischargelog` ADD COLUMN IF NOT EXISTS `BatteryDischargeLogID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblbatterydischargelog` ADD COLUMN IF NOT EXISTS `BatteryID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischargelog` ADD COLUMN IF NOT EXISTS `UserID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischargelog` ADD COLUMN IF NOT EXISTS `CDModuleID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischargelog` ADD COLUMN IF NOT EXISTS `BatteryDischargeID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischargelog` ADD COLUMN IF NOT EXISTS `Completed` tinyint(1) DEFAULT 0;
ALTER TABLE `tblbatterydischargelog` ADD COLUMN IF NOT EXISTS `CreatedSystemDateTime` datetime DEFAULT current_timestamp();

-- ---- tblbatterydischargelogdata ----
CREATE TABLE IF NOT EXISTS `tblbatterydischargelogdata` (
  `BatteryDischargeDataLogID` int(11) NOT NULL AUTO_INCREMENT,
  `BatteryDischargeLogID` int(11) DEFAULT NULL,
  `mAh` int(11) DEFAULT NULL,
  `Amps` double DEFAULT NULL,
  `Voltage` double DEFAULT NULL,
  `Temperature` int(11) DEFAULT NULL,
  `Seconds` int(11) DEFAULT NULL,
  PRIMARY KEY (`BatteryDischargeDataLogID`) USING BTREE,
  KEY `IDX_BatteryDischargeLogID` (`BatteryDischargeLogID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=66 DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblbatterydischargelogdata` ADD COLUMN IF NOT EXISTS `BatteryDischargeDataLogID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblbatterydischargelogdata` ADD COLUMN IF NOT EXISTS `BatteryDischargeLogID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischargelogdata` ADD COLUMN IF NOT EXISTS `mAh` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischargelogdata` ADD COLUMN IF NOT EXISTS `Amps` double DEFAULT NULL;
ALTER TABLE `tblbatterydischargelogdata` ADD COLUMN IF NOT EXISTS `Voltage` double DEFAULT NULL;
ALTER TABLE `tblbatterydischargelogdata` ADD COLUMN IF NOT EXISTS `Temperature` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterydischargelogdata` ADD COLUMN IF NOT EXISTS `Seconds` int(11) DEFAULT NULL;


-- ---- tblbatteryfaultcode ----
CREATE TABLE IF NOT EXISTS `tblbatteryfaultcode` (
  `BatteryFaultCodeID` int(11) NOT NULL AUTO_INCREMENT,
  `BatteryFaultType` tinytext DEFAULT NULL,
  `BatteryFaultDescription` text DEFAULT NULL,
  PRIMARY KEY (`BatteryFaultCodeID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblbatteryfaultcode` ADD COLUMN IF NOT EXISTS `BatteryFaultCodeID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblbatteryfaultcode` ADD COLUMN IF NOT EXISTS `BatteryFaultType` tinytext DEFAULT NULL;
ALTER TABLE `tblbatteryfaultcode` ADD COLUMN IF NOT EXISTS `BatteryFaultDescription` text DEFAULT NULL;

-- ---- tblbatterypack ----
CREATE TABLE IF NOT EXISTS `tblbatterypack` (
  `BatteryPackID` int(11) NOT NULL AUTO_INCREMENT,
  `UserID` int(11) NOT NULL,
  `BatteryPackName` tinytext DEFAULT NULL,
  `BatteryPackDescription` tinytext DEFAULT NULL,
  `BatteryPackBarcode` tinytext DEFAULT NULL,
  `BatteryPackSeries` int(11) DEFAULT NULL,
  `BatteryPackParallel` int(11) DEFAULT NULL,
  `BatteryPackCapacity` int(11) DEFAULT NULL,
  `BatteryPackTestedCapacity` int(11) DEFAULT NULL,
  `Created` datetime DEFAULT NULL,
  `Modified` datetime DEFAULT NULL,
  PRIMARY KEY (`BatteryPackID`) USING BTREE,
  KEY `IDX_UserID` (`UserID`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblbatterypack` ADD COLUMN IF NOT EXISTS `BatteryPackID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblbatterypack` ADD COLUMN IF NOT EXISTS `UserID` int(11) NOT NULL DEFAULT 0;
ALTER TABLE `tblbatterypack` ADD COLUMN IF NOT EXISTS `BatteryPackName` tinytext DEFAULT NULL;
ALTER TABLE `tblbatterypack` ADD COLUMN IF NOT EXISTS `BatteryPackDescription` tinytext DEFAULT NULL;
ALTER TABLE `tblbatterypack` ADD COLUMN IF NOT EXISTS `BatteryPackBarcode` tinytext DEFAULT NULL;
ALTER TABLE `tblbatterypack` ADD COLUMN IF NOT EXISTS `BatteryPackSeries` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterypack` ADD COLUMN IF NOT EXISTS `BatteryPackParallel` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterypack` ADD COLUMN IF NOT EXISTS `BatteryPackCapacity` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterypack` ADD COLUMN IF NOT EXISTS `BatteryPackTestedCapacity` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterypack` ADD COLUMN IF NOT EXISTS `Created` datetime DEFAULT NULL;
ALTER TABLE `tblbatterypack` ADD COLUMN IF NOT EXISTS `Modified` datetime DEFAULT NULL;


-- ---- tblbatteryselfdischarge ----
CREATE TABLE IF NOT EXISTS `tblbatteryselfdischarge` (
  `BatterySelfDischargeID` int(11) NOT NULL AUTO_INCREMENT,
  `BatteryID` int(11) DEFAULT NULL,
  `UserID` int(11) DEFAULT NULL,
  `CDModuleID` int(11) DEFAULT NULL,
  `OCVStart` float DEFAULT NULL,
  `OCVEnd` float DEFAULT NULL,
  `DeltaMv` float DEFAULT NULL,
  `MvPerDay` float DEFAULT NULL,
  `RestHours` float DEFAULT NULL,
  `Created` datetime DEFAULT NULL,
  `Modified` datetime DEFAULT NULL,
  PRIMARY KEY (`BatterySelfDischargeID`) USING BTREE,
  KEY `IDX_BatteryID` (`BatteryID`) USING BTREE,
  KEY `IDX_CDModuleID` (`CDModuleID`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
ALTER TABLE `tblbatteryselfdischarge` ADD COLUMN IF NOT EXISTS `BatterySelfDischargeID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblbatteryselfdischarge` ADD COLUMN IF NOT EXISTS `BatteryID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatteryselfdischarge` ADD COLUMN IF NOT EXISTS `UserID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatteryselfdischarge` ADD COLUMN IF NOT EXISTS `CDModuleID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatteryselfdischarge` ADD COLUMN IF NOT EXISTS `OCVStart` float DEFAULT NULL;
ALTER TABLE `tblbatteryselfdischarge` ADD COLUMN IF NOT EXISTS `OCVEnd` float DEFAULT NULL;
ALTER TABLE `tblbatteryselfdischarge` ADD COLUMN IF NOT EXISTS `DeltaMv` float DEFAULT NULL;
ALTER TABLE `tblbatteryselfdischarge` ADD COLUMN IF NOT EXISTS `MvPerDay` float DEFAULT NULL;
ALTER TABLE `tblbatteryselfdischarge` ADD COLUMN IF NOT EXISTS `RestHours` float DEFAULT NULL;
ALTER TABLE `tblbatteryselfdischarge` ADD COLUMN IF NOT EXISTS `Created` datetime DEFAULT NULL;
ALTER TABLE `tblbatteryselfdischarge` ADD COLUMN IF NOT EXISTS `Modified` datetime DEFAULT NULL;

-- ---- tblbatterysubpack ----
CREATE TABLE IF NOT EXISTS `tblbatterysubpack` (
  `BatterySubPackID` int(11) NOT NULL AUTO_INCREMENT,
  `BatteryPackID` int(11) DEFAULT NULL,
  `BatterySubPackNumber` int(11) DEFAULT NULL,
  `BatterySubPackCapacity` int(11) DEFAULT NULL,
  `Created` datetime DEFAULT current_timestamp(),
  `Modified` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`BatterySubPackID`) USING BTREE,
  KEY `IDX_BatteryPackID` (`BatteryPackID`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblbatterysubpack` ADD COLUMN IF NOT EXISTS `BatterySubPackID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblbatterysubpack` ADD COLUMN IF NOT EXISTS `BatteryPackID` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterysubpack` ADD COLUMN IF NOT EXISTS `BatterySubPackNumber` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterysubpack` ADD COLUMN IF NOT EXISTS `BatterySubPackCapacity` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterysubpack` ADD COLUMN IF NOT EXISTS `Created` datetime DEFAULT current_timestamp();
ALTER TABLE `tblbatterysubpack` ADD COLUMN IF NOT EXISTS `Modified` datetime DEFAULT current_timestamp();

-- ---- tblbatterytype ----
CREATE TABLE IF NOT EXISTS `tblbatterytype` (
  `BatteryTypeID` int(11) NOT NULL AUTO_INCREMENT,
  `BatteryType` tinytext DEFAULT NULL,
  `BatteryChemistry` tinytext DEFAULT NULL,
  `BatteryBrand` tinytext DEFAULT NULL,
  `BatteryModel` tinytext DEFAULT NULL,
  `BatteryColour` tinytext DEFAULT NULL,
  `BatteryRingColour` tinytext DEFAULT NULL,
  `BatteryChargingVoltage` decimal(10,2) DEFAULT NULL,
  `BatteryChargingAmps` decimal(10,3) DEFAULT NULL,
  `BatteryMaxChargingAmps` decimal(10,3) DEFAULT NULL,
  `BatteryNominalVoltage` decimal(10,2) DEFAULT NULL,
  `BatteryCutOffVoltage` decimal(10,2) DEFAULT NULL,
  `BatteryDischargeAmps` decimal(10,3) DEFAULT NULL,
  `BatteryMaxDischargeAmps` decimal(10,3) DEFAULT NULL,
  `BatteryRatedCapacity` int(11) DEFAULT NULL,
  `BatteryPhotoFile` text DEFAULT NULL,
  `BatteryTypeApproved` tinyint(1) DEFAULT 1,
  `Created` datetime DEFAULT NULL,
  `Modified` datetime DEFAULT NULL,
  PRIMARY KEY (`BatteryTypeID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=370 DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryTypeID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryType` tinytext DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryChemistry` tinytext DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryBrand` tinytext DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryModel` tinytext DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryColour` tinytext DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryRingColour` tinytext DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryChargingVoltage` decimal(10,2) DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryChargingAmps` decimal(10,3) DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryMaxChargingAmps` decimal(10,3) DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryNominalVoltage` decimal(10,2) DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryCutOffVoltage` decimal(10,2) DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryDischargeAmps` decimal(10,3) DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryMaxDischargeAmps` decimal(10,3) DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryRatedCapacity` int(11) DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryPhotoFile` text DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `BatteryTypeApproved` tinyint(1) DEFAULT 1;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `Created` datetime DEFAULT NULL;
ALTER TABLE `tblbatterytype` ADD COLUMN IF NOT EXISTS `Modified` datetime DEFAULT NULL;


-- ---- tblcdlog ----
CREATE TABLE IF NOT EXISTS `tblcdlog` (
  `CDLogID` int(11) NOT NULL AUTO_INCREMENT,
  `UserID` int(11) DEFAULT NULL,
  `CDModuleID` int(11) DEFAULT NULL,
  `CycleState` int(11) DEFAULT NULL,
  `LogDescription` text DEFAULT NULL,
  `Created` datetime DEFAULT NULL,
  PRIMARY KEY (`CDLogID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=67 DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblcdlog` ADD COLUMN IF NOT EXISTS `CDLogID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblcdlog` ADD COLUMN IF NOT EXISTS `UserID` int(11) DEFAULT NULL;
ALTER TABLE `tblcdlog` ADD COLUMN IF NOT EXISTS `CDModuleID` int(11) DEFAULT NULL;
ALTER TABLE `tblcdlog` ADD COLUMN IF NOT EXISTS `CycleState` int(11) DEFAULT NULL;
ALTER TABLE `tblcdlog` ADD COLUMN IF NOT EXISTS `LogDescription` text DEFAULT NULL;
ALTER TABLE `tblcdlog` ADD COLUMN IF NOT EXISTS `Created` datetime DEFAULT NULL;

-- ---- tblcdmodule ----
CREATE TABLE IF NOT EXISTS `tblcdmodule` (
  `CDModuleID` int(11) NOT NULL AUTO_INCREMENT,
  `UserID` int(11) NOT NULL,
  `CDUnitID` int(11) DEFAULT NULL,
  `CDModuleNumber` tinyint(4) DEFAULT NULL,
  `Created` datetime DEFAULT NULL,
  `Modified` datetime DEFAULT NULL,
  PRIMARY KEY (`CDModuleID`) USING BTREE,
  KEY `IDX_UserID` (`UserID`) USING BTREE,
  KEY `IDX_CDUnitID` (`CDUnitID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblcdmodule` ADD COLUMN IF NOT EXISTS `CDModuleID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblcdmodule` ADD COLUMN IF NOT EXISTS `UserID` int(11) NOT NULL DEFAULT 0;
ALTER TABLE `tblcdmodule` ADD COLUMN IF NOT EXISTS `CDUnitID` int(11) DEFAULT NULL;
ALTER TABLE `tblcdmodule` ADD COLUMN IF NOT EXISTS `CDModuleNumber` tinyint(4) DEFAULT NULL;
ALTER TABLE `tblcdmodule` ADD COLUMN IF NOT EXISTS `Created` datetime DEFAULT NULL;
ALTER TABLE `tblcdmodule` ADD COLUMN IF NOT EXISTS `Modified` datetime DEFAULT NULL;

-- ---- tblcdmoduleview ----
CREATE TABLE IF NOT EXISTS `tblcdmoduleview` (
  `CDModuleViewID` int(11) NOT NULL AUTO_INCREMENT,
  `CDUnitID` int(11) DEFAULT NULL,
  `CDModuleID` int(11) DEFAULT NULL,
  `CycleState` tinyint(4) DEFAULT 0,
  `CycleTime` int(11) DEFAULT NULL,
  `BatteryBarcode` tinytext DEFAULT NULL,
  `MilliOhms` int(11) DEFAULT NULL,
  `Capacity` int(11) DEFAULT NULL,
  `BatteryInitialTemp` double DEFAULT NULL,
  `BatteryHighestTemp` double DEFAULT NULL,
  `BatteryCurrentTemp` double DEFAULT NULL,
  `DischargeAmps` double DEFAULT NULL,
  `BatteryInitialVoltage` double DEFAULT NULL,
  `BatteryCurrentVoltage` double DEFAULT NULL,
  `BatteryFaultCodeID` tinyint(4) DEFAULT NULL,
  `RestartCycle` tinyint(1) DEFAULT 0,
  `LastCommunicationTime` datetime DEFAULT NULL,
  `ResetCycle` tinyint(4) DEFAULT 0,
  `InterruptAction` tinyint(4) DEFAULT 0,
  `PendingAction` tinyint(4) DEFAULT 0,
  `PendingDebugFault` smallint(6) NOT NULL DEFAULT 0,
  `EnergyChargeWh` float DEFAULT NULL,
  `EnergyDischargeWh` float DEFAULT NULL,
  `SelfDischargeStartV` float DEFAULT NULL,
  `SelfDischargeElapsedSec` int(11) DEFAULT NULL,
  PRIMARY KEY (`CDModuleViewID`) USING BTREE,
  KEY `IDX_CDUnitID` (`CDUnitID`) USING BTREE,
  KEY `IDX_CDModuleID` (`CDModuleID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `CDModuleViewID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `CDUnitID` int(11) DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `CDModuleID` int(11) DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `CycleState` tinyint(4) DEFAULT 0;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `CycleTime` int(11) DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `BatteryBarcode` tinytext DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `MilliOhms` int(11) DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `Capacity` int(11) DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `BatteryInitialTemp` double DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `BatteryHighestTemp` double DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `BatteryCurrentTemp` double DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `DischargeAmps` double DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `BatteryInitialVoltage` double DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `BatteryCurrentVoltage` double DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `BatteryFaultCodeID` tinyint(4) DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `RestartCycle` tinyint(1) DEFAULT 0;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `LastCommunicationTime` datetime DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `ResetCycle` tinyint(4) DEFAULT 0;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `InterruptAction` tinyint(4) DEFAULT 0;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `PendingAction` tinyint(4) DEFAULT 0;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `PendingDebugFault` smallint(6) NOT NULL DEFAULT 0;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `EnergyChargeWh` float DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `EnergyDischargeWh` float DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `SelfDischargeStartV` float DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `SelfDischargeElapsedSec` int(11) DEFAULT NULL;

-- ---- tblcdtype ----
CREATE TABLE IF NOT EXISTS `tblcdtype` (
  `CDTypeID` int(11) NOT NULL AUTO_INCREMENT,
  `CDTypeName` tinytext DEFAULT NULL,
  `CDTypeDescription` text DEFAULT NULL,
  `CDTypeNumberModules` tinyint(4) DEFAULT NULL,
  `CDTypeFunction` tinyint(4) DEFAULT NULL,
  `CDTypeAuto` tinyint(1) DEFAULT NULL,
  `CDApproved` tinyint(1) DEFAULT NULL,
  `Created` datetime DEFAULT NULL,
  `Modified` datetime DEFAULT NULL,
  PRIMARY KEY (`CDTypeID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblcdtype` ADD COLUMN IF NOT EXISTS `CDTypeID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblcdtype` ADD COLUMN IF NOT EXISTS `CDTypeName` tinytext DEFAULT NULL;
ALTER TABLE `tblcdtype` ADD COLUMN IF NOT EXISTS `CDTypeDescription` text DEFAULT NULL;
ALTER TABLE `tblcdtype` ADD COLUMN IF NOT EXISTS `CDTypeNumberModules` tinyint(4) DEFAULT NULL;
ALTER TABLE `tblcdtype` ADD COLUMN IF NOT EXISTS `CDTypeFunction` tinyint(4) DEFAULT NULL;
ALTER TABLE `tblcdtype` ADD COLUMN IF NOT EXISTS `CDTypeAuto` tinyint(1) DEFAULT NULL;
ALTER TABLE `tblcdtype` ADD COLUMN IF NOT EXISTS `CDApproved` tinyint(1) DEFAULT NULL;
ALTER TABLE `tblcdtype` ADD COLUMN IF NOT EXISTS `Created` datetime DEFAULT NULL;
ALTER TABLE `tblcdtype` ADD COLUMN IF NOT EXISTS `Modified` datetime DEFAULT NULL;

-- ---- tblcdunit ----
CREATE TABLE IF NOT EXISTS `tblcdunit` (
  `CDUnitID` int(11) NOT NULL AUTO_INCREMENT,
  `UserID` int(11) DEFAULT NULL,
  `CDTypeID` int(11) DEFAULT NULL,
  `UserDescription` mediumtext DEFAULT NULL,
  `AmbientTemperature` double DEFAULT NULL,
  `LastCommunicationTime` datetime DEFAULT NULL,
  `PendingUserHash` varchar(32) DEFAULT NULL,
  `PendingCDUnitID` int(11) DEFAULT NULL,
  `PendingServer` varchar(32) DEFAULT NULL,
  `SettingsApplied` tinyint(1) DEFAULT 1,
  `Decommissioned` tinyint(1) NOT NULL DEFAULT 0,
  `Created` datetime DEFAULT NULL,
  `Modified` datetime DEFAULT NULL,
  `CurrentUserHash` varchar(32) DEFAULT NULL,
  `CurrentCDUnitID` int(11) DEFAULT NULL,
  `CurrentServer` varchar(32) DEFAULT NULL,
  `ResetUnit` tinyint(4) NOT NULL DEFAULT 0,
  `PendingCalibration` tinyint(4) DEFAULT 0,
  `CalibrationReference` decimal(8,3) DEFAULT NULL,
  PRIMARY KEY (`CDUnitID`) USING BTREE,
  KEY `IDX_UserID` (`UserID`) USING BTREE,
  KEY `IDX_CDTypeID` (`CDTypeID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `CDUnitID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `UserID` int(11) DEFAULT NULL;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `CDTypeID` int(11) DEFAULT NULL;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `UserDescription` mediumtext DEFAULT NULL;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `AmbientTemperature` double DEFAULT NULL;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `LastCommunicationTime` datetime DEFAULT NULL;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `PendingUserHash` varchar(32) DEFAULT NULL;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `PendingCDUnitID` int(11) DEFAULT NULL;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `PendingServer` varchar(32) DEFAULT NULL;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `SettingsApplied` tinyint(1) DEFAULT 1;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `Decommissioned` tinyint(1) NOT NULL DEFAULT 0;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `Created` datetime DEFAULT NULL;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `Modified` datetime DEFAULT NULL;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `CurrentUserHash` varchar(32) DEFAULT NULL;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `CurrentCDUnitID` int(11) DEFAULT NULL;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `CurrentServer` varchar(32) DEFAULT NULL;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `ResetUnit` tinyint(4) NOT NULL DEFAULT 0;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `PendingCalibration` tinyint(4) DEFAULT 0;
ALTER TABLE `tblcdunit` ADD COLUMN IF NOT EXISTS `CalibrationReference` decimal(8,3) DEFAULT NULL;

-- ---- tblcolourmap ----
CREATE TABLE IF NOT EXISTS `tblcolourmap` (
  `ColourMapID` int(11) NOT NULL AUTO_INCREMENT,
  `ColourName` text DEFAULT NULL,
  `ColorCode` text DEFAULT NULL,
  PRIMARY KEY (`ColourMapID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=40 DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblcolourmap` ADD COLUMN IF NOT EXISTS `ColourMapID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblcolourmap` ADD COLUMN IF NOT EXISTS `ColourName` text DEFAULT NULL;
ALTER TABLE `tblcolourmap` ADD COLUMN IF NOT EXISTS `ColorCode` text DEFAULT NULL;


-- ---- tblunitcalibration ----
CREATE TABLE IF NOT EXISTS `tblunitcalibration` (
  `CDUnitID` int(11) NOT NULL,
  `Kind` tinyint(4) NOT NULL,
  `Channel` tinyint(4) NOT NULL,
  `Value` decimal(10,6) NOT NULL,
  `CalibratedAt` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`CDUnitID`,`Kind`,`Channel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
ALTER TABLE `tblunitcalibration` ADD COLUMN IF NOT EXISTS `CDUnitID` int(11) NOT NULL DEFAULT 0;
ALTER TABLE `tblunitcalibration` ADD COLUMN IF NOT EXISTS `Kind` tinyint(4) NOT NULL DEFAULT 0;
ALTER TABLE `tblunitcalibration` ADD COLUMN IF NOT EXISTS `Channel` tinyint(4) NOT NULL DEFAULT 0;
ALTER TABLE `tblunitcalibration` ADD COLUMN IF NOT EXISTS `Value` decimal(10,6) NOT NULL DEFAULT 0;
ALTER TABLE `tblunitcalibration` ADD COLUMN IF NOT EXISTS `CalibratedAt` timestamp NULL DEFAULT current_timestamp();

-- ---- tblusers ----
CREATE TABLE IF NOT EXISTS `tblusers` (
  `UserID` int(11) NOT NULL AUTO_INCREMENT,
  `UserFirstName` text DEFAULT NULL,
  `UserLastName` text DEFAULT NULL,
  `UserNickName` text DEFAULT NULL,
  `UserEmailAddress` text DEFAULT NULL,
  `UserPassword` text DEFAULT NULL,
  `UserHash` tinytext DEFAULT NULL,
  `UserAccessLevel` tinyint(4) DEFAULT NULL,
  `UserCountry` text DEFAULT NULL,
  `UserTimeZone` mediumtext DEFAULT NULL,
  `EmailVerified` tinyint(1) DEFAULT 0,
  `RandomHashMD5` mediumtext DEFAULT NULL,
  `LastLoginUTC` datetime DEFAULT NULL,
  `Created` datetime DEFAULT NULL,
  `Modified` datetime DEFAULT NULL,
  PRIMARY KEY (`UserID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `UserID` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `UserFirstName` text DEFAULT NULL;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `UserLastName` text DEFAULT NULL;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `UserNickName` text DEFAULT NULL;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `UserEmailAddress` text DEFAULT NULL;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `UserPassword` text DEFAULT NULL;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `UserHash` tinytext DEFAULT NULL;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `UserAccessLevel` tinyint(4) DEFAULT NULL;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `UserCountry` text DEFAULT NULL;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `UserTimeZone` mediumtext DEFAULT NULL;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `EmailVerified` tinyint(1) DEFAULT 0;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `RandomHashMD5` mediumtext DEFAULT NULL;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `LastLoginUTC` datetime DEFAULT NULL;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `Created` datetime DEFAULT NULL;
ALTER TABLE `tblusers` ADD COLUMN IF NOT EXISTS `Modified` datetime DEFAULT NULL;


-- ---- tblacirlog (manual ACIR readings) ----
-- Was missing from the schema entirely: the table existed only in databases
-- where it had been created by hand, so a fresh volume broke every ACIR path
-- (tile entry, bulk entry, cell report, DCIR/ACIR correlation).
CREATE TABLE IF NOT EXISTS `tblacirlog` (
  `ACIRLogID` int(11) NOT NULL AUTO_INCREMENT,
  `UserID` int(11) DEFAULT NULL,
  `BatteryBarcode` tinytext DEFAULT NULL,
  `ACIR_mOhm` int(11) NOT NULL,
  `MeasuredAt` datetime NOT NULL DEFAULT current_timestamp(),
  `EnteredAt` datetime NOT NULL DEFAULT current_timestamp(),
  `Notes` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`ACIRLogID`) USING BTREE,
  KEY `IDX_UserID` (`UserID`) USING BTREE,
  KEY `IDX_BatteryBarcode` (`BatteryBarcode`(64)) USING BTREE,
  KEY `IDX_MeasuredAt` (`MeasuredAt`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
ALTER TABLE `tblacirlog` ADD COLUMN IF NOT EXISTS `UserID` int(11) DEFAULT NULL;
ALTER TABLE `tblacirlog` ADD COLUMN IF NOT EXISTS `BatteryBarcode` tinytext DEFAULT NULL;
ALTER TABLE `tblacirlog` ADD COLUMN IF NOT EXISTS `ACIR_mOhm` int(11) NOT NULL DEFAULT 0;
ALTER TABLE `tblacirlog` ADD COLUMN IF NOT EXISTS `MeasuredAt` datetime NOT NULL DEFAULT current_timestamp();
ALTER TABLE `tblacirlog` ADD COLUMN IF NOT EXISTS `EnteredAt` datetime NOT NULL DEFAULT current_timestamp();
ALTER TABLE `tblacirlog` ADD COLUMN IF NOT EXISTS `Notes` varchar(255) DEFAULT NULL;

-- ---- tblcdmoduleview: cached most-recent ACIR ----
-- Live charge current for the tile, the charge-side counterpart of
-- DischargeAmps. Fed by the CA field in the CS=2/CS=6 telemetry payload.
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `ChargeAmps` double DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `LastACIR_mOhm` int(11) DEFAULT NULL;
ALTER TABLE `tblcdmoduleview` ADD COLUMN IF NOT EXISTS `LastACIR_MeasuredAt` datetime DEFAULT NULL;

SET FOREIGN_KEY_CHECKS=1;