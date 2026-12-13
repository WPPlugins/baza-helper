(function ($) {
    'use strict';
    var cfg = window.bazaHelperMediaUsage || {}, t = cfg.i18n || {}, queue = [], timer = null, cache = {};

    function render($box, data) {
        var full = !!$box.data('full'), items = (data && data.items) || [], shown = full ? items.length : 3, $list;
        $box.attr('data-state', 'done').empty();
        if (!items.length) {
            $box.append($('<span class="baza-helper-usage-none"></span>').text(t.none));
            return;
        }
        $box.append($('<span class="baza-helper-usage-count"></span>').text(data.total === 1 ? t.one : (t.count || '%d').replace('%d', data.total)));
        $list = $('<ul class="baza-helper-usage-list"></ul>').appendTo($box);
        items.slice(0, shown).forEach(function (item) {
            var $li = $('<li></li>');
            $('<span class="baza-helper-usage-type"></span>').text(item.type).appendTo($li);
            if (item.edit) $('<a></a>').attr('href', item.edit).text(item.title).appendTo($li); else $('<span></span>').text(item.title).appendTo($li);
            if (item.view) $('<a class="baza-helper-usage-view" target="_blank" rel="noopener"></a>').attr('href', item.view).attr('aria-label', 'View').append('<span class="dashicons dashicons-external" aria-hidden="true"></span>').appendTo($li);
            $list.append($li);
        });
        if (data.total > shown) $list.append($('<li class="baza-helper-usage-more"></li>').text((t.more || '%d').replace('%d', data.total - shown)));
    }

    function flush() {
        var ids = queue.splice(0, 30);
        timer = null;
        if (!ids.length) return;
        $.post(cfg.ajaxUrl, { action: 'baza_helper_media_usage', nonce: cfg.nonce, ids: ids }).done(function (response) {
            var data = (response && response.success && response.data) || {};
            ids.forEach(function (id) {
                cache[id] = data[id] || { total: 0, items: [] };
                $('.baza-helper-usage[data-id="' + id + '"]').each(function () { render($(this), cache[id]); });
            });
        }).fail(function () {
            ids.forEach(function (id) { $('.baza-helper-usage[data-id="' + id + '"] .baza-helper-usage-state').text(t.failed); });
        });
        if (queue.length) timer = window.setTimeout(flush, 50);
    }

    function scan() {
        $('.baza-helper-usage[data-id]:not([data-state])').each(function () {
            var $box = $(this), id = String($box.data('id'));
            if (cache[id]) { render($box, cache[id]); return; }
            $box.attr('data-state', 'loading');
            if (queue.indexOf(id) === -1) queue.push(id);
        });
        if (queue.length && !timer) timer = window.setTimeout(flush, 80);
    }

    $(scan);
    // The media modal builds its fields after the page has loaded.
    if (window.MutationObserver) {
        var pending = false;
        new MutationObserver(function () {
            if (pending) return;
            pending = true;
            window.setTimeout(function () { pending = false; scan(); }, 120);
        }).observe(document.body, { childList: true, subtree: true });
    }
})(jQuery);
