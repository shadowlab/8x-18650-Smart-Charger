<?php
session_start();
include "includes/session_user.php";
?>

<!doctype html>
<html lang="en">

<head>
    <title>New Discharge</title>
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
                    <h1 class="page-title">New Discharge</h1>
                </div>
            </div>
            <div class="container-fluid">
                <!-- Stats -->
                <div class="row">
                    <div class="col-md-6">
                        <div class="panel align-items-center justify-content-center">
                            <div class="panel-heading">
                                <h3 class="panel-title" id="panel-title"></h3>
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
                                    <span class="input-group-addon"><i class="fas fa-barcode"></i></span>
                                    <input class="form-control" id="txtSearchBatteryBarcode" type="text" placeholder="Battery Barcode">
                                    <span class="input-group-btn">
                                        <button class="btn btn-primary" id="btnSearch" type="button">Search</button>
                                    </span>
                                </div>
                                <div id="inputForm" style="display: none;">
                                    <br>
                                    <div class="form-horizontal label-left">
                                        <br>
                                        <div class="input-group">
                                            <span class="input-group-addon"><i class="fas fa-charging-station"></i> Discharger</span>
                                            <select class="form-control" id="lstDischarger"></select>
                                        </div>
                                        <div class="form-group">
                                            <br>
                                            <label class="col-md-4 control-label" for="txtCapacity" style="color: #555;"><i class="fas fa-battery-three-quarters"></i> Battery Capacity</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtCapacity" class="form-control" autocomplete="off" style="color: #555;">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtMilliOhms" style="color: #555;"><i class="fas fa-grip-lines-vertical"></i> Battery Milli Ohms</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtMilliOhms" class="form-control" autocomplete="off" style="color: #555;">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryInitialTemp" style="color: #555;"><i class="fas fa-thermometer-quarter"></i> Battery Initial Temp</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryInitialTemp" class="form-control" autocomplete="off" style="color: #555;">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryHighestTemp" style="color: #555;"><i class="fas fa-temperature-high"></i> Battery Highest Temp</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryHighestTemp" class="form-control" autocomplete="off" style="color: #555;">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtDischargeMinutes" style="color: #555;"><i class="far fa-clock"></i> Discharge Minutes</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtDischargeMinutes" class="form-control" autocomplete="off" style="color: #555;">
                                            </div>
                                        </div>
                                        <button type="button" id="btnAddDischarge" class="btn btn-primary btn-lg btn-block">Add Discharge</button>
                                    </div>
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
        <?php include("includes/js_include.php"); ?>
        <script src="includes/menu.js"></script>
        <script src="js/new_discharge.js"></script>
</body>

</html>