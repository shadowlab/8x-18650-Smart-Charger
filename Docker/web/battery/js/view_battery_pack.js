$(document).ready(function () {
    // $('#btnSearch').prop('disabled', true);
    $("#txtSearchBatteryPack").focus();
    var objBatteryPacks = [];
    var objBatteryPackSearch = [];
    var objBatterySubPack = [];
    var objColourMap = [];
    var selectedKey = 0;
    var packSeries = 0;

    hideForm();

    $.ajax({
        type: 'GET',
        url: './ajax_php/get_battery_pack_all.php',
        success: function (data) {
            if (data) {
                // console.log(data);
                var objBatteryPacksData = JSON.parse(data);
                if (objBatteryPacksData.length >= 1) {
                    $.each(objBatteryPacksData, function (key, value) {
                        if (objBatteryPacksData[key].BatteryPackName) objBatteryPacks.push(objBatteryPacksData[key].BatteryPackName);
                        if (objBatteryPacksData[key].BatteryPackDescription) objBatteryPacks.push(objBatteryPacksData[key].BatteryPackDescription);
                        if (objBatteryPacksData[key].BatteryPackBarcode) objBatteryPacks.push(objBatteryPacksData[key].BatteryPackBarcode);
                    });
                }
            } else {
            }
        }
    });

    getColourMap();

    $("#txtSearchBatteryPack").autocomplete({
        source: objBatteryPacks,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });

    $('#btnSearch').click(function () {
        getBatteryPackSearch();
    });

    $('#btnNewPack').click(function () {
        window.location = './new_battery_pack.php';
    });

    $('#btnEditPack').click(function () {
        // console.log(objBatteryPackSearch);
        if (getBatteryPackID != null) {
            window.location = './edit_battery_pack.php?BatteryPackID=' + getBatteryPackID;
        } else {
            if ($('#lstBatteryPackList').val()) {
                window.location = './edit_battery_pack.php?BatteryPackID=' + objBatteryPackSearch[selectedKey].BatteryPackID;
            } else {
                $('#lstBatteryPackList').prop('disabled', true);
            }
        }

    });

    $('#txtSearchBatteryPack').keyup(function (event) {
        if (!$.trim(this.value).length) {
            // $('#btnSearch').prop('disabled', true);
        } else {
            $('#btnSearch').prop('disabled', false);
            if (event.keyCode == 13) {
                getBatteryPackSearch();
            }
        }
    });

    $('#lstBatteryPackList').change(function () {
        $('#lstBatteryPackList').prop('disabled', false);
        selectedKey = $(this).find(':selected').val();
        getBatteryPack();
    });

    var getBatteryPackID = getUrlVars()['BatteryPackID'];

    if (getBatteryPackID != null) {
        getBatteryPack(getBatteryPackID);
    }

    function getBatteryPackSearch() {
        var varBatteryPackSearch = $('#txtSearchBatteryPack').val();
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_pack_search.php',
            data: { BatteryPackSearch: varBatteryPackSearch },
            success: function (data) {
                if (data) {
                    // console.log(data);
                    clearForm();
                    objBatteryPackSearch = JSON.parse(data);
                    // console.log(objBatteryPackSearch);
                    if (objBatteryPackSearch.length >= 1) {
                        $.each(objBatteryPackSearch, function (key, value) {
                            $('#lstBatteryPackList').append(new Option(objBatteryPackSearch[key].BatteryPackList, key));
                        });
                    }
                    selectedKey = 0;
                    getBatteryPack();
                } else {
                    // hideForm();
                    $('#divWarning').show();
                    $('#spanWarning').text('Battery Pack Not Found: ' + varBatteryPackSearch);
                }
            }
        });
    }

    function getBatteryPack(varBatteryPackID = '') {
        if (varBatteryPackID === '') {
            varBatteryPackID = objBatteryPackSearch[selectedKey].BatteryPackID;
        }
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_pack.php',
            data: { BatteryPackID: varBatteryPackID },
            success: function (data) {
                if (data) {
                    // console.log(data);
                    showForm();
                    var objBatteryPack = JSON.parse(data);
                    if (objBatteryPack.length >= 1) {
                        $.each(objBatteryPack, function (key, value) {
                            packSeries = objBatteryPack[key].BatteryPackSeries;
                            $('#txtBatteryPackBarcode').val(objBatteryPack[key].BatteryPackBarcode);
                            $('#txtBatteryPackName').val(objBatteryPack[key].BatteryPackName);
                            $('#txtBatteryPackDescription').val(objBatteryPack[key].BatteryPackDescription);
                            $('#txtBatteryPackSeries').val(packSeries);
                            $('#txtBatteryPackParallel').val(objBatteryPack[key].BatteryPackParallel);
                            $('#txtBatteryPackCapacity').val(objBatteryPack[key].BatteryPackCapacity);
                            $('#txtBatteryPackTestedCapacity').val(objBatteryPack[key].BatteryPackTestedCapacity);
                            $('#txtBatteryCreated').val(objBatteryPack[key].Created);
                        });
                    }
                    // console.log(objBatteryPack);
                    $.ajax({
                        type: 'POST',
                        url: './ajax_php/get_battery_subpack.php',
                        data: { BatteryPackID: varBatteryPackID },
                        success: function (data) {
                            if (data) {
                                //  console.log(data);
                                objBatterySubPack = JSON.parse(data);
                                // console.log(objBatterySubPack);
                                displayBatteryPack(objBatterySubPack);
                            } else {
                                console.log('No Data');
                            }
                        }
                    });
                } else {
                    console.log('No Data');
                }
            }
        });
    }

    function displayBatteryPack(batteryPacks) {
        $('#batteryPackBody').empty();
        $('#batteryPack').show();
        var totalVoltage = (packSeries * 3.7).toFixed(2);
        var batteryVoltageDiff = (packSeries * 0.1).toFixed(2);
        var arrayMinMAH = batteryPacks.reduce(function (prev, current) { return (prev.sum < current.sum) ? prev : current });
        var minMAH = (arrayMinMAH.sum / 1000).toFixed(2);
        var killaWattHours = (minMAH * totalVoltage / 1000).toFixed(2);
        var packHTML = '<div class="text-center"><h4>Battery Pack Stats</h4><p><b>Nominal Voltage:</b> ' + totalVoltage + 'V +/- ' + batteryVoltageDiff + 'V</p><p><b>Amp Hours:</b> ' + minMAH + 'Ah</p><p><b>Killa Watt Hours:</b> ' + killaWattHours + 'kWh</p></div>';
        $.each(batteryPacks, function (key) {
            // console.log('\nPack: ' + (key + 1));
            packHTML += '<div class="col-md-3 text-center"><br>';
            packHTML += '<span>Group: ' + (key + 1) + '</span><br>';
            // totalSum += batteryPacks[key].sum;
            packHTML += '<span>Capacity: ' + batteryPacks[key].sum + 'mAh</span><br>';
            // 			// var batteryColourRGB;
            // var batteryRingColourRGB;
            $.each(batteryPacks[key].batteries, function (index, pack) {
                // console.log(pack.BatteryBarcode);
                // console.log(pack.Capacity);
                // console.log(pack.BatteryColour);
                // console.log(pack.BatteryRingColour);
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
                // packHTML += '<div><br><button type="button" id="' + pack.BatteryBarcode + '" onClick="$(\'#icon' + pack.BatteryBarcode + '\').toggle();" class="btn btn-success" data-toggle="tooltip" data-html="true" data-placement="top" data-trigger="hover" title="<h6>' + pack.BatteryBrand + '<br>' + pack.BatteryModel + '</h6>" style="background-image: linear-gradient(to right, ' + batteryColourRGB + ' 90%, ' + batteryRingColourRGB + ' 10%); border: 1px solid black; color: black;">' + pack.BatteryBarcode + ' | ' + pack.Capacity + '</button> <i class="far fa-check-circle fa-lg" id="icon' + pack.BatteryBarcode + '" style="display: none;"> </i></div>';
                packHTML += '<div><br><button type="button" id="' + pack.BatteryBarcode + '" class="btn btn-success" data-toggle="tooltip" data-html="true" data-placement="top" data-trigger="hover" title="<h6>' + pack.BatteryBrand + '<br>' + pack.BatteryModel + '</h6>" style="background-image: linear-gradient(to right, ' + batteryColourRGB + ' 90%, ' + batteryRingColourRGB + ' 10%); border: 1px solid black; color: black;">' + pack.BatteryBarcode + ' | ' + pack.Capacity + '</button> <i class="far fa-check-circle fa-lg" id="icon' + pack.BatteryBarcode + '" style="display: none;"> </i></div>';
            });
            packHTML += '</div>';
        });
        $('#batteryPackBody').append(packHTML);
        $('[data-toggle="tooltip"]').tooltip();
        setBatteriesFound();
    }

    function setBatteriesFound() {
        $.each(objBatterySubPack, function (key) {
            // if (key == selectedGroup || selectedGroup == -1) {
                $.each(objBatterySubPack[key].batteries, function (index, pack) {
                    if (pack.BatteryFound == 1) {
                        $('#icon' + pack.BatteryBarcode).show();
                    }
                });
            // }
        });
    }

    function getColourMap() {
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_colour_map.php',
            success: function (data) {
                if (data) {
                    objColourMap = JSON.parse(data);
                    // console.log(objColourMap);
                } else {
                }
            }
        });
    }


    function clearForm() {
        $('#lstBatteryPackList').val([]);
        $('#lstBatteryPackList').empty();
        $('#divWarning').hide();
        $('#spanWarning').text('');
        $('#divInfo').hide();
        $('#spanInfo').text('');
    }

    function showForm() {
        $('#inputForm').show();
        $('#batteryPack').show();
        $('#panel-title').text("Select Battery Pack");
    }

    function hideForm() {
        $('#inputForm').hide();
        $('#batteryPack').hide();
        $('#panel-title').text("Search Battery Pack");
    }

    function getUrlVars() {
        var vars = {};
        var parts = window.location.href.replace(/[?&]+([^=&]+)=([^&]*)/gi, function (m, key, value) {
            vars[key] = value;
        });
        return vars;
    }

});