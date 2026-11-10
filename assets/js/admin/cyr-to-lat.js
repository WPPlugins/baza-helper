(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};
    var timer = 0;
    // What a typed text becomes: the server does the conversion, so the table lives in one place only.
    $(document).on('input', '#baza-helper-c2l-text', function () {
        var text = this.value;
        clearTimeout(timer);
        timer = setTimeout(function () {
            if (!$.trim(text)) { $('#baza-helper-c2l-slug, #baza-helper-c2l-file').empty(); return; }
            $.post(cfg.ajaxUrl, { action: 'baza_helper_cyr2lat_preview', nonce: cfg.nonce, text: text }).done(function (response) {
                var data = (response && response.data) || {};
                $('#baza-helper-c2l-slug').text(data.slug || '');
                $('#baza-helper-c2l-file').text(data.file || '');
            });
        }, 250);
    });
})(jQuery);
