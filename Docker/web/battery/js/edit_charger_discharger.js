$(document).ready(function () {
    var objCDUnit;
    var selectedCDUnit = 0;
    var userHash = '';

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

    $('#btnSave').click(function () {
        if (confirm("Are you sure?")) {
            updateCDUnit();
        } else {

        }
    });

    function deleteCDUnit() {
        var varCDUnitID = objCDUnit[selectedCDUnit].CDUnitID;
        $.ajax({
            type: 'POST',
            url: './ajax_php/delete_charger_discharger_unit.php',
            data: { CDUnitID: varCDUnitID },
            success: function (data) {
                if (data) {
                    alert(data);
                    // location.reload();
                    getCDUnit();
                } else {

                }
            }
        });
    }

    function updateCDUnit() {
        var varCDUnitID = objCDUnit[selectedCDUnit].CDUnitID;
        var varUserDescription = $('#txtUserDescription').val();
        var varDecommissioned;
        if ($("#chkDecommissioned").is(':checked')) {
            varDecommissioned = 1;
        } else {
            varDecommissioned = 0;
        }
        // console.log(varDecommissioned);
        $.ajax({
            type: 'POST',
            url: './ajax_php/update_charger_discharger_unit.php',
            data: { CDUnitID: varCDUnitID, UserDescription: varUserDescription, Decommissioned: varDecommissioned },
            success: function (data) {
                if (data) {
                    alert(data);
                } else {

                }
            }
        });
    }

    function getCDUnit() {
        clearForm();
        $.ajax({
            type: 'GET',
            url: './ajax_php/get_charger_discharger_unit.php',
            success: function (data) {
                if (data) {
                    objCDUnit = JSON.parse(data);
                    if (objCDUnit.length >= 1) {
                        $.each(objCDUnit, function (key, value) {
                            var varListOptionText = objCDUnit[key].CDUnitID + ' - ' + objCDUnit[key].CDTypeName;
                            if (!objCDUnit[key].UserDescription == null || !objCDUnit[key].UserDescription == '') {
                                varListOptionText += " - " + objCDUnit[key].UserDescription;
                            }
                            if (objCDUnit[key].Decommissioned == 1) {
                                varListOptionText += " (Decommissioned)";
                            }
                            $('#lstCDUnit').append(new Option(varListOptionText, key));
                        });
                    }
                    selectedCDUnit = 0;
                    fillForm();
                } else {
                    $('#CDUnitID').hide();
                    alert("No Charger / Dischargers Found");
                }
            }
        });
    }

    function clearForm() {
        $('#divWarning').hide();
        $('#spanWarning').text('');
        $('#divInfo').hide();
        $('#spanInfo').text('');
        $('#lstCDUnit').val([]);
        $('#lstCDUnit').empty();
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
        if (objCDUnit[selectedCDUnit].Decommissioned == 1) {
            $("#chkDecommissioned").prop("checked", true);
        } else {
            $("#chkDecommissioned").prop("checked", false);
        }

    }


});