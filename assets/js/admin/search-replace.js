(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};
    var $root = $('.baza-helper-sr');
    if (!$root.length) return;
    var t = {};
    try { t = JSON.parse($root.attr('data-i18n') || '{}'); } catch (error) { t = {}; }
    var MAX = 600, scanning = false, query = null, total = 0;

    var $status = $('#baza-helper-sr-status'), $list = $('#baza-helper-sr-list'), $results = $('#baza-helper-sr-results'), $apply = $('#baza-helper-sr-apply');

    function format(text, a, b) { return String(text || '').replace('%1$d', a).replace('%2$d', b).replace('%d', a); }
    function fail(xhr) {
        var d = xhr && xhr.responseJSON && xhr.responseJSON.data;
        var message = (d && d.message) || t.failed || cfg.error;
        if (window.BazaHelperNotice) BazaHelperNotice(message, true);
    }
    function confirmBox(message) {
        if (window.BazaHelperConfirm && BazaHelperConfirm.confirm) return BazaHelperConfirm.confirm(message);
        return Promise.resolve(false);
    }
    function read() {
        return {
            search: $('#baza-helper-sr-search').val(),
            replace: $('#baza-helper-sr-replace').val(),
            posts: $('#baza-helper-sr-posts').is(':checked') ? 1 : 0,
            meta: $('#baza-helper-sr-meta').is(':checked') ? 1 : 0,
            options: $('#baza-helper-sr-options').is(':checked') ? 1 : 0,
            case: $('#baza-helper-sr-case').is(':checked') ? 1 : 0
        };
    }
    function chosen() { return $list.find('input[type=checkbox]:checked'); }
    function refresh() {
        var n = chosen().length;
        $apply.prop('disabled', !n || scanning).text(format(t.replace, n));
    }

    function row(hit) {
        var $li = $('<li class="baza-helper-sr-item"></li>');
        var $label = $('<label></label>').appendTo($li);
        $('<input type="checkbox" checked>').val(hit.id).appendTo($label);
        var $body = $('<span class="baza-helper-sr-body"></span>').appendTo($label);
        var $where = $('<span class="baza-helper-sr-where"></span>').appendTo($body);
        if (hit.link) $('<a target="_blank" rel="noopener noreferrer"></a>').attr('href', hit.link).text(hit.label).appendTo($where);
        else $where.text(hit.label);
        if (hit.count > 1) $('<span class="baza-helper-sr-count"></span>').text(' ' + (t.times || '×') + hit.count).appendTo($where);
        var $text = $('<span class="baza-helper-sr-text"></span>').appendTo($body);
        $text.append(document.createTextNode(hit.before));
        $('<del></del>').text(hit.found).appendTo($text);
        $('<ins></ins>').text(query.replace).appendTo($text);
        $text.append(document.createTextNode(hit.after));
        return $li;
    }

    function step(phase, last) {
        return $.post(cfg.ajaxUrl, $.extend({ action: 'baza_helper_sr_scan', nonce: cfg.nonce, phase: phase, last: last }, query)).then(function (response) {
            var data = (response && response.data) || {};
            (data.hits || []).forEach(function (hit) {
                if (total >= MAX) return;
                $list.append(row(hit));
                total++;
            });
            var items = $list.children().length;
            $status.text(format(t.found, total, items));
            refresh();
            if (data.done || total >= MAX) return total >= MAX && !data.done ? 'capped' : 'done';
            return step(data.phase, data.last);
        });
    }

    $('#baza-helper-sr-scan').on('click', function () {
        if (scanning) return;
        query = read();
        $list.empty();
        total = 0;
        scanning = true;
        $results.prop('hidden', false);
        $status.text(t.scanning);
        $apply.prop('disabled', true);
        var $button = $(this).prop('disabled', true);
        step('posts', 0).done(function (state) {
            scanning = false;
            var items = $list.children().length;
            $status.text(total ? format(t.found, total, items) + (state === 'capped' ? ' ' + t.capped : '') : t.none);
            refresh();
        }).fail(function (xhr) { scanning = false; $results.prop('hidden', true); fail(xhr); })
            .always(function () { scanning = false; $button.prop('disabled', false); });
    });

    $('#baza-helper-sr-all').on('click', function () { $list.find('input').prop('checked', true); refresh(); });
    $('#baza-helper-sr-nothing').on('click', function () { $list.find('input').prop('checked', false); refresh(); });
    $list.on('change', 'input', refresh);

    $apply.on('click', function () {
        var ids = chosen().map(function () { return this.value; }).get();
        if (!ids.length) return;
        confirmBox(format(t.confirm, ids.length)).then(function (ok) {
            if (!ok) return;
            $apply.prop('disabled', true);
            $.post(cfg.ajaxUrl, $.extend({ action: 'baza_helper_sr_apply', nonce: cfg.nonce, ids: ids }, query)).done(function (response) {
                var data = (response && response.data) || {};
                if (data.message && window.BazaHelperNotice) BazaHelperNotice(data.message, false);
                chosen().closest('li').remove();
                $('#baza-helper-sr-undo').prop('hidden', !data.undo);
                $status.text(data.message || '');
                refresh();
            }).fail(fail).always(refresh);
        });
    });

    $('#baza-helper-sr-undo').on('click', function () {
        var $button = $(this);
        confirmBox(t.undoAsk).then(function (ok) {
            if (!ok) return;
            $button.prop('disabled', true);
            $.post(cfg.ajaxUrl, { action: 'baza_helper_sr_undo', nonce: cfg.nonce }).done(function (response) {
                var data = (response && response.data) || {};
                if (data.message && window.BazaHelperNotice) BazaHelperNotice(data.message, false);
                $button.prop('hidden', true);
            }).fail(fail).always(function () { $button.prop('disabled', false); });
        });
    });
})(jQuery);
