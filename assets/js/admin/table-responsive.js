/**
 * One responsive behaviour for the tables of the admin (the look is in _admin-shared.scss, "baza-helper-table"): every table of the
 * list below gets the common class, and every cell gets the name of its column (data-label), which the narrow-screen layout shows in
 * front of the value. Tables that are drawn later by a script are picked up when they appear. A table that must stay a table on a
 * phone carries the class "no-stack".
 */
(function () {
    'use strict';
    var SELECTOR = [
        '.baza-helper-diag-table:not(.baza-helper-diag-facts)', '.baza-helper-si-table:not(.is-tokens)', '.baza-helper-links-table',
        '.baza-helper-extlinks-table', '.baza-helper-av-table', '.baza-helper-cr-table', '.baza-helper-rd-table', '.baza-helper-entries-table'
    ].join(',');

    function labels(table) {
        var head = table.tHead && table.tHead.rows[0], out = [];
        if (!head) return out;
        Array.prototype.forEach.call(head.cells, function (th) {
            var text = (th.getAttribute('aria-label') || th.textContent || '').replace(/\s+/g, ' ').trim();
            for (var i = 0; i < (th.colSpan || 1); i++) out.push(text);
        });
        return out;
    }

    function prepare(table) {
        // A table that is already done, with the same number of rows, is skipped: this runs after every change of the page, and a table of a
        // thousand rows was walked cell by cell each time (Safari showed it as a page that stops answering).
        // The selector also matches a plain box (the external links list is a div that a script fills): only a real table is prepared.
        if (!table.tBodies) return;
        var rows = 0;
        Array.prototype.forEach.call(table.tBodies, function (body) { rows += body.rows.length; });
        if (table.getAttribute('data-bh-rows') === String(rows)) return;
        var names = labels(table);
        if (!names.length) return;
        table.setAttribute('data-bh-rows', String(rows));
        table.classList.add('baza-helper-table');
        Array.prototype.forEach.call(table.tBodies, function (body) {
            Array.prototype.forEach.call(body.rows, function (row) {
                var col = 0;
                Array.prototype.forEach.call(row.cells, function (cell) {
                    if (!cell.hasAttribute('data-label')) cell.setAttribute('data-label', names[col] || '');
                    col += cell.colSpan || 1;
                });
            });
        });
    }

    function run() {
        pending = false;
        Array.prototype.forEach.call(document.querySelectorAll(SELECTOR), prepare);
    }

    var pending = false;
    function ask() {
        if (pending) return;
        pending = true;
        (window.requestAnimationFrame || setTimeout)(run);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
    if (window.MutationObserver) new MutationObserver(ask).observe(document.body || document.documentElement, { childList: true, subtree: true });
})();
