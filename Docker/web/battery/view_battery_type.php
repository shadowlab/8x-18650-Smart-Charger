<?php
session_start();
include "./includes/session_user.php";
?>
<!doctype html>
<html lang="en">

<head>
    <title>View Battery Type</title>
    <?php include_once("./includes/header.php"); ?>
</head>

<body>
    <!-- WRAPPER -->
    <div id="wrapper">
        <?php include_once("./includes/navbar.php"); ?>
        <?php include_once("./includes/left_sidebar.php"); ?>
        <!-- MAIN -->
        <div class="main">
            <!-- MAIN CONTENT -->
            <div class="content-heading clearfix">
                <div class="heading-left">
                    <h1 class="page-title">View Battery Type</h1>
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
                                            <span class="input-group-addon"><i class="fas fa-battery-full"></i> Select Battery Type</span>
                                            <select class="form-control" id="lstBatteryType"></select>
                                        </div>
                                        <br>
                                        <div class="form-horizontal label-left">
                                            <div class="form-group">
                                                <label class="col-md-4 control-label" for="txtBatteryType" style="color: #555;"><i class="fas fa-battery-full"></i> Battery Type</label>
                                                <div class="col-md-8">
                                                    <input type="text" id="txtBatteryType" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label class="col-md-4 control-label" for="txtBatteryChemistry" style="color: #555;"><i class="fas fa-atom"></i> Battery Chemistry</label>
                                                <div class="col-md-8">
                                                    <input type="text" id="txtBatteryChemistry" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label class="col-md-4 control-label" for="txtBatteryBrand" style="color: #555;"><i class="fas fa-copyright"></i> Battery Brand</label>
                                                <div class="col-md-8">
                                                    <input type="text" id="txtBatteryBrand" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label class="col-md-4 control-label" for="txtBatteryModel" style="color: #555;"><i class="fas fa-sort-alpha-up"></i> Battery Model</label>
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
                                                <label class="col-md-4 control-label" for="txtBatteryRingColour" style="color: #555;"><i class="far fa-dot-circle"></i> Battery Ring Colour</label>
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
                                                <label class="col-md-4 control-label" for="txtBatteryNominalVoltage" style="color: #555;"><i class="fas fa-bolt"></i> Battery Nominal Voltage</label>
                                                <div class="col-md-8">
                                                    <input type="text" id="txtBatteryNominalVoltage" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                                </div>
                                            </div>                                                                                   
                                            <div class="form-group">
                                                <label class="col-md-4 control-label" for="txtBatteryChargingVoltage" style="color: #555;"><i class="fas fa-bolt"></i> Battery Charging Voltage</label>
                                                <div class="col-md-8">
                                                    <input type="text" id="txtBatteryChargingVoltage" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                                </div>
                                            </div>                                                                                   
                                            <div class="form-group">
                                                <label class="col-md-4 control-label" for="txtBatteryChargingAmps" style="color: #555;"><i class="fab fa-amilia"></i> Battery Charging Amps</label>
                                                <div class="col-md-8">
                                                    <input type="text" id="txtBatteryChargingAmps" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label class="col-md-4 control-label" for="txtBatteryMaxChargingAmps" style="color: #555;"><i class="fab fa-amilia"></i> Battery Max Charging Amps</label>
                                                <div class="col-md-8">
                                                    <input type="text" id="txtBatteryMaxChargingAmps" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label class="col-md-4 control-label" for="txtBatteryCutOffVoltage" style="color: #555;"><i class="fas fa-bolt"></i> Battery Cut Off Voltage</label>
                                                <div class="col-md-8">
                                                    <input type="text" id="txtBatteryCutOffVoltage" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label class="col-md-4 control-label" for="txtBatteryDischargeAmps" style="color: #555;"><i class="fab fa-amilia"></i> Battery Discharge Amps</label>
                                                <div class="col-md-8">
                                                    <input type="text" id="txtBatteryDischargeAmps" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label class="col-md-4 control-label" for="txtBatteryMaxDischargeAmps" style="color: #555;"><i class="fab fa-amilia"></i> Battery Max Discharge Amps</label>
                                                <div class="col-md-8">
                                                    <input type="text" id="txtBatteryMaxDischargeAmps" class="form-control" autocomplete="off" style="color: #555;" readonly>
                                                </div>
                                            </div>
                                        </div>
                                        <br>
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
        </div>
        <!-- END MAIN CONTENT -->
    </div>
    <!-- END MAIN -->
    <div class="clearfix"></div>
    <!-- END WRAPPER -->
    <?php include("includes/js_include.php"); ?>
    <script src="includes/menu.js"></script>
    <script src="js/view_battery_type.js"></script>
</body>

</html>