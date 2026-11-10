(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};
    var $root = $('[data-extlinks-scan]');
    if (!$root.length) return;
    var t = (window.bazaHelperExtLinks && window.bazaHelperExtLinks.i18n) || {};
    var $table = $root.find('[data-extlinks-table]');
    var lists = ['own', 'trusted', 'sponsored', 'skip'];

    function say(text, error) {
        if (text && window.BazaHelperNotice) window.BazaHelperNotice(text, !!error);
    }

    function render(rows) {
        $table.empty();
        if (!rows.length) {
            $table.append($('<p class="description"></p>').text(t.empty));
            return;
        }
        var $head = $('<div class="baza-helper-extlinks-row is-head"></div>');
        [t.domain, t.links, t.pages, t.put].forEach(function (label) { $head.append($('<span></span>').text(label)); });
        $table.append($head);
        rows.forEach(function (row) {
            var $line = $('<div class="baza-helper-extlinks-row"></div>').attr('data-domain', row.domain);
            $line.append($('<strong></strong>').text(row.domain));
            $line.append($('<span></span>').text(row.links));
            $line.append($('<span></span>').text(row.pages));
            var $choices = $('<span class="baza-helper-extlinks-choices" role="group"></span>');
            lists.concat(['none']).forEach(function (to) {
                var $b = $('<button type="button" class="bbc-button"></button>').attr('data-to', to).text('none' === to ? t.reset : t[to]).toggleClass('is-active', row.state === to);
                $choices.append($b);
            });
            $line.append($choices);
            $table.append($line);
        });
    }

    function scan(fresh) {
        $root.find('[data-extlinks-run]').prop('disabled', true);
        say(t.scanning);
        $.post(cfg.ajaxUrl, { action: 'baza_helper_extlinks_scan', nonce: cfg.nonce, fresh: fresh ? 1 : 0 }).done(function (response) {
            if (response && response.success) { render(response.data.domains); say(''); } else { say(t.failed, true); }
        }).fail(function () { say(t.failed, true); }).always(function () { $root.find('[data-extlinks-run]').prop('disabled', false); });
    }

    $root.on('click', '[data-extlinks-run]', function () { scan(true); });
    $root.on('click', '[data-to]', function () {
        var $b = $(this), domain = $b.closest('[data-domain]').attr('data-domain');
        $b.prop('disabled', true);
        $.post(cfg.ajaxUrl, { action: 'baza_helper_extlinks_assign', nonce: cfg.nonce, domain: domain, to: $b.attr('data-to') }).done(function (response) {
            if (response && response.success) {
                render(response.data.domains);
                // The lists in the form above follow the choice.
                lists.forEach(function (list) {
                    var $field = $('[name="baza_helper_external_links[' + list + ']"]');
                    var items = $field.val().split(/\n+/).filter(function (x) { return x && x !== domain; });
                    if (list === $b.attr('data-to')) items.push(domain);
                    $field.val(items.join('\n'));
                });
                say(response.data.message);
            } else { say(t.failed, true); }
        }).fail(function () { say(t.failed, true); }).always(function () { $b.prop('disabled', false); });
    });
})(jQuery);
