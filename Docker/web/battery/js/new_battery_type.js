$(function () {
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


    $('#btnAddNewBatteryType').click(function () {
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
        } else if (!$('#fileBatteryPhoto').val()) {
            $('#divWarning').show();
            $('#spanWarning').text('Missing Photo');
            $('#fileBatteryPhoto').focus();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } else {
            $('#divWarning').hide();
            $('#spanWarning').text('');
            addBatteryType();
        }
    });

    function addBatteryType() {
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
                            $('#divWarning').show();
                            $('#spanWarning').text('File move failed');
                            break;
                        case 'E2':
                            // File not found
                            $('#divWarning').show();
                            $('#spanWarning').text('File not found');
                            break;
                        case 'E3':
                            // No file to upload
                            $('#divWarning').show();
                            $('#spanWarning').text('No file to upload');
                            break;
                        default:
                            if ($.isNumeric(data)) {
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

                                $.ajax({
                                    type: 'POST',
                                    url: './ajax_php/add_battery_type.php',
                                    data: {
                                        BatteryType: varBatteryType,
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
                                        TempFileName: data
                                    },
                                    success: function (data) {
                                        // console.log(data);
                                        if (data) {
                                            switch (data) {
                                                case 'S0':
                                                    // Approved - Successful
                                                    window.scrollTo({ top: 0, behavior: 'smooth' });
                                                    $('#divWarning').hide();
                                                    $('#spanWarning').text('');
                                                    $('#spanInfo').text('Battery Type Added - Approved');
                                                    $('#divInfo').show();
                                                    clearForm();
                                                    break;
                                                case 'S1':
                                                    // Pending Approval - Successful
                                                    window.scrollTo({ top: 0, behavior: 'smooth' });
                                                    $('#divWarning').hide();
                                                    $('#spanWarning').text('');
                                                    $('#spanInfo').text('Battery Type Added - Pending Approval from Admin');
                                                    $('#divInfo').show();
                                                    clearForm();
                                                    break;
                                                case 'E2':
                                                    // ERROR: Copy Battery Photo
                                                    $('#divWarning').show();
                                                    $('#spanWarning').text('ERROR: Copy Battery Photo');
                                                    break;
                                                case 'E3':
                                                    // ERROR: SQL Insert Failed
                                                    $('#divWarning').show();
                                                    $('#spanWarning').text('ERROR: SQL Insert Failed');
                                                    break;
                                                case 'E4':
                                                    // ERROR: Missing AJAX Inputs
                                                    $('#divWarning').show();
                                                    $('#spanWarning').text('ERROR: Missing AJAX Inputs');
                                                    break;
                                            }
                                        } else {
                                            // ERROR: Unknow Error
                                            $('#divWarning').show();
                                            $('#spanWarning').text('ERROR: Unknow Error');
                                        }
                                    }
                                });
                            } else {
                                // Unknown Error
                                $('#divWarning').show();
                                $('#spanWarning').html('Create Battery Type SQL Error: ' + data);
                            }
                            break;
                    }
                } else {
                }
            }
        });
    }

    function clearForm() {
        $('#inputForm').find(':input[type="number"]').val('');
        $('#inputForm').find('input:text').val('');
    }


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

});