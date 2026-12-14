$(document).ready(function () {
	$('#inputForm').hide();
	var arrayBarcode = [];
	var arrayMilliAmps = [];
	var arrayMilliOhms = [];
	var arrayLine = [];
	var objCDUnit;
	var objBatteryBarcodes;
	var selectedCDUnit = 0;
	var checkFailed = -1;

	$(document).ajaxSend(function () {
		// if(checkFailed == 0) $('#processing').show();
	});

	$(document).ajaxComplete(function () {
		if ($.active === 1) {
			// $('#processing').hide();
			if (checkFailed == 0) {
				$('#divInfo').show();
				$('#divDanger').hide();
				$('#divWarning').hide();
				$('#spanInfo').html('Checks Passed');
				addBatteryBarcodes();
				if (objBatteryBarcodes) {
					checkFailed = -1;
					$('#spanInfo').html('Battery Discharge Records Added');
				}
			} else if (checkFailed == 1) {
				$('#divWarning').show();
				$('#divDanger').show();
				$('#divInfo').hide();
				$('#spanDanger').html('Checks Failed. Please fix and retry.');
			}
			arrayBarcode = [];
			arrayMilliAmps = [];
			arrayMilliOhms = [];
			arrayLine = [];
		}
	});
	//$('#spanWarning').css('color', 'red');
	getDischarger();

	$('#lstCDUnit').change(function () {
		selectedCDUnit = $(this).find(':selected').val();
	});

	$('#btnAddDischarge').click(function () {
		if (!$("#txtBarcodesDischarge").val()) {
			alert('No Records to Add');
		} else {
			processDiscahrge();
		}
	});

	function processDiscahrge() {
		$('#spanWarning').html('');
		$('#spanInfo').html('');
		checkFailed = 0;
		var indexArray = 0;
		batteryDischarge = $('#txtBarcodesDischarge').val().split('\n');
		for (var i = 0; i < batteryDischarge.length; i++) {
			batteryDischarge[i] = batteryDischarge[i].replace(/\s/g, ''); // Find replace: white spaces
			dischargeRecord = batteryDischarge[i].split(',');
			if (dischargeRecord.length == 3) {

				if (checkDuplicateBarcode(dischargeRecord[0])) {
					$('#spanWarning').append('<br>Duplicate Barcode on line: ' + (i + 1) + ' Barcode: ' + dischargeRecord[0]);
					checkFailed = 1;
				} else {
					arrayLine[indexArray] = i + 1;
					arrayBarcode[indexArray] = dischargeRecord[0];
				}

				arrayLine[indexArray] = i + 1;
				arrayBarcode[indexArray] = dischargeRecord[0];
				if (!isInt(dischargeRecord[1])) {
					$('#spanWarning').append('<br>MilliAmps is not an Integer on line: ' + (i + 1) + ' Barcode: ' + dischargeRecord[0]);
					checkFailed = 1;
				} else {
					arrayMilliAmps[indexArray] = dischargeRecord[1];
				}
				if (!isInt(dischargeRecord[2])) {
					$('#spanWarning').append('<br>MilliOhms is not an Integer on line: ' + (i + 1) + ' Barcode: ' + dischargeRecord[0]);
					checkFailed = 1;
				} else {
					arrayMilliOhms[indexArray] = dischargeRecord[2];
				}
				indexArray++;
			} else if (dischargeRecord.length == 2) {
				arrayLine[indexArray] = i + 1;
				arrayBarcode[indexArray] = dischargeRecord[0];
				if (!isInt(dischargeRecord[1])) {
					$('#spanWarning').append('<br>MilliAmps is not an Integer on line: ' + (i + 1) + ' Barcode: ' + dischargeRecord[0]);
					checkFailed = 1;
				} else {
					arrayMilliAmps[indexArray] = dischargeRecord[1];
					arrayMilliOhms[indexArray] = 0;
				}
				indexArray++;
			} else if (dischargeRecord.length == 1) {
				if (batteryDischarge[i] != '') {
					$('#spanWarning').append('<br>No discharge on line: ' + (i + 1) + ' Barcode: ' + batteryDischarge[i]);
					checkFailed = 1;
				} else {
					// Empty - nothing to do here
				}
			} else if (dischargeRecord.length > 3) {
				$('#spanWarning').append('<br>Too many arguments on line: ' + (i + 1));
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
		var batteryMilliAmps = JSON.stringify(arrayMilliAmps);
		var batteryMilliOhms = JSON.stringify(arrayMilliOhms);
		var CDModuleID = objCDUnit[selectedCDUnit].CDModuleID;
		$.ajax({
			type: 'POST',
			url: './ajax_php/add_bulk_battery_discharge.php',
			data: { BatteryBarcodes: batteryBarcodes, BatteryMilliAmps: batteryMilliAmps, BatteryMilliOhms: batteryMilliOhms, CDModuleID: CDModuleID },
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

	function getDischarger() {
		$.ajax({
			type: 'GET',
			url: './ajax_php/get_discharger_unit.php',
			success: function (data) {
				if (data) {
					objCDUnit = JSON.parse(data);
					if (objCDUnit.length >= 1) {
						$.each(objCDUnit, function (key, value) {
							$('#lstCDUnit').append(new Option(objCDUnit[key].Discharger, key));
						});
					}

				} else {
					alert("No Dischargers Found");
					window.location.replace("new_charger_discharger.php");
				}
			}
		});
	}

	function isInt(value) {
		return !isNaN(value) && parseInt(Number(value)) == value && !isNaN(parseInt(value, 10));
	}
});