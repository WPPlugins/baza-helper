/**
 * Translations as a family on the WordPress lists: "Compare translations" opens a window with every language side by side to compare and
 * edit at once; "Delete with translations" asks first. The window is built here and styled by _family.scss.
 */
(function () {
    'use strict';
    var cfg = window.bazaHelperFamily || {}, t = cfg.i18n || {}, toasts = window.BazaHelperToast;
    var overlay = null, state = null;

    function notice(message, error) {
        if (window.BazaHelperNotice) window.BazaHelperNotice(message, !!error);
        else if (toasts) toasts.show(message, { type: error ? 'error' : 'success', timeout: 4500 });
    }

    function post(action, data) {
        var body = new URLSearchParams();
        body.set('action', action);
        body.set('nonce', cfg.nonce);
        Object.keys(data).forEach(function (k) { body.set(k, data[k]); });
        return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (json && json.success) return json.data;
                throw new Error((json && json.data && json.data.message) || t.error);
            });
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text != null) node.textContent = text;
        return node;
    }

    function close() {
        if (!overlay) return;
        document.removeEventListener('keydown', onKey);
        overlay.remove();
        overlay = null;
        state = null;
        document.body.classList.remove('baza-helper-family-open');
    }
    function onKey(event) { if (event.key === 'Escape') close(); }

    // One field of one language: a label, the input and a character count.
    function field(item, key, label, multiline, readonly) {
        var wrap = el('label', 'baza-helper-family-field');
        wrap.appendChild(el('span', 'baza-helper-family-label', label));
        var input = el(multiline ? 'textarea' : 'input', 'baza-helper-family-input' + (key === 'content' ? ' is-code' : ''));
        if (!multiline) input.type = 'text';
        else input.rows = key === 'content' ? 14 : (key === 'excerpt' || key === 'description' ? 4 : 3);
        input.value = item.fields[key] || '';
        input.disabled = !!readonly || !item.can;
        input.setAttribute('data-key', key);
        var count = el('small', 'baza-helper-family-count');
        function update() { count.textContent = input.value.length + ' ' + t.chars; }
        input.addEventListener('input', function () { update(); item.dirty = true; });
        update();
        wrap.appendChild(input);
        wrap.appendChild(count);
        item.inputs[key] = input;
        return wrap;
    }

    function column(item, kind, languages) {
        item.inputs = {};
        item.dirty = false;
        var col = el('section', 'baza-helper-family-col');
        var head = el('header', 'baza-helper-family-head');
        head.appendChild(el('strong', '', languages[item.lang] || item.lang));
        if (item.status && item.status !== 'publish') head.appendChild(el('span', 'baza-helper-family-status', item.status));
        if (item.edit) {
            var a = el('a', 'baza-helper-family-edit', t.edit);
            a.href = item.edit;
            a.target = '_blank';
            a.rel = 'noopener noreferrer';
            head.appendChild(a);
        }
        col.appendChild(head);
        if (kind === 'term') {
            col.appendChild(field(item, 'name', t.name_f, false));
            col.appendChild(field(item, 'slug', t.slug_f, false));
            col.appendChild(field(item, 'description', t.desc_f, true));
        } else {
            col.appendChild(field(item, 'title', t.title_f, false));
            col.appendChild(field(item, 'slug', t.slug_f, false));
            col.appendChild(field(item, 'excerpt', t.excerpt_f, true));
            col.appendChild(field(item, 'content', t.content_f, true, item.builder));
            col.appendChild(el('p', 'baza-helper-family-note', item.builder ? t.builder : t.blocks));
        }
        return col;
    }

    function save(button) {
        var rows = state.items.filter(function (item) { return item.dirty && item.can; }).map(function (item) {
            var fields = {};
            Object.keys(item.inputs).forEach(function (key) { if (!item.inputs[key].disabled) fields[key] = item.inputs[key].value; });
            return { id: item.id, fields: fields };
        });
        if (!rows.length) { notice(t.nochange, false); return; }
        button.disabled = true;
        button.textContent = t.saving;
        post('baza_helper_family_save', { kind: state.kind, id: state.id, taxonomy: state.taxonomy, items: JSON.stringify(rows) }).then(function (res) {
            button.disabled = false;
            button.textContent = t.save;
            state.items.forEach(function (item) { item.dirty = false; });
            notice(res.failed && res.failed.length ? t.failed : t.saved, res.failed && res.failed.length > 0);
        }).catch(function (err) {
            button.disabled = false;
            button.textContent = t.save;
            notice(err.message, true);
        });
    }

    function open(kind, id, taxonomy) {
        close();
        overlay = el('div', 'baza-helper-family-overlay');
        var dialog = el('div', 'baza-helper-family-dialog');
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-label', t.title);
        var bar = el('div', 'baza-helper-family-bar');
        bar.appendChild(el('h2', '', t.title));
        var actions = el('div', 'baza-helper-family-actions');
        var saveButton = el('button', 'button button-primary', t.save);
        saveButton.type = 'button';
        saveButton.disabled = true;
        var closeButton = el('button', 'button', t.close);
        closeButton.type = 'button';
        closeButton.addEventListener('click', close);
        actions.appendChild(saveButton);
        actions.appendChild(closeButton);
        bar.appendChild(actions);
        var body = el('div', 'baza-helper-family-body');
        body.appendChild(el('p', 'baza-helper-family-loading', t.loading));
        dialog.appendChild(bar);
        dialog.appendChild(body);
        overlay.appendChild(dialog);
        overlay.addEventListener('mousedown', function (event) { if (event.target === overlay) close(); });
        document.body.appendChild(overlay);
        document.body.classList.add('baza-helper-family-open');
        document.addEventListener('keydown', onKey);
        post('baza_helper_family_get', { kind: kind, id: id, taxonomy: taxonomy || '' }).then(function (data) {
            state = { kind: kind, id: id, taxonomy: taxonomy || '', items: data.items };
            body.textContent = '';
            var grid = el('div', 'baza-helper-family-grid');
            grid.style.setProperty('--baza-helper-family-cols', String(data.items.length));
            data.items.forEach(function (item) { grid.appendChild(column(item, kind, data.languages || {})); });
            body.appendChild(grid);
            saveButton.disabled = false;
            saveButton.addEventListener('click', function () { save(saveButton); });
        }).catch(function (err) {
            body.textContent = '';
            body.appendChild(el('p', 'baza-helper-family-loading', err.message));
        });
    }

    document.addEventListener('click', function (event) {
        var link = event.target.closest && event.target.closest('[data-baza-family]');
        if (link) {
            event.preventDefault();
            open(link.getAttribute('data-baza-family'), link.getAttribute('data-id'), link.getAttribute('data-taxonomy'));
            return;
        }
    });
})();
