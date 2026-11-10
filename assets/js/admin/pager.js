/**
 * The one pager of every list in the admin. The markup is written by baza_helper_pager() (includes/admin/pager.php): an empty <nav>
 * with the words for Previous and Next. This file draws the buttons: Previous, the page numbers (the first and the last, the current
 * page with its neighbours, an ellipsis for each gap) and Next.
 *
 *   - A click dispatches "baza-helper:page" on the pager (it bubbles) with detail { key, page }: the page wanted.
 *   - A list the server pages: its screen listens for that event, loads the page and calls draw().
 *   - A list the browser holds: list() cuts the items into pages and this file turns them itself.
 */
(function () {
    'use strict';

    var lists = {};
    // The icon set holds the inside of a 24px svg; the wrapper is added here, as baza_helper_ui_icon() does on the server.
    function icon(name) {
        var inner = (window.BazaHelperIcons || {})[name];
        return inner ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + inner + '</svg>' : '';
    }

    // The numbers to show, in order: 0 stands for an ellipsis. A gap of one page is shown as that page, not as an ellipsis.
    function numbers(page, pages) {
        var shown = [], out = [], last = 0;
        for (var n = 1; n <= pages; n++) {
            if (n === 1 || n === pages || Math.abs(n - page) <= 1) shown.push(n);
        }
        shown.forEach(function (n) {
            if (last && n - last === 2) out.push(last + 1);
            else if (last && n - last > 2) out.push(0);
            out.push(n);
            last = n;
        });
        return out;
    }

    // `html` is true for the icons, which are markup; the numbers are plain text.
    function button(content, target, disabled, current, title, html) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'bbc-button baza-helper-pager-btn' + (current ? ' is-current' : '');
        b.setAttribute('data-pager-go', String(target));
        if (title) b.setAttribute('aria-label', title);
        if (current) b.setAttribute('aria-current', 'page');
        b.disabled = !!disabled;
        if (html) b.innerHTML = content;
        else b.textContent = content;
        return b;
    }

    // Shows or hides one pager and draws its buttons. Hidden when there is one page or none. `label` is an optional text before the numbers.
    function draw(el, page, pages, label) {
        if (!el) return;
        el.textContent = '';
        el.hidden = pages < 2;
        if (pages < 2) return;
        if (label) {
            var text = document.createElement('span');
            text.className = 'baza-helper-pager-label';
            text.textContent = label;
            el.appendChild(text);
        }
        el.appendChild(button(icon('chevron-left') || '‹', page - 1, page <= 1, false, el.getAttribute('data-prev'), !!icon('chevron-left')));
        numbers(page, pages).forEach(function (n) {
            if (!n) {
                var gap = document.createElement('span');
                gap.className = 'baza-helper-pager-gap';
                gap.setAttribute('aria-hidden', 'true');
                gap.textContent = '…';
                el.appendChild(gap);
            } else {
                el.appendChild(button(String(n), n, false, n === page, String(n)));
            }
        });
        el.appendChild(button(icon('chevron-right') || '›', page + 1, page >= pages, false, el.getAttribute('data-next'), !!icon('chevron-right')));
    }

    function pagerOf(key) {
        return document.querySelector('[data-pager="' + key + '"]');
    }

    function paint(key) {
        var s = lists[key], pages = Math.max(1, Math.ceil(s.items.length / s.per));
        s.page = Math.min(Math.max(1, s.page), pages);
        s.out.innerHTML = s.render(s.items.slice((s.page - 1) * s.per, s.page * s.per));
        draw(pagerOf(key), s.page, pages);
    }

    // A list the browser holds: `render` gets the items of one page and returns their HTML, written into `out`.
    function list(key, out, items, per, render) {
        lists[key] = { out: out, items: items, per: per, render: render, page: 1 };
        paint(key);
    }

    // A list that has nothing to show: its pager goes.
    function clear(key) {
        delete lists[key];
        draw(pagerOf(key), 1, 0);
    }

    document.addEventListener('baza-helper:page', function (event) {
        var key = event.detail && event.detail.key;
        if (!lists[key]) return;
        lists[key].page = event.detail.page;
        paint(key);
    });

    document.addEventListener('click', function (event) {
        var go = event.target.closest && event.target.closest('[data-pager-go]');
        var pager = go && go.closest('[data-pager]');
        if (!pager || go.disabled) return;
        event.preventDefault();
        pager.dispatchEvent(new CustomEvent('baza-helper:page', {
            bubbles: true,
            detail: { key: pager.getAttribute('data-pager'), page: parseInt(go.getAttribute('data-pager-go'), 10) }
        }));
    });

    window.BazaHelperPager = { draw: draw, list: list, clear: clear, numbers: numbers };
})();
