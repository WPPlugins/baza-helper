(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};

    // "Check for updates" (self-hosted builds): asks the account server and says what it found; a new version links to the Plugins screen.
    $(document).on('click', '[data-update-check]', function () {
        var $button = $(this).prop('disabled', true);
        $.post(cfg.ajaxUrl, { action: 'baza_helper_check_update', nonce: $button.attr('data-nonce') }).done(function (response) {
            var data = (response && response.data) || {};
            if (window.BazaHelperNotice) BazaHelperNotice(data.message || cfg.error, !(response && response.success));
            if (response && response.success && data.newer && data.url) setTimeout(function () { window.location.href = data.url; }, 1600);
        }).fail(function (xhr) {
            var d = xhr && xhr.responseJSON && xhr.responseJSON.data;
            if (window.BazaHelperNotice) BazaHelperNotice((d && d.message) || cfg.error, true);
        }).always(function () { $button.prop('disabled', false); });
    });

    // A tool that has just been switched on has no panel on this page yet: its menu item opens the section as a normal page load.
    document.addEventListener('click', function (event) {
        var tab = event.target.closest && event.target.closest('.bbc-inner-tab[data-late]');
        if (tab) event.stopImmediatePropagation();
    }, true);

    // After a switch the page asks itself again (a normal GET, the modules loaded as they now are) and takes the dashboard and the menu from the
    // answer: the menu follows the switches - tools that are off disappear, tools that are on appear in their group - and nothing reloads.
    function refresh(message) {
        $.get(window.location.href, { _: Date.now() }).done(function (html) {
            var $doc = $('<div></div>').append($.parseHTML(html));
            var $dash = $doc.find('#baza-helper-dashboard');
            var $nav = $doc.find('.bbc-inner-tabs-nav');
            if (!$dash.length || !$nav.length) { window.location.reload(); return; }
            $('#baza-helper-dashboard').html($dash.html());
            $('.bbc-inner-tabs-nav').html($nav.html());
            var keys = {};
            $('.bbc-inner-tabs-nav .bbc-inner-tab').each(function () {
                var key = $(this).attr('data-inner-tab');
                keys[key] = true;
                // A tool that has just been switched on has no panel on this page yet: its menu item opens the section as a normal page load.
                if (!$('#baza-helper-panel-' + key).length) $(this).attr('data-late', '1');
            });
            $('.bbc-inner-tab-content').each(function () { if (!keys[$(this).attr('data-inner-tab')]) $(this).remove(); });
            say(message);
        }).fail(function () { window.location.reload(); });
    }

    function say(message, error) { if (message && window.BazaHelperNotice) BazaHelperNotice(message, !!error); }

    function send(data, $box, on) {
        $box.prop('disabled', true);
        $.post(cfg.ajaxUrl, $.extend({ nonce: cfg.nonce }, data)).done(function (response) {
            if (!response || !response.success) throw new Error('save');
            refresh(response.data && response.data.message);
        }).fail(function () {
            $box.prop('checked', !on).prop('disabled', false);
            say(cfg.error, true);
        });
    }

    $(document).on('change', '[data-module-toggle]', function () {
        send({ action: 'baza_helper_module_toggle', module: $(this).data('module-toggle'), on: this.checked ? 1 : 0 }, $(this), this.checked);
    });

    // Master switch: every tool off at once, and back again as it was.
    $(document).on('change', '[data-pause-toggle]', function () {
        send({ action: 'baza_helper_pause', on: this.checked ? 1 : 0 }, $(this), this.checked);
    });

    // Activity tab: show everything, only what is on, or only what is off. The filter is an icon in the heading of the panel with a small popup.
    // The pop-up knows its place: it opens downwards or upwards, where there is more room, takes at most that room (it scrolls inside) and
    // keeps inside the window on the left.
    function fitPop($pop) {
        var pop = $pop[0], box = pop && pop.parentNode;
        if (!box || $pop.prop('hidden')) return;
        var rect = box.getBoundingClientRect(), bar = document.getElementById('wpadminbar'), gap = 8, pad = 16;
        var top = (bar ? bar.offsetHeight : 0) + pad;
        pop.classList.remove('is-up', 'is-start');
        pop.style.maxBlockSize = 'none';
        var below = window.innerHeight - rect.bottom - gap - pad, above = rect.top - gap - top, up = pop.offsetHeight > below && above > below;
        pop.classList.toggle('is-up', up);
        pop.style.maxBlockSize = Math.max(120, Math.floor(up ? above : below)) + 'px';
        if ('rtl' !== document.documentElement.dir && rect.right - pop.offsetWidth < pad) pop.classList.add('is-start');
    }
    function actClose() { $('.baza-helper-act-pop').prop('hidden', true); $('[data-act-toggle]').attr('aria-expanded', 'false'); }
    $('.baza-helper-act-filterbox[data-act-nonce]').each(function () { // only the Activity tab's own filter goes into the heading; the filters of the other lists stay in their cards
        var $heading = $(this).closest('.bbc-inner-tab-content').children('.baza-helper-panel-heading');
        if ($heading.length) $heading.append(this);
    });
    $(document).on('click', '[data-act-toggle]', function (event) {
        event.stopPropagation();
        var $pop = $(this).siblings('.baza-helper-act-pop'), open = $pop.prop('hidden');
        actClose();
        $pop.prop('hidden', !open);
        if (open) fitPop($pop);
        $(this).attr('aria-expanded', open ? 'true' : 'false');
    });
    $(window).on('resize scroll', function () { $('.baza-helper-act-pop:visible').each(function () { fitPop($(this)); }); });
    $(document).on('click', '.baza-helper-act-pop', function (event) { event.stopPropagation(); });
    $(document).on('click', actClose).on('keydown', function (event) { if (event.key === 'Escape') actClose(); });
    $(document).on('click', '[data-act-filter]', function (event) {
        event.preventDefault();
        var state = $(this).attr('data-act-filter'), $root = $('.baza-helper-act'), $box = $(this).closest('.baza-helper-act-filterbox');
        // The choice is kept with the person (user meta): the tab opens with the same filter next time.
        if (window.ajaxurl && $box.attr('data-act-nonce')) $.post(window.ajaxurl, { action: 'baza_helper_filter_save', nonce: $box.attr('data-act-nonce'), screen: 'activity', key: 'state', value: state });
        $box.find('[data-act-filter]').removeClass('is-active');
        $(this).addClass('is-active');
        $box.find('.baza-helper-act-filterdot').prop('hidden', state === '');
        $root.find('[data-act-state]').each(function () {
            $(this).prop('hidden', state !== '' && $(this).attr('data-act-state') !== state);
        });
        actClose();
    });
})(jQuery);
