<?php
session_start();
include "includes/session_user.php";
?>

<!doctype html>
<html lang="en">

<head>
    <title>Battery Discharge Graph</title>
    <?php include('includes/header.php'); ?>
</head>

<body>
    <!-- WRAPPER -->
    <div id="wrapper">
        <?php include('includes/navbar.php'); ?>
        <?php include('includes/left_sidebar.php'); ?>

        <!-- MAIN -->
        <div class="main">
            <!-- MAIN CONTENT -->
            <div class="content-heading clearfix">
                <div class="heading-left">
                    <h1 class="page-title">Battery Discharge Graph</h1>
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
                                    <div class="input-group" id="MultipleDischarge">
                                        <span class="input-group-addon"><i class="fas fa-battery-full"></i> Records</span>
                                        <select class="form-control" id="lstMultipleDischarge"></select>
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
                                            <label class="col-md-4 control-label" for="txtDischarger" style="color: #555;"><i class="fas fa-charging-station"></i> Discharger</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtDischarger" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtMilliOhms" style="color: #555;"><i class="fas fa-grip-lines-vertical"></i> Battery Milli Ohms</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtMilliOhms" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtCapacity" style="color: #555;"><i class="fas fa-battery-three-quarters"></i> Battery Capacity</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtCapacity" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryInitialTemp" style="color: #555;"><i class="fas fa-thermometer-quarter"></i> Battery Initial Temp</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryInitialTemp" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtBatteryHighestTemp" style="color: #555;"><i class="fas fa-temperature-high"></i> Battery Highest Temp</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtBatteryHighestTemp" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtDischargeMinutes" style="color: #555;"><i class="far fa-clock"></i> Discharge Minutes</label>
                                            <div class="col-md-8">
                                                <input type="number" id="txtDischargeMinutes" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="col-md-4 control-label" for="txtCreated" style="color: #555;"><i class="far fa-calendar-alt"></i> Record Created</label>
                                            <div class="col-md-8">
                                                <input type="text" id="txtCreated" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                        </div>
                                        <!-- <div class="row">
                                            <div class="col-md-6">
                                                <button type="button" id="btnSave" class="btn btn-primary btn-lg btn-block">Save</button>
                                            </div>
                                            <div class="col-md-6">
                                                <button type="button" id="btnDelete" class="btn btn-primary btn-lg btn-block">Delete</button>
                                            </div>
                                        </div> -->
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


                <div class="row" id="chart" style="display: none;">
                    <!-- style="display: none;" -->
                    <div class="col-md-12">
                        <div class="panel align-items-center justify-content-center">
                            <div class="panel-heading">
                                <h3 class="panel-title" id="panel-title"></h3>
                            </div>
                            <div class="panel-body">
                                <iframe class="chartjs-hidden-iframe" tabindex="-1" style="display: block; overflow: hidden; border: 0px; margin: 0px; top: 0px; left: 0px; bottom: 0px; right: 0px; height: 100%; width: 100%; position: absolute; pointer-events: none; z-index: -1;"></iframe>
                                <canvas id="line-chart" height="375" width="750" style="display: block; width: 750px; height: 375px;"></canvas>
                                <!-- <form class="margin-top-30"></form> -->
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
        <?php include('includes/js_include.php'); ?>
        <script src="assets/vendor/chart-js/Chart.min.js"></script>
        <script src="includes/menu.js"></script>
        <script src="js/view_discharge_log.js"></script>
</body>

</html>