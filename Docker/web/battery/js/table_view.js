$(document).ready(function () {
    $('#btnExportToCSV').hide();
    var objTable = [];
    var tableName = '';
    var tablePage = '';
    var table = getUrlVars()['table'];

    switch (table) {
        case 'view_all_batteries':
            tableName = 'View All Batteries';
            tablePage = 'get_table_batteries';
            break;
        case 'view_all_faulty_batteries':
            tableName = 'View All Faulty Batteries';
            tablePage = 'get_table_batteries_faulty';
            break;
        case 'view_battery_types':
            tableName = 'View All Battery Types';
            tablePage = 'get_table_battery_type';
            break;
        case 'view_battery_discharge':
            tableName = 'View All Battery Discharge Records';
            tablePage = 'get_table_battery_discharge';
            break;
        case 'view_battery_charge':
            tableName = 'View All Battery Charge Records';
            tablePage = 'get_table_battery_charge';
            break;
        case 'view_battery_packs':
            tableName = 'View All Battery Packs';
            tablePage = 'get_table_battery_packs';
            break;
        case 'view_battery_discharge_latest':
            tableName = 'View Latest 50 Battery Discharge Records';
            tablePage = 'get_table_battery_discharge_latest';
            break;
        case 'view_battery_charge_latest':
            tableName = 'View Latest 50 Battery Charge Records';
            tablePage = 'get_table_battery_charge_latest';
            break;
        default:
    }

    $(document).attr('title', tableName);
    $('#page-title').text(tableName);

    // Load the colour name -> rgb map once, then build the table. The map
    // is used to paint cells whose column name contains "Colour" or "Color"
    // (e.g. "BatteryColour", "BatteryRingColour") with the actual color
    // they reference, making the table visually scannable for colour-coded
    // cell identification.
    var colourMap = {};
    $.ajax({
        type: 'GET',
        url: './ajax_php/get_colour_map.php',
        success: function (data) {
            if (data) {
                try {
                    var rows = JSON.parse(data);
                    rows.forEach(function (r) {
                        colourMap[r.ColourName] = r.ColorCode;
                    });
                } catch (e) {
                    // Bad JSON — leave colourMap empty; table still renders
                    // without painted cells.
                }
            }
            getBatteryTable(tablePage);
        },
        error: function () {
            // Colour map failed to load; still render the table.
            getBatteryTable(tablePage);
        }
    });

    // Decide a readable text color (black or white) for a given rgb
    // background, using perceived luminance. Light backgrounds get
    // black text, dark backgrounds get white.
    function contrastTextColor(rgbString) {
        // Parse "rgb(r,g,b)" into components.
        var m = /rgb\s*\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/i.exec(rgbString || '');
        if (!m) return '#ffffff';
        var r = parseInt(m[1], 10), g = parseInt(m[2], 10), b = parseInt(m[3], 10);
        // Standard relative-luminance approximation.
        var lum = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
        return lum > 0.6 ? '#000000' : '#ffffff';
    }

    // Returns inline-style attribute for a cell whose value is a colour
    // name in the colour map, or "" if the column isn't a colour column
    // or the value isn't found in the map.
    function cellColourStyle(columnKey, value) {
        if (!value) return '';
        if (!/colou?r/i.test(columnKey)) return '';
        var rgb = colourMap[value];
        if (!rgb) return '';
        return ' style="background-color:' + rgb + ' !important;color:' + contrastTextColor(rgb) + ' !important;"';
    }

    // Build an inline SVG fuel gauge representing cell health (Capacity
    // vs. BatteryRatedCapacity). Returned as a <td>'s innerHTML — the
    // surrounding cell paints background/border so the gauge floats on
    // the row's existing color scheme.
    //
    // Health bands (typical 18650 conventions):
    //   ≥80% green   — healthy, retains good capacity
    //   60–80% yellow — usable but degraded
    //   <60% red     — significantly worn
    function buildCellHealthGauge(measured, rated) {
        measured = parseFloat(measured);
        rated = parseFloat(rated);
        if (!isFinite(measured) || !isFinite(rated) || rated <= 0 || measured <= 0) {
            return '<span style="color:var(--text-muted,#888);font-size:12px;">no data</span>';
        }
        var pct = (measured / rated) * 100;
        var pctClamped = Math.max(0, Math.min(110, pct)); // allow slight overshoot
        var fillWidth = (Math.min(100, pctClamped) / 100) * 96; // 96px usable width
        var color;
        if (pct >= 80) color = '#33dd66';        // green
        else if (pct >= 60) color = '#ffcc00';   // yellow
        else color = '#ff4040';                  // red
        var label = pct.toFixed(0) + '%';
        return (
            '<svg width="120" height="22" viewBox="0 0 120 22" xmlns="http://www.w3.org/2000/svg" style="vertical-align:middle;">' +
              // Tank outline
              '<rect x="1" y="1" width="100" height="20" rx="3" ry="3" ' +
                'fill="rgba(0,0,0,0.3)" stroke="#666" stroke-width="1"/>' +
              // Fill bar
              '<rect x="3" y="3" width="' + fillWidth.toFixed(1) + '" height="16" rx="2" ry="2" ' +
                'fill="' + color + '"/>' +
              // Battery "tip" on the right of the tank
              '<rect x="101" y="7" width="3" height="8" fill="#666"/>' +
              // Percentage label
              '<text x="108" y="16" font-size="11" font-family="sans-serif" fill="' + color + '" ' +
                'font-weight="bold">' + label + '</text>' +
            '</svg>'
        );
    }

    // Turn a barcode into a link to that cell's test report.
    //
    // ONLY on tables whose rows are CELLS, not test events. generate_cell_report
    // resolves a barcode to its MOST RECENT discharge, so linking a row in the
    // discharge-history table would open the latest report rather than the one
    // that row represents -- plausible-looking and wrong. The caller gates on the
    // table having both BatteryBarcode and Capacity, which is true of the battery
    // listings and not of the event listings.
    //
    // A row with no capacity has never completed a discharge, so there is no
    // report to open and the barcode stays plain text -- the same judgement the
    // Cell Health column already makes when it prints "no data". Linking it would
    // just produce a 404, and several cells in the list are in that state.
    function buildBarcodeCell(value, row) {
        var txt = String(value == null ? '' : value);
        if (txt === '') return '';
        var cap = parseFloat(row.Capacity);
        if (!isFinite(cap) || cap <= 0) return escHtml(txt);
        return '<a href="./ajax_php/generate_cell_report.php?barcode=' +
               encodeURIComponent(txt) + '" target="_blank" rel="noopener" ' +
               'style="color:#6fb3ff; text-decoration:underline;" ' +
               'title="Open the test report for this cell">' + escHtml(txt) + '</a>';
    }

    // The table builder concatenates raw values straight into HTML, so anything
    // wrapped in markup here has to be escaped explicitly -- a barcode is
    // user-supplied data that has arrived from a scanner.
    function escHtml(t) {
        return String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function getBatteryTable(tablePage) {
        $.ajax({
            type: 'GET',
            url: './ajax_php/' + tablePage + '.php',
            success: function (data) {
                if (data) {
                    objTable = JSON.parse(data);
                    // console.log(objTable);
                    if (objTable.length >= 1) {
                        // Decide whether to inject a synthetic "Cell Health"
                        // column — only when both Capacity and Battery Rated
                        // Capacity are present in the row, so this auto-
                        // activates on view_all_batteries and stays out of
                        // the way for other tables.
                        var sample = objTable[0];
                        var injectCellHealth = (
                            sample.hasOwnProperty('Capacity') &&
                            sample.hasOwnProperty('BatteryRatedCapacity')
                        );

                        // Same gate as Cell Health: rows are cells, not events.
                        var linkBarcodes = (
                            sample.hasOwnProperty('BatteryBarcode') &&
                            sample.hasOwnProperty('Capacity')
                        );

                        varTable = '<table id="datatable-basic" class="table table-sorting table-hover datatable" style="width:100%">';
                        varTable += '<thead><tr>';

                        $.each(objTable[0], function (key) {
                            var newwKey = key.replace(/([A-Z])/g, ' $1').trim();
                            varTable += '<th>' + newwKey + '</th>';
                            if (injectCellHealth && key === 'Capacity') {
                                varTable += '<th>Cell Health</th>';
                            }
                        });

                        varTable += '</tr></thead><tbody>';

                        $.each(objTable, function (i) {
                            var row = this;
                            varTable += '<tr>';
                            $.each(row, function (key, value) {
                                if (!value) value = '';
                                var styleAttr = cellColourStyle(key, value);
                                var cellHtml = (linkBarcodes && key === 'BatteryBarcode')
                                             ? buildBarcodeCell(value, row)
                                             : value;
                                varTable += '<td' + styleAttr + '>' + cellHtml + '</td>';
                                if (injectCellHealth && key === 'Capacity') {
                                    varTable += '<td>' + buildCellHealthGauge(row.Capacity, row.BatteryRatedCapacity) + '</td>';
                                }
                            });
                            varTable += '</tr>';
                        });
                        varTable += '</tbody></table>';

                        $('#MainTable').append(varTable);

                        // Datatable with Scrolling
                        $('#datatable-basic').dataTable(
                            {
                                //scrollY: '500px',
                                //scrollCollapse: true,
                                paging: true,
                                scrollX: true
                            });
                    }
                    $('#btnExportToCSV').click(function () {
                        downloadCSV({ filename: tablePage + '.csv' });
                    });
                    $('#btnExportToCSV').show();
                } else {

                }
            }
        });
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
            data: objTable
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

    function getUrlVars() {
        var vars = {};
        var parts = window.location.href.replace(/[?&]+([^=&]+)=([^&]*)/gi, function (m, key, value) {
            vars[key] = value;
        });
        return vars;
    }


});

// fix each iframe src when back button is clicked

$(function () {
    $('iframe').each(function () {
        this.src = this.src;
    });
});
