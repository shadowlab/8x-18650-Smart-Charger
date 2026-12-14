<?php
session_start();
include "includes/session_user.php";
?>

<!doctype html>
<html lang="en">

<head>
    <title>New Charge - Bulk</title>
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
                    <h1 class="page-title">New Charge - Bulk</h1>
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
                                <div class="alert alert-danger" id="divDanger" role="alert" style="display: none;">
                                    <i class="fa fa-times-circle"></i>
                                    <span id="spanDanger"></span>
                                </div>
                                <br>
                                <div class="form-horizontal label-left">

                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="fas fa-battery-full"></i> Charger</span>
                                        <select class="form-control" id="lstCDUnit"></select>
                                    </div>
                                    <br>
                                    <center>
                                        <p>Type or Paste in the Charge Values in the following order:<br>Barcode, Initial Voltage, Final Voltage, Charge Minutes, Initial Temp, Highest Temp<br>Per line. All values are required e.g. A000001,2.67,4.17,123,22,29<br>Or use null values (comma without space):<br>e.g. A000001,2.67,4.17,,,</p>
                                    </center>
                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="fas fa-barcode"></i> Charge Data</span>
                                        <textarea class="form-control" id="txtBarcodesCharge" rows="20" cols="5"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <br>
                                        <button type="button" id="btnAddCharge" class="btn btn-primary btn-lg btn-block">Add Charge</button>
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
            <script src="js/new_charge_bulk.js"></script>
</body>

</html>