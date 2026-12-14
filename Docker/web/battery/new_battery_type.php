<?php
session_start();
include "./includes/session_user.php";
?>

<!doctype html>
<html lang="en">

<head>
    <title>New Battery Type</title>
    <?php include_once("./includes/header.php"); ?>

    <link rel="stylesheet" href="assets/vendor/dropify/css/dropify.min.css">
</head>

<body>
    <!-- WRAPPER -->
    <div id="wrapper">
        <?php include_once("./includes/navbar.php"); ?>
        <?php include_once("./includes/left_sidebar.php"); ?>
        <!-- MAIN -->
        <div class="main">
            <!-- MAIN CONTENT -->
            <div class="content-heading clearfix">
                <div class="heading-left">
                    <h1 class="page-title">New Battery Type</h1>
                </div>
            </div>
            <div class="container-fluid">
                <!-- Stats -->
                <div class="row">
                    <div class="col-md-6">
                        <div class="panel align-items-center justify-content-center">
                            <div class="panel-heading">
                                <h3 class="panel-title" id="panel-title">All inputs with * are required</h3>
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
                                <div id="inputForm">
                                    <div class="form-horizontal label-left">
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryType" style="color: #555;"><i class="fas fa-battery-full"></i> Battery Type*</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryType" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Type">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryChemistry" style="color: #555;"><i class="fas fa-atom"></i> Battery Chemistry*</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryChemistry" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Chemistry">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryBrand" style="color: #555;"><i class="fas fa-copyright"></i> Battery Brand*</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryBrand" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Brand">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryModel" style="color: #555;"><i class="fas fa-sort-alpha-up"></i> Battery Model*</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryModel" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Model">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryColour" style="color: #555;"><i class="fas fa-palette"></i> Battery Colour*</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryColour" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Colour">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryRingColour" style="color: #555;"><i class="far fa-dot-circle"></i> Battery Ring Colour*</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryRingColour" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Ring Colour. Select None for Li-Polymer.">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryRatedCapacity" style="color: #555;"><i class="fas fa-battery-quarter"></i> Battery Rated Capacity*</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryRatedCapacity" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Rated Capacity">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryNominalVoltage" style="color: #555;"><i class="fas fa-bolt"></i> Battery Nominal Voltage*</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryNominalVoltage" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Nominal Voltage">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryChargingVoltage" style="color: #555;"><i class="fas fa-bolt"></i> Battery Charging Voltage</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryChargingVoltage" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Charging Voltage">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryChargingAmps" style="color: #555;"><i class="fab fa-amilia"></i> Battery Charging Amps</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryChargingAmps" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Charging Amps">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryMaxChargingAmps" style="color: #555;"><i class="fab fa-amilia"></i> Battery Max Charging Amps</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryMaxChargingAmps" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Max Charging Amps">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryCutOffVoltage" style="color: #555;"><i class="fas fa-bolt"></i> Battery Cut Off Voltage</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryCutOffVoltage" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Cut Off Voltage">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryDischargeAmps" style="color: #555;"><i class="fab fa-amilia"></i> Battery Discharge Amps</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryDischargeAmps" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Discharge Amps">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryMaxDischargeAmps" style="color: #555;"><i class="fab fa-amilia"></i> Battery Max Discharge Amps</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryMaxDischargeAmps" class="form-control" autocomplete="off" placeholder="Select or Enter the Battery Max Discharge Amps">
                                            </div>
                                        </div>
                                        Battery Photo File should be max resolution of 1000px x 1000px and in .jpg format
                                        <input type="file" class="dropify" id="fileBatteryPhoto" data-allowed-file-extensions="jpg" data-max-file-size="3M" data-max-width="1000" data-max-height="1000" accept=".jpg">
                                        <br>
                                        <div class="input-group text-center">
                                            <span class="input-group-btn">
                                                <button class="btn btn-primary" id="btnAddNewBatteryType" type="button">Add New Battery Type</button>
                                            </span>
                                        </div>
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
        <script src="assets/vendor/dropify/js/dropify.min.js"></script>
        <script src="includes/menu.js"></script>
        <script src="js/new_battery_type.js"></script>
</body>

</html>