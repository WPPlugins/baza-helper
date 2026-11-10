/* Cookie banner settings: one block of texts per language, the select shows the chosen one. */
(function () {
    'use strict';
    var select = document.querySelector('[data-cookie-lang]');
    if (!select) return;
    var blocks = document.querySelectorAll('.baza-helper-cookie-lang');
    function show() {
        blocks.forEach(function (block) {
            block.hidden = block.getAttribute('data-cookie-locale') !== select.value;
        });
    }
    select.addEventListener('change', show);
    show();
})();
