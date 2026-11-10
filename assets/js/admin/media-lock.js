/* While one of the image tools works (replace the file, make WebP and AVIF, compress, restore), the blue button of the media window (Set featured
 * image, Select, Insert) is switched off: choosing the picture in the middle of a change would take the old file or a half-written one. It is switched
 * on again when the last tool is done. A button that was off for WordPress's own reason stays off. */
(function ($) {
    'use strict';
    var text = (window.bazaHelperMediaLock || {}).text || '';
    var BUSY = '[class*="baza-helper-"].is-busy';
    var BUTTONS = '.media-modal .media-button-select, .media-modal .media-button-insert';

    // The page is watched as a whole, so the work is cut: one pass per frame, and none at all while the media window is not open and nothing is locked.
    var queued = false;
    function ask() {
        if (queued) return;
        queued = true;
        (window.requestAnimationFrame || window.setTimeout)(function () { queued = false; sync(); });
    }

    function sync() {
        var busy = document.querySelector(BUSY) !== null;
        if (!busy && !document.querySelector('.media-modal [data-bh-locked]') && !document.querySelector('.media-modal')) return;
        $(BUTTONS).each(function () {
            var button = this;
            if (busy) {
                if (button.hasAttribute('data-bh-locked')) return;
                button.setAttribute('data-bh-locked', button.disabled ? 'was' : 'on');
                button.disabled = true;
                button.setAttribute('aria-disabled', 'true');
                if (text) button.setAttribute('title', text);
            } else if (button.hasAttribute('data-bh-locked')) {
                if ('was' !== button.getAttribute('data-bh-locked')) {
                    button.disabled = false;
                    button.removeAttribute('aria-disabled');
                }
                button.removeAttribute('title');
                button.removeAttribute('data-bh-locked');
            }
        });
    }

    // A tool's box gets and loses `is-busy`; the window draws its buttons again when the selection changes: both are seen here.
    new MutationObserver(ask).observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'disabled'] });
    sync();
})(jQuery);
