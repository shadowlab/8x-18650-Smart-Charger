$(document).ready(function () {
    var objBatteryDischarge = [];
    var objBatteryBarcodes = [];
    var objCD = [];
    var chartObjBatteryDischargeLogData = { chartLabels: [], amps: [], volts: [], temperature: [], minute: [] };

    $('#btnSearch').prop('disabled', true);
    $('#txtSearchBatteryBarcode').focus();
    hideForm();

    $.ajax({
        type: 'POST',
        url: './ajax_php/get_battery_barcodes.php',
        data: { Filter: 'DischargeLog' },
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
        url: './ajax_php/get_discharger_unit.php',
        success: function (data) {
            if (data) {
                objCD = JSON.parse(data);
            } else {
                alert('No Dischargers Found');
                window.location.replace('new_charger_discharger.php');
            }
        }
    });

    $('#txtSearchBatteryBarcode').autocomplete({
        source: objBatteryBarcodes
    });

    var getBatteryBarcode = getUrlVars()['BatteryBarcode'];

    if (getBatteryBarcode != null) {
        // console.log(getBatteryBarcode);
        getBatteryDischarge(getBatteryBarcode);
    }

    $('#btnSearch').click(function () {
        // clearForm();
        getBatteryDischarge();
    });

    $('#lstMultipleDischarge').change(function () {
        var key = $(this).find(':selected').val();
        fillForm(key);
    });

    $('#txtSearchBatteryBarcode').keyup(function () {
        if (!$.trim(this.value).length) {
            $('#btnSearch').prop('disabled', true);
        } else {
            $('#btnSearch').prop('disabled', false);
            if (event.keyCode == 13) {
                // clearForm();
                getBatteryDischarge();
            }
        }
    });

    function newChart() {
        var ctxLineChart = document.getElementById("line-chart").getContext("2d");
        var lineChart = new Chart(ctxLineChart,
            {
                type: 'line',
                data:
                {
                    labels: chartObjBatteryDischargeLogData.minute,
                    datasets: [
                        {
                            data: chartObjBatteryDischargeLogData.amps,
                            label: 'Amps',
                            yAxisID: 'y-1',
                            fill: false,
                            borderWidth: 2,
                            pointRadius: 1,
                            pointHoverRadius: 5,
                            borderColor: '#45aeef',
                            backgroundColor: '#fff',
                        },
                        {
                            data: chartObjBatteryDischargeLogData.volts,
                            label: 'Volts',
                            yAxisID: 'y-1',
                            fill: false,
                            borderWidth: 2,
                            // borderDash: [5, 5],
                            pointRadius: 1,
                            pointHoverRadius: 5,
                            borderColor: '#f89b03',
                            backgroundColor: '#fff'
                        },
                        {
                            data: chartObjBatteryDischargeLogData.temperature,
                            label: 'Temp',
                            yAxisID: 'y-2',
                            fill: false,
                            borderWidth: 2,
                            // borderDash: [10, 10],
                            pointRadius: 1,
                            pointHoverRadius: 5,
                            borderColor: '#e62e00',
                            backgroundColor: '#fff'
                        }
                    ]
                },
                options: {
                    scales: {
                        yAxes: [{
                            id: 'y-1',
                            type: 'linear',
                            position: 'left',
                            scaleLabel: {
                                display: true,
                                labelString: 'Amps / Volts'
                            },
                        }, {
                            id: 'y-2',
                            type: 'linear',
                            position: 'right',
                            scaleLabel: {
                                display: true,
                                labelString: 'Temperature'
                            }
                            /*
                            ticks: {
                                //max: 50,
                                // min: 0
                            }*/
                        }],
                        xAxes: [{
                            scaleLabel: {
                                display: true,
                                labelString: 'Minutes'
                            }
                        }]
                    }
                }
            });
        $('#chart').show();
    }



    function getBatteryDischarge(varBatteryBarcode = '') {
        var selectKey = 0;
        if (varBatteryBarcode == '') {
            if ($('#txtSearchBatteryBarcode').val()) {
                varBatteryBarcode = $('#txtSearchBatteryBarcode').val();
            } else {
                varBatteryBarcode = $('#txtBatteryBarcode').val();
            }
        } else {
            $('#txtSearchBatteryBarcode').val(varBatteryBarcode);
        }
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_discharge_log.php',
            data: { BatteryBarcode: varBatteryBarcode },
            success: function (data) {
                if (data) {
                    // The endpoint can return three shapes:
                    //   - an array of log entries (success)
                    //   - {status: "NOT_FOUND"}    — barcode unknown
                    //   - {status: "NO_LOG_DATA"}  — barcode known but no
                    //     live-curve data (e.g. historical summary-only
                    //     records, or no discharge cycle has run against
                    //     this server yet)
                    var parsed;
                    try {
                        parsed = JSON.parse(data);
                    } catch (e) {
                        parsed = null;
                    }

                    if (parsed && parsed.status === 'NOT_FOUND') {
                        hideForm();
                        $('#divInfo').hide();
                        $('#spanInfo').text('');
                        $('#divWarning').show();
                        $('#spanWarning').text('Barcode not found: ' + varBatteryBarcode);
                        return;
                    }
                    if (parsed && parsed.status === 'NO_LOG_DATA') {
                        hideForm();
                        $('#divInfo').hide();
                        $('#spanInfo').text('');
                        $('#divWarning').show();
                        $('#spanWarning').text(
                            'No discharge log data for ' + varBatteryBarcode +
                            '. The discharge graph only shows cycles that ran live against this server; ' +
                            'historical or imported entries have summary data only (see the View All Battery Discharge Records table for that).'
                        );
                        return;
                    }

                    // Success — got an array of log entries.
                    clearForm();
                    showForm();
                    objBatteryDischarge = parsed;
                    if (objBatteryDischarge.length > 1) {
                        $('label[for=lstMultipleDischarge], select#lstMultipleDischarge').show();
                        $('#MultipleDischarge').show();
                        $.each(objBatteryDischarge, function (key) {
                            $('#lstMultipleDischarge').append(new Option(key + ' - ' + objBatteryDischarge[key].Created, key));
                        });
                    } else {
                        $('#MultipleDischarge').hide();
                    }
                    $('#lstMultipleDischarge').val(selectKey);
                    fillForm(selectKey);
                    $('#imgBatteryPhotoFile').attr('src', './battery_type_photo/' + objBatteryDischarge[selectKey].BatteryPhotoFile);
                    $('#imgBatteryPhotoFile').attr('alt', + objBatteryDischarge[selectKey].BatteryPhotoFile);
                    $('#txtSearchBatteryBarcode').val('');
                    $('#txtSearchBatteryBarcode').focus();
                    $('#divWarning').hide();
                    $('#spanWarning').text('');
                } else {
                    hideForm();
                    $('#divInfo').hide();
                    $('#spanInfo').text('');
                    $('#divWarning').show();
                    $('#spanWarning').text('No response from server. Try again.');
                }
            }
        });
    }

    function getBatteryDischargeLogData(selectedKey) {
        $('#chart').hide();
        var varBatteryDischargeID = objBatteryDischarge[selectedKey].BatteryDischargeID;
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_discharge_log_data.php',
            data: { BatteryDischargeID: varBatteryDischargeID },
            success: function (data) {
                if (data) {
                    chartObjBatteryDischargeLogData = { chartLabels: [], amps: [], volts: [], temperature: [], minute: [] };
                    var objBatteryDischargeLogData = JSON.parse(data);
                    if (objBatteryDischargeLogData.length >= 1) {
                        $.each(objBatteryDischargeLogData, function (key, value) {
                            if (objBatteryDischargeLogData[key].mAh) chartObjBatteryDischargeLogData.chartLabels.push(objBatteryDischargeLogData[key].mAh);
                            if (objBatteryDischargeLogData[key].Amps) chartObjBatteryDischargeLogData.amps.push(objBatteryDischargeLogData[key].Amps);
                            if (objBatteryDischargeLogData[key].Voltage) chartObjBatteryDischargeLogData.volts.push(objBatteryDischargeLogData[key].Voltage);
                            if (objBatteryDischargeLogData[key].Seconds) chartObjBatteryDischargeLogData.minute.push(Math.round(objBatteryDischargeLogData[key].Seconds / 60));
                            if (objBatteryDischargeLogData[key].Temperature) chartObjBatteryDischargeLogData.temperature.push(objBatteryDischargeLogData[key].Temperature);
                        });
                    }
                    // console.log(chartObjBatteryDischargeLogData);
                    newChart();
                } else {
                }
            }
        });
    }

    function fillForm(selectedKey) {
        $('#txtBatteryBarcode').val(objBatteryDischarge[selectedKey].BatteryBarcode);
        $.each(objCD, function (key, value) {
            if (objCD[key].CDModuleID == objBatteryDischarge[selectedKey].CDModuleID) {
                $('#txtDischarger').val(objCD[key].Discharger);
            }
        });
        $('#txtMilliOhms').val(objBatteryDischarge[selectedKey].MilliOhms);
        $('#txtCapacity').val(objBatteryDischarge[selectedKey].Capacity);
        $('#txtBatteryInitialTemp').val(objBatteryDischarge[selectedKey].BatteryInitialTemp);
        $('#txtBatteryHighestTemp').val(objBatteryDischarge[selectedKey].BatteryHighestTemp);
        $('#txtDischargeMinutes').val(objBatteryDischarge[selectedKey].DischargeMinutes);
        $('#txtCreated').val(objBatteryDischarge[selectedKey].Created);
        $('#batteryPanelTitle').text(objBatteryDischarge[selectedKey].BatteryTypeList);
        getBatteryDischargeLogData(selectedKey);
    }

    function clearForm() {
        $('#inputForm').find('input:text').val('');
        $('#inputForm').find(':input[type="number"]').val('');
        $('#lstMultipleDischarge').val([]);
        $('#lstMultipleDischarge').empty();
        $('#imgBatteryPhotoFile').attr('src', './battery_type_photo/blank.jpg');
        $('#imgBatteryPhotoFile').attr('alt', 'blank');
    }

    function showForm() {
        $('#inputForm').show();
        $('#battery').show();
        $('#chart').show();
    }

    function hideForm() {
        $('#inputForm').hide();
        $('#battery').hide();
        $('#chart').hide();
    }

    function getUrlVars() {
        var vars = {};
        var parts = window.location.href.replace(/[?&]+([^=&]+)=([^&]*)/gi, function (m, key, value) {
            vars[key] = value;
        });
        return vars;
    }

});
