(function ($) {
    'use strict';
    // Filters on the Diagnostics cards: each narrows that card's rows (data-diag-row).
    function apply($card) {
        var $rows = $card.find('[data-diag-row]'), shown = 0;
        // The marked choice of each group of the card's filter (the first choice of a group means "all").
        var filters = $card.find('[data-fb-group]').map(function () {
            return { key: $(this).attr('data-fb-group'), op: $(this).attr('data-fb-op') || 'eq', value: $(this).find('[data-fb-opt].is-active').attr('data-value') };
        }).get().filter(function (f) { return f.value !== undefined && f.value !== ''; });
        $rows.each(function () {
            var $row = $(this), ok = filters.every(function (f) {
                var have = $row.attr('data-' + f.key);
                return f.op === 'min' ? Number(have) >= Number(f.value) : have === f.value;
            });
            $row.prop('hidden', !ok);
            if (ok) shown++;
        });
        $card.find('[data-diag-empty]').prop('hidden', shown > 0 || !$rows.length);
        // A table with every row filtered out is hidden too, so no bare header is left.
        $card.find('table').each(function () { $(this).prop('hidden', $(this).find('[data-diag-row]').length > 0 && $(this).find('[data-diag-row]:not([hidden])').length === 0); });
    }
    // The filter is the shared filter icon (toast.js): it tells the card with an event, and the card also takes the choice kept for this person.
    document.addEventListener('baza:filter', function (event) { var $card = $(event.target).closest('[data-diag-card]'); if ($card.length) apply($card); });
    $('[data-diag-card]').each(function () { apply($(this)); });
    // "Clear log": empties the file on the server, then the card shows the empty state.
    $(document).on('click', '#baza-helper-diag-clear-log', function () {
        var cfg = window.bazaHelperSiteTools || {}, $button = $(this), $card = $button.closest('[data-diag-card]');
        window.BazaHelperAsk(cfg.logClearConfirm || '').then(function (yes) {
            if (!yes) return;
            $button.prop('disabled', true);
            $.post(cfg.ajaxUrl, { action: 'baza_helper_clear_log', nonce: cfg.nonce }).done(function (response) {
                var ok = response && response.success;
                if (window.BazaHelperNotice) BazaHelperNotice((response && response.data && response.data.message) || cfg.error, !ok);
                if (!ok) { $button.prop('disabled', false); return; }
                $card.find('.baza-helper-diag-log, [data-diag-empty], .baza-helper-diag-filters, p.description').remove();
                $card.append($('<p class="description"></p>').text(cfg.logCleared || ''));
            }).fail(function (xhr) {
                var d = xhr && xhr.responseJSON && xhr.responseJSON.data;
                if (window.BazaHelperNotice) BazaHelperNotice((d && d.message) || cfg.error, true);
                $button.prop('disabled', false);
            });
        });
    });
    // The two cron tools: run the overdue tasks of Baza Helper now, remove the duplicates. The page is read again afterwards.
    $(document).on('click', '[data-diag-cron]', function () {
        var cfg = window.bazaHelperSiteTools || {}, $button = $(this);
        $button.prop('disabled', true);
        $.post(cfg.ajaxUrl, { action: $button.attr('data-diag-cron'), nonce: cfg.nonce }).done(function (response) {
            var ok = response && response.success;
            if (window.BazaHelperNotice) BazaHelperNotice((response && response.data && response.data.message) || cfg.error, !ok);
            if (ok) window.setTimeout(function () { window.location.reload(); }, 1400);
            else $button.prop('disabled', false);
        }).fail(function (xhr) {
            var d = xhr && xhr.responseJSON && xhr.responseJSON.data;
            if (window.BazaHelperNotice) BazaHelperNotice((d && d.message) || cfg.error, true);
            $button.prop('disabled', false);
        });
    });
})(jQuery);
