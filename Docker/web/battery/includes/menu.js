$(function () {
    $('#sidebar-nav').on('click', 'a', function () {
        var childID = '#' + $(this).closest('.panel').find('.collapse').attr('id');
        var parentID = '#' + $(this).parents('div').eq(0).attr('id');

        if (childID != parentID && parentID != '#sidebar-nav') {
            localStorage.setItem('dataChild', childID);
            localStorage.setItem('dataParent', parentID);
        } else {
            localStorage.setItem('dataChild', childID);
        }
    });
    var dataParent = localStorage.getItem('dataParent');
    var dataChild = localStorage.getItem('dataChild');
    if (dataChild) {
        $(dataChild).collapse('show');
        // localStorage.removeItem('dataChild');
    }
    if (dataParent) {
        $(dataParent).collapse('show');
        // localStorage.removeItem('dataParent');
    }

    // ****************************************************
    var pagePath = window.location.pathname;
    var pageName = pagePath.split("/").pop();
    // console.log(pageName);
    localStorage.setItem('lastPage', pageName);
});