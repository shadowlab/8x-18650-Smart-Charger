$(document).ready(function () {
	hideForm();
	$("#txtSearchBatteryBarcode").focus();
	$('#btnSearch').prop('disabled', true);
	var objCD = [];
	var objBattery = [];
	var objBatteryBarcodes = [];

	$.ajax({
		type: 'GET',
		url: './ajax_php/get_battery_barcodes.php',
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
				if (objCD.length >= 1) {
					$.each(objCD, function (key, value) {
						$('#lstDischarger').append(new Option(objCD[key].Discharger, key));
					});
				}
			} else {
				alert("No Dischargers Found");
				window.location.replace("new_charger_discharger.php");
			}
		}
	});

	$("#txtSearchBatteryBarcode").autocomplete({
		source: objBatteryBarcodes
	});

	$("#btnSearch").click(function () {
		clearForm();
		getBattery();
	});

	$('#txtCapacity, #txtMilliOhms, #txtBatteryInitialTemp, #txtBatteryHighestTemp, #txtDischargeMinutes').keyup(function() {
		if(event.keyCode == 13)
		{
			$("#btnAddDischarge").click();
		}	
	});	


	$('#txtSearchBatteryBarcode').keyup(function () {
		if (!$.trim(this.value).length) {
			$('#btnSearch').prop('disabled', true);
		} else {
			$('#btnSearch').prop('disabled', false);
			if (event.keyCode == 13) {
				clearForm();
				getBattery();
			}
		}
	});

	$('#btnAddDischarge').click(function () {
		if ($('#txtCapacity').val() == '') {
			$('#divWarning').show();
			$('#spanWarning').text('Battery Capacity Missing');
		} else {
			addBatteryDischarge();
		}
	});

	function addBatteryDischarge() {
		var selectedCD = $('#lstDischarger').find(':selected').val();
		var varBatteryID = objBattery[0].BatteryID;
		var varCDModuleID = objCD[selectedCD].CDModuleID;
		var varCapacity = $('#txtCapacity').val();
		var varMilliOhms = $('#txtMilliOhms').val();
		var varBatteryInitialTemp = $('#txtBatteryInitialTemp').val();
		var varBatteryHighestTemp = $('#txtBatteryHighestTemp').val();
		var varDischargeMinutes = $('#txtDischargeMinutes').val();
		$.ajax({
			type: 'POST',
			url: './ajax_php/add_battery_discharge.php',
			data: { BatteryID: varBatteryID, CDModuleID: varCDModuleID, Capacity: varCapacity, MilliOhms: varMilliOhms, BatteryInitialTemp: varBatteryInitialTemp, BatteryHighestTemp: varBatteryHighestTemp, DischargeMinutes: varDischargeMinutes },
			success: function (data) {
				if (data) {
					$('#divWarning').show();
					$('#spanWarning').html(data);
				} else {
					$('#divWarning').hide();
					$('#spanWarning').text('');
					$('#txtSearchBatteryBarcode').focus();
					$('#spanInfo').text('Discharge Record Added For Battery: ' + $('#txtSearchBatteryBarcode').val());
					$('#divInfo').fadeIn('slow', function () {
						$('#divInfo').delay(1000).fadeOut('slow');
					});
					clearForm();
					hideForm();
					$('#txtSearchBatteryBarcode').val('');
				}
			}
		});
	}

	function getBattery() {
		var barcodeToSearch = $('#txtSearchBatteryBarcode').val();
		$.ajax({
			type: 'POST',
			url: './ajax_php/get_battery.php',
			data: { BatteryBarcode: barcodeToSearch },
			success: function (data) {
				if (data) {
					objBattery = JSON.parse(data);
					showForm();
					$("#txtCapacity").focus();
					$('#divWarning').hide();
					$('#spanWarning').text('');
				} else {
					hideForm();
					$('#divWarning').show();
					$('#spanWarning').text("Battery Barcode Not Found: " + barcodeToSearch);
				}
			}
		});
	}

	function clearForm() {
		$('#inputForm').find(':input[type="number"]').val('');
	}

	function showForm() {
		$('#inputForm').show();
	}

	function hideForm() {
		$('#inputForm').hide();
	}

});