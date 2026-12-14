$(document).ready(function () {
	// Need to clear variables and form function
	// Need return msg successfull
	var errorCode = 0;
	var arrayBatteryID = [];
	getFaultCodes();

	$('#btnUpdateBulkFaulty').click(function () {
		updateBulkFaulty();
	});


	function updateBulkFaulty() {
		arrayBatteryID = [];
		errorCode = 0;
		$('#spanWarning').html('');
		$('#spanDanger').html('');
		$('#spanInfo').html('');
		$('#divWarning').hide();
		$('#divDanger').hide();
		$('#divInfo').hide();
		batteryBarcodes = $('#txtBarcodes').val().split('\n');
		if (batteryBarcodes != '') {
			for (var i = 0; i < batteryBarcodes.length; i++) {
				batteryBarcodes[i] = batteryBarcodes[i].replace(/\s/g, ''); // Find replace: white spaces
				getBattery(batteryBarcodes[i]);
			}
			if (errorCode == 0) {
				updateBatteryFaultCode();
			} else {
				$('#divWarning').show();
				$('#divDanger').show();
				$('#divInfo').hide();
				$('#spanDanger').html('Checks Failed. Please fix and retry.');
			}
		} else {
			// Empty
			$('#spanWarning').html('"No Barcodes to Process');
			$('#divWarning').show();
		}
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

	function getBattery(varBatteryBarcode) {
		if (varBatteryBarcode != '') {
			$.ajax({
				type: 'POST',
				url: './ajax_php/get_battery.php',
				data: { BatteryBarcode: varBatteryBarcode },
				async: false,
				success: function (data) {
					if (data) {
						var objData = JSON.parse(data);
						arrayBatteryID.push(objData[0].BatteryID);
					} else {
						$('#spanWarning').append("<br>Battery barcode not found: " + varBatteryBarcode);
						errorCode = 1;
					}
				}
			});
		}
	}

	function updateBatteryFaultCode() {
		var varArrayBatteryID = JSON.stringify(arrayBatteryID);
		var varBatteryFaultCodeID = $('#lstBatterFaultType').val();
		$.ajax({
			type: 'POST',
			url: './ajax_php/update_battery_fault_code_bulk.php',
			data: { ArrayBatteryID: varArrayBatteryID, BatteryFaultCodeID: varBatteryFaultCodeID },
			success: function (data) {
				if (data) {
					$('#spanInfo').append("<br>Successful");
					$('#divInfo').show();
				} else {
					$('#spanWarning').append("<br>Unknown error");
					$('#divWarning').show();
				}
			}
		});
	}

});