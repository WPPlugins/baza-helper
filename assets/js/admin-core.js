/* assets/js/toast.js */
try {
/* Baza Helper toast: one small notice for every screen. BazaHelperToast.show('Saved', { type: 'success' | 'error' | 'working', timeout: 4500 }). */
(function () {
    'use strict';
    function glyph(name) { return (window.BazaHelperIcons || {})[name] || ''; }
    // One round mark for every state, always the same size: a ring that turns while something happens (type 'working'), that closes into a drawn
    // tick when it is done ('success') or into a cross ('error'). It is made once for a toast and never replaced, so a change of state continues
    // the same drawing instead of starting a new one. The motion is in the stylesheet (toast.scss).
    var mark = '<svg class="baza-helper-toast-svg" viewBox="0 0 28 28" aria-hidden="true" focusable="false"><circle class="baza-helper-toast-ring" cx="14" cy="14" r="12" pathLength="1"/>'
        + '<path class="baza-helper-toast-tick" pathLength="1" d="M8.6 14.5l3.8 3.8 7-7.6"/><path class="baza-helper-toast-cross" pathLength="1" d="M10 10l8 8M18 10l-8 8"/></svg>';
    function kindOf(type) { return 'error' === type ? 'error' : ('working' === type ? 'working' : 'success'); }
    var stack = null;

    function host() {
        if (!stack) {
            stack = document.createElement('div');
            stack.className = 'baza-helper-toasts';
            stack.setAttribute('role', 'status');
            stack.setAttribute('aria-live', 'polite');
            document.body.appendChild(stack);
        }
        return stack;
    }

    function dismiss(toast) {
        if (!toast.parentNode) return;
        toast.classList.add('is-leaving');
        setTimeout(function () { if (toast.parentNode) toast.parentNode.removeChild(toast); }, 200);
    }

    // Every error pop-up has the soft low "warning" sound of the admin bar (when the person has the sound on and the bar's script is on the page);
    // errors that come together make it once.
    var warned = 0;
    function warn() {
        var now = Date.now();
        if (now - warned < 1500 || !window.BazaHelperSound || !window.BazaHelperSound.play) return;
        warned = now;
        try { window.BazaHelperSound.play('warning'); } catch (error) { /* the sound is only a courtesy */ }
    }

    function show(message, options) {
        options = options || {};
        var type = kindOf(options.type);
        if ('error' === type) warn();
        var toast = document.createElement('div');
        toast.className = 'baza-helper-toast is-' + type;
        var icon = document.createElement('span');
        icon.className = 'baza-helper-toast-icon';
        icon.innerHTML = mark;
        var text = document.createElement('p');
        text.className = 'baza-helper-toast-text';
        text.textContent = message;
        if (String(message).indexOf('\n') !== -1) text.style.whiteSpace = 'pre-line';
        var button = document.createElement('a');
        button.className = 'baza-helper-toast-close';
        button.href = '#';
        button.setAttribute('role', 'button');
        button.setAttribute('aria-label', options.closeLabel || 'Close');
        button.innerHTML = glyph('close');
        button.addEventListener('click', function (event) { event.preventDefault(); dismiss(toast); });
        toast.appendChild(icon);
        toast.appendChild(text);
        toast.appendChild(button);
        // options.href: a click on the toast itself (not on the close button) goes there.
        if (options.href) {
            toast.classList.add('is-link');
            toast.addEventListener('click', function (event) {
                if (!event.target.closest('.baza-helper-toast-close')) window.location.href = options.href;
            });
        }
        host().appendChild(toast);
        // A toast that says something is going on stays until it is changed or dismissed.
        var timeout = options.timeout === undefined ? ('working' === type ? 0 : 4500) : options.timeout;
        if (timeout > 0) setTimeout(function () { dismiss(toast); }, timeout);
        return toast;
    }

    // A toast that is kept while a job runs: update(toast, 'Reading styles...') changes its text (and its type: 'success' or 'error'),
    // then dismiss(toast, 5000) lets it go. show(message, { timeout: 0 }) returns the element and keeps it until it is dismissed.
    function update(toast, message, type) {
        if (!toast || !toast.parentNode) return;
        var text = toast.querySelector('.baza-helper-toast-text');
        if (text) text.textContent = message;
        if (type) {
            var kind = kindOf(type);
            if (!toast.classList.contains('is-' + kind)) {
                // From working to done the ring that was turning closes and the tick (or the cross) is drawn.
                var was = toast.classList.contains('is-working');
                toast.classList.remove('is-working', 'is-success', 'is-error', 'is-closing');
                toast.classList.add('is-' + kind);
                if (was && 'working' !== kind) {
                    void toast.offsetWidth; // the animations start from their first frame
                    toast.classList.add('is-closing');
                }
                if ('error' === kind) warn();
            }
        }
    }

    function later(toast, delay) {
        if (delay > 0) setTimeout(function () { dismiss(toast); }, delay); else dismiss(toast);
    }

    // Copies text and tells it in a toast (the button that was pressed keeps its own text).
    function copy(text, message) {
        var done = function () { show(message || 'Copied to the clipboard.', { type: 'success', timeout: 2500 }); };
        var fallback = function () {
            var area = document.createElement('textarea');
            area.value = text;
            area.setAttribute('readonly', '');
            area.style.cssText = 'position:fixed;opacity:0;pointer-events:none';
            document.body.appendChild(area);
            area.select();
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            document.body.removeChild(area);
            if (ok) { done(); } else { window.prompt('', text); }
        };
        if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(text).then(done, fallback); } else { fallback(); }
    }

    // The line that used to sit under a button ("Scanning 3 of 40", "No broken links") as one toast that is changed in place while a job runs and
    // goes 6 seconds after the last change (7 for an error): var say = BazaHelperToast.status(); say('Scanning...'); say('Failed', true); say('') closes it.
    // say( text, isError, working ): `working` shows the turning ring while the job runs; the next call without it closes the ring into the tick.
    function status() {
        var live = null, timer = 0;
        return function (text, isError, working) {
            clearTimeout(timer);
            if (!text) {
                if (live) later(live, 0);
                live = null;
                return;
            }
            var type = isError ? 'error' : (working ? 'working' : 'success');
            if (live && live.parentNode) update(live, text, type); else live = show(text, { type: type, timeout: 0 });
            // A job that is still running keeps its toast for a minute after the last word; a result goes in 6 seconds (7 for an error).
            timer = setTimeout(function () { if (live) later(live, 0); live = null; }, isError ? 7000 : (working ? 60000 : 6000));
        };
    }

    window.BazaHelperToast = { show: show, update: update, dismiss: later, copy: copy, status: status };

    // A picture shown large over the page: any element with `data-lightbox="<address>"` (and `data-lightbox-alt`) opens it on a click, Enter or Space; a click
    // outside the picture, the close button and Escape close it, and the focus returns to where it was. BazaHelperLightbox.open( address, alt ).
    (function () {
        var box = null, opener = null;
        function close() {
            if (!box) return;
            document.removeEventListener('keydown', onKey, true);
            box.remove();
            box = null;
            if (opener && opener.focus) opener.focus();
            opener = null;
        }
        function onKey(event) {
            if ('Escape' === event.key) { event.preventDefault(); event.stopPropagation(); close(); }
            else if ('Tab' === event.key && box) { event.preventDefault(); box.querySelector('button').focus(); }
        }
        function open(url, alt) {
            if (!url) return;
            close();
            opener = document.activeElement;
            var text = window.BazaHelperLightboxText || {};
            box = document.createElement('div');
            box.className = 'baza-helper-lightbox';
            box.setAttribute('role', 'dialog');
            box.setAttribute('aria-modal', 'true');
            var image = document.createElement('img');
            image.alt = alt || '';
            image.src = url;
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'baza-helper-lightbox-close';
            button.setAttribute('aria-label', text.close || 'Close');
            button.innerHTML = (window.BazaHelperIcons || {}).close || '×';
            box.appendChild(image);
            box.appendChild(button);
            box.addEventListener('click', function (event) { if (event.target !== image) close(); });
            document.body.appendChild(box);
            document.addEventListener('keydown', onKey, true);
            button.focus();
        }
        window.BazaHelperLightbox = { open: open, close: close };
        document.addEventListener('click', function (event) {
            var trigger = event.target && event.target.closest ? event.target.closest('[data-lightbox]') : null;
            if (!trigger || !trigger.getAttribute('data-lightbox')) return;
            event.preventDefault();
            open(trigger.getAttribute('data-lightbox'), trigger.getAttribute('data-lightbox-alt') || '');
        });
        document.addEventListener('keydown', function (event) {
            if ('Enter' !== event.key && ' ' !== event.key) return;
            var trigger = event.target && event.target.closest ? event.target.closest('[data-lightbox][tabindex]') : null;
            if (!trigger || !trigger.getAttribute('data-lightbox')) return;
            event.preventDefault();
            open(trigger.getAttribute('data-lightbox'), trigger.getAttribute('data-lightbox-alt') || '');
        });
    })();

    // A list that is loading (a page of a paged list, a new filter): it dims and says so on top, so a wait never looks like a frozen page.
    // BazaHelperLoading.start( element ) and BazaHelperLoading.stop( element ); the word comes from the page (window.BazaHelperLoadingText).
    function loadingNode(el) { return el && el.jquery ? el[0] : el; }
    window.BazaHelperLoading = {
        start: function (el, text) {
            el = loadingNode(el);
            if (!el) return;
            el.classList.add('baza-helper-is-loading');
            el.setAttribute('aria-busy', 'true');
            var note = el.querySelector(':scope > .baza-helper-loading-note');
            if (!note) {
                note = document.createElement('div');
                note.className = 'baza-helper-loading-note';
                note.setAttribute('role', 'status');
                note.appendChild(document.createElement('span')).className = 'baza-helper-loading-spin';
                note.appendChild(document.createElement('span'));
                el.appendChild(note);
            }
            note.lastChild.textContent = text || window.BazaHelperLoadingText || 'Loading…';
        },
        stop: function (el) {
            el = loadingNode(el);
            if (!el) return;
            el.classList.remove('baza-helper-is-loading');
            el.removeAttribute('aria-busy');
            var note = el.querySelector(':scope > .baza-helper-loading-note');
            if (note) note.remove();
        }
    };

    // A pop-up that hangs from an icon (the filter pop-ups) knows its place: it opens downwards or upwards, where there is more room, takes at
    // most that room (it scrolls inside) and keeps inside the window on the left. BazaHelperPop.fit( popup ).
    window.BazaHelperPop = {
        fit: function (pop) {
            pop = loadingNode(pop);
            var box = pop && pop.parentNode;
            if (!box || pop.hidden) return;
            var rect = box.getBoundingClientRect(), bar = document.getElementById('wpadminbar'), gap = 8, pad = 16;
            var top = (bar ? bar.offsetHeight : 0) + pad;
            pop.classList.remove('is-up', 'is-start');
            pop.style.maxBlockSize = 'none';
            var below = window.innerHeight - rect.bottom - gap - pad, above = rect.top - gap - top, up = pop.offsetHeight > below && above > below;
            pop.classList.toggle('is-up', up);
            pop.style.maxBlockSize = Math.max(120, Math.floor(up ? above : below)) + 'px';
            if ('rtl' !== document.documentElement.dir && rect.right - pop.offsetWidth < pad) pop.classList.add('is-start');
        }
    };

    // The filter icon of a list (markup of `baza_helper_filterbox()`): one behaviour for every screen. A click on the icon opens the pop-up (it fits
    // the room it has), a click on a choice marks it, moves the dot of the icon, keeps the choice with the person (user meta) and tells the screen
    // with the event `baza:filter` (detail: group, value); a click outside, Escape and a choice close it.
    (function () {
        function popups() { return document.querySelectorAll('[data-fb] .baza-helper-act-pop'); }
        function closeAll() {
            Array.prototype.forEach.call(popups(), function (pop) { pop.hidden = true; });
            Array.prototype.forEach.call(document.querySelectorAll('[data-fb-toggle]'), function (button) { button.setAttribute('aria-expanded', 'false'); });
        }
        document.addEventListener('click', function (event) {
            var target = event.target && event.target.closest ? event.target : null;
            if (!target) return;
            var toggle = target.closest('[data-fb-toggle]');
            if (toggle) {
                event.preventDefault();
                var pop = toggle.parentNode.querySelector('.baza-helper-act-pop'), open = pop.hidden;
                closeAll();
                pop.hidden = !open;
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (open && window.BazaHelperPop) window.BazaHelperPop.fit(pop);
                return;
            }
            var option = target.closest('[data-fb-opt]');
            if (option) {
                event.preventDefault();
                var group = option.closest('[data-fb-group]'), box = option.closest('[data-fb]'), name = group.getAttribute('data-fb-group'), value = option.getAttribute('data-value');
                Array.prototype.forEach.call(group.querySelectorAll('[data-fb-opt]'), function (item) { item.classList.toggle('is-active', item === option); });
                var off = Array.prototype.some.call(box.querySelectorAll('[data-fb-group]'), function (g) { return !g.querySelector('[data-fb-opt]').classList.contains('is-active'); });
                var dot = box.querySelector('.baza-helper-act-filterdot');
                if (dot) dot.hidden = !off;
                if (window.ajaxurl && box.getAttribute('data-fb-nonce')) {
                    var body = new URLSearchParams();
                    body.append('action', 'baza_helper_filter_save');
                    body.append('nonce', box.getAttribute('data-fb-nonce'));
                    body.append('screen', box.getAttribute('data-fb-screen') || '');
                    body.append('key', (box.getAttribute('data-fb-prefix') || '') + '_' + name);
                    body.append('value', option === group.querySelector('[data-fb-opt]') ? '' : value);
                    window.fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body }).catch(function () { /* the choice still works on this page */ });
                }
                closeAll();
                box.dispatchEvent(new CustomEvent('baza:filter', { bubbles: true, detail: { group: name, value: value } }));
                return;
            }
            if (!target.closest('[data-fb]')) closeAll();
        });
        document.addEventListener('keydown', function (event) { if ('Escape' === event.key) closeAll(); });
        function refit() {
            if (!window.BazaHelperPop) return;
            Array.prototype.forEach.call(popups(), function (pop) { if (!pop.hidden) window.BazaHelperPop.fit(pop); });
        }
        window.addEventListener('resize', refit);
        window.addEventListener('scroll', refit, { passive: true });
    })();

    // The settings screen holds every tab at once, hidden but present. A tab script must not start its network work (a list, a status, a report)
    // for a tab nobody has opened: BazaHelperTab.whenShown( element, fn ) runs fn once the tab that holds the element is shown - at once when it is
    // already the open one, or when the element is not in a tab at all (a screen of its own). The class of the panel is watched, so every way
    // of opening a tab counts (a click, a link of the dashboard, a search result).
    window.BazaHelperTab = {
        whenShown: function (element, fn) {
            element = element && element.jquery ? element[0] : element;
            var panel = element && element.closest ? element.closest('.bbc-inner-tab-content') : null;
            if (!panel || panel.classList.contains('is-active') || !window.MutationObserver) { window.setTimeout(fn, 0); return; }
            var watcher = new MutationObserver(function () {
                if (!panel.classList.contains('is-active')) return;
                watcher.disconnect();
                fn();
            });
            watcher.observe(panel, { attributes: true, attributeFilter: ['class'] });
        }
    };

    // The one pop-up every screen uses for a result or an error: BazaHelperNotice( message, isError ).
    window.BazaHelperNotice = function (message, isError) {
        if (!message) return;
        show(message, { type: isError ? 'error' : 'success', timeout: isError ? 7000 : 4500 });
    };
})();

} catch (error) { if (window.console) { console.error("baza-helper: toast.js", error); } }

/* assets/js/admin/tooltip.js */
try {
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

} catch (error) { if (window.console) { console.error("baza-helper: tooltip.js", error); } }

/* assets/js/admin/pager.js */
try {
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

} catch (error) { if (window.console) { console.error("baza-helper: pager.js", error); } }

/* assets/js/admin/baza-helper-confirm.js */
try {
/* BBC Confirm/Alert - same visual structure as BazaHelperPopup's own popup
   (.bbc-popup / -hd / -bd / -ft), centered over a dimmed overlay
   instead of anchored to a trigger element, replacing the native
   window.confirm()/alert() with something that matches the plugin's own
   design instead of the browser's default dialog. */
(function ($) {
    'use strict';

    // The dialog may come twice (the core bundle and the small file a list of WordPress loads): the first one is the only one.
    if (window.BazaHelperConfirm) return;

    // The close cross, drawn here rather than borrowed: BazaHelperIcons is only on admin screens.
    var CLOSE_ICON = (window.BazaHelperIcons || {}).close || '';

    function t(key, fallback) {
        return (typeof bazaHelperI18n !== 'undefined' && bazaHelperI18n[key]) ? bazaHelperI18n[key] : fallback;
    }

    // "Don't ask again in this session".
    //
    // A question the same person answers the same way twenty times in a row has stopped being a
    // safeguard and become a keystroke. Any confirm can be given a rememberKey: the dialog then
    // offers the checkbox, and once it is ticked that question is answered yes for the rest of
    // the session without opening at all.
    //
    // sessionStorage, because the promise made to the user is "this session" - a new tab, or the
    // same tab tomorrow, asks again. It throws outright in a few browsers with site data blocked,
    // so every touch of it is guarded and the dialog simply keeps asking when it cannot remember.
    var REMEMBER_PREFIX = 'baza-helper-confirm-skip:';

    function remembered(key) {
        if (!key) return false;

        try {
            return '1' === window.sessionStorage.getItem(REMEMBER_PREFIX + key);
        } catch (e) {
            return false;
        }
    }

    function remember(key) {
        if (!key) return;

        try {
            window.sessionStorage.setItem(REMEMBER_PREFIX + key, '1');
        } catch (e) {
            // Nowhere to keep it. The question gets asked again, which is the safe way to fail.
        }
    }

    // Fields built here need an id of their own, so a label can point at one.
    var fieldCount = 0;

    // The last key pressed on the page, to tell a dialog opened with the Space key (its release must not answer it) from one opened by a click or Enter.
    var lastKey = { key: '', at: 0 };

    document.addEventListener('keydown', function (e) { lastKey = { key: e.key, at: Date.now() }; }, true);

    var BazaHelperConfirm = {
        _resolve: null,
        _$overlay: null,

        /**
         * One field of a dialog, written the way the settings screen writes its own.
         *
         * A dialog that asks for something asks with a control, and a control on its own is not
         * a field: it has no name over it, nothing joins the two, and a screen reader is given a
         * select with nothing to call it. The settings screen settled all of that long ago -
         * form-field, a label, form-field-input - so a dialog says it the same way rather than
         * inventing a second arrangement for the same thing.
         *
         * Full by default, because a dialog is a narrow column: the label sits over the control
         * instead of beside it. Pass full: false for the two-column shape the settings use.
         *
         * @param {string} label What the field is called.
         * @param {Element|jQuery} control The select, input or box being asked for.
         * @param {Object} [options] full (default true), title (the ? hint), description, name
         *                           (an extra class for the row), id (for the label to point at).
         * @returns {Element} The row, ready to be handed to confirm() as content.
         */
        field: function (label, control, options) {
            var opts  = options || {};
            var full  = false !== opts.full;
            var $ctrl = window.jQuery ? jQuery(control) : null;
            var el    = $ctrl && $ctrl.length ? $ctrl[0] : control;

            var row = document.createElement('div');
            var box = document.createElement('div');
            var tag = document.createElement('label');

            row.className = 'form-field' + (full ? ' form-field-full' : '')
                + (opts.name ? ' form-field-' + opts.name : '');
            box.className = 'form-field-input' + (full ? ' form-field-input-full' : '');

            var id = opts.id || (el && el.id) || ('bbc-confirm-field-' + (++fieldCount));

            if (el && el.setAttribute && !el.id) el.setAttribute('id', id);

            tag.setAttribute('for', id);
            tag.textContent = label || '';

            // The same hint the settings screen hangs on a label: a question mark that says more
            // when it is hovered.
            if (opts.title) tag.setAttribute('data-title', opts.title);

            if (label) row.appendChild(tag);

            if (el) box.appendChild(el);

            if (opts.description) {
                var note = document.createElement('p');

                note.className = 'description';
                note.textContent = opts.description;
                box.appendChild(note);
            }

            row.appendChild(box);

            return row;
        },

        /**
         * Whether the dialog's own confirm button may be pressed.
         *
         * For a dialog whose answer is only sometimes an answer: an editor with nothing chosen
         * in it has nothing to save, and a button that can be pressed to be told so is a button
         * that should not have been pressable.
         *
         * @param {boolean} may
         * @returns {Object} The dialog, for chaining.
         */
        allow: function (may) {
            if (this._$confirm) {
                this._$confirm.prop('disabled', !may).toggleClass('bbc-button-disabled', !may);
            }

            return this;
        },

        /**
         * Several fields as one piece of content, since a dialog is given one thing to show.
         *
         * @param {Array<Element>} rows
         * @returns {Element}
         */
        fields: function (rows) {
            var box = document.createElement('div');

            box.className = 'bbc-confirm-fields';

            (rows || []).forEach(function (row) {
                if (row) box.appendChild(row);
            });

            return box;
        },

        // Forget one remembered answer, or all of them. For a caller that has just done
        // something that ought to be confirmed again - or for a "ask me again" control.
        forget: function (key) {
            try {
                if (key) {
                    window.sessionStorage.removeItem(REMEMBER_PREFIX + key);
                    return;
                }

                Object.keys(window.sessionStorage)
                    .filter(function (name) { return 0 === name.indexOf(REMEMBER_PREFIX); })
                    .forEach(function (name) { window.sessionStorage.removeItem(name); });
            } catch (e) {
                // Nothing was kept, so there is nothing to forget.
            }
        },

        // options: { title, message, confirmText, cancelText, danger, okText }
        _open: function (mode, options) {
            this._teardown();
            // Whatever had the focus (usually the button that asked) gets it back when the dialog goes.
            this._openedAt = Date.now();
            this._releaseGuard = ' ' === lastKey.key && Date.now() - lastKey.at < 800;
            this._opener = document.activeElement && document.activeElement !== document.body ? document.activeElement : null;

            var $overlay = $('<div>', { class: 'bbc-confirm-overlay baza-helper-ui' });
            var $menu = $('<div>', { class: 'bbc-popup bbc-popup-confirm' });

            // Falls back to a warning-toned default title when the caller
            // doesn't pass one - a blank .bbc-popup-hd read as unfinished/
            // broken, and a native confirm()/alert() always shows SOME
            // title-equivalent (the page origin) so this isn't introducing
            // a new UI element, just filling in what's normally implicit.
            var defaultTitle = mode === 'confirm'
                ? t('confirmTitle', 'Are you sure?')
                : t('alertTitle', 'Attention');
            var $hd = $('<div>', { class: 'bbc-popup-hd' });
            // Kept, because the heading is not fixed for the life of the dialog: it says what is
            // being done, and what is being done changes - a question, then the work, then the
            // answer.
            var $title = $('<span>', { class: 'bbc-confirm-title' })
                .text(options.title || defaultTitle)
                .appendTo($hd);
            // BazaHelperIcons is an admin thing; on the front of the site it does not exist, and the
            // close button came out an empty box nobody could see - present, clickable, invisible.
            var $close = $('<button>', { type: 'button', class: 'bbc-action bbc-popup-close' })
                .attr({ 'aria-label': t('close', 'Close'), title: t('close', 'Close') })
                .html((window.BazaHelperIcons || {}).close || CLOSE_ICON);
            $hd.append($close);

            var $bd = $('<div>', { class: 'bbc-popup-bd' });
            var $message = $('<div>', { class: 'bbc-popup-section bbc-confirm-message' })
                .text(options.message || '').appendTo($bd);

            // Anything the question needs to be answered - a select, a list, a note. Passed as
            // an element or as markup the caller has already made safe.
            var $content = $('<div>', { class: 'bbc-popup-section bbc-confirm-content' }).appendTo($bd);

            if (options.content) {
                $content.append(options.content);
            } else {
                $content.hide();
            }

            this._$title   = $title;
            this._$message = $message;
            this._$content = $content;
            this._rememberKey = options.rememberKey || '';

            // Offered only where the caller has said this question may be waived, and only on a
            // yes/no - there is nothing to skip about an acknowledgement.
            var $remember = null;

            if ('confirm' === mode && this._rememberKey) {
                $remember = $('<input>', { type: 'checkbox', class: 'bbc-confirm-remember-input' });

                $('<label>', { class: 'bbc-popup-section popup-checkbox bbc-confirm-remember' })
                    .append($remember, document.createTextNode(t('confirmDontAskAgain', "Don't ask again in this session")))
                    .appendTo($bd);
            }

            this._$remember = $remember;

            var $ft = $('<div>', { class: 'bbc-popup-ft' });
            var self = this;

            if (mode === 'confirm') {
                var $confirmBtn = $('<button>', {
                    type: 'button',
                    class: 'bbc-button ' + (options.danger ? 'bbc-button-danger' : 'bbc-button-primary'),
                }).text(options.confirmText || t('yes', 'Yes'));
                var $cancelBtn = $('<button>', { type: 'button', class: 'bbc-button bbc-button-secondary' })
                    .text(options.cancelText || t('no', 'No'));
                // A question that answers itself takes time: the caller keeps the dialog open,
                // says what it is doing, and closes it when it knows.
                self._onConfirm = options.onConfirm || null;

                $confirmBtn.on('click', function (ev) {
                    // The Space key that opened the dialog is released over the button that now has the focus, and a button answers on release:
                    // that first keyboard click is the release, not a yes.
                    if (self._releaseGuard && ev.originalEvent && 0 === ev.originalEvent.detail) {
                        self._releaseGuard = false;
                        return;
                    }
                    self._keepAnswer();

                    if (typeof self._onConfirm === 'function') {
                        self._onConfirm(self);
                        return;
                    }
                    self._close(true);
                });
                // A dialog that walks through steps needs this button to be "back" on the way
                // in and "close" at the start. Whoever set a step says which by handing over an
                // onCancel; without one it closes, as it always did.
                self._onCancel = options.onCancel || null;

                $cancelBtn.on('click', function () {
                    if (typeof self._onCancel === 'function') {
                        self._onCancel(self);
                        return;
                    }

                    self._close(false);
                });
                // A step that has nothing to go back to can say so and stand without the
                // button: the first of a flow offers "Close", which the cross in the header
                // already offers, and two ways out of the same dialog side by side is one too
                // many. Symmetrical with `confirm`, which could already be turned off.
                $cancelBtn.toggle(false !== options.cancel);

                // Back on the left, forward on the right - the way every step through anything
                // reads, and the way the hand expects to find them.
                $ft.append($cancelBtn, $confirmBtn);
                this._$confirm = $confirmBtn;
                this._$cancel  = $cancelBtn;
            } else {
                var $okBtn = $('<button>', { type: 'button', class: 'bbc-button bbc-button-primary' })
                    .text(options.okText || t('ok', 'OK'));
                $okBtn.on('click', function () { self._close(true); });
                $ft.append($okBtn);
            }

            $menu.append($hd, $bd, $ft);
            $overlay.append($menu);
            $('body').append($overlay);
            this._$overlay = $overlay;

            // The page behind stays where it is. Done the way the side panel does it - the
            // scrollbar's width is given back as padding, or the page jumps sideways the moment
            // it is taken away.
            var sbWidth = window.innerWidth - document.documentElement.clientWidth;
            document.body.style.setProperty('--baza-helper-confirm-scrollbar-width', sbWidth + 'px');
            $('body').addClass('bbc-confirm-open');

            $close.on('click', function () { self._close(false); });
            $overlay.on('mousedown', function (e) {
                if (e.target === $overlay[0]) self._close(false);
            });
            $(document).on('keydown.bazaHelperConfirm', function (e) {
                var $box = $overlay.find('.bbc-popup-confirm');

                // A Space pressed inside the dialog is its own: from then on a click made by the keyboard is meant.
                if (' ' === e.key && !e.repeat) self._releaseGuard = false;

                if (e.key === 'Escape') {
                    e.preventDefault();
                    e.stopPropagation();
                    self._close(false);
                    return;
                }

                // Tab stays inside the dialog.
                if (e.key === 'Tab') {
                    var $items = $box.find('button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), a[href], [tabindex]:not([tabindex="-1"])').filter(':visible');

                    if (!$items.length) return;
                    var first = $items[0];
                    var last  = $items[$items.length - 1];
                    var here  = document.activeElement;

                    if (!$box[0].contains(here)) {
                        e.preventDefault();
                        first.focus();
                    } else if (e.shiftKey && here === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && here === last) {
                        e.preventDefault();
                        first.focus();
                    }
                    return;
                }

                if (e.key !== 'Enter' || e.isComposing) return;

                var target = e.target;

                // Enter on a button or a link of the dialog does what that button does (No means no); in a text area it is a new line;
                // in a list it picks. Only Enter anywhere else answers the question the way the confirm button does.
                if ($box[0].contains(target) && $(target).is('button, a[href], textarea, select, [role="button"]')) return;

                // The page behind must not see this Enter: a focused button there would be pressed again and open the dialog again.
                e.preventDefault();
                e.stopPropagation();

                if (e.repeat) return;

                if (self._$confirm && self._$confirm.prop('disabled')) return;

                if (mode === 'confirm') {
                    self._$confirm.trigger('click');
                } else {
                    self._close(true);
                }
            });

            // The focus goes into the dialog: on the confirm button (or the OK button), so Enter and Space work at once and a screen reader reads it.
            window.setTimeout(function () {
                if (!self._$overlay) return;
                var $default = self._$confirm && !self._$confirm.prop('disabled') ? self._$confirm : self._$overlay.find('.bbc-popup-ft button').last();

                if ($default && $default.length) $default[0].focus();
            }, 0);

            // The same announcement every other popup makes, so whatever is inside gets the
            // Native fields use the shared theme UI core, including inside dialogs.
            this._dressed();

            requestAnimationFrame(function () {
                $overlay.addClass('bbc-confirm-visible');
            });

            return new Promise(function (resolve) {
                self._resolve = resolve;
            });
        },

        // Only a yes that was given here counts: a dialog dismissed, cancelled or escaped is
        // still a no, whatever the checkbox says.
        _keepAnswer: function () {
            if (this._$remember && this._$remember.prop('checked')) remember(this._rememberKey);
        },

        // Yes/No - resolves true (confirmed) or false (cancelled/dismissed).
        //
        // options.rememberKey offers "Don't ask again in this session" and, once that has been
        // ticked, answers yes without opening at all.
        confirm: function (message, options) {
            options = $.extend({ message: message }, options);

            if (remembered(options.rememberKey)) {
                // The same shape of answer the dialog gives, so no caller has to know the
                // difference between a question asked and a question already settled.
                return Promise.resolve(true);
            }

            return this._open('confirm', options);
        },

        // Single OK button - resolves true once acknowledged/dismissed.
        alert: function (message, options) {
            options = $.extend({ message: message }, options);
            return this._open('alert', options);
        },

        /* ---- what an open dialog can be told while it waits ---- */

        // Working: the message says what is being done and the buttons stand down until it is.
        // The heading, which says what is happening rather than what was asked half a minute
        // ago. `working` adds the three dots that count themselves up, so a caller does not have
        // to put an ellipsis in its own string and does not have to animate anything.
        title: function (text, working) {
            if (!this._$title) return this;

            // A string that already ends in an ellipsis and then grows dots would have six.
            var said = String(text == null ? '' : text).replace(/(\.\.\.|…)\s*$/, '');

            this._$title.text(said);

            if (working) {
                $('<span>', { class: 'bbc-confirm-title-dots' }).text('...').appendTo(this._$title);
            }

            return this;
        },

        busy: function (text, options) {
            options = options || {};

            // Whatever it is doing, the heading says so - and keeps saying so while it runs.
            if (options.title) this.title(options.title, true);

            if (this._$message) this._$message.text(text || '');

            // The plugin's own loader, where the question was. Hiding the content and leaving an
            // empty box said nothing was happening; the dialog collapsing to a title and two
            // dead buttons is not a waiting state anybody recognises.
            if (this._$content) {
                BazaHelperConfirm._undress(this._$content);
                this._$content
                    .empty()
                    .append('<div class="bbc-loader"><div class="bbc-loader-inner"><span></span><span></span><span></span></div></div>')
                    .show();
            }

            if (this._$confirm) this._$confirm.prop('disabled', true).addClass('bbc-loading');
            if (this._$cancel) this._$cancel.prop('disabled', true);
            return this;
        },

        // Done working: a new question, or an answer.
        // Rewrites the dialog that is on screen - what a caller says once it knows the answer to
        // the question it asked.
        //
        // With nothing on screen it OPENS one instead. Every line below is guarded by "if that
        // part of the dialog exists", so used to open one it used to do nothing whatsoever, in
        // silence, and the caller had no way to tell - which is exactly how the account's edit
        // menu came to open nothing at all.
        say: function (text, options) {
            options = options || {};

            if (!this._$overlay) {
                return this._open('confirm', $.extend({ message: text }, options));
            }

            // Done working: the heading stops counting dots, and says whatever this step is.
            if (options.title) {
                this.title(options.title, false);
            } else if (this._$title) {
                this._$title.find('.bbc-confirm-title-dots').remove();
            }

            if (this._$message) this._$message.text(text || '');

            if (this._$content) {
                // Whatever was in there was dressed as our own control, and a dropdown of one
                // that is open is sitting on the body: emptied without a word it would stay
                // there over the page.
                BazaHelperConfirm._undress(this._$content);
                this._$content.empty();

                if (options.content) {
                    this._$content.append(options.content).show();
                    this._dressed();
                } else {
                    this._$content.hide();
                }
            }

            if (this._$confirm) {
                this._$confirm
                    .prop('disabled', false)
                    .removeClass('bbc-loading')
                    .toggle(false !== options.confirm);

                if (options.confirmText) this._$confirm.text(options.confirmText);
                if (options.onConfirm) this._onConfirm = options.onConfirm;
            }

            if (this._$cancel) {
                this._$cancel
                    .prop('disabled', false)
                    .toggle(false !== options.cancel);

                if (options.cancelText) this._$cancel.text(options.cancelText);
            }

            // Each step says what its left-hand button does. A step that says nothing goes back
            // to closing, so a flow cannot leave a dead "back" pointing at a step it has left.
            this._onCancel = options.onCancel || null;

            return this;
        },

        // The other half of _dressed(): takes our widgets back off whatever is being thrown away,
        // so nothing they put elsewhere on the page outlives the dialog they belonged to.
        _undress: function ($where) {

            return this;
        },

        // Tells the page a popup of ours is on screen, which is what dresses the controls in it.
        _dressed: function () {
            var $menu = this._$overlay ? this._$overlay.find('.bbc-popup') : null;

            if ($menu && $menu.length) {
                $menu.trigger('baza:popup:open');
            }

            return this;
        },

        // Close it from the outside, with whatever answer the caller reached.
        finish: function (result) {
            this._close(result);
        },

        _close: function (result) {
            var resolve = this._resolve;
            this._teardown();
            if (resolve) resolve(result);
        },

        _teardown: function () {
            $(document).off('keydown.bazaHelperConfirm');
            var opener = this._opener;
            this._opener = null;
            // Given back after the key that closed the dialog has finished, or its default action would reach the opener once more.
            if (opener && document.contains(opener) && 'function' === typeof opener.focus) {
                window.setTimeout(function () { opener.focus(); }, 0);
            }
            $('body').removeClass('bbc-confirm-open');
            document.body.style.removeProperty('--baza-helper-confirm-scrollbar-width');
            this._$title    = null;
            this._$message  = null;
            this._$content  = null;
            this._$confirm  = null;
            this._$cancel   = null;
            this._onConfirm = null;
            this._onCancel  = null;
            if (this._$overlay) {
                this._undress(this._$overlay);
                this._$overlay.remove();
            }
            this._$overlay = null;
            this._resolve = null;
        },
    };

    window.BazaHelperConfirm = BazaHelperConfirm;

    // A link that asks first (data-baza-confirm): the plugin's own dialog, then the link goes on.
    document.addEventListener('click', function (event) {
        var link = event.target.closest && event.target.closest('a[data-baza-confirm]');
        if (!link || event.defaultPrevented) return;
        event.preventDefault();
        window.BazaHelperAsk(link.getAttribute('data-baza-confirm')).then(function (yes) { if (yes) window.location.href = link.href; });
    });

    // Asks in the plugin's own dialog. An empty message needs no answer; without the dialog nothing is confirmed, so nothing is done.
    window.BazaHelperAsk = function (message) {
        if (!message) return Promise.resolve(true);
        return window.BazaHelperConfirm && BazaHelperConfirm.confirm ? Promise.resolve(BazaHelperConfirm.confirm(message)) : Promise.resolve(false);
    };

}(jQuery));

} catch (error) { if (window.console) { console.error("baza-helper: baza-helper-confirm.js", error); } }

/* assets/js/admin/accordion.js */
try {
/**
 * Div accordion shared by every collapsible admin block.
 * Markup: .baza-helper-acc > .baza-helper-acc-head > button.baza-helper-acc-toggle[aria-expanded][aria-controls] + .baza-helper-acc-panel > .baza-helper-acc-inner > .baza-helper-acc-body
 * PHP renders it with baza_helper_accordion_start()/_end(); JS builds one with BazaHelperAccordion.create().
 */
(function ($, window, document) {
    'use strict';

    var sequence = 0;

    function set($acc, open, silent) {
        $acc.toggleClass('is-open', open);
        $acc.children('.baza-helper-acc-head').find('.baza-helper-acc-toggle').attr('aria-expanded', open ? 'true' : 'false');
        var panel = $acc.children('.baza-helper-acc-panel')[0];
        // Closed content must leave the tab order as well as the screen.
        if (panel) { if (open) panel.removeAttribute('inert'); else panel.setAttribute('inert', ''); }
        if (!silent) $acc.trigger('baza:accordion', [open]);
    }

    $(document).on('click', '.baza-helper-acc-toggle', function (event) {
        event.preventDefault();
        var $acc = $(this).closest('.baza-helper-acc');
        set($acc, !$acc.hasClass('is-open'));
    });

    // Opening the first accordion on load keeps server-rendered markup honest (inert on closed panels).
    $(function () {
        $('.baza-helper-acc').each(function () { set($(this), $(this).hasClass('is-open'), true); });
    });

    window.BazaHelperAccordion = {
        set: function ($acc, open) { set($($acc), !!open); },
        /**
         * @param {Object} o { title: string|Node, open: bool, className: string, actions: jQuery }
         * @return {jQuery} the accordion; append content to .find('.baza-helper-acc-body').
         */
        create: function (o) {
            o = o || {};
            var id = 'baza-helper-acc-' + (++sequence);
            var $title = $('<span class="baza-helper-acc-title"></span>');
            if (o.title && o.title.nodeType) $title.append(o.title); else $title.text(o.title || '');
            var $toggle = $('<button type="button" class="baza-helper-acc-toggle"></button>').attr({ id: id + '-toggle', 'aria-controls': id }).append($title);
            var $head = $('<div class="baza-helper-acc-head"></div>').append($toggle);
            if (o.actions) $head.append($('<div class="baza-helper-acc-actions"></div>').append(o.actions));
            var $panel = $('<div class="baza-helper-acc-panel" role="region"></div>').attr({ id: id, 'aria-labelledby': id + '-toggle' })
                .append($('<div class="baza-helper-acc-inner"></div>').append('<div class="baza-helper-acc-body"></div>'));
            var $acc = $('<div class="baza-helper-acc"></div>').addClass(o.className || '').append($head, $panel);
            set($acc, !!o.open, true);
            return $acc;
        }
    };
})(jQuery, window, document);

} catch (error) { if (window.console) { console.error("baza-helper: accordion.js", error); } }

/* assets/js/admin/theme-shell.js */
try {
/**
 * Theme Settings shell: colour scheme, settings search and the unsaved-changes guard.
 *
 * Kept apart from theme-settings.js on purpose. That file saves and edits fields; this one only
 * wraps the page - it never reads or writes a setting value, so it can fail without losing data.
 */
(function ($, window, document) {
    'use strict';

    var cfg = window.bazaHelperShell || {};
    var STORAGE = 'bazaHelperAdminScheme';
    var MODES = ['light', 'dark', 'auto'];
    var $wrap = $('.baza-helper-wrap');
    if (!$wrap.length) return;

    // ── Navigation height ────────────────────────────────────────────────────
    // The side navigation is sticky and scrolls inside itself. Wherever it is on the page - still
    // under the header at the top, or stuck to the top of the window further down - it has to end
    // where the pinned save bar begins, so its last items are never behind the bar. Measured live.
    (function () {
        var side = document.querySelector('.bbc-inner-tabs-side');
        // Pages without a Save bar (a tool with nothing to save) have a menu that ends at the bottom of the window; the arrows must still work there.
        var bar = document.querySelector('.baza-helper-savebar') || document.createElement('div');
        if (!side) return;
        var moreButton = document.querySelector('.baza-helper-nav-more');
        // The same arrow at the top, pointing up, while the menu has been scrolled and its first items are out of sight.
        var lessButton = document.querySelector('.baza-helper-nav-less');
        if (lessButton) {
            lessButton.addEventListener('click', function () { side.scrollBy({ top: -Math.max(120, side.clientHeight * 0.7), behavior: 'smooth' }); });
        }
        if (moreButton) {
            moreButton.addEventListener('click', function () { side.scrollBy({ top: Math.max(120, side.clientHeight * 0.7), behavior: 'smooth' }); });
        }
        var queued = false;
        function fit() {
            queued = false;
            if (window.innerWidth < 992) { side.style.maxHeight = ''; side.classList.remove('is-free', 'has-more', 'has-less'); if (moreButton) moreButton.hidden = true; if (lessButton) lessButton.hidden = true; return; }
            // A page shorter than the menu: the menu is not pinned and does not scroll inside itself (it would slide half out of
            // sight under the header, cut at an arbitrary item, with empty space below); it is simply as tall as it is.
            var panels = document.querySelector('.bbc-inner-tabs-panels');
            // The switch between "pinned" and "moves with the page" has a margin: a page that is only a little longer or shorter than the menu
            // (a panel that opens a notice, a group that is folded) must not flip the menu back and forth, which shows as a jump.
            var was = side.classList.contains('is-free');
            var free = !!panels && (was ? panels.offsetHeight < side.scrollHeight + 96 : panels.offsetHeight + 24 < side.scrollHeight);
            side.classList.toggle('is-free', free);
            if (free) { side.style.maxHeight = ''; edges(); return; }
            // Measured from where the menu really sits: its own top while it is still under the header, the sticky
            // offset once it is stuck (or pushed up by the end of a short page, when its top is above the window).
            var stuckAt = parseFloat(window.getComputedStyle(side).top) || 0;
            // Where the menu ends: at the top of the Save bar, or at the bottom of the window when the bar is hidden (a tab with nothing to save).
            var limit = bar.offsetHeight > 0 ? bar.getBoundingClientRect().top : window.innerHeight - 8;
            var room = Math.floor(limit - Math.max(side.getBoundingClientRect().top, stuckAt));
            // A measurement taken while the page is still settling (fonts, notices, images) can be
            // far too small; the menu is never squeezed on the strength of one - the stylesheet's own limit applies.
            side.style.maxHeight = room >= 240 ? room + 'px' : '';
            edges();
        }
        // The fade at an edge only where something has scrolled out of sight there.
        function edges() {
            var more = side.scrollHeight - side.clientHeight > 2;
            var below = more && side.scrollTop + side.clientHeight < side.scrollHeight - 2;
            var above = more && side.scrollTop > 2;
            // Like at the bottom: the menu fades out under the arrow, which is only drawn.
            side.style.setProperty('--baza-helper-fade-top', above ? ((lessButton && lessButton.offsetHeight) || 40) + 'px' : '0px');
            side.classList.toggle('has-less', above);
            if (lessButton) {
                lessButton.hidden = !above;
                if (above) {
                    var top = side.getBoundingClientRect();
                    lessButton.style.left = top.left + 'px';
                    lessButton.style.width = top.width + 'px';
                    lessButton.style.top = Math.max(top.top, 0) + 'px';
                }
            }
            // While there is more below, the menu itself fades out over the height of the "more" button, and the button on top of it is transparent:
            // the fade is a mask of the menu, so it matches any background, and only the arrow is drawn.
            side.style.setProperty('--baza-helper-fade-bottom', below ? ((moreButton && moreButton.offsetHeight) || 40) + 'px' : '0px');
            side.classList.toggle('has-more', below);
            if (moreButton) {
                moreButton.hidden = !below;
                if (below) {
                    // Laid over the bottom of the menu, and never lower than the window itself.
                    var box = side.getBoundingClientRect();
                    var bottom = Math.min(box.bottom, window.innerHeight - 8);
                    moreButton.style.left = box.left + 'px';
                    moreButton.style.width = box.width + 'px';
                    moreButton.style.top = Math.max(box.top, bottom - moreButton.offsetHeight) + 'px';
                }
            }
        }
        side.addEventListener('scroll', edges, { passive: true });
        function queue() {
            if (queued) return;
            queued = true;
            window.requestAnimationFrame(fit);
        }
        fit();
        window.addEventListener('scroll', queue, { passive: true });
        window.addEventListener('resize', queue);
        window.addEventListener('load', queue);
        // The page keeps changing height as it loads, and the bar and the menu move with it.
        if (window.ResizeObserver) {
            var watcher = new window.ResizeObserver(queue);
            watcher.observe(bar);
            watcher.observe(document.body);
            watcher.observe(side);
            var panelBox = document.querySelector('.bbc-inner-tabs-panels');
            if (panelBox) watcher.observe(panelBox);
        }
        // The bar is hidden on tabs that save nothing and comes back when something is unsaved: measure again then.
        if (window.MutationObserver) {
            var form = document.getElementById('baza-helper-settings-form');
            var tabsBox = document.querySelector('.bbc-inner-tabs-panels');
            var mutations = new window.MutationObserver(queue);
            if (form) mutations.observe(form, { attributes: true, attributeFilter: ['class'] });
            if (tabsBox) mutations.observe(tabsBox, { attributes: true, attributeFilter: ['class'], subtree: true });
        }
        [150, 600, 1500].forEach(function (delay) { window.setTimeout(queue, delay); });
    })();

    // ── Saved secrets ─────────────────────────────────────────────────────────
    // A saved password or token shows as dots. Focusing the field clears them so a new value is typed, not appended; leaving it empty brings the dots back.
    // A phone: the long menu is one button with the current section; it opens the list, and a choice (or Escape, or a tap outside) closes it.
    (function () {
        var tabs = document.querySelector('.baza-helper-tabs'), toggle = tabs && tabs.querySelector('.baza-helper-nav-toggle'), nav = tabs && tabs.querySelector('.bbc-inner-tabs-nav');
        if (!toggle || !nav) return;
        function set(open) {
            tabs.classList.toggle('is-nav-open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                var current = nav.querySelector('.bbc-inner-tab.is-active');
                if (current) nav.scrollTop = Math.max(0, current.offsetTop - nav.clientHeight / 2 + current.offsetHeight / 2);
            }
        }
        toggle.addEventListener('click', function (event) { event.stopPropagation(); set(!tabs.classList.contains('is-nav-open')); });
        nav.addEventListener('click', function (event) {
            var tab = event.target.closest('.bbc-inner-tab');
            if (!tab) return;
            var label = toggle.querySelector('.baza-helper-nav-toggle-label'), icon = tab.querySelector('svg'), old = toggle.querySelector('svg:not(.baza-helper-nav-toggle-chevron)');
            if (label) label.textContent = tab.textContent.replace(/\s+/g, ' ').trim();
            if (icon && old) old.replaceWith(icon.cloneNode(true));
            set(false);
        });
        document.addEventListener('click', function (event) { if (tabs.classList.contains('is-nav-open') && !event.target.closest('.bbc-inner-tabs-nav, .baza-helper-nav-toggle')) set(false); });
        document.addEventListener('keydown', function (event) { if ('Escape' === event.key && tabs.classList.contains('is-nav-open')) { set(false); toggle.focus(); } });
    })();

    $(document).on('focus', 'input[data-secret-mask]', function () {
        if (this.value === this.getAttribute('data-secret-mask')) this.value = '';
    }).on('blur', 'input[data-secret-mask]', function () {
        if (this.value === '') this.value = this.getAttribute('data-secret-mask');
    });

    // ── Notices from other plugins ───────────────────────────────────────────
    // They are caught on the server and listed behind the bell in the page header, never dropped into a panel.
    (function () {
        var toggle = document.querySelector('.baza-helper-notices-toggle');
        var panel = document.getElementById('baza-helper-notices-panel');
        if (!toggle || !panel) return;
        function set(open) {
            panel.hidden = !open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        // A notice that was dismissed is gone from the page: the bell shows how many are left, and with none left the bell and the panel go too.
        var counter = toggle.querySelector('.baza-helper-notices-count');
        function sync() {
            panel.querySelectorAll('.baza-helper-notices-item').forEach(function (item) {
                if (!item.querySelector('.notice, .updated, .error, .update-nag') && !item.textContent.trim()) item.remove();
            });
            var left = panel.querySelectorAll('.notice, .updated, .error, .update-nag').length;
            if (counter) counter.textContent = left;
            if (!left) { toggle.hidden = true; toggle.style.display = 'none'; panel.hidden = true; }
        }
        if (window.MutationObserver) new MutationObserver(sync).observe(panel, { childList: true, subtree: true });
        panel.addEventListener('click', function () { window.setTimeout(sync, 400); });
        toggle.addEventListener('click', function (event) { event.stopPropagation(); set(panel.hidden); });
        document.addEventListener('click', function (event) { if (!panel.hidden && !panel.contains(event.target)) set(false); });
        document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !panel.hidden) { set(false); toggle.focus(); } });
    })();

    var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    // ── Colour scheme ─────────────────────────────────────────────────────────

    function stored() {
        try { var value = window.localStorage.getItem(STORAGE); return MODES.indexOf(value) === -1 ? 'light' : value; }
        catch (error) { return 'light'; }
    }

    // Light is the default; "auto" is the opt-in follow-the-system choice.
    function resolve(mode) {
        if (mode === 'dark' || mode === 'light') return mode;
        return media && media.matches ? 'dark' : 'light';
    }

    // The icons come from the plugin's icon set (window.BazaHelperIcons), read when they are drawn.
    var SCHEME_ICONS = {};
    [['light', 'sun'], ['dark', 'moon'], ['auto', 'auto']].forEach(function (pair) {
        Object.defineProperty(SCHEME_ICONS, pair[0], { get: function () { return (window.BazaHelperIcons || {})[pair[1]] || ''; } });
    });

    function apply(mode) {
        var scheme = resolve(mode);
        // data-scheme is always the resolved palette; data-mode is the visitor's preference.
        $wrap.attr({ 'data-scheme': scheme, 'data-mode': mode });
        // The shared admin rules (switches, radios, dialogs) key on this body class.
        document.body.classList.toggle('bbc-theme-dark', scheme === 'dark');
        // The server reads this to print the page already in its palette, so a reload does not flash.
        try { document.cookie = 'baza_helper_scheme=' + scheme + '; path=/; max-age=31536000; SameSite=Lax'; } catch (error) { /* no cookies: the page just flashes once */ }
        var $button = $wrap.find('.baza-helper-scheme');
        // The icon names the way out: a moon on the light page, a sun on the dark one.
        $button.find('.baza-helper-scheme-icon').html('auto' === mode ? SCHEME_ICONS.auto : ('dark' === scheme ? SCHEME_ICONS.light : SCHEME_ICONS.dark));
        $button.attr({ 'data-mode': mode, 'aria-label': (cfg.scheme || {})[mode] || mode, title: (cfg.scheme || {})[mode] || mode });
    }

    function initScheme() {
        // The page prints the button; it is made here only for a header that did not.
        var $button = $wrap.find('.baza-helper-scheme').first();
        if (!$button.length) {
            $button = $('<button type="button" class="baza-helper-scheme" aria-live="polite"><span class="baza-helper-scheme-icon" aria-hidden="true"></span></button>');
            $wrap.find('.baza-helper-header-buttons').append($button);
        }
        $button.on('click', function () {
            var next = 'dark' === resolve(stored()) ? 'light' : 'dark';
            try { window.localStorage.setItem(STORAGE, next); } catch (error) { /* private mode: still applies for this visit */ }
            apply(next);
        });
        if (media) {
            var onChange = function () { if (stored() === 'auto') apply('auto'); };
            if (media.addEventListener) media.addEventListener('change', onChange); else media.addListener(onChange);
        }
        apply(stored());

    }

    // ── Search ────────────────────────────────────────────────────────────────

    function initSearch() {
        var $nav = $wrap.find('.bbc-inner-tabs-nav');
        if (!$nav.length) return;

        // The field and the "nothing found" line come with the page; they are only made here when it did not print them.
        var $field = $wrap.find('.baza-helper-search').first();
        if (!$field.length) {
            $field = $('<div class="baza-helper-search"><input type="search" name="baza-helper-find" autocomplete="off" spellcheck="false" data-lpignore="true" data-1p-ignore data-form-type="other" readonly><kbd aria-hidden="true">' + ((window.BazaHelperIcons || {}).slash || '/') + '</kbd></div>');
            $field.find('input').attr({ placeholder: cfg.search || 'Search', 'aria-label': cfg.search || 'Search' });
            $nav.before($field);
        }
        var $input = $field.find('input');
        var $empty = $wrap.find('.baza-helper-search-empty').first();
        if (!$empty.length) {
            $empty = $('<p class="baza-helper-search-empty" role="status" hidden></p>').text(cfg.noResults || '');
            $nav.after($empty);
        }
        // Browsers offer the saved login ("admin") to any text field they take for a username, which filtered the whole menu on load:
        // the field is read-only until it is used, and anything put into it before that is dropped.
        $input.one('focus pointerdown', function () { $input.prop('readonly', false); });
        setTimeout(function () { if (document.activeElement !== $input[0] && $input.val()) { $input.val('').trigger('input'); } }, 400);

        // The text of every panel is read once, on the first search, not while the page loads. Besides the text of each tab, every setting
        // (its label, hint, placeholder and options), every card title and every dashboard card is an entry of its own, so a single function
        // can be found and opened.
        var index = null, entries = [];
        function clean(text) { return $.trim(String(text || '').replace(/\s+/g, ' ')); }
        function buildIndex() {
            index = {};
            entries = [];
            var seen = {};
            function tabTitle(key) { return clean($nav.find('.bbc-inner-tab[data-inner-tab="' + key + '"]').text()); }
            function add(tab, label, hay, el) {
                label = clean(label);
                if (!label || label.length < 2) return;
                var id = tab + '|' + label.toLowerCase();
                if (seen[id]) return;
                seen[id] = true;
                entries.push({ tab: tab, tabTitle: tabTitle(tab), label: label, lower: label.toLowerCase(), hay: (label + ' ' + clean(hay)).toLowerCase(), el: el });
            }
            $wrap.find('.bbc-inner-tab-content').each(function () {
                var $panel = $(this), key = $panel.data('inner-tab');
                var text = $panel.find('label, h2, h3, .description, legend, option').map(function () { return this.textContent; }).get().join(' ');
                index[key] = text.toLowerCase();
                // Settings: the label with its hint, the placeholder, the options and the field name.
                $panel.find('.baza-helper-field, .baza-helper-landing-admin-field, .baza-helper-switch-field').each(function () {
                    var $f = $(this), label = $f.find('label').first().text();
                    var extra = $f.find('.description, small').text() + ' ' + $f.find('[placeholder]').map(function () { return $(this).attr('placeholder'); }).get().join(' ') + ' ' + $f.find('option').map(function () { return this.textContent; }).get().join(' ');
                    add(key, label, extra, this);
                });
                // Cards and accordions: their titles.
                $panel.find('.baza-helper-ui-card > h3, .baza-helper-acc-title').each(function () {
                    add(key, this.textContent, $(this).closest('.baza-helper-ui-card, .baza-helper-acc').find('.description').first().text(), $(this).closest('.baza-helper-ui-card, .baza-helper-acc')[0] || this);
                });
                // Buttons that start something ("Analyze this site", "Warm public pages", "Generate automatically"): found by their text, with the
                // title and hint of the card they sit in, and opened on the button itself.
                $panel.find('button.bbc-button, a.bbc-button, button.button').each(function () {
                    var $b = $(this), text = clean($b.text());
                    if (text.length < 4 || text.length > 60 || $b.closest('.baza-helper-savebar, .baza-helper-menus, .baza-helper-search, .baza-helper-confirm, .bbc-confirm').length || $b.is('[data-answer], [type=submit]')) return;
                    var $card = $b.closest('.baza-helper-ui-card, .baza-helper-acc, .baza-helper-mod');
                    var title = clean($card.find('h3, .baza-helper-acc-title').first().text());
                    add(key, text, title + ' ' + clean($card.find('.description').first().text()), this);
                });
                // The dashboard cards: the tool's title and what it does.
                $panel.find('.baza-helper-mod').each(function () {
                    var $m = $(this), tool = $m.data('module');
                    var target = $nav.find('.bbc-inner-tab[data-inner-tab="' + tool + '"]').length ? tool : key;
                    add(target, $m.find('h3').first().text(), $m.find('.baza-helper-mod-text').text() + ' ' + $m.find('.baza-helper-mod-meta').text(), this);
                });
            });
        }

        // The settings and tools that match: all the words, the title first.
        function matches(query) {
            var words = query.split(' ').filter(Boolean);
            var out = [];
            entries.forEach(function (entry) {
                for (var i = 0; i < words.length; i++) { if (entry.hay.indexOf(words[i]) === -1) return; }
                var score = entry.lower === query ? 0 : (entry.lower.indexOf(query) === 0 ? 1 : (entry.lower.indexOf(query) !== -1 ? 2 : 3));
                out.push({ entry: entry, score: score });
            });
            out.sort(function (a, b) { return a.score - b.score || a.entry.label.length - b.entry.label.length; });
            return out.slice(0, 10).map(function (r) { return r.entry; });
        }

        var $results = $field.find('.baza-helper-search-results');
        if (!$results.length) { $results = $('<div class="baza-helper-search-results" role="listbox" hidden></div>').appendTo($field); }
        function closeResults() { $results.prop('hidden', true).empty(); $input.attr('aria-expanded', 'false'); }
        function showResults(list, query) {
            $results.empty();
            if (!list.length) { closeResults(); return; }
            list.forEach(function (entry) {
                var $row = $('<button type="button" role="option" class="baza-helper-search-result"></button>');
                var at = entry.lower.indexOf(query), $label = $('<strong></strong>');
                if (at !== -1) { $label.append(document.createTextNode(entry.label.slice(0, at)), $('<mark></mark>').text(entry.label.slice(at, at + query.length)), document.createTextNode(entry.label.slice(at + query.length))); } else { $label.text(entry.label); }
                $row.append($label, $('<span></span>').text(entry.tabTitle)).on('click', function () { go(entry); });
                $results.append($row);
            });
            $results.prop('hidden', false);
            $input.attr('aria-expanded', 'true');
        }

        // Opens the tab, unfolds what hides the setting, scrolls to it and lights it for a moment.
        function go(entry) {
            var $tab = $nav.find('.bbc-inner-tab[data-inner-tab="' + entry.tab + '"]');
            closeResults();
            $input.val('').trigger('input');
            if ($tab.length && !$tab.hasClass('is-active')) { $tab.trigger('click'); }
            setTimeout(function () {
                var $el = $(entry.el);
                revealPane($el);
                $el.parents('.baza-helper-acc').each(function () { if (window.BazaHelperAccordion) BazaHelperAccordion.set($(this), true); });
                $el.closest('details').prop('open', true);
                if (!$el.length) return;
                // The middle of what the person can see: below the admin bar, above the pinned Save bar. A tall block is put at the top instead.
                var target = function () {
                    var rect = $el[0].getBoundingClientRect();
                    var top = (window.pageYOffset || document.documentElement.scrollTop) + rect.top;
                    var bar = document.getElementById('wpadminbar');
                    var save = document.querySelector('.baza-helper-savebar');
                    var inset = bar && bar.offsetHeight ? bar.offsetHeight : 0;
                    var below = save && save.offsetHeight > 0 ? save.offsetHeight : 0;
                    var visible = window.innerHeight - inset - below;
                    var y = rect.height > visible ? top - inset - 24 : top + rect.height / 2 - (inset + visible / 2);
                    return Math.max(0, Math.round(y));
                };
                // The scroll is smooth and what opened above may still move the page, so: scroll, wait until the page stands still, correct once, rest
                // a moment, and only then light the setting for long enough to be seen.
                window.scrollTo({ top: target(), behavior: 'smooth' });
                var last = -1, still = 0, waited = 0;
                var settle = setInterval(function () {
                    var now = window.pageYOffset || document.documentElement.scrollTop;
                    still = now === last ? still + 1 : 0;
                    last = now;
                    waited += 60;
                    if (still < 3 && waited < 2000) return;
                    clearInterval(settle);
                    window.scrollTo({ top: target(), behavior: 'auto' });
                    setTimeout(function () {
                        $el.addClass('baza-helper-search-hit');
                        setTimeout(function () { $el.removeClass('baza-helper-search-hit'); }, 3400);
                        var $focus = $el.find('input:not([type=hidden]), select, textarea, button').first();
                        if ($focus.length) { setTimeout(function () { $focus.trigger('focus', { preventScroll: true }); }, 400); }
                    }, 250);
                }, 60);
            }, 160);
        }

        function filter() {
            var query = $.trim($input.val()).toLowerCase();
            var shown = 0;
            if (query && !index) buildIndex();
            $nav.toggleClass('is-searching', !!query);
            $nav.find('.bbc-inner-tab').each(function () {
                var $tab = $(this);
                var hit = !query || this.textContent.toLowerCase().indexOf(query) !== -1 || ((index || {})[$tab.data('inner-tab')] || '').indexOf(query) !== -1;
                $tab.prop('hidden', !hit);
                if (hit) shown++;
            });
            // A group label stays only while one of its tabs does.
            $nav.find('.baza-helper-nav-group').each(function () {
                $(this).prop('hidden', !$(this).find('.bbc-inner-tab:not([hidden])').length);
            });
            // Specific settings and tools under the field (two letters or more).
            var found = query.length >= 2 ? matches(query) : [];
            if (query.length >= 2) { showResults(found, query); } else { closeResults(); }
            $empty.prop('hidden', shown > 0 || found.length > 0);
            // Typing only filters the list: the open tab stays open until a result is chosen (click, or Enter for the first one).
        }

        $input.on('input', filter);
        $input.on('keydown', function (event) {
            if (event.key === 'Escape') { $input.val('').trigger('input'); }
            if (event.key === 'ArrowDown' && !$results.prop('hidden')) { event.preventDefault(); $results.children().first().trigger('focus'); }
            if (event.key === 'Enter') {
                event.preventDefault();
                // The best match is opened; with none, the first tab that is left.
                var $first = $results.children().first();
                if ($first.length) { $first.trigger('click'); } else { $nav.find('.bbc-inner-tab:not([hidden])').first().trigger('click').trigger('focus'); }
            }
        });
        $results.on('keydown', '.baza-helper-search-result', function (event) {
            var $row = $(this);
            if (event.key === 'ArrowDown') { event.preventDefault(); $row.next().trigger('focus'); }
            if (event.key === 'ArrowUp') { event.preventDefault(); var $prev = $row.prev(); if ($prev.length) { $prev.trigger('focus'); } else { $input.trigger('focus'); } }
            if (event.key === 'Escape') { $input.val('').trigger('input').trigger('focus'); }
        });
        $(document).on('mousedown', function (event) { if (!$(event.target).closest('.baza-helper-search').length) { closeResults(); } });
        $(document).on('keydown', function (event) {
            if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) return;
            if ($(event.target).is('input, textarea, select, [contenteditable]')) return;
            event.preventDefault();
            $input.trigger('focus');
        });
    }

    // ── Unsaved changes ───────────────────────────────────────────────────────

    function initDirty() {
        var $form = $('#baza-helper-settings-form');
        var $badge = $form.find('.baza-helper-dirty');
        if (!$form.length) return;
        var dirty = false;

        function set(value) {
            dirty = value;
            $form.toggleClass('is-dirty', value);
            $badge.attr('aria-hidden', value ? 'false' : 'true');
        }

        // Fields of a tab that saves nothing (a search box, a scan filter) are not settings: they do not make the page "unsaved".
        $form.on('input change', ':input[name]', function () { if (!$(this).closest('.baza-helper-search, [data-no-save]').length) set(true); });
        document.addEventListener('baza-helper:dirty', function () { set(true); });
        document.addEventListener('baza-helper:saved', function () { set(false); });
        $(document).on('ajaxSuccess', function (event, xhr, settings) {
            var data = settings && settings.data;
            var action = data && typeof data.get === 'function' ? data.get('action') : (typeof data === 'string' ? new URLSearchParams(data).get('action') : '');
            if (/^baza_.*save/.test(String(action))) {
                if (xhr && xhr.responseJSON && xhr.responseJSON.success) set(false);
            }
        });
        $(window).on('beforeunload', function (event) {
            if (!dirty) return undefined;
            event.preventDefault();
            event.returnValue = cfg.leave || '';
            return cfg.leave || '';
        });
    }

    // ── Saving takes a while ──────────────────────────────────────────────────
    // Every tab saves in its own way, but each one switches the Save button off while it works. When that lasts more than a moment, the "Unsaved
    // changes" badge beside the button says "Saving…" and its yellow dot pulses; both go back when the button is free again.

    function initSaving() {
        var button = document.querySelector('.baza-helper-savebar input[type="submit"], .baza-helper-savebar button[type="submit"]');
        var form = document.getElementById('baza-helper-settings-form');
        var badge = form && form.querySelector('.baza-helper-dirty');
        if (!button || !badge || !window.MutationObserver) return;
        var timer = 0, original = null;
        function sync() {
            if (button.disabled) {
                if (timer || original !== null) return;
                timer = window.setTimeout(function () {
                    timer = 0;
                    if (!button.disabled) return;
                    original = badge.textContent;
                    badge.textContent = (cfg.saving || 'Saving') + '…';
                    badge.setAttribute('aria-hidden', 'false');
                    form.classList.add('is-saving');
                }, 400);
                return;
            }
            window.clearTimeout(timer);
            timer = 0;
            if (original !== null) {
                badge.textContent = original;
                original = null;
                form.classList.remove('is-saving');
            }
        }
        new MutationObserver(sync).observe(button, { attributes: true, attributeFilter: ['disabled'] });
        sync();
    }

    // ── Panel entrance ────────────────────────────────────────────────────────

    function initPanels() {
        $(document).on('click', '.bbc-inner-tab', function () {
            var $panel = $('#baza-helper-panel-' + $(this).data('inner-tab'));
            $panel.removeClass('is-entering');
            // Force a reflow so the CSS animation restarts on every switch.
            void $panel[0].offsetWidth;
            $panel.addClass('is-entering');
            var top = $wrap.offset().top - ($('#wpadminbar').outerHeight() || 0) - 8;
            // Smooth, so the switch to the top of the new panel is a glide and not a jerk.
            if ($(window).scrollTop() > top + 160) window.scrollTo({ top: top, behavior: 'smooth' });
        });
    }

    // ── Folding the groups of the side menu ──────────────────────────────
    // A group heading folds its items away; the choice is remembered in this browser. The open tab always stays in sight, and while the
    // search field has text the groups are open (a match inside a folded group must be found).
    function initNavGroups() {
        var KEY = 'bazaHelperNavFolded';
        function read() {
            try { var list = JSON.parse(window.localStorage.getItem(KEY) || '[]'); return Array.isArray(list) ? list : []; } catch (error) { return []; }
        }
        function write(list) {
            try { window.localStorage.setItem(KEY, JSON.stringify(list)); } catch (error) { /* a private window: the choice lasts until the page is left */ }
        }
        var memory = read();
        // Below 992 px the menu is a drop-down list: its groups are plain headings, never folded (the folds of the wide screen are kept for later).
        function narrow() { return window.innerWidth < 992; }
        function apply() {
            var $nav = $wrap.find('.bbc-inner-tabs-nav');
            $nav.find('.baza-helper-inner-tabs-group').each(function () {
                var group = this.getAttribute('data-group'), $tabs = $nav.find('.bbc-inner-tab[data-group="' + group + '"]'), folded = !narrow() && memory.indexOf(group) !== -1;
                this.setAttribute('aria-expanded', folded ? 'false' : 'true');
                $tabs.toggleClass('is-folded', folded);
                $(this).find('.baza-helper-inner-tabs-count').text($tabs.length);
            });
        }
        window.addEventListener('resize', function () { apply(); });
        $wrap.on('click', '.baza-helper-inner-tabs-group', function () {
            if (narrow()) return;
            var group = this.getAttribute('data-group'), at = memory.indexOf(group);
            if (at === -1) memory.push(group); else memory.splice(at, 1);
            write(memory);
            apply();
        });
        // The menu is built again after a tool is switched on or off (dashboard.js): the folds are put back.
        var nav = $wrap.find('.bbc-inner-tabs-nav')[0];
        if (nav && window.MutationObserver) new MutationObserver(function () { apply(); }).observe(nav, { childList: true });
        // The remembered folds are in place at once, not animated on every page load.
        $wrap.addClass('is-restoring');
        apply();
        window.requestAnimationFrame(function () { window.requestAnimationFrame(function () { $wrap.removeClass('is-restoring'); }); });
    }

    function esc_attr(text) { return String(text).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;'); }

    // ── The sections of the open tab, as a sub-menu under it ───────────────
    // Opening a tab lists the cards of that tab (their headings) under it in the side menu; a click scrolls to the card and the one being read is
    // marked. A tab with fewer than two cards gets none.
    var subnavSpy = null, subnavCleanup = null;
    function initSectionNav() {
        function build() {
            if (subnavCleanup) { subnavCleanup(); subnavCleanup = null; }
            if (subnavSpy) { window.removeEventListener('scroll', subnavSpy); window.removeEventListener('resize', subnavSpy); subnavSpy = null; }
            var wasCollapsed = $wrap.find('.baza-helper-subnav').first().hasClass('is-collapsed');
            $wrap.find('.baza-helper-subnav').remove();
            $wrap.find('.bbc-inner-tab .baza-helper-subnav-chevron').remove();
            $wrap.find('.bbc-inner-tab.has-subnav').removeClass('has-subnav is-collapsed');
            var $tab = $wrap.find('.bbc-inner-tab.is-active').first();
            var $panel = $wrap.find('.bbc-inner-tab-content.is-active').first();
            if (!$tab.length || !$panel.length) return;
            var key = $tab.data('inner-tab') || 'tab', cards = [];
            $panel.find('.baza-helper-ui-card > h3, .baza-helper-entries-card > h2').each(function (i) {
                var title = $.trim($(this).text()), card = this.parentNode;
                // A card inside a section that is not shown (another sub-tab of the same page) is not part of this menu.
                if (!title || !card.offsetParent) return;
                if (!card.id) card.id = 'baza-helper-section-' + key + '-' + i;
                cards.push({ title: title, card: card });
            });
            // A tool with inner tabs (Search Insights, Content Review ...): the menu lists those tabs, the current one is marked, a click opens it,
            // and the cards of the open tab stand under it. Without inner tabs the menu is the list of the cards, as before.
            var $bar = $panel.find('.baza-helper-cr-tabs[role="tablist"]').not('.baza-helper-si-atabs').first();
            var views = $bar.length ? $bar.find('a, button').not('.baza-helper-st-btn').toArray().sort(function (a, b) { return (+$(a).attr('data-st-i') || 0) - (+$(b).attr('data-st-i') || 0); }) : [];
            if (cards.length < 2 && views.length < 2) return;
            var $list = $('<div class="baza-helper-subnav" role="group"></div>').attr('aria-label', $tab.text().replace(/\s+/g, ' ').trim());
            function addCards($into) {
                if (cards.length < 2) return;
                $.each(cards, function (i, item) {
                    $into.append($('<button type="button" class="baza-helper-subnav-link"></button>').text(item.title).attr('data-target', item.card.id));
                });
            }
            if (views.length > 1) {
                $.each(views, function (i, view) {
                    var current = $(view).is('.is-active, [aria-selected="true"]');
                    $list.append($('<button type="button" class="baza-helper-subnav-link is-view"></button>').text($.trim($(view).text())).attr('data-view', i).toggleClass('is-view-current', current));
                    if (current && cards.length > 1) { var $sub = $('<div class="baza-helper-subnav-sub"></div>'); addCards($sub); $list.append($sub); }
                });
                $list.data('views', views);
            } else {
                addCards($list);
            }
            $tab.after($list);
            // An arrow on the tab says that it opens a list; pressing it folds the list away and brings it back.
            $tab.addClass('has-subnav').append('<span class="baza-helper-subnav-chevron" role="button" tabindex="0" aria-label="' + esc_attr($tab.text().replace(/\s+/g, ' ').trim()) + '">' + icon('chevron-down', '▾') + '</span>');
            if (wasCollapsed) { $list.addClass('is-collapsed'); $tab.addClass('is-collapsed'); }
            // The one being read is the last card whose top has passed a line a little below the admin bar; at the very end of the
            // page it is the last card (a short card down there could never reach the line). Worked out on scroll, not by an
            // observer: a card that is short or tall, or the last, never "entered" a narrow band and could not become current.
            var shown = '';
            function mark(id) {
                if (id === shown) return;
                shown = id;
                $list.find('.baza-helper-subnav-link[data-target]').removeClass('is-current').filter('[data-target="' + id + '"]').addClass('is-current');
            }
            var frame = 0, locked = false, settleTimer = 0;
            // After a click the page scrolls to the card by itself: the cards it passes on the way must not light up one after another (that was
            // the blinking). The clicked link stays current until the scroll has come to rest or the reader takes over (wheel, touch, key); then the
            // real position decides once.
            function release() { locked = false; window.clearTimeout(settleTimer); }
            function settle() {
                if (!locked) return;
                window.clearTimeout(settleTimer);
                settleTimer = window.setTimeout(function () { locked = false; spy(); }, 140);
            }
            function spy() {
                frame = 0;
                if (locked) return;
                if (!cards.length) return;
                var line = ($('#wpadminbar').outerHeight() || 0) + 40, current = cards[0].card.id, doc = document.documentElement;
                $.each(cards, function (i, item) {
                    if (item.card.getBoundingClientRect().top <= line) current = item.card.id;
                });
                if (window.pageYOffset + window.innerHeight >= doc.scrollHeight - 4) current = cards[cards.length - 1].card.id;
                mark(current);
            }
            subnavSpy = function () { if (!frame) frame = window.requestAnimationFrame(spy); };
            window.addEventListener('scroll', subnavSpy, { passive: true });
            window.addEventListener('resize', subnavSpy);
            window.addEventListener('scroll', settle, { passive: true });
            ['wheel', 'touchstart', 'keydown'].forEach(function (name) { window.addEventListener(name, release, { passive: true }); });
            subnavCleanup = function () {
                window.removeEventListener('scroll', settle);
                ['wheel', 'touchstart', 'keydown'].forEach(function (name) { window.removeEventListener(name, release); });
                window.clearTimeout(settleTimer);
            };
            $list.on('click', '.baza-helper-subnav-link.is-view', function () {
                var view = ($list.data('views') || [])[+this.getAttribute('data-view')];
                if (view) $(view).trigger('click');
            });
            $list.on('click', '.baza-helper-subnav-link[data-target]', function () {
                var id = this.getAttribute('data-target'), target = document.getElementById(id);
                if (!target) return;
                mark(id);
                locked = true;
                var top = target.getBoundingClientRect().top + window.pageYOffset - ($('#wpadminbar').outerHeight() || 0) - 16;
                window.scrollTo({ top: top, behavior: 'smooth' });
                // A scroll that is not needed (already there) sends no event: the lock is not left on.
                settleTimer = window.setTimeout(function () { locked = false; spy(); }, 700);
            });
            if (cards.length) spy();
        }
        build();
        $wrap.on('click keydown', '.baza-helper-subnav-chevron', function (event) {
            if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();
            event.stopPropagation();
            var $tab = $(this).closest('.bbc-inner-tab'), $list = $tab.next('.baza-helper-subnav'), fold = !$list.hasClass('is-collapsed');
            $list.toggleClass('is-collapsed', fold);
            $tab.toggleClass('is-collapsed', fold);
        });
        document.addEventListener('baza:settings-tab', function () { window.setTimeout(build, 30); });
        // Sub-tabs inside a page (Site Verification, Analytics & Tracking ...) show other cards: the menu follows them.
        $wrap.on('click', '.nav-tab-wrapper .nav-tab', function () { window.setTimeout(build, 80); });
        window.addEventListener('hashchange', function () { window.setTimeout(build, 80); });
        // The inner tab of a tool changed (the smart tabs tell it): the menu shows the cards of the new view and marks the new current tab.
        document.addEventListener('baza:inner-view', function () { window.setTimeout(build, 40); });
    }

    // ── Smart tabs ────────────────────────────────────────────────────────────
    // The inner tabs of a tool (`.baza-helper-cr-tabs`): when they all fit they stay as they are; when they do not, the ones that do not fit go
    // into a "..." menu; on a phone they become one button with the current tab and an arrow, and the tabs are the rows of a list. The tabs
    // themselves are moved, not copied, so every handler of the screens keeps working.

    function icon(name, fallback) { return (window.BazaHelperIcons || {})[name] || fallback || ''; }

    function smartTabs(el) {
        var $el = $(el), tabs = $el.children('a, button').toArray();
        if (tabs.length < 2 || $el.data('smart')) return;
        $el.data('smart', true).addClass('is-smart');
        tabs.forEach(function (tab, i) { $(tab).attr('data-st-i', i); });

        var $wrap = $('<div class="baza-helper-st"></div>');
        var $btn = $('<button type="button" class="baza-helper-st-btn" aria-haspopup="true" aria-expanded="false"><span class="baza-helper-st-label"></span><span class="baza-helper-st-ico" aria-hidden="true"></span></button>');
        var $menu = $('<div class="baza-helper-st-menu" role="menu" hidden></div>');
        $wrap.append($btn, $menu).appendTo($el);

        function active() { return $(tabs).filter('.is-active, [aria-selected="true"]')[0] || tabs[0]; }
        function text(node) { return $.trim($(node).text()); }
        function close() { $menu.prop('hidden', true); $btn.attr('aria-expanded', 'false'); }

        var busy = false;
        function layout() {
            busy = true;
            setTimeout(function () { busy = false; }, 0);
            close();
            // Every tab goes back into the strip, in its order; the measuring starts from there.
            tabs.forEach(function (tab) { $wrap.before(tab); });
            $el.removeClass('is-compact is-overflow');
            $wrap.prop('hidden', true);

            var avail = ($el.parent().width() || $el.width()), phone = window.innerWidth <= 600 || avail < 420;
            var current = active();

            if (phone) {
                $el.addClass('is-compact');
                tabs.forEach(function (tab) { $menu.append(tab); });
                $btn.find('.baza-helper-st-label').text(text(current));
                $btn.find('.baza-helper-st-ico').html(icon('chevron-down', '▾'));
                $wrap.prop('hidden', false);
                return;
            }

            var widths = tabs.map(function (tab) { return $(tab).outerWidth(true); });
            var total = widths.reduce(function (a, b) { return a + b; }, 8);
            if (total <= avail) return;

            // Not everything fits: as many tabs as the room allows (the current one always stays), the rest in the menu.
            $el.addClass('is-overflow');
            $btn.find('.baza-helper-st-label').text('');
            $btn.find('.baza-helper-st-ico').html(icon('more', '…'));
            $wrap.prop('hidden', false);
            var room = avail - 8 - ($btn.outerWidth(true) || 44), keep = [], used = 0;
            tabs.forEach(function (tab, i) {
                if (used + widths[i] <= room) { keep.push(tab); used += widths[i]; }
            });
            if (keep.indexOf(current) === -1) {
                while (keep.length && used + widths[tabs.indexOf(current)] > room) used -= widths[tabs.indexOf(keep.pop())];
                keep.push(current);
                keep.sort(function (a, b) { return tabs.indexOf(a) - tabs.indexOf(b); });
            }
            tabs.forEach(function (tab) { if (keep.indexOf(tab) === -1) $menu.append(tab); });
        }

        $btn.on('click', function (event) {
            event.stopPropagation();
            var open = $menu.prop('hidden');
            $('.baza-helper-st-menu').prop('hidden', true);
            $menu.prop('hidden', !open);
            $btn.attr('aria-expanded', open ? 'true' : 'false');
        });
        // A click on a tab in the menu goes on to the handlers of the screen (they listen on a parent: stopping it here made a tab in the "..." menu do
        // nothing); only a click on the menu itself is kept from reaching the document, which would close it.
        $menu.on('click', function (event) { if ($(event.target).closest('a, button').length) setTimeout(close, 0); else event.stopPropagation(); });
        $(document).on('click', close).on('keydown', function (event) { if (event.key === 'Escape') close(); });

        // The current tab changes (a click, or the script of the tool): the label and the visible set follow it.
        if (window.MutationObserver) {
            var timer = 0;
            new MutationObserver(function () { if (busy) return; clearTimeout(timer); timer = setTimeout(function () { layout(); document.dispatchEvent(new CustomEvent('baza:inner-view')); }, 0); }).observe(el, { attributes: true, attributeFilter: ['class', 'aria-selected'], subtree: true });
        }
        if (window.ResizeObserver) {
            var last = $el.parent().width(), rtimer = 0;
            new ResizeObserver(function () {
                var w = $el.parent().width();
                if (Math.abs(w - last) < 4) return;
                last = w;
                clearTimeout(rtimer);
                rtimer = setTimeout(layout, 60);
            }).observe($el.parent()[0]);
        }
        layout();
    }

    // ── Panes of one page ─────────────────────────────────────────────────────
    // A long page (Cache & Optimization) shows one part at a time: a bar of `[data-pane-tab]` buttons inside `[data-panes]` and the parts as
    // `[data-pane]` sections. A part that is not shown is `hidden`, but its fields stay in the form, so Save keeps all of them. The last part
    // shown is remembered. The section menu on the left follows (`baza:inner-view`).
    function showPane($root, name, remember) {
        var $tab = $root.find('[data-pane-tab="' + name + '"]').first();
        if (!$tab.length) return;
        $root.find('[data-pane-tab]').each(function () {
            var on = this === $tab[0];
            $(this).toggleClass('is-active', on).attr('aria-selected', on ? 'true' : 'false');
        });
        $root.find('[data-pane]').each(function () { $(this).prop('hidden', $(this).attr('data-pane') !== name); });
        if (remember) { try { window.localStorage.setItem('bazaHelperPane:' + $root.attr('data-panes'), name); } catch (error) { /* it only remembers the choice */ } }
        document.dispatchEvent(new CustomEvent('baza:inner-view'));
    }
    function initPanes() {
        $('[data-panes]').each(function () {
            var $root = $(this), saved = '';
            $root.on('click', '[data-pane-tab]', function (event) { event.preventDefault(); showPane($root, $(this).attr('data-pane-tab'), true); });
            try { saved = window.localStorage.getItem('bazaHelperPane:' + $root.attr('data-panes')) || ''; } catch (error) { saved = ''; }
            if (saved) showPane($root, saved, false);
        });
    }
    // The part that holds an element is shown (the search of settings goes to a setting that may sit in a part that is not open).
    function revealPane(el) {
        var $pane = $(el).closest('[data-pane]');
        if ($pane.length && $pane.prop('hidden')) showPane($pane.closest('[data-panes]'), $pane.attr('data-pane'), true);
    }

    // A block of text with a copy icon in its corner (`.baza-helper-codebox`): the icon copies the text of the element named in
    // `data-baza-copy-from` (a field's value, or a block's text), or the literal `data-baza-copy`.
    function copyText(text) {
        if (window.BazaHelperToast && BazaHelperToast.copy) { BazaHelperToast.copy(text, cfg.copied); return; }
        var $t = $('<textarea></textarea>').val(text).appendTo('body').select();
        try { document.execCommand('copy'); } catch (error) { /* nothing to do */ }
        $t.remove();
    }
    $(document).on('click', '[data-baza-copy-from]', function () {
        var $src = $($(this).attr('data-baza-copy-from')).first();
        copyText($src.is('textarea, input') ? $src.val() : $src.text());
    });
    $(document).on('click', '[data-baza-copy]', function () { copyText(String($(this).attr('data-baza-copy'))); });

    // A table whose last column holds buttons or links (the row actions) keeps that column in view at the right edge while the table scrolls sideways:
    // the last cells get `is-sticky-end` (the stylesheet makes them sticky). Tables that are drawn later, by a script, are found again on change.
    function markStickyActions() {
        $('.baza-helper-wrap table').each(function () {
            var $table = $(this), acts = false;
            $table.find('> tbody > tr').each(function () {
                var $last = $(this).children('td').last();
                if ($last.length && $last.find('button, a.button, a.bbc-button, [role="button"]').length) { acts = true; return false; }
            });
            $table.find('tr').each(function () {
                var $last = $(this).children('td, th').last();
                if ($last.length) $last.toggleClass('is-sticky-end', acts);
            });
        });
    }
    function initStickyActions() {
        var wrap = document.querySelector('.baza-helper-wrap'), queued = false;
        if (!wrap) return;
        markStickyActions();
        if (!window.MutationObserver) return;
        new MutationObserver(function () {
            if (queued) return;
            queued = true;
            window.requestAnimationFrame(function () { queued = false; markStickyActions(); });
        }).observe(wrap, { childList: true, subtree: true });
    }

    function initSmartTabs() {
        $('.baza-helper-cr-tabs[role="tablist"]').each(function () { smartTabs(this); });
    }

    $(function () {
        initNavGroups();
        initSmartTabs();
        initPanes();
        initScheme();
        initSearch();
        initDirty();
        initSaving();
        initPanels();
        initStickyActions();
        initSectionNav();
        initPromo();
    });

    // The promo cards (a footer card and a small one under the menu): when the server has none kept, the page leaves an empty box for each
    // (Promo::render) and this fills it once the page has loaded and the browser is idle - the account server is never waited for while the
    // settings are drawn. A box that gets nothing is removed.
    function initPromo() {
        var boxes = document.querySelectorAll('[data-baza-promo]');
        if (!boxes.length || !window.ajaxurl || !window.fetch) return;
        var fill = function () {
            Array.prototype.forEach.call(boxes, function (box) {
                var body = new URLSearchParams();
                body.append('action', 'baza_helper_promo');
                body.append('nonce', box.getAttribute('data-nonce') || '');
                body.append('category', box.getAttribute('data-baza-promo') || '');
                window.fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body }).then(function (response) { return response.json(); }).then(function (answer) {
                    var card = answer && answer.success && answer.data;
                    if (!card || !card.html) { box.remove(); return; }
                    if (card.styles) {
                        var style = document.createElement('style');
                        style.textContent = card.styles;
                        box.appendChild(style);
                    }
                    box.insertAdjacentHTML('beforeend', card.html);
                }).catch(function () { box.remove(); });
            });
        };
        var later = function () { if (window.requestIdleCallback) window.requestIdleCallback(fill, { timeout: 4000 }); else window.setTimeout(fill, 1500); };
        if ('complete' === document.readyState) later(); else window.addEventListener('load', later, { once: true });
    }
})(jQuery, window, document);

} catch (error) { if (window.console) { console.error("baza-helper: theme-shell.js", error); } }

/* assets/js/admin/media-upload.js */
try {
(function ($, window) {
    'use strict';
    var instances = new WeakMap();
    function Upload(root, options) {
        this.root = root; this.options = options; this.pending = null;
        this.$root = $(root); this.input = root.querySelector('input[type=file]');
        this.drop = root.querySelector('.baza-helper-logo-drop');
        this.remove = root.querySelector('.baza-helper-logo-remove');
        this.url = this.$root.find('.baza-helper-logo-preview img').attr('src') || '';
        this.blob = null;
        var self = this;
        this.$root.on('change.bazaHelperMedia', 'input[type=file]', function () { self.send(this.files && this.files[0]); });
        this.$root.on('dragenter.bazaHelperMedia dragover.bazaHelperMedia', function (event) { event.preventDefault(); if (!self.pending) self.$root.addClass('is-dragging'); });
        this.$root.on('dragleave.bazaHelperMedia dragend.bazaHelperMedia', function (event) { if (event.relatedTarget && root.contains(event.relatedTarget)) return; self.$root.removeClass('is-dragging'); });
        this.$root.on('drop.bazaHelperMedia', function (event) { event.preventDefault(); self.$root.removeClass('is-dragging'); self.send(event.originalEvent.dataTransfer && event.originalEvent.dataTransfer.files[0]); });
        this.$root.on('click.bazaHelperMedia', '.baza-helper-logo-remove', function (event) { event.preventDefault(); self.send(null); });
        this.$root.on('keydown.bazaHelperMedia', '.baza-helper-logo-drop', function (event) {
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); if (!self.pending) self.input.click(); }
        });
        this.$root.on('click.bazaHelperMedia', '.baza-helper-logo-drop', function (event) { if (self.pending) event.preventDefault(); });
    }
    Upload.prototype.preview = function (url) {
        var $preview = this.$root.find('.baza-helper-logo-preview'), $image = $preview.find('img');
        if (url) { if (!$image.length) $image = $('<img alt="">').appendTo($preview); $image.attr('src', url); }
        else $image.remove();
        this.$root.toggleClass('has-photo', !!url); this.$root.find('.baza-helper-logo-remove').toggleClass('bbc-hidden', !url);
    };
    Upload.prototype.send = function (file) {
        if (this.pending || (file === undefined)) return;
        var self = this, options = this.options;
        if (file && options.accept && !options.accept(file)) { this.input.value = ''; return; }
        var data = options.data ? options.data(file) : new FormData();
        data.set('action', file ? options.action : (options.removeAction || options.action));
        data.set('nonce', options.nonce || '');
        if (file) data.set(options.field, file, file.name);
        else if (options.removeField) data.set(options.removeField, '1');
        this.$root.addClass('is-saving').attr('aria-busy', 'true');
        this.drop.setAttribute('aria-disabled', 'true'); this.input.disabled = this.remove.disabled = true;
        this.$root.find('.baza-helper-logo-filename').text(file ? file.name : '');
        // Only raster images get an optimistic preview. SVG is displayed after server sanitization.
        if (file && file.type !== 'image/svg+xml' && !/\.svg$/i.test(file.name)) { this.blob = URL.createObjectURL(file); this.preview(this.blob); }
        if (options.before) options.before();
        this.pending = $.ajax({url:options.url,type:'POST',timeout:120000,data:data,processData:false,contentType:false}).then(function (response) {
            if (!response || !response.success) return $.Deferred().reject({responseJSON:response}).promise();
            return options.process ? options.process(response.data) : response.data;
        });
        this.pending.done(function (response) {
            self.url = options.preview(response) || ''; self.preview(self.url);
            if (options.success) options.success(response);
        }).fail(function (error) { self.preview(self.url); if (options.error) options.error(error); }).always(function () {
            if (self.blob) { URL.revokeObjectURL(self.blob); self.blob = null; }
            self.pending = null; self.input.disabled = self.remove.disabled = false; self.input.value = '';
            self.$root.removeClass('is-saving').attr('aria-busy','false'); self.drop.removeAttribute('aria-disabled');
            self.$root.find('.baza-helper-logo-filename').text('');
            if (options.after) options.after();
        });
        return this.pending;
    };
    window.BazaHelperMediaUpload = {
        mount: function (root, options) { if (!root) return null; if (!instances.has(root)) instances.set(root, new Upload(root, options)); return instances.get(root); }
    };
})(jQuery, window);

} catch (error) { if (window.console) { console.error("baza-helper: media-upload.js", error); } }

/* assets/js/admin/autowidth.js */
try {
/**
 * Selects that are only as wide as the option they show (the filters of the page header, the small filters of a card): a plain select is as wide
 * as its longest option, which leaves a gap before the arrow. Browsers with CSS `field-sizing: content` do it in the stylesheet; this is the same for
 * the others: the width is measured from the text of the chosen option. Only the selects named below, not every select of the admin.
 */
(function () {
    'use strict';
    // A browser can say it knows `field-sizing: content` and still not apply it to a select (Safari): so the stylesheet's work is tested, not assumed.
    // Two selects with the same options, one showing the short option and one the long: a browser that sizes them by what they show gives them different widths.
    function sizesByContent() {
        if (!(window.CSS && CSS.supports && CSS.supports('field-sizing', 'content'))) return false;
        var box = document.createElement('div');
        box.style.cssText = 'position:absolute;visibility:hidden;left:-9999px;top:0;white-space:nowrap';
        box.innerHTML = '<select style="field-sizing:content;appearance:none;-webkit-appearance:none;border:0;padding:0;margin:0"><option>a</option><option>a much longer option text</option></select>' +
            '<select style="field-sizing:content;appearance:none;-webkit-appearance:none;border:0;padding:0;margin:0"><option>a</option><option selected>a much longer option text</option></select>';
        document.body.appendChild(box);
        var short = box.firstChild.offsetWidth, long = box.lastChild.offsetWidth;
        document.body.removeChild(box);
        return long > short + 8;
    }
    var SELECTORS = 'select[data-baza-helper-autowidth], .baza-helper-header-filter select, .baza-helper-mini-select select';
    var canvas = null;

    function fit(select) {
        var option = select.options[select.selectedIndex];
        if (!option) return;
        var style = window.getComputedStyle(select);
        canvas = canvas || document.createElement('canvas');
        var context = canvas.getContext('2d');
        context.font = [style.fontStyle, style.fontWeight, style.fontSize, style.fontFamily].join(' ');
        var text = Math.ceil(context.measureText(option.text).width);
        var sides = parseFloat(style.paddingLeft) + parseFloat(style.paddingRight) + parseFloat(style.borderLeftWidth) + parseFloat(style.borderRightWidth);
        select.style.width = (text + ('border-box' === style.boxSizing ? sides : 0) + 2) + 'px';
    }
    function all() { Array.prototype.forEach.call(document.querySelectorAll(SELECTORS), fit); }

    function start() {
        if (sizesByContent()) return;
        document.addEventListener('change', function (event) { if (event.target && event.target.matches && event.target.matches(SELECTORS)) fit(event.target); });
        all();
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(all);
    }
    if ('loading' === document.readyState) document.addEventListener('DOMContentLoaded', start); else start();
})();

} catch (error) { if (window.console) { console.error("baza-helper: autowidth.js", error); } }

/* assets/js/admin/table-sort.js */
try {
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

} catch (error) { if (window.console) { console.error("baza-helper: table-sort.js", error); } }

/* assets/js/admin/table-responsive.js */
try {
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

} catch (error) { if (window.console) { console.error("baza-helper: table-responsive.js", error); } }

/* assets/js/admin/auto-submit.js */
try {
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

} catch (error) { if (window.console) { console.error("baza-helper: auto-submit.js", error); } }
