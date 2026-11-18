(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};
    // The Journey card of Search Insights also has the class baza-helper-si (and no texts): this tab's own root is the one that carries data-i18n.
    var $root = $('.baza-helper-si[data-i18n]').first();
    if (!$root.length) return;
    var t = {};
    try { t = JSON.parse($root.attr('data-i18n') || '{}'); } catch (error) { t = {}; }
    var busy = false;
    var $status = $('#baza-helper-si-status'), $sources = $('#baza-helper-si-sources');

    function format(text, a, b) { return String(text || '').replace('%1$d', a).replace('%2$d', b).replace('%d', a); }
    function fail(xhr) {
        var d = xhr && xhr.responseJSON && xhr.responseJSON.data;
        if (window.BazaHelperNotice) BazaHelperNotice((d && d.message) || t.failed, true);
    }
    function onlyEmpty() { return $('[name="baza_helper_seoimport[only_empty]"]').is(':checked') ? 1 : 0; }
    function lock(on) { busy = on; $root.find('button').prop('disabled', on).toggleClass('is-busy', on); }

    function post(data) { return $.post(cfg.ajaxUrl, $.extend({ nonce: cfg.nonce }, data)); }

    function render(sources) {
        $sources.empty();
        var any = false;
        $.each(sources, function (id, info) {
            if (!info.posts) return;
            any = true;
            var $li = $('<li class="baza-helper-sr-item"></li>').attr('data-source', id);
            var $row = $('<div class="baza-helper-si-row"></div>').appendTo($li);
            var $body = $('<div class="baza-helper-sr-body"></div>').appendTo($row);
            var $title = $('<span class="baza-helper-sr-where"></span>').text(info.label).appendTo($body);
            if (info.active) $('<span class="baza-helper-sr-count"></span>').text(', ' + t.active).appendTo($title);
            $('<span class="baza-helper-sr-text"></span>').text(format(info.posts === 1 ? t.posts1 : t.posts, info.posts)).appendTo($body);
            var $tools = $('<div class="baza-helper-sr-tools"></div>').appendTo($row);
            $('<button type="button" class="bbc-button" data-preview></button>').text(t.preview).appendTo($tools);
            $('<button type="button" class="bbc-button bbc-button-primary" data-import></button>').text(format(info.posts === 1 ? t.import1 : t.import, info.posts)).appendTo($tools);
            $sources.append($li);
        });
        $status.text(any ? '' : t.none);
    }

    post({ action: 'baza_helper_seoimport_detect' }).done(function (response) {
        render((response && response.data && response.data.sources) || {});
    }).fail(fail);

    $sources.on('click', '[data-preview]', function () {
        if (busy) return;
        var source = $(this).closest('li').data('source');
        lock(true);
        post({ action: 'baza_helper_seoimport_run', source: source, last: 0, dry: 1, only_empty: onlyEmpty() }).done(function (response) {
            var rows = (response && response.data && response.data.rows) || [];
            var $list = $('#baza-helper-si-preview').empty();
            $('#baza-helper-si-preview-title').text(t.previewed);
            rows.forEach(function (row) {
                var $li = $('<li class="baza-helper-sr-item"></li>');
                var $body = $('<div class="baza-helper-sr-body baza-helper-si-sample"></div>').appendTo($li);
                var $where = $('<span class="baza-helper-sr-where"></span>').appendTo($body);
                if (row.link) $('<a target="_blank" rel="noopener noreferrer"></a>').attr('href', row.link).text(row.title).appendTo($where); else $where.text(row.title);
                if (row.noindex) $('<span class="baza-helper-sr-count"></span>').text(', ' + t.noindex).appendTo($where);
                if (row.seo_title) $('<span class="baza-helper-sr-text"></span>').text(row.seo_title).appendTo($body);
                if (row.description) $('<span class="baza-helper-sr-text"></span>').text(row.description).appendTo($body);
                if (row.keyword) $('<span class="baza-helper-sr-count"></span>').text(row.keyword).appendTo($body);
                $list.append($li);
            });
            $('#baza-helper-si-preview-card').prop('hidden', false);
        }).fail(fail).always(function () { lock(false); });
    });

    $sources.on('click', '[data-import]', function () {
        if (busy) return;
        var source = $(this).closest('li').data('source'), done = 0, skipped = 0;
        lock(true);
        $status.text(t.working);
        (function next(last) {
            post({ action: 'baza_helper_seoimport_run', source: source, last: last, dry: 0, only_empty: onlyEmpty() }).done(function (response) {
                var d = (response && response.data) || {};
                done += d.done || 0;
                skipped += d.skipped || 0;
                $status.text(t.working + ' ' + (done + skipped));
                if (d.finish) {
                    var message = format(t.finished, done, skipped);
                    $status.text(message);
                    if (window.BazaHelperNotice) BazaHelperNotice(message, false);
                    lock(false);
                    return;
                }
                next(d.last);
            }).fail(function (xhr) { fail(xhr); lock(false); });
        })(0);
    });
})(jQuery);
