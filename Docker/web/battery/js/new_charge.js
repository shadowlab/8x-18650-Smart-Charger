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
		url: './ajax_php/get_charger_unit.php',
		success: function (data) {
			if (data) {
				objCD = JSON.parse(data);
				if (objCD.length >= 1) {
					$.each(objCD, function (key, value) {
						$('#lstCDUnit').append(new Option(objCD[key].Charger, key));
					});
				}
			} else {
				alert("No Chargers Found");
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

	$('#txtBatteryInitialVoltage, #txtBatteryFinalVoltage, #txtBatteryInitialTemp, #txtBatteryHighestTemp, #txtChargeMinutes').keyup(function () {
		if (event.keyCode == 13) {
			$("#btnAddCharge").click();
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

	$('#btnAddCharge').click(function () {
		if ($('#txtBatteryInitialVoltage').val() == '') {
			$('#divWarning').show();
			$('#spanWarning').text('Battery Initial Voltage Missing');
		} else {
			addBatteryCharge();
		}
	});

	function addBatteryCharge() {
		var selectedCD = $('#lstCDUnit').find(':selected').val();
		var varBatteryID = objBattery[0].BatteryID;
		var varCDModuleID = objCD[selectedCD].CDModuleID;
		var varBatteryInitialVoltage = $('#txtBatteryInitialVoltage').val();
		var varBatteryFinalVoltage = $('#txtBatteryFinalVoltage').val();
		var varBatteryInitialTemp = $('#txtBatteryInitialTemp').val();
		var varBatteryHighestTemp = $('#txtBatteryHighestTemp').val();
		var varChargeMinutes = $('#txtChargeMinutes').val();
		$.ajax({
			type: 'POST',
			url: './ajax_php/add_battery_charge.php',
			data: { BatteryID: varBatteryID, CDModuleID: varCDModuleID, BatteryInitialVoltage: varBatteryInitialVoltage, BatteryFinalVoltage: varBatteryFinalVoltage, BatteryInitialTemp: varBatteryInitialTemp, BatteryHighestTemp: varBatteryHighestTemp, ChargeMinutes: varChargeMinutes },
			success: function (data) {
				if (data) {
					$('#divWarning').show();
					$('#spanWarning').html(data);
				} else {
					$('#divWarning').hide();
					$('#spanWarning').text('');
					$('#txtSearchBatteryBarcode').focus();
					$('#spanInfo').text('Charge Record Added For Battery: ' + $('#txtSearchBatteryBarcode').val());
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