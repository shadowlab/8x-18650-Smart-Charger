<?php
session_start();
include "includes/session_user.php";
?>

<!doctype html>
<html lang="en">

<head>
    <title>Edit Battery</title>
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
                    <h1 class="page-title">Edit Battery</h1>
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
                                <div class="input-group" id="divSearchBatteryBarcode" >
                                    <span class="input-group-addon"><i class="fas fa-barcode"></i></span>
                                    <input class="form-control" id="txtSearchBatteryBarcode" type="text" placeholder="Battery Barcode">
                                    <span class="input-group-btn">
                                        <button class="btn btn-primary" id="btnSearch" type="button">Search</button>
                                    </span>
                                </div>
                                <div class="input-group" id="divFaultyBattery" style="display: none;">
                                    <span class="input-group-addon"><i class="fas fa-battery-full"></i></span>
                                    <input class="form-control" id="txtListBatteryFaulty" type="text" placeholder="Search here...">
                                    <span class="input-group-btn">
                                        <button class="btn btn-primary" id="btnEditBatteryNoBarcode" type="button">Edit</button>
                                    </span>
                                </div>
                                <br>
                                <div class="input-group text-center">
                                    <span class="input-group-btn">
                                        <button class="btn btn-primary" id="btnViewAllNoBarcode" type="button">View all batteries with no Barcodes</button>
                                    </span>
                                </div>
                                <div id="inputForm" style="display: none;">
                                    <br>
                                    <div class="form-horizontal label-left">
                                        <br>
                                        <div class="form-group" id="ChangeBarcode">
                                            <label class="col-md-3 control-label" for="txtBatteryBarcode" style="color: #555;"><i class="fas fa-barcode"></i> Battery Barcode</label>
                                            <div class="col-md-5">
                                                <input type="text" id="txtBatteryBarcode" class="form-control" autocomplete="off" style="color: #555;">
                                            </div>
                                            <div class="col-md-2">
                                                <span class="input-group-btn">
                                                    <button class="btn btn-primary" id="btnChangeBarcode" type="button">Change Barcode</button>
                                                </span>
                                            </div>
                                        </div>

                                        <div class="form-group">
                                            <label class="col-md-3 control-label" for="txtBatteryType" style="color: #555;"><i class="fas fa-battery-full"></i> Battery Type</label>
                                            <div class="col-md-5">
                                                <input type="text" id="txtBatteryType" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                            <div class="col-md-2">
                                                <span class="input-group-btn">
                                                    <button class="btn btn-primary" id="btnChangeType" type="button">Change Type</button>
                                                </span>
                                            </div>
                                        </div>
                                        <div id="ChangeType" style="display: none;">
                                            <div class="input-group">
                                                <span class="input-group-addon"><i class="fas fa-search"></i></span>
                                                <input class="form-control" id="txtSearchBatteryType" type="text" placeholder="Battery Type">
                                                <span class="input-group-btn">
                                                    <button class="btn btn-primary" id="btnSearchBatteryType" type="button" disabled>Search</button>
                                                </span>
                                            </div>
                                            <br>
                                            <div class="input-group" id="ListBatteryType" style="display: none;">
                                                <span class="input-group-addon"><i class="fas fa-battery-full"></i> New Battery Type</span>
                                                <select class="form-control" id="lstBatteryType"></select>
                                            </div>
                                            <br>
                                            <button class="btn btn-primary btn-lg btn-block" id="btnSaveType" type="button" style="display: none;" disabled>Save Type</button>
                                        </div>
                                        <div class="form-group" id="ChangeFault">
                                            <label class="col-md-3 control-label" for="txtBatteryFaultType" style="color: #555;"><i class="fas fa-exclamation-triangle"></i> Battery Faulty</label>
                                            <div class="col-md-5">
                                                <input type="text" id="txtBatteryFaultType" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                            <div class="col-md-2">
                                                <span class="input-group-btn">
                                                    <button class="btn btn-primary" id="btnChangeFault" type="button">Change Fault</button>
                                                </span>
                                            </div>
                                        </div>

                                        <div class="form-group" id="EditCapacity">
                                            <label class="col-md-3 control-label" for="txtCapacity" style="color: #555;"><i class="fas fa-battery-three-quarters"></i> Battery Capacity</label>
                                            <div class="col-md-5">
                                                <input type="text" id="txtCapacity" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                            <div class="col-md-2">
                                                <span class="input-group-btn">
                                                    <button class="btn btn-primary" id="btnEditCapacity" type="button">Edit Capacity</button>
                                                </span>
                                            </div>
                                        </div>

                                        <div class="form-group" id="EditMilliOhms">
                                            <label class="col-md-3 control-label" for="txtMilliOhms" style="color: #555;"><i class="fas fa-grip-lines-vertical"></i> Battery Milli Ohms</label>
                                            <div class="col-md-5">
                                                <input type="text" id="txtMilliOhms" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                            <div class="col-md-2">
                                                <span class="input-group-btn">
                                                    <button class="btn btn-primary" id="btnEditMilliOhms" type="button">Edit Milli Ohms</button>
                                                </span>
                                            </div>
                                        </div>

                                        <div class="form-group" id="ViewPack">
                                            <label class="col-md-3 control-label" for="txtBatteryPackID" style="color: #555;"><i class="fas fa-id-card"></i> Battery Pack ID</label>
                                            <div class="col-md-5">
                                                <input type="text" id="txtBatteryPackID" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                            </div>
                                            <div class="col-md-2">
                                                <span class="input-group-btn">
                                                    <button class="btn btn-primary" id="btnViewPack" type="button">View Pack</button>
                                                </span>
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
                            <br><br>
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
        <script src="js/edit_battery.js"></script>
</body>

</html>