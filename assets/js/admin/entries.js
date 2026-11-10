(function ($) {
    'use strict';
    // A form with data-confirm asks first; the answer comes from the plugin's own dialog.
    $(document).on('submit', 'form[data-confirm]', function (event) {
        var form = this;
        if (form.dataset.confirmed) return;
        event.preventDefault();
        var message = form.dataset.confirm;
        var ask = window.BazaHelperConfirm && BazaHelperConfirm.confirm ? BazaHelperConfirm.confirm(message) : Promise.resolve(false);
        ask.then(function (ok) {
            if (!ok) return;
            form.dataset.confirmed = '1';
            form.submit();
        });
    });

    // ── Tabs of a page (Form entries: entries, settings) ────────────────
    function selectTab(name, focus) {
        var found = false;
        $('[data-entries-tab]').each(function () {
            var on = this.getAttribute('data-entries-tab') === name;
            found = found || on;
            this.classList.toggle('is-active', on);
            this.setAttribute('aria-selected', on ? 'true' : 'false');
            this.tabIndex = on ? 0 : -1;
            if (on && focus) this.focus();
        });
        if (!found) return;
        $('[data-entries-panel]').each(function () { this.hidden = this.getAttribute('data-entries-panel') !== name; });
        if (window.history && history.replaceState) history.replaceState(null, '', 'settings' === name ? '#settings' : window.location.pathname + window.location.search);
    }
    $(document).on('click', '[data-entries-tab]', function () { selectTab(this.getAttribute('data-entries-tab')); });
    $(document).on('keydown', '[data-entries-tab]', function (event) {
        if ('ArrowRight' === event.key || 'ArrowLeft' === event.key) {
            event.preventDefault();
            selectTab('entries' === this.getAttribute('data-entries-tab') ? 'settings' : 'entries', true);
        }
    });
    if ('#settings' === window.location.hash) selectTab('settings');

    // ── Saving a settings card: AJAX, our notice, Ctrl or Cmd + S ───────
    var cfg = window.bazaHelperEntries || {};
    function say(message, isError) {
        if (window.BazaHelperNotice) BazaHelperNotice(message, !!isError);
    }
    $(document).on('submit', 'form[data-entries-save]', function (event) {
        var form = this, button = form.querySelector('button[type="submit"]');
        event.preventDefault();
        if (form.getAttribute('aria-busy')) return;
        var data = new FormData(form);
        data.set('action', 'baza_helper_entries_settings');
        form.setAttribute('aria-busy', 'true');
        // The button answers a click and Ctrl or Cmd + S alike, the way the Save changes button of the settings does: "Saving…" while it works.
        var label = button ? button.textContent : '';
        if (button) { button.disabled = true; button.textContent = cfg.saving || 'Saving…'; }
        window.fetch(cfg.ajax || window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: data })
            .then(function (response) { return response.json(); })
            .then(function (response) { say((response && response.data && response.data.message) || cfg.error, !(response && response.success)); })
            .catch(function () { say(cfg.error, true); })
            .then(function () { form.removeAttribute('aria-busy'); if (button) { button.disabled = false; button.textContent = label; } });
    });
    document.addEventListener('keydown', function (event) {
        if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey || 's' !== String(event.key).toLowerCase() || event.repeat) return;
        var form = null;
        document.querySelectorAll('form[data-entries-save]').forEach(function (candidate) { if (!form && candidate.offsetParent !== null) form = candidate; });
        if (!form) return;
        event.preventDefault();
        if (form.requestSubmit) form.requestSubmit(); else $(form).trigger('submit');
    });

    // ── Deleting an entry from the list: asks, deletes by AJAX and the row leaves the table ──
    $(document).on('click', '[data-entry-delete]', function () {
        var button = this, row = button.closest('tr'), table = button.closest('table');
        if (button.disabled) return;
        var ask = window.BazaHelperConfirm && BazaHelperConfirm.confirm ? BazaHelperConfirm.confirm(cfg.deleteAsk) : Promise.resolve(false);
        ask.then(function (ok) {
            if (!ok) return;
            button.disabled = true;
            var data = new FormData();
            data.set('action', 'baza_helper_entries_delete');
            data.set('id', button.getAttribute('data-entry-delete'));
            data.set('_wpnonce', table.getAttribute('data-nonce'));
            return window.fetch(cfg.ajax || window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: data })
                .then(function (response) { return response.json(); })
                .then(function (response) {
                    if (!(response && response.success)) throw new Error('delete');
                    row.classList.add('is-leaving');
                    window.setTimeout(function () {
                        row.remove();
                        if (!table.querySelector('tbody tr')) window.location.reload();
                    }, 220);
                })
                .catch(function () { button.disabled = false; say(cfg.deleteFail, true); });
        });
    });

    // ── Journey timeline: the list fades at the edge it can still scroll to (the mask is off at the very top / bottom) ──
    function fadeEdges(list) {
        var max = list.scrollHeight - list.clientHeight;
        list.classList.toggle('has-above', list.scrollTop > 1);
        list.classList.toggle('has-below', max > 1 && list.scrollTop < max - 1);
    }
    function watchJourney(root) {
        root.querySelectorAll('.baza-helper-journey-list').forEach(function (list) {
            if (list.dataset.fade) return;
            list.dataset.fade = '1';
            list.addEventListener('scroll', function () { fadeEdges(list); }, { passive: true });
            if (window.ResizeObserver) new ResizeObserver(function () { fadeEdges(list); }).observe(list);
            fadeEdges(list);
        });
    }
    watchJourney(document);
    $(document).on('baza:accordion', '.baza-helper-journey-fold', function () {
        var list = this.querySelector('.baza-helper-journey-list');
        if (list) fadeEdges(list);
    });
})(jQuery);
