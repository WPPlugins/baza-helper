(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};
    // Create a sitemap page: a draft with the shortcode; the link to edit it appears beside the button.
    $(document).on('click', '#baza-helper-hs-create', function () {
        var $button = $(this);
        $button.prop('disabled', true);
        $.post(cfg.ajaxUrl, { action: 'baza_helper_html_sitemap_create', nonce: cfg.nonce }).done(function (response) {
            var ok = response && response.success, data = (response && response.data) || {};
            if (window.BazaHelperNotice) BazaHelperNotice(data.message || cfg.error, !ok);
            if (ok && data.edit) $('#baza-helper-hs-edit').attr('href', data.edit).prop('hidden', false);
        }).fail(function () { if (window.BazaHelperNotice) BazaHelperNotice(cfg.error, true); }).always(function () { $button.prop('disabled', false); });
    });
})(jQuery);
