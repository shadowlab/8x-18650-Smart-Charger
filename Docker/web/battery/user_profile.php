<?php
session_start();
include "includes/session_user.php";
?>
<!doctype html>
<html lang="en">

<head>
    <title>Battery Lab - Profile</title>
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
                    <h1 class="page-title">User Profile</h1>
                </div>
            </div>

            <!-- TABS WITH ICONS -->
            <ul class="nav nav-tabs" role="tablist" id="divTabs">
                <li class="active"><a href="#Name" role="tab" data-toggle="tab"><i class="fas fa-user"></i> Name</a></li>
                <li><a href="#Email" role="tab" data-toggle="tab"><i class="fas fa-at"></i> Email</a></li>
                <li><a href="#Location" role="tab" data-toggle="tab"><i class="fas fa-globe"></i> Location</a></li>
                <li><a href="#Password" role="tab" data-toggle="tab"><i class="fas fa-lock"></i> Password</a></li>
                <li><a href="#UserHash" role="tab" data-toggle="tab"><i class="fas fa-hashtag"></i> User Hash</a></li>
            </ul>

            <div class="panel-body">
                <div class="col-md-6">
                    <div class="alert alert-info" id="divInfo" role="alert" style="display: none;">
                        <i class="fa fa-info-circle"></i>
                        <span id="spanInfo"></span>
                    </div>
                    <div class="alert alert-warning" id="divWarning" role="alert" style="display: none;">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span id="spanWarning"></span>
                    </div>
                </div>
            </div>

            <div class="tab-content">
                <div class="tab-pane fade in active" id="Name">
                    <div class="col-md-6">
                        <div class="panel align-items-center justify-content-center">
                            <div class="panel-heading">
                                <h3 class="panel-title" id="panel-title">Name</h3>
                            </div>
                            <div class="panel-body">
                                <div class="form-group">
                                    <label for="txtFirstName" class="control-label">First Name</label>
                                    <input type="text" class="form-control" id="txtFirstName" placeholder="First Name">
                                </div>
                                <div class="form-group">
                                    <label for="txtLastName" class="control-label">Last Name</label>
                                    <input type="text" class="form-control" id="txtLastName" placeholder="Last Name">
                                </div>
                                <div class="form-group">
                                    <label for="txtNickName" class="control-label">Nick Name (Optional)</label>
                                    <input type="text" class="form-control" id="txtNickName" placeholder="Nick Name (Optional)">
                                </div>
                                <button type="button" id="btnUpdateName" class="btn btn-primary btn-lg btn-block">Update Name</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="Email">
                    <div class="col-md-6">
                        <div class="panel align-items-center justify-content-center">
                            <div class="panel-heading">
                                <h3 class="panel-title" id="panel-title">Change Email Address</h3>
                            </div>
                            <div class="panel-body">
                                <div class="form-group">
                                    <label for="txtEmailAddress" class="control-label">Email</label>
                                    <input type="email" class="form-control" id="txtEmailAddress" placeholder="Email">
                                </div>
                                <button type="button" id="btnChangeEmail" class="btn btn-primary btn-lg btn-block">Change Email Address</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="Location">
                    <div class="col-md-6">
                        <div class="panel align-items-center justify-content-center">
                            <div class="panel-heading">
                                <h3 class="panel-title" id="panel-title">Change Location</h3>
                            </div>
                            <div class="panel-body">
                                <div class="form-group">
                                    <label for="lstCountry" class="control-label">Country</label>
                                    <select id="lstCountry" class="form-control">
                                        <?php
                                        $arrayCountries = array("", "Afghanistan", "Albania", "Algeria", "American Samoa", "Andorra", "Angola", "Anguilla", "Antarctica", "Antigua and Barbuda", "Argentina", "Armenia", "Aruba", "Australia", "Austria", "Azerbaijan", "Bahamas", "Bahrain", "Bangladesh", "Barbados", "Belarus", "Belgium", "Belize", "Benin", "Bermuda", "Bhutan", "Bolivia", "Bosnia and Herzegowina", "Botswana", "Bouvet Island", "Brazil", "British Indian Ocean Territory", "Brunei Darussalam", "Bulgaria", "Burkina Faso", "Burundi", "Cambodia", "Cameroon", "Canada", "Cape Verde", "Cayman Islands", "Central African Republic", "Chad", "Chile", "China", "Christmas Island", "Cocos (Keeling) Islands", "Colombia", "Comoros", "Congo", "Congo, the Democratic Republic of the", "Cook Islands", "Costa Rica", "Cote d'Ivoire", "Croatia (Hrvatska)", "Cuba", "Cyprus", "Czech Republic", "Denmark", "Djibouti", "Dominica", "Dominican Republic", "East Timor", "Ecuador", "Egypt", "El Salvador", "Equatorial Guinea", "Eritrea", "Estonia", "Ethiopia", "Falkland Islands (Malvinas)", "Faroe Islands", "Fiji", "Finland", "France", "France, Metropolitan", "French Guiana", "French Polynesia", "French Southern Territories", "Gabon", "Gambia", "Georgia", "Germany", "Ghana", "Gibraltar", "Greece", "Greenland", "Grenada", "Guadeloupe", "Guam", "Guatemala", "Guinea", "Guinea-Bissau", "Guyana", "Haiti", "Heard and Mc Donald Islands", "Holy See (Vatican City State)", "Honduras", "Hong Kong", "Hungary", "Iceland", "India", "Indonesia", "Iran (Islamic Republic of)", "Iraq", "Ireland", "Israel", "Italy", "Jamaica", "Japan", "Jordan", "Kazakhstan", "Kenya", "Kiribati", "Korea, Democratic People's Republic of", "Korea, Republic of", "Kuwait", "Kyrgyzstan", "Lao People's Democratic Republic", "Latvia", "Lebanon", "Lesotho", "Liberia", "Libyan Arab Jamahiriya", "Liechtenstein", "Lithuania", "Luxembourg", "Macau", "Macedonia, The Former Yugoslav Republic of", "Madagascar", "Malawi", "Malaysia", "Maldives", "Mali", "Malta", "Marshall Islands", "Martinique", "Mauritania", "Mauritius", "Mayotte", "Mexico", "Micronesia, Federated States of", "Moldova, Republic of", "Monaco", "Mongolia", "Montserrat", "Morocco", "Mozambique", "Myanmar", "Namibia", "Nauru", "Nepal", "Netherlands", "Netherlands Antilles", "New Caledonia", "New Zealand", "Nicaragua", "Niger", "Nigeria", "Niue", "Norfolk Island", "Northern Mariana Islands", "Norway", "Oman", "Pakistan", "Palau", "Panama", "Papua New Guinea", "Paraguay", "Peru", "Philippines", "Pitcairn", "Poland", "Portugal", "Puerto Rico", "Qatar", "Reunion", "Romania", "Russian Federation", "Rwanda", "Saint Kitts and Nevis ", "Saint LUCIA", "Saint Vincent and the Grenadines", "Samoa", "San Marino", "Sao Tome and Principe ", "Saudi Arabia", "Senegal", "Seychelles", "Sierra Leone", "Singapore", "Slovakia (Slovak Republic)", "Slovenia", "Solomon Islands", "Somalia", "South Africa", "South Georgia and the South Sandwich Islands", "Spain", "Sri Lanka", "St. Helena", "St. Pierre and Miquelon", "Sudan", "Suriname", "Svalbard and Jan Mayen Islands", "Swaziland", "Sweden", "Switzerland", "Syrian Arab Republic", "Taiwan, Province of China", "Tajikistan", "Tanzania, United Republic of", "Thailand", "Togo", "Tokelau", "Tonga", "Trinidad and Tobago", "Tunisia", "Turkey", "Turkmenistan", "Turks and Caicos Islands", "Tuvalu", "Uganda", "Ukraine", "United Arab Emirates", "United Kingdom", "United States", "United States Minor Outlying Islands", "Uruguay", "Uzbekistan", "Vanuatu", "Venezuela", "Viet Nam", "Virgin Islands (British)", "Virgin Islands (U.S.)", "Wallis and Futuna Islands", "Western Sahara", "Yemen", "Yugoslavia", "Zambia", "Zimbabwe");
                                        foreach ($arrayCountries as $arrayCountry) {
                                            echo "<option value='$arrayCountry'>$arrayCountry</option>";
                                        }
                                        ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="lstTimeZone" class="control-label">Time Zone</label>
                                    <select id="lstTimeZone" class="form-control">
                                        <option value=""></option>
                                        <?php
                                        $timezones = DateTimeZone::listIdentifiers(DateTimeZone::ALL);
                                        foreach ($timezones as $timezone) {
                                            echo "<option value='$timezone'>$timezone</option>";
                                        }
                                        ?>
                                    </select>
                                </div>
                                <button type="button" id="btnChangeLocation" class="btn btn-primary btn-lg btn-block">Change Location</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="Password">
                    <div class="col-md-6">
                        <div class="panel align-items-center justify-content-center">
                            <div class="panel-heading">
                                <h3 class="panel-title" id="panel-title">Change Password</h3>
                            </div>
                            <div class="panel-body">
                                <div class="form-group">
                                    <label for="txtPassword" class="control-label sr-only">Old Password</label>
                                    <input type="password" class="form-control" id="txtPassword" placeholder="Old Password">
                                </div>
                                <div class="form-group">
                                    <label for="txtNewPassword" class="control-label sr-only">New Password</label>
                                    <input type="password" class="form-control" id="txtNewPassword" placeholder="New Password">
                                </div>
                                <div class="form-group">
                                    <label for="txtRepeatPassword" class="control-label sr-only">Repeat New Password</label>
                                    <input type="password" class="form-control" id="txtRepeatPassword" placeholder="Repeat New Password">
                                </div>
                                <button type="button" id="btnChangePassword" class="btn btn-primary btn-lg btn-block">Change Password</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="UserHash">
                    <div class="col-md-6">
                        <div class="panel align-items-center justify-content-center">
                            <div class="panel-heading">
                                <h3 class="panel-title" id="panel-title">User Hash</h3>
                            </div>
                            <div class="panel-body">
                                <div class="form-group">
                                    <label for="txtUserHash" class="control-label">Your User Hash</label>
                                    <input type="email" class="form-control" id="txtUserHash" placeholder="User Hash">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
            <!-- END TABS WITH ICONS -->
            <!-- END MAIN -->
            <div class="clearfix"></div>
            <!-- END WRAPPER -->
            <?php include("includes/js_include.php"); ?>
            <script src="includes/menu.js"></script>
            <script src="js/user_profile.js"></script>
</body>

</html>