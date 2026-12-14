$(document).ready(function() {
	$("#txtSearchBatteryBarcode").focus();
	$('#txtBatteryDetails').attr('readonly', true);
	var objCD;
	var objBattery;
	var objFaultCodes;
	var selectedFaultCodesKey = 0;
	var lockedFaultCodesKey = -1;
	hideForm();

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
	
	getFaultCodes();

	var getBatteryBarcode = getUrlVars()['BatteryBarcode'];

	if (getBatteryBarcode != null) {
		getBattery(getBatteryBarcode);
	} else {
		var getBatteryID = getUrlVars()['BatteryID'];
		if (getBatteryID != null) {
			getBattery_ID();
		}
	}

	$('#chkLockFaultType').change(function() {
		if ($('#chkLockFaultType').prop('checked'))
		{
			lockedFaultCodesKey = $('#lstBatterFaultType').val();
        } else {
			lockedFaultCodesKey = -1;
		}
    	});	
	
	$('#txtSearchBatteryBarcode').keyup(function() {
		if(event.keyCode == 13)
		{
			$("#btnSearchBatteryBarcode").click();
		}	
	});	
	
	$('#btnSearchBatteryBarcode').click(function() {
		getBattery();
	});		
	
	$('#btnChangeBatteryFaultType').click(function() {
		updateBatteryFaultCode();
	});	
	
	function showForm()
	{
		$('#inputForm').show();
		$('#battery').show();
		$('#panel-title').text("Select Battery Fault Type");
	}
	
	function hideForm()
	{
		$('#inputForm').hide();
		$('#battery').hide();
		$('#panel-title').text("Enter Barcode");
	}
	
	function clearForm()
	{
		hideForm();
		var varBatteryBarcode = $('#txtSearchBatteryBarcode').val();
		var objBattery = {}; 
		$('#txtSearchBatteryBarcode').val('');
		$('#txtBatteryDetails').val('');
		$("#txtSearchBatteryBarcode").focus();
		$('#batteryFaultCodeChanged').text('Battery Battery Fault Code Changed: ' + varBatteryBarcode);
			$('#batteryFaultCodeChanged').fadeIn('slow', function(){
			$('#batteryFaultCodeChanged').delay(750).fadeOut('slow'); 
		});			
	}	
	
	function updateBatteryFaultCode()
	{
		var varBatteryID = objBattery[0].BatteryID;
		var varBatteryFaultCodeID = $('#lstBatterFaultType').val();
		$.ajax({
				type: 'POST',
				url: './ajax_php/update_battery_fault_code.php',
				data: {BatteryID: varBatteryID, BatteryFaultCodeID: varBatteryFaultCodeID},
				success: function(data) {
				clearForm();
				}
		});
	}	
	function getBattery(varBatteryBarcode = '')
	{
		if (varBatteryBarcode == '')
		{
			varBatteryBarcode = $('#txtSearchBatteryBarcode').val();
		} else {
			$('#txtSearchBatteryBarcode').val(varBatteryBarcode);
		}
		$.ajax({
				type: 'POST',
				url: './ajax_php/get_battery.php',
				data: {BatteryBarcode: varBatteryBarcode},
				success: function(data) {
				if (data)
				{
					objBattery = JSON.parse(data);
					$('#txtBatteryDetails').val(objBattery[0].BatteryType + ' - ' + objBattery[0].BatteryBrand + ' - ' + objBattery[0].BatteryModel);
					$('#batteryPanelTitle').text(objBattery[0].BatteryTypeList);
					$("#imgBatteryPhotoFile").attr("src", './battery_type_photo/' + objBattery[0].BatteryPhotoFile);
					$("#imgBatteryPhotoFile").attr("alt", objBattery[0].BatteryPhotoFile);
					showForm();
					$("#btnChangeBatteryFaultType").focus();
					if(lockedFaultCodesKey > 0)
						{
							$('#lstBatterFaultType').val(lockedFaultCodesKey);
						} else {
							selectedFaultCodesKey = objBattery[0].BatteryFaultCodeID;
							$('#lstBatterFaultType').val(selectedFaultCodesKey);
						}
				} else {
					alert('Barcode: \"' + varBatteryBarcode + "\" not found!");		
				}				
			}
		});
	}

	function getBattery_ID()
	{
		$.ajax({
				type: 'POST',
				url: './ajax_php/get_battery_id.php',
				data: { BatteryID: getBatteryID },
				success: function(data) {
				if (data)
				{
					objBattery = JSON.parse(data);
					$('#txtBatteryDetails').val(objBattery[0].BatteryType + ' - ' + objBattery[0].BatteryBrand + ' - ' + objBattery[0].BatteryModel);
					$('#batteryPanelTitle').text(objBattery[0].BatteryTypeList);
					$("#imgBatteryPhotoFile").attr("src", './battery_type_photo/' + objBattery[0].BatteryPhotoFile);
					$("#imgBatteryPhotoFile").attr("alt", objBattery[0].BatteryPhotoFile);
					showForm();
					$("#btnChangeBatteryFaultType").focus();
					if(lockedFaultCodesKey > 0)
						{
							$('#lstBatterFaultType').val(lockedFaultCodesKey);
						} else {
							selectedFaultCodesKey = objBattery[0].BatteryFaultCodeID;
							$('#lstBatterFaultType').val(selectedFaultCodesKey);
						}
				} else {
					alert('Battery ID: \"' + getBatteryID + "\" not found!");		
				}				
			}
		});
	}
	
	function getFaultCodes()
	{
			$.ajax({
				type: 'GET',
				url: './ajax_php/get_fault_codes.php',
				success: function(data) {
					if (data)
					{
						objFaultCodes = JSON.parse(data);
						if(objFaultCodes.length >= 1)
						{
							$.each(objFaultCodes, function(key, value) {
								$('#lstBatterFaultType').append(new Option(objFaultCodes[key].BatteryFaultType , objFaultCodes[key].BatteryFaultCodeID));
							});
						}
						if(lockedFaultCodesKey > 0)
						{
							$('#lstBatterFaultType').val(lockedFaultCodesKey);
						} else {
							if(objBattery)
							{
								selectedFaultCodesKey = objBattery[0].BatteryFaultCodeID;
								$('#lstBatterFaultType').val(selectedFaultCodesKey);
							}
						}
					} else {

					}
				}
		}); 
	}
	
	function getUrlVars() {
		var vars = {};
		var parts = window.location.href.replace(/[?&]+([^=&]+)=([^&]*)/gi, function(m, key, value) {
			vars[key] = value;
		});
		return vars;
	}
});