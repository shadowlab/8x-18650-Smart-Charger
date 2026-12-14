$(document).ready(function () {
    var objBatteryCharge = [];
    var objBatteryBarcodes = [];
    var objCD = [];
    var selectedKey = 0;
    $('#btnSearch').prop('disabled', true);
    $('#txtSearchBatteryBarcode').focus();
    hideForm();

    $.ajax({
        type: 'POST',
        url: './ajax_php/get_battery_barcodes.php',
        data: { Filter: 'Charge' },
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
        url: './ajax_php/get_charger_unit.php',
        success: function (data) {
            if (data) {
                objCD = JSON.parse(data);
            } else {
                alert('No Chargers Found');
                window.location.replace('new_charger_discharger.php');
            }
        }
    });

    $('#txtSearchBatteryBarcode').autocomplete({
        source: objBatteryBarcodes
    });

    $('#btnSearch').click(function () {
        // clearForm();
        getBatteryCharge();
    });

    $('#lstMultipleCharge').change(function () {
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
                getBatteryCharge();
            }
        }
    });

    $('#btnAddCharge').click(function () {
        if ($('#txtCapacity').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').text('Battery Capacity Missing');
            $('#txtBatteryType').focus();
        } else {
            addBatteryCharge();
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
                updateBatteryCharge();
            } else { }
        }
    });

    $('#btnDelete').click(function () {
        if (confirm('Are you sure you want to delete this charge record?')) {
            deleteBatteryCharge();
        } else {

        }
    });

    function getBatteryCharge(selectKey = 0) {
        var barcodeToSearch
        if ($('#txtSearchBatteryBarcode').val()) {
            barcodeToSearch = $('#txtSearchBatteryBarcode').val();
        } else {
            barcodeToSearch = $('#txtBatteryBarcode').val();
        }
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_charge.php',
            data: { BatteryBarcode: barcodeToSearch },
            success: function (data) {
                if (data) {
                    clearForm();
                    showForm();
                    objBatteryCharge = JSON.parse(data);
                    if (objBatteryCharge.length > 1) {
                        $('label[for=lstMultipleCharge], select#lstMultipleCharge').show();
                        $('#MultipleCharge').show();
                        $.each(objBatteryCharge, function (key) {
                            $('#lstMultipleCharge').append(new Option(key + ' - ' + objBatteryCharge[key].Created, key));
                        });
                    } else {
                        $('#MultipleCharge').hide();
                    }
                    selectedKey = selectKey;
                    $('#lstMultipleCharge').val(selectKey);
                    fillForm(selectKey);
                    $('#imgBatteryPhotoFile').attr('src', './battery_type_photo/' + objBatteryCharge[selectKey].BatteryPhotoFile);
                    $('#imgBatteryPhotoFile').attr('alt', + objBatteryCharge[selectKey].BatteryPhotoFile);
                    $('#txtSearchBatteryBarcode').val('');
                    $('#txtSearchBatteryBarcode').focus();
                    $('#divWarning').hide();
                    $('#spanWarning').text('');
                } else {
                    hideForm();
                    $('#divInfo').hide();
                    $('#spanInfo').text('');
                    $('#divWarning').show();
                    $('#spanWarning').text('Barcode Not Found or No Charge Records: ' + barcodeToSearch);
                }
            }
        });
    }

    function updateBatteryCharge() {
        var varBatteryChargeID = objBatteryCharge[selectedKey].BatteryChargeID;
        var varBatteryInitialVoltage= $('#txtBatteryInitialVoltage').val();
        var varBatteryFinalVoltage = $('#txtBatteryFinalVoltage').val();
        var varBatteryInitialTemp = $('#txtBatteryInitialTemp').val();
        var varBatteryHighestTemp = $('#txtBatteryHighestTemp').val();
        var varChargeMinutes = $('#txtChargeMinutes').val();
        $.ajax({
            type: 'POST',
            url: './ajax_php/update_battery_charge.php',
            data: { BatteryChargeID: varBatteryChargeID, BatteryInitialVoltage: varBatteryInitialVoltage, BatteryFinalVoltage: varBatteryFinalVoltage, BatteryInitialTemp: varBatteryInitialTemp, BatteryHighestTemp: varBatteryHighestTemp, ChargeMinutes: varChargeMinutes },
            success: function (data) {
                if (data) {
                    $('#spanInfo').text('Charge Record Updated For Battery: ' + $('#txtBatteryBarcode').val());
                    $('#divInfo').fadeIn('slow', function () {
                        $('#divInfo').delay(2000).fadeOut('slow');
                    });
                    getBatteryCharge();
                } else {
                    alert('Error');
                }
            }
        });
    }

    function deleteBatteryCharge() {
        var varBatteryChargeID = objBatteryCharge[selectedKey].BatteryChargeID;
        $.ajax({
            type: 'POST',
            url: './ajax_php/delete_battery_charge.php',
            data: { BatteryChargeID: varBatteryChargeID },
            success: function (data) {
                if (data) {
                    $('#spanInfo').text('Charge Record Deleted For Battery: ' + $('#txtBatteryBarcode').val());
                    $('#divInfo').fadeIn('slow', function () {
                        $('#divInfo').delay(2000).fadeOut('slow');
                    });
                    getBatteryCharge();
                } else {
                    alert('Error');
                }
            }
        });
    }

    function fillForm(selectedKey) {
        $('#txtBatteryBarcode').val(objBatteryCharge[selectedKey].BatteryBarcode);
        $.each(objCD, function (key, value) {
            if (objCD[key].CDModuleID == objBatteryCharge[selectedKey].CDModuleID) {
                $('#txtCharger').val(objCD[key].Charger);
            }
        });
        $('#txtBatteryInitialVoltage').val(objBatteryCharge[selectedKey].BatteryInitialVoltage);
        $('#txtBatteryFinalVoltage').val(objBatteryCharge[selectedKey].BatteryFinalVoltage);
        $('#txtBatteryInitialTemp').val(objBatteryCharge[selectedKey].BatteryInitialTemp);
        $('#txtBatteryHighestTemp').val(objBatteryCharge[selectedKey].BatteryHighestTemp);
        $('#txtChargeMinutes').val(objBatteryCharge[selectedKey].ChargeMinutes);
        $('#txtCreated').val(objBatteryCharge[selectedKey].Created);
        $('#batteryPanelTitle').text(objBatteryCharge[selectedKey].BatteryTypeList);
    }

    function clearForm() {
        $('#inputForm').find('input:text').val('');
        $('#inputForm').find(':input[type="number"]').val('');
        $('#lstMultipleCharge').val([]);
		$('#lstMultipleCharge').empty();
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

});