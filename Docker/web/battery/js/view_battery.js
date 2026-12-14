$(document).ready(function () {
	hideForm();
	$("#txtSearchBatteryBarcode").focus();
	$('#btnSearch').prop('disabled', true);
	$('#btnViewPack').prop('disabled', true);
	var batteryPackID = "";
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

	$("#txtSearchBatteryBarcode").autocomplete({
		source: objBatteryBarcodes
	});

	$("#btnSearch").click(function () {
		clearForm();
		getBattery();
	});

	$("#btnViewPack").click(function () {
		window.location = "./view_battery_pack.php?BatteryPackID=" + batteryPackID;
	});
	$("#btnNewBattery").click(function () {
		window.location = './new_battery.php';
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

	function getBattery() {
		$('#btnViewPack').prop('disabled', true);
		var barcodeToSearch = $("#txtSearchBatteryBarcode").val();
		$.ajax({
			type: "POST",
			url: "./ajax_php/get_battery.php",
			data: { BatteryBarcode: barcodeToSearch },
			success: function (data) {
				if (data) {
					showForm();
					var obj = $.parseJSON(data);
					$.each(obj, function () {
						$('#txtBatteryBarcode').val(this['BatteryBarcode']);
						$('#txtBatteryFaultType').val(this['BatteryFaultType']);
						$('#txtCapacity').val(this['Capacity']);
						$('#txtMilliOhms').val(this['MilliOhms']);
						$('#txtBatteryType').val(this['BatteryType']);
						$('#txtBatteryBrand').val(this['BatteryBrand']);
						$('#txtBatteryModel').val(this['BatteryModel']);
						$('#txtBatteryColour').val(this['BatteryColour']);
						$('#txtBatteryRingColour').val(this['BatteryRingColour']);
						$('#txtBatteryRatedCapacity').val(this['BatteryRatedCapacity']);
						$('#txtBatteryCutOffVoltage').val(this['BatteryCutOffVoltage']);
						$("#imgBatteryPhotoFile").attr("src", './battery_type_photo/' + this['BatteryPhotoFile']);
						$("#imgBatteryPhotoFile").attr("alt", this['BatteryPhotoFile']);
						$('#txtBatteryPackID').val(this['BatteryPackID']);
						$('#batteryPanelTitle').text(this['BatteryTypeList']);
						batteryPackID = this['BatteryPackID'];
						if (batteryPackID !== null) $('#btnViewPack').prop('disabled', false);
					});
					$("#txtSearchBatteryBarcode").val('');
					$("#txtSearchBatteryBarcode").focus();
				} else {
					alert("Barcode Not Found: " + barcodeToSearch);
					clearForm();
					hideForm();
					$('#txtSearchBatteryBarcode').val('');
					$('#txtSearchBatteryBarcode').focus();
				}
			}
		});
	}

	function clearForm() {
		$('#inputForm').find('input:text').val('');
		$("#imgBatteryPhotoFile").attr("src", './battery_type_photo/blank.jpg');
		$("#imgBatteryPhotoFile").attr("alt", 'blank');
	}

	function showForm() {
		$('#inputForm').show();
		$('#battery').show();
		$('#panel-title').text("Battery Details");
	}

	function hideForm() {
		$('#inputForm').hide();
		$('#battery').hide();
		$('#panel-title').text("Enter Barcode");
	}

});