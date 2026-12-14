$(document).ready(function () {
    hideForm();
    $("#txtSearchBatteryType").focus();
    var objBatteryTypeSearch = [];
    var selectedKey = 0;
    var viewAllNotApproved = 0;
    var objBatteryTypeAll = [];
    var objBatteryType = [];
    var objBatteryChemistry = [];
    var objBatteryBrand = [];
    var objBatteryModel = [];
    var objBatteryColour = [];
    var objBatteryRingColour = [];
    var objBatteryChargingVoltage = [];
    var objBatteryChargingAmps = [];
    var objBatteryMaxChargingAmps = [];
    var objBatteryNominalVoltage = [];
    var objBatteryCutOffVoltage = [];
    var objBatteryDischargeAmps = [];
    var objBatteryMaxDischargeAmps = [];
    var objBatteryRatedCapacity = [];

    getBatteryTypeAll();

    function getBatteryTypeAll(varBatteryTypeApproved = '1') {
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_type_all.php',
            data: { BatteryTypeApproved: varBatteryTypeApproved },
            success: function (data) {
                if (data) {
                    //console.log(data);
                    objData = JSON.parse(data);
                    if (objData.length >= 1) {
                        $.each(objData, function (key, value) {
                            if (objData[key].BatteryBrand) objBatteryTypeAll.push(objData[key].BatteryBrand);
                            if (objData[key].BatteryModel) objBatteryTypeAll.push(objData[key].BatteryModel);
                            if (objData[key].BatteryColour) objBatteryTypeAll.push(objData[key].BatteryColour);
                            if (objData[key].BatteryRingColour) objBatteryTypeAll.push(objData[key].BatteryRingColour);
                        });
                    }
                } else {
                }
            }
        });
    }

    function getBatteryTypes(varBatteryTypeApproved = '1') {
        var searchBatteryType = $('#txtSearchBatteryType').val();
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_type.php',
            data: { BatteryType: searchBatteryType, BatteryTypeApproved: varBatteryTypeApproved },
            success: function (data) {
                if (data) {
                    showForm();
                    clearForm();
                    objBatteryTypeSearch = JSON.parse(data);
                    if (objBatteryTypeSearch.length >= 1) {
                        $.each(objBatteryTypeSearch, function (key, value) {
                            $('#lstBatteryType').append(new Option(objBatteryTypeSearch[key].BatteryTypeList, key));
                        });
                    }
                    selectedKey = 0;
                    fillForm(selectedKey);
                } else {
                    hideForm();
                    $('#divInfo').hide();
                    $('#spanInfo').text('');
                    $('#divWarning').show();
                    $('#spanWarning').text('Battery Type Not Found: ' + searchBatteryType);
                }
            }
        });
    }

    $.ajax({
        type: 'GET',
        url: './ajax_php/get_battery_type_data.php',
        success: function (data) {
            if (data) {
                //console.log(data);
                objBatteryTypeData = JSON.parse(data);
                if (objBatteryTypeData.length >= 1) {
                    $.each(objBatteryTypeData, function (key, value) {
                        if (objBatteryTypeData[key].BatteryType) objBatteryType.push(objBatteryTypeData[key].BatteryType);
                        if (objBatteryTypeData[key].BatteryChemistry) objBatteryChemistry.push(objBatteryTypeData[key].BatteryChemistry);
                        if (objBatteryTypeData[key].BatteryBrand) objBatteryBrand.push(objBatteryTypeData[key].BatteryBrand);
                        if (objBatteryTypeData[key].BatteryModel) objBatteryModel.push(objBatteryTypeData[key].BatteryModel);
                        if (objBatteryTypeData[key].BatteryColour) objBatteryColour.push(objBatteryTypeData[key].BatteryColour);
                        if (objBatteryTypeData[key].BatteryRingColour) objBatteryRingColour.push(objBatteryTypeData[key].BatteryRingColour);
                        if (objBatteryTypeData[key].BatteryChargingVoltage) objBatteryChargingVoltage.push(objBatteryTypeData[key].BatteryChargingVoltage);
                        if (objBatteryTypeData[key].BatteryChargingAmps) objBatteryChargingAmps.push(objBatteryTypeData[key].BatteryChargingAmps);
                        if (objBatteryTypeData[key].BatteryMaxChargingAmps) objBatteryMaxChargingAmps.push(objBatteryTypeData[key].BatteryMaxChargingAmps);
                        if (objBatteryTypeData[key].BatteryNominalVoltage) objBatteryNominalVoltage.push(objBatteryTypeData[key].BatteryNominalVoltage);
                        if (objBatteryTypeData[key].BatteryCutOffVoltage) objBatteryCutOffVoltage.push(objBatteryTypeData[key].BatteryCutOffVoltage);
                        if (objBatteryTypeData[key].BatteryDischargeAmps) objBatteryDischargeAmps.push(objBatteryTypeData[key].BatteryDischargeAmps);
                        if (objBatteryTypeData[key].BatteryMaxDischargeAmps) objBatteryMaxDischargeAmps.push(objBatteryTypeData[key].BatteryMaxDischargeAmps);
                        if (objBatteryTypeData[key].BatteryRatedCapacity) objBatteryRatedCapacity.push(objBatteryTypeData[key].BatteryRatedCapacity);
                    });
                }
            } else {
            }
        }
    });

    function updateBatteryType() {
        if ($('#fileBatteryPhoto').val()) {
            var file_data = $('#fileBatteryPhoto').prop('files')[0];
            var form_data = new FormData();
            form_data.append('file', file_data);
            $.ajax({
                url: './ajax_php/upload_battery_photo.php',
                cache: false,
                contentType: false,
                processData: false,
                data: form_data,
                type: 'POST',
                success: function (data) {
                    if (data) {
                        // console.log(data);
                        switch (data) {
                            case 'E1':
                                // File move failed
                                $('#spanInfo').text('');
                                $('#divInfo').hide();
                                $('#divWarning').show();
                                $('#spanWarning').text('File move failed');
                                break;
                            case 'E2':
                                // File not found
                                $('#spanInfo').text('');
                                $('#divInfo').hide();
                                $('#divWarning').show();
                                $('#spanWarning').text('File not found');
                                break;
                            case 'E3':
                                // No file to upload
                                $('#spanInfo').text('');
                                $('#divInfo').hide();
                                $('#divWarning').show();
                                $('#spanWarning').text('No file to upload');
                                break;
                            default:
                                // console.log('Photo Uploaded: ' + data + '.jpg');
                                updateBatteryTypeData(data);
                                break;
                        }
                    } else {
                    }
                }
            });
        } else {
            // console.log('No Photo file');
            updateBatteryTypeData();
        }
    }

    function updateBatteryTypeData(varTempFileName = '') {
        var varBatteryTypeID = objBatteryTypeSearch[selectedKey].BatteryTypeID;
        var varBatteryType = $('#txtBatteryType').val();
        var varBatteryChemistry = $('#txtBatteryChemistry').val();
        var varBatteryBrand = $('#txtBatteryBrand').val();
        var varBatteryModel = $('#txtBatteryModel').val();
        var varBatteryColour = $('#txtBatteryColour').val();
        var varBatteryRingColour = $('#txtBatteryRingColour').val();
        var varBatteryRatedCapacity = $('#txtBatteryRatedCapacity').val();
        var varBatteryNominalVoltage = $('#txtBatteryNominalVoltage').val();
        var varBatteryChargingVoltage = $('#txtBatteryChargingVoltage').val();
        var varBatteryChargingAmps = $('#txtBatteryChargingAmps').val();
        var varBatteryMaxChargingAmps = $('#txtBatteryMaxChargingAmps').val();
        var varBatteryCutOffVoltage = $('#txtBatteryCutOffVoltage').val();
        var varBatteryDischargeAmps = $('#txtBatteryDischargeAmps').val();
        var varBatteryMaxDischargeAmps = $('#txtBatteryMaxDischargeAmps').val();
        var varBatteryTypeApproved = $('#lstBatteryTypeApproved').val();

        $.ajax({
            type: 'POST',
            url: './ajax_php/update_battery_type.php',
            data: {
                BatteryType: varBatteryType,
                BatteryTypeID: varBatteryTypeID,
                BatteryChemistry: varBatteryChemistry,
                BatteryBrand: varBatteryBrand,
                BatteryModel: varBatteryModel,
                BatteryColour: varBatteryColour,
                BatteryRingColour: varBatteryRingColour,
                BatteryRatedCapacity: varBatteryRatedCapacity,
                BatteryNominalVoltage: varBatteryNominalVoltage,
                BatteryChargingVoltage: varBatteryChargingVoltage,
                BatteryChargingAmps: varBatteryChargingAmps,
                BatteryMaxChargingAmps: varBatteryMaxChargingAmps,
                BatteryCutOffVoltage: varBatteryCutOffVoltage,
                BatteryDischargeAmps: varBatteryDischargeAmps,
                BatteryMaxDischargeAmps: varBatteryMaxDischargeAmps,
                BatteryTypeApproved: varBatteryTypeApproved,
                TempFileName: varTempFileName
            },
            success: function (data) {
                // console.log(data);
                if (data) {
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    switch (data) {
                        case 'S0':
                            // Successful
                            $('#divWarning').hide();
                            $('#spanWarning').text('');
                            $('#spanInfo').text('Battery Type Updated');
                            $('#divInfo').show();
                            clearForm();
                            if (viewAllNotApproved == 1) {
                                getBatteryTypes('0');
                            } else {
                                getBatteryTypes();
                            }
                            break;
                        case 'E2':
                            // ERROR: Copy Battery Photo
                            $('#spanInfo').text('');
                            $('#divInfo').hide();
                            $('#divWarning').show();
                            $('#spanWarning').text('ERROR: Copy Battery Photo');
                            break;
                        case 'E4':
                            // ERROR: Missing AJAX Inputs
                            $('#spanInfo').text('');
                            $('#divInfo').hide();
                            $('#divWarning').show();
                            $('#spanWarning').text('ERROR: Missing AJAX Inputs');
                            break;
                    }
                } else {
                    // ERROR: Unknow Error
                    $('#spanInfo').text('');
                    $('#divInfo').hide();
                    $('#divWarning').show();
                    $('#spanWarning').text('ERROR: Unknow Error');
                }
            }
        });
    }

    function deleteBatteryType() {
        var varBatteryTypeID = objBatteryTypeSearch[selectedKey].BatteryTypeID;
        $.ajax({
            type: 'POST',
            url: './ajax_php/delete_battery_type.php',
            data: { BatteryTypeID: varBatteryTypeID },
            success: function (data) {
                if (data) {
                    // console.log(data);
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    switch (data) {
                        case 'S0':
                            // Successfully Deleted Battery Type
                            $('#divWarning').hide();
                            $('#spanWarning').text('');
                            // $('#divInfo').show();
                            $('#spanInfo').text('Successfully Deleted Battery Type: ' + objBatteryTypeSearch[selectedKey].BatteryTypeList);
                            $('#divInfo').fadeIn('slow', function () {
                                $('#divInfo').delay(2000).fadeOut('slow');
                            });
                            if (viewAllNotApproved == 1) {
                                setTimeout(function () {
                                    getBatteryTypes('0');
                                }, 2000);
                            } else {
                                setTimeout(function () {
                                    getBatteryTypes();
                                }, 2000);
                            }
                            break;
                        case 'E1':
                            // Missing POST Input
                            $('#divInfo').hide();
                            $('#spanInfo').text('');
                            $('#divWarning').show();
                            $('#spanWarning').text('Missing POST Input');
                            break;
                        default:
                            if ($.isNumeric(data)) {
                                $('#divInfo').hide();
                                $('#spanInfo').text('');
                                $('#divWarning').show();
                                $('#spanWarning').text('Cannot Deleted Battery Type: ' + objBatteryTypeSearch[selectedKey].BatteryTypeList + ' it is Assigned to: ' + data + ' Batteries!');
                            } else {
                                // Error: Count return is not numeric
                                $('#divInfo').hide();
                                $('#spanInfo').text('');
                                $('#divWarning').show();
                                $('#spanWarning').text('Error: Count return is not numeric: ' + data);
                            }
                            break;
                    }
                } else {
                    // Unknown ERROR
                    $('#divInfo').hide();
                    $('#spanInfo').text('');
                    $('#divWarning').show();
                    $('#spanWarning').text('Unknown ERROR no data returned from AJAX');
                }
            }
        });
    }

    $("#txtSearchBatteryType").autocomplete({
        source: objBatteryTypeAll
    });

    $('#btnSearchBatteryType').prop('disabled', true);

    $('#btnSearchBatteryType').click(function () {
        viewAllNotApproved = 0;
        getBatteryTypes();
    });

    $('#btnViewAllNotApproved').click(function () {
        clearForm();
        viewAllNotApproved = 1;
        getBatteryTypes('0');
    });

    $('#btnDelete').click(function () {
        if (confirm('Are you sure you want to delete this Battery Type: ' + objBatteryTypeSearch[selectedKey].BatteryTypeList) && objBatteryTypeSearch[selectedKey].BatteryTypeList != '') {
            deleteBatteryType();
        } else {

        }
    });

    $('#btnSave').click(function () {
        if (confirm('Are you sure you want to save the changes to this Battery Type: ' + objBatteryTypeSearch[selectedKey].BatteryTypeList) && objBatteryTypeSearch[selectedKey].BatteryTypeList != '') {
            updateBatteryType();
        } else {

        }
    });

    $('#txtSearchBatteryType').keyup(function (event) {
        if (!$.trim(this.value).length) {
            $('#btnSearchBatteryType').prop('disabled', true);
        } else {
            $('#btnSearchBatteryType').prop('disabled', false);
            if (event.keyCode == 13) {
                viewAllNotApproved = 0;
                getBatteryTypes();
            }
        }
    });

    $('#lstBatteryType').change(function () {
        selectedKey = $(this).find(':selected').val();
        fillForm(selectedKey);
    });

    $("#txtBatteryType").autocomplete({
        source: objBatteryType,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });

    $("#txtBatteryChemistry").autocomplete({
        source: objBatteryChemistry,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });

    $("#txtBatteryBrand").autocomplete({
        source: objBatteryBrand,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });

    $("#txtBatteryColour").autocomplete({
        source: objBatteryColour,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });

    $("#txtBatteryRingColour").autocomplete({
        source: objBatteryRingColour,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });
    $("#txtBatteryChargingVoltage").autocomplete({
        source: objBatteryChargingVoltage,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });
    $("#txtBatteryChargingAmps").autocomplete({
        source: objBatteryChargingAmps,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });
    $("#txtBatteryMaxChargingAmps").autocomplete({
        source: objBatteryMaxChargingAmps,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });

    $("#txtBatteryNominalVoltage").autocomplete({
        source: objBatteryNominalVoltage,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });
    $("#txtBatteryCutOffVoltage").autocomplete({
        source: objBatteryCutOffVoltage,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });
    $("#txtBatteryDischargeAmps").autocomplete({
        source: objBatteryDischargeAmps,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });

    $("#txtBatteryMaxDischargeAmps").autocomplete({
        source: objBatteryMaxDischargeAmps,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });

    $("#txtBatteryRatedCapacity").autocomplete({
        source: objBatteryRatedCapacity,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });

    $('.dropify').dropify();

    $('#btUpdateBatteryType').click(function () {
        if ($('#txtBatteryType').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Battery Type');
            $('#txtBatteryType').focus();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } else if ($('#txtBatteryChemistry').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Battery Chemistry');
            $('#txtBatteryChemistry').focus();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } else if ($('#txtBatteryBrand').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Battery Brand');
            $('#txtBatteryBrand').focus();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } else if ($('#txtBatteryModel').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Battery Model');
            $('#txtBatteryModel').focus();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } else if ($('#txtBatteryColour').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Battery Colour');
            $('#txtBatteryColour').focus();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } else if ($('#txtBatteryRingColour').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Battery Ring Colour');
            $('#txtBatteryRingColour').focus();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } else if ($('#txtBatteryRatedCapacity').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Battery Rated Capacity');
            $('#txtBatteryRatedCapacity').focus();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } else if ($('#txtBatteryNominalVoltage').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Battery Nominal Voltage');
            $('#txtBatteryNominalVoltage').focus();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } else {
            $('#divWarning').hide();
            $('#spanWarning').text('');
            updateBatteryType();
        }
    });

    function fillForm(key) {
        // console.log(objBatteryTypeSearch[key]);
        $('#batteryPanelTitle').text(objBatteryTypeSearch[key].BatteryTypeList);
        $('#divWarning').hide();
        $('#spanWarning').text('');
        $("#imgBatteryPhotoFile").attr('src', './battery_type_photo/' + objBatteryTypeSearch[key].BatteryPhotoFile);
        $("#imgBatteryPhotoFile").attr('alt', objBatteryTypeSearch[key].BatteryPhotoFile);
        $('#txtBatteryType').val(objBatteryTypeSearch[key].BatteryType);
        $('#txtBatteryChemistry').val(objBatteryTypeSearch[key].BatteryChemistry);
        $('#txtBatteryBrand').val(objBatteryTypeSearch[key].BatteryBrand);
        $('#txtBatteryModel').val(objBatteryTypeSearch[key].BatteryModel);
        $('#txtBatteryColour').val(objBatteryTypeSearch[key].BatteryColour);
        $('#txtBatteryRingColour').val(objBatteryTypeSearch[key].BatteryRingColour);
        $('#txtBatteryChargingAmps').val(objBatteryTypeSearch[key].BatteryChargingAmps);
        $('#txtBatteryMaxChargingAmps').val(objBatteryTypeSearch[key].BatteryMaxChargingAmps);
        $('#txtBatteryNominalVoltage').val(objBatteryTypeSearch[key].BatteryNominalVoltage);
        $('#txtBatteryChargingVoltage').val(objBatteryTypeSearch[key].BatteryChargingVoltage);
        $('#txtBatteryCutOffVoltage').val(objBatteryTypeSearch[key].BatteryCutOffVoltage);
        $('#txtBatteryDischargeAmps').val(objBatteryTypeSearch[key].BatteryDischargeAmps);
        $('#txtBatteryMaxDischargeAmps').val(objBatteryTypeSearch[key].BatteryMaxDischargeAmps);
        $('#txtBatteryRatedCapacity').val(objBatteryTypeSearch[key].BatteryRatedCapacity);
        if (objBatteryTypeSearch[key].BatteryTypeApproved == 0) {
            $('#lstBatteryTypeApproved').val('0');
        } else {
            $('#lstBatteryTypeApproved').val('1');
        }
    }

    function clearForm() {
        $('#lstBatteryType').val([]);
        $('#lstBatteryType').empty();
    }

    function showForm() {
        $('#inputForm').show();
        $('#battery').show();
        $('#panel-title').text("Select Battery Type");
    }

    function hideForm() {
        $('#inputForm').hide();
        $('#battery').hide();
        $('#panel-title').text("Search Battery Type");
    }

    function getUrlVars() {
        var vars = {};
        var parts = window.location.href.replace(/[?&]+([^=&]+)=([^&]*)/gi, function (m, key, value) {
            vars[key] = value;
        });
        return vars;
    }

});