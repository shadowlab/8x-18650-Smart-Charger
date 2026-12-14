$(document).ready(function () {
    var objBatteryDataAll = [];
    var objBatteryDataType = [];
    var objBatteryDataBrand = [];
    var objBatteryDataModel = [];
    var objBatteryDataColour = [];
    var objBatteryPacks = [];
    var objBatteryList = [];
    var objColourMap = [];
    var packSeries = 0;
    var packParallel = 0;

    $('#btnExportToCSV').hide();

    getBatteryPackDataAll();
    getColourMap();

    $('#lstFilterSearch').change(function () {
        $('#btnBuildPack').show();
        $('#btnBuildEmptyPack').show();
        $('#btnSavePack').hide();
        switch ($(this).find(':selected').val()) {
            case 'BatteryType':
                batteryFilter(objBatteryDataType, 'BatteryType', 'BatteryType');
                break;
            case 'BatteryBrand':
                batteryFilter(objBatteryDataBrand, 'BatteryBrand', $('#lstBatteryType').find(':selected').text());
                break;
            case 'BatteryModel':
                batteryFilter(objBatteryDataModel, 'BatteryModel', $('#lstBatteryType').find(':selected').text());
                break;
            case 'BatteryColour':
                batteryFilter(objBatteryDataColour, 'BatteryColour', $('#lstBatteryType').find(':selected').text());
                break;
        }
    });

    $('#lstBatteryType').bind('click change', function () {
        $('#btnBuildPack').show();
        $('#btnBuildEmptyPack').show();
        $('#btnSavePack').hide();
        $('#lstFilterSearch').val($('#lstFilterSearch option:first').val());
        clearFilterSearch();
    });

    $('#btnExportToCSV').click(function () {
        downloadCSV({ filename: 'BatteryList.csv' });
    });

    // $('#lstBatteryBrand, #lstBatteryColour, #lstBatteryModel').change(function () {
    //     $('#btnBuildPack').show();
    //     $('#btnSavePack').hide();
    //     alert('hello');
    // });

    // $('#lstBatteryType').click(function () {
    //     $("#lstFilterSearch").val($("#lstFilterSearch option:first").val());
    //     clearFilterSearch();
    // });

    $('#txtPackSeries, #txtPackParallel').bind('keyup mouseup', function () {
        $('#btnBuildPack').show();
        $('#btnBuildEmptyPack').show();
        $('#btnSavePack').hide();
        packSeriesParallel();
    });

    $('#txtMinCapacity, #txtMaxCapacity').bind('keyup mouseup', function () {
        $('#btnBuildPack').show();
        $('#btnBuildEmptyPack').show();
        $('#btnSavePack').hide();
        checkPackVariables();
        packSeriesParallel();
    });


    function batteryFilter(objOutput, objNode, batteryType) {
        objOutput = [];
        const map = new Map();
        for (const item of objBatteryDataAll) {
            if (!map.has(item[objNode]) && (item.BatteryType == batteryType || batteryType == 'BatteryType')) {
                var batteryCount = 0;
                var minCapacity = Number.POSITIVE_INFINITY;
                var maxCapacity = Number.NEGATIVE_INFINITY;
                var batteryCapacity;
                for (var i = 0; i < objBatteryDataAll.length; ++i) {
                    if (objBatteryDataAll[i][objNode] == item[objNode] && (objBatteryDataAll[i].BatteryType == batteryType || batteryType == 'BatteryType')) {
                        batteryCount++;
                        batteryCapacity = objBatteryDataAll[i].Capacity;
                        batteryCapacity = parseInt(batteryCapacity);
                        if (batteryCapacity < minCapacity) minCapacity = batteryCapacity;
                        if (batteryCapacity > maxCapacity) maxCapacity = batteryCapacity;
                    }
                }
                map.set(item[objNode], true);
                objOutput.push({
                    [objNode]: item[objNode],
                    MaxCapacity: maxCapacity,
                    MinCapacity: minCapacity,
                    BatteryCount: batteryCount
                });
            }
        }
        function compareBatteryCount(a, b) {
            if (a.BatteryCount > b.BatteryCount) {
                return -1;
            }
            if (a.BatteryCount < b.BatteryCount) {
                return 1;
            }
            return 0;
        }
        objOutput.sort(compareBatteryCount);
        $.each(objOutput, function (key, value) {
            $('#lst' + objNode).append($('<option/>', {
                value: objOutput[key].BatteryCount,
                text: objOutput[key][objNode]
            }));
        });
        $('#div' + objNode).show();
        $('#lst' + objNode).unbind('change');
        $('#lst' + objNode).change(function () {
            $('#txtBatteriesAvaliableCount').val($('#lst' + objNode).find(':selected').val());
            var arrayIndex = objOutput.findIndex(obj => obj[objNode] == $('#lst' + objNode).find(':selected').text());
            $('#txtMinCapacity').val(objOutput[arrayIndex].MinCapacity);
            $('#txtMaxCapacity').val(objOutput[arrayIndex].MaxCapacity);
            checkPackVariables();
            packSeriesParallel();
        });
        $('#lst' + objNode).trigger('change');
        clearFilterSearch(excludeContent = objNode);
    }

    function getBatteryPackDataAll() {
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_pack_data_all.php',
            success: function (data) {
                if (data) {
                    objBatteryDataAll = JSON.parse(data);
                    clearFilterSearch();
                    batteryFilter(objBatteryDataType, 'BatteryType', 'BatteryType');
                    checkPackVariables();
                } else {
                }
            }
        });
    }

    function getColourMap() {
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_colour_map.php',
            success: function (data) {
                if (data) {
                    objColourMap = JSON.parse(data);
                    //console.log(objColourMap);
                } else {
                }
            }
        });
    }

    function clearFilterSearch(excludeContent = false) {
        if (excludeContent == 'BatteryBrand') {
            $('#divBatteryModel').hide();
            $('#lstBatteryModel').val([]);
            $('#lstBatteryModel').empty();
            $('#divBatteryColour').hide();
            $('#lstBatteryColour').val([]);
            $('#lstBatteryColour').empty();
        } else if (excludeContent == 'BatteryModel') {
            $('#divBatteryBrand').hide();
            $('#lstBatteryBrand').val([]);
            $('#lstBatteryBrand').empty();
            $('#divBatteryColour').hide();
            $('#lstBatteryColour').val([]);
            $('#lstBatteryColour').empty();
        } else if (excludeContent == 'BatteryColour') {
            $('#divBatteryBrand').hide();
            $('#lstBatteryBrand').val([]);
            $('#lstBatteryBrand').empty();
            $('#divBatteryModel').hide();
            $('#lstBatteryModel').val([]);
            $('#lstBatteryModel').empty();
        } else {
            $('#divBatteryBrand').hide();
            $('#lstBatteryBrand').val([]);
            $('#lstBatteryBrand').empty();
            $('#divBatteryModel').hide();
            $('#lstBatteryModel').val([]);
            $('#lstBatteryModel').empty();
            $('#divBatteryColour').hide();
            $('#lstBatteryColour').val([]);
            $('#lstBatteryColour').empty();
        }
    }

    function packSeriesParallel() {
        packSeries = $('#txtPackSeries').val();
        packParallel = $('#txtPackParallel').val();
        var batteriesAvaliableCount = $('#txtBatteriesAvaliableCount').val();
        var totalRequired = packSeries * packParallel;
        var totalRemaining = batteriesAvaliableCount - totalRequired;
        if (totalRemaining < 0) {
            $('#txtTotalRemaining').css('color', 'red');
            $('#btnBuildPack').attr('disabled', true);
        } else {
            $('#txtTotalRemaining').css('color', '#5e6773');
            $('#btnBuildPack').attr('disabled', false);
        }
        $('#txtTotalRequired').val(totalRequired);
        $('#txtTotalRemaining').val(totalRemaining);
    }

    $('#btnBuildPack').click(function () {
        var batteryPacks = groupBatteries(objBatteryList, parseInt(packSeries), parseInt(packParallel));
        displayBatteryPack(batteryPacks);
        objBatteryPacks = batteryPacks;
        // console.log(objBatteryPacks);
        $('#btnSavePack').show();
        $('#btnBuildPack').hide();
        $('#btnBuildEmptyPack').hide();
    });

    $('#btnSavePack').click(function () {
        if (confirm('Are you sure you want to create this battery pack?')) {
            saveBatteryPack(objBatteryPacks);
        } else {

        }
    });

    $('#btnBuildEmptyPack').click(function () {
        packSeriesParallel();
        if (confirm('Are you sure you want to create an empty S' + packSeries + ' P' + packParallel + ' battery pack?')) {
            saveBatteryPackEmpty();
        } else {

        }
    });

    function displayBatteryPack(batteryPacks) {
        $('#batteryPackBody').empty();
        $('#batteryTable').hide();
        $('#batteryPack').show();
        var totalSum = 0;
        var totalVoltage = (packSeries * 3.7).toFixed(2);
        var batteryVoltageDiff = (packSeries * 0.1).toFixed(2);
        var arrayMinMAH = batteryPacks.reduce(function (prev, current) { return (prev.sum < current.sum) ? prev : current });
        var minMAH = (arrayMinMAH.sum / 1000).toFixed(2);
        var killaWattHours = (minMAH * totalVoltage / 1000).toFixed(2);
        var packHTML = '<div class="text-center"><h4>Battery Pack Stats</h4><p><b>Nominal Voltage:</b> ' + totalVoltage + 'V +/- ' + batteryVoltageDiff + 'V</p><p><b>Amp Hours:</b> ' + minMAH + 'Ah</p><p><b>Killawatt Hours:</b> ' + killaWattHours + 'kWh</p></div>';
        $.each(batteryPacks, function (key) {
            packHTML += '<div class="col-md-3 text-center"><br>';
            packHTML += '<span>Group: ' + (key + 1) + '</span><br>';
            totalSum += batteryPacks[key].sum;
            packHTML += '<span>Capacity: ' + batteryPacks[key].sum + 'mAh</span><br>';
            $.each(batteryPacks[key].batteries, function (index, pack) {
                var batteryColourRGB = objColourMap.find(x => x.ColourName === pack.BatteryColour);
                // console.log(batteryColourRGB);
                if (typeof batteryColourRGB != 'undefined') {
                    batteryColourRGB = batteryColourRGB.ColorCode;
                    // console.log(batteryColourRGB);
                } else {
                    batteryColourRGB = '245, 66, 209';
                    // console.log('undefined');
                }
                var batteryRingColourRGB = objColourMap.find(x => x.ColourName === pack.BatteryRingColour);
                // console.log(batteryRingColourRGB);
                if (typeof batteryRingColourRGB != 'undefined') {
                    batteryRingColourRGB = batteryRingColourRGB.ColorCode;
                    // console.log(batteryRingColourRGB);
                } else {
                    batteryRingColourRGB = 'rgb(255,255,255)';
                    // console.log('undefined');
                }
                packHTML += '<div><br><button type="button" id="' + pack.BatteryBarcode + '" class="btn btn-success" data-toggle="tooltip" data-html="true" data-placement="top" data-trigger="hover" title="<h6>' + pack.BatteryBrand + '<br>' + pack.BatteryModel + '</h6>" style="background-image: linear-gradient(to right, ' + batteryColourRGB + ' 90%, ' + batteryRingColourRGB + ' 10%); border: 1px solid black; color: black;">' + pack.BatteryBarcode + ' | ' + pack.Capacity + '</button> <i class="far fa-check-circle fa-lg" id="icon' + pack.BatteryBarcode + '" style="display: none;"> </i></div>';
                // packHTML += '<div><br><button type="button" id="' + pack.BatteryBarcode + '" onClick="$(\'#icon' + pack.BatteryBarcode + '\').toggle();" class="btn btn-success" data-toggle="tooltip" data-html="true" data-placement="top" data-trigger="hover" title="<h6>' + pack.BatteryBrand + '<br>' + pack.BatteryModel + '</h6>" style="background-image: linear-gradient(to right, ' + batteryColourRGB + ' 90%, ' + batteryRingColourRGB + ' 10%); border: 1px solid black; color: black;">' + pack.BatteryBarcode + ' | ' + pack.Capacity + '</button> <i class="far fa-check-circle fa-lg" id="icon' + pack.BatteryBarcode + '" style="display: none;"> </i></div>';
            });
            packHTML += '</div>';
        });
        $('#batteryPackBody').append(packHTML);
        //console.log('Average Pack Capacity: ' + Math.round(totalSum / packSeries));
        $('[data-toggle="tooltip"]').tooltip();
    }

    function saveBatteryPackEmpty() {
        $.ajax({
            type: 'POST',
            url: './ajax_php/add_new_battery_pack_empty.php',
            data: { Series: packSeries, Parallel: packParallel },
            success: function (data) {
                if (data) {
                    // console.log(data);
                    switch (data) {
                        case 'E1':
                            // Create Battery Pack SQL Error
                            $('#divWarning').show();
                            $('#spanWarning').text('Create Battery Pack SQL Error');
                            break;
                        case 'E2':
                            // Create Battery Sub Pack SQL Error
                            $('#divWarning').show();
                            $('#spanWarning').text('Create Battery Sub Pack SQL Error');
                            break;
                        case 'E4':
                            // Missing PHP AJAX POST Input
                            $('#divWarning').show();
                            $('#spanWarning').text('Missing PHP AJAX POST Input');
                            break;
                        default:
                            if ($.isNumeric(data)) {
                                // Successful
                                // $('#divInfo').show();
                                $('#divWarning').hide();
                                $('#spanInfo').text('Pack created Successfuly');
                                $('#divInfo').fadeIn('slow', function () {
                                    $('#divInfo').delay(1000).fadeOut('slow');
                                });
                                setTimeout(function () {
                                    window.location = './edit_battery_pack.php?BatteryPackID=' + data;
                                }, 1000);
                            } else {
                                // Unknown Error
                                $('#divWarning').show();
                                $('#spanWarning').html('Create Battery Pack SQL Error: ' + data);
                            }
                            break;
                    }
                } else {
                    // Unknown Error - No Data Returned
                    $('#divWarning').show();
                    $('#spanWarning').text('Unknown Error - No Data Returned');
                }
            }
        });
    }

    function saveBatteryPack(batteryPacks) {
        var jsonString = JSON.stringify(batteryPacks);
        $.ajax({
            type: 'POST',
            url: './ajax_php/add_new_battery_pack.php',
            data: { BatteryPacks: jsonString },
            cache: false,
            success: function (data) {
                if (data) {
                    // console.log(data);
                    switch (data) {
                        case 'E1':
                            // Create Battery Pack SQL Error
                            $('#divWarning').show();
                            $('#spanWarning').text('Create Battery Pack SQL Error');
                            break;
                        case 'E2':
                            // Create Battery Sub Pack SQL Error
                            $('#divWarning').show();
                            $('#spanWarning').text('Create Battery Sub Pack SQL Error');
                            break;
                        case 'E3':
                            // Create Battery Assigned SQL Error
                            $('#divWarning').show();
                            $('#spanWarning').text('Create Battery Assigned SQL Error');
                            break;
                        case 'E4':
                            // Missing PHP AJAX POST Input
                            $('#divWarning').show();
                            $('#spanWarning').text('Missing PHP AJAX POST Input');
                            break;
                        default:
                            if ($.isNumeric(data)) {
                                // Successful
                                // $('#divInfo').show();
                                $('#divWarning').hide();
                                $('#spanInfo').text('Pack created Successfuly');
                                $('#divInfo').fadeIn('slow', function () {
                                    $('#divInfo').delay(1000).fadeOut('slow');
                                });
                                setTimeout(function () {
                                    window.location = './edit_battery_pack.php?BatteryPackID=' + data;
                                }, 1000);
                            } else {
                                // Unknown Error
                                $('#divWarning').show();
                                $('#spanWarning').html('Create Battery Pack SQL Error: ' + data);
                            }
                            break;
                    }
                } else {
                    // Unknown Error - No Data Returned
                    $('#divWarning').show();
                    $('#spanWarning').text('Unknown Error - No Data Returned');
                }
            }
        });
    }


    function groupBatteries(batteries, series, parallel = 0) {
        const sum = batteries.reduce((a, b) => a + Number(b.Capacity), 0);
        // tslint:disable-next-line:prefer-const
        let initial = new Array(series)
            .fill(undefined)
            .map(sa => (sa = {}, sa.sum = 0, sa.batteries = [], sa));

        return batteries.sort((a, b) => Number(b.Capacity) - Number(a.Capacity))
            .reduce((groups, battery) => {
                // console.log(groups);
                const group = groups.reduce((p, c) => p.sum < c.sum ? p : c);
                if (group.batteries.length < parallel || parallel === 0) {
                    group.batteries.push(battery);
                    group.sum += Number(battery.Capacity);
                }
                return groups;
            }, initial);
    }

    function checkPackVariables(showTable) {
        var searchFilter = $('#lstFilterSearch').find(':selected').val();
        var minCapacity = $('#txtMinCapacity').val();
        var maxCapacity = $('#txtMaxCapacity').val();
        var batteryType = $('#lstBatteryType').find(':selected').text();
        var batteryBrand = null;
        var batteryModel = null;
        var batteryColour = null;
        var batteryHealth = $('#txtBatteryHealth').val();
        batteryHealth = batteryHealth.replace('%', '');
        switch (searchFilter) {
            case 'BatteryType':
                var batteryType = $('#lstBatteryType').find(':selected').text();
                break;
            case 'BatteryBrand':
                var batteryBrand = $('#lstBatteryBrand').find(':selected').text();
                break;
            case 'BatteryModel':
                var batteryModel = $('#lstBatteryModel').find(':selected').text();
                break;
            case 'BatteryColour':
                var batteryColour = $('#lstBatteryColour').find(':selected').text();
                break;
        }
        getBatteriesForPack(minCapacity, maxCapacity, batteryType, batteryBrand, batteryModel, batteryColour, batteryHealth, showTable);
    }

    function getBatteriesForPack(minCapacity, maxCapacity, batteryType, batteryBrand, batteryModel, batteryColour, batteryHealth, showTable = true) {
        objBatteryList = [];
        for (var i = 0; i < objBatteryDataAll.length; ++i) {
            if (parseInt(objBatteryDataAll[i].Capacity) >= minCapacity
                && parseInt(objBatteryDataAll[i].Capacity) <= maxCapacity
                && objBatteryDataAll[i].BatteryType == batteryType
                && (batteryBrand === null || objBatteryDataAll[i].BatteryBrand == batteryBrand)
                && (batteryModel === null || objBatteryDataAll[i].BatteryModel == batteryModel)
                && (batteryColour === null || objBatteryDataAll[i].BatteryColour == batteryColour)
                && (batteryHealth === null || objBatteryDataAll[i].BatteryHealth >= parseInt(batteryHealth))) {
                objBatteryList.push(objBatteryDataAll[i]);
            }
        }
        $('#txtBatteriesAvaliableCount').val(objBatteryList.length);
        if (showTable == true && objBatteryList.length > 0) {
            $('#batteryTable').show();
            $('#batteryPack').hide();
            // $('#btnBuildPack').show();
            // $('#btnSavePack').hide();
            $('#datatable-batteries').DataTable().clear();
            $('#datatable-batteries').DataTable().clear();
            $('#datatable-batteries').DataTable().destroy();
            $('#datatable-batteries').remove();
            if (objBatteryList.length >= 1) {
                varTable = '<table id="datatable-batteries" class="table table-striped table-hover dataTable no-footer">';
                varTable += '<thead><tr>';

                $.each(objBatteryList[0], function (key) {
                    var newwKey = key.replace(/([A-Z])/g, ' $1').trim();
                    varTable += '<th>' + newwKey + '</th>';
                });

                varTable += '</tr></thead><tbody>';

                $.each(objBatteryList, function (i) {
                    varTable += '<tr>';
                    $.each(this, function (key, value) {
                        {
                            if (key == 'BatteryHealth') {
                                var progressBarState;
                                if (parseInt(value) >= 70) {
                                    progressBarState = 'progress-bar progress-bar-success';
                                } else if (parseInt(value) >= 50) {
                                    progressBarState = 'progress-bar progress-bar-warning';
                                } else {
                                    progressBarState = 'progress-bar progress-bar-danger';
                                }
                                varTable += '<td><div id="progress-format1" class="progress"><div class="' + progressBarState + '" data-transitiongoal="' + value + '" aria-valuenow="' + value + '" style="width: ' + value + '%;">' + value + '%</div></div></td>';
                            } else {
                                if (!value) value = '';
                                varTable += '<td>' + value + '</td>';
                            }

                        }
                    });
                    varTable += '</tr>';
                });
                varTable += '</tbody></table>';

                $('#MainTable').append(varTable);

                // Datatable
                $('#datatable-batteries').dataTable(
                    {
                        paging: true
                    });
            }
            $('#btnExportToCSV').show();
        } else {
            $('#batteryTable').hide();
            $('#batteryPack').hide();
            // $('#btnBuildPack').show();
            // $('#btnSavePack').hide();
            $('#datatable-batteries').DataTable().clear();
            $('#datatable-batteries').DataTable().clear();
            $('#datatable-batteries').DataTable().destroy();
            $('#datatable-batteries').remove();
        }
    }

    function convertArrayOfObjectsToCSV(args) {
        var result, ctr, keys, columnDelimiter, lineDelimiter, data;

        data = args.data || null;
        if (data == null || !data.length) {
            return null;
        }

        columnDelimiter = args.columnDelimiter || ',';
        lineDelimiter = args.lineDelimiter || '\n';

        keys = Object.keys(data[0]);

        result = '"';
        result += keys.join('"' + columnDelimiter + '"');
        result += '"';
        result += lineDelimiter;

        data.forEach(function (item) {
            ctr = 0;
            keys.forEach(function (key) {
                if (ctr > 0) result += columnDelimiter;
                result += '"';
                result += item[key];
                result += '"';
                ctr++;
            });
            result += lineDelimiter;
        });

        return result;
    }

    function downloadCSV(args) {
        var data, filename, link;

        var csv = convertArrayOfObjectsToCSV({
            data: objBatteryList
        });
        if (csv == null) return;

        filename = args.filename || 'export.csv';

        if (!csv.match(/^data:text\/csv/i)) {
            csv = 'data:text/csv;charset=utf-8,' + csv;
        }
        data = encodeURI(csv);

        link = document.createElement('a');
        link.setAttribute('href', data);
        link.setAttribute('download', filename);
        link.click();
    }

    var nouislider4 = $('#nouislider4')[0];
    noUiSlider.create(nouislider4,
        {
            start: [70],
            step: 5,
            connect: [true, false],
            range:
            {
                'min': 0,
                'max': 100
            },
            format: wNumb(
                {
                    decimals: 0,
                    postfix: '%'
                })
        });
    var input1 = $('#txtBatteryHealth');
    nouislider4.noUiSlider.on('update', function (values, handle) {
        input1.val(values[handle]);
        $('#btnBuildPack').show();
        $('#btnBuildEmptyPack').show();
        $('#btnSavePack').hide();
        checkPackVariables();
        packSeriesParallel();
    });
    input1.on('change', function () {
        nouislider4.noUiSlider.set(this.value);
    });
});