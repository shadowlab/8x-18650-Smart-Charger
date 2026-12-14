<?php
session_start();
include "includes/session_user.php";
?>

<!doctype html>
<html lang="en">

<head>
    <title>Dashboard | Battery Lab</title>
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
                    <h1 class="page-title">Dashboard</h1>
                </div>
            </div>
            <div class="container-fluid">

                <!-- Stats -->
                <div class="row">
                    <div class="col-md-3 col-sm-6">
                        <div class="widget widget-metric_1 animate">
                            <span class="icon-wrapper custom-bg-blue2"><i class="fas fa-bolt"></i></span>
                            <div class="right">
                                <span class="value" id="spanTotalAmpHours"></span>
                                <span class="title">Total Amp-Hours</span>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-3 col-sm-6">
                        <div class="widget widget-metric_1 animate">
                            <span class="icon-wrapper custom-bg-yellow"><i class="fas fa-bolt"></i></span>
                            <div class="right">
                                <span class="value" id="spanTotalKillaWattHours"></span>
                                <span class="title">Total Killa-Watt Hours</span>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-3 col-sm-6">
                        <div class="widget widget-metric_1 animate">
                            <span class="icon-wrapper custom-bg-lightseagreen"><i class="fas fa-battery-full"></i></span>
                            <div class="right">
                                <span class="value" id="spanTotalNumberOfBatteries"></span>
                                <span class="title">Total Number of Batteries</span>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-3 col-sm-6">
                        <div class="widget widget-metric_1 animate">
                            <span class="icon-wrapper custom-bg-blue2"><i class="fas fa-database"></i></span>
                            <div class="right">
                                <span class="value" id="spanTotalNumberOfBatteryTypes"></span>
                                <span class="title">Total Number of Battery Types</span>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-3 col-sm-6">
                        <div class="widget widget-metric_1 animate">
                            <span class="icon-wrapper custom-bg-green"><i class="fas fa-check"></i></span>
                            <div class="right">
                                <span class="value" id="spanTotalNumberOfBatteriesTestedCount"></span>
                                <span class="title">Total Number of Batteries Tested</span>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-3 col-sm-6">
                        <div class="widget widget-metric_1 animate">
                            <span class="icon-wrapper custom-bg-blue"><i class="fas fa-cube"></i></span>
                            <div class="right">
                                <span class="value" id="spanTotalNumberOfBatteriesAssignedToPacks"></span>
                                <span class="title">Total Number of Batteries Assigned to Packs</span>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-3 col-sm-6">
                        <div class="widget widget-metric_1 animate">
                            <span class="icon-wrapper custom-bg-orange"><i class="fas fa-exclamation-triangle"></i></span>
                            <div class="right">
                                <span class="value" id="spanTotalNumberOfBatteriesFaulty"></span>
                                <span class="title">Total Number of Batteries Faulty</span>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-3 col-sm-6">
                        <div class="widget widget-metric_1 animate">
                            <span class="icon-wrapper custom-bg-purple"><i class="fas fa-percentage"></i></span>
                            <div class="right">
                                <span class="value" id="spanTotoalPercentageOfOriginalCapacity"></span>
                                <span class="title">Average Percentage of Original Capacity</span>
                            </div>
                        </div>
                    </div>

                </div>
                <!-- END Stats -->

                <div class="row">
                    <div class="col-md-6">

                        <!-- Top 10 Battery Brands -->
                        <div class="panel">
                            <div class="panel-heading">
                                <h2 class="panel-title">Top 10 Battery Brands Count</h2>
                            </div>
                            <div class="panel-body">
                                <canvas id="canvasBatteryBrands" height="150"></canvas>
                            </div>
                        </div>
                        <!-- END Top 10 Battery Brands -->
                    </div>
                    <div class="col-md-6">

                        <!-- Top 10 Battery Models -->
                        <div class="panel">
                            <div class="panel-heading">
                                <h2 class="panel-title">Top 10 Battery Models</h2>
                            </div>
                            <div class="panel-body">
                                <canvas id="canvasBatteryModels" height="150"></canvas>
                            </div>
                        </div>
                        <!-- END Top 10 Battery Models -->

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
        <script src="js/index.js"></script>
</body>
</html>
