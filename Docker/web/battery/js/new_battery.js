$(document).ready(function () {
    var BatteryBarcode = getUrlVars()['BatteryBarcode'];
    $("#txtSearchBatteryType").focus();
    var objBatteryType;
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

    $('#btnSearchBatteryType, #btnAddNewBattery').prop('disabled', true);

    $('#btnSearchBatteryType').click(function () {
        getBatteryTypes();
    });

    $('#btnAddNewBattery').click(function () {
        addBattery();
    });

    $('#txtSearchBatteryType').keyup(function (event) {
        if (!$.trim(this.value).length) {
            $('#btnSearchBatteryType').prop('disabled', true);
        } else {
            if (BatteryBarcode != null) {
                $('#txtBatteryBarcode').val(BatteryBarcode);
                $('#btnAddNewBattery').prop('disabled', false);
                $('#txtBatteryBarcode').focus();
            }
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

    $('#txtBatteryBarcode').keyup(function () {
        if (!$.trim(this.value).length) {
            $('#btnAddNewBattery').prop('disabled', true);
        } else {
            $('#btnAddNewBattery').prop('disabled', false);
            var regNonAlphaNumeric = /^.*[^a-zA-Z0-9].*$/;
            if (regNonAlphaNumeric.test($(this).val())) {
                $('#divWarning').show();
                $('#spanWarning').text('Barcode Contains Non Alpha Numeric Characters: ' + $(this).val());
                $('#btnAddNewBattery').prop('disabled', true);
            } else {
                $('#divWarning').hide();
                $('#spanWarning').text('');
                if (event.keyCode == 13) {
                    addBattery();
                }
            }

        }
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
                            $('#lstBatteryType').append(new Option(objBatteryType[key].BatteryTypeList , key));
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

    function addBattery() {
        var varBatteryTypeID = objBatteryType[selectedKey].BatteryTypeID;
        var varBatteryBarcode = $('#txtBatteryBarcode').val();
        
        $.ajax({
            type: 'POST',
            url: './ajax_php/add_new_battery.php',
            data: { BatteryTypeID: varBatteryTypeID, BatteryBarcode: varBatteryBarcode },
            success: function (data) {
                if (data) {
                    $('#divWarning').show();
                    $('#spanWarning').html(data);
                } else {
                    $('#divWarning').hide();
                    $('#spanWarning').text('');
                    $('#txtBatteryBarcode').value = '';
                    $('#txtBatteryBarcode').focus();
                    $('#spanInfo').text('Battery Added: ' + varBatteryBarcode);
                    $('#divInfo').fadeIn('slow', function () {
                        $('#divInfo').delay(750).fadeOut('slow');
                    });
                }
            }
        });
    }

    function fillForm(key) {
        $('#batteryPanelTitle').text(objBatteryType[key].BatteryTypeList);
        $('#divWarning').hide();
        $('#spanWarning').text('');
        $("#imgBatteryPhotoFile").attr('src', './battery_type_photo/' + objBatteryType[key].BatteryPhotoFile);
        $("#imgBatteryPhotoFile").attr('alt', objBatteryType[key].BatteryPhotoFile);
    }

    function clearForm() {
        $('#lstBatteryType').val([]);
        $('#lstBatteryType').empty();
    }

    function showForm() {
        $('#inputForm').show();
        $('#battery').show();
        $('#panel-title').text("Select Battery Type and Enter Barcode");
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