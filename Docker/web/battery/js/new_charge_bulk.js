$(document).ready(function () {
	$('#inputForm').hide();
	var arrayBarcode = [];
	var arrayBatteryInitialVoltage = [];
	var arrayBatteryFinalVoltage = [];
	var arrayChargeMinutes = [];
	var arrayBatteryInitialTemp = [];
	var arrayBatteryHighestTemp = [];
	var arrayLine = [];
	var objCDUnit;
	var objBatteryBarcodes;
	var selectedCDUnit = 0;
	var checkFailed = -1;

	$(document).ajaxSend(function () {
		if (checkFailed == 0) $('#processing').show();
	});

	$(document).ajaxComplete(function () {
		if ($.active === 1) {
			if (checkFailed == 0) {
				$('#divInfo').show();
				$('#divDanger').hide();
				$('#divWarning').hide();
				$('#spanInfo').html('Checks Passed');
				addBatteryBarcodes();
				if (objBatteryBarcodes) {
					checkFailed = -1;
					$('#spanInfo').html('Battery Charge Records Added');
				}
			} else if (checkFailed == 1) {
				$('#divWarning').show();
				$('#divDanger').show();
				$('#divInfo').hide();
				$('#spanDanger').html('Checks Failed. Please fix and retry.');
			}
			arrayBarcode = [];
			arrayBatteryInitialVoltage = [];
			arrayBatteryFinalVoltage = [];
			arrayChargeMinutes = [];
			arrayBatteryInitialTemp = [];
			arrayBatteryHighestTemp = [];
			arrayLine = [];
		}
	});

	$.ajax({
		type: 'GET',
		url: './ajax_php/get_charger_unit.php',
		success: function (data) {
			if (data) {
				objCDUnit = JSON.parse(data);
				if (objCDUnit.length >= 1) {
					$.each(objCDUnit, function (key, value) {
						$('#lstCDUnit').append(new Option(objCDUnit[key].Charger, key));
					});
				}
			} else {
				alert("No Chargers Found");
				window.location.replace("new_charger_discharger.php");
			}
		}
	});

	$('#lstCDUnit').change(function () {
		selectedCDUnit = $(this).find(':selected').val();
	});

	$('#btnAddCharge').click(function () {
		if (!$("#txtBarcodesCharge").val()) {
			$('#divInfo').hide();
			$('#divDanger').hide();
			$('#divWarning').show();
			$('#spanWarning').html('No Records to Add');
		} else {
			processCharge();
		}
	});

	function processCharge() {
		$('#spanWarning').html('');
		checkFailed = 0;
		var indexArray = 0;
		batteryCharge = $('#txtBarcodesCharge').val().split('\n');
		for (var i = 0; i < batteryCharge.length; i++) {
			batteryCharge[i] = batteryCharge[i].replace(/\s/g, ''); // Find replace: white spaces
			chargeRecord = batteryCharge[i].split(',');
			if (chargeRecord.length == 6) {
				if (checkDuplicateBarcode(chargeRecord[0])) {
					$('#spanWarning').append('<br>Duplicate Barcode on line: ' + (i + 1) + ' Barcode: ' + chargeRecord[0]);
					checkFailed = 1;
				} else {
					arrayLine[indexArray] = i + 1;
					arrayBarcode[indexArray] = chargeRecord[0];
					if (!isNaN(chargeRecord[1])) {
						arrayBatteryInitialVoltage[indexArray] = chargeRecord[1];
					} else {
						$('#spanWarning').append('<br>Initial Voltage is not a Numeric Value on line: ' + (i + 1) + ' Barcode: ' + chargeRecord[0]);
						checkFailed = 1;
					}
					if (!isNaN(chargeRecord[2])) {
						arrayBatteryFinalVoltage[indexArray] = chargeRecord[2];
					} else {
						$('#spanWarning').append('<br>Final Voltage is not a Numeric Value on line: ' + (i + 1) + ' Barcode: ' + chargeRecord[0]);
						checkFailed = 1;
					}
					if (!isNaN(chargeRecord[3])) {
						arrayChargeMinutes[indexArray] = chargeRecord[3];
					} else {
						$('#spanWarning').append('<br>Charge Minutes is not a Numeric Value on line: ' + (i + 1) + ' Barcode: ' + chargeRecord[0]);
						checkFailed = 1;
					}
					if (!isNaN(chargeRecord[4])) {
						arrayBatteryInitialTemp[indexArray] = chargeRecord[4];
					} else {
						$('#spanWarning').append('<br>Initial Temp is not a Numeric Value on line: ' + (i + 1) + ' Barcode: ' + chargeRecord[0]);
						checkFailed = 1;
					}
					if (!isNaN(chargeRecord[5])) {
						arrayBatteryHighestTemp[indexArray] = chargeRecord[5];
					} else {
						$('#spanWarning').append('<br>Highest Temp is not a Numeric Value on line: ' + (i + 1) + ' Barcode: ' + chargeRecord[0]);
						checkFailed = 1;
					}
				}
				indexArray++;
			} else if (chargeRecord.length == 1) {
				if (batteryCharge[i] != '') {
					$('#spanWarning').append('<br>Too few arguments on line: ' + (i + 1));
					checkFailed = 1;
				} else {
					checkFailed = 0; // Empty Line Skip
				}
			} else if (chargeRecord.length > 6) {
				$('#spanWarning').append('<br>Too many arguments on line: ' + (i + 1));
				checkFailed = 1;
			} else if (chargeRecord.length < 6) {
				$('#spanWarning').append('<br>Too few arguments on line: ' + (i + 1));
				checkFailed = 1;
			}
		}
		checkBatteryBarcode(arrayBarcode);
	}

	function checkDuplicateBarcode(batteryBarcode) {
		var output = 0;
		for (var i = 0; i < arrayBarcode.length; i++) {
			if (arrayBarcode[i] == batteryBarcode) {
				output = 1;
			}
		}
		if (output == 1) {
			return true;
		} else {
			return false;
		}
	}

	function addBatteryBarcodes() {
		var batteryBarcodes = JSON.stringify(arrayBarcode);
		var CDModuleID = objCDUnit[selectedCDUnit].CDModuleID;
		var batteryInitialVoltage = JSON.stringify(arrayBatteryInitialVoltage);
		var batteryFinalVoltage = JSON.stringify(arrayBatteryFinalVoltage);
		var chargeMinutes = JSON.stringify(arrayChargeMinutes);
		var batteryInitialTemp = JSON.stringify(arrayBatteryInitialTemp);
		var batteryHighestTemp = JSON.stringify(arrayBatteryHighestTemp);
		$.ajax({
			type: 'POST',
			url: './ajax_php/add_bulk_battery_charge.php',
			data: { BatteryBarcodes: batteryBarcodes, CDModuleID: CDModuleID, BatteryInitialVoltage: batteryInitialVoltage, BatteryFinalVoltage: batteryFinalVoltage, ChargeMinutes: chargeMinutes, BatteryInitialTemp: batteryInitialTemp, BatteryHighestTemp: batteryHighestTemp },
			success: function (data) {
				if (data) {
					objBatteryBarcodes = JSON.parse(data);
					$.each(objBatteryBarcodes, function (key, value) {
						$('#spanWarning').append('<br>' + value);
					});
				} else {
				}
			}
		});
	}

	function checkBatteryBarcode() {
		var batteryBarcodes = JSON.stringify(arrayBarcode);
		$.ajax({
			type: 'POST',
			url: './ajax_php/get_bulk_battery_barcode.php',
			data: { BatteryBarcodes: batteryBarcodes },
			success: function (data) {
				if (data) {
					objAddBatteries = JSON.parse(data);
					$.each(objAddBatteries, function (key, value) {
						if (value == 0) {
							$('#spanWarning').append('<br>Battery does not exists on line: ' + (arrayLine[key]) + ' Barcode: ' + arrayBarcode[key]);
							checkFailed = 1;
						}

					});
				} else {
				}
			}
		});
	}
});