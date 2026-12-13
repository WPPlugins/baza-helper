/* Baza Helper: replace a picture of the media library from the site itself (administrators only).
   A small button appears in the corner of a picture under the pointer; it picks a file, sends it to the same request as the Replace tool of the
   media library, makes the WebP/AVIF copies, and shows the new picture on the page without a reload. */
(function () {
    'use strict';
    var cfg = window.bazaHelperFrontReplace;
    if (!cfg || !cfg.ajaxUrl) return;
    var t = cfg.i18n || {};
    var types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'];
    var ids = {};
    var current = null;
    var busy = false;
    var hideTimer = 0;
    var frame = 0;
    var point = { x: -1, y: -1 };
    var say = null;

    var style = document.createElement('style');
    style.textContent =
        'html body button.baza-helper-fr{position:fixed!important;z-index:99998!important;display:none!important;inline-size:36px!important;block-size:36px!important;min-inline-size:0!important;min-block-size:0!important;max-inline-size:36px!important;max-block-size:36px!important;width:36px!important;height:36px!important;padding:0!important;margin:0!important;border:1px solid rgba(255,255,255,.55)!important;border-radius:10px!important;background:rgba(17,17,17,.82)!important;color:#ffe050!important;font-size:0!important;line-height:1!important;text-transform:none!important;letter-spacing:0!important;cursor:pointer!important;box-shadow:0 4px 14px rgba(0,0,0,.28)!important;backdrop-filter:blur(6px);align-items:center!important;justify-content:center!important;transition:background-color .2s ease,transform .2s ease}' +
        'html body button.baza-helper-fr.is-on{display:inline-flex!important}' +
        'html body button.baza-helper-fr:hover,html body button.baza-helper-fr:focus-visible{background:#111!important;color:#ffe050!important;transform:scale(1.06);outline:none!important}' +
        'html body button.baza-helper-fr svg{display:block!important;inline-size:20px!important;block-size:20px!important;width:20px!important;height:20px!important;margin:0!important;fill:none!important;stroke:currentColor!important;stroke-width:1.5!important;stroke-linecap:round;stroke-linejoin:round}' +
        'html body button.baza-helper-fr svg *{fill:none!important;stroke:currentColor!important}' +
        'html body button.baza-helper-fr.is-busy{cursor:progress!important}' +
        'html body button.baza-helper-fr.is-busy svg{animation:baza-helper-fr-spin .9s linear infinite}' +
        '.baza-helper-fr-busy{opacity:.45!important;transition:opacity .2s ease}' +
        '@keyframes baza-helper-fr-spin{to{transform:rotate(360deg)}}' +
        '@media (prefers-reduced-motion:reduce){html body button.baza-helper-fr.is-busy svg{animation:none}html body button.baza-helper-fr{transition:none}}';
    document.head.appendChild(style);

    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'baza-helper-fr';
    button.setAttribute('aria-label', t.title || 'Replace this image');
    button.title = t.title || 'Replace this image';
    button.innerHTML = cfg.icon || '';

    // The button shows the pencil; while a file is on its way the pencil is replaced by a loader of the same size (not the pencil turning round).
    function working(on) {
        busy = on;
        button.classList.toggle('is-busy', on);
        button.innerHTML = on ? (cfg.spinner || cfg.icon || '') : (cfg.icon || '');
        button.disabled = on;
    }
    document.body.appendChild(button);

    var input = document.createElement('input');
    input.type = 'file';
    input.accept = types.join(',');
    input.hidden = true;
    document.body.appendChild(input);

    function toast(text, isError) {
        if (!window.BazaHelperToast) return;
        if (!say) say = window.BazaHelperToast.status();
        say(text, !!isError);
    }

    // The address of the original file, from the img itself. Not `currentSrc`: inside a <picture> that is the WebP/AVIF copy the browser chose,
    // which belongs to no attachment. A lazy-loading placeholder is looked through to the real address.
    function address(img) {
        var src = img.getAttribute('src') || '';
        if (!src || src.indexOf('data:') === 0) src = img.getAttribute('data-src') || img.getAttribute('data-lazy-src') || img.getAttribute('data-original') || src;
        return (src || img.currentSrc || '').split('?')[0];
    }

    // Only pictures of the media library, big enough to be worth a button; not the admin bar, not the button itself.
    function eligible(img) {
        if (!img || img.tagName !== 'IMG' || img.closest('#wpadminbar, .baza-helper-toasts, .baza-helper-fr')) return false;
        var rect = img.getBoundingClientRect();
        return rect.width >= 80 && rect.height >= 60 && address(img).indexOf('/uploads/') > -1 && !img.hasAttribute('data-baza-no-replace');
    }

    function place(img) {
        var rect = img.getBoundingClientRect();
        var right = Math.min(rect.right, window.innerWidth);
        var top = Math.max(rect.top, 0);
        button.style.left = Math.max(right - 8 - 36, 0) + 'px';
        button.style.top = (top + 8) + 'px';
        button.classList.add('is-on');
    }

    function hide() {
        if (busy) return;
        button.classList.remove('is-on');
        current = null;
    }

    function inspect() {
        frame = 0;
        if (busy) return;
        var list = document.elementsFromPoint ? document.elementsFromPoint(point.x, point.y) : [];
        var img = null;
        for (var i = 0; i < list.length; i++) {
            if (list[i] === button) { clearTimeout(hideTimer); return; }
            if (list[i].tagName === 'IMG' && eligible(list[i])) { img = list[i]; break; }
        }
        if (img) {
            clearTimeout(hideTimer);
            current = img;
            place(img);
        } else if (current) {
            clearTimeout(hideTimer);
            hideTimer = setTimeout(hide, 160);
        }
    }

    document.addEventListener('pointermove', function (event) {
        if (event.pointerType === 'touch') return;
        point.x = event.clientX;
        point.y = event.clientY;
        if (!frame) frame = requestAnimationFrame(inspect);
    }, { passive: true });
    window.addEventListener('scroll', function () { if (!busy) hide(); }, { passive: true });
    window.addEventListener('resize', function () { if (!busy) hide(); });

    // A request that does not answer in time is given up with a message, so the loader never turns forever.
    function postForm(form, seconds) {
        var control = window.AbortController ? new AbortController() : null;
        var timer = control ? setTimeout(function () { control.abort(); }, (seconds || 120) * 1000) : 0;
        return fetch(cfg.ajaxUrl, { method: 'POST', body: form, credentials: 'same-origin', signal: control ? control.signal : undefined }).then(function (response) {
            clearTimeout(timer);
            return response.json().catch(function () { return { success: false }; });
        }, function (error) {
            clearTimeout(timer);
            throw new Error(error && error.name === 'AbortError' ? (t.timeout || t.failed) : t.failed);
        });
    }

    function body(action, extra) {
        var form = new FormData();
        form.append('action', action);
        form.append('nonce', cfg.nonce);
        Object.keys(extra || {}).forEach(function (key) { form.append(key, extra[key]); });
        return form;
    }

    // The attachment of the picture: the class WordPress puts on it, a data attribute, or the server's look-up by address.
    function attachment(img) {
        var match = /(?:^|\s)wp-image-(\d+)(?:\s|$)/.exec(img.className || '');
        var known = (match && match[1]) || img.getAttribute('data-id') || img.getAttribute('data-attachment-id') || ids[address(img)];
        if (known) return Promise.resolve(parseInt(known, 10));
        return postForm(body('baza_helper_front_attachment', { src: address(img) })).then(function (response) {
            if (!response || !response.success) throw new Error((response && response.data && response.data.message) || t.notFound);
            ids[address(img)] = response.data.id;
            return response.data.id;
        });
    }

    function stem(url) {
        return String(url || '').split('?')[0].replace(/\.[a-z0-9]+$/i, '').replace(/-\d+x\d+$/i, '').replace(/-scaled$/i, '');
    }

    function stemsOf(img) {
        var list = [stem(address(img))];
        String(img.getAttribute('srcset') || '').split(',').forEach(function (part) {
            var url = part.trim().split(/\s+/)[0];
            if (url) list.push(stem(url));
        });
        return list.filter(Boolean);
    }

    // Puts the new file on every picture of the page that showed the old one, and drops the old WebP/AVIF sources of its <picture>.
    function swap(stems, d) {
        var found = {};
        stems.forEach(function (s) { found[s] = true; });
        Array.prototype.forEach.call(document.querySelectorAll('img'), function (el) {
            if (!stemsOf(el).some(function (s) { return found[s]; })) return;
            if (el.parentNode && el.parentNode.tagName === 'PICTURE') {
                Array.prototype.forEach.call(el.parentNode.querySelectorAll('source'), function (source) { source.parentNode.removeChild(source); });
            }
            el.removeAttribute('srcset');
            el.removeAttribute('sizes');
            el.setAttribute('src', d.url);
            if (el.hasAttribute('width') && el.hasAttribute('height') && d.width && d.height) {
                el.setAttribute('width', d.width);
                el.setAttribute('height', d.height);
            }
            el.classList.remove('baza-helper-fr-busy');
        });
        // A link to the old file (a lightbox) follows.
        Array.prototype.forEach.call(document.querySelectorAll('a[href]'), function (a) {
            if (found[stem(a.getAttribute('href'))] && /\.(jpe?g|png|gif|webp|avif)(\?|$)/i.test(a.getAttribute('href'))) a.setAttribute('href', d.url);
        });
    }

    function finish(img) {
        working(false);
        img.classList.remove('baza-helper-fr-busy');
        hide();
    }

    function run(img, file) {
        if (types.indexOf(file.type) === -1) { toast(t.badType, true); return; }
        if (cfg.max && file.size > cfg.max) { toast(t.tooBig, true); return; }
        working(true);
        img.classList.add('baza-helper-fr-busy');
        toast(t.busy, false);
        var stems = stemsOf(img);
        attachment(img).then(function (id) {
            return postForm(body('baza_helper_media_replace', { id: id, file: file })).then(function (response) {
                if (!response || !response.success) throw new Error((response && response.data && response.data.message) || t.failed);
                var d = response.data;
                // The new picture is on the page now; the button is free again while the WebP/AVIF copies are made in the background.
                swap(stems, d);
                finish(img);
                toast(t.formats, false);
                return postForm(body('baza_helper_media_formats', { id: id, force: 1 }), 300).then(function (formats) {
                    var ok = formats && formats.success && !(formats.data && formats.data.failed);
                    toast(ok ? t.doneFmt : t.done, false);
                });
            });
        }).catch(function (error) {
            toast(error && error.message ? error.message : t.failed, true);
        }).then(function () { if (busy) finish(img); });
    }

    button.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        if (busy || !current) return;
        input.baza = current;
        input.click();
    });

    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        var img = input.baza;
        input.value = '';
        if (file && img) run(img, file);
    });
})();
