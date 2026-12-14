<?php
session_start();
include "includes/session_user.php";
?>

<!doctype html>
<html lang="en">

<head>
    <title id="head-title"></title>
    <?php include('includes/header_table.php'); ?>
</head>

<body>
    <!-- WRAPPER -->
    <div id="wrapper">
        <?php include('includes/navbar.php'); ?>
        <?php include('includes/left_sidebar.php'); ?>
        <!-- MAIN -->
        <div class="main">
            <!-- MAIN CONTENT -->
            <div class="main-content">
                <div class="content-heading clearfix">
                    <div class="heading-left">
                        <h1 class="page-title" id="page-title"></h1>
                    </div>
                    <ul class="breadcrumb">
                        <button class="btn btn-primary" id="btnExportToCSV" type="button">Export to CSV</button>
                    </ul>
                </div>
                <div class="container-fluid">
                    <!-- DATATABLE WITH SCROLLING -->
                    <div class="panel">
                        <div class="panel-body" id="MainTable">
                            <!-- END DATATABLE WITH SCROLLING -->
                        </div>
                        <!-- END MAIN CONTENT -->
                    </div>
                    <!-- END MAIN -->
                    <div class="clearfix"></div>
                    <!-- END WRAPPER -->
                    <?php include('includes/js_include_table.php'); ?>
                    <script src="includes/menu.js"></script>
                    <script src="js/table_view.js"></script>
</body>

</html>