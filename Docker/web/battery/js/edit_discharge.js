$(document).ready(function () {
    var objBatteryDischarge = [];
    var objBatteryBarcodes = [];
    var objCD = [];
    var selectedKey = 0;
    var lastDischargeAssignedPack = false;
    $('#btnSearch').prop('disabled', true);
    $('#txtSearchBatteryBarcode').focus();
    hideForm();

    $.ajax({
        type: 'POST',
        url: './ajax_php/get_battery_barcodes.php',
        data: { Filter: 'Discharge' },
        success: function (data) {
            if (data) {
                //console.log(data);
                objBatteryBarcodesData = JSON.parse(data);
                if (objBatteryBarcodesData.length >= 1) {
                    $.each(objBatteryBarcodesData, function (key, value) {
                        if (objBatteryBarcodesData[key].BatteryBarcode) objBatteryBarcodes.push(objBatteryBarcodesData[key].BatteryBarcode);
                    });
                }
            } else {
            }
        }
    });

    $.ajax({
        type: 'GET',
        url: './ajax_php/get_discharger_unit.php',
        success: function (data) {
            if (data) {
                objCD = JSON.parse(data);
            } else {
                alert('No Dischargers Found');
                window.location.replace('new_charger_discharger.php');
            }
        }
    });

    $('#txtSearchBatteryBarcode').autocomplete({
        source: objBatteryBarcodes
    });

    var getBatteryBarcode = getUrlVars()['BatteryBarcode'];

    if (getBatteryBarcode != null) {
        // console.log(getBatteryBarcode);
        getBatteryDischarge(getBatteryBarcode);
    }

    $('#btnSearch').click(function () {
        // clearForm();
        getBatteryDischarge();
    });

    $('#lstMultipleDischarge').change(function () {
        var key = $(this).find(':selected').val();
        selectedKey = key;
        fillForm(key);
    });

    $('#txtSearchBatteryBarcode').keyup(function () {
        if (!$.trim(this.value).length) {
            $('#btnSearch').prop('disabled', true);
        } else {
            $('#btnSearch').prop('disabled', false);
            if (event.keyCode == 13) {
                // clearForm();
                getBatteryDischarge();
            }
        }
    });

    $('#btnSave').click(function () {
        if ($('#txtCapacity').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Battery Capacity Missing');
        } else {
            $('#divWarning').hide();
            $('#spanWarning').text('');
            if (confirm('Are you sure you want to save?')) {
                updateBatteryDischarge();
            } else { }
        }
    });

    $('#btnDelete').click(function () {
        if (lastDischargeAssignedPack == true) {
            $('#divInfo').hide();
            $('#spanInfo').text('');
            $('#divWarning').show();
            $('#spanWarning').text('Battery: ' + $('#txtBatteryBarcode').val() + ' is assigned to a pack and it is the last discharge record. Please remove it from the pack first and then delete it!');
        } else {
            if (confirm('Are you sure you want to delete this discharge record?')) {
                deleteBatteryDischarge();
            } else {

            }
        }
    });

    function getBatteryDischarge(varBatteryBarcode = '') {
        var selectKey = 0;
        if (varBatteryBarcode == '') {
            if ($('#txtSearchBatteryBarcode').val()) {
                varBatteryBarcode = $('#txtSearchBatteryBarcode').val();
            } else {
                varBatteryBarcode = $('#txtBatteryBarcode').val();
            }
        } else {
            $('#txtSearchBatteryBarcode').val(varBatteryBarcode);
        }
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_discharge.php',
            data: { BatteryBarcode: varBatteryBarcode },
            success: function (data) {
                if (data) {
                    // console.log(data);
                    clearForm();
                    showForm();
                    objBatteryDischarge = JSON.parse(data);
                    if (objBatteryDischarge.length > 1) {
                        $('label[for=lstMultipleDischarge], select#lstMultipleDischarge').show();
                        $('#MultipleDischarge').show();
                        $.each(objBatteryDischarge, function (key) {
                            $('#lstMultipleDischarge').append(new Option(key + ' - ' + objBatteryDischarge[key].Created, key));
                        });
                    } else {
                        // console.log(objBatteryDischarge[0].BatteryAssignedID);
                        if (objBatteryDischarge[0].BatteryAssignedID !== null) {
                            lastDischargeAssignedPack = true;
                        } else {
                            lastDischargeAssignedPack = false;
                        }
                        $('#MultipleDischarge').hide();
                    }
                    selectedKey = selectKey;
                    $('#lstMultipleDischarge').val(selectKey);
                    fillForm(selectKey);
                    $('#imgBatteryPhotoFile').attr('src', './battery_type_photo/' + objBatteryDischarge[selectKey].BatteryPhotoFile);
                    $('#imgBatteryPhotoFile').attr('alt', + objBatteryDischarge[selectKey].BatteryPhotoFile);
                    $('#txtSearchBatteryBarcode').val('');
                    $('#txtSearchBatteryBarcode').focus();
                    $('#divWarning').hide();
                    $('#spanWarning').text('');
                } else {
                    hideForm();
                    $('#divInfo').hide();
                    $('#spanInfo').text('');
                    $('#divWarning').show();
                    $('#spanWarning').text('Barcode Not Found or No Discharge Records: ' + varBatteryBarcode);
                }
            }
        });
    }

    function updateBatteryDischarge() {
        var varBatteryDischargeID = objBatteryDischarge[selectedKey].BatteryDischargeID;
        var varMilliOhms = $('#txtMilliOhms').val().trim();
        var varCapacity = $('#txtCapacity').val().trim();
        var varBatteryInitialTemp = $('#txtBatteryInitialTemp').val().trim();
        var varBatteryHighestTemp = $('#txtBatteryHighestTemp').val().trim();
        var varDischargeMinutes = $('#txtDischargeMinutes').val().trim();
        $.ajax({
            type: 'POST',
            url: './ajax_php/update_battery_discharge.php',
            data: { BatteryDischargeID: varBatteryDischargeID, MilliOhms: varMilliOhms, Capacity: varCapacity, BatteryInitialTemp: varBatteryInitialTemp, BatteryHighestTemp: varBatteryHighestTemp, DischargeMinutes: varDischargeMinutes },
            success: function (data) {
                if (data) {
                    $('#spanInfo').text('Discharge Record Updated For Battery: ' + $('#txtBatteryBarcode').val());
                    $('#divInfo').fadeIn('slow', function () {
                        $('#divInfo').delay(2000).fadeOut('slow');
                    });
                    getBatteryDischarge();
                } else {
                    alert('Error');
                }
            }
        });
    }

    function deleteBatteryDischarge() {
        var varBatteryDischargeID = objBatteryDischarge[selectedKey].BatteryDischargeID;
        $.ajax({
            type: 'POST',
            url: './ajax_php/delete_battery_discharge.php',
            data: { BatteryDischargeID: varBatteryDischargeID },
            success: function (data) {
                if (data) {
                    window.scrollTo({ top: 0, behavior: 'auto' });
                    $('#spanInfo').text('Discharge Record Deleted For Battery: ' + $('#txtBatteryBarcode').val());
                    $('#divInfo').fadeIn('slow', function () {
                        $('#divInfo').delay(2000).fadeOut('slow');
                    });
                    setTimeout(function () {
                        getBatteryDischarge();
                    }, 2000);
                } else {
                    alert('Error');
                }
            }
        });
    }

    function fillForm(selectedKey) {
        $('#txtBatteryBarcode').val(objBatteryDischarge[selectedKey].BatteryBarcode);
        $.each(objCD, function (key, value) {
            if (objCD[key].CDModuleID == objBatteryDischarge[selectedKey].CDModuleID) {
                $('#txtDischarger').val(objCD[key].Discharger);
            }
        });
        $('#txtMilliOhms').val(objBatteryDischarge[selectedKey].MilliOhms);
        $('#txtCapacity').val(objBatteryDischarge[selectedKey].Capacity);
        $('#txtBatteryInitialTemp').val(objBatteryDischarge[selectedKey].BatteryInitialTemp);
        $('#txtBatteryHighestTemp').val(objBatteryDischarge[selectedKey].BatteryHighestTemp);
        $('#txtDischargeMinutes').val(objBatteryDischarge[selectedKey].DischargeMinutes);
        $('#txtCreated').val(objBatteryDischarge[selectedKey].Created);
        $('#batteryPanelTitle').text(objBatteryDischarge[selectedKey].BatteryTypeList);
    }

    function clearForm() {
        $('#inputForm').find('input:text').val('');
        $('#inputForm').find(':input[type="number"]').val('');
        $('#lstMultipleDischarge').val([]);
        $('#lstMultipleDischarge').empty();
        $('#imgBatteryPhotoFile').attr('src', './battery_type_photo/blank.jpg');
        $('#imgBatteryPhotoFile').attr('alt', 'blank');
    }

    function showForm() {
        $('#inputForm').show();
        $('#battery').show();
    }

    function hideForm() {
        $('#inputForm').hide();
        $('#battery').hide();
    }

    function getUrlVars() {
        var vars = {};
        var parts = window.location.href.replace(/[?&]+([^=&]+)=([^&]*)/gi, function (m, key, value) {
            vars[key] = value;
        });
        return vars;
    }

});