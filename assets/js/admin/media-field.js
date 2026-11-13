/**
 * The one place that picks and uploads pictures for the admin screens of the plugin.
 *
 *  - BazaHelperMediaField.pick( options ) opens the WordPress media library (choose or upload) and answers a Promise with the attachment (the JSON of
 *    the library) or null when the person closes it. The rules are checked here for every caller: the types that are allowed, the smallest size in
 *    pixels, the largest file. A picture that breaks a rule is refused with the reason and the library stays open.
 *  - A field (`[data-baza-media-field]`, markup of baza_helper_media_field() in PHP) is a drop zone with a preview, the file name and size, Choose or
 *    Replace, Remove. A file dropped on it goes to the media library at once (the same endpoint as the library's own uploader), the rules are checked
 *    before it is sent. It keeps the attachment id (store "id") or the address (store "url") in its hidden input and tells the form: `input`,
 *    `change` and the page's `baza-helper:dirty`.
 *
 * Options (the field reads them from its data attribute, `pick()` takes them directly): mimes (array of "image/png" or "image/*"), minWidth, minHeight,
 * maxBytes, title, button, previewSize (a registered image size, "medium" by default), store ("id" or "url").
 */
(function () {
    'use strict';
    if (window.BazaHelperMediaField) return;
    var cfg = window.bazaHelperMedia || {}, t = cfg.i18n || {};
    var frames = {};

    function notify(message, isError) {
        if (window.BazaHelperNotice) window.BazaHelperNotice(message, !!isError);
        else if (window.BazaHelperToast) window.BazaHelperToast.show(message, { type: isError ? 'error' : 'success' });
    }
    function fmt(text) {
        var args = Array.prototype.slice.call(arguments, 1), i = 0;
        return String(text || '').replace(/%(\d+\$)?[sd]/g, function (m, pos) { return args[pos ? parseInt(pos, 10) - 1 : i++]; });
    }
    function size(bytes) {
        if (bytes >= 1048576) return (Math.round(bytes / 104857.6) / 10) + ' MB';
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }
    function kinds(mimes) {
        return (mimes || []).map(function (m) { return String(m).replace('image/', '').replace('svg+xml', 'SVG').replace('jpeg', 'JPG').toUpperCase(); }).join(', ');
    }
    function allowed(mime, list) {
        if (!list || !list.length) return true;
        return list.some(function (item) { return item === mime || (/\/\*$/.test(item) && mime.indexOf(item.slice(0, -1)) === 0); });
    }
    // The type the library filters by: all pictures, or one exact type.
    function libraryType(list) {
        if (!list || !list.length) return 'image';
        var exact = list.filter(function (m) { return !/\/\*$/.test(m); });
        return exact.length === 1 && list.length === 1 ? exact[0] : 'image';
    }

    // What is wrong with a picture (an attachment of the library, or a file with its measured size): '' when it is fine.
    function problem(info, o) {
        if (!allowed(info.mime, o.mimes)) return fmt(t.type, kinds(o.mimes));
        if (o.maxBytes && info.bytes && info.bytes > o.maxBytes) return fmt(t.large, size(info.bytes), size(o.maxBytes));
        if ((o.minWidth || o.minHeight) && info.width && info.height && (info.width < (o.minWidth || 0) || info.height < (o.minHeight || 0))) {
            return fmt(t.small, info.width, info.height, o.minWidth || 0, o.minHeight || 0);
        }
        return '';
    }
    function ofAttachment(att) { return { mime: att.mime || '', bytes: att.filesizeInBytes || 0, width: att.width || 0, height: att.height || 0 }; }

    function pick(o) {
        o = o || {};
        return new Promise(function (resolve) {
            if (!window.wp || !wp.media) { notify(t.noLibrary || 'The media library is not available.', true); resolve(null); return; }
            var type = libraryType(o.mimes), key = [o.title, o.button, type].join('|');
            var frame = frames[key] || (frames[key] = wp.media({ title: o.title || '', button: { text: o.button || '' }, library: { type: type }, multiple: false }));
            var done = false;
            frame.off('select.bazaMf close.bazaMf');
            frame.on('select.bazaMf', function () {
                var model = frame.state().get('selection').first(), att = model && model.toJSON();
                if (!att) return;
                var bad = problem(ofAttachment(att), o);
                if (bad) { notify(bad, true); frame.open(); return; }
                done = true;
                resolve(att);
            });
            frame.on('close.bazaMf', function () { window.setTimeout(function () { if (!done) { done = true; resolve(null); } }, 0); });
            frame.open();
        });
    }

    // The size of a picture file before it is sent (SVG has none to read: it is let through, the server cleans it).
    function measure(file) {
        return new Promise(function (resolve) {
            if (!/^image\//.test(file.type) || file.type === 'image/svg+xml' || !window.URL) { resolve({ width: 0, height: 0 }); return; }
            var url = URL.createObjectURL(file), img = new Image();
            img.onload = function () { URL.revokeObjectURL(url); resolve({ width: img.naturalWidth, height: img.naturalHeight }); };
            img.onerror = function () { URL.revokeObjectURL(url); resolve({ width: 0, height: 0 }); };
            img.src = url;
        });
    }

    // A file to the media library through the endpoint WordPress's own uploader uses (its nonce and folder come with wp_enqueue_media()).
    function upload(file, o) {
        var defaults = window._wpPluploadSettings && window._wpPluploadSettings.defaults;
        if (!defaults || !defaults.url) return Promise.reject(new Error(t.noUpload || 'The upload is not available here.'));
        return measure(file).then(function (dims) {
            var bad = problem({ mime: file.type, bytes: file.size, width: dims.width, height: dims.height }, o);
            if (bad) throw new Error(bad);
            var body = new FormData(), params = defaults.multipart_params || {};
            Object.keys(params).forEach(function (name) { body.append(name, params[name]); });
            body.set('action', 'upload-attachment');
            body.append('name', file.name);
            body.append('async-upload', file, file.name);
            return fetch(defaults.url, { method: 'POST', body: body, credentials: 'same-origin' });
        }).then(function (response) { return response.json(); }).then(function (json) {
            if (!json || !json.success) throw new Error((json && json.data && json.data.message) || t.failed || 'The upload failed.');
            return json.data;
        });
    }

    function Field(root) {
        var self = this;
        this.root = root;
        this.o = {};
        try { this.o = JSON.parse(root.getAttribute('data-baza-media-field') || '{}') || {}; } catch (error) { this.o = {}; }
        this.o.title = this.o.title || t.title;
        this.o.button = this.o.button || t.use;
        this.input = root.querySelector('.baza-helper-mf-value');
        this.drop = root.querySelector('.baza-helper-mf-drop');
        this.preview = root.querySelector('.baza-helper-mf-preview');
        this.name = root.querySelector('.baza-helper-mf-name');
        this.meta = root.querySelector('.baza-helper-mf-meta');
        this.choose = root.querySelector('[data-mf="choose"]');
        this.remove = root.querySelector('[data-mf="remove"]');
        this.busy = false;
        if (!this.input || !this.drop) return;

        function open() { if (!self.busy) self.open(); }
        this.drop.addEventListener('click', function (event) { event.preventDefault(); open(); });
        this.drop.addEventListener('keydown', function (event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); open(); } });
        if (this.choose) this.choose.addEventListener('click', open);
        if (this.remove) this.remove.addEventListener('click', function () { if (!self.busy) self.set(null); });

        ['dragenter', 'dragover'].forEach(function (name) {
            root.addEventListener(name, function (event) { event.preventDefault(); if (!self.busy) root.classList.add('is-dragging'); });
        });
        ['dragleave', 'dragend'].forEach(function (name) {
            root.addEventListener(name, function (event) { if (event.relatedTarget && root.contains(event.relatedTarget)) return; root.classList.remove('is-dragging'); });
        });
        root.addEventListener('drop', function (event) {
            event.preventDefault();
            root.classList.remove('is-dragging');
            var file = event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files[0];
            if (file && !self.busy) self.send(file);
        });
        // The add screen of terms empties its form after a term is added: the picture goes with it.
        var form = root.closest('form');
        if (form) form.addEventListener('reset', function () { window.setTimeout(function () { if (!self.input.value || '0' === self.input.value) self.set(null, true); }, 0); });
    }
    Field.prototype.open = function () {
        var self = this;
        pick(this.o).then(function (att) { if (att) self.set(att); });
    };
    Field.prototype.send = function (file) {
        var self = this;
        this.busy = true;
        this.root.classList.add('is-saving');
        this.root.setAttribute('aria-busy', 'true');
        if (this.name) this.name.textContent = file.name;
        upload(file, this.o).then(function (att) { self.set(att); }).catch(function (error) {
            notify(error && error.message ? error.message : (t.failed || 'The upload failed.'), true);
            if (self.name && !self.input.value) self.name.textContent = '';
        }).then(function () {
            self.busy = false;
            self.root.classList.remove('is-saving');
            self.root.setAttribute('aria-busy', 'false');
        });
    };
    // Shows the picture (or none) and tells the form. `silent`: the value was changed from outside, only the view is brought along.
    Field.prototype.set = function (att, silent) {
        var o = this.o, value = '', thumb = '';
        if (att) {
            var sizes = att.sizes || {};
            value = 'url' === o.store ? ((sizes.full && sizes.full.url) || att.url) : att.id;
            thumb = (sizes[o.previewSize || 'medium'] && sizes[o.previewSize || 'medium'].url) || (sizes.thumbnail && sizes.thumbnail.url) || att.url;
        }
        this.input.value = value;
        this.root.classList.toggle('has-file', !!att);
        var img = this.preview.querySelector('img');
        if (thumb) {
            if (!img) { img = document.createElement('img'); img.alt = ''; this.preview.appendChild(img); }
            img.src = thumb;
        } else if (img) {
            img.remove();
        }
        if (this.name) this.name.textContent = att ? (att.filename || att.title || '') : '';
        if (this.meta) {
            var bits = [];
            if (att && att.width && att.height) bits.push(att.width + ' x ' + att.height + ' px');
            if (att && att.filesizeInBytes) bits.push(size(att.filesizeInBytes));
            this.meta.textContent = bits.join(', ');
        }
        if (this.choose) this.choose.textContent = att ? t.replace : t.choose;
        if (this.remove) this.remove.hidden = !att;
        if (silent) return;
        this.input.dispatchEvent(new Event('input', { bubbles: true }));
        this.input.dispatchEvent(new Event('change', { bubbles: true }));
        document.dispatchEvent(new CustomEvent('baza-helper:dirty'));
    };

    var mounted = new WeakMap();
    function mount(root) {
        if (!root || mounted.has(root)) return mounted.get(root) || null;
        var field = new Field(root);
        mounted.set(root, field);
        return field;
    }
    function mountAll(scope) {
        Array.prototype.forEach.call((scope || document).querySelectorAll('[data-baza-media-field]'), mount);
    }

    window.BazaHelperMediaField = { pick: pick, mount: mount, mountAll: mountAll };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { mountAll(); }); else mountAll();
}());
