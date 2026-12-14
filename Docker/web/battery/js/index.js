$(function () {
    localStorage.removeItem('lastPage');
    // Chart General Config and Options
    Chart.defaults.global.defaultFontColor = '#a0aeba';

    // Chart Objects
    var chartObjBatteryBrands = { chartLabels: [], chartData1: [], };
    var chartObjBatteryModels = { chartLabels: [], chartData1: [], };


    var scalesOptions = {
        xAxes: [{
            gridLines: {
                display: false
            }
        }],
        yAxes: [{
            gridLines: {
                color: '#eff3f6',
                drawBorder: false,
            },
        }]
    };


    getData();

    function getData() {
        $.ajax({
            type: 'GET',
            url: './ajax_php/get_dashboard_data.php',
            success: function (data) {
                if (data) {
                    // console.log(data);

                    objDashboardData = JSON.parse(data);
                    if (objDashboardData.length >= 1) {
                        $.each(objDashboardData, function (key, value) {
                            // Dashboard Stats
                            if (objDashboardData[key].TotalAmpHours) $('#spanTotalAmpHours').text(objDashboardData[key].TotalAmpHours + 'Ah');
                            if (objDashboardData[key].TotalKillaWattHours) $('#spanTotalKillaWattHours').text(objDashboardData[key].TotalKillaWattHours + 'kWh');
                            if (objDashboardData[key].TotalNumberOfBatteries) $('#spanTotalNumberOfBatteries').text(objDashboardData[key].TotalNumberOfBatteries);
                            if (objDashboardData[key].TotalNumberOfBatteryTypes) $('#spanTotalNumberOfBatteryTypes').text(objDashboardData[key].TotalNumberOfBatteryTypes);
                            if (objDashboardData[key].TotalNumberOfBatteriesTestedCount) $('#spanTotalNumberOfBatteriesTestedCount').text(objDashboardData[key].TotalNumberOfBatteriesTestedCount);
                            if (objDashboardData[key].TotalNumberOfBatteriesAssignedToPacks) $('#spanTotalNumberOfBatteriesAssignedToPacks').text(objDashboardData[key].TotalNumberOfBatteriesAssignedToPacks);
                            if (objDashboardData[key].TotalNumberOfBatteriesFaulty) $('#spanTotalNumberOfBatteriesFaulty').text(objDashboardData[key].TotalNumberOfBatteriesFaulty);
                            if (objDashboardData[key].TotoalPercentageOfOriginalCapacity) $('#spanTotoalPercentageOfOriginalCapacity').text(objDashboardData[key].TotoalPercentageOfOriginalCapacity + '%');


                            // Battery Brand
                            if (objDashboardData[key].BatteryBrand) chartObjBatteryBrands.chartLabels.push(objDashboardData[key].BatteryBrand);
                            if (objDashboardData[key].BatteryBrandUserCount) chartObjBatteryBrands.chartData1.push(objDashboardData[key].BatteryBrandUserCount);
                            // Battery Model
                            if (objDashboardData[key].BatteryModel) chartObjBatteryModels.chartLabels.push(objDashboardData[key].BatteryModel);
                            if (objDashboardData[key].BatteryModelUserCount) chartObjBatteryModels.chartData1.push(objDashboardData[key].BatteryModelUserCount);
                        });
                    }
                    newChart('varBatteryBrands', 'canvasBatteryBrands', chartObjBatteryBrands, 'Battery Brand');
                    newChart('varBatteryModels', 'canvasBatteryModels', chartObjBatteryModels, 'Battery Model');
                } else {
                }
            }
        });
    }


    function newChart(varChartName, chartCanvas, chartObj, chartLabel) {
        var ctxBarChart = $('#' + chartCanvas)[0].getContext('2d');
        window[varChartName] = new Chart(ctxBarChart, {
            type: 'bar',
            data: {
                labels: chartObj.chartLabels,
                datasets: [{
                    data: chartObj.chartData1,
                    label: chartLabel,
                    borderColor: 'transparent',
                    backgroundColor: 'rgba(1,153,248,.50)'
                }]
            },
            options: {
                responsive: true,
                scales: scalesOptions,
            }
        });
    }

});
