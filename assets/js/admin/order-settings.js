(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};
    // Reset order: asks first, then puts the type or taxonomy back to the default order.
    $(document).on('click', '.baza-helper-order-reset', function () {
        var $button = $(this);
        window.BazaHelperAsk($button.data('confirm') || cfg.orderResetConfirm || '').then(function (yes) {
            if (!yes) return;
            $button.prop('disabled', true);
            $.post(cfg.ajaxUrl, { action: 'baza_helper_order_reset', nonce: cfg.nonce, kind: $button.data('kind'), key: $button.data('key') }).done(function (response) {
                if (window.BazaHelperNotice) BazaHelperNotice((response && response.data && response.data.message) || cfg.error, !(response && response.success));
            }).fail(function () { if (window.BazaHelperNotice) BazaHelperNotice(cfg.error, true); }).always(function () { $button.prop('disabled', false); });
        });
    });
})(jQuery);
