$(document).ready(function () {
    updateVerifyEmail();
    function updateVerifyEmail() {
        var varMD5Hash = getUrlVars()['MD5Hash'];
        $.ajax({
            type: 'POST',
            url: './ajax_php/update_verify_email.php',
            data: { MD5Hash: varMD5Hash },
            success: function (data) {
                if (data) {
                    if (data == '0') {
                        $('#divInfo').show();
                        $('#spanInfo').html('Your email address has been sucessfully verified. Page will redirect to the login page in 5 seconds');
                        setTimeout(function () { window.location.replace('./login.php'); }, 5000);
                    } else if (data == '1') {
                        $('#divWarning').show();
                        $('#spanWarning').text('You have already verified your email address');

                    } else if (data == '2') {
                        $('#divWarning').show();
                        $('#spanWarning').text('Uknown Error - Please Contact your Administrator');
                    }
                } else {
                    alert("no data");
                    $('#divWarning').show();
                    $('#spanWarning').text('Uknown Error - Please Contact your Administrator');
                }
            }
        });
    }

    function getUrlVars() {
        var vars = {};
        var parts = window.location.href.replace(/[?&]+([^=&]+)=([^&]*)/gi, function (m, key, value) {
            vars[key] = value;
        });
        return vars;
    }

});