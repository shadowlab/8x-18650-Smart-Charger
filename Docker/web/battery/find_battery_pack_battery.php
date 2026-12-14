<?php
session_start();
include "includes/session_user.php";
?>
<!doctype html>
<html lang="en">

<head>
    <title>Find Batteries in a Battery Pack</title>
    <link rel="stylesheet" href="assets/vendor/nouislider/css/nouislider.min.css">
    <?php //include('includes/header_table.php'); 
    ?>
    <?php include("includes/header.php"); ?>
</head>

<body>
    <!-- WRAPPER -->
    <div id="wrapper">
        <?php include("includes/navbar.php"); ?>
        <?php include("includes/left_sidebar.php"); ?>
        <!-- MAIN -->
        <div class="main">
            <!-- MAIN CONTENT -->
            <div class="content-heading clearfix">
                <div class="heading-left">
                    <h1 class="page-title">Find Batteries in a Battery Pack</h1>
                </div>
            </div>
            <div class="container-fluid">
                <div class="row">
                    <div class="col-md-8">
                        <div class="panel align-items-center justify-content-center">
                            <div class="panel-heading">
                                <h3 class="panel-title" id="panel-title">Battery Pack Details</h3>
                            </div>
                            <div class="panel-body">
                                <div class="alert alert-info" id="divInfo" role="alert" style="display: none;">
                                    <i class="fa fa-info-circle"></i>
                                    <span id="spanInfo"></span>
                                </div>
                                <div class="alert alert-warning" id="divWarning" role="alert" style="display: none;">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <span id="spanWarning"></span>
                                </div>
                                <div class="input-group">
                                    <span class="input-group-addon"><i class="fas fa-search"></i></span>
                                    <input class="form-control" id="txtSearchBatteryPack" type="text" placeholder="Battery Pack - Click Search to get all Battery Packs">
                                    <span class="input-group-btn">
                                        <button class="btn btn-primary" id="btnSearch" type="button">Search</button>
                                    </span>
                                </div>
                                <div id="inputForm" style="display: none;">
                                    <br>
                                    <div class="form-horizontal label-left">
                                        <div class="input-group">
                                            <span class="input-group-addon"><i class="fas fa-cube"></i> Battery Packs</span>
                                            <select class="form-control" id="lstBatteryPackList"></select>
                                        </div>
                                        <br>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryPackBarcode" style="color: #555;"><i class="fas fa-barcode"></i> Pack Barcode</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryPackBarcode" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryPackName" style="color: #555;"><i class="fas fa-box"></i> Pack Name</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryPackName" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryPackDescription" style="color: #555;"><i class="fas fa-keyboard"></i> Pack Description</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryPackDescription" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryPackSeries" style="color: #555;"><i class="fas fa-list-ol"></i> Pack Series</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryPackSeries" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryPackParallel" style="color: #555;"><i class="fas fa-grip-lines-vertical"></i> Pack Parallel</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryPackParallel" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryPackCapacity" style="color: #555;"><i class="fas fa-battery-quarter"></i> Pack Capacity</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryPackCapacity" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryPackTestedCapacity" style="color: #555;"><i class="fas fa-battery-three-quarters"></i> Pack Tested Capacity</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryPackTestedCapacity" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryCreated" style="color: #555;"><i class="far fa-calendar-alt"></i> Record Created</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryCreated" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>


                <div class="row">
                    <div class="col-md-8">
                        <div class="panel" id="findBatteryInPack" style="display: none;">
                            <div class="panel-heading">
                                <h3 class="panel-title">Find Battery in Pack</h3>
                            </div>
                            <div class="row">
                                <div class="panel-body">
                                    <div class="alert alert-info" id="divInfoBatterySearch" role="alert" style="display: none;">
                                        <i class="fa fa-info-circle"></i>
                                        <span id="spanInfoBatterySearch"></span>
                                    </div>
                                    <div class="alert alert-warning" id="divWarningBatterySearch" role="alert" style="display: none;">
                                        <i class="fas fa-exclamation-triangle"></i>
                                        <span id="spanWarningBatterySearch"></span>
                                    </div>
                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="fas fa-cube"></i> Battery Group Select</span>
                                        <select class="form-control" id="lstBatteryGroupList"></select>
                                    </div>
                                    <br>
                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="fas fa-barcode"></i></span>
                                        <input class="form-control" id="txtSearchBatteryBarcode" type="text" placeholder="Battery Barcode">
                                        <span class="input-group-btn">
                                            <button class="btn btn-primary" id="btnFindBattery" type="button">Search</button>
                                        </span>
                                    </div>
                                    <br>
                                    <div class="col text-center">
                                        <span class="input-group-btn">
                                            <button class="btn btn-primary" id="btnSelectAllBatteriesFound" type="button">Select All</button>
                                        </span>
                                        <span class="input-group-btn">
                                            <button class="btn btn-primary" id="btnUnSelectAllBatteriesFound" type="button">Un-Select All</button>
                                        </span>
                                        <span class="input-group-btn">
                                            <button class="btn btn-primary" id="btnSaveBatteriesFound" type="button">Save Batteries Found</button>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>


                <div class="row">
                    <div class="col-md-8">
                        <div class="panel" id="batteryPack" style="display: none;">
                            <div class="panel-heading">
                                <h3 class="panel-title">Battery Pack</h3>
                            </div>
                            <div class="row">
                                <div class="panel-body" id="batteryPackBody"></div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
        <!-- END MAIN CONTENT -->
    </div>
    <!-- END MAIN -->
    <div class="clearfix"></div>
    <!-- END WRAPPER -->
    <!-- <script src="assets/vendor/nouislider/js/nouislider.min.js"></script> -->
    <!-- <script src="assets/vendor/wnumb/wNumb.js"></script> -->
    <?php //include('includes/js_include_table.php'); 
    ?>
    <?php include("includes/js_include.php"); ?>
    <script src="includes/menu.js"></script>
    <script src="js/find_battery_pack_battery.js"></script>
</body>

</html>