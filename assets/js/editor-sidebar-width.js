/**
 * The block editor sidebars: drag the edge of the settings sidebar (right, Page / Block) or of the left panel (List View, Outline, the block inserter)
 * to change its width. Each width is saved for the user (see includes/helpers/sidebar-width.php); a double click on the edge puts the usual width back.
 * A handle is a fixed strip laid over the edge, so nothing is added inside the editor's own markup. The widths themselves are style rules of the helper
 * (body.baza-helper-sbw / body.baza-helper-sbl and the variables --baza-helper-sbw / --baza-helper-sbl).
 */
(function () {
    'use strict';
    var cfg = window.bazaHelperSidebarWidth || {};
    var root = document.documentElement, body = document.body;
    var min = cfg.min || 280, max = cfg.max || 900;
    var rtl = 'rtl' === (document.dir || root.dir || 'ltr');
    var frame = 0, late = 0, note, last = '';

    // side: 'right' (settings) or 'left' (list view / inserter). `region` is the element whose edge is dragged, `edge` the edge of it that faces the editor.
    var sides = [
        { key: 'right', cls: 'baza-helper-sbw', prop: '--baza-helper-sbw', width: cfg.width || 0, region: function () { return document.querySelector('.interface-complementary-area'); }, edgeIsLeft: !rtl },
        { key: 'left', cls: 'baza-helper-sbl', prop: '--baza-helper-sbl', width: cfg.left || 0, region: function () { return document.querySelector('.interface-interface-skeleton__secondary-sidebar'); }, edgeIsLeft: rtl }
    ];

    function limit(value) {
        return Math.round(Math.max(min, Math.min(max, Math.min(value, window.innerWidth * 0.6))));
    }
    function save(side, width) {
        window.clearTimeout(side.timer);
        side.timer = window.setTimeout(function () {
            var data = new URLSearchParams();
            data.set('action', 'baza_helper_sidebar_width_save');
            data.set('nonce', cfg.nonce || '');
            data.set('side', side.key);
            data.set('width', String(width));
            window.fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data }).catch(function () {});
        }, 250);
    }
    function apply(side, width) {
        side.pending = 0;
        side.width = width;
        if (width) {
            root.style.setProperty(side.prop, width + 'px');
            body.classList.add(side.cls);
        } else {
            root.style.removeProperty(side.prop);
            body.classList.remove(side.cls);
        }
        place(side);
    }
    // The handle follows its region: it is shown only while the region is open on a screen wide enough for it.
    function place(side) {
        var area = side.region();
        if (!area || window.innerWidth < 782) { side.handle.hidden = true; return; }
        var rect = area.getBoundingClientRect();
        if (rect.width < 50) { side.handle.hidden = true; side.stable = 0; return; }
        if (side.pending) {
            var now = Date.now();
            if (Math.round(rect.width) !== side.seen) { side.seen = Math.round(rect.width); side.since = now; }
            // Open and unchanged for 300 ms: the saved width goes on.
            if (now - side.since >= 300) {
                var saved = side.pending;
                side.pending = 0;
                apply(side, saved);
                return;
            }
            window.setTimeout(queue, 150);
        }
        side.handle.hidden = false;
        side.handle.style.top = rect.top + 'px';
        side.handle.style.height = rect.height + 'px';
        side.handle.style.left = (side.key === 'right' ? (rtl ? rect.right - 4 : rect.left - 4) : (rtl ? rect.left - 4 : rect.right - 4)) + 'px';
        side.handle.setAttribute('aria-valuenow', String(Math.round(rect.width)));
    }
    function placeAll() {
        frame = 0;
        sides.forEach(place);
    }
    // After a change the editor animates the width of a region (about 0.3 s): the handle is placed again when that is over.
    function queue() {
        if (!frame) frame = window.requestAnimationFrame(placeAll);
        window.clearTimeout(late);
        late = window.setTimeout(placeAll, 400);
    }
    function widthFor(side, event) {
        var area = side.region();
        if (!area) return side.width || min;
        var rect = area.getBoundingClientRect();
        // The right sidebar grows to the left, the left panel grows to the right.
        return limit(side.key === 'right' ? (rtl ? event.clientX - rect.left : rect.right - event.clientX) : (rtl ? rect.right - event.clientX : event.clientX - rect.left));
    }

    // `&sbw=debug`: a small readout in the corner, to see what the editor does with the widths while a handle is dragged.
    function report(what) {
        if ('debug' !== cfg.debug) return;
        if (!note) {
            note = document.createElement('pre');
            note.style.cssText = 'position:fixed;left:8px;bottom:8px;z-index:100002;margin:0;padding:8px 10px;background:#111;color:#9f9;font:11px/1.4 monospace;max-width:70vw;white-space:pre-wrap;pointer-events:none';
            body.appendChild(note);
        }
        if (what) last = what;
        note.textContent = 'event: ' + last + ' win=' + window.innerWidth + '\n' + sides.map(function (side) {
            var area = side.region();
            return side.key + ': width=' + side.width + ' var=' + root.style.getPropertyValue(side.prop) + ' class=' + body.classList.contains(side.cls) + ' region=' + (area ? Math.round(area.getBoundingClientRect().width) + 'px' : 'none');
        }).join('\n');
    }

    function build(side) {
        var handle = document.createElement('div');
        side.handle = handle;
        handle.className = 'baza-helper-sbw-handle';
        handle.setAttribute('role', 'separator');
        handle.setAttribute('aria-orientation', 'vertical');
        handle.setAttribute('aria-valuemin', String(min));
        handle.setAttribute('aria-valuemax', String(max));
        handle.setAttribute('aria-label', cfg.label || '');
        handle.setAttribute('title', cfg.label || '');
        handle.tabIndex = 0;
        handle.hidden = true;
        body.appendChild(handle);

        var dragging = false;
        handle.addEventListener('pointerdown', function (event) {
            if (0 !== event.button) return;
            event.preventDefault();
            dragging = true;
            handle.setPointerCapture(event.pointerId);
            handle.classList.add('is-drag');
            body.classList.add('baza-helper-sbw-drag');
            report(side.key + ' pointerdown');
        });
        handle.addEventListener('pointermove', function (event) {
            if (!dragging) return;
            apply(side, widthFor(side, event));
            report(side.key + ' move x=' + Math.round(event.clientX));
        });
        function stop(event) {
            if (!dragging) return;
            dragging = false;
            handle.classList.remove('is-drag');
            body.classList.remove('baza-helper-sbw-drag');
            try { handle.releasePointerCapture(event.pointerId); } catch (error) { /* already released */ }
            save(side, side.width);
            report(side.key + ' pointerup');
        }
        handle.addEventListener('pointerup', stop);
        handle.addEventListener('pointercancel', stop);
        handle.addEventListener('dblclick', function () { apply(side, 0); save(side, 0); });
        handle.addEventListener('keydown', function (event) {
            var step = event.shiftKey ? 60 : 20, area = side.region(), now = side.width || (area ? area.getBoundingClientRect().width : min);
            if ('ArrowLeft' === event.key || 'ArrowRight' === event.key) {
                event.preventDefault();
                var toRight = 'ArrowRight' === event.key;
                // Right sidebar: the arrow towards the editor (left) widens it. Left panel: the arrow towards the editor (right) widens it.
                var wider = side.key === 'right' ? (toRight === rtl) : (toRight !== rtl);
                apply(side, limit(now + (wider ? step : -step)));
                save(side, side.width);
            } else if ('Escape' === event.key || 'Home' === event.key) {
                apply(side, 0);
                save(side, 0);
            }
        });
        // The saved width is not put at once: while the editor opens a sidebar it animates its width, and a width forced on it then makes the sidebar
        // vanish. It is applied by place() when the region is open and its width has stopped changing.
        side.pending = side.width;
        side.width = 0;
    }

    function init() {
        // A diagnostic (`&sbw=js` in the address): the script is loaded, and does nothing.
        if ('js' === cfg.debug) return;
        sides.forEach(build);
        window.addEventListener('resize', queue);
        if (window.MutationObserver) new MutationObserver(queue).observe(document.getElementById('editor') || body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
        if (window.ResizeObserver) new ResizeObserver(queue).observe(body);
        queue();
        report('init');
        window.setTimeout(queue, 600);
    }

    if ('loading' === document.readyState) document.addEventListener('DOMContentLoaded', init); else init();
})();
