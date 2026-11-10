(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};
    // "Accept" on a changed entry, or "Accept all": the remembered list takes the page as it is now (or forgets a page that is gone).
    $(document).on('click', '[data-llms-fix]', function () {
        var $button = $(this), id = $button.attr('data-llms-fix');
        $button.prop('disabled', true);
        $.post(cfg.ajaxUrl, { action: 'baza_helper_llms_fix', nonce: cfg.nonce, id: id }).done(function (response) {
            var ok = response && response.success, data = (response && response.data) || {};
            if (window.BazaHelperNotice) BazaHelperNotice(data.message || cfg.error, !ok);
            if (!ok) return;
            if (id) { $button.closest('li').remove(); } else { $('#baza-helper-llms-changes').remove(); }
            if (!$('#baza-helper-llms-changes .baza-helper-llms-changes li').length) $('#baza-helper-llms-changes').remove();
        }).fail(function () { if (window.BazaHelperNotice) BazaHelperNotice(cfg.error, true); }).always(function () { $button.prop('disabled', false); });
    });
})(jQuery);
