<?php
session_start();
include "includes/session_user.php";
?>

<!doctype html>
<html lang="en">

<head>
    <title>Add New Battery</title>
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
                    <h1 class="page-title">Add New Battery</h1>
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
                                    <span class="input-group-addon"><i class="fas fa-search"></i></span>
                                    <input class="form-control" id="txtSearchBatteryType" type="text" placeholder="Battery Type">
                                    <span class="input-group-btn">
                                        <button class="btn btn-primary" id="btnSearchBatteryType" type="button">Search</button>
                                    </span>
                                </div>
                                <div id="inputForm" style="display: none;">
                                    <br>
                                    <div class="form-horizontal">
                                        <div class="input-group">
                                            <span class="input-group-addon"><i class="fas fa-battery-full"></i> Battery Type</span>
                                            <select class="form-control" id="lstBatteryType"></select>
                                        </div>
                                        <br>
                                        <div class="form-group text-center">
                                            Type (Barcode Scan) or Paste in each Battery Barcode per line.<br><br>

                                            <div class="input-group">
                                                <span class="input-group-addon"><i class="fas fa-barcode"></i> Barcodes</span>
                                                <textarea class="form-control" id="txtBarcodes" rows="20" cols="5"></textarea>
                                            </div>
                                        </div>
                                        <div class="input-group text-center">
                                            <span class="input-group-btn">
                                                <button class="btn btn-primary" id="btnAddBarcodes" type="button">Add New Battery</button>
                                            </span>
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
        <script src="js/new_battery_bulk.js"></script>
</body>

</html>