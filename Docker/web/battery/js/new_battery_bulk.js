$(document).ready(function() {
	$("#txtSearchBatteryType").focus();
	var batteryBarcodes = [];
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
	
	$('#btnSearchBatteryType').prop('disabled', true);
	
	$('#btnSearchBatteryType').click(function() {
		$('#addNewBatteries').text('');	
		getBatteryTypes();
	});
	
		
	$('#txtSearchBatteryType').keyup(function(event) {	
	    if(!$.trim(this.value).length) { 
			$('#btnSearchBatteryType').prop('disabled', true);
		} else {
			$('#btnSearchBatteryType').prop('disabled', false);
			if(event.keyCode == 13) { 
				event.preventDefault();
				$("#btnSearchBatteryType").click();
			}
		}		
	});
	
	$('#lstBatteryType').change(function() {
		$('#addNewBatteries').text('');	
		selectedKey = $(this).find(':selected').val();
		fillForm(selectedKey);
	});
	
	$('#btnAddBarcodes').click(function() {
		if (!$("#txtBarcodes").val()) {
			$('#divWarning').show();
			$('#spanWarning').html('No Barcodes to Add');
			//alert('No Barcodes to Add');
		} else {
			$('#divWarning').hide();
			$('#spanWarning').text('');
			processBarcodes();
		}
	});
	
	function processBarcodes()
	{
		batteryBarcodes = $('#txtBarcodes').val().split('\n');
		for(var i = 0; i < batteryBarcodes.length; i++)
		{
			if(batteryBarcodes[i].indexOf(',') !== -1) batteryBarcodes[i] = batteryBarcodes[i].substring(0,batteryBarcodes[i].indexOf(',')); // Remove comma's
			batteryBarcodes[i] = batteryBarcodes[i].replace(/\s/g,''); // Find replace: white spaces
		}
		addBatteries();
	}

	function getBatteryTypes()
	{
		var searchBatteryType = $('#txtSearchBatteryType').val();
			$.ajax({
				type: 'POST',
				url: './ajax_php/get_battery_type.php',
				data: {BatteryType: searchBatteryType},
				success: function(data) {
					if (data)
					{
						// console.log(data);
						clearForm();						
						showForm();
						objBatteryType = JSON.parse(data);
						if(objBatteryType.length >= 1)
						{
							$.each(objBatteryType, function(key, value) {
								$('#lstBatteryType').append(new Option(objBatteryType[key].BatteryTypeList , key));
							});
						}
						fillForm(0);
						selectedKey = 0;
						$("#lstBatteryType").focus();
					} else {
						$('#divWarning').show();
						$('#spanWarning').html('Battery Type Not Found: ' + searchBatteryType);
						//alert('Battery Type Not Found: ' + searchBatteryType);
						hideForm();
						$("#txtSearchBatteryType").focus();
					}
				}
		}); 
	}
	
	function addBatteries()
	{
		var varBatteryTypeID = objBatteryType[selectedKey].BatteryTypeID;
		var varBatteryBarcodes = JSON.stringify(batteryBarcodes);
		$.ajax({
			type: 'POST',
			url: './ajax_php/add_bulk_new_battery.php',
			data: {BatteryTypeID: varBatteryTypeID, BatteryBarcodes: varBatteryBarcodes},
			success: function(data) {
				if (data)
				{
					objAddBatteries = JSON.parse(data);
					$.each(objAddBatteries, function(key, value) {
						$('#spanInfo').append('<br>' + value);					
					});	
					window.scrollTo({ top: 0, behavior: 'smooth' });
					$('#divInfo').show();
					$('#spanInfo').fadeIn('slow');
					$('#txtBarcodes').val('');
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

	function clearForm()
	{
		$('#divWarning').hide();
		$('#spanWarning').text('');
		$('#divInfo').hide();
		$('#spanInfo').text('');
		$('#lstBatteryType').val([]);
		$('#lstBatteryType').empty();
	}
	
	function showForm()
	{
		$('#inputForm').show();
		$('#battery').show();
		$('#panel-title').text("Select Battery Type and Enter Barcodes");
	}

	function hideForm()
	{
		$('#inputForm').hide();
		$('#battery').hide();
		$('#panel-title').text("Search Battery Type");
	}
});