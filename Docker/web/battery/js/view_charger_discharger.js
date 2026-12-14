$(document).ready(function () {
    var objCDUnit;
    var objCDUnitChargeCycles;
    var objCDUnitDischargeCycles;
    var selectedCDUnit = 0;
    var userHash = '';

    $('#ChargeCycles').hide();
    $('#DischargeCycles').hide();

    $.ajax({
        type: 'GET',
        url: './ajax_php/get_user_hash.php',
        success: function (data) {
            if (data) {
                // console.log(data);                
                userHash = data;
                $('#txtUserHash').val(userHash);
            } else {

            }
        }
    });

    getCDUnit();

    $('#lstCDUnit').change(function () {
        selectedCDUnit = $(this).find(':selected').val();
        fillForm();
    });

    $('#btnLiveViewModule').click(function () {
        window.open('./module_view.php?CDUnitID=' + objCDUnit[selectedCDUnit].CDUnitID);
    });

    $('#btnDeleteCD').click(function () {
        if (confirm('Are you sure you want to delete Charger / Discharger: "' + objCDUnit[selectedCDUnit].CDUnitID + " - " + objCDUnit[selectedCDUnit].CDTypeName + '"?')) {
            deleteCDUnit();
        } else {

        }
    });

    function getCDUnit() {
        $.ajax({
            type: 'GET',
            url: './ajax_php/get_charger_discharger_unit.php',
            success: function (data) {
                if (data) {
                    objCDUnit = JSON.parse(data);
                    if (objCDUnit.length >= 1) {
                        $.each(objCDUnit, function (key, value) {
                            if (objCDUnit[key].Decommissioned == 0) {
                                if (objCDUnit[key].UserDescription == null || objCDUnit[key].UserDescription == "") {
                                    $('#lstCDUnit').append(new Option(objCDUnit[key].CDUnitID + " - " + objCDUnit[key].CDTypeName, key));
                                } else {
                                    $('#lstCDUnit').append(new Option(objCDUnit[key].CDUnitID + " - " + objCDUnit[key].CDTypeName + " - " + objCDUnit[key].UserDescription, key));
                                }
                            }
                        });
                    }
                    fillForm();
                } else {
                    $('#CDUnitID').hide();
                    alert("No Charger / Dischargers Found");
                }
            }
        });
    }



    function getCDUnitChargeCycles() {
        var varCDUnitID = objCDUnit[selectedCDUnit].CDUnitID;
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_charge_count.php',
            data: { CDUnitID: varCDUnitID },
            success: function (data) {
                if (data) {
                    objCDUnitChargeCycles = JSON.parse(data);
                    // console.log(objCDUnitChargeCycles);
                    // alert(objCDUnitChargeCycles[0].TotalNumberChargeRecords);
                    $('#txtChargeCycles').val(objCDUnitChargeCycles[0].TotalNumberChargeRecords);

                } else {

                }
            }
        });
    }

    function getCDUnitDischargeCycles() {
        var varCDUnitID = objCDUnit[selectedCDUnit].CDUnitID;
        $.ajax({
            type: 'POST',
            url: './ajax_php/get_battery_discharge_count.php',
            data: { CDUnitID: varCDUnitID },
            success: function (data) {
                if (data) {
                    objCDUnitDischargeCycles = JSON.parse(data);
                    // console.log(objCDUnitDischargeCycles);
                    // alert(objCDUnitDischargeCycles[0].TotalNumberDischargeRecords);
                    $('#txtDischargeCycles').val(objCDUnitDischargeCycles[0].TotalNumberDischargeRecords);
                } else {

                }
            }
        });
    }



    function fillForm() {
        $('#txtCDUnitID').val(objCDUnit[selectedCDUnit].CDUnitID);
        $('#txtCDUnitName').val(objCDUnit[selectedCDUnit].CDTypeName);
        $('#txtUserDescription').val(objCDUnit[selectedCDUnit].UserDescription);
        if (objCDUnit[selectedCDUnit].CDTypeAuto == 1) {
            $('#CDUnitID').show();
            $('#spanCDUnitID').text(' ' + objCDUnit[selectedCDUnit].CDUnitID + ' ');
        } else {
            $('#CDUnitID').hide();
        }
        if (objCDUnit[selectedCDUnit].CDTypeFunction == 1) {
            getCDUnitChargeCycles();
            $('#ChargeCycles').show();
            $('#DischargeCycles').hide();
        } else if (objCDUnit[selectedCDUnit].CDTypeFunction == 2) {
            getCDUnitDischargeCycles();
            $('#ChargeCycles').hide();
            $('#DischargeCycles').show();
        } else if (objCDUnit[selectedCDUnit].CDTypeFunction == 3) {
            getCDUnitChargeCycles();
            getCDUnitDischargeCycles();
            $('#ChargeCycles').show();
            $('#DischargeCycles').show();
        }
    }
});