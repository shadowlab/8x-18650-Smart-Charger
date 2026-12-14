$(document).ready(function () {
	hideForm();
	$('#txtSearchBatteryBarcode').focus();
	$('#btnSearch').prop('disabled', true);
	$('#btnChangeBarcode').prop('disabled', true);

	var objBatteryBarcodes = [];
	var objBatteryNoBarcodes = [];
	var objBatteryNoBarcodesData = [];
	var objBatteryType = [];
	var objBattery = [];
	var objBatteryTypeAll = [];
	var selectedKey = 0;

	$.ajax({
		type: 'GET',
		url: './ajax_php/get_battery_barcodes.php',
		success: function (data) {
			if (data) {
				//console.log(data);
				var objBatteryBarcodesData = JSON.parse(data);
				if (objBatteryBarcodesData.length >= 1) {
					$.each(objBatteryBarcodesData, function (key, value) {
						if (objBatteryBarcodesData[key].BatteryBarcode) objBatteryBarcodes.push(objBatteryBarcodesData[key].BatteryBarcode);
					});
				}
			} else {
			}
		}
	});


	$('#btnViewAllNoBarcode').click(function () {
		$('#divSearchBatteryBarcode').hide();
		$('#divFaultyBattery').show();
		$.ajax({
			type: 'GET',
			url: './ajax_php/get_battery_all_no_barcodes.php',
			success: function (data) {
				if (data) {
					objBatteryNoBarcodesData = JSON.parse(data);
					// console.log(objBatteryNoBarcodesData);
					if (objBatteryNoBarcodesData.length >= 1) {
						$.each(objBatteryNoBarcodesData, function (key, value) {
							if (objBatteryNoBarcodesData[key].BatteryNoBarcode) objBatteryNoBarcodes.push(objBatteryNoBarcodesData[key].BatteryNoBarcode);
						});
						$('#txtListBatteryFaulty').autocomplete({
							source: objBatteryNoBarcodes
						});
						$('#txtListBatteryFaulty').keyup(function (event) {
							if (!$.trim(this.value).length) {
								$('#btnEditBatteryNoBarcode').prop('disabled', true);
							} else {
								$('#btnEditBatteryNoBarcode').prop('disabled', false);
								if (event.keyCode == 13) {
									getBatteryNoBarcode();
								}
							}
						});
						$('#btnEditBatteryNoBarcode').prop('disabled', true);
						$('#btnViewAllNoBarcode').hide();
						$('#panel-title').text('Search for a Battery with no Barcode');
					}
				} else {
				}
			}
		});
	});

	function getBatteryNoBarcode() {
		var batteryNoBarcode = $('#txtListBatteryFaulty').val();
		var batteryNoBarcodeID = -1;
		$.each(objBatteryNoBarcodesData, function (key) {
			if (objBatteryNoBarcodesData[key].BatteryNoBarcode == batteryNoBarcode) {
				batteryNoBarcodeID = objBatteryNoBarcodesData[key].BatteryID;
				return false;
			}
		});
		if (batteryNoBarcodeID !== -1) {
			// alert('Found:' + batteryNoBarcodeID);
			$.ajax({
				type: 'POST',
				url: './ajax_php/get_battery_id.php',
				data: { BatteryID: batteryNoBarcodeID },
				success: function (data) {
					if (data) {
						// console.log(data);
						showForm();
						objBattery = $.parseJSON(data);
						$.each(objBattery, function () {
							$('#txtBatteryBarcode').val(this['BatteryBarcode']);
							$('#txtBatteryFaultType').val(this['BatteryFaultType']);
							$('#txtCapacity').val(this['Capacity']);
							$('#txtMilliOhms').val(this['MilliOhms']);
							$('#txtBatteryType').val(this['BatteryTypeList']);
							$('#imgBatteryPhotoFile').attr('src', './battery_type_photo/' + this['BatteryPhotoFile']);
							$('#imgBatteryPhotoFile').attr('alt', this['BatteryPhotoFile']);
							$('#txtBatteryPackID').val(this['BatteryPackID']);
							$('#batteryPanelTitle').text(this['BatteryTypeList']);
							if (this['BatteryPackID'] == null) {
								$('#btnViewPack').prop('disabled', true);
							} else {
								$('#btnViewPack').prop('disabled', false);
							}
							if (this['Capacity'] == null) {
								$('#btnEditCapacity').prop('disabled', true);
							} else {
								$('#btnEditCapacity').prop('disabled', false);
							}
							if (this['MilliOhms'] == null) {
								$('#btnEditMilliOhms').prop('disabled', true);
							} else {
								$('#btnEditMilliOhms').prop('disabled', false);
							}
						});
						$('#txtSearchBatteryBarcode').val('');
						$('#txtSearchBatteryBarcode').focus();
					} else {
						alert('Barcode Not Found: ' + barcodeToSearch);
						clearForm();
						hideForm();
						$('#txtSearchBatteryBarcode').val('');
						$('#txtSearchBatteryBarcode').focus();
					}
				}
			});
		} else {
			alert('Battery Not Found in List');
		}
	}


	$('#txtSearchBatteryBarcode').autocomplete({
		source: objBatteryBarcodes
	});

	$('#btnSearch').click(function () {
		clearForm();
		getBattery();
	});

	$('#btnEditBatteryNoBarcode').click(function () {
		getBatteryNoBarcode();
	});


	$('#btnViewPack').click(function () {
		window.location = './view_battery_pack.php?BatteryPackID=' + objBattery[0].BatteryPackID;
	});

	$('#btnChangeFault').click(function () {
		if (!objBattery[0].BatteryBarcode) {
			window.location = 'update_battery_faulty.php?BatteryID=' + objBattery[0].BatteryID;
		} else {
			window.location = 'update_battery_faulty.php?BatteryBarcode=' + objBattery[0].BatteryBarcode;
		}
	});

	$('#btnEditCapacity, #btnEditMilliOhms').click(function () {
		window.location = 'edit_discharge.php?BatteryBarcode=' + objBattery[0].BatteryBarcode;
	});

	$('#btnChangeType').click(function () {
		$('#ChangeFault, #EditCapacity, #EditMilliOhms, #ViewPack, #btnChangeType').hide();
		$('#ChangeType, #btnSaveType').show();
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
	});

	$("#txtSearchBatteryType").autocomplete({
		source: objBatteryTypeAll
	});

	$('#btnSearchBatteryType').click(function () {
		getBatteryTypes();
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
				getBatteryTypes();
			}
		}
	});

	$('#btnSaveType').click(function () {
		// console.log(objBatteryType[selectedKey].BatteryTypeID);
		// console.log(objBattery[0].BatteryID);
		updateBatteryType();
	});

	function getBatteryTypes() {
		var searchBatteryType = $('#txtSearchBatteryType').val();
		$.ajax({
			type: 'POST',
			url: './ajax_php/get_battery_type.php',
			data: { BatteryType: searchBatteryType },
			success: function (data) {
				if (data) {
					$('#lstBatteryType').val([]);
					$('#lstBatteryType').empty();
					$('#ListBatteryType').show();
					objBatteryType = JSON.parse(data);
					if (objBatteryType.length >= 1) {
						$.each(objBatteryType, function (key, value) {
							$('#lstBatteryType').append(new Option(objBatteryType[key].BatteryTypeList, key));
						});
					}
					selectedKey = 0;
					fillForm(selectedKey);
					$('#btnSaveType').prop('disabled', false);
				} else {
					$('#divWarning').show();
					$('#spanWarning').text('Battery Type Not Found: ' + searchBatteryType);
				}
			}
		});
	}

	$('#btnChangeBarcode').click(function () {
		updateBatteryBarcode();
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
	$('#txtBatteryBarcode').keyup(function () {
		if (!$.trim(this.value).length) {
			$('#btnChangeBarcode').prop('disabled', true);
		} else {
			$('#btnChangeBarcode').prop('disabled', false);
			if (event.keyCode == 13) {
				updateBatteryBarcode();
			}
		}
	});

	function getBattery(barcodeToSearch = '') {
		if (barcodeToSearch == '') {
			barcodeToSearch = $('#txtSearchBatteryBarcode').val();
		}
		$.ajax({
			type: 'POST',
			url: './ajax_php/get_battery.php',
			data: { BatteryBarcode: barcodeToSearch },
			success: function (data) {
				if (data) {
					showForm();
					objBattery = $.parseJSON(data);
					$.each(objBattery, function () {
						$('#txtBatteryBarcode').val(this['BatteryBarcode']);
						$('#txtBatteryFaultType').val(this['BatteryFaultType']);
						$('#txtCapacity').val(this['Capacity']);
						$('#txtMilliOhms').val(this['MilliOhms']);
						$('#txtBatteryType').val(this['BatteryTypeList']);
						$('#imgBatteryPhotoFile').attr('src', './battery_type_photo/' + this['BatteryPhotoFile']);
						$('#imgBatteryPhotoFile').attr('alt', this['BatteryPhotoFile']);
						$('#txtBatteryPackID').val(this['BatteryPackID']);
						$('#batteryPanelTitle').text(this['BatteryTypeList']);
						if (this['BatteryPackID'] == null) {
							$('#btnViewPack').prop('disabled', true);
						} else {
							$('#btnViewPack').prop('disabled', false);
						}
						if (this['Capacity'] == null) {
							$('#btnEditCapacity').prop('disabled', true);
						} else {
							$('#btnEditCapacity').prop('disabled', false);
						}
						if (this['MilliOhms'] == null) {
							$('#btnEditMilliOhms').prop('disabled', true);
						} else {
							$('#btnEditMilliOhms').prop('disabled', false);
						}
					});
					$('#txtSearchBatteryBarcode').val('');
					$('#txtSearchBatteryBarcode').focus();
				} else {
					alert('Barcode Not Found: ' + barcodeToSearch);
					clearForm();
					hideForm();
					$('#txtSearchBatteryBarcode').val('');
					$('#txtSearchBatteryBarcode').focus();
				}
			}
		});
	}

	function updateBatteryBarcode() {
		var varNewbatteryBarcode = $('#txtBatteryBarcode').val();
		var varBatteryID = objBattery[0].BatteryID;
		$.ajax({
			type: 'POST',
			url: './ajax_php/update_battery_barcode.php',
			data: { BatteryID: varBatteryID, NewBatteryBarcode: varNewbatteryBarcode },
			success: function (data) {
				if (data) {
					$('#divWarning').show();
					$('#spanWarning').html(data);
				} else {
					$('#divWarning').hide();
					$('#spanWarning').text('');
					$('#txtBatteryBarcode').value = '';
					$('#txtBatteryBarcode').focus();
					$('#spanInfo').text('Battery Barcode Changed To: ' + varNewbatteryBarcode);
					$('#divInfo').fadeIn('slow', function () {
						$('#divInfo').delay(4000).fadeOut('slow');
					});
				}
			}
		});
	}

	function updateBatteryType() {
		var varBatteryTypeID = objBatteryType[selectedKey].BatteryTypeID;
		var varBatteryID = objBattery[0].BatteryID;
		$.ajax({
			type: 'POST',
			url: './ajax_php/update_battery_type_single.php',
			data: { BatteryID: varBatteryID, BatteryTypeID: varBatteryTypeID },
			success: function (data) {
				if (data) {
					$('#divWarning').show();
					$('#spanWarning').html(data);
				} else {
					$('#divWarning').hide();
					$('#spanWarning').text('');
					$('#txtBatteryBarcode').value = '';
					$('#txtBatteryBarcode').focus();
					$('#spanInfo').text('Battery Type Changed To: ' + objBatteryType[selectedKey].BatteryTypeList);
					$('#divInfo').fadeIn('slow', function () {
						$('#divInfo').delay(4000).fadeOut('slow');
					});
					$('#ChangeFault, #EditCapacity, #EditMilliOhms, #ViewPack, #btnChangeType').show();
					$('#ChangeType, #btnSaveType').hide();
					clearForm();
					if (!objBattery[0].BatteryBarcode) {
						getBatteryNoBarcode();
					} else {
						getBattery(objBattery[0].BatteryBarcode);
					}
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
		$('#inputForm').find('input:text').val('');
		$('#imgBatteryPhotoFile').attr('src', './battery_type_photo/blank.jpg');
		$('#imgBatteryPhotoFile').attr('alt', 'blank');
	}

	function showForm() {
		$('#inputForm').show();
		$('#battery').show();
		$('#panel-title').text('Battery Details');
	}

	function hideForm() {
		$('#inputForm').hide();
		$('#battery').hide();
		$('#panel-title').text('Enter Barcode');
	}

});