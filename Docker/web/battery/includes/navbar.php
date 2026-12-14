<!-- NAVBAR -->
<nav class="navbar navbar-default navbar-fixed-top">
    <div class="brand">
        <a href="index.php">
            <img src="assets/img/logo-white.png" alt="Vortex It" class="img-responsive logo">
        </a>
    </div>
    <div class="container-fluid">
        <div id="tour-fullwidth" class="navbar-btn">
            <button type="button" class="btn-toggle-fullwidth"><i class="ti-arrow-circle-left"></i></button>
        </div>
        <!--  <form class="navbar-form navbar-left search-form">
            <input type="text" id="dashboardSearch" value="" class="form-control" placeholder="Search dashboard...">
            <button type="button" class="btn btn-default"><i class="fas fa-search"></i></button>
        </form> -->
        <div id="navbar-menu">
            <ul class="nav navbar-nav navbar-right">

                <!--<li class="dropdown">
                    <a href="#" class="dropdown-toggle icon-menu" data-toggle="dropdown">
                        <i class="ti-bell"></i>
                        <span class="badge bg-danger">5</span>
                    </a>
                    <ul class="dropdown-menu notifications">
                        <li>You have 5 new notifications</li>
                        <li>
                            <a href="#" class="notification-item">
                                <i class="fas fa-hdd-o custom-bg-red"></i>
                                <p>
                                    <span class="text">System space is almost full</span>
                                    <span class="timestamp">11 minutes ago</span>
                                </p>
                            </a>
                        </li>
                        <li>
                            <a href="#" class="notification-item">
                                <i class="fas fa-tasks custom-bg-yellow"></i>
                                <p>
                                    <span class="text">You have 9 unfinished tasks</span>
                                    <span class="timestamp">20 minutes ago</span>
                                </p>
                            </a>
                        </li>
                        <li>
                            <a href="#" class="notification-item">
                                <i class="fas fa-book custom-bg-green2"></i>
                                <p>
                                    <span class="text">Monthly report is available</span>
                                    <span class="timestamp">1 hour ago</span>
                                </p>
                            </a>
                        </li>
                        <li>
                            <a href="#" class="notification-item">
                                <i class="fas fa-bullhorn custom-bg-purple"></i>
                                <p>
                                    <span class="text">Weekly meeting in 1 hour</span>
                                    <span class="timestamp">2 hours ago</span>
                                </p>
                            </a>
                        </li>
                        <li>
                            <a href="#" class="notification-item">
                                <i class="fas fa-check custom-bg-green"></i>
                                <p>
                                    <span class="text">Your request has been approved</span>
                                    <span class="timestamp">3 days ago</span>
                                </p>
                            </a>
                        </li>
                        <li><a href="#" class="more">See all notifications</a></li>
                    </ul>
                </li>-->

                <li class="dropdown">
                    <a href="#" class="dropdown-toggle" data-toggle="dropdown">
                        <img src="assets/img/user.png" alt="Avatar">
                        <span><?php echo $userFullName; ?></span>
                    </a>
                    <ul class="dropdown-menu logged-user-menu">
                        <li><a href="user_profile.php"><i class="ti-user"></i> <span>User Profile</span></a></li>
                        <!-- <li><a href="settings.php"><i class="ti-settings"></i> <span>Settings</span></a></li> -->
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>
<!-- END NAVBAR -->