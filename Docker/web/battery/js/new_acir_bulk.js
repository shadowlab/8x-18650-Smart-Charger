// new_acir_bulk.js
// Parse a pasted block of manual ACIR readings and submit them in one request.
//
// Line format:  Barcode, ACIR_mOhm [, MeasuredAt [, Notes ]]
//   A000001,24
//   A000001,24,2026-08-14
//   A000001,24,2026-08-14,after 50 cycles
//
// Notes on the parsing choices, since they differ from new_charge_bulk.js:
//
//  - Whitespace is NOT stripped from the whole line. The charge/discharge bulk
//    pages do that because every field is numeric; here the optional notes
//    field is free text, and stripping spaces would mangle it. Instead each
//    field is trimmed individually.
//
//  - Splitting is limited to 4 parts so a comma inside the notes text stays in
//    the notes rather than being read as a fifth field and rejected.
//
//  - Duplicate barcodes are allowed, unlike the charge page. Measuring the same
//    cell twice in one session is legitimate -- it's a log of readings over
//    time, not a one-per-cell record -- so a repeat is flagged as information,
//    not an error.
$(document).ready(function () {

	var arrayLine = [];
	var arrayBarcode = [];
	var arrayACIR = [];
	var arrayMeasuredAt = [];
	var arrayNotes = [];
	var checkFailed = 0;

	$('#btnAddACIR').click(function () {
		if (!$("#txtBarcodesACIR").val()) {
			$('#divInfo').hide();
			$('#divDanger').hide();
			$('#divWarning').show();
			$('#spanWarning').html('No Records to Add');
		} else {
			processACIR();
		}
	});

	function processACIR() {
		$('#spanWarning').html('');
		$('#spanInfo').html('');
		$('#divWarning').show();
		$('#divInfo').hide();
		$('#divDanger').hide();

		arrayLine = [];
		arrayBarcode = [];
		arrayACIR = [];
		arrayMeasuredAt = [];
		arrayNotes = [];
		checkFailed = 0;

		var lines = $('#txtBarcodesACIR').val().split('\n');
		var seen = {};

		for (var i = 0; i < lines.length; i++) {
			var raw = lines[i];
			if (raw.trim() === '') continue;            // blank line: skip silently

			// Limit to 4 fields so commas inside the notes survive.
			var parts = raw.split(',');
			var barcode = (parts[0] || '').trim();
			var acirTxt = (parts[1] || '').trim();
			var whenTxt = (parts[2] || '').trim();
			var noteTxt = parts.length > 3 ? parts.slice(3).join(',').trim() : '';

			if (parts.length < 2) {
				$('#spanWarning').append('<br>Too few arguments on line: ' + (i + 1));
				checkFailed = 1;
				continue;
			}
			if (barcode === '') {
				$('#spanWarning').append('<br>Missing barcode on line: ' + (i + 1));
				checkFailed = 1;
				continue;
			}
			if (acirTxt === '' || isNaN(acirTxt)) {
				$('#spanWarning').append('<br>ACIR is not a numeric value on line: ' + (i + 1) + ' Barcode: ' + barcode);
				checkFailed = 1;
				continue;
			}

			var acir = parseInt(acirTxt, 10);
			if (acir <= 0 || acir > 500) {
				$('#spanWarning').append('<br>ACIR ' + acirTxt + ' out of range 1-500 on line: ' + (i + 1) + ' Barcode: ' + barcode);
				checkFailed = 1;
				continue;
			}

			// A repeat measurement is legitimate; say so without failing the batch.
			if (seen[barcode]) {
				$('#spanInfo').append('<br>Barcode ' + barcode + ' appears more than once - all readings will be logged');
				$('#divInfo').show();
			}
			seen[barcode] = true;

			// Reject a date the browser can't read here, rather than letting the
			// server silently substitute "now" for what may be a typo'd year.
			if (whenTxt !== '' && isNaN(Date.parse(whenTxt))) {
				$('#spanWarning').append('<br>Unreadable date "' + whenTxt + '" on line: ' + (i + 1) + ' Barcode: ' + barcode);
				checkFailed = 1;
				continue;
			}

			arrayLine.push(i + 1);
			arrayBarcode.push(barcode);
			arrayACIR.push(acir);
			arrayMeasuredAt.push(whenTxt);
			arrayNotes.push(noteTxt);
		}

		if (arrayBarcode.length === 0) {
			$('#spanWarning').append('<br>Nothing to submit.');
			return;
		}

		// Deliberately submit the good lines even when some failed: the bad ones
		// are listed above and can be corrected and re-pasted. Discarding twenty
		// valid readings because of one typo would be worse.
		addACIRReadings();
	}

	function addACIRReadings() {
		$.ajax({
			type: 'POST',
			url: './ajax_php/add_bulk_battery_acir.php',
			data: {
				BatteryBarcodes: JSON.stringify(arrayBarcode),
				ACIRmOhm: JSON.stringify(arrayACIR),
				MeasuredAt: JSON.stringify(arrayMeasuredAt),
				Notes: JSON.stringify(arrayNotes)
			},
			success: function (data) {
				if (data) {
					var objResults;
					try {
						objResults = JSON.parse(data);
					} catch (e) {
						$('#divDanger').show();
						$('#spanDanger').html('Unexpected response from server.');
						return;
					}
					$('#divWarning').show();
					$.each(objResults, function (key, value) {
						$('#spanWarning').append('<br>' + value);
					});
				} else {
					$('#divDanger').show();
					$('#spanDanger').html('No response from server.');
				}
			},
			error: function () {
				$('#divDanger').show();
				$('#spanDanger').html('Request failed.');
			}
		});
	}
});
