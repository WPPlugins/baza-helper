/**
 * Data and storage tab: fills in the counts and sizes of the stores when the tab is shown, and clears a store step by step (the server deletes a batch
 * and says what is left; this asks again until nothing is). The settings (periods, limits) are saved by the page's Save button like any other tab.
 */
(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {}, t = window.bazaHelperStorage || {};
    var $root = $('[data-baza-storage]');
    if (!$root.length) return;
    var stats = {};
    var say = window.BazaHelperToast && BazaHelperToast.status ? BazaHelperToast.status() : function (text, isError) { if (text && window.BazaHelperNotice) BazaHelperNotice(text, !!isError); };

    function num(value) { return Number(value || 0).toLocaleString(); }
    function size(bytes) {
        bytes = Number(bytes || 0);
        if (bytes >= 1073741824) return (Math.round(bytes / 107374182.4) / 10) + ' GB';
        if (bytes >= 1048576) return (Math.round(bytes / 104857.6) / 10) + ' MB';
        return Math.max(bytes ? 1 : 0, Math.round(bytes / 1024)) + ' KB';
    }
    function fmt(text, value) { return String(text || '').replace('%s', value); }
    function post(action, data) {
        return $.post(cfg.ajaxUrl, $.extend({ action: action, nonce: cfg.nonce }, data || {})).then(function (response) {
            return response && response.success ? response.data : $.Deferred().reject(response).promise();
        });
    }
    function failed(response) { return (response && response.data && response.data.message) || t.error || cfg.error || 'Request failed.'; }

    function paint(next) {
        $.extend(stats, next || {});
        var records = 0, bytes = 0;
        $.each(stats, function (key, info) {
            records += Number(info.count || 0);
            bytes += Number(info.bytes || 0);
            $root.find('[data-storage-stat="' + key + '"]').text(num(info.count) + ' ' + (t.records || 'records') + ', ' + size(info.bytes));
            $root.find('[data-storage-clear="' + key + '"]').prop('disabled', !Number(info.count || 0));
        });
        $root.find('[data-storage-total]').text((t.total || '').replace('%1$s', num(records)).replace('%2$s', size(bytes)));
    }

    function load() {
        post('baza_helper_storage_stats').then(function (data) { paint(data.stats); }).fail(function (response) { say(failed(response), true); });
    }

    $root.on('click', '[data-storage-clear]', function () {
        var $button = $(this), key = $button.attr('data-storage-clear'), count = Number((stats[key] || {}).count || 0);
        if (!count) { say(t.nothing || ''); return; }
        var message = fmt($button.attr('data-storage-confirm'), num(count));
        var ask = window.BazaHelperAsk ? window.BazaHelperAsk(message) : Promise.resolve(false);
        Promise.resolve(ask).then(function (yes) {
            if (!yes) return;
            var removed = 0;
            $button.prop('disabled', true);
            (function step() {
                post('baza_helper_storage_clear', { store: key }).then(function (data) {
                    removed += Number(data.deleted || 0);
                    paint((function (o) { o[key] = data.stats; return o; })({}));
                    if (Number(data.left || 0) > 0 && Number(data.deleted || 0) > 0) {
                        say(fmt(t.working, num(removed)), false, true);
                        step();
                        return;
                    }
                    say(fmt(t.done, num(removed)));
                    load();
                }).fail(function (response) {
                    say(failed(response), true);
                    load();
                });
            }());
        });
    });

    if (window.BazaHelperTab) BazaHelperTab.whenShown($root[0], load); else load();
}(jQuery));
