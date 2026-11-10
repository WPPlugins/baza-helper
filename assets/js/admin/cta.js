(function ($) {
    'use strict';
    var $root = $('.baza-helper-cta-tab');
    if (!$root.length) return;
    var hints = {};
    try { hints = JSON.parse($root.attr('data-cta-hints') || '{}'); } catch (e) { hints = {}; }
    var $rows = $('#baza-helper-cta-rows');

    // A new row is the template with its number filled in; names must stay unique, so the next number is above every one in use.
    $(document).on('click', '#baza-helper-cta-add', function () {
        var next = 0;
        $rows.find('[name^="baza_helper_cta[channels]["]').each(function () {
            var n = parseInt(this.name.replace(/^baza_helper_cta\[channels\]\[(\d+)\].*/, '$1'), 10);
            if (n >= next) next = n + 1;
        });
        $rows.append(document.getElementById('baza-helper-cta-template').innerHTML.replace(/__i__/g, String(next)));
        $rows.children().last().find('[data-cta-value]').attr('placeholder', hints[$rows.children().last().find('[data-cta-network]').val()] || '').trigger('focus');
    });
    $(document).on('click', '[data-cta-remove]', function () { $(this).closest('[data-cta-row]').remove(); });
    $(document).on('click', '[data-cta-up]', function () { var $r = $(this).closest('[data-cta-row]'); $r.prev('[data-cta-row]').before($r); });
    $(document).on('click', '[data-cta-down]', function () { var $r = $(this).closest('[data-cta-row]'); $r.next('[data-cta-row]').after($r); });
    $(document).on('change', '[data-cta-network]', function () {
        $(this).closest('[data-cta-row]').find('[data-cta-value]').attr('placeholder', hints[this.value] || '');
    });
})(jQuery);
