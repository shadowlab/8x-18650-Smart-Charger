<?php
session_start();
include "includes/session_user.php";
?>

<!doctype html>
<html lang="en">

<head>
    <title>Edit / View Battery Charge</title>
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
                    <h1 class="page-title">Edit / View Battery Charge</h1>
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
                                    <div class="input-group" id="MultipleCharge">
                                        <span class="input-group-addon"><i class="fas fa-battery-full"></i> Records</span>
                                        <select class="form-control" id="lstMultipleCharge"></select>
                                    </div>
                                    <br>
                                    <div class="form-horizontal label-left">
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryBarcode" style="color: #555;"><i class="fas fa-barcode"></i> Battery Barcode</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryBarcode" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>

                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtCharger" style="color: #555;"><i class="fas fa-charging-station"></i> Charger</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtCharger" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryInitialVoltage" style="color: #555;"><i class="fab fa-vuejs"></i> Battery Initial Voltage</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryInitialVoltage" class="form-control" autocomplete="off" style="color: #555;">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryFinalVoltage" style="color: #555;"><i class="fab fa-vuejs"></i> Battery Final Voltage</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryFinalVoltage" class="form-control" autocomplete="off" style="color: #555;">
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
                                            <label class="col-md-4 control-label" for="txtChargeMinutes" style="color: #555;"><i class="far fa-clock"></i> Charge Minutes</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtChargeMinutes" class="form-control" autocomplete="off" style="color: #555;">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtCreated" style="color: #555;"><i class="far fa-calendar-alt"></i> Record Created</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtCreated" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <button type="button" id="btnSave" class="btn btn-primary btn-lg btn-block">Save</button>
                                            </div>
                                            <div class="col-md-6">
                                                <button type="button" id="btnDelete" class="btn btn-primary btn-lg btn-block">Delete</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div id="battery" class="panel align-items-center justify-content-center text-center">
                            <div class="panel-heading">
                                <h3 class="panel-title" id="batteryPanelTitle"></h3>
                            </div>
                            <br>
                            <img class="img-thumbnail" id="imgBatteryPhotoFile" src="./battery_type_photo/blank.jpg" alt="blank">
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
        <script src="js/edit_charge.js"></script>
</body>

</html>