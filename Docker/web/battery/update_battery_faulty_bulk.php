<?php
session_start();
include "includes/session_user.php";
?>

<!doctype html>
<html lang="en">

<head>
    <title>Update Faulty Bulk</title>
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
                    <h1 class="page-title">Update Faulty Bulk</h1>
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
                                        <span class="input-group-addon"><i class="fas fa-exclamation-triangle"></i> Battery Fault Type</span>
                                        <select class="form-control" id="lstBatterFaultType"></select>
                                    </div>
                                    <br>
                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="fas fa-barcode"></i> Battery Barcodes</span>
                                        <textarea class="form-control" id="txtBarcodes" rows="20" cols="5"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <br>
                                        <button type="button" id="btnUpdateBulkFaulty" class="btn btn-primary btn-lg btn-block">Update Bulk Faulty</button>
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
            <script src="js/update_battery_faulty_bulk.js"></script>
</body>

</html>