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
                                <div class="alert alert-danger" id="divDanger" role="alert" style="display: none;">
                                    <i class="fa fa-times-circle"></i>
                                    <span id="spanDanger"></span>
                                </div>
                                <br>
                                <div class="form-horizontal label-left">

                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="fas fa-battery-full"></i> Discharger</span>
                                        <select class="form-control" id="lstCDUnit"></select>
                                    </div>
                                    <br>
                                    <center>
                                        <p>Type or Paste: Barcode, MilliAmps, MilliOhms per line.<br>Barcode and MillAmps are required, MillOhms is optional.<br>e.g. A000001,2200,134<br></p>
                                    </center>
                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="fas fa-barcode"></i> Discharge Data</span>
                                        <textarea class="form-control" id="txtBarcodesDischarge" rows="20" cols="5"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <br>
                                        <button type="button" id="btnAddDischarge" class="btn btn-primary btn-lg btn-block">Add Discharge</button>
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
            <script src="js/new_discharge_bulk.js"></script>
</body>

</html>