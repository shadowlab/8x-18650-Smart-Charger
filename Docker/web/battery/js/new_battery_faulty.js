$(document).ready(function () {
    $("#txtSearchBatteryType").focus();
    $('#btnSearchBatteryType').prop('disabled', true);
    var selectedKey = 0;
    var objBatteryType;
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

    $('#lstBatteryType').change(function () {
        selectedKey = $(this).find(':selected').val();
        fillForm(selectedKey);
    });

    $('#txtSearchBatteryType').keyup(function (event) {
        if (!$.trim(this.value).length) {
            $('#btnSearchBatteryType').prop('disabled', true);
        } else {
            $('#btnSearchBatteryType').prop('disabled', false);
            if (event.keyCode == 13) {
                $("#btnSearchBatteryType").click();
            }
        }
    });

    $('#btnSearchBatteryType').click(function () {
        getBatteryTypes();
    });

    $('#btnAddNewFaultyBattery').click(function () {
        addNewFaultyBattery();
    });

    $('#txtQuantity').keyup(function (event) {
        if ($('#txtQuantity').val() == '') {
            $('#divWarning').show();
            $('#spanWarning').html('Quantity has an empty value');
            //$('#QuantityMessage').html('Empty').css('color', 'red');
            $('#btnAddNewFaultyBattery').prop('disabled', true);
        } else {
            $('#divWarning').hide();
            $('#spanWarning').text('');
            $('#btnAddNewFaultyBattery').prop('disabled', false);
            if (!$.isNumeric($('#txtQuantity').val())) {
                //$('#QuantityMessage').html('Numeric value only').css('color', 'red');
                $('#divWarning').show();
                $('#spanWarning').html('Quantity Numeric value only');
                $('#btnAddNewFaultyBattery').prop('disabled', true);
            } else {
               // $('#QuantityMessage').html('');
               $('#divWarning').hide();
               $('#spanWarning').text('');
                $('#btnAddNewFaultyBattery').prop('disabled', false);
            }
        }
    });

    function addNewFaultyBattery() {
        var varBatteryID = objBatteryType[selectedKey].BatteryTypeID;
        var varBatteryQuantity = $('#txtQuantity').val();
        var varBatteryFaultCodeID = $('#lstBatterFaultType').val();
        $.ajax({
            type: 'POST',
            url: './ajax_php/add_new_faulty_battery.php',
            data: { BatteryTypeID: varBatteryID, BatteryQuantity: varBatteryQuantity, BatteryFaultCodeID: varBatteryFaultCodeID },
            success: function (data) {
                if (data) {
                    alert(data);
                } else {
                    hideForm();
                    clearForm();
                    varBatteryType = $('#lstBatteryType option:selected').text();
                    varBatterFaultType = $('#lstBatterFaultType option:selected').text();
                    $('#spanInfo').text('Added: ' + varBatteryQuantity + ' new Faulty. Battery Type: ' + varBatteryType + ' Fault Type: ' + varBatterFaultType);
                    $('#divInfo').show();
                    $('#divInfo').fadeIn('slow', function () {
                        $('#divInfo').delay(4000).fadeOut('slow');
                    });
                    
                }
            }
        });
    }

    function getBatteryTypes() {
        var searchBatteryType = $('#txtSearchBatteryType').val();
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_type.php',
            data: { BatteryType: searchBatteryType },
            success: function (data) {
                if (data) {
                    getFaultCodes();
                    showForm();
                    clearForm();
                    objBatteryType = JSON.parse(data);
                    if (objBatteryType.length >= 1) {
                        $.each(objBatteryType, function (key, value) {
                            $('#lstBatteryType').append(new Option(objBatteryType[key].BatteryTypeList, key));
                        });
                    }
                    selectedKey = 0;
                    fillForm(selectedKey)
                } else {
                    $('#divWarning').show();
                    $('#spanWarning').html('Battery Type Not Found: ' + searchBatteryType);
                    hideForm();
                    //alert('Battery Type Not Found: ' + searchBatteryType);
                }
            }
        });
    }

    function getFaultCodes() {
        $.ajax({
            type: 'GET',
            url: './ajax_php/get_fault_codes.php',
            success: function (data) {
                if (data) {
                    objFaultCodes = JSON.parse(data);
                    if (objFaultCodes.length >= 1) {
                        $.each(objFaultCodes, function (key, value) {
                            $('#lstBatterFaultType').append(new Option(objFaultCodes[key].BatteryFaultType, objFaultCodes[key].BatteryFaultCodeID));
                        });
                    }
                } else {

                }
            }
        });
    }


    function fillForm(key)
	{
		$('#batteryPanelTitle').text(objBatteryType[key].BatteryTypeList);
		$("#imgBatteryPhotoFile").attr("src", './battery_type_photo/' + objBatteryType[key].BatteryPhotoFile);
		$("#imgBatteryPhotoFile").attr("alt", objBatteryType[key].BatteryPhotoFile);
	}

    function showForm() {
        $('#inputForm').show();
        $('#battery').show();
    }

    function hideForm() {
        $('#inputForm').hide();
        $('#battery').hide();
    }

    function clearForm() {
        $('#txtSearchBatteryType').val('');
        $('#lstBatteryType').val([]);
        $('#lstBatteryType').empty();
        $('#lstBatterFaultType').val([]);
        $('#lstBatterFaultType').empty();
        $('#txtQuantity').val("1");
        $('#divWarning').hide();
		$('#spanWarning').text('');
		$('#divInfo').hide();
		$('#spanInfo').text('');
    }
});