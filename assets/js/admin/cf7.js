(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {}, t = (window.bazaHelperCf7 && window.bazaHelperCf7.i18n) || {};
    var $root = $('.baza-helper-cf7');
    if (!$root.length) return;

    function say(text, error) { if (text && window.BazaHelperNotice) window.BazaHelperNotice(text, !!error); }
    function request(action, data) {
        data.action = action;
        data.nonce = cfg.nonce;
        return $.post(cfg.ajaxUrl, data).then(function (response) {
            return response && response.success ? response.data : $.Deferred().reject(response).promise();
        });
    }
    function reason(error) { return (error && error.data && error.data.message) || (error && error.message) || t.failed; }

    // Puts a text in an empty cell and tells the page that something changed (the unsaved-changes guard).
    function fill($cell, text) {
        if ($.trim($cell.val()) !== '' || !text) return false;
        $cell.val(text);
        $cell[0].dispatchEvent(new Event('input', { bubbles: true }));
        return true;
    }

    $root.on('click', '[data-cf7-translate]', function () {
        var $button = $(this), languages = {}, count = 0;
        $root.find('[data-cf7-lang]').each(function () {
            if ($.trim($(this).val()) !== '') return;
            var code = $(this).data('cf7-lang');
            (languages[code] = languages[code] || []).push($(this));
        });
        var codes = Object.keys(languages);
        if (!codes.length) { say(t.none, false); return; }
        $button.prop('disabled', true).text(t.working);
        var chain = $.Deferred().resolve().promise();
        codes.forEach(function (code) {
            chain = chain.then(function () {
                var texts = {};
                languages[code].forEach(function ($cell, i) { texts[i] = $cell.attr('data-cf7-source'); });
                return request('baza_helper_cf7_translate', { to: code, texts: texts }).then(function (data) {
                    languages[code].forEach(function ($cell, i) { if (fill($cell, data.strings && data.strings[i])) count++; });
                });
            });
        });
        chain.done(function () { say(t.done.replace('%d', count), false); })
            .fail(function (error) { say(reason(error), true); })
            .always(function () { $button.prop('disabled', false).text(t.translate); });
    });

    $root.on('click', '[data-cf7-import]', function () {
        var $button = $(this);
        $button.prop('disabled', true);
        request('baza_helper_cf7_import', {}).done(function (data) {
            var count = 0;
            $root.find('[data-cf7-lang]').each(function () {
                var found = data.strings && data.strings[$(this).attr('data-cf7-source')];
                if (found && fill($(this), found[$(this).data('cf7-lang')])) count++;
            });
            say(count ? t.imported.replace('%d', count) : t.nothing, false);
        }).fail(function (error) { say(reason(error), true); }).always(function () { $button.prop('disabled', false); });
    });

    $root.on('click', '[data-cf7-clear]', function () {
        request('baza_helper_cf7_clear_failures', {}).done(function () { $root.find('[data-cf7-failures]').remove(); }).fail(function (error) { say(reason(error), true); });
    });
})(jQuery);
