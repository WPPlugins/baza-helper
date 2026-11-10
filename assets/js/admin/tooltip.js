/**
 * Baza Helper tooltip: one bubble for the whole admin.
 *
 * Put the text on any element: data-baza-helper-tip="Text", and where it should go (data-baza-helper-tip-place="top|bottom|start|end",
 * default top; it flips to the other side when there is no room). Inside the plugin's pages (.baza-helper-wrap) and the places that carry
 * .baza-helper-tooltip-scope, a plain title="" is taken over the first time the element is pointed at, so the browser's own grey
 * tooltip never shows and no markup has to change. An element without a text of its own (an icon button) gets the tip as aria-label.
 *
 * It opens on hover (after a short delay, at once when another one was just open) and on keyboard focus, closes on leaving, blur, Escape,
 * scroll, click and touch, and sets aria-describedby while it is open. Delegated: elements added later work without any call.
 */
(function (window, document) {
    'use strict';

    if (window.bazaHelperTooltip) return;

    var ATTR = 'data-baza-helper-tip';
    var PLACE = 'data-baza-helper-tip-place';
    var SCOPE = '.baza-helper-wrap, .baza-helper-tooltip-scope';
    var DELAY = 350;
    var GAP = 8;
    var EDGE = 8;
    var bubble = null;
    var current = null;
    var timer = 0;
    var lastClosed = 0;

    function make() {
        if (bubble) return bubble;
        bubble = document.createElement('div');
        bubble.id = 'baza-helper-tooltip';
        bubble.className = 'baza-helper-tooltip';
        bubble.setAttribute('role', 'tooltip');
        bubble.hidden = true;
        document.body.appendChild(bubble);
        return bubble;
    }

    // Takes a title="" over: the text moves to the data attribute and the native tooltip is gone.
    function adopt(el) {
        if (!el || el.nodeType !== 1 || el.hasAttribute(ATTR)) return;
        var title = el.getAttribute('title');
        if (!title || !title.trim() || !el.closest(SCOPE)) return;
        el.setAttribute(ATTR, title.trim());
        el.removeAttribute('title');
        if (!el.hasAttribute('aria-label') && !el.hasAttribute('aria-labelledby') && !(el.textContent || '').trim()) el.setAttribute('aria-label', title.trim());
    }

    function target(node) {
        if (!node || !node.closest) return null;
        var el = node.closest('[' + ATTR + '],[title]');
        if (!el) return null;
        adopt(el);
        return el.hasAttribute(ATTR) ? el : null;
    }

    function place(el) {
        var tip = make(), rect = el.getBoundingClientRect(), vw = document.documentElement.clientWidth, vh = document.documentElement.clientHeight;
        var want = el.getAttribute(PLACE) || 'top', rtl = document.documentElement.dir === 'rtl';
        if (want === 'start') want = rtl ? 'right' : 'left';
        if (want === 'end') want = rtl ? 'left' : 'right';
        tip.style.left = '0px';
        tip.style.top = '0px';
        var w = tip.offsetWidth, h = tip.offsetHeight, side = want;
        // Flip to the opposite side when the wanted one has no room.
        if (side === 'top' && rect.top - h - GAP < EDGE) side = 'bottom';
        else if (side === 'bottom' && rect.bottom + h + GAP > vh - EDGE) side = 'top';
        else if (side === 'left' && rect.left - w - GAP < EDGE) side = 'right';
        else if (side === 'right' && rect.right + w + GAP > vw - EDGE) side = 'left';
        var x, y;
        if (side === 'top' || side === 'bottom') {
            x = rect.left + rect.width / 2 - w / 2;
            y = side === 'top' ? rect.top - h - GAP : rect.bottom + GAP;
        } else {
            y = rect.top + rect.height / 2 - h / 2;
            x = side === 'left' ? rect.left - w - GAP : rect.right + GAP;
        }
        var cx = Math.max(EDGE, Math.min(x, vw - w - EDGE)), cy = Math.max(EDGE, Math.min(y, vh - h - EDGE));
        tip.style.left = Math.round(cx) + 'px';
        tip.style.top = Math.round(cy) + 'px';
        tip.setAttribute('data-side', side);
        // The arrow stays on the element even when the bubble was pushed back inside the window.
        if (side === 'top' || side === 'bottom') tip.style.setProperty('--baza-helper-tip-arrow', Math.round(Math.max(10, Math.min(w - 10, rect.left + rect.width / 2 - cx))) + 'px');
        else tip.style.setProperty('--baza-helper-tip-arrow', Math.round(Math.max(10, Math.min(h - 10, rect.top + rect.height / 2 - cy))) + 'px');
    }

    function show(el) {
        var tip = make(), text = el.getAttribute(ATTR);
        if (!text || !document.body.contains(el)) return;
        current = el;
        tip.textContent = text;
        tip.classList.toggle('is-dark-scheme', document.body.classList.contains('bbc-theme-dark') || !!el.closest('[data-scheme="dark"]'));
        tip.hidden = false;
        tip.classList.remove('is-visible');
        place(el);
        el.setAttribute('aria-describedby', tip.id);
        window.requestAnimationFrame(function () { tip.classList.add('is-visible'); });
    }

    function hide() {
        window.clearTimeout(timer);
        timer = 0;
        if (!current) return;
        current.removeAttribute('aria-describedby');
        current = null;
        lastClosed = Date.now();
        if (bubble) {
            bubble.classList.remove('is-visible');
            bubble.hidden = true;
        }
    }

    function open(el, now) {
        if (el === current) return;
        hide();
        // A second tooltip right after the first one opens at once; the first one waits a moment.
        var wait = now || Date.now() - lastClosed < 300 ? 0 : DELAY;
        if (!wait) { show(el); return; }
        timer = window.setTimeout(function () { show(el); }, wait);
    }

    document.addEventListener('mouseover', function (event) {
        if (event.pointerType === 'touch') return;
        var el = target(event.target);
        if (el) open(el, false); else if (current && !current.contains(event.target)) hide();
    }, true);
    document.addEventListener('mouseout', function (event) {
        if (current && event.target && current.contains(event.target) && !current.contains(event.relatedTarget)) hide();
        else if (timer && !event.relatedTarget) hide();
    }, true);
    document.addEventListener('focusin', function (event) {
        var el = target(event.target);
        // Focus by the keyboard only: a click gives focus too and must not pop a bubble.
        if (el && el.matches && el.matches(':focus-visible')) open(el, true);
    }, true);
    document.addEventListener('focusout', hide, true);
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') hide(); }, true);
    document.addEventListener('pointerdown', hide, true);
    window.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);

    // For scripts that build elements and want the text right now.
    window.bazaHelperTooltip = { hide: hide, adopt: adopt };
})(window, document);
