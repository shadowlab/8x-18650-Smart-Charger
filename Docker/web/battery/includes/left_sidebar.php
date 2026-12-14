<!-- LEFT SIDEBAR -->
<div id="sidebar-nav" class="sidebar">
    <nav>
        <ul class="nav" id="sidebar-nav-menu">
            <li class="menu-group">Battery</li>
            <li class="panel">
                <a href="#" data-toggle="collapse" data-target="#Battery" data-parent="#sidebar-nav-menu" class="collapsed"><i class="fas fa-barcode"></i> <span class="title">Battery</span><i class="icon-submenu ti-angle-left"></i></a>
                <div id="Battery" class="collapse">
                    <ul class="submenu">
                        <li class="panel">
                            <a href="#" data-toggle="collapse" data-target="#BatteryNew" class="collapsed">Add
                                New<i class="icon-submenu ti-angle-left"></i></a>
                            <div id="BatteryNew" class="collapse">
                                <ul class="submenu">
                                    <li><a href="new_battery.php">Single</a></li>
                                    <li><a href="new_battery_bulk.php">Bulk</a></li>
                                </ul>
                            </div>
                        </li>
                        <li class="panel">
                            <a href="#" data-toggle="collapse" data-target="#BatteryFaulty" class="collapsed">Faulty<i class="icon-submenu ti-angle-left"></i></a>
                            <div id="BatteryFaulty" class="collapse">
                                <ul class="submenu">
                                    <li><a href="update_battery_faulty.php">Existing</a></li>
                                    <li><a href="new_battery_faulty.php">New</a></li>
                                    <li><a href="update_battery_faulty_bulk.php">Existing Bulk</a></li>
                                </ul>
                            </div>
                        </li>
                        <li class="panel">
                            <a href="#" data-toggle="collapse" data-target="#BatteryView" class="collapsed">View<i class="icon-submenu ti-angle-left"></i></a>
                            <div id="BatteryView" class="collapse">
                                <ul class="submenu">
                                    <li><a href="view_battery.php" data-parent="#BatteryView">Single</a></li>
                                    <li><a href="table_view.php?table=view_all_batteries">All</a></li>
                                    <li><a href="table_view.php?table=view_all_faulty_batteries">View All Faulty</a></li>
                                </ul>
                            </div>
                        </li>
                        <li><a href="edit_battery.php">Edit</a></li>
                    </ul>
                </div>
            </li>

            <li class="panel">
                <a href="#BatteryType" data-toggle="collapse" data-parent="#sidebar-nav-menu" class="collapsed"><i class="fas fa-battery-full"></i> <span class="title">Battery Type</span>
                    <i class="icon-submenu ti-angle-left"></i></a>
                <div id="BatteryType" class="collapse ">
                    <ul class="submenu">
                        <li><a href="new_battery_type.php">New Type</a></li>
                        <li><a href="view_battery_type.php">View Type</a></li>
                        <?php if ($_SESSION['useraccesslevel'] == 1) echo "<li><a href='edit_battery_type.php'>Edit Type</a></li>"; ?>
                        <li><a href="table_view.php?table=view_battery_types">View All Types</a></li>
                    </ul>
                </div>
            </li>

            <li class="panel">
                <a href="#ACIR" data-toggle="collapse" data-parent="#sidebar-nav-menu" class="collapsed"><i class="fas fa-wave-square"></i> <span class="title">ACIR Readings</span> <i class="icon-submenu ti-angle-left"></i></a>
                <div id="ACIR" class="collapse ">
                    <ul class="submenu">
                        <li><a href="new_acir_bulk.php">Add Bulk</a></li>
                        <li><a href="dcir_acir_correlation.php">DCIR vs ACIR</a></li>
                    </ul>
                </div>
            </li>

            <li class="panel">
                <a href="#BatteryPacks" data-toggle="collapse" data-parent="#sidebar-nav-menu" class="collapsed"><i class="fas fa-cube"></i> <span class="title">Battery Packs</span> <i class="icon-submenu ti-angle-left"></i></a>
                <div id="BatteryPacks" class="collapse ">
                    <ul class="submenu">
                        <li><a href="new_battery_pack.php">New Pack</a></li>
                        <li><a href="view_battery_pack.php">View Pack</a></li>
                        <li><a href="find_battery_pack_battery.php">Find Battery in Pack</a></li>
                        <li><a href="edit_battery_pack.php">Edit Pack</a></li>
                        <li><a href="http://repackr.com" target="_blank">rePackr</a></li>
                        <li><a href="table_view.php?table=view_battery_packs">View All Packs</a></li>
                    </ul>
                </div>
            </li>

            <li class="panel">
                <a href="#" data-toggle="collapse" data-target="#Charge" data-parent="#sidebar-nav-menu" class="collapsed"><i class="fas fa-bolt"></i> <span class="title">Charge Records</span><i class="icon-submenu ti-angle-left"></i></a>
                <div id="Charge" class="collapse">
                    <ul class="submenu">
                        <li class="panel">
                            <a href="#" data-toggle="collapse" data-target="#ChargeNew" data-parent="#Charge" class="collapsed">Add New<i class="icon-submenu ti-angle-left"></i></a>
                            <div id="ChargeNew" class="collapse">
                                <ul class="submenu">
                                    <li><a href="new_charge.php">Single</a></li>
                                    <li><a href="new_charge_bulk.php">Bulk</a></li>
                                </ul>
                            </div>
                        </li>
                        <li class="panel">
                            <a href="#" data-toggle="collapse" data-target="#ChargeView" data-parent="#Charge" class="collapsed">View<i class="icon-submenu ti-angle-left"></i></a>
                            <div id="ChargeView" class="collapse">
                                <ul class="submenu">
                                    <li><a href="table_view.php?table=view_battery_charge">All</a></li>
                                </ul>
                                <ul class="submenu">
                                    <li><a href="table_view.php?table=view_battery_charge_latest">Latest 50</a></li>
                                </ul>
                            </div>
                        </li>
                        <li><a href="edit_charge.php">Edit / View</a></li>
                    </ul>
                </div>
            </li>

            <li class="panel">
                <a href="#" data-toggle="collapse" data-target="#Discharge" data-parent="#sidebar-nav-menu" class="collapsed"><i class="far fa-minus-square"></i> <span class="title">Discharge Records</span><i class="icon-submenu ti-angle-left"></i></a>
                <div id="Discharge" class="collapse">
                    <ul class="submenu">
                        <li class="panel">
                            <a href="#" data-toggle="collapse" data-target="#DischargeNew" class="collapsed">Add New<i class="icon-submenu ti-angle-left"></i></a>
                            <div id="DischargeNew" class="collapse">
                                <ul class="submenu">
                                    <li><a href="new_discharge.php">Single</a></li>
                                    <li><a href="new_discharge_bulk.php">Bulk</a></li>
                                </ul>
                            </div>
                        </li>
                        <li class="panel">
                            <a href="#" data-toggle="collapse" data-target="#DischargeView" class="collapsed">View<i class="icon-submenu ti-angle-left"></i></a>
                            <div id="DischargeView" class="collapse">
                                <ul class="submenu">
                                    <li><a href="view_discharge_log.php">Single View Logs</a></li>
                                </ul>
                                <ul class="submenu">
                                    <li><a href="table_view.php?table=view_battery_discharge">View All</a></li>
                                </ul>
                                <ul class="submenu">
                                    <li><a href="table_view.php?table=view_battery_discharge_latest">Latest 50</a></li>
                                </ul>
                            </div>
                        </li>
                        <li><a href="edit_discharge.php">Edit / View</a></li>
                    </ul>
                </div>
            </li>

            <li class="menu-group">Chargers / Dischargers</li>

            <li class="panel">
                <a href="#Testers" data-toggle="collapse" data-parent="#sidebar-nav-menu" class="collapsed"><i class="fas fa-charging-station"></i> <span class="title">Battery Testers</span> <i class="icon-submenu ti-angle-left"></i></a>
                <div id="Testers" class="collapse ">
                    <ul class="submenu">
                        <li><a href="module_view.php">Live View</a></li>
                    </ul>
                </div>
            </li>

            <button type="button" class="btn-toggle-minified" title="Toggle Minified Menu"><i class="ti-arrows-horizontal"></i></button>
    </nav>
</div>
<!-- END LEFT SIDEBAR -->
