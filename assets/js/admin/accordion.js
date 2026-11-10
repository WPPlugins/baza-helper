/**
 * Div accordion shared by every collapsible admin block.
 * Markup: .baza-helper-acc > .baza-helper-acc-head > button.baza-helper-acc-toggle[aria-expanded][aria-controls] + .baza-helper-acc-panel > .baza-helper-acc-inner > .baza-helper-acc-body
 * PHP renders it with baza_helper_accordion_start()/_end(); JS builds one with BazaHelperAccordion.create().
 */
(function ($, window, document) {
    'use strict';

    var sequence = 0;

    function set($acc, open, silent) {
        $acc.toggleClass('is-open', open);
        $acc.children('.baza-helper-acc-head').find('.baza-helper-acc-toggle').attr('aria-expanded', open ? 'true' : 'false');
        var panel = $acc.children('.baza-helper-acc-panel')[0];
        // Closed content must leave the tab order as well as the screen.
        if (panel) { if (open) panel.removeAttribute('inert'); else panel.setAttribute('inert', ''); }
        if (!silent) $acc.trigger('baza:accordion', [open]);
    }

    $(document).on('click', '.baza-helper-acc-toggle', function (event) {
        event.preventDefault();
        var $acc = $(this).closest('.baza-helper-acc');
        set($acc, !$acc.hasClass('is-open'));
    });

    // Opening the first accordion on load keeps server-rendered markup honest (inert on closed panels).
    $(function () {
        $('.baza-helper-acc').each(function () { set($(this), $(this).hasClass('is-open'), true); });
    });

    window.BazaHelperAccordion = {
        set: function ($acc, open) { set($($acc), !!open); },
        /**
         * @param {Object} o { title: string|Node, open: bool, className: string, actions: jQuery }
         * @return {jQuery} the accordion; append content to .find('.baza-helper-acc-body').
         */
        create: function (o) {
            o = o || {};
            var id = 'baza-helper-acc-' + (++sequence);
            var $title = $('<span class="baza-helper-acc-title"></span>');
            if (o.title && o.title.nodeType) $title.append(o.title); else $title.text(o.title || '');
            var $toggle = $('<button type="button" class="baza-helper-acc-toggle"></button>').attr({ id: id + '-toggle', 'aria-controls': id }).append($title);
            var $head = $('<div class="baza-helper-acc-head"></div>').append($toggle);
            if (o.actions) $head.append($('<div class="baza-helper-acc-actions"></div>').append(o.actions));
            var $panel = $('<div class="baza-helper-acc-panel" role="region"></div>').attr({ id: id, 'aria-labelledby': id + '-toggle' })
                .append($('<div class="baza-helper-acc-inner"></div>').append('<div class="baza-helper-acc-body"></div>'));
            var $acc = $('<div class="baza-helper-acc"></div>').addClass(o.className || '').append($head, $panel);
            set($acc, !!o.open, true);
            return $acc;
        }
    };
})(jQuery, window, document);
