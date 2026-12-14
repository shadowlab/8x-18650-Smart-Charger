<?php
session_start();
include "includes/session_user.php";
?>

<!doctype html>
<html lang="en">

<head>
    <title>New Charger / Discharger</title>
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
                    <h1 class="page-title">New Charger / Discharger</h1>
                </div>
            </div>
            <div class="container-fluid">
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
                                <div class="form-horizontal label-left">
                                    <div class="input-group">
                                        <span class="input-group-addon"><i class="fas fa-charging-station"></i> Charger / Discharger</span>
                                        <select class="form-control" id="lstCDTypeName"></select>
                                    </div>
                                    <div class="form-group">
                                        <br>
                                        <label class="col-md-4 control-label" for="txtCDTypeDescription" style="color: #555;"><i class="fas fa-keyboard"></i> Description</label>
                                        <div class="col-md-8">
                                            <input type="text" id="txtCDTypeDescription" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-md-4 control-label" for="txtCDTypeNumberModules" style="color: #555;"><i class="fas fa-sort-numeric-down"></i> Number of Modules</label>
                                        <div class="col-md-8">
                                            <input type="number" id="txtCDTypeNumberModules" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-md-4 control-label" for="txtCDTypeFunction" style="color: #555;"><i class="fas fa-project-diagram"></i> Function</label>
                                        <div class="col-md-8">
                                            <input type="text" id="txtCDTypeFunction" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-md-4 control-label" for="txtCDTypeAuto" style="color: #555;"><i class="fas fa-robot"></i> Mode</label>
                                        <div class="col-md-8">
                                            <input type="text" id="txtCDTypeAuto" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                        </div>
                                    </div>
                                    <button type="button" id="btnNewCD" class="btn btn-primary btn-lg btn-block">New Charger / Discharger</button>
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
        <script src="js/new_charger_discharger.js"></script>
</body>

</html>