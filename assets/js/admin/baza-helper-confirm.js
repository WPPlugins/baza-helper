/* BBC Confirm/Alert - same visual structure as BazaHelperPopup's own popup
   (.bbc-popup / -hd / -bd / -ft), centered over a dimmed overlay
   instead of anchored to a trigger element, replacing the native
   window.confirm()/alert() with something that matches the plugin's own
   design instead of the browser's default dialog. */
(function ($) {
    'use strict';

    // The dialog may come twice (the core bundle and the small file a list of WordPress loads): the first one is the only one.
    if (window.BazaHelperConfirm) return;

    // The close cross, drawn here rather than borrowed: BazaHelperIcons is only on admin screens.
    var CLOSE_ICON = (window.BazaHelperIcons || {}).close || '';

    function t(key, fallback) {
        return (typeof bazaHelperI18n !== 'undefined' && bazaHelperI18n[key]) ? bazaHelperI18n[key] : fallback;
    }

    // "Don't ask again in this session".
    //
    // A question the same person answers the same way twenty times in a row has stopped being a
    // safeguard and become a keystroke. Any confirm can be given a rememberKey: the dialog then
    // offers the checkbox, and once it is ticked that question is answered yes for the rest of
    // the session without opening at all.
    //
    // sessionStorage, because the promise made to the user is "this session" - a new tab, or the
    // same tab tomorrow, asks again. It throws outright in a few browsers with site data blocked,
    // so every touch of it is guarded and the dialog simply keeps asking when it cannot remember.
    var REMEMBER_PREFIX = 'baza-helper-confirm-skip:';

    function remembered(key) {
        if (!key) return false;

        try {
            return '1' === window.sessionStorage.getItem(REMEMBER_PREFIX + key);
        } catch (e) {
            return false;
        }
    }

    function remember(key) {
        if (!key) return;

        try {
            window.sessionStorage.setItem(REMEMBER_PREFIX + key, '1');
        } catch (e) {
            // Nowhere to keep it. The question gets asked again, which is the safe way to fail.
        }
    }

    // Fields built here need an id of their own, so a label can point at one.
    var fieldCount = 0;

    // The last key pressed on the page, to tell a dialog opened with the Space key (its release must not answer it) from one opened by a click or Enter.
    var lastKey = { key: '', at: 0 };

    document.addEventListener('keydown', function (e) { lastKey = { key: e.key, at: Date.now() }; }, true);

    var BazaHelperConfirm = {
        _resolve: null,
        _$overlay: null,

        /**
         * One field of a dialog, written the way the settings screen writes its own.
         *
         * A dialog that asks for something asks with a control, and a control on its own is not
         * a field: it has no name over it, nothing joins the two, and a screen reader is given a
         * select with nothing to call it. The settings screen settled all of that long ago -
         * form-field, a label, form-field-input - so a dialog says it the same way rather than
         * inventing a second arrangement for the same thing.
         *
         * Full by default, because a dialog is a narrow column: the label sits over the control
         * instead of beside it. Pass full: false for the two-column shape the settings use.
         *
         * @param {string} label What the field is called.
         * @param {Element|jQuery} control The select, input or box being asked for.
         * @param {Object} [options] full (default true), title (the ? hint), description, name
         *                           (an extra class for the row), id (for the label to point at).
         * @returns {Element} The row, ready to be handed to confirm() as content.
         */
        field: function (label, control, options) {
            var opts  = options || {};
            var full  = false !== opts.full;
            var $ctrl = window.jQuery ? jQuery(control) : null;
            var el    = $ctrl && $ctrl.length ? $ctrl[0] : control;

            var row = document.createElement('div');
            var box = document.createElement('div');
            var tag = document.createElement('label');

            row.className = 'form-field' + (full ? ' form-field-full' : '')
                + (opts.name ? ' form-field-' + opts.name : '');
            box.className = 'form-field-input' + (full ? ' form-field-input-full' : '');

            var id = opts.id || (el && el.id) || ('bbc-confirm-field-' + (++fieldCount));

            if (el && el.setAttribute && !el.id) el.setAttribute('id', id);

            tag.setAttribute('for', id);
            tag.textContent = label || '';

            // The same hint the settings screen hangs on a label: a question mark that says more
            // when it is hovered.
            if (opts.title) tag.setAttribute('data-title', opts.title);

            if (label) row.appendChild(tag);

            if (el) box.appendChild(el);

            if (opts.description) {
                var note = document.createElement('p');

                note.className = 'description';
                note.textContent = opts.description;
                box.appendChild(note);
            }

            row.appendChild(box);

            return row;
        },

        /**
         * Whether the dialog's own confirm button may be pressed.
         *
         * For a dialog whose answer is only sometimes an answer: an editor with nothing chosen
         * in it has nothing to save, and a button that can be pressed to be told so is a button
         * that should not have been pressable.
         *
         * @param {boolean} may
         * @returns {Object} The dialog, for chaining.
         */
        allow: function (may) {
            if (this._$confirm) {
                this._$confirm.prop('disabled', !may).toggleClass('bbc-button-disabled', !may);
            }

            return this;
        },

        /**
         * Several fields as one piece of content, since a dialog is given one thing to show.
         *
         * @param {Array<Element>} rows
         * @returns {Element}
         */
        fields: function (rows) {
            var box = document.createElement('div');

            box.className = 'bbc-confirm-fields';

            (rows || []).forEach(function (row) {
                if (row) box.appendChild(row);
            });

            return box;
        },

        // Forget one remembered answer, or all of them. For a caller that has just done
        // something that ought to be confirmed again - or for a "ask me again" control.
        forget: function (key) {
            try {
                if (key) {
                    window.sessionStorage.removeItem(REMEMBER_PREFIX + key);
                    return;
                }

                Object.keys(window.sessionStorage)
                    .filter(function (name) { return 0 === name.indexOf(REMEMBER_PREFIX); })
                    .forEach(function (name) { window.sessionStorage.removeItem(name); });
            } catch (e) {
                // Nothing was kept, so there is nothing to forget.
            }
        },

        // options: { title, message, confirmText, cancelText, danger, okText }
        _open: function (mode, options) {
            this._teardown();
            // Whatever had the focus (usually the button that asked) gets it back when the dialog goes.
            this._openedAt = Date.now();
            this._releaseGuard = ' ' === lastKey.key && Date.now() - lastKey.at < 800;
            this._opener = document.activeElement && document.activeElement !== document.body ? document.activeElement : null;

            var $overlay = $('<div>', { class: 'bbc-confirm-overlay baza-helper-ui' });
            var $menu = $('<div>', { class: 'bbc-popup bbc-popup-confirm' });

            // Falls back to a warning-toned default title when the caller
            // doesn't pass one - a blank .bbc-popup-hd read as unfinished/
            // broken, and a native confirm()/alert() always shows SOME
            // title-equivalent (the page origin) so this isn't introducing
            // a new UI element, just filling in what's normally implicit.
            var defaultTitle = mode === 'confirm'
                ? t('confirmTitle', 'Are you sure?')
                : t('alertTitle', 'Attention');
            var $hd = $('<div>', { class: 'bbc-popup-hd' });
            // Kept, because the heading is not fixed for the life of the dialog: it says what is
            // being done, and what is being done changes - a question, then the work, then the
            // answer.
            var $title = $('<span>', { class: 'bbc-confirm-title' })
                .text(options.title || defaultTitle)
                .appendTo($hd);
            // BazaHelperIcons is an admin thing; on the front of the site it does not exist, and the
            // close button came out an empty box nobody could see - present, clickable, invisible.
            var $close = $('<button>', { type: 'button', class: 'bbc-action bbc-popup-close' })
                .attr({ 'aria-label': t('close', 'Close'), title: t('close', 'Close') })
                .html((window.BazaHelperIcons || {}).close || CLOSE_ICON);
            $hd.append($close);

            var $bd = $('<div>', { class: 'bbc-popup-bd' });
            var $message = $('<div>', { class: 'bbc-popup-section bbc-confirm-message' })
                .text(options.message || '').appendTo($bd);

            // Anything the question needs to be answered - a select, a list, a note. Passed as
            // an element or as markup the caller has already made safe.
            var $content = $('<div>', { class: 'bbc-popup-section bbc-confirm-content' }).appendTo($bd);

            if (options.content) {
                $content.append(options.content);
            } else {
                $content.hide();
            }

            this._$title   = $title;
            this._$message = $message;
            this._$content = $content;
            this._rememberKey = options.rememberKey || '';

            // Offered only where the caller has said this question may be waived, and only on a
            // yes/no - there is nothing to skip about an acknowledgement.
            var $remember = null;

            if ('confirm' === mode && this._rememberKey) {
                $remember = $('<input>', { type: 'checkbox', class: 'bbc-confirm-remember-input' });

                $('<label>', { class: 'bbc-popup-section popup-checkbox bbc-confirm-remember' })
                    .append($remember, document.createTextNode(t('confirmDontAskAgain', "Don't ask again in this session")))
                    .appendTo($bd);
            }

            this._$remember = $remember;

            var $ft = $('<div>', { class: 'bbc-popup-ft' });
            var self = this;

            if (mode === 'confirm') {
                var $confirmBtn = $('<button>', {
                    type: 'button',
                    class: 'bbc-button ' + (options.danger ? 'bbc-button-danger' : 'bbc-button-primary'),
                }).text(options.confirmText || t('yes', 'Yes'));
                var $cancelBtn = $('<button>', { type: 'button', class: 'bbc-button bbc-button-secondary' })
                    .text(options.cancelText || t('no', 'No'));
                // A question that answers itself takes time: the caller keeps the dialog open,
                // says what it is doing, and closes it when it knows.
                self._onConfirm = options.onConfirm || null;

                $confirmBtn.on('click', function (ev) {
                    // The Space key that opened the dialog is released over the button that now has the focus, and a button answers on release:
                    // that first keyboard click is the release, not a yes.
                    if (self._releaseGuard && ev.originalEvent && 0 === ev.originalEvent.detail) {
                        self._releaseGuard = false;
                        return;
                    }
                    self._keepAnswer();

                    if (typeof self._onConfirm === 'function') {
                        self._onConfirm(self);
                        return;
                    }
                    self._close(true);
                });
                // A dialog that walks through steps needs this button to be "back" on the way
                // in and "close" at the start. Whoever set a step says which by handing over an
                // onCancel; without one it closes, as it always did.
                self._onCancel = options.onCancel || null;

                $cancelBtn.on('click', function () {
                    if (typeof self._onCancel === 'function') {
                        self._onCancel(self);
                        return;
                    }

                    self._close(false);
                });
                // A step that has nothing to go back to can say so and stand without the
                // button: the first of a flow offers "Close", which the cross in the header
                // already offers, and two ways out of the same dialog side by side is one too
                // many. Symmetrical with `confirm`, which could already be turned off.
                $cancelBtn.toggle(false !== options.cancel);

                // Back on the left, forward on the right - the way every step through anything
                // reads, and the way the hand expects to find them.
                $ft.append($cancelBtn, $confirmBtn);
                this._$confirm = $confirmBtn;
                this._$cancel  = $cancelBtn;
            } else {
                var $okBtn = $('<button>', { type: 'button', class: 'bbc-button bbc-button-primary' })
                    .text(options.okText || t('ok', 'OK'));
                $okBtn.on('click', function () { self._close(true); });
                $ft.append($okBtn);
            }

            $menu.append($hd, $bd, $ft);
            $overlay.append($menu);
            $('body').append($overlay);
            this._$overlay = $overlay;

            // The page behind stays where it is. Done the way the side panel does it - the
            // scrollbar's width is given back as padding, or the page jumps sideways the moment
            // it is taken away.
            var sbWidth = window.innerWidth - document.documentElement.clientWidth;
            document.body.style.setProperty('--baza-helper-confirm-scrollbar-width', sbWidth + 'px');
            $('body').addClass('bbc-confirm-open');

            $close.on('click', function () { self._close(false); });
            $overlay.on('mousedown', function (e) {
                if (e.target === $overlay[0]) self._close(false);
            });
            $(document).on('keydown.bazaHelperConfirm', function (e) {
                var $box = $overlay.find('.bbc-popup-confirm');

                // A Space pressed inside the dialog is its own: from then on a click made by the keyboard is meant.
                if (' ' === e.key && !e.repeat) self._releaseGuard = false;

                if (e.key === 'Escape') {
                    e.preventDefault();
                    e.stopPropagation();
                    self._close(false);
                    return;
                }

                // Tab stays inside the dialog.
                if (e.key === 'Tab') {
                    var $items = $box.find('button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), a[href], [tabindex]:not([tabindex="-1"])').filter(':visible');

                    if (!$items.length) return;
                    var first = $items[0];
                    var last  = $items[$items.length - 1];
                    var here  = document.activeElement;

                    if (!$box[0].contains(here)) {
                        e.preventDefault();
                        first.focus();
                    } else if (e.shiftKey && here === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && here === last) {
                        e.preventDefault();
                        first.focus();
                    }
                    return;
                }

                if (e.key !== 'Enter' || e.isComposing) return;

                var target = e.target;

                // Enter on a button or a link of the dialog does what that button does (No means no); in a text area it is a new line;
                // in a list it picks. Only Enter anywhere else answers the question the way the confirm button does.
                if ($box[0].contains(target) && $(target).is('button, a[href], textarea, select, [role="button"]')) return;

                // The page behind must not see this Enter: a focused button there would be pressed again and open the dialog again.
                e.preventDefault();
                e.stopPropagation();

                if (e.repeat) return;

                if (self._$confirm && self._$confirm.prop('disabled')) return;

                if (mode === 'confirm') {
                    self._$confirm.trigger('click');
                } else {
                    self._close(true);
                }
            });

            // The focus goes into the dialog: on the confirm button (or the OK button), so Enter and Space work at once and a screen reader reads it.
            window.setTimeout(function () {
                if (!self._$overlay) return;
                var $default = self._$confirm && !self._$confirm.prop('disabled') ? self._$confirm : self._$overlay.find('.bbc-popup-ft button').last();

                if ($default && $default.length) $default[0].focus();
            }, 0);

            // The same announcement every other popup makes, so whatever is inside gets the
            // Native fields use the shared theme UI core, including inside dialogs.
            this._dressed();

            requestAnimationFrame(function () {
                $overlay.addClass('bbc-confirm-visible');
            });

            return new Promise(function (resolve) {
                self._resolve = resolve;
            });
        },

        // Only a yes that was given here counts: a dialog dismissed, cancelled or escaped is
        // still a no, whatever the checkbox says.
        _keepAnswer: function () {
            if (this._$remember && this._$remember.prop('checked')) remember(this._rememberKey);
        },

        // Yes/No - resolves true (confirmed) or false (cancelled/dismissed).
        //
        // options.rememberKey offers "Don't ask again in this session" and, once that has been
        // ticked, answers yes without opening at all.
        confirm: function (message, options) {
            options = $.extend({ message: message }, options);

            if (remembered(options.rememberKey)) {
                // The same shape of answer the dialog gives, so no caller has to know the
                // difference between a question asked and a question already settled.
                return Promise.resolve(true);
            }

            return this._open('confirm', options);
        },

        // Single OK button - resolves true once acknowledged/dismissed.
        alert: function (message, options) {
            options = $.extend({ message: message }, options);
            return this._open('alert', options);
        },

        /* ---- what an open dialog can be told while it waits ---- */

        // Working: the message says what is being done and the buttons stand down until it is.
        // The heading, which says what is happening rather than what was asked half a minute
        // ago. `working` adds the three dots that count themselves up, so a caller does not have
        // to put an ellipsis in its own string and does not have to animate anything.
        title: function (text, working) {
            if (!this._$title) return this;

            // A string that already ends in an ellipsis and then grows dots would have six.
            var said = String(text == null ? '' : text).replace(/(\.\.\.|…)\s*$/, '');

            this._$title.text(said);

            if (working) {
                $('<span>', { class: 'bbc-confirm-title-dots' }).text('...').appendTo(this._$title);
            }

            return this;
        },

        busy: function (text, options) {
            options = options || {};

            // Whatever it is doing, the heading says so - and keeps saying so while it runs.
            if (options.title) this.title(options.title, true);

            if (this._$message) this._$message.text(text || '');

            // The plugin's own loader, where the question was. Hiding the content and leaving an
            // empty box said nothing was happening; the dialog collapsing to a title and two
            // dead buttons is not a waiting state anybody recognises.
            if (this._$content) {
                BazaHelperConfirm._undress(this._$content);
                this._$content
                    .empty()
                    .append('<div class="bbc-loader"><div class="bbc-loader-inner"><span></span><span></span><span></span></div></div>')
                    .show();
            }

            if (this._$confirm) this._$confirm.prop('disabled', true).addClass('bbc-loading');
            if (this._$cancel) this._$cancel.prop('disabled', true);
            return this;
        },

        // Done working: a new question, or an answer.
        // Rewrites the dialog that is on screen - what a caller says once it knows the answer to
        // the question it asked.
        //
        // With nothing on screen it OPENS one instead. Every line below is guarded by "if that
        // part of the dialog exists", so used to open one it used to do nothing whatsoever, in
        // silence, and the caller had no way to tell - which is exactly how the account's edit
        // menu came to open nothing at all.
        say: function (text, options) {
            options = options || {};

            if (!this._$overlay) {
                return this._open('confirm', $.extend({ message: text }, options));
            }

            // Done working: the heading stops counting dots, and says whatever this step is.
            if (options.title) {
                this.title(options.title, false);
            } else if (this._$title) {
                this._$title.find('.bbc-confirm-title-dots').remove();
            }

            if (this._$message) this._$message.text(text || '');

            if (this._$content) {
                // Whatever was in there was dressed as our own control, and a dropdown of one
                // that is open is sitting on the body: emptied without a word it would stay
                // there over the page.
                BazaHelperConfirm._undress(this._$content);
                this._$content.empty();

                if (options.content) {
                    this._$content.append(options.content).show();
                    this._dressed();
                } else {
                    this._$content.hide();
                }
            }

            if (this._$confirm) {
                this._$confirm
                    .prop('disabled', false)
                    .removeClass('bbc-loading')
                    .toggle(false !== options.confirm);

                if (options.confirmText) this._$confirm.text(options.confirmText);
                if (options.onConfirm) this._onConfirm = options.onConfirm;
            }

            if (this._$cancel) {
                this._$cancel
                    .prop('disabled', false)
                    .toggle(false !== options.cancel);

                if (options.cancelText) this._$cancel.text(options.cancelText);
            }

            // Each step says what its left-hand button does. A step that says nothing goes back
            // to closing, so a flow cannot leave a dead "back" pointing at a step it has left.
            this._onCancel = options.onCancel || null;

            return this;
        },

        // The other half of _dressed(): takes our widgets back off whatever is being thrown away,
        // so nothing they put elsewhere on the page outlives the dialog they belonged to.
        _undress: function ($where) {

            return this;
        },

        // Tells the page a popup of ours is on screen, which is what dresses the controls in it.
        _dressed: function () {
            var $menu = this._$overlay ? this._$overlay.find('.bbc-popup') : null;

            if ($menu && $menu.length) {
                $menu.trigger('baza:popup:open');
            }

            return this;
        },

        // Close it from the outside, with whatever answer the caller reached.
        finish: function (result) {
            this._close(result);
        },

        _close: function (result) {
            var resolve = this._resolve;
            this._teardown();
            if (resolve) resolve(result);
        },

        _teardown: function () {
            $(document).off('keydown.bazaHelperConfirm');
            var opener = this._opener;
            this._opener = null;
            // Given back after the key that closed the dialog has finished, or its default action would reach the opener once more.
            if (opener && document.contains(opener) && 'function' === typeof opener.focus) {
                window.setTimeout(function () { opener.focus(); }, 0);
            }
            $('body').removeClass('bbc-confirm-open');
            document.body.style.removeProperty('--baza-helper-confirm-scrollbar-width');
            this._$title    = null;
            this._$message  = null;
            this._$content  = null;
            this._$confirm  = null;
            this._$cancel   = null;
            this._onConfirm = null;
            this._onCancel  = null;
            if (this._$overlay) {
                this._undress(this._$overlay);
                this._$overlay.remove();
            }
            this._$overlay = null;
            this._resolve = null;
        },
    };

    window.BazaHelperConfirm = BazaHelperConfirm;

    // A link that asks first (data-baza-confirm): the plugin's own dialog, then the link goes on.
    document.addEventListener('click', function (event) {
        var link = event.target.closest && event.target.closest('a[data-baza-confirm]');
        if (!link || event.defaultPrevented) return;
        event.preventDefault();
        window.BazaHelperAsk(link.getAttribute('data-baza-confirm')).then(function (yes) { if (yes) window.location.href = link.href; });
    });

    // Asks in the plugin's own dialog. An empty message needs no answer; without the dialog nothing is confirmed, so nothing is done.
    window.BazaHelperAsk = function (message) {
        if (!message) return Promise.resolve(true);
        return window.BazaHelperConfirm && BazaHelperConfirm.confirm ? Promise.resolve(BazaHelperConfirm.confirm(message)) : Promise.resolve(false);
    };

}(jQuery));
