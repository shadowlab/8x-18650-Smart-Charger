$(document).ready(function() {
	var objCD;
	var selectedCD = 0;
	getCD();
	
	$('#lstCDTypeName').change(function() {
		selectedCD = $(this).find(':selected').val();
		fillForm();
	});	
	
	$('#btnNewCD').click(function() {
		if (confirm("Are you sure you want to add this device?")) {
			addCD();
		} else {
			
		}
	});	
	
	function addCD()
	{
		$.ajax({
			type: 'POST',
			url: './ajax_php/add_new_charger_discharger.php',
			data: {CDTypeID: objCD[selectedCD].CDTypeID},
			success: function(data) {
				if (data !== 'Success') {
					$('#divWarning').show();
					$('#spanWarning').html(data);
				} else {
					$('#divWarning').hide();
					$('#spanWarning').text('');
					$('#txtSearchBatteryBarcode').focus();
					$('#spanInfo').text('New Charger / Discharger Added: ' + $('#txtCDTypeDescription').val());
					$('#divInfo').fadeIn('slow', function () {
						$('#divInfo').delay(4000).fadeOut('slow');
					});
					// clearForm();
					// hideForm();
					$('#txtSearchBatteryBarcode').val('');
				}
			}
		});
	}	
	
	function getCD()
	{
			$.ajax({
				type: 'GET',
                url: './ajax_php/get_charger_discharger_type.php',
				success: function(data) {
					if (data)
					{
						// $('label[for=lstCDTypeName], select#lstCDTypeName').show();
						objCD = JSON.parse(data);
						if(objCD.length >= 1)
						{
							$.each(objCD, function(key, value) {
								$('#lstCDTypeName').append(new Option(objCD[key].CDTypeName, key));
							});
						} 
						fillForm();
					} else {
						alert("ERROR");
					}
				}
		}); 
	}
	
	function fillForm()
	{
		$('#txtCDTypeDescription').val(objCD[selectedCD].CDTypeDescription);
		$('#txtCDTypeNumberModules').val(objCD[selectedCD].CDTypeNumberModules);
		$('#txtCDTypeFunction').val(GetCDTypeFunction(objCD[selectedCD].CDTypeFunction));
		$('#txtCDTypeAuto').val(GetCDTypeAutomatic(objCD[selectedCD].CDTypeAuto));
	}
	
	function GetCDTypeAutomatic(typeAutomatic)
	{
		switch(typeAutomatic) 
		{
		case "0":
			return "Manual";
			break;
		case "1":
			return "Automatic";
			break;
		}
	}
	
	function GetCDTypeFunction(typeFunction)
	{
		switch(typeFunction) 
		{
		case "1":
			return "Charger";
			break;
		case "2":
			return "Discharger";
			break;
		case "3":
			return "Charger / Discharger";
			break;
		}
	}
});