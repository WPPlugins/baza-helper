(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};
    // The copy buttons keep their text; the answer is a pop-up notice.
    function copy(text) {
        if (window.BazaHelperToast && BazaHelperToast.copy) { BazaHelperToast.copy(text, cfg.copied); return; }
        var $t = $('<textarea></textarea>').val(text).appendTo('body').select(); document.execCommand('copy'); $t.remove();
    }
    // Copy a ready line.
    $(document).on('click', '[data-bc-copy]', function () { copy($(this).attr('data-bc-copy')); });
    $(document).on('keydown', '[data-bc-copy]', function (event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); copy($(this).attr('data-bc-copy')); } });
    // A block of text (a prompt, a snippet) is copied from its field.
    $(document).on('click', '[data-copy-from]', function () {
        var $src = $($(this).attr('data-copy-from'));
        copy($src.val() || $src.text());
    });
    // A ready separator goes into the field (the page's own change tracking sees it as typed).
    $(document).on('click', '[data-bc-sep]', function (event) {
        event.preventDefault();
        $(this).closest('.baza-helper-bc').find('input[name$="[separator]"]').val($(this).attr('data-bc-sep')).trigger('input').trigger('change').trigger('focus');
    });
})(jQuery);
