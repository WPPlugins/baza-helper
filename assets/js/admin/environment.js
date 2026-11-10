(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};
    function ask(message) {
        if (window.BazaHelperConfirm && BazaHelperConfirm.confirm) return BazaHelperConfirm.confirm(message);
        return Promise.resolve(false);
    }
    $(document).on('click', '#baza-helper-env-clear', function () {
        var $button = $(this);
        ask(cfg.envClearConfirm || 'Clear the list of blocked emails and requests?').then(function (yes) { if (yes) clear($button); });
    });
    function clear($button) {
        $button.prop('disabled', true);
        $.post(cfg.ajaxUrl, { action: 'baza_helper_environment_clear', nonce: cfg.nonce }).done(function (response) {
            if (window.BazaHelperNotice) BazaHelperNotice((response && response.data && response.data.message) || cfg.saved, false);
            $('#baza-helper-env-log').remove();
            $button.replaceWith($('<p class="description"></p>').text(cfg.logEmpty || ''));
        }).fail(function (xhr) { var d = xhr && xhr.responseJSON && xhr.responseJSON.data; $button.prop('disabled', false); if (window.BazaHelperNotice) BazaHelperNotice((d && d.message) || cfg.error, true); });
    }
})(jQuery);
