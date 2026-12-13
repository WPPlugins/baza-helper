(function ($) {
    'use strict';
    var cfg = window.bazaHelperMediaReplace || {}, t = cfg.i18n || {};

    function status($box, text, isError) {
        $box.find('.baza-helper-replace-status').text(text || '').toggleClass('is-error', !!isError);
    }
    // Shows the changed file everywhere at once (used by Replace, Compress and the WebP / AVIF tool): the model of the media modal and library grid,
    // every picture on the page that shows one of its sizes, and the block editor's copy of the media item (the featured image in the sidebar).
    // The server tells the new addresses with the time of the change (`?v=`), so the browser does not take the old picture from its cache.
    function visuals(id, url) {
        var stamp = Date.now();
        function bust(u) { return u ? String(u).split('?')[0] + '?v=' + stamp : u; }
        function show(addresses) {
            var bases = {};
            addresses.forEach(function (a) { if (a) bases[String(a).split('?')[0]] = String(a); });
            $('img').each(function () {
                var base = (this.getAttribute('src') || '').split('?')[0];
                if (bases[base]) {
                    $(this).removeAttr('srcset sizes').attr('src', bases[base].indexOf('?') > -1 ? bases[base] : bust(base));
                }
            });
        }
        var first = [url];
        if (window.wp && wp.media && wp.media.attachment) {
            var model = wp.media.attachment(id);
            if (model && model.fetch) {
                model.fetch().always(function () {
                    var a = model.toJSON(), list = [a.url], sizes = $.extend(true, {}, a.sizes || {}), changed = false;
                    Object.keys(sizes).forEach(function (k) { list.push(sizes[k].url); });
                    // If the server's addresses carry no version yet, add ours.
                    if (a.url && a.url.indexOf('v=') === -1) {
                        Object.keys(sizes).forEach(function (k) { sizes[k].url = bust(sizes[k].url); });
                        model.set({ url: bust(a.url), sizes: sizes });
                        changed = true;
                    }
                    show(changed ? [model.get('url')].concat(Object.keys(model.get('sizes') || {}).map(function (k) { return model.get('sizes')[k].url; })) : list);
                });
            }
        }
        // The block editor keeps its own copy of the media item (the featured image, an image block).
        try {
            if (window.wp && wp.data && wp.data.dispatch) {
                var core = wp.data.dispatch('core');
                if (core && core.invalidateResolution) {
                    core.invalidateResolution('getMedia', [id]);
                    core.invalidateResolution('getMedia', [id, { context: 'view' }]);
                    if (wp.data.select('core').getMedia) wp.data.select('core').getMedia(id);
                }
            }
        } catch (e) { /* the editor is not here */ }
        show(first);
    }
    window.BazaHelperMediaRefresh = { visuals: visuals };

    function refresh($box, data) {
        var id = data.id;
        visuals(id, data.url);
        // The big picture, found by where it sits (the new file may have a different name, so it cannot be found by its address).
        // The cache-busting query makes the browser load the new file at once; any srcset of the old sizes is dropped.
        $('.wp_attachment_image img, #attachment_content img.thumbnail, .attachment-media-view img, .details-image, img.thumbnail').each(function () {
            $(this).removeAttr('srcset sizes').attr('src', data.url);
        });
        // Anything else that still shows the old address (same file name).
        $('img').filter(function () { return (this.getAttribute('src') || '').split('?')[0] === data.url.split('?')[0]; }).attr('src', data.url);
        // The facts beside it: address, file name, size and dimensions.
        var name = data.url.split('?')[0].split('/').pop();
        $('#attachment_url, .attachment-details input[data-setting="url"]').val(data.url.split('?')[0]);
        $('.misc-pub-filename strong').text(name);
        $('.misc-pub-filetype strong').text((name.split('.').pop() || '').toUpperCase().replace('JPEG', 'JPG'));
        $('.misc-pub-filesize strong').text(data.size);
        $('.misc-pub-dimensions strong, .misc-pub-dimensions span').text(data.width + ' by ' + data.height + ' pixels');
        $('.misc-pub-dimensions').contents().filter(function () { return this.nodeType === 3; }).each(function () { this.nodeValue = this.nodeValue.replace(/\d+\s*by\s*\d+\s*pixels/, data.width + ' by ' + data.height + ' pixels'); });
    }
    function upload($box, file) {
        if (cfg.max && file.size > cfg.max) { status($box, t.tooBig, true); return; }
        var form = new FormData();
        form.append('action', 'baza_helper_media_replace');
        form.append('nonce', cfg.nonce);
        form.append('id', $box.data('id'));
        form.append('file', file);
        $box.addClass('is-busy').find('button').prop('disabled', true);
        status($box, t.busy, false);
        $.ajax({ url: cfg.ajaxUrl, method: 'POST', data: form, processData: false, contentType: false }).done(function (response) {
            if (!response || !response.success) { status($box, (response && response.data && response.data.message) || t.failed, true); return; }
            var d = response.data, parts = [t.done, d.width + ' x ' + d.height + ', ' + d.size];
            if (d.links) parts.push((t.links || '').replace('%d', d.links));
            if (d.formats) parts.push(t.formats);
            status($box, parts.join(' '), false);
            refresh($box, d);
        }).fail(function (xhr) {
            status($box, (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || t.failed, true);
        }).always(function () {
            $box.removeClass('is-busy').find('button').prop('disabled', false);
        });
    }

    $(document).on('click', '.baza-helper-formats-run', function () {
        var $btn = $(this), $box = $btn.closest('.baza-helper-formats');
        $box.addClass('is-busy').find('button').prop('disabled', true);
        status($box, t.fmtBusy, false);
        $.post(cfg.ajaxUrl, { action: 'baza_helper_media_formats', nonce: cfg.nonce, id: $box.data('id'), force: $btn.data('force') ? 1 : 0 }).done(function (response) {
            if (!response || !response.success) { status($box, (response && response.data && response.data.message) || t.failed, true); return; }
            var d = response.data;
            var text = d.generated ? (t.fmtDone || '').replace('%1$s', d.generated).replace('%2$s', d.saved_text) : t.fmtNone;
            if (d.failed && d.errors && d.errors.length) text += ' ' + d.errors.join(' ');
            if (!d.failed && d.state) text = d.state;
            status($box, text, !!d.failed);
            visuals($box.data('id'), '');
        }).fail(function (xhr) {
            var message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
            if (message) { status($box, message, true); done(); return; }
            // The connection was cut (a host or proxy time limit) but the server goes on: ask until it has finished, then show what exists.
            status($box, t.fmtBusy, false);
            $box.data('pending', true);
            var tries = 0, poll = function () {
                $.post(cfg.ajaxUrl, { action: 'baza_helper_media_formats_state', nonce: cfg.nonce, id: $box.data('id') }).done(function (r) {
                    var d = r && r.success ? r.data : null;
                    if (d && !d.running) { status($box, d.state || t.fmtNone, !d.state); visuals($box.data('id'), ''); done(); return; }
                    if (++tries < 60) { setTimeout(poll, 5000); } else { status($box, t.failed, true); done(); }
                }).fail(function () {
                    if (++tries < 60) { setTimeout(poll, 5000); } else { status($box, t.failed, true); done(); }
                });
            };
            setTimeout(poll, 4000);
            return;
        }).always(function () {
            if (!$box.data('pending')) done();
        });
        function done() { $box.data('pending', false).removeClass('is-busy').find('button').prop('disabled', false); }
    });
    $(document).on('click', '.baza-helper-replace-pick', function () {
        $(this).closest('.baza-helper-replace').find('.baza-helper-replace-file').trigger('click');
    });
    $(document).on('change', '.baza-helper-replace-file', function () {
        var $box = $(this).closest('.baza-helper-replace');
        if (this.files[0]) upload($box, this.files[0]);
        this.value = '';
    });
    $(document).on('dragover dragenter', '.baza-helper-replace', function (e) { e.preventDefault(); $(this).addClass('is-over'); });
    $(document).on('dragleave drop', '.baza-helper-replace', function (e) { e.preventDefault(); $(this).removeClass('is-over'); });
    $(document).on('drop', '.baza-helper-replace', function (e) {
        var files = e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files;
        if (files && files[0]) upload($(this), files[0]);
    });
})(jQuery);
