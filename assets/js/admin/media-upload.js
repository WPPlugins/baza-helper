(function ($, window) {
    'use strict';
    var instances = new WeakMap();
    function Upload(root, options) {
        this.root = root; this.options = options; this.pending = null;
        this.$root = $(root); this.input = root.querySelector('input[type=file]');
        this.drop = root.querySelector('.baza-helper-logo-drop');
        this.remove = root.querySelector('.baza-helper-logo-remove');
        this.url = this.$root.find('.baza-helper-logo-preview img').attr('src') || '';
        this.blob = null;
        var self = this;
        this.$root.on('change.bazaHelperMedia', 'input[type=file]', function () { self.send(this.files && this.files[0]); });
        this.$root.on('dragenter.bazaHelperMedia dragover.bazaHelperMedia', function (event) { event.preventDefault(); if (!self.pending) self.$root.addClass('is-dragging'); });
        this.$root.on('dragleave.bazaHelperMedia dragend.bazaHelperMedia', function (event) { if (event.relatedTarget && root.contains(event.relatedTarget)) return; self.$root.removeClass('is-dragging'); });
        this.$root.on('drop.bazaHelperMedia', function (event) { event.preventDefault(); self.$root.removeClass('is-dragging'); self.send(event.originalEvent.dataTransfer && event.originalEvent.dataTransfer.files[0]); });
        this.$root.on('click.bazaHelperMedia', '.baza-helper-logo-remove', function (event) { event.preventDefault(); self.send(null); });
        this.$root.on('keydown.bazaHelperMedia', '.baza-helper-logo-drop', function (event) {
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); if (!self.pending) self.input.click(); }
        });
        this.$root.on('click.bazaHelperMedia', '.baza-helper-logo-drop', function (event) { if (self.pending) event.preventDefault(); });
    }
    Upload.prototype.preview = function (url) {
        var $preview = this.$root.find('.baza-helper-logo-preview'), $image = $preview.find('img');
        if (url) { if (!$image.length) $image = $('<img alt="">').appendTo($preview); $image.attr('src', url); }
        else $image.remove();
        this.$root.toggleClass('has-photo', !!url); this.$root.find('.baza-helper-logo-remove').toggleClass('bbc-hidden', !url);
    };
    Upload.prototype.send = function (file) {
        if (this.pending || (file === undefined)) return;
        var self = this, options = this.options;
        if (file && options.accept && !options.accept(file)) { this.input.value = ''; return; }
        var data = options.data ? options.data(file) : new FormData();
        data.set('action', file ? options.action : (options.removeAction || options.action));
        data.set('nonce', options.nonce || '');
        if (file) data.set(options.field, file, file.name);
        else if (options.removeField) data.set(options.removeField, '1');
        this.$root.addClass('is-saving').attr('aria-busy', 'true');
        this.drop.setAttribute('aria-disabled', 'true'); this.input.disabled = this.remove.disabled = true;
        this.$root.find('.baza-helper-logo-filename').text(file ? file.name : '');
        // Only raster images get an optimistic preview. SVG is displayed after server sanitization.
        if (file && file.type !== 'image/svg+xml' && !/\.svg$/i.test(file.name)) { this.blob = URL.createObjectURL(file); this.preview(this.blob); }
        if (options.before) options.before();
        this.pending = $.ajax({url:options.url,type:'POST',timeout:120000,data:data,processData:false,contentType:false}).then(function (response) {
            if (!response || !response.success) return $.Deferred().reject({responseJSON:response}).promise();
            return options.process ? options.process(response.data) : response.data;
        });
        this.pending.done(function (response) {
            self.url = options.preview(response) || ''; self.preview(self.url);
            if (options.success) options.success(response);
        }).fail(function (error) { self.preview(self.url); if (options.error) options.error(error); }).always(function () {
            if (self.blob) { URL.revokeObjectURL(self.blob); self.blob = null; }
            self.pending = null; self.input.disabled = self.remove.disabled = false; self.input.value = '';
            self.$root.removeClass('is-saving').attr('aria-busy','false'); self.drop.removeAttribute('aria-disabled');
            self.$root.find('.baza-helper-logo-filename').text('');
            if (options.after) options.after();
        });
        return this.pending;
    };
    window.BazaHelperMediaUpload = {
        mount: function (root, options) { if (!root) return null; if (!instances.has(root)) instances.set(root, new Upload(root, options)); return instances.get(root); }
    };
})(jQuery, window);
