/**
 * Selects that are only as wide as the option they show (the filters of the page header, the small filters of a card): a plain select is as wide
 * as its longest option, which leaves a gap before the arrow. Browsers with CSS `field-sizing: content` do it in the stylesheet; this is the same for
 * the others: the width is measured from the text of the chosen option. Only the selects named below, not every select of the admin.
 */
(function () {
    'use strict';
    // A browser can say it knows `field-sizing: content` and still not apply it to a select (Safari): so the stylesheet's work is tested, not assumed.
    // Two selects with the same options, one showing the short option and one the long: a browser that sizes them by what they show gives them different widths.
    function sizesByContent() {
        if (!(window.CSS && CSS.supports && CSS.supports('field-sizing', 'content'))) return false;
        var box = document.createElement('div');
        box.style.cssText = 'position:absolute;visibility:hidden;left:-9999px;top:0;white-space:nowrap';
        box.innerHTML = '<select style="field-sizing:content;appearance:none;-webkit-appearance:none;border:0;padding:0;margin:0"><option>a</option><option>a much longer option text</option></select>' +
            '<select style="field-sizing:content;appearance:none;-webkit-appearance:none;border:0;padding:0;margin:0"><option>a</option><option selected>a much longer option text</option></select>';
        document.body.appendChild(box);
        var short = box.firstChild.offsetWidth, long = box.lastChild.offsetWidth;
        document.body.removeChild(box);
        return long > short + 8;
    }
    var SELECTORS = 'select[data-baza-helper-autowidth], .baza-helper-header-filter select, .baza-helper-mini-select select';
    var canvas = null;

    function fit(select) {
        var option = select.options[select.selectedIndex];
        if (!option) return;
        var style = window.getComputedStyle(select);
        canvas = canvas || document.createElement('canvas');
        var context = canvas.getContext('2d');
        context.font = [style.fontStyle, style.fontWeight, style.fontSize, style.fontFamily].join(' ');
        var text = Math.ceil(context.measureText(option.text).width);
        var sides = parseFloat(style.paddingLeft) + parseFloat(style.paddingRight) + parseFloat(style.borderLeftWidth) + parseFloat(style.borderRightWidth);
        select.style.width = (text + ('border-box' === style.boxSizing ? sides : 0) + 2) + 'px';
    }
    function all() { Array.prototype.forEach.call(document.querySelectorAll(SELECTORS), fit); }

    function start() {
        if (sizesByContent()) return;
        document.addEventListener('change', function (event) { if (event.target && event.target.matches && event.target.matches(SELECTORS)) fit(event.target); });
        all();
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(all);
    }
    if ('loading' === document.readyState) document.addEventListener('DOMContentLoaded', start); else start();
})();
