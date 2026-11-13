/**
 * Theme Settings screen.
 *
 * A few small things this page needs that the calendar plugin's own admin.css gives it the
 * look of, but not the behaviour of, since its admin.js is not loaded here (a big,
 * plugin-specific file this page has no other use for): the inner tabs' click-to-switch, the
 * color pickers, the [data-title] hover tooltip, and the logo uploader - each ported from the
 * plugin's own admin.js rather than reinvented, so they behave exactly the same way an admin
 * already used to the plugin's screens expects.
 */
(function ($) {
    'use strict';

    // ─────────────────────────────────────────────────────────────────────
    // Textarea autogrow - ported from the plugin's assets/js/admin/admin.js
    // ─────────────────────────────────────────────────────────────────────

    function initTextareaAutogrow(selector = 'textarea', options = {}) {
        const settings = $.extend({ minHeight: 50, maxHeight: 500, debounceTime: 50 }, options);

        $(selector).each(function () {
            const $textarea = $(this);
            if ($textarea.data('autogrow-init')) return;

            const element = $textarea[0];

            $textarea.css({ 'overflow-y': 'hidden', 'resize': 'none', 'box-sizing': 'border-box' });

            // A box that is not on screen yet measures as nothing at all. Nothing is measured
            // until the box is actually laid out - a tab shown later still grows correctly the
            // first time it is actually visible.
            const isLaidOut = () => element.offsetWidth > 0 && null !== element.offsetParent;

            const adjustHeight = function () {
                if (!isLaidOut()) return;

                $textarea.css('height', 'auto');

                // Measured every time rather than remembered from the first look: what the box
                // holds now is what decides its height, so it grows and shrinks with the text.
                const h = Math.min(Math.max(element.scrollHeight, settings.minHeight), settings.maxHeight);

                $textarea.css({ 'height': h + 'px', 'overflow-y': h >= settings.maxHeight ? 'auto' : 'hidden' });
            };

            let debounceTimer;
            const debouncedAdjust = () => { clearTimeout(debounceTimer); debounceTimer = setTimeout(adjustHeight, settings.debounceTime); };

            $textarea
                .on('input keyup', debouncedAdjust)
                .on('paste cut', () => setTimeout(adjustHeight, 10));

            // The box being laid out for the first time, a tab shown, the window resized - all
            // of them reach the element as a width change. Only the width is acted on, so
            // setting the height here cannot start a loop.
            let lastWidth = element.offsetWidth;

            if (window.ResizeObserver) {
                new ResizeObserver(() => {
                    const w = element.offsetWidth;
                    if (w === lastWidth) return;
                    lastWidth = w;
                    adjustHeight();
                }).observe(element);
            } else {
                $(window).on('resize.autogrow', () => {
                    const w = element.offsetWidth;
                    if (w !== lastWidth) { lastWidth = w; adjustHeight(); }
                });
            }

            adjustHeight();
            $textarea.data('autogrow-init', true);
        });
    }

    // ─────────────────────────────────────────────────────────────────────
    // Tooltip (data-title) - ported from the plugin's assets/js/admin/admin.js
    // ─────────────────────────────────────────────────────────────────────

    function initTooltip(container, selector, options) {
        const settings = $.extend({
            tooltipClass: 'bbc-tooltip',
            titleClass: 'bbc-tooltip-title',
            offset: 20,
            onShow: function () { },
            onHide: function () { },
        }, options);

        const $tooltip = $('<div>', { class: settings.tooltipClass })
            .append(`<div class="${settings.titleClass}"></div>`)
            .appendTo('body');

        function updatePosition(e) {
            const winWidth = $(window).width();
            const winHeight = $(window).height();
            const tooltipWidth = $tooltip.outerWidth();
            const tooltipHeight = $tooltip.outerHeight();

            let left = e.pageX + settings.offset;
            let top = e.pageY + settings.offset;

            if (left + tooltipWidth > winWidth) {
                left = e.pageX - tooltipWidth - settings.offset;
            }

            if (top + tooltipHeight > winHeight) {
                top = e.pageY - tooltipHeight - settings.offset;
            }

            if (left < 0) left = settings.offset;
            if (top < 0) top = settings.offset;

            $tooltip.css({ left: left, top: top });
        }

        const $container = $(container && $(container).length ? container : document);

        function isMobile() {
            return window.innerWidth <= 991;
        }

        let shownFor = null;

        $container.on('mouseenter', selector, function (e) {
            if (isMobile()) return;

            const $el = $(this);
            const title = $el.data('title');
            if (!title) return;

            shownFor = this;
            $tooltip.find(`.${settings.titleClass}`).text(title);

            $tooltip.addClass('is-visible');
            updatePosition(e);

            settings.onShow.call(this);
        });

        $container.on('baza:title:changed', selector, function () {
            if (isMobile() || this !== shownFor || !$tooltip.hasClass('is-visible')) return;

            $tooltip.find(`.${settings.titleClass}`).text($(this).data('title') || '');
        });

        $container.on('mousemove', selector, function (e) {
            if (isMobile()) return;
            updatePosition(e);
        });

        $container.on('mouseleave', selector, function () {
            if (isMobile()) return;
            shownFor = null;
            $tooltip.removeClass('is-visible');
            settings.onHide.call(this);
        });
    }

    // ─────────────────────────────────────────────────────────────────────
    // The page's own Save button - AJAX, no page reload, the same shape as
    // the plugin's own General Settings screen (initGeneralSettingsSubmission()
    // in admin.js): a FormData post to wp_ajax_baza_helper_save_settings (see
    // inc/theme-settings.php), a BazaHelperNotification for the result, and Ctrl/Cmd+S
    // as a shortcut for the same submit.
    // ─────────────────────────────────────────────────────────────────────

    function initSettingsSubmission() {
        var cfg = window.bazaHelperSettingsSave || {};
        var $form = $('#baza-helper-settings-form');
        if (!$form.length) return;

        // Shortcut hint in the platform's own words: Command on a Mac, Ctrl elsewhere.
        var platform = (navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || '';
        if (/mac|iphone|ipad/i.test(platform)) {
            $('.baza-helper-shortcut').text('\u2318\u00a0S');
        }


        function say(message, isError) {
            BazaHelperNotice(message, isError);
        }

        // The browser's own check of a form stops a click on the button silently when a field is invalid (and shows nothing for a field that is out of
        // sight), while Ctrl/Cmd+S skips it: so the button did nothing and the shortcut saved. The check is ours: same path for both, and it names the field.
        $form.attr('novalidate', 'novalidate');

        function invalidField() {
            var bad = null;
            $form.find('.bbc-inner-tab-content.is-active :input[name]').each(function () {
                if (this.willValidate && !this.checkValidity()) { bad = this; return false; }
            });
            return bad;
        }

        $(document).on('keydown', function (e) {
            var code = e.code || (e.originalEvent && e.originalEvent.code);
            var saveKey = code === 'KeyS' || String(e.key || '').toLowerCase() === 's';
            if ((e.ctrlKey || e.metaKey) && !e.altKey && saveKey) {
                e.preventDefault();
                if (e.repeat || (e.originalEvent && e.originalEvent.repeat)) return;
                $form.trigger('submit');
            }
        });

        // Enter in a search or filter box is not a request to save. A box that is no setting (a search field, a field with no name, a field of a tab that
        // saves nothing) never sends the form; a setting field and the Save button keep Enter as they were.
        $form.on('keydown', 'input:not([type="submit"], [type="button"], [type="reset"], [type="image"], [type="checkbox"], [type="radio"], [type="file"])', function (e) {
            if (e.key !== 'Enter') return;
            var $field = $(this);
            if ($field.is('[type="search"]') || !$field.attr('name') || $field.closest('.baza-helper-search, [data-no-save]').length) e.preventDefault();
        });

        $form.on('submit', function (e) {
            e.preventDefault();
            if ($form.find('[data-theme-media-upload][aria-busy="true"]').length) { say(cfg.saving); return; }

            var bad = invalidField();
            if (bad) {
                var label = bad.id ? $form.find('label[for="' + bad.id + '"]').first().text() : '';
                if (bad.scrollIntoView) bad.scrollIntoView({ block: 'center' });
                bad.focus();
                say((label ? label + ': ' : '') + (bad.validationMessage || cfg.error || ''), true);
                return;
            }

            var $siteTool = $form.find('.bbc-inner-tab-content.is-active [data-site-tools-section]');
            if ($siteTool.length && window.BazaHelperSiteTools) { BazaHelperSiteTools.save($siteTool.data('site-tools-section')); return; }

            if ($('#baza-helper-panel-image-formats').hasClass('is-active') && window.BazaHelperImages) { BazaHelperImages.save(); return; }
            if ($('#baza-helper-panel-optimization').hasClass('is-active') && window.BazaHelperCache) { BazaHelperCache.save(); return; }
            if ($('#baza-helper-panel-internal-links').hasClass('is-active') && window.BazaHelperInternalLinks) { BazaHelperInternalLinks.save(); return; }
            if ($('#baza-helper-panel-search-insights').hasClass('is-active') && window.BazaHelperSearchInsights) { BazaHelperSearchInsights.save(); return; }

            if ($('#baza-helper-menu-builder').is(':visible')) {
                $('#baza-helper-menu-builder').trigger('baza-helper-menu-save');
                return;
            }

            // Analytics & Verification and the Cookie banner post their own fields (baza_helper_landing_settings[...]) to their own endpoint.
            var trackingPanel = ['analytics', 'cookies'].filter(function (key) { return $('#baza-helper-panel-' + key).hasClass('is-active'); })[0];
            if (trackingPanel) {
                var $panel = $('#baza-helper-panel-' + trackingPanel);
                var invalid = $panel.find(':input[name]').toArray().find(function (field) { return !field.disabled && field.willValidate && !field.checkValidity(); });
                if (invalid) { invalid.reportValidity(); return; }
                var $button = $form.find('input[type="submit"]');
                if ($button.prop('disabled')) return;
                var label = $button.val();
                $button.prop('disabled', true).val(cfg.saving || 'Saving…');
                say(cfg.saving || 'Saving…', false);
                var data = new FormData();
                $panel.find(':input[name]').each(function () {
                    if (this.disabled || ((this.type === 'checkbox' || this.type === 'radio') && !this.checked)) return;
                    data.append(this.name, this.value);
                });
                data.append('action', 'baza_helper_save_tracking');
                data.append('nonce', cfg.nonce);
                $.ajax({ type: 'POST', url: cfg.ajaxUrl, data: data, processData: false, contentType: false, cache: false })
                    .done(function (response) {
                        if (response && response.success) say((response.data && response.data.message) || cfg.saved, false);
                        else say((response && response.data && response.data.message) || cfg.saveError, true);
                    })
                    .fail(function (xhr) { say((xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || cfg.saveError, true); })
                    .always(function () { $button.prop('disabled', false).val(label); });
                return;
            }

            // Every other section saves itself; nothing else on this screen posts a form.
        });
    }

    function initSocialLinks() {
        var mount = document.getElementById('baza-helper-social-rows');
        var template = document.getElementById('baza-helper-social-template');
        var add = document.getElementById('baza-helper-social-add');
        if (!mount || !template || !add) return;
        var iconFrame = null;
        var iconRow = null;
        var iconButton = null;
        var builtinIcons = window.bazaHelperSocialIcons || {};
        function renderIcon(row) {
            var field = row.querySelector('[data-social-icon-id]');
            var platform = row.querySelector('select').value;
            var url = Number(field.value) ? field.dataset.iconUrl : (builtinIcons[platform] || '');
            var preview = row.querySelector('[data-social-icon-preview]');
            var current = preview.querySelector('img');
            if (url && (!current || current.getAttribute('src') !== url)) {
                var image = document.createElement('img');
                image.src = url;
                image.alt = '';
                image.width = 28;
                image.height = 28;
                preview.replaceChildren(image);
            } else if (!url && current) preview.replaceChildren();
            preview.hidden = !url;
            row.querySelector('[data-social-action="clear-icon"]').hidden = !Number(field.value);
        }
        function setIcon(row, id, url) {
            var field = row.querySelector('[data-social-icon-id]');
            field.value = id || 0;
            field.dataset.iconUrl = id && url ? url : '';
            renderIcon(row);
        }
        function refresh() {
            Array.from(mount.children).forEach(function (row, index, rows) {
                row.querySelectorAll('[name]').forEach(function (input) { input.name = input.name.replace(/\[social_links\]\[[^\]]+\]/, '[social_links][' + index + ']'); });
                var network = row.querySelector('select');
                var url = row.querySelector('input[type="url"]');
                var label = row.querySelector('input[type="text"]');
                label.required = network.value === 'other' && url.value.trim() !== '';
                url.required = label.value.trim() !== '';
                row.querySelector('[data-social-action="up"]').disabled = index === 0;
                row.querySelector('[data-social-action="down"]').disabled = index === rows.length - 1;
                renderIcon(row);
            });
            document.getElementById('baza-helper-social-empty').hidden = mount.children.length > 0;
            add.disabled = mount.children.length >= 20;
        }
        var sequence = mount.children.length;
        add.addEventListener('click', function () {
            if (mount.children.length >= 20) return;
            var temporary = document.createElement('template');
            temporary.innerHTML = template.innerHTML.replaceAll('__index__', 'new-' + (++sequence));
            mount.appendChild(temporary.content); refresh();
            mount.lastElementChild.querySelector('select').focus();
        });
        mount.addEventListener('input', function (event) { refresh(); if (event.target.checkValidity()) event.target.removeAttribute('aria-invalid'); });
        mount.addEventListener('change', refresh);
        mount.addEventListener('click', function (event) {
            var button = event.target.closest('[data-social-action]');
            if (!button) return;
            var row = button.closest('.baza-helper-social-row');
            if (button.dataset.socialAction === 'choose-icon') {
                // The one picture picker of the plugin (assets/js/admin/media-field.js), for SVG pictures only.
                var label = button.textContent.trim();
                BazaHelperMediaField.pick({ title: label, button: label, mimes: ['image/svg+xml'] }).then(function (attachment) {
                    if (!attachment || !row.isConnected || attachment.mime !== 'image/svg+xml' || !attachment.url) return;
                    setIcon(row, attachment.id, attachment.url);
                    if (button.isConnected) button.focus();
                });
                return;
            }
            if (button.dataset.socialAction === 'clear-icon') {
                setIcon(row, 0, '');
                row.querySelector('[data-social-action="choose-icon"]').focus();
                return;
            }
            if (button.dataset.socialAction === 'up' && row.previousElementSibling) mount.insertBefore(row, row.previousElementSibling);
            if (button.dataset.socialAction === 'down' && row.nextElementSibling) mount.insertBefore(row.nextElementSibling, row);
            if (button.dataset.socialAction === 'remove') { row.remove(); add.focus(); }
            refresh();
        });
        refresh();
    }

    $(function () {
        initSocialLinks();
        if (window.Coloris) {
            // Same Coloris options and BBC admin.css skin as bbc-admin-utils.js.
            // Theme values are hex: do not offer alpha values that PHP would discard.
            var probe = document.createElement('span');
            probe.style.cssText = 'position:absolute;visibility:hidden';
            document.body.appendChild(probe);
            var palette = [];
            ['var(--baza-helper-color)', 'var(--baza-helper-ui-color-primary)', 'var(--baza-helper-ui-color-secondary)',
                'var(--baza-helper-ui-color-tertiary)', 'var(--baza-helper-ui-booked-color)', 'var(--baza-helper-ui-reject-color)',
                'var(--baza-helper-ui-color-success)', 'var(--baza-helper-ui-color-ending-soon)', '#f4f4f4', '#e4e4e4'].forEach(function (value) {
                probe.style.color = 'rgb(1, 2, 3)'; probe.style.color = value;
                var color = getComputedStyle(probe).color;
                if (color === 'rgb(1, 2, 3)') return;
                var parts = color.match(/\d+(\.\d+)?/g) || [];
                if (parts.length < 3) return;
                var hex = '#' + parts.slice(0, 3).map(function (part) { return ('0' + Math.round(Number(part)).toString(16)).slice(-2); }).join('');
                if (palette.indexOf(hex) === -1) palette.push(hex);
            });
            probe.remove();
            Coloris({ el: '.baza-helper-settings-page .color-picker', wrap: true,
                alpha: false, format: 'hex', margin: 6, focusInput: false,
                swatches: palette,
                clearButton: { show: true, label: (window.bazaHelperI18n || {}).clear || 'Clear' },
                closeButton: true, closeLabel: (window.bazaHelperI18n || {}).close || 'Close' });
            window.BazaHelperInitColors = function ($scope) {
                Coloris.wrap('.baza-helper-settings-page .color-picker');
                $scope.find('.clr-field > button').each(function () {
                    var input = $(this).siblings('input')[0];
                    if (input) $(this).attr('aria-label', input.getAttribute('aria-label') || $('label[for="' + input.id + '"]').text());
                });
            };
            BazaHelperInitColors($('body.baza-helper-settings-page'));
        } else if ($.fn.wpColorPicker) {
            $('.baza-helper-color-picker').wpColorPicker();
        }


        initTooltip($('body.baza-helper-settings-page'), '[data-title]');
        initTextareaAutogrow();
        initSettingsSubmission();

        $(document).on('keydown.bazaHelperTabs', '.baza-helper-tabs [role="tab"]', function (event) {
            var keys = ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'];
            if (keys.indexOf(event.key) === -1) return;
            event.preventDefault();
            var $tabs = $(this).closest('[role="tablist"]').find('[role="tab"]');
            var index = $tabs.index(this);
            if (event.key === 'Home') index = 0;
            else if (event.key === 'End') index = $tabs.length - 1;
            else index = (index + (event.key === 'ArrowLeft' || event.key === 'ArrowUp' ? -1 : 1) + $tabs.length) % $tabs.length;
            $tabs.eq(index).trigger('click').trigger('focus');
        });

        // A token button (tab-footer.php's own "+ Year" / "+ Site name") - inserted at the
        // cursor if the field still has focus there, appended at the end otherwise (a click
        // moves focus to the button itself, so the field's own selection is read first, before
        // that happens).
        $(document).on('click', '.baza-helper-token-insert', function () {
            var $button = $(this);
            var field = document.getElementById($button.data('target'));
            var token = $button.data('token');
            if (!field || !token) return;

            var start = typeof field.selectionStart === 'number' ? field.selectionStart : field.value.length;
            var end = typeof field.selectionEnd === 'number' ? field.selectionEnd : field.value.length;
            var value = field.value;

            field.value = value.slice(0, start) + token + value.slice(end);
            field.focus();
            field.selectionStart = field.selectionEnd = start + token.length;
            $(field).trigger('input');
        });

        // The tabs a person opens decide the order of the side menu (MenuUsage): a tab counts when it has stayed open for two seconds (not when
        // it was only passed on the way to another), once for every time the page is open. Nothing is shown and nothing is waited for.
        var counted = {};
        function countOpening(section) {
            var nav = document.getElementById('baza-helper-nav-list');
            var nonce = nav && nav.getAttribute('data-usage-nonce');
            if (!section || !nonce || counted[section] || !window.ajaxurl || !window.fetch) return;
            window.setTimeout(function () {
                var current = document.querySelector('.bbc-inner-tab.is-active');
                if (counted[section] || !current || current.getAttribute('data-inner-tab') !== section || document.hidden) return;
                counted[section] = true;
                var body = new URLSearchParams();
                body.append('action', 'baza_helper_tab_open');
                body.append('nonce', nonce);
                body.append('tab', section);
                window.fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body, keepalive: true }).catch(function () { /* the order is only a courtesy */ });
            }, 2000);
        }
        var first = document.querySelector('.bbc-inner-tab.is-active');
        if (first) countOpening(first.getAttribute('data-inner-tab'));

        $(document).on('click', '.bbc-inner-tab', function (e) {
            e.preventDefault();

            var $link = $(this);
            var section = $link.data('inner-tab');
            var $nav = $link.closest('.bbc-inner-tabs-nav');
            var $group = $link.closest('.bbc-inner-tabs');

            $nav.find('.bbc-inner-tab').removeClass('is-active').attr({ 'aria-selected': 'false', tabindex: '-1' });
            $link.addClass('is-active').attr({ 'aria-selected': 'true', tabindex: '0' });

            $group.find('> .bbc-inner-tabs-panels > .bbc-inner-tab-content').removeClass('is-active');
            $group.find('> .bbc-inner-tabs-panels > .bbc-inner-tab-content[data-inner-tab="' + section + '"]').addClass('is-active');

            document.dispatchEvent(new CustomEvent('baza:settings-tab', { detail: { section: section } }));
            countOpening(section);

            if (window.history && window.history.replaceState) {
                var url = new URL(window.location.href);
                url.searchParams.set('section', section);
                window.history.replaceState(null, '', url);
            }
        });
    });
})(jQuery);
