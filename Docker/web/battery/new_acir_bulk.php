<?php
session_start();
include "includes/session_user.php";
?>

<!doctype html>
<html lang="en">

<head>
    <title>ACIR Readings - Bulk</title>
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
                    <h1 class="page-title">ACIR Readings - Bulk</h1>
                </div>
            </div>
            <div class="container-fluid">
                <!-- Stats -->
                <div class="row">
                    <div class="col-md-6">
                        <div class="panel">
                            <div class="panel-heading">
                                <h3 class="panel-title" id="panel-title"></h3>
                            </div>
                            <div class="panel-body">
                                <div class="alert alert-info" id="divInfo" role="alert" style="display: none;">
                                    <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                                    <span id="spanInfo"></span>
                                </div>
                                <div class="alert alert-warning" id="divWarning" role="alert" style="display: none;">
                                    <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                                    <span id="spanWarning"></span>
                                </div>
                                <div class="alert alert-danger" id="divDanger" role="alert" style="display: none;">
                                    <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                                    <span id="spanDanger"></span>
                                </div>
                                <br>
                                <div class="form-horizontal label-left">

                                    <center>
                                        <p>Type or paste one reading per line:<br>
                                            <b>Barcode, ACIR (m&Omega;)</b><br>
                                            e.g. <code>A000001,24</code><br><br>
                                            Two optional fields may follow &mdash; measurement date and a note:<br>
                                            <code>A000001,24,2026-08-14,after 50 cycles</code><br>
                                            Leave them out and the reading is timestamped now.<br><br>
                                            ACIR is a whole number of milliohms, 1&ndash;500.<br>
                                            Each line is checked on its own: a bad line is reported and skipped,<br>
                                            the rest of the batch is still saved.
                                        </p>
                                    </center>
                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="fas fa-barcode"></i> ACIR Data</span>
                                        <textarea class="form-control" id="txtBarcodesACIR" rows="20" cols="5"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <br>
                                        <button type="button" id="btnAddACIR" class="btn btn-primary btn-lg btn-block">Add ACIR Readings</button>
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
            <script src="js/new_acir_bulk.js"></script>
</body>

</html>
