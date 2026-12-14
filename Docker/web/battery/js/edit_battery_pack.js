$(document).ready(function () {
    // $('#btnSearch').prop('disabled', true);
    $('#txtSearchBatteryPack').focus();
    var objBatteryPacks = [];
    var objBatteryPackSearch = [];
    var objBatterySubPack = [];
    var objColourMap = [];
    var objBatteryBarcodes = [];
    var selectedKey = 0;
    var packSeries = 0;
    var packParallel = 0;
    var getBatteryPackID = getUrlVars()['BatteryPackID'];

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
    getBatteryBarcodes();


    $('#txtSearchBatteryPack').autocomplete({
        source: objBatteryPacks,
        minLength: 0
    }).focus(function () {
        $(this).autocomplete('search', $(this).val())
    });

    $('#btnSearch').click(function () {
        getBatteryPackSearch();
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
        selectedKey = $(this).find(':selected').val();
        getBatteryPack();
    });



    if (getBatteryPackID != null) {
        getBatteryPack();
    }

    $('#btnSave').click(function () {
        if (confirm('Are you sure you want to save the changes?')) {
            updateBatteryPack();
        }
    });

    $('#btnDelete').click(function () {
        if (confirm('Are you sure you want to delete this pack?')) {
            deleteBatteryPack();
        }
    });

    $('#btnUpdateCapacity').click(function () {
        var arrayMinMAH = objBatterySubPack.reduce(function (prev, current) { return (prev.sum < current.sum) ? prev : current });
        var minMAH = arrayMinMAH.sum;
        window.scrollTo({ top: 0, behavior: 'auto' });
        $('#txtBatteryPackCapacity').val(minMAH);
        $('#divWarning').hide();
        $('#spanWarning').text('');
        $('#divInfo').show();
        $('#spanInfo').text('You need to click Save to Update the Packs Capacity');
    });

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
                    $('#lstBatteryPackList').focus();
                    getBatteryPack();
                } else {
                    // hideForm();
                    $('#divWarning').show();
                    $('#spanWarning').text('Battery Pack Not Found: ' + varBatteryPackSearch);
                }
            }
        });
    }

    function getBatteryPack() {
        var varBatteryPackID = 0;
        if (getBatteryPackID == null) {
            varBatteryPackID = objBatteryPackSearch[selectedKey].BatteryPackID;
            $('#panel-title').text('Select Battery Pack');
        } else {
            varBatteryPackID = getBatteryPackID;
            $('#panel-title').text('');
            $('#SearchBatteryPack').hide();
            $('#BatteryPackList').hide();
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
                            packParallel = objBatteryPack[key].BatteryPackParallel;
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
                                // console.log(data);
                                objBatterySubPack = JSON.parse(data);
                                // console.log(objBatterySubPack);
                                displayBatteryPack();
                            } else {
                                console.log('ERROR: No Data');
                            }
                        }
                    });
                } else {
                    console.log('ERROR: No Data');
                }
            }
        });
    }

    function updateBatteryPack() {
        if (getBatteryPackID != null) {
            varBatteryPackID = getBatteryPackID;
        } else {
            varBatteryPackID = objBatteryPackSearch[selectedKey].BatteryPackID;
        }
        var varBatteryPackBarcode = $('#txtBatteryPackBarcode').val().trim();
        var varBatteryPackName = $('#txtBatteryPackName').val().trim();
        var varBatteryPackDescription = $('#txtBatteryPackDescription').val().trim();
        var varBatteryPackCapacity = $('#txtBatteryPackCapacity').val().trim();
        var varBatteryPackTestedCapacity = $('#txtBatteryPackTestedCapacity').val().trim();
        $.ajax({
            type: 'POST',
            url: './ajax_php/update_battery_pack.php',
            data: { BatteryPackID: varBatteryPackID, BatteryPackBarcode: varBatteryPackBarcode, BatteryPackName: varBatteryPackName, BatteryPackDescription: varBatteryPackDescription, BatteryPackCapacity: varBatteryPackCapacity, BatteryPackTestedCapacity: varBatteryPackTestedCapacity },
            success: function (data) {
                if (data) {
                    // console.log(data);
                    $('#spanInfo').text('Battery Pack Record Updated');
                    $('#divInfo').fadeIn('slow', function () {
                        $('#divInfo').delay(2000).fadeOut('slow');
                    });
                } else {
                    alert('ERROR: No Data');
                }
            }
        });
    }

    function deleteBatteryPack() {
        var varBatteryPackID = 0;
        if (getBatteryPackID != null) {
            varBatteryPackID = getBatteryPackID;
        } else {
            varBatteryPackID = objBatteryPackSearch[selectedKey].BatteryPackID;
        }
        $.ajax({
            type: 'POST',
            url: './ajax_php/delete_battery_pack.php',
            data: { BatteryPackID: varBatteryPackID },
            success: function (data) {
                if (data) {
                    // console.log(data);
                    switch (data) {
                        case 'E1':
                            // SQL Error - Get Battery Assigned 
                            $('#divInfo').hide();
                            $('#spanInfo').text('');
                            $('#divWarning').show();
                            $('#spanWarning').text('SQL Error - Get Battery Assigned');
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                            break;
                        case 'E2':
                            // SQL Error - Get Battery Sub Packs
                            $('#divInfo').hide();
                            $('#spanInfo').text('');
                            $('#divWarning').show();
                            $('#spanWarning').text('SQL Error - Get Battery Sub Packs');
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                            break;
                        case 'E4':
                            // Missing PHP AJAX POST Input
                            $('#divInfo').hide();
                            $('#spanInfo').text('');
                            $('#divWarning').show();
                            $('#spanWarning').text('Missing PHP AJAX POST Input');
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                            break;
                        case 'S0':
                            // Successful
                            window.scrollTo({ top: 0, behavior: 'auto' });
                            $('#divWarning').hide();
                            $('#spanWarning').text('');
                            $('#spanInfo').text('Battery Pack, Sub Pack(s) and Assigned Battery records have been deleted');
                            $('#divInfo').fadeIn('slow', function () {
                                $('#divInfo').delay(1000).fadeOut('slow');
                            });
                            setTimeout(function () {
                                objBatteryPacks = [];
                                objBatteryPackSearch = [];
                                objBatterySubPack = [];
                                objColourMap = [];
                                objBatteryBarcodes = [];
                                selectedKey = 0;
                                packSeries = 0;
                                packParallel = 0;
                                clearForm();
                                hideForm();
                                getBatteryBarcodes();
                            }, 2000);
                            break;
                    }

                } else {
                    alert('ERROR: No Data');
                }
            }
        });

    }

    function displayBatteryPack() {
        // console.log(objBatterySubPack);
        $('#batteryPackBody').empty();
        $('#batteryPack').show();
        var batteriesSubPackCount = 0;
        var totalVoltage = (packSeries * 3.7).toFixed(2);
        var batteryVoltageDiff = (packSeries * 0.1).toFixed(2);
        var arrayMinMAH = objBatterySubPack.reduce(function (prev, current) { return (prev.sum < current.sum) ? prev : current });
        var minMAH = (arrayMinMAH.sum / 1000).toFixed(2);
        var killaWattHours = (minMAH * totalVoltage / 1000).toFixed(2);
        var packHTML = '<div class="text-center"><h4>Battery Pack Stats</h4><p><b>Nominal Voltage:</b> ' + totalVoltage + 'V +/- ' + batteryVoltageDiff + 'V</p><p><b>Amp Hours:</b> ' + minMAH + 'Ah</p><p><b>Killa Watt Hours:</b> ' + killaWattHours + 'kWh</p></div>';
        $.each(objBatterySubPack, function (key) {
            packHTML += '<div class="col-md-3 text-center"><br>';
            packHTML += '<span>Sub Pack: ' + (key + 1) + '</span><br>';
            if (!objBatterySubPack[key].batteries || objBatterySubPack[key].batteries.length < packParallel) {
                if (objBatterySubPack[key].batteries) {
                    batteriesSubPackCount = objBatterySubPack[key].batteries.length;
                } else {
                    batteriesSubPackCount = 0;
                }
                packHTML += '<br><input class="form-control" id="txtPackSearchBatteryBarcode' + key + '" type="text" placeholder="Battery Barcode"><br><span class="input-group-btn"><button class="btn btn-primary" id="btnAdd' + key + '" type="button">Add to Pack</button></span><br>';
                $(document).off('keydown.autocomplete', '#txtPackSearchBatteryBarcode' + key);
                $(document).on('keydown.autocomplete', '#txtPackSearchBatteryBarcode' + key, function () {
                    $(this).autocomplete({ source: objBatteryBarcodes });
                });
                $(document).off('keyup', '#txtPackSearchBatteryBarcode' + key);
                $(document).on('keyup', '#txtPackSearchBatteryBarcode' + key, function (event) {
                    if (event.keyCode == 13) {
                        if ($('#txtPackSearchBatteryBarcode' + key).val() != '') {
                            addBatteryToSubPack($('#txtPackSearchBatteryBarcode' + key).val(), objBatterySubPack[key].BatterySubPackID);
                        } else {
                            alert('Battery Barcode Empty');
                        }
                    }
                });
                $(document).off('click', '#btnAdd' + key);
                $(document).on('click', '#btnAdd' + key, function () {
                    if ($('#txtPackSearchBatteryBarcode' + key).val() != '') {
                        addBatteryToSubPack($('#txtPackSearchBatteryBarcode' + key).val(), objBatterySubPack[key].BatterySubPackID);
                    } else {
                        alert('Battery Barcode Empty');
                    }
                });
                packHTML += '<span>Battery Count: ' + batteriesSubPackCount + ' / ' + packParallel + '</span><br>';
            }
            packHTML += '<span>Capacity: ' + objBatterySubPack[key].sum + 'mAh</span><br><span><button type="button" class="btn btn-default btn-sm" id="btnRefreshCapacity' + key + '" title="Refresh Capacity"><i class="fa fa-refresh"> </i> <i class="fas fa-arrow-right"> </i> <i class="fas fa-battery-three-quarters"> </i><span class="sr-only">Refresh Capacity</span></button></span>';

            $(document).off('click', '#btnRefreshCapacity' + key);
            $(document).on('click', '#btnRefreshCapacity' + key, function () {
                if (confirm('Are you sure you want refresh the capacity for Sub Pack: ' + (key + 1) + ' ?')) {
                    refreshSubPackCapacity(key);
                } else {

                }
            });

            $.each(objBatterySubPack[key].batteries, function (index, pack) {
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
                // packHTML += '<div><br><button type="button" id="' + pack.BatteryBarcode + '" onClick="$(\'#icon' + pack.BatteryBarcode + '\').toggle();" class="btn btn-success" data-toggle="tooltip" data-html="true" data-placement="top" data-trigger="hover" title="<h6>' + pack.BatteryBrand + '<br>' + pack.BatteryModel + '</h6>" style="background-image: linear-gradient(to right, ' + batteryColourRGB + ' 90%, ' + batteryRingColourRGB + ' 10%); border: 1px solid black; color: black;">' + pack.BatteryBarcode + ' | ' + pack.Capacity + '</button> <i class="far fa-check-circle fa-lg" id="icon' + pack.BatteryBarcode + '" style="display: none;"> </i><button type="button" class="btn btn-danger" id="btnDeleteBatteryID' + pack.BatteryID + '" title="Delete"><i class="fa fa-trash-o"></i></button></div>';
                packHTML += '<div><br><button type="button" id="' + pack.BatteryBarcode + '" class="btn btn-success" data-toggle="tooltip" data-html="true" data-placement="top" data-trigger="hover" title="<h6>' + pack.BatteryBrand + '<br>' + pack.BatteryModel + '</h6>" style="background-image: linear-gradient(to right, ' + batteryColourRGB + ' 90%, ' + batteryRingColourRGB + ' 10%); border: 1px solid black; color: black;">' + pack.BatteryBarcode + ' | ' + pack.Capacity + '</button> <i class="far fa-check-circle fa-lg" id="icon' + pack.BatteryBarcode + '" style="display: none;"> </i><button type="button" class="btn btn-danger" id="btnDeleteBatteryID' + pack.BatteryID + '" title="Delete"><i class="fa fa-trash-o"></i></button></div>';
                $(document).off('click', '#btnDeleteBatteryID' + pack.BatteryID);
                $(document).on('click', '#btnDeleteBatteryID' + pack.BatteryID, function () {
                    if (confirm('Are you sure you want to remove Battery: ' + pack.BatteryBarcode + ' ?')) {
                        deleteBatteryFromPack(pack.BatteryID, pack.Capacity);
                    } else {

                    }
                });
            });
            packHTML += '</div>';
        });
        $('#batteryPackBody').append(packHTML);
        $('[data-toggle="tooltip"]').tooltip();
        setBatteriesFound();
    }

    function refreshSubPackCapacity(varArrayKey) {
        var totalSubPackCapacity = 0;
        $.each(objBatterySubPack[varArrayKey].batteries, function (index, pack) {
            totalSubPackCapacity += parseInt(pack.Capacity);
        });
        if (parseInt(objBatterySubPack[varArrayKey].sum) !== totalSubPackCapacity) {
            var varBatterySubPackID = objBatterySubPack[varArrayKey].BatterySubPackID;
            $.ajax({
                type: 'POST',
                url: './ajax_php/update_battery_subpack_capacity.php',
                data: { BatterySubPackID: varBatterySubPackID, BatterySubPackCapacity: totalSubPackCapacity },
                success: function (data) {
                    if (data) {
                        // console.log(data);
                        window.scrollTo({ top: 0, behavior: 'auto' });
                        $('#divWarning').hide();
                        $('#spanWarning').text('');
                        $('#spanInfo').text('Capacity successfully updated on Sub Pack: ' + (varArrayKey + 1));
                        $('#divInfo').fadeIn('slow', function () {
                            $('#divInfo').delay(1000).fadeOut('slow');
                        });
                        setTimeout(function () {
                            // clearForm();
                            getBatteryPack();
                            $('html, body').animate({
                                scrollTop: $('#batteryPack').offset().top
                            }, 'fast');
                        }, 2000);
                    } else {
                        alert('ERROR: No Data');
                    }
                }
            });
        } else {
            window.scrollTo({ top: 0, behavior: 'auto' });
            $('#divWarning').hide();
            $('#spanWarning').text('');
            $('#spanInfo').text('Capacity is the same on Sub Pack: ' + (varArrayKey + 1));
            $('#divInfo').fadeIn('slow', function () {
                $('#divInfo').delay(1000).fadeOut('slow');
            });
            setTimeout(function () {
                $('html, body').animate({
                    scrollTop: $('#batteryPack').offset().top
                }, 'fast');
            }, 2000);
        }
    }

    function addBatteryToSubPack(varBatteryBarcode, varBatterySubPackID) {
        $.ajax({
            type: 'POST',
            url: './ajax_php/add_battery_assigned_pack.php',
            data: { BatteryBarcode: varBatteryBarcode, BatterySubPackID: varBatterySubPackID },
            success: function (data) {
                if (data) {
                    // console.log(data);
                    switch (data) {
                        case 'E1':
                            // Battery Already Assigned to a Pack
                            $('#divInfo').hide();
                            $('#spanInfo').text('');
                            $('#divWarning').show();
                            $('#spanWarning').text('Battery Barcode: "' + varBatteryBarcode + '" is already assigned to a Pack');
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                            break;
                        case 'E2':
                            // Battery Barcode does not exist
                            $('#divInfo').hide();
                            $('#spanInfo').text('');
                            $('#divWarning').show();
                            $('#spanWarning').text('Battery Barcode: "' + varBatteryBarcode + '" does not exist');
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                            break;
                        case 'E3':
                            // Create Battery Assigned SQL Error
                            $('#divInfo').hide();
                            $('#spanInfo').text('');
                            $('#divWarning').show();
                            $('#spanWarning').text('Create Battery Assigned SQL Error');
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                            break;
                        case 'E4':
                            // Missing PHP AJAX POST Input
                            $('#divInfo').hide();
                            $('#spanInfo').text('');
                            $('#divWarning').show();
                            $('#spanWarning').text('Missing PHP AJAX POST Input');
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                            break;
                        case 'E5':
                            // Battery does not have a discharge record
                            $('#divInfo').hide();
                            $('#spanInfo').text('');
                            $('#divWarning').show();
                            $('#spanWarning').text('Battery Barcode: "' + varBatteryBarcode + '" does not have a discharge record');
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                            break;
                        case 'E6':
                            // Battery does not have a discharge record
                            $('#divInfo').hide();
                            $('#spanInfo').text('');
                            $('#divWarning').show();
                            $('#spanWarning').text('Sub Pack Capacity Missing');
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                            break;
                        case 'S0':
                            // Successful
                            window.scrollTo({ top: 0, behavior: 'auto' });
                            $('#divWarning').hide();
                            $('#spanWarning').text('');
                            $('#spanInfo').text('Battery Barcode: "' + varBatteryBarcode + '" added to Sub Pack');
                            $('#divInfo').fadeIn('slow', function () {
                                $('#divInfo').delay(1000).fadeOut('slow');
                            });
                            setTimeout(function () {
                                // clearForm();
                                getBatteryBarcodes();
                                getBatteryPack();
                                $('html, body').animate({
                                    scrollTop: $('#batteryPack').offset().top
                                }, 'fast');
                            }, 2000);
                            break;
                    }
                } else {
                    alert('ERROR: No Data');
                }
            }
        });
    }

    function deleteBatteryFromPack(varBatteryID, varBatteryCapacity) {
        $.ajax({
            type: 'POST',
            url: './ajax_php/delete_battery_assigned_pack.php',
            data: { BatteryID: varBatteryID, Capacity: varBatteryCapacity },
            success: function (data) {
                if (data) {
                    // console.log(data);
                    window.scrollTo({ top: 0, behavior: 'auto' });
                    $('#divWarning').hide();
                    $('#spanWarning').text('');
                    $('#spanInfo').text('Battery Removed From Pack');
                    $('#divInfo').fadeIn('slow', function () {
                        $('#divInfo').delay(1000).fadeOut('slow');
                    });
                    setTimeout(function () {
                        // clearForm();
                        getBatteryBarcodes();
                        getBatteryPack();
                        $('html, body').animate({
                            scrollTop: $('#batteryPack').offset().top
                        }, 'fast');
                    }, 2000);
                } else {
                    alert('ERROR: No Data');
                }
            }
        });
    }

    function getBatteryBarcodes() {
        objBatteryBarcodes = [];
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_barcodes.php',
            data: { Filter: 'NotAssigned' },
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
        $('#spanWarning').text('');
        $('#divInfo').hide();
        $('#spanInfo').text('');
    }

    function showForm() {
        $('#inputForm').show();
        $('#batteryPack').show();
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