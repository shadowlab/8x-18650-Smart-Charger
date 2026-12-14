<?php
session_start();
include "includes/session_user.php";
?>

<!doctype html>
<html lang="en">

<head>
    <title>View Battery</title>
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
                    <h1 class="page-title">View Battery</h1>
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
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryBarcode" style="color: #555;"><i class="fas fa-barcode"></i> Battery Barcode</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryBarcode" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryFaultType" style="color: #555;"><i class="fas fa-exclamation-triangle"></i> Battery Faulty</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryFaultType" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtCapacity" style="color: #555;"><i class="fas fa-battery-three-quarters"></i> Battery Capacity</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtCapacity" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtMilliOhms" style="color: #555;"><i class="fas fa-grip-lines-vertical"></i> Battery Milli Ohms</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtMilliOhms" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryType" style="color: #555;"><i class="fas fa-battery-full"></i> Battery Type</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryType" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryBrand" style="color: #555;"><i class="fas fa-copyright"></i> Battery Brand</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryBrand" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryModel" style="color: #555;"><i class="fas fa-bars"></i> Battery Model</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryModel" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryColour" style="color: #555;"><i class="fas fa-palette"></i> Battery Colour</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryColour" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryRingColour" style="color: #555;"><i class="fas fa-dot-circle"></i> Battery Ring Colour</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryRingColour" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryRatedCapacity" style="color: #555;"><i class="fas fa-battery-quarter"></i> Battery Rated Capacity</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryRatedCapacity" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryCutOffVoltage" style="color: #555;"><i class="fas fa-bolt"></i> Battery Cutoff Voltage</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtBatteryCutOffVoltage" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryPackID" style="color: #555;"><i class="fas fa-id-card"></i> Battery Pack ID</label>
                                            <div class="col-md-8">
                                                <div class="input-group">
                                                    <input type="text" id="txtBatteryPackID" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                                    <span class="input-group-btn">
                                                        <button class="btn btn-default" id="btnViewPack" type="button">View Pack</button>
                                                    </span>
                                                </div>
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
        <script src="js/view_battery.js"></script>
</body>

</html>