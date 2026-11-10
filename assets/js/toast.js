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
