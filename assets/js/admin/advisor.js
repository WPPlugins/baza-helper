(function ($) {
    'use strict';
    var cfg = window.bazaHelperCacheAdmin || {}, t = cfg.advisor || {};
    var $run = $('#baza-helper-advisor-run'), $out = $('#baza-helper-advisor-result');
    if (!$run.length) return;

    function tell(message, isError) { if (message && window.BazaHelperNotice) BazaHelperNotice(message, !!isError); }

    function draw(data) {
        $out.empty().prop('hidden', false);
        var todo = (data.advice || []).filter(function (a) { return a.needed; });
        var done = (data.advice || []).filter(function (a) { return !a.needed; });
        var $list = $('<div class="baza-helper-advisor-list"></div>');
        todo.forEach(function (a) {
            var $row = $(a.auto ? '<label class="baza-helper-advisor-item"></label>' : '<div class="baza-helper-advisor-item is-manual"></div>');
            var $box = a.auto ? $('<input type="checkbox">').attr('data-id', a.id).prop('checked', true) : $();
            var $text = $('<span></span>').append($('<strong></strong>').text(a.title), $('<small></small>').text(a.why));
            $row.append($box, $text);
            if (!a.auto) $row.append($('<em class="baza-helper-advisor-tag"></em>').text(t.manual || 'Do it yourself'));
            $list.append($row);
        });
        done.forEach(function (a) {
            $list.append($('<div class="baza-helper-advisor-item is-done"></div>').append($('<span></span>').append($('<strong></strong>').text(a.title)), $('<em class="baza-helper-advisor-tag"></em>').text(t.on || 'Already on')));
        });
        $out.append($list);
        if (todo.some(function (a) { return a.auto; })) {
            $out.append($('<div class="baza-helper-image-actions"></div>').append($('<button type="button" class="bbc-button bbc-button-primary" id="baza-helper-advisor-apply"></button>').text(t.turnOn || 'Turn on the selected')));
        } else {
            $out.append($('<p class="description"></p>').text(t.nothing || 'Nothing to turn on.'));
        }
        if ((data.notes || []).length) {
            var $notes = $('<div class="baza-helper-advisor-notes"></div>').append($('<h4></h4>').text(t.theme || 'For the theme developer'), $('<p class="description"></p>').text(t.themeHint || ''));
            var $ul = $('<ul></ul>');
            data.notes.forEach(function (n) { $ul.append($('<li></li>').text(n)); });
            $notes.append($ul, $('<button type="button" class="bbc-button" id="baza-helper-advisor-copy"></button>').text(t.copy || 'Copy the list').on('click', function () {
                var text = data.notes.join('\n');
                if (window.BazaHelperToast && BazaHelperToast.copy) { BazaHelperToast.copy(text, t.copied); } else { window.prompt('', text); }
            }));
            $out.append($notes);
        }
        $out.append($('<p class="description"></p>').text(data.report ? (t.report || '') + ' ' + data.report : (t.noReport || '')));
    }

    function analyze() {
        $run.prop('disabled', true);
        tell(t.working || 'Reading the site…', false);
        return $.post(cfg.ajaxUrl, { action: 'baza_helper_advisor_analyze', nonce: cfg.nonce }).done(function (response) {
            if (!response || !response.success) { tell((response && response.data && response.data.message) || cfg.error, true); return; }
            draw(response.data);
        }).fail(function (xhr) {
            var d = xhr && xhr.responseJSON && xhr.responseJSON.data;
            tell((d && d.message) || cfg.error, true);
        }).always(function () { $run.prop('disabled', false); });
    }

    $run.on('click', analyze);
    $out.on('click', '#baza-helper-advisor-apply', function () {
        var $b = $(this).prop('disabled', true);
        var ids = $out.find('input[type=checkbox]:checked').map(function () { return $(this).attr('data-id'); }).get();
        $.post(cfg.ajaxUrl, { action: 'baza_helper_advisor_apply', nonce: cfg.nonce, ids: ids }).done(function (response) {
            if (!response || !response.success) { tell((response && response.data && response.data.message) || cfg.error, true); $b.prop('disabled', false); return; }
            tell(response.data.message, false);
            // The settings fields on this screen show the old values: the page is read again so they match what is saved.
            setTimeout(function () { window.location.reload(); }, 2200);
        }).fail(function (xhr) {
            var d = xhr && xhr.responseJSON && xhr.responseJSON.data;
            tell((d && d.message) || cfg.error, true); $b.prop('disabled', false);
        });
    });
})(jQuery);
