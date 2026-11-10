/* Consent choices are site-wide; tracking providers remain owned by ULPTracking. */
(function () {
    'use strict';
    var box = document.getElementById('theme-cookie-consent');
    var wrap = document.getElementById('baza-helper-cookie');
    if (!box || !wrap) return;
    var icon = wrap.querySelector('.baza-helper-cookie__icon');
    var key = 'baza-helper-consent-v1';
    var foldKey = 'baza-helper-consent-fold';
    var analytics = box.querySelector('[name="theme-cookie-analytics"]');
    var marketing = box.querySelector('[name="theme-cookie-marketing"]');
    var saved = null;
    var folded = false;
    try {
        var candidate = JSON.parse(localStorage.getItem(key));
        if (candidate && typeof candidate.analytics === 'boolean' && typeof candidate.marketing === 'boolean') saved = candidate;
    } catch (_) { /* Storage can be unavailable. Keep the consent panel usable. */ }
    try { folded = sessionStorage.getItem(foldKey) === '1'; } catch (_) { /* Not remembered. */ }

    function apply(choice) {
        var detail = { analytics: choice.analytics === true, marketing: choice.marketing === true, immediate: choice.immediate === true };
        analytics.checked = detail.analytics;
        marketing.checked = detail.marketing;
        document.dispatchEvent(new CustomEvent('ulp:consent-request', { detail: detail }));
    }
    // The icon follows rules set in the banner settings: always, never, or after a scroll depth and while chosen sections are (not) on the screen.
    var mode = wrap.getAttribute('data-icon') || 'always';
    var after = parseInt(wrap.getAttribute('data-icon-after'), 10) || 0;
    var unit = wrap.getAttribute('data-icon-unit') === 'percent' ? 'percent' : 'px';
    function list(name) { try { var v = JSON.parse(wrap.getAttribute(name) || '[]'); return Array.isArray(v) ? v : []; } catch (_) { return []; } }
    var showSelectors = list('data-icon-show'), hideSelectors = list('data-icon-hide');
    var hideFull = wrap.getAttribute('data-icon-hide-full') === '1';
    var gap = Math.max(0, parseInt(wrap.getAttribute('data-icon-gap'), 10) || 0);
    // Filled-in scroll or section fields are rules whatever the select says ("always" next to a hide list would otherwise do nothing).
    if (mode === 'always' && (after || showSelectors.length || hideSelectors.length)) mode = 'rules';
    var inView = { show: new Set(), hide: new Set() };
    function scrolledEnough() {
        if (!after) return true;
        var y = window.pageYOffset || document.documentElement.scrollTop || 0;
        if (unit === 'percent') {
            var room = document.documentElement.scrollHeight - window.innerHeight;
            return room > 0 ? (y / room) * 100 >= after : true;
        }
        return y >= after;
    }
    function allowed() {
        if (mode === 'never') return false;
        if (mode !== 'rules') return true;
        if (!scrolledEnough()) return false;
        if (showSelectors.length && !inView.show.size) return false;
        return !(hideSelectors.length && inView.hide.size);
    }
    // The window and the icon change by fading: .is-closing fades the window out before it is hidden, .is-away fades the icon.
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var boxOpen = !box.hidden, closeTimer = 0, iconReady = false;
    function refresh() {
        if (!icon) return;
        var away = boxOpen || !allowed();
        if (!iconReady) {
            // The first time: appear from transparent, so the icon fades in instead of popping up.
            iconReady = true;
            icon.classList.add('is-away');
            icon.hidden = false;
            if (!away) window.requestAnimationFrame(function () { window.requestAnimationFrame(function () { icon.classList.remove('is-away'); }); });
            return;
        }
        icon.classList.toggle('is-away', away);
    }
    // One state at a time: the window, or the icon that opens it.
    function show(open) {
        window.clearTimeout(closeTimer);
        boxOpen = open;
        if (open) {
            box.classList.remove('is-closing');
            box.hidden = false;
        } else if (!box.hidden && !reduceMotion && iconReady) {
            box.classList.add('is-closing');
            closeTimer = window.setTimeout(function () { box.hidden = true; box.classList.remove('is-closing'); }, 260);
        } else {
            box.hidden = true;
        }
        refresh();
    }
    if (mode === 'rules') {
        var ticking = false;
        window.addEventListener('scroll', function () {
            if (ticking) return;
            ticking = true;
            window.requestAnimationFrame(function () { ticking = false; refresh(); });
        }, { passive: true });
        window.addEventListener('resize', refresh);
        if ('IntersectionObserver' in window) {
            [['show', showSelectors], ['hide', hideSelectors]].forEach(function (pair) {
                var seen = new Set();
                pair[1].forEach(function (selector) {
                    var nodes = [];
                    try { nodes = Array.prototype.slice.call(document.querySelectorAll(selector), 0, 20); } catch (_) { /* a selector that does not parse is ignored */ }
                    nodes.forEach(function (node) { seen.add(node); });
                });
                if (!seen.size) return;
                var full = pair[0] === 'hide' && hideFull;
                var observer = new IntersectionObserver(function (entries) {
                    entries.forEach(function (entry) {
                        var on = entry.isIntersecting;
                        // "Fully": the whole section is in view; a section taller than the screen counts when it fills the screen.
                        if (on && full) {
                            var root = entry.rootBounds ? entry.rootBounds.height : window.innerHeight;
                            on = entry.intersectionRatio >= 0.99 || entry.intersectionRect.height >= root - 1;
                        }
                        if (on) inView[pair[0]].add(entry.target); else inView[pair[0]].delete(entry.target);
                    });
                    refresh();
                }, { rootMargin: gap ? '-' + gap + 'px 0px -' + gap + 'px 0px' : '0px', threshold: [0, 0.25, 0.5, 0.75, 0.99, 1] });
                seen.forEach(function (node) { observer.observe(node); });
            });
        }
        // A "show only in" list whose selectors match nothing on this page cannot be met: the icon is not held back by it.
        showSelectors = showSelectors.filter(function (selector) { try { return document.querySelector(selector) !== null; } catch (_) { return false; } });
    }
    function fold(remember) {
        show(false);
        if (remember) { try { sessionStorage.setItem(foldKey, '1'); } catch (_) { /* Not remembered. */ } }
    }

    // "Count visitors who have not chosen yet": analytics (and, if set, marketing) is on from the first page until they press Reject (their button press is kept as always).
    var analyticsFirst = wrap.getAttribute('data-analytics-first') === '1';
    var marketingFirst = wrap.getAttribute('data-marketing-first') === '1';
    function initial() {
        if (saved) apply(saved);
        // Counted from the first page: what the settings allow is on, and its tags load at once, not after a touch (the switches show it).
        else if (analyticsFirst || marketingFirst) apply({ analytics: analyticsFirst, marketing: marketingFirst, immediate: true });
    }
    initial();
    show(!saved && !folded && wrap.getAttribute('data-start') !== 'icon');

    document.addEventListener('ulp:ready', initial);
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && boxOpen) { fold(true); if (icon) icon.focus(); }
    });
    // The controls are links with role="button": Space activates them like a button does.
    document.addEventListener('keydown', function (event) {
        if (event.key !== ' ' || !event.target.closest('[data-cookie-open], [data-cookie-action]')) return;
        event.preventDefault();
        event.target.click();
    });
    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-cookie-open]')) {
            event.preventDefault();
            show(true);
            try { sessionStorage.removeItem(foldKey); } catch (_) { /* Not remembered. */ }
            box.querySelector('[data-cookie-action="save"]').focus();
            return;
        }
        var button = event.target.closest('[data-cookie-action]');
        if (!button || !box.contains(button)) return;
        event.preventDefault();
        var action = button.dataset.cookieAction;
        if (action === 'minimize') {
            fold(true);
            if (icon) icon.focus();
            return;
        }
        saved = action === 'accept' ? { analytics: true, marketing: true } : action === 'reject' ? { analytics: false, marketing: false } : { analytics: analytics.checked, marketing: marketing.checked };
        try { localStorage.setItem(key, JSON.stringify(saved)); } catch (_) { /* Session-only choice. */ }
        apply(saved);
        fold(false);
        if (icon) icon.focus();
    });
})();
