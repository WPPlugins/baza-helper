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
