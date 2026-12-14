$(document).ready(function () {
    $('#divTabs a').click(function () {
        $('#divWarning').hide();
        $('#divInfo').hide();
        $('#spanWarning').text('');
    });

    $('#btnUpdateName').click(function () {
        if ($('#txtFirstName').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing First Name');
            scrollToTop();
        } else if ($('#txtLastName').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Last Name');
            scrollToTop();
        } else {
            $('#divWarning').hide();
            $('#divInfo').hide();
            updateName();
        }
    });

    $('#txtFirstName, #txtLastName, #txtNickName').keyup(function (event) {
        if (event.keyCode == 13) {
            event.preventDefault();
            $('#btnUpdateName').click();
        }
    });

    $('#btnChangeEmail').click(function () {
        if ($('#txtEmailAddress').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Email');
            scrollToTop();
        } else if (!validateEmail($('#txtEmailAddress').val())) {
            $('#divWarning').show();
            $('#spanWarning').text('Invalid Email');
            scrollToTop();
        } else {
            $('#divWarning').hide();
            $('#divInfo').hide();
            changeEmail();
        }
    });

    $('#txtEmailAddress').keyup(function (event) {
        if (event.keyCode == 13) {
            event.preventDefault();
            $('#btnChangeEmail').click();
        }
    });

    $('#btnChangeLocation').click(function () {
        if ($('#lstCountry').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Country');
        } else if ($('#lstTimeZone').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Time Zone');
        } else {
            $('#divWarning').hide();
            $('#divInfo').hide();
            changeLocation();
        }
    });

    $('#btnChangePassword').click(function () {
        if ($('#txtPassword').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Old Password');
        } else if ($('#txtNewPassword').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing New Password');
        } else if ($('#txtRepeatPassword').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Repeat New Password');
        } else if ($('#txtNewPassword').val() != $('#txtRepeatPassword').val()) {
            $('#divWarning').show();
            $('#spanWarning').text('Repeat New Password does not match');
        } else {
            $('#divWarning').hide();
            $('#divInfo').hide();
            changePassword();
        }
    });

    $('#txtPassword, #txtNewPassword, #txtRepeatPassword').keyup(function (event) {
        if (event.keyCode == 13) {
            event.preventDefault();
            $('#btnChangePassword').click();
        }
    });

    $.ajax({
        type: 'GET',
        url: './ajax_php/get_user_profile.php',
        success: function (data) {
            if (data) {
                // console.log(data);
                objUserProfileData = JSON.parse(data);
                $('#txtFirstName').val(objUserProfileData[0].UserFirstName);
                $('#txtLastName').val(objUserProfileData[0].UserLastName);
                $('#txtNickName').val(objUserProfileData[0].UserNickName);
                $('#txtEmailAddress').val(objUserProfileData[0].UserEmailAddress);
                $('#txtUserHash').val(objUserProfileData[0].UserHash);
                $('#lstCountry > option').each(function () {
                    if ($(this).val() == objUserProfileData[0].UserCountry) {
                        $(this).attr('selected', 'selected');
                    }
                });
                $('#lstTimeZone > option').each(function () {
                    if ($(this).val() == objUserProfileData[0].UserTimeZone) {
                        $(this).attr('selected', 'selected');
                    }
                });

            } else {
            }
        }
    });

    function updateName() {
        var varFirstName = $('#txtFirstName').val();
        var varLastName = $('#txtLastName').val();
        var varNickName = $('#txtNickName').val();
        $.ajax({
            type: 'POST',
            url: './ajax_php/update_user.php',
            data: { UpdateName: 'true', FirstName: varFirstName, LastName: varLastName, NickName: varNickName },
            success: function (data) {
                if (data) {
                    // console.log(data);
                    switch (data) {
                        case '0':
                            $('#divWarning').hide();
                            $('#divInfo').show();
                            $('#spanInfo').text('Updated');
                            location.reload();
                            break;
                        case '1':
                            $('#divInfo').hide();
                            $('#divWarning').show();
                            $('#spanWarning').text('Missing data');
                            break;
                    }
                } else {
                    $('#divInfo').hide();
                    $('#divWarning').show();
                    $('#spanWarning').text('Unknown error please try again');
                }
            }
        });
    }

    function changeEmail() {
        var varEmailAddress = $('#txtEmailAddress').val();
        $.ajax({
            type: 'POST',
            url: './ajax_php/update_user.php',
            data: { ChangeEmail: 'true', EmailAddress: varEmailAddress },
            success: function (data) {
                if (data) {
                    // console.log(data);
                    switch (data) {
                        case '0':
                            $('#divWarning').hide();
                            $('#divInfo').show();
                            $('#spanInfo').html('Your Battery Lab account has been created.<br><br>An email has been sent to your specified<br>Email Address: ' + $('#txtEmailAddress').val() + ' for verification.<br><br>This email may be in your Spam / Junk.<br>Once you have verified your email address you will be able to login.<br><br>Any issues please contact <a href="mailto:info@batterylab.local">info@batterylab.local</a>');
                            break;
                        case '1':
                            $('#divInfo').hide();
                            $('#divWarning').show();
                            $('#spanWarning').text('Missing data');
                            break;
                    }
                } else {
                    $('#divInfo').hide();
                    $('#divWarning').show();
                    $('#spanWarning').text('Unknown error please try again');
                }
            }
        });
    }

    function changeLocation() {
        var varCountry = $('#lstCountry').val();
        var varTimeZone = $('#lstTimeZone').val();
        $.ajax({
            type: 'POST',
            url: './ajax_php/update_user.php',
            data: { ChangeLocation: 'true', Country: varCountry, TimeZone: varTimeZone },
            success: function (data) {
                if (data) {
                    // console.log(data);
                    switch (data) {
                        case '0':
                            $('#divWarning').hide();
                            $('#divInfo').show();
                            $('#spanInfo').text('Updated');
                            break;
                        case '1':
                            $('#divInfo').hide();
                            $('#divWarning').show();
                            $('#spanWarning').text('Missing data');
                            break;
                    }
                } else {
                    $('#divInfo').hide();
                    $('#divWarning').show();
                    $('#spanWarning').text('Unknown error please try again');
                }
            }
        });
    }

    function changePassword() {
        var varPassword = $('#txtPassword').val();
        var varNewPassword = $('#txtNewPassword').val();
        $.ajax({
            type: 'POST',
            url: './ajax_php/update_user.php',
            data: { ChangePassword: 'true', Password: varPassword, NewPassword: varNewPassword },
            success: function (data) {
                if (data) {
                    // console.log(data);
                    switch (data) {
                        case '0':
                            $('#divWarning').hide();
                            $('#divInfo').show();
                            $('#spanInfo').text('Updated');
                            break;
                        case '1':
                            $('#divInfo').hide();
                            $('#divWarning').show();
                            $('#spanWarning').text('Missing data');
                            break;
                        case '2':
                            $('#divInfo').hide();
                            $('#divWarning').show();
                            $('#spanWarning').text('Invalid Current Password!');
                            break;
                    }
                } else {
                    $('#divInfo').hide();
                    $('#divWarning').show();
                    $('#spanWarning').text('Unknown error please try again');
                }
            }
        });
    }

    function scrollToTop() {
        $('html, body').animate({ scrollTop: 0 }, 'slow', function () {
        });
        $('#divInfo').hide();
    }

    function validateEmail($emailAddress) {
        var emailReg = /^([\w-\.]+@([\w-]+\.)+[\w-]{2,4})?$/;
        return emailReg.test($emailAddress);
    }

});