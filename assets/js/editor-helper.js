/**
 * The Baza Helper button in the block editor's top bar: a menu of what Helper offers for this page
 * (translate it, check its spelling, open the settings). The button sits beside the language flag.
 */
(function () {
    'use strict';
    var cfg = window.bazaHelperEditorHelper || {};
    if (!window.wp || !wp.element || !wp.components || !wp.data) return;
    var el = wp.element.createElement, useState = wp.element.useState;
    var C = wp.components, t = cfg.i18n || {};

    function ajax(action, data) {
        var body = new URLSearchParams();
        body.set('action', 'baza_helper_translate_' + action);
        body.set('nonce', cfg.nonce);
        Object.keys(data || {}).forEach(function (key) {
            var value = data[key];
            if (Array.isArray(value)) value.forEach(function (v, i) { body.append(key + '[' + i + ']', v); });
            else if (value && typeof value === 'object') Object.keys(value).forEach(function (k) { body.append(key + '[' + k + ']', value[k]); });
            else body.set(key, value);
        });
        return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (json && json.success) return json.data;
                throw new Error((json && json.data && json.data.message) || t.error);
            });
    }

    // ── Translate ───────────────────────────────────────────────────────────
    function TranslateModal(props) {
        var codes = Object.keys(cfg.languages || {}).filter(function (c) { return c !== cfg.current; });
        var preset = (cfg.targets || []).filter(function (c) { return codes.indexOf(c) > -1; });
        var s = useState(preset), chosen = s[0], setChosen = s[1];
        var j = useState([]), jobs = j[0], setJobs = j[1];
        var b = useState(false), busy = b[0], setBusy = b[1];
        var e = useState(''), error = e[0], setError = e[1];

        function toggle(code) { setChosen(chosen.indexOf(code) > -1 ? chosen.filter(function (c) { return c !== code; }) : chosen.concat(code)); }
        function run() {
            setError('');
            if (!chosen.length) { setError(t.none); return; }
            var editor = wp.data.select('core/editor');
            if (editor.isEditedPostDirty && editor.isEditedPostDirty()) { setError(t.unsaved); return; }
            setBusy(true);
            setJobs([]);
            ajax('enqueue', { kind: 'post', ids: [cfg.post], langs: chosen }).then(function (res) {
                setJobs(res.queue.slice().reverse().filter(function (job) { return job.status === 'waiting'; }));
                (function step() {
                    ajax('next').then(function (r) {
                        if (r.job) setJobs(function (list) { return list.map(function (x) { return x.id === r.job.id ? r.job : x; }); });
                        if (r.job && r.waiting) return step();
                        setBusy(false);
                    }).catch(function (err) { setError(err.message); setBusy(false); });
                })();
            }).catch(function (err) { setError(err.message); setBusy(false); });
        }
        return el(C.Modal, { title: t.translate, onRequestClose: props.onClose, className: 'baza-helper-modal' },
            el('p', { className: 'baza-helper-modal-label' }, t.into),
            el('div', { className: 'baza-helper-langs' }, codes.map(function (code) {
                return el(C.CheckboxControl, { key: code, label: cfg.languages[code], checked: chosen.indexOf(code) > -1, disabled: busy, onChange: function () { toggle(code); }, __nextHasNoMarginBottom: true });
            })),
            error ? el('p', { className: 'baza-helper-error' }, error) : null,
            jobs.length ? el('div', { className: 'baza-helper-jobs' }, jobs.map(function (job) {
                var status = job.status === 'done' ? t.done : job.status === 'error' ? t.failed + (job.message ? ': ' + job.message : '') : job.status === 'running' ? t.working : t.queued;
                return el('div', { key: job.id, className: 'baza-helper-job is-' + job.status },
                    el('span', null, (cfg.languages[job.to] || job.to) + ' - ' + status),
                    job.edit ? el('a', { href: job.edit, target: '_blank', rel: 'noopener noreferrer' }, t.open) : null);
            })) : null,
            el('div', { className: 'baza-helper-modal-actions' },
                el(C.Button, { variant: 'primary', isBusy: busy, disabled: busy, onClick: run }, busy ? t.working : t.start),
                el(C.Button, { variant: 'tertiary', onClick: props.onClose }, t.cancel)));
    }

    // ── Copy block data to the translations ─────────────────────────────────
    function CopyDataModal(props) {
        var codes = Object.keys(cfg.twins || {});
        var s = useState(codes), chosen = s[0], setChosen = s[1];
        var r = useState([]), results = r[0], setResults = r[1];
        var b = useState(false), busy = b[0], setBusy = b[1];
        var e = useState(''), error = e[0], setError = e[1];
        function toggle(code) { setChosen(chosen.indexOf(code) > -1 ? chosen.filter(function (c) { return c !== code; }) : chosen.concat(code)); }
        function run() {
            setError('');
            if (!chosen.length) { setError(t.none); return; }
            var editor = wp.data.select('core/editor');
            if (editor.isEditedPostDirty && editor.isEditedPostDirty()) { setError(t.unsaved); return; }
            setBusy(true);
            setResults([]);
            ajax('copy_data', { post: cfg.post, langs: chosen }).then(function (res) {
                setResults(res.results || []);
                setBusy(false);
            }).catch(function (err) { setError(err.message); setBusy(false); });
        }
        return el(C.Modal, { title: t.copyData, onRequestClose: props.onClose, className: 'baza-helper-modal' },
            codes.length ? el('p', { className: 'baza-helper-modal-hint' }, t.copyHint + ' ' + (cfg.canTranslate ? t.copyHintApi : t.copyHintNoApi)) : el('p', null, t.noTwins),
            codes.length ? el('div', { className: 'baza-helper-langs' }, codes.map(function (code) {
                return el(C.CheckboxControl, { key: code, label: cfg.languages[code] || code, checked: chosen.indexOf(code) > -1, disabled: busy, onChange: function () { toggle(code); }, __nextHasNoMarginBottom: true });
            })) : null,
            error ? el('p', { className: 'baza-helper-error' }, error) : null,
            results.length ? el('div', { className: 'baza-helper-jobs' }, results.map(function (row) {
                return el('div', { key: row.lang, className: 'baza-helper-job is-' + (row.ok ? 'done' : 'error') },
                    el('span', null, (cfg.languages[row.lang] || row.lang) + ' - ' + row.message),
                    row.edit ? el('a', { href: row.edit, target: '_blank', rel: 'noopener noreferrer' }, t.open) : null);
            })) : null,
            el('div', { className: 'baza-helper-modal-actions' },
                codes.length ? el(C.Button, { variant: 'primary', isBusy: busy, disabled: busy, onClick: run }, busy ? t.copying : t.copyStart) : null,
                el(C.Button, { variant: 'tertiary', onClick: props.onClose }, t.cancel)));
    }

    // ── Spelling ────────────────────────────────────────────────────────────
    var TEXT_ATTRS = ['content', 'text', 'title', 'heading', 'subheading', 'lead', 'kicker', 'eyebrow', 'label', 'question', 'answer', 'caption', 'description', 'quote', 'buttonText', 'value'];
    function collect() {
        var list = [];
        var title = wp.data.select('core/editor').getEditedPostAttribute('title');
        if (title) list.push({ text: title, title: true });
        (function walk(blocks) {
            blocks.forEach(function (block) {
                TEXT_ATTRS.forEach(function (attr) {
                    var value = block.attributes && block.attributes[attr];
                    if (typeof value === 'string' && value.trim() && /[\p{L}]/u.test(value.replace(/<[^>]*>/g, ''))) list.push({ text: value, clientId: block.clientId, attr: attr });
                });
                if (block.innerBlocks && block.innerBlocks.length) walk(block.innerBlocks);
            });
        })(wp.data.select('core/block-editor').getBlocks());
        return list;
    }
    function SpellModal(props) {
        var s = useState('checking'), state = s[0], setState = s[1];
        var i = useState([]), issues = i[0], setIssues = i[1];
        var e = useState(''), error = e[0], setError = e[1];
        var started = wp.element.useRef(false);

        wp.element.useEffect(function () {
            if (started.current) return;
            started.current = true;
            var items = collect(), found = [], pos = 0;
            if (!items.length) { setState('clean'); return; }
            (function next() {
                var chunk = items.slice(pos, pos + 25);
                if (!chunk.length) { setIssues(found); setState(found.length ? 'issues' : 'clean'); return; }
                ajax('spell', { texts: chunk.map(function (x) { return x.text; }), lang: cfg.current }).then(function (res) {
                    (res.issues || []).forEach(function (issue) {
                        var source = chunk[issue.i];
                        if (source) found.push({ original: issue.original, fix: issue.fix, reason: issue.reason, source: source, done: false });
                    });
                    pos += 25;
                    next();
                }).catch(function (err) { setError(err.message); setState('error'); });
            })();
        }, []);

        function apply(issue) {
            var src = issue.source;
            if (src.title) {
                var current = wp.data.select('core/editor').getEditedPostAttribute('title') || '';
                wp.data.dispatch('core/editor').editPost({ title: current.replace(issue.original, issue.fix) });
            } else {
                var block = wp.data.select('core/block-editor').getBlock(src.clientId);
                var value = block && block.attributes[src.attr];
                if (typeof value !== 'string' || value.indexOf(issue.original) < 0) return false;
                var update = {};
                update[src.attr] = value.replace(issue.original, issue.fix);
                wp.data.dispatch('core/block-editor').updateBlockAttributes(src.clientId, update);
            }
            issue.done = true;
            return true;
        }
        function one(issue) { apply(issue); setIssues(issues.slice()); }
        function all() { issues.forEach(function (issue) { if (!issue.done) apply(issue); }); setIssues(issues.slice()); }

        var body;
        if (state === 'checking') body = el('p', null, el(C.Spinner), ' ' + t.checking);
        else if (state === 'error') body = el('p', { className: 'baza-helper-error' }, error);
        else if (state === 'clean') body = el('p', null, t.clean);
        else body = el('div', { className: 'baza-helper-issues' },
            issues.map(function (issue, n) {
                return el('div', { key: n, className: 'baza-helper-issue' + (issue.done ? ' is-done' : '') },
                    el('div', { className: 'baza-helper-issue-text' },
                        el('del', null, issue.original), ' > ', el('ins', null, issue.fix),
                        issue.reason ? el('small', null, issue.reason) : null),
                    issue.done ? el('span', { className: 'baza-helper-fixed' }, t.fixed) : el(C.Button, { variant: 'secondary', size: 'small', onClick: function () { one(issue); } }, t.fix));
            }),
            el('div', { className: 'baza-helper-modal-actions' }, el(C.Button, { variant: 'primary', onClick: all }, t.fixAll)));
        return el(C.Modal, { title: t.spell, onRequestClose: props.onClose, className: 'baza-helper-modal' }, body);
    }

    // ── The button ──────────────────────────────────────────────────────────
    function Helper() {
        var m = useState(''), modal = m[0], setModal = m[1];
        function item(label, onClick, onClose, extra) {
            return el(C.MenuItem, Object.assign({ onClick: function () { onClose(); onClick(); } }, extra || {}), label);
        }
        function go(url) { return function () { window.location.href = url; }; }
        return el('div', { className: 'baza-helper-bar' },
            el(C.DropdownMenu, {
                className: 'baza-helper-button',
                label: t.title,
                popoverProps: { placement: 'bottom-end' },
                icon: el('img', { src: cfg.logo, alt: '', width: 24, height: 24 }),
                toggleProps: { size: 'compact' }
            }, function (p) {
                return el(C.MenuGroup, null,
                    cfg.configured && cfg.post ? item(t.translate, function () { setModal('translate'); }, p.onClose) : item(t.setup, go(cfg.settings), p.onClose),
                    cfg.post ? item(t.copyData, function () { setModal('copydata'); }, p.onClose) : null,
                    cfg.spell ? item(t.spell, function () { setModal('spell'); }, p.onClose) : item(t.setupSpell, go(cfg.settings), p.onClose),
                    item(t.settings, go(cfg.settings), p.onClose));
            }),
            modal === 'translate' ? el(TranslateModal, { onClose: function () { setModal(''); } }) : null,
            modal === 'copydata' ? el(CopyDataModal, { onClose: function () { setModal(''); } }) : null,
            modal === 'spell' ? el(SpellModal, { onClose: function () { setModal(''); } }) : null);
    }

    var host = document.createElement('div');
    host.className = 'baza-helper-host';
    var root = null;
    function place() {
        var bar = document.querySelector('.editor-header__settings, .edit-post-header__settings');
        if (!bar) return;
        var flag = bar.querySelector('.baza-helper-editor-lang');
        var anchor = flag ? flag.nextSibling : bar.firstChild;
        if (host.parentNode !== bar || (flag ? host.previousSibling !== flag : bar.firstChild !== host)) bar.insertBefore(host, anchor);
        if (!root) {
            if (wp.element.createRoot) { root = wp.element.createRoot(host); root.render(el(Helper)); }
            else { wp.element.render(el(Helper), host); root = true; }
        }
    }
    new MutationObserver(place).observe(document.body, { childList: true, subtree: true });
    place();
})();
