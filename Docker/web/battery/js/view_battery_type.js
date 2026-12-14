$(document).ready(function () {
    $("#txtSearchBatteryType").focus();
    var objBatteryType = [];
    var selectedKey = 0;
    hideForm();

    var objBatteryTypeAll = [];

    $.ajax({
        type: 'GET',
        url: './ajax_php/get_battery_type_all.php',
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

    $("#txtSearchBatteryType").autocomplete({
        source: objBatteryTypeAll
    });

    $('#btnSearchBatteryType').prop('disabled', true);

    $('#btnSearchBatteryType').click(function () {
        getBatteryTypes();
    });

    $('#txtSearchBatteryType').keyup(function (event) {
        if (!$.trim(this.value).length) {
            $('#btnSearchBatteryType').prop('disabled', true);
        } else {
            $('#btnSearchBatteryType').prop('disabled', false);
            if (event.keyCode == 13) {
                getBatteryTypes();
            }
        }
    });

    $('#lstBatteryType').change(function () {
        selectedKey = $(this).find(':selected').val();
        fillForm(selectedKey);
    });

    function getBatteryTypes() {
        var searchBatteryType = $('#txtSearchBatteryType').val();
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_type.php',
            data: { BatteryType: searchBatteryType },
            success: function (data) {
                if (data) {
                    showForm();
                    clearForm();
                    objBatteryType = JSON.parse(data);
                    if (objBatteryType.length >= 1) {
                        $.each(objBatteryType, function (key, value) {
                            $('#lstBatteryType').append(new Option(objBatteryType[key].BatteryTypeList, key));
                        });
                    }
                    selectedKey = 0;
                    fillForm(selectedKey);
                } else {
                    hideForm();
                    $('#divWarning').show();
                    $('#spanWarning').text('Battery Type Not Found: ' + searchBatteryType);
                }
            }
        });
    }


    function fillForm(key) {
        // console.log(objBatteryType[key]);
        $('#batteryPanelTitle').text(objBatteryType[key].BatteryTypeList);
        $('#divWarning').hide();
        $('#spanWarning').text('');
        $("#imgBatteryPhotoFile").attr('src', './battery_type_photo/' + objBatteryType[key].BatteryPhotoFile);
        $("#imgBatteryPhotoFile").attr('alt', objBatteryType[key].BatteryPhotoFile);
        $('#txtBatteryType').val(objBatteryType[key].BatteryType);
        $('#txtBatteryChemistry').val(objBatteryType[key].BatteryChemistry);
        $('#txtBatteryBrand').val(objBatteryType[key].BatteryBrand);
        $('#txtBatteryModel').val(objBatteryType[key].BatteryModel);
        $('#txtBatteryColour').val(objBatteryType[key].BatteryColour);
        $('#txtBatteryRingColour').val(objBatteryType[key].BatteryRingColour);
        $('#txtBatteryChargingAmps').val(objBatteryType[key].BatteryChargingAmps);
        $('#txtBatteryMaxChargingAmps').val(objBatteryType[key].BatteryMaxChargingAmps);
        $('#txtBatteryNominalVoltage').val(objBatteryType[key].BatteryNominalVoltage);
        $('#txtBatteryChargingVoltage').val(objBatteryType[key].BatteryChargingVoltage);
        $('#txtBatteryCutOffVoltage').val(objBatteryType[key].BatteryCutOffVoltage);
        $('#txtBatteryDischargeAmps').val(objBatteryType[key].BatteryDischargeAmps);
        $('#txtBatteryMaxDischargeAmps').val(objBatteryType[key].BatteryMaxDischargeAmps);
        $('#txtBatteryRatedCapacity').val(objBatteryType[key].BatteryRatedCapacity);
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