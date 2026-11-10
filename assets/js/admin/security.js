(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};
    function run($button, action, onDone) {
        $button.prop('disabled', true);
        $.post(cfg.ajaxUrl, { action: action, nonce: cfg.nonce }).done(function (response) {
            if (window.BazaHelperNotice) BazaHelperNotice((response && response.data && response.data.message) || cfg.saved, !(response && response.success));
            if (response && response.success && onDone) onDone();
        }).fail(function (xhr) { var d = xhr && xhr.responseJSON && xhr.responseJSON.data; if (window.BazaHelperNotice) BazaHelperNotice((d && d.message) || cfg.error, true); }).always(function () { $button.prop('disabled', false); });
    }
    $(document).on('click', '#baza-helper-sec-unlock', function () {
        var $button = $(this);
        run($button, 'baza_helper_security_unlock', function () {
            $('#baza-helper-sec-locks').remove();
            $button.replaceWith($('<p class="description"></p>').text(cfg.noLocks || ''));
        });
    });
    $(document).on('click', '#baza-helper-sec-logout-all', function () { run($(this), 'baza_helper_security_logout_all'); });

    // ── Two-step login for the account of whoever is logged in ───────────────
    function twofa(action, extra, onDone, $button) {
        $button.prop('disabled', true);
        $.post(cfg.ajaxUrl, $.extend({ action: action, nonce: cfg.nonce }, extra)).done(function (response) {
            var message = response && response.data && response.data.message;
            if (message && window.BazaHelperNotice) BazaHelperNotice(message, !(response && response.success));
            if (response && response.success) onDone(response.data || {});
        }).fail(function (xhr) { var d = xhr && xhr.responseJSON && xhr.responseJSON.data; if (window.BazaHelperNotice) BazaHelperNotice((d && d.message) || cfg.error, true); }).always(function () { $button.prop('disabled', false); });
    }
    $(document).on('click', '#baza-helper-twofa-start', function () {
        var $button = $(this);
        twofa('baza_helper_twofa_start', {}, function (data) {
            $('#baza-helper-twofa-secret').text(data.secret);
            $('#baza-helper-twofa-uri').attr('href', data.uri);
            $('#baza-helper-twofa-setup').prop('hidden', false);
            $button.prop('hidden', true);
            $('#baza-helper-twofa-code').trigger('focus');
        }, $button);
    });
    $(document).on('click', '#baza-helper-twofa-confirm', function () {
        twofa('baza_helper_twofa_confirm', { code: $('#baza-helper-twofa-code').val() }, function (data) {
            var $list = $('#baza-helper-twofa-codes').empty();
            (data.codes || []).forEach(function (code) { $list.append($('<li></li>').append($('<code></code>').text(code))); });
            $('#baza-helper-twofa-setup').prop('hidden', true);
            $('#baza-helper-twofa-backup, #baza-helper-twofa-off').prop('hidden', false);
            $('#baza-helper-twofa .baza-helper-twofa-state strong').text(cfg.twofaOn || '');
        }, $(this));
    });
    $(document).on('click', '#baza-helper-twofa-disable', function () {
        twofa('baza_helper_twofa_disable', { code: $('#baza-helper-twofa-off-code').val() }, function () {
            $('#baza-helper-twofa-off, #baza-helper-twofa-backup').prop('hidden', true);
            $('#baza-helper-twofa-off-code').val('');
            $('#baza-helper-twofa-start').prop('hidden', false);
            $('#baza-helper-twofa .baza-helper-twofa-state strong').text(cfg.twofaOff || '');
        }, $(this));
    });
    $(document).on('click', '#baza-helper-twofa-uri', function (event) { if (this.getAttribute('href') === '#') event.preventDefault(); });
})(jQuery);
