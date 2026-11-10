(function () {
    'use strict';
    var root = document.getElementById('baza-helper-page-seo-panel');
    if (!root) return;
    var cfg = window.bazaHelperLandingSeoCheck || {}, t = cfg.i18n || {};
    var $ = function (id) { return document.getElementById(id); };
    var keywordInput = $('baza-helper-landing-focus_keyword'), titleInput = $('baza-helper-landing-title'), descInput = $('baza-helper-landing-description'),
        slugInput = $('baza-helper-landing-slug'), canonicalInput = $('baza-helper-landing-canonical'), box = $('baza-helper-landing-seo-checks');
    if (!keywordInput || !box) return;

    window.bazaHelperLandingPostTitle = function () { return postTitle(); };
    var siteName = (window.bazaHelperLandingAdmin && bazaHelperLandingAdmin.siteName) || '', year = (window.bazaHelperLandingAdmin && bazaHelperLandingAdmin.year) || '';
    var fetched = null;

    function fmt(text) {
        var args = Array.prototype.slice.call(arguments, 1), i = 0;
        return String(text).replace(/%(\d\$)?[ds]/g, function () { return args[i++]; }).replace(/%%/g, '%');
    }
    function norm(text) {
        return String(text || '').toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '');
    }
    function words(text) { return norm(text).match(/[\p{L}\p{N}]+/gu) || []; }
    function slugify(text) {
        return norm(text).replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-+|-+$/g, '');
    }
    // A keyword word matches a text word that starts with its stem, so "bookings" finds "booking".
    function stem(word) { return word.length > 4 ? word.slice(0, word.length - 2) : word; }
    function tokens() { return words(keywordInput.value).map(stem); }
    function textHas(text) {
        var t = tokens();
        if (!t.length) return false;
        var w = words(text);
        return t.every(function (s) { return w.some(function (x) { return x.indexOf(s) === 0; }); });
    }
    function countIn(list) {
        var t = tokens(), n = 0;
        if (!t.length) return 0;
        for (var i = 0; i + t.length <= list.length; i++) {
            var ok = true;
            for (var j = 0; j < t.length; j++) if (list[i + j].indexOf(t[j]) !== 0) { ok = false; break; }
            if (ok) { n++; i += t.length - 1; }
        }
        return n;
    }

    // ── Where the text comes from ────────────────────────────────────────────
    function editorHtml() {
        try {
            var ed = window.wp && wp.data && wp.data.select('core/editor');
            if (ed && ed.getEditedPostContent) return ed.getEditedPostContent();
        } catch (e) { /* classic editor */ }
        if (window.tinymce && tinymce.get && tinymce.get('content') && !tinymce.get('content').isHidden()) return tinymce.get('content').getContent();
        var area = $('content');
        return area ? area.value : '';
    }
    function postTitle() {
        try {
            var ed = window.wp && wp.data && wp.data.select('core/editor');
            if (ed && ed.getEditedPostAttribute) return ed.getEditedPostAttribute('title') || '';
        } catch (e) { /* classic editor */ }
        var field = $('title');
        return field ? field.value : '';
    }
    function parse(html, builder) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var scope = doc.body;
        if (builder) {
            ['script', 'style', 'noscript', 'header', 'nav', 'footer', 'aside', 'template', '[aria-hidden="true"]'].forEach(function (sel) {
                scope.querySelectorAll(sel).forEach(function (n) { n.remove(); });
            });
            scope = scope.querySelector('main, article, .entry-content') || scope;
        }
        var text = scope.textContent || '';
        var host = location.hostname, internal = 0, outbound = 0;
        scope.querySelectorAll('a[href]').forEach(function (a) {
            var href = a.getAttribute('href') || '';
            if (/^(#|mailto:|tel:|javascript:)/i.test(href)) return;
            if (/^(https?:)?\/\//i.test(href)) { try { (new URL(href, location.href).hostname === host ? internal++ : outbound++); } catch (e) { /* ignore */ } } else internal++;
        });
        // Words between headings, for the "subheading distribution" check.
        var run = 0, longest = 0, walker = doc.createTreeWalker(scope, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT);
        for (var node = walker.nextNode(); node; node = walker.nextNode()) {
            if (node.nodeType === 1) { if (/^H[1-6]$/.test(node.nodeName)) { longest = Math.max(longest, run); run = 0; } }
            else if (!node.parentNode || !/^(SCRIPT|STYLE)$/.test(node.parentNode.nodeName)) run += words(node.nodeValue).length;
        }
        longest = Math.max(longest, run);
        var allParas = Array.prototype.map.call(scope.querySelectorAll('p'), function (p) { return p.textContent; }).filter(function (p) { return words(p).length >= 1; });
        var paragraphs = Array.prototype.map.call(scope.querySelectorAll('p'), function (p) { return p.textContent; }).filter(function (p) { return words(p).length >= 5; });
        return {
            text: text,
            words: words(text),
            intro: paragraphs.length ? words(paragraphs[0]).slice(0, 100).join(' ') : words(text).slice(0, 100).join(' '),
            headings: Array.prototype.map.call(scope.querySelectorAll('h2, h3, h4'), function (h) { return h.textContent; }),
            alts: Array.prototype.map.call(scope.querySelectorAll('img'), function (i) { return i.getAttribute('alt') || ''; }),
            internal: internal,
            outbound: outbound,
            longest: longest,
            paras: allParas
        };
    }
    function fetchSaved(force) {
        if (!cfg.pageUrl) return Promise.resolve(null);
        if (fetched && !force) return fetched;
        fetched = fetch(cfg.pageUrl, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.text() : ''; })
            .then(function (html) { return html ? parse(html, true) : null; }).catch(function () { return null; });
        return fetched;
    }

    // ── Checks ───────────────────────────────────────────────────────────────
    var timer = null, running = 0, usedSaved = false;
    function schedule() { clearTimeout(timer); timer = setTimeout(run, 350); if (window.bazaHelperLandingSeoPreview) window.bazaHelperLandingSeoPreview(); if (window.baza_helper_sp_paint) window.baza_helper_sp_paint(); }

    function row(status, text) {
        var li = document.createElement('li');
        li.dataset.status = status;
        li.textContent = text;
        return li;
    }
    function run() {
        var token = ++running;
        if (!keywordInput.value.trim()) {
            box.replaceChildren();
            var hint = document.createElement('p');
            hint.className = 'description';
            hint.textContent = t.empty || '';
            box.append(hint);
            return;
        }
        var own = parse(editorHtml(), false);
        if (own.words.length >= 40) { usedSaved = false; render(own); return; }
        fetchSaved(false).then(function (saved) {
            if (token !== running) return;
            usedSaved = !!(saved && saved.words.length);
            render(usedSaved ? saved : own);
        });
    }
    function expand(value) { return value.split('{{site_name}}').join(siteName).split('{{year}}').join(year); }

    function render(c) {
        var list = document.createElement('ul'), results = [];
        function add(ok, yes, no, warnOnly) { results.push([ok ? 'good' : (warnOnly ? 'warn' : 'bad'), ok ? yes : no]); }

        var title = expand(titleInput ? titleInput.value : '') || postTitle();
        var desc = expand(descInput ? descInput.value : '');
        var slug = slugInput ? slugInput.value : '';
        add(textHas(title), t.title_in, t.title_no);
        add(textHas(desc), t.desc_in, t.desc_no);
        if (slugInput) {
            var want = slugify(keywordInput.value), inSlug = want && slug.indexOf(want) !== -1;
            if (!inSlug) inSlug = tokens().length && tokens().every(function (s) { return slug.split('-').some(function (x) { return norm(x).indexOf(s) === 0; }); });
            add(!!inSlug, t.url_in, t.url_no, true);
        }
        add(textHas(c.intro), t.intro_in, t.intro_no);
        add(c.headings.some(textHas), t.head_in, t.head_no, true);

        // The keyword at the start of the title, a short keyword, links and an image.
        var lead = words(title).slice(0, tokens().length + 3).join(' ');
        add(textHas(lead), t.tstart_in, t.tstart_no, true);
        add(words(keywordInput.value).length <= 4, t.klen_ok, t.klen_long, true);
        add(c.internal > 0, t.int_in, t.int_no, true);
        add(c.outbound > 0, t.out_in, t.out_no, true);
        add(c.alts.length > 0, t.img_in, t.img_no, true);

        var n = countIn(c.words), pct = c.words.length ? Math.round((n / c.words.length) * 1000) / 10 : 0;
        if (n === 0 || pct < 0.5) results.push(['warn', fmt(t.dens_low, n, pct)]);
        else if (pct > 2.5) results.push(['bad', fmt(t.dens_high, n, pct)]);
        else results.push(['good', fmt(t.dens_ok, n, pct)]);

        var wc = c.words.length;
        results.push(wc >= 300 ? ['good', fmt(t.len_ok, wc)] : (wc >= 150 ? ['warn', fmt(t.len_short, wc)] : ['bad', fmt(t.len_bad, wc)]));
        if (c.alts.length) add(c.alts.some(textHas), t.alt_in, t.alt_no, true); else results.push(['warn', t.alt_none]);
        results.push(title.length >= 30 && title.length <= 60 ? ['good', fmt(t.tlen_ok, title.length)] : ['warn', fmt(t.tlen_bad, title.length)]);
        results.push(desc.length >= 70 && desc.length <= 160 ? ['good', fmt(t.dlen_ok, desc.length)] : ['warn', fmt(t.dlen_bad, desc.length)]);

        var good = 0;
        results.forEach(function (r) { if (r[0] === 'good') good++; list.append(row(r[0], r[1])); });
        var readList = document.createElement('ul'), read = readability(c);
        read.forEach(function (r) { readList.append(row(r[0], r[1])); });
        var dot = $('baza-helper-seo-dot');
        if (!dot) {
            var handle = document.querySelector('#baza-helper-page-seo .hndle, #baza-helper-page-seo .postbox-header h2');
            if (handle) { dot = document.createElement('span'); dot.id = 'baza-helper-seo-dot'; dot.className = 'baza-helper-seo-dot'; handle.append(dot); }
        }
        var level = good === results.length ? 'good' : (good >= results.length * 0.6 ? 'warn' : 'bad');
        if (dot) { dot.hidden = false; dot.dataset.level = level; dot.title = fmt(t.score, good, results.length); }
        var head = document.createElement('div');
        head.className = 'baza-helper-landing-checks-head';
        var score = document.createElement('strong');
        score.textContent = fmt(t.score, good, results.length);
        score.dataset.level = good === results.length ? 'good' : (good >= results.length * 0.6 ? 'warn' : 'bad');
        head.append(score);
        if (usedSaved) {
            var note = document.createElement('span');
            note.textContent = t.source;
            var again = document.createElement('button');
            again.type = 'button';
            again.className = 'button-link';
            again.textContent = t.reread;
            again.addEventListener('click', function () { fetchSaved(true).then(run); });
            head.append(note, again);
        }
        var insights = document.createElement('p');
        insights.className = 'description baza-helper-seo-insights';
        insights.textContent = fmt(t.insights, c.words.length, Math.max(1, Math.ceil(c.words.length / 200)));
        var h1 = document.createElement('h4'), h2 = document.createElement('h4');
        h1.textContent = t.h_seo; h2.textContent = t.h_read;
        box.replaceChildren(head, insights, h1, list, h2, readList);
    }

    // ── Readability: checks that hold in any language ────────────────────────
    function readability(c) {
        var out = [], text = c.paras.join(' ');
        var sentences = text.split(/(?<=[.!?…])\s+/).map(function (s) { return words(s); }).filter(function (w) { return w.length; });
        if (c.words.length < 50 || !sentences.length) { out.push(['warn', t.r_short]); return out; }
        var longSentences = sentences.filter(function (w) { return w.length > 20; }).length, pct = Math.round(longSentences / sentences.length * 100);
        out.push(pct <= 25 ? ['good', fmt(t.r_sent_ok, pct)] : ['warn', fmt(t.r_sent_bad, pct)]);
        var longParas = c.paras.filter(function (p) { return words(p).length > 150; }).length;
        out.push(longParas === 0 ? ['good', t.r_para_ok] : ['warn', fmt(t.r_para_bad, longParas)]);
        out.push(c.longest <= 300 ? ['good', t.r_head_ok] : ['warn', fmt(t.r_head_bad, c.longest)]);
        var streak = 1, worst = 1;
        for (var i = 1; i < sentences.length; i++) { streak = sentences[i][0] === sentences[i - 1][0] ? streak + 1 : 1; worst = Math.max(worst, streak); }
        out.push(worst < 3 ? ['good', t.r_start_ok] : ['warn', fmt(t.r_start_bad, worst)]);
        if (/^en/i.test(document.documentElement.lang || '')) {
            var syll = c.words.reduce(function (n, w) { return n + Math.max(1, (w.replace(/e$/, '').match(/[aeiouy]+/g) || []).length); }, 0);
            var flesch = Math.round(206.835 - 1.015 * (c.words.length / sentences.length) - 84.6 * (syll / c.words.length));
            out.push(flesch >= 60 ? ['good', fmt(t.r_flesch_ok, flesch)] : ['warn', fmt(t.r_flesch_bad, flesch)]);
        }
        return out;
    }

    // ── Social previews ──────────────────────────────────────────────────────
    function socialPreview() {
        var panel = $('baza-helper-landing-panel-social');
        if (!panel || $('baza-helper-social-preview')) return;
        var wrap = document.createElement('div');
        wrap.id = 'baza-helper-social-preview';
        wrap.className = 'baza-helper-social-preview';
        wrap.innerHTML = '<div class="baza-helper-sp-card" data-kind="facebook"><div class="baza-helper-sp-image"></div><div class="baza-helper-sp-text"><small></small><strong></strong><span></span></div></div>' +
            '<div class="baza-helper-sp-card" data-kind="twitter"><div class="baza-helper-sp-image"></div><div class="baza-helper-sp-text"><strong></strong><span></span><small></small></div></div>';
        var anchor = panel.querySelector('h2');
        panel.insertBefore(wrap, anchor ? anchor.nextSibling : panel.firstChild);
        var g = function (id) { var el = $(id); return el ? el.value.trim() : ''; };
        var imageUrl = {};
        function imageFor(id, done) {
            id = parseInt(id, 10) || 0;
            if (!id && window.wp && wp.data) { try { id = wp.data.select('core/editor').getEditedPostAttribute('featured_media') || 0; } catch (e) { id = 0; } }
            if (!id || !window.wp || !wp.media) return done('');
            if (imageUrl[id] !== undefined) return done(imageUrl[id]);
            var att = wp.media.attachment(id);
            att.fetch().then(function () { imageUrl[id] = att.get('url') || ''; done(imageUrl[id]); });
        }
        function paint() {
            var title = g('baza-helper-landing-og_title') || expand(g('baza-helper-landing-title')) || postTitle(), desc = g('baza-helper-landing-og_description') || expand(g('baza-helper-landing-description'));
            var host = location.hostname;
            var fb = wrap.querySelector('[data-kind="facebook"]'), tw = wrap.querySelector('[data-kind="twitter"]');
            fb.querySelector('small').textContent = host.toUpperCase();
            fb.querySelector('strong').textContent = title;
            fb.querySelector('span').textContent = desc;
            tw.querySelector('strong').textContent = g('baza-helper-landing-twitter_title') || title;
            tw.querySelector('span').textContent = g('baza-helper-landing-twitter_description') || desc;
            tw.querySelector('small').textContent = host;
            imageFor(g('baza-helper-landing-og_image'), function (u) { fb.querySelector('.baza-helper-sp-image').style.backgroundImage = u ? 'url("' + u.replace(/"/g, '%22') + '")' : ''; });
            imageFor(g('baza-helper-landing-twitter_image') || g('baza-helper-landing-og_image'), function (u) { tw.querySelector('.baza-helper-sp-image').style.backgroundImage = u ? 'url("' + u.replace(/"/g, '%22') + '")' : ''; });
        }
        ['baza-helper-landing-og_title', 'baza-helper-landing-og_description', 'baza-helper-landing-og_image', 'baza-helper-landing-twitter_title', 'baza-helper-landing-twitter_description', 'baza-helper-landing-twitter_image', 'baza-helper-landing-title', 'baza-helper-landing-description'].forEach(function (id) {
            var el = $(id);
            if (el) { el.addEventListener('input', paint); el.addEventListener('change', paint); }
        });
        window.baza_helper_sp_paint = paint;
        paint();
    }
    socialPreview();

    // ── Slug and address preview ─────────────────────────────────────────────
    function updateUrl() {
        var out = $('baza-helper-landing-serp-url');
        if (!out) return;
        if (canonicalInput && canonicalInput.value) { out.textContent = canonicalInput.value; return; }
        if (slugInput) out.textContent = slugInput.dataset.prefix.replace(/^https?:\/\//, '') + slugInput.value + '/';
    }
    function editorStore() {
        try { return window.wp && wp.data && wp.data.dispatch('core/editor'); } catch (e) { return null; }
    }
    if (slugInput) {
        // Spaces are never part of an address: leading and inner ones (also a non-breaking space or a zero-width character that comes with a paste)
        // are removed or turned into a hyphen at once; a hyphen typed at the end stays so typing can go on, and the full tidy-up is on leaving the field.
        var SPACES = /[\s\u00A0\u1680\u2000-\u200D\u2028\u2029\u202F\u205F\u2060\u3000\uFEFF]+/g;
        slugInput.addEventListener('input', function () {
            var raw = slugInput.value, fixed = raw.replace(/^[\s\u00A0\u200B-\u200D\u2060\uFEFF]+/, '').replace(SPACES, '-').replace(/-{2,}/g, '-');
            if (fixed !== raw) {
                var tail = raw.length - slugInput.selectionStart;
                slugInput.value = fixed;
                var at = Math.max(0, fixed.length - tail);
                try { slugInput.setSelectionRange(at, at); } catch (e) { /* not a text field that has a caret */ }
            }
        }, true);
        if (slugInput.form) slugInput.form.addEventListener('submit', function () { slugInput.value = slugify(slugInput.value); });
        slugInput.addEventListener('input', function () {
            var clean = slugify(slugInput.value);
            // Keep typing natural: only tidy the value once the field is left.
            var store = editorStore();
            if (store && store.editPost) store.editPost({ slug: clean });
            updateUrl();
            schedule();
        });
        slugInput.addEventListener('blur', function () { slugInput.value = slugify(slugInput.value); updateUrl(); });
    }

    // ── Wiring ───────────────────────────────────────────────────────────────
    [keywordInput, titleInput, descInput, canonicalInput].forEach(function (el) {
        if (el) el.addEventListener('input', function () { schedule(); setTimeout(updateUrl, 0); });
    });
    if (window.wp && wp.data && wp.data.subscribe) {
        var last = '';
        wp.data.subscribe(function () {
            var html = '', slug = '';
            try {
                var ed = wp.data.select('core/editor');
                html = ed.getEditedPostContent ? ed.getEditedPostContent() : '';
                slug = ed.getEditedPostAttribute ? ed.getEditedPostAttribute('slug') : '';
            } catch (e) { return; }
            if (slugInput && slug && slug !== slugInput.value && document.activeElement !== slugInput) { slugInput.value = slug; updateUrl(); }
            var key = html.length + ':' + postTitle();
            if (key !== last) { last = key; schedule(); }
        });
    }
    updateUrl();
    run();
})();
