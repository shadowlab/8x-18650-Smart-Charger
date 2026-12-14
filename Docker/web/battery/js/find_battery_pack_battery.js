$(document).ready(function () {
    $('#btnFindBattery').prop('disabled', true);
    $("#txtSearchBatteryPack").focus();
    var objBatteryPacks = [];
    var objBatteryPackSearch = [];
    var objBatterySubPack = [];
    var objColourMap = [];
    var selectedKey = 0;
    var packSeries = 0;
    var selectedGroup = -1;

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

    $('#btnFindBattery').click(function () {
        var varSearchBatteryBarcode = $('#txtSearchBatteryBarcode').val();
        findBatteryInPack(varSearchBatteryBarcode);
    });

    $('#btnSelectAllBatteriesFound').click(function () {
        selectBatteriesFound(true);
    });

    $('#btnUnSelectAllBatteriesFound').click(function () {
        selectBatteriesFound(false);
    });

    $('#btnSaveBatteriesFound').click(function () {
        saveBatteriesFound();
    });


    $('#txtSearchBatteryBarcode').keyup(function () {
        if (!$.trim(this.value).length) {
            $('#btnFindBattery').prop('disabled', true);
        } else {
            $('#btnFindBattery').prop('disabled', false);
            if (event.keyCode == 13) {
                $('#btnFindBattery').trigger('click');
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

    $('#lstBatteryGroupList').change(function () {
        selectedGroup = $('#lstBatteryGroupList').val();
        displayBatteryPack(objBatterySubPack);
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
        if (varBatteryPackID == '') {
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
                                $('#lstBatteryGroupList').val([]);
                                $('#lstBatteryGroupList').empty();
                                $('#lstBatteryGroupList').append(new Option('All', '-1'));
                                $.each(objBatterySubPack, function (key) {
                                    $('#lstBatteryGroupList').append(new Option('Group: ' + (key + 1) + ' Capacity: ' + objBatterySubPack[key].sum + 'mAh', key));
                                });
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
            if (key == selectedGroup || selectedGroup == -1) {
                // console.log('\nPack: ' + (key + 1));
                packHTML += '<div class="col-md-3 text-center"><br>';
                packHTML += '<span>Group: ' + (key + 1) + '</span><br>';
                // totalSum += batteryPacks[key].sum;
                packHTML += '<span>Capacity: ' + batteryPacks[key].sum + 'mAh</span><br>';
                $.each(batteryPacks[key].batteries, function (index, pack) {
                    // console.log(pack.BatteryBarcode);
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
                    packHTML += '<div><br><button type="button" id="' + pack.BatteryBarcode + '" onClick="$(\'#icon' + pack.BatteryBarcode + '\').toggle();" class="btn btn-success" data-toggle="tooltip" data-html="true" data-placement="top" data-trigger="hover" title="<h6>' + pack.BatteryBrand + '<br>' + pack.BatteryModel + '</h6>" style="background-image: linear-gradient(to right, ' + batteryColourRGB + ' 90%, ' + batteryRingColourRGB + ' 10%); border: 1px solid black; color: black;">' + pack.BatteryBarcode + ' | ' + pack.Capacity + '</button> <i class="far fa-check-circle fa-lg" id="icon' + pack.BatteryBarcode + '" style="display: none;"> </i></div>';
                });
                packHTML += '</div>';
            }
        });
        $('#batteryPackBody').append(packHTML);
        $('[data-toggle="tooltip"]').tooltip();
        setBatteriesFound();
    }

    function findBatteryInPack(searchBatteryBarcode) {
        var batteryFound = false;
        var batteryPackNumber = 0;
        if (objBatterySubPack && objBatterySubPack.length > 0) {
            $('#divWarningBatterySearch').hide();
            $('#spanWarningBatterySearch').text('');
            $('#divInfoBatterySearch').hide();
            $('#spanInfoBatterySearch').text('');
            $.each(objBatterySubPack, function (key) {
                if (key == selectedGroup || selectedGroup == -1) {
                    $.each(objBatterySubPack[key].batteries, function (index, pack) {
                        if (pack.BatteryBarcode.toUpperCase() == searchBatteryBarcode.toUpperCase()) {
                            batteryFound = true;
                            batteryPackNumber = (key + 1);
                            $('#icon' + pack.BatteryBarcode).show();
                            return false;
                        }
                    });
                }
            });
            if (batteryFound == true) {
                $('#divInfoBatterySearch').show();
                if (selectedGroup == -1) {
                    $('#spanInfoBatterySearch').html(' Found in Pack<br><i class="fas fa-barcode"></i> Battery Barcode: ' + searchBatteryBarcode + '<br><i class="fas fa-cube"></i> Sub Pack / Group: <b>' + batteryPackNumber + '</b>');
                } else {
                    $('#spanInfoBatterySearch').html(' Found in Sub Pack / Group<br><i class="fas fa-barcode"></i> Battery Barcode: ' + searchBatteryBarcode + '<br><i class="fas fa-cube"></i> Sub Pack / Group: <b>' + batteryPackNumber + '</b>');
                }
            } else {
                $('#divWarningBatterySearch').show();

                if (selectedGroup == -1) {
                    $('#spanWarningBatterySearch').html(' Not in Pack!<br><i class="fas fa-barcode"></i> Battery Barcode: ' + searchBatteryBarcode);
                } else {
                    $('#spanWarningBatterySearch').html(' Not in Sub Pack / Group!<br><i class="fas fa-barcode"></i> Battery Barcode: ' + searchBatteryBarcode + '<br>Select All from the "Battery Group Select" Drop Down to search the entire Pack');
                }
            }
        } else {
            // alert('empty');
        }
        $('html, body').animate({
            scrollTop: ($('#findBatteryInPack').offset().top)
        }, 500);
        $("#txtSearchBatteryBarcode").focus();
        $("#txtSearchBatteryBarcode").val('');
        $('#btnFindBattery').prop('disabled', true);
    }

    function selectBatteriesFound(selectAll = true) {
        $.each(objBatterySubPack, function (key) {
            if (key == selectedGroup || selectedGroup == -1) {
                $.each(objBatterySubPack[key].batteries, function (index, pack) {
                    if (selectAll == true) {
                        $('#icon' + pack.BatteryBarcode).show();
                    } else {
                        $('#icon' + pack.BatteryBarcode).hide();
                    }
                });
            }
        });
    }

    function saveBatteriesFound() {
        $('#divWarningBatterySearch').hide();
        $('#spanWarningBatterySearch').text('');
        $('#divInfoBatterySearch').hide();
        $('#spanInfoBatterySearch').text('');
        var isFound;
        var objBatteriesFound = [];
        $.each(objBatterySubPack, function (key) {
            if (key == selectedGroup || selectedGroup == -1) {
                $.each(objBatterySubPack[key].batteries, function (index, pack) {
                    if ($('#icon' + pack.BatteryBarcode).is(':visible')) {
                        isFound = '1';
                    } else {
                        isFound = '0';
                    }
                    objBatteriesFound.push({
                        BatteryID: pack.BatteryID,
                        BatteryFound: isFound
                    });
                });
            }
        });

        var batteryData = JSON.stringify(objBatteriesFound);
        $.ajax({
            type: 'POST',
            url: './ajax_php/update_batteries_found_pack.php',
            data: { BatteryData: batteryData },
            success: function (data) {
                if (data) {
                    if (data == '0') {
                        $('#divInfoBatterySearch').show();
                        $('#spanInfoBatterySearch').html(' All Batteries found has been saved');
                        getBatteryPack();
                    } else {
                        $('#divWarningBatterySearch').show();
                        $('#spanWarningBatterySearch').html(' Something went wrong');
                    }
                } else {
                    $('#divWarningBatterySearch').show();
                    $('#spanWarningBatterySearch').html(' Something went wrong');
                }
            }
        });
    }

    function setBatteriesFound() {
        $.each(objBatterySubPack, function (key) {
            if (key == selectedGroup || selectedGroup == -1) {
                $.each(objBatterySubPack[key].batteries, function (index, pack) {
                    if (pack.BatteryFound == 1) {
                        $('#icon' + pack.BatteryBarcode).show();
                    }
                });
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
                    //    console.log(objColourMap);
                } else {
                }
            }
        });
    }

    function clearForm() {
        $('#lstBatteryPackList').val([]);
        $('#lstBatteryPackList').empty();
        $('#divWarning').hide();
        $('#divWarningBatterySearch').hide();
        $('#spanWarning').text('');
        $('#spanWarningBatterySearch').text('');
        $('#divInfo').hide();
        $('#divInfoBatterySearch').hide();
        $('#spanInfo').text('');
        $('#spanInfoBatterySearch').text('');
    }

    function showForm() {
        $('#inputForm').show();
        $('#batteryPack').show();
        $('#findBatteryInPack').show();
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