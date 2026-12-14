$(document).ready(function () {
    getBatteryTable();

    function getBatteryTable() {
        $.ajax({
            type: 'GET',
            url: './ajax_php/get_table_batteries.php',
            success: function (data) {
                if (data) {
                    objTable = JSON.parse(data);
                    if (objTable.length >= 1) {
                        varTable = '<table id="datatable-basic-scrolling" class="table table-sorting table-hover datatable">';
                        varTable += '<thead><tr>';

                        $.each(objTable[0], function (key) {
                            var newwKey = key.replace(/([A-Z])/g, ' $1').trim();
                            varTable += '<th>' + newwKey + '</th>';
                        });

                        varTable += '</tr></thead><tbody>';

                        $.each(objTable, function (i) {
                            varTable += '<tr>';
                            $.each(this, function (key, value) {
                                {
                                    varTable += '<td>' + value + '</td>';
                                }
                            });
                            varTable += '</tr>';
                        });
                        varTable += '</tbody></table>';

                        $('#MainTable').append(varTable);

                        // Datatable with Scrolling
                        $('#datatable-basic-scrolling').dataTable(
                            {
                                //scrollY: '500px',
                                //scrollCollapse: true,
                                paging: true
                            });
                    }
                } else {

                }
            }
        });
    }
});

// fix each iframe src when back button is clicked

$(function () {
    $('iframe').each(function () {
        this.src = this.src;
    });
});