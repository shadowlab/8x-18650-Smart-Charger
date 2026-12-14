/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19-11.8.6-MariaDB, for debian-linux-gnu (x86_64)
--
-- Host: localhost    Database: battery
-- ------------------------------------------------------
-- Server version	11.8.6-MariaDB-0+deb13u1 from Debian

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*M!100616 SET @OLD_NOTE_VERBOSITY=@@NOTE_VERBOSITY, NOTE_VERBOSITY=0 */;

--
-- Manual ACIR (1 kHz AC internal resistance) readings.
--
-- Entered by hand from a handheld meter -- the rig measures DC pulse resistance
-- (DCIR), a different quantity, so the two are logged separately and compared
-- on dcir_acir_correlation.php. One row per reading, so a cell accumulates
-- history rather than being overwritten; the most recent value is cached on
-- tblcdmoduleview.LastACIR_mOhm for the tiles and the cell report.
--
-- Keyed by barcode rather than BatteryID because readings are typed in against
-- the label on the cell. The insert paths verify the barcode belongs to the
-- user before writing, so this cannot accumulate orphan rows.
--
CREATE TABLE `tblacirlog` (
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

--
-- Table structure for table `tblbattery`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblbattery` (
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
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblbatteryassigned`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblbatteryassigned` (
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
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblbatterycharge`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblbatterycharge` (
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
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblbatterydischarge`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblbatterydischarge` (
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
  PRIMARY KEY (`BatteryDischargeID`) USING BTREE,
  KEY `IDX_UserID` (`UserID`) USING BTREE,
  KEY `IDX_CDModuleID` (`CDModuleID`) USING BTREE,
  KEY `IDX_BatteryID` (`BatteryID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblbatterydischargelog`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblbatterydischargelog` (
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
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblbatterydischargelogdata`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblbatterydischargelogdata` (
  `BatteryDischargeDataLogID` int(11) NOT NULL AUTO_INCREMENT,
  `BatteryDischargeLogID` int(11) DEFAULT NULL,
  `mAh` int(11) DEFAULT NULL,
  `Amps` double DEFAULT NULL,
  `Voltage` double DEFAULT NULL,
  `Temperature` int(11) DEFAULT NULL,
  `Seconds` int(11) DEFAULT NULL,
  PRIMARY KEY (`BatteryDischargeDataLogID`) USING BTREE,
  KEY `IDX_BatteryDischargeLogID` (`BatteryDischargeLogID`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblbatteryfaultcode`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblbatteryfaultcode` (
  `BatteryFaultCodeID` int(11) NOT NULL AUTO_INCREMENT,
  `BatteryFaultType` tinytext DEFAULT NULL,
  `BatteryFaultDescription` text DEFAULT NULL,
  PRIMARY KEY (`BatteryFaultCodeID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblbatterypack`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblbatterypack` (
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
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblbatteryselfdischarge`
--
-- One row per completed self-discharge test: the open-circuit voltage before and
-- after the rest, the drop, the normalised mV/day figure the PASS/FAIL threshold
-- is applied to, and how long the cell actually sat. Written by the CS=9 branch
-- of update_unit_data.php when the device reports SF=1.

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblbatteryselfdischarge` (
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
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblbatterysubpack`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblbatterysubpack` (
  `BatterySubPackID` int(11) NOT NULL AUTO_INCREMENT,
  `BatteryPackID` int(11) DEFAULT NULL,
  `BatterySubPackNumber` int(11) DEFAULT NULL,
  `BatterySubPackCapacity` int(11) DEFAULT NULL,
  `Created` datetime DEFAULT current_timestamp(),
  `Modified` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`BatterySubPackID`) USING BTREE,
  KEY `IDX_BatteryPackID` (`BatteryPackID`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblbatterytype`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblbatterytype` (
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
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblcdlog`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblcdlog` (
  `CDLogID` int(11) NOT NULL AUTO_INCREMENT,
  `UserID` int(11) DEFAULT NULL,
  `CDModuleID` int(11) DEFAULT NULL,
  `CycleState` int(11) DEFAULT NULL,
  `LogDescription` text DEFAULT NULL,
  `Created` datetime DEFAULT NULL,
  PRIMARY KEY (`CDLogID`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblcdmodule`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblcdmodule` (
  `CDModuleID` int(11) NOT NULL AUTO_INCREMENT,
  `UserID` int(11) NOT NULL,
  `CDUnitID` int(11) DEFAULT NULL,
  `CDModuleNumber` tinyint(4) DEFAULT NULL,
  `Created` datetime DEFAULT NULL,
  `Modified` datetime DEFAULT NULL,
  PRIMARY KEY (`CDModuleID`) USING BTREE,
  KEY `IDX_UserID` (`UserID`) USING BTREE,
  KEY `IDX_CDUnitID` (`CDUnitID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblcdmoduleview`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;

CREATE TABLE `tblcdmoduleview` (
  `CDModuleViewID` int(11) NOT NULL AUTO_INCREMENT,
  `CDUnitID` int(11) DEFAULT NULL,
  `CDModuleID` int(11) DEFAULT NULL,
  `CycleState` tinyint(4) DEFAULT 0,
  `CycleTime` int(11) DEFAULT NULL,
  `BatteryBarcode` tinytext DEFAULT NULL,
  `MilliOhms` int(11) DEFAULT NULL,
  `LastACIR_mOhm` int(11) DEFAULT NULL,
  `LastACIR_MeasuredAt` datetime DEFAULT NULL,
  `Capacity` int(11) DEFAULT NULL,
  `BatteryInitialTemp` double DEFAULT NULL,
  `BatteryHighestTemp` double DEFAULT NULL,
  `BatteryCurrentTemp` double DEFAULT NULL,
  `DischargeAmps` double DEFAULT NULL,
  `ChargeAmps` double DEFAULT NULL,

  `BatteryInitialVoltage` double DEFAULT NULL,
  `BatteryCurrentVoltage` double DEFAULT NULL,
  `BatteryFaultCodeID` tinyint(4) DEFAULT NULL,
  `RestartCycle` tinyint(1) DEFAULT 0,
  `LastCommunicationTime` datetime DEFAULT NULL,
  PRIMARY KEY (`CDModuleViewID`) USING BTREE,
  KEY `IDX_CDUnitID` (`CDUnitID`) USING BTREE,
  KEY `IDX_CDModuleID` (`CDModuleID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblcdtype`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblcdtype` (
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
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblcdunit`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblcdunit` (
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
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblcolourmap`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblcolourmap` (
  `ColourMapID` int(11) NOT NULL AUTO_INCREMENT,
  `ColourName` text DEFAULT NULL,
  `ColorCode` text DEFAULT NULL,
  PRIMARY KEY (`ColourMapID`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=38 DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblunitcalibration`
--
-- Per-unit calibration constants, keyed (CDUnitID, Kind, Channel) so each value
-- is upserted in place rather than accumulating history.
--   Kind 1 current zero offset (mA)      Channel 0-7 = bays
--   Kind 2 current gain                  Channel 0-7
--   Kind 3 temperature offset (C)        Channel 0-7 bays, 8 = ambient
--   Kind 4 holder contact (mOhm)         Channel 0-7
--   Kind 6 charge PROG offset/gain       Channel 0-7
-- These mirror what the firmware holds in NVS; the device posts them after a
-- calibration so the dashboard can display them. The FIRMWARE copy is
-- authoritative -- this table is a readable record, not the source of truth.

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblunitcalibration` (
  `CDUnitID` int(11) NOT NULL,
  `Kind` tinyint(4) NOT NULL,
  `Channel` tinyint(4) NOT NULL,
  `Value` decimal(10,6) NOT NULL,
  `CalibratedAt` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`CDUnitID`,`Kind`,`Channel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tblusers`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tblusers` (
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
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;

-- Dump completed on 2026-05-07 16:16:58
