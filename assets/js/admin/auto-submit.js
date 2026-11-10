(function () {
    'use strict';
    // A select marked data-baza-helper-autosubmit sends its form as soon as the choice changes (the form and period filters of Entries and Journey).
    document.addEventListener('change', function (event) {
        var field = event.target;
        if (field && field.tagName === 'SELECT' && field.hasAttribute('data-baza-helper-autosubmit') && field.form) {
            field.form.submit();
        }
    });
})();
