/*
 * Sorting by the heading of a table: a click on a heading of a table with the class `baza-helper-sortable` cycles three states: the order the rows
 * came in, ascending (arrow up), descending (arrow down), and back. Numbers (also "1 234", "12%", "3.5 KB") are compared as numbers, the rest as
 * text of the language of the page. A cell may carry `data-sort` to sort by something else than its text. A heading with `data-nosort`, a check
 * column and an empty heading do not sort. Only for tables that hold all their rows (a list that is paged by the server must be sorted by it).
 */
(function () {
    'use strict';
    var ICON = '<svg viewBox="0 0 12 16" width="10" height="14" aria-hidden="true" focusable="false"><path class="up" d="M2.5 6.2 6 2.7l3.5 3.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path class="down" d="M2.5 9.8 6 13.3l3.5-3.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';

    function cellValue(row, index) {
        var cell = row.cells[index];
        if (!cell) return '';
        var own = cell.getAttribute('data-sort');
        return own !== null ? own : (cell.textContent || '').trim();
    }
    function asNumber(text) {
        var clean = String(text).replace(/[\s  ]/g, '').replace(',', '.').replace(/[%a-zA-ZЀ-ӿ]+$/, '');
        return /^-?\d+(\.\d+)?$/.test(clean) ? parseFloat(clean) : NaN;
    }
    function compare(a, b) {
        var x = asNumber(a), y = asNumber(b);
        if (!isNaN(x) && !isNaN(y)) return x - y;
        return String(a).localeCompare(String(b), document.documentElement.lang || undefined, { numeric: true, sensitivity: 'base' });
    }

    function enhance(table) {
        if (table.getAttribute('data-sort-ready') || !table.tHead || !table.tHead.rows.length || !table.tBodies.length) return;
        table.setAttribute('data-sort-ready', '1');
        var heads = Array.prototype.slice.call(table.tHead.rows[table.tHead.rows.length - 1].cells);
        // The text a person sees in a heading: a heading that holds only a screen-reader label (an action column) has none and is not sortable.
        function visibleText(th) {
            var clone = th.cloneNode(true);
            Array.prototype.forEach.call(clone.querySelectorAll('.screen-reader-text'), function (n) { n.remove(); });
            return (clone.textContent || '').trim();
        }
        heads.forEach(function (th, index) {
            if (th.hasAttribute('data-nosort') || th.classList.contains('is-check') || th.classList.contains('check-column') || !visibleText(th)) return;
            th.classList.add('baza-helper-sortable-head');
            th.setAttribute('tabindex', '0');
            th.setAttribute('role', 'columnheader');
            th.setAttribute('aria-sort', 'none');
            th.insertAdjacentHTML('beforeend', '<span class="baza-helper-sort-icon">' + ICON + '</span>');
            var go = function () { sortBy(table, heads, th, index); };
            th.addEventListener('click', function (event) { if (!event.target.closest('a, button, input, label')) go(); });
            th.addEventListener('keydown', function (event) { if ('Enter' === event.key || ' ' === event.key) { event.preventDefault(); go(); } });
        });
    }

    function sortBy(table, heads, th, index) {
        var body = table.tBodies[0];
        var rows = Array.prototype.slice.call(body.rows);
        // The rows as they came, so that the third click can put them back.
        rows.forEach(function (row, i) { if (!row.hasAttribute('data-sort-index')) row.setAttribute('data-sort-index', i); });
        var current = th.getAttribute('aria-sort');
        var next = 'none' === current ? 'ascending' : ('ascending' === current ? 'descending' : 'none');
        heads.forEach(function (other) { if (other.classList.contains('baza-helper-sortable-head')) other.setAttribute('aria-sort', 'none'); });
        th.setAttribute('aria-sort', next);
        // A single wide cell (the "nothing here" row) stays where it is.
        var movable = rows.filter(function (row) { return !(1 === row.cells.length && row.cells[0].colSpan > 1); });
        if ('none' === next) {
            movable.sort(function (a, b) { return a.getAttribute('data-sort-index') - b.getAttribute('data-sort-index'); });
        } else {
            var sign = 'ascending' === next ? 1 : -1;
            movable.sort(function (a, b) { return sign * compare(cellValue(a, index), cellValue(b, index)) || a.getAttribute('data-sort-index') - b.getAttribute('data-sort-index'); });
        }
        movable.forEach(function (row) { body.appendChild(row); });
    }

    function scan(root) {
        (root || document).querySelectorAll('table.baza-helper-sortable').forEach(enhance);
    }
    scan();
    document.addEventListener('DOMContentLoaded', function () { scan(); });
    // Tables drawn later by a script get their headings too.
    if (window.MutationObserver) {
        new MutationObserver(function (records) {
            records.forEach(function (record) {
                Array.prototype.forEach.call(record.addedNodes, function (node) {
                    if (1 !== node.nodeType) return;
                    if (node.matches && node.matches('table.baza-helper-sortable')) enhance(node);
                    else if (node.querySelector) scan(node);
                });
            });
        }).observe(document.documentElement, { childList: true, subtree: true });
    }
    window.BazaHelperTableSort = { scan: scan };
}());
