<?php
session_start();
include "includes/session_user.php";
?>
<!doctype html>
<html lang="en">

<head>
    <title>Add New Battery Pack</title>
    <link rel="stylesheet" href="assets/vendor/nouislider/css/nouislider.min.css">
    <?php include('includes/header_table.php'); ?>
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
                    <h1 class="page-title">Add New Battery Pack</h1>
                </div>
            </div>
            <div class="container-fluid">
                <!-- Stats -->
                <div class="row">
                    <div class="col-md-4">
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

                                <div class="form-horizontal label-left">
                                    <div class="form-group">
                                        <label class="col-md-7 control-label" for="txtBatteriesAvaliableCount" style="color: #555;"><i class="fas fa-sort-numeric-down"></i> Total Batteries free, not faulty and capacity tested</label>
                                        <div class="col-md-5">
                                            <input type="text" id="txtBatteriesAvaliableCount" class="form-control" autocomplete="off" readonly>
                                        </div>
                                    </div>
                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="fas fa-battery-full"></i> Battery Type</span>
                                        <select class="form-control" id="lstBatteryType"></select>
                                    </div>
                                    <br>


                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="fas fa-search"></i> Filter Search</span>
                                        <select class="form-control" id="lstFilterSearch">
                                            <option value="BatteryType">All</option>
                                            <option value="BatteryBrand">Brand</option>
                                            <option value="BatteryModel">Model</option>
                                            <option value="BatteryColour">Colour</option>
                                        </select>
                                    </div>
                                    <br>

                                    <div class="input-group" id="divBatteryBrand" style="display: none;">
                                        <span class="input-group-addon"><i class="fas fa-copyright"></i> Battery Brand</span>
                                        <select class="form-control" id="lstBatteryBrand"></select>
                                    </div>

                                    <div class="input-group" id="divBatteryModel" style="display: none;">
                                        <span class="input-group-addon"><i class="fas fa-battery-empty"></i> Battery Model</span>
                                        <select class="form-control" id="lstBatteryModel"></select>
                                    </div>

                                    <div class="input-group" id="divBatteryColour" style="display: none;">
                                        <span class="input-group-addon"><i class="fas fa-palette"></i> Battery Colour</span>
                                        <select class="form-control" id="lstBatteryColour"></select>
                                    </div>
                                    <br>
                                    <hr class="hr-primary">
                                    <br>
                                    <div class="form-group">
                                        <label class="col-md-3 control-label" for="txtMinCapacity" style="color: #555;"><i class="fas fa-battery-quarter"></i> MIN Capacity mAh</label>
                                        <div class="col-md-3">
                                            <input type="number" id="txtMinCapacity" class="form-control" autocomplete="off" min="1">
                                        </div>
                                        <label class="col-md-3 control-label" for="txtMaxCapacity" style="color: #555;"><i class="fas fa-battery-three-quarters"></i> MAX Capacity mAh</label>
                                        <div class="col-md-3">
                                            <input type="number" id="txtMaxCapacity" class="form-control" autocomplete="off" min="1">
                                        </div>
                                    </div>
                                    <br>
                                    <div class="form-group">
                                        <div class="col-md-12">
                                            <div id="nouislider4"></div>
                                            <br>
                                            <span>Set the minimum Battery Health percentage</span>
                                            <input id="txtBatteryHealth">
                                        </div>
                                    </div>
                                    <br>
                                    <hr class="hr-primary">
                                    <br>
                                    <div class="form-group">
                                        <label class="col-md-3 control-label" for="txtPackSeries" style="color: #555;"><i class="fas fa-list-ol"></i> Pack Series</label>
                                        <div class="col-md-3">
                                            <input type="number" id="txtPackSeries" class="form-control" autocomplete="off" value="1" min="1">
                                        </div>
                                        <label class="col-md-3 control-label" for="txtPackParallel" style="color: #555;"><i class="fas fa-grip-lines-vertical"></i> Pack Parallel</label>
                                        <div class="col-md-3">
                                            <input type="number" id="txtPackParallel" class="form-control" autocomplete="off" value="1" min="1">
                                        </div>

                                    </div>
                                    <div class="form-group">
                                        <label class="col-md-3 control-label" for="txtTotalRequired" style="color: #555;"><i class="fas fa-equals"></i> Total Required</label>
                                        <div class="col-md-3">
                                            <input type="number" id="txtTotalRequired" class="form-control" autocomplete="off" readonly>
                                        </div>
                                        <label class="col-md-3 control-label" for="txtTotalRemaining" style="color: #555;"><i class="fas fa-greater-than-equal"></i> Total Remaining</label>
                                        <div class="col-md-3">
                                            <input type="number" id="txtTotalRemaining" class="form-control" autocomplete="off" readonly>
                                        </div>
                                    </div>
                                    <button type="button" id="btnBuildPack" class="btn btn-primary btn-lg btn-block">Build Pack</button>
                                    <button type="button" id="btnBuildEmptyPack" class="btn btn-primary btn-lg btn-block">Build Empty Pack</button>
                                    <button type="button" id="btnSavePack" class="btn btn-primary btn-lg btn-block" style="display: none;">Save Pack</button>
                                    <br>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-8">
                        <div class="panel" id="batteryTable" style="display: none;">
                            <div class="panel-heading">
                                <h3 class="panel-title pull-left">Batteries free, not faulty and capacity tested</h3>
                                <button class="btn btn-primary btn-sm pull-right" id="btnExportToCSV" type="button">Export Battery List to CSV</button>
                                <div class="clearfix"></div>
                            </div>
                            <div class="panel-body" id="MainTable">
                            </div>
                        </div>
                    </div>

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
    <script src="assets/vendor/nouislider/js/nouislider.min.js"></script>
    <script src="assets/vendor/wnumb/wNumb.js"></script>
    <?php include('includes/js_include_table.php'); ?>
    <script src="includes/menu.js"></script>
    <script src="js/new_battery_pack.js"></script>
</body>

</html>