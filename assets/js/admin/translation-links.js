/**
 * Translation links: the languages of a post as chips (the list column), a manager to unlink, link and create translations (a popover on the list,
 * the editor sidebar, the classic editor box) and the overview tab. One renderer for all of them; styled by _translation-links.scss.
 * window.BazaHelperTL.mount( container, postId ) draws the manager inside any element. A state with kind 'term' (categories, tags: the term lists) uses
 * the term routes; the rows are terms then.
 */
(function () {
    'use strict';
    var cfg = window.bazaHelperTL || {}, t = cfg.i18n || {}, icons = window.BazaHelperIcons || {};
    var openPop = null;

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text != null) node.textContent = text;
        return node;
    }
    // The plugin's own tooltip (assets/js/admin/tooltip.js) reads data-baza-helper-tip, so the native grey tooltip never shows.
    function tip(node, text) {
        node.setAttribute('data-baza-helper-tip', text);
        node.setAttribute('aria-label', text);
        return node;
    }
    function icon(name) { var span = el('span', 'baza-helper-tl-icon'); span.innerHTML = icons[name] || ''; span.setAttribute('aria-hidden', 'true'); return span; }
    function button(label, name, className, title) {
        var node = el('button', 'baza-helper-tl-btn ' + (className || ''));
        node.type = 'button';
        if (name) node.appendChild(icon(name));
        if (label) node.appendChild(el('span', null, label));
        if (title) tip(node, title);
        return node;
    }
    function notice(message, error) {
        if (window.BazaHelperNotice) window.BazaHelperNotice(message, !!error);
        else if (window.BazaHelperToast) window.BazaHelperToast.show(message, { type: error ? 'error' : 'success', timeout: 4000 });
    }
    function post(action, data) {
        var body = new URLSearchParams();
        body.set('action', action);
        body.set('nonce', cfg.nonce);
        Object.keys(data || {}).forEach(function (key) { body.set(key, data[key]); });
        return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (response) { return response.json(); })
            .then(function (json) {
                if (json && json.success) return json.data;
                throw new Error((json && json.data && json.data.message) || t.error);
            });
    }
    // A term panel asks the term routes (baza_helper_tl_term_*) and names its taxonomy; a post panel asks the post routes.
    function ask(state, action, data) {
        data = data || {};
        data.id = state.id;
        if (state.kind === 'term') data.taxonomy = state.taxonomy;
        return post(state.kind === 'term' ? action.replace('baza_helper_tl_', 'baza_helper_tl_term_') : action, data);
    }
    function code(row) { return String(row.code || '').toUpperCase().slice(0, 3); }

    // A language: its flag (when the plugin has one) and its code.
    function lang(row, className) {
        var node = el('span', 'baza-helper-tl-lang' + (className ? ' ' + className : ''));
        if (row.flag) {
            var img = el('img', 'baza-helper-tl-flag');
            img.src = row.flag; img.alt = ''; img.width = 16; img.height = 12; img.loading = 'lazy';
            node.appendChild(img);
        }
        node.appendChild(el('span', 'baza-helper-tl-code', code(row)));
        return node;
    }

    // ── The chips of the list column ────────────────────────────────────────

    function chips(state) {
        var wrap = el('div', 'baza-helper-tl-chips');
        state.rows.forEach(function (row) {
            var label = row.name + (row.id ? ': ' + row.title + (row.status_label ? ' (' + row.status_label + ')' : '') : ': ' + t.missing);
            var node;
            if (row.current) {
                node = el('span', 'baza-helper-tl-chip is-current');
                label = row.name + ': ' + (state.kind === 'term' ? t.thisTerm : t.thisPost);
            } else if (row.id) {
                node = el(row.edit_url ? 'a' : 'span', 'baza-helper-tl-chip is-linked' + (row.status && row.status !== 'publish' ? ' is-draft' : ''));
                if (row.edit_url) node.href = row.edit_url;
            } else {
                node = el(row.add_url ? 'a' : 'span', 'baza-helper-tl-chip is-missing');
                if (row.add_url) node.href = row.add_url;
            }
            if (row.flag) node.classList.add('has-flag');
            if (row.id && row.status && row.status !== 'publish') node.classList.add('is-draft');
            tip(node, label);
            node.appendChild(lang(row));
            wrap.appendChild(node);
        });
        if (state.problems && state.problems.length) {
            var warn = el('span', 'baza-helper-tl-chip is-problem');
            tip(warn, t.noLang);
            warn.appendChild(icon('warning'));
            wrap.appendChild(warn);
        }
        return wrap;
    }

    // ── The manager ─────────────────────────────────────────────────────────

    function confirmUnlink(host, label, run) {
        var asking = host.closest('.baza-helper-tl-row');
        if (asking) asking.classList.add('is-asking'); // the question takes the whole width of its row, under the title
        host.textContent = '';
        host.appendChild(el('span', 'baza-helper-tl-ask', t.confirm));
        var yes = button(t.yes, '', 'is-danger'), no = button(t.no, '', '');
        yes.addEventListener('click', run);
        no.addEventListener('click', function () { host.dispatchEvent(new CustomEvent('baza-tl-cancel', { bubbles: true })); });
        host.appendChild(yes);
        host.appendChild(no);
    }

    function finder(state, row, apply, verb) {
        var box = el('div', 'baza-helper-tl-find'), input = el('input', 'baza-helper-tl-search'), list = el('ul', 'baza-helper-tl-results'), timer = 0, seq = 0;
        input.type = 'search'; input.placeholder = t.search; input.setAttribute('aria-label', t.search); input.autocomplete = 'off';
        box.appendChild(input);
        box.appendChild(list);
        function draw(posts) {
            list.textContent = '';
            if (!posts.length) { list.appendChild(el('li', 'baza-helper-tl-empty', t.nothing)); return; }
            posts.forEach(function (item) {
                var li = el('li', 'baza-helper-tl-result'), main = el('div', 'baza-helper-tl-result-main');
                main.appendChild(el('strong', null, item.title));
                main.appendChild(el('small', null, (item.status_label || '') + ' · #' + item.id));
                if (item.linked && item.linked.length) {
                    // Who it is linked with now, in short; the titles are in the tooltip.
                    var note = el('small', 'baza-helper-tl-warn', t.nowLinked + ': ' + item.linked.map(function (other) { return String(other.code).toUpperCase(); }).join(', '));
                    tip(note, item.linked.map(function (other) { return String(other.code).toUpperCase() + ' “' + other.title + '”'; }).join(', ') + '. ' + t.moves);
                    main.appendChild(note);
                }
                var go = button(verb || t.link, 'link', 'is-primary');
                go.addEventListener('click', function () { go.disabled = true; apply(item.id); });
                li.appendChild(main);
                li.appendChild(go);
                list.appendChild(li);
            });
        }
        function run() {
            var mine = ++seq;
            list.textContent = '';
            list.appendChild(el('li', 'baza-helper-tl-empty', t.loading));
            ask(state, 'baza_helper_tl_search', { lang: row.code, q: input.value }).then(function (data) { if (mine === seq) draw(data.posts || []); }).catch(function (error) { if (mine === seq) { list.textContent = ''; list.appendChild(el('li', 'baza-helper-tl-empty', error.message)); } });
        }
        input.addEventListener('input', function () { window.clearTimeout(timer); timer = window.setTimeout(run, 250); });
        window.setTimeout(function () { input.focus(); }, 0);
        run();
        return box;
    }

    function manager(state, onChange) {
        var root = el('div', 'baza-helper-tl');
        var head = el('div', 'baza-helper-tl-head');
        head.appendChild(el('span', 'baza-helper-tl-count', state.linked > 1 ? t.of.replace('%1$d', state.linked).replace('%2$d', state.languages) : t.notLinked));
        head.appendChild(el('span', 'baza-helper-tl-plugin', state.linker));
        root.appendChild(head);

        function change(action, data, ok) {
            root.classList.add('is-busy');
            return ask(state, action, data).then(function (result) {
                notice(ok || t.done);
                onChange(result.state);
            }).catch(function (error) {
                root.classList.remove('is-busy');
                notice(error.message, true);
            });
        }

        if (state.problems && state.problems.length) {
            var problem = el('div', 'baza-helper-tl-problem');
            problem.appendChild(icon('warning'));
            var text = el('div', 'baza-helper-tl-problem-text');
            text.appendChild(el('strong', null, t.noLang));
            text.appendChild(el('small', null, t.noLangHelp));
            var select = el('select', 'baza-helper-tl-select'), apply = button(t.setLang, 'check', 'is-primary');
            Object.keys(state.choices || {}).forEach(function (key) { var option = new Option(state.choices[key], key); select.appendChild(option); });
            apply.addEventListener('click', function () { change('baza_helper_tl_language', { lang: select.value }); });
            var line = el('div', 'baza-helper-tl-problem-line');
            line.appendChild(select);
            line.appendChild(apply);
            text.appendChild(line);
            problem.appendChild(text);
            root.appendChild(problem);
        }

        var ul = el('ul', 'baza-helper-tl-list');
        state.rows.forEach(function (row) {
            var li = el('li', 'baza-helper-tl-row ' + (row.current ? 'is-current' : (row.id ? 'is-linked' : 'is-missing')));
            li.appendChild(lang(row));
            var main = el('div', 'baza-helper-tl-main'), actions = el('div', 'baza-helper-tl-actions');
            if (row.id) {
                var title = el(row.edit_url ? 'a' : 'span', 'baza-helper-tl-title', row.title);
                if (row.edit_url) { title.href = row.edit_url; }
                main.appendChild(title);
                main.appendChild(el('small', 'baza-helper-tl-meta', (row.current ? (state.kind === 'term' ? t.thisTerm : t.thisPost) + ' · ' : '') + (row.status_label || '') + ' · #' + row.id));
            } else {
                // The language name is shown when it says more than the code next to it.
                var named = String(row.name).toUpperCase() !== String(row.code).toUpperCase();
                main.appendChild(el('span', 'baza-helper-tl-title is-muted', named ? row.name : t.missing));
                if (named) main.appendChild(el('small', 'baza-helper-tl-meta', t.missing));
            }
            li.appendChild(main);

            function resetActions() { li.classList.remove('is-asking'); renderActions(); }
            function renderActions() {
                actions.textContent = '';
                if (!state.can) return;
                if (row.id && !row.current) {
                    if (row.edit_url) { var edit = button('', 'edit', 'is-icon', t.edit); edit.addEventListener('click', function () { window.location.href = row.edit_url; }); actions.appendChild(edit); }
                    var swap = button('', 'link', 'is-icon', t.replaceWith + ': ' + row.name);
                    swap.addEventListener('click', function () {
                        var open = li.querySelector('.baza-helper-tl-find');
                        if (open) { open.remove(); return; }
                        li.appendChild(finder(state, row, function (target) { change('baza_helper_tl_link', { target: target, replace: 1 }); }, t.replace));
                    });
                    actions.appendChild(swap);
                    var unlink = button('', 'close', 'is-icon is-danger', t.unlink + ': ' + row.name);
                    unlink.addEventListener('click', function () { confirmUnlink(actions, t.unlink, function () { change('baza_helper_tl_unlink', { target: row.id }); }); });
                    actions.appendChild(unlink);
                } else if (!row.id && !state.problems.length) {
                    var existing = button(t.linkExist, 'link', '');
                    existing.addEventListener('click', function () {
                        if (li.querySelector('.baza-helper-tl-find')) { li.querySelector('.baza-helper-tl-find').remove(); return; }
                        li.appendChild(finder(state, row, function (target) { change('baza_helper_tl_link', { target: target }); }));
                    });
                    actions.appendChild(existing);
                    if (row.add_url) {
                        var create = el('a', 'baza-helper-tl-btn is-primary');
                        create.href = row.add_url;
                        create.appendChild(icon('plus'));
                        create.appendChild(el('span', null, t.create));
                        actions.appendChild(create);
                    }
                }
            }
            actions.addEventListener('baza-tl-cancel', function (event) { event.stopPropagation(); resetActions(); });
            renderActions();
            li.appendChild(actions);
            ul.appendChild(li);
        });
        root.appendChild(ul);

        if (state.can && state.linked > 1 && !state.problems.length) {
            var foot = el('div', 'baza-helper-tl-foot'), detach = button(t.unlinkThis, 'close', 'is-danger');
            detach.addEventListener('click', function () { confirmUnlink(foot, t.unlink, function () { change('baza_helper_tl_unlink', { target: state.id }); }); });
            foot.addEventListener('baza-tl-cancel', function (event) { event.stopPropagation(); foot.textContent = ''; foot.appendChild(detach); });
            foot.appendChild(detach);
            root.appendChild(foot);
        }
        root.appendChild(el('p', 'baza-helper-tl-tip', t.tip));
        return root;
    }

    // Draws the manager of a post inside any element, and keeps it current after every change.
    function mount(container, id, onState) {
        container.textContent = '';
        container.appendChild(el('p', 'baza-helper-tl-loading', t.loading));
        function show(state) {
            container.textContent = '';
            container.appendChild(manager(state, show));
            if (onState) onState(state);
        }
        post('baza_helper_tl_state', { id: id }).then(function (data) { show(data.state); }).catch(function (error) {
            container.textContent = '';
            container.appendChild(el('p', 'baza-helper-tl-loading', error.message));
        });
    }

    // ── The list column ─────────────────────────────────────────────────────

    function closePop() {
        if (!openPop) return;
        openPop.node.remove();
        document.removeEventListener('mousedown', openPop.out, true);
        document.removeEventListener('keydown', openPop.key, true);
        window.removeEventListener('resize', openPop.size);
        openPop = null;
    }

    function popover(anchor, state, onState) {
        closePop();
        var node = el('div', 'baza-helper-tl-pop'), body = el('div', 'baza-helper-tl-pop-body'), bar = el('div', 'baza-helper-tl-pop-bar');
        bar.appendChild(el('strong', null, t.title));
        var close = button('', 'close', 'is-icon', t.close);
        close.addEventListener('click', closePop);
        bar.appendChild(close);
        node.appendChild(bar);
        node.appendChild(body);
        document.body.appendChild(node);
        // The card hangs from the button by its right edge (the column is the last one of the list, so it opens to the left), stays inside the
        // window, and opens upwards when there is more room above.
        function place() {
            var box = anchor.getBoundingClientRect(), width = Math.min(380, window.innerWidth - 16);
            var below = window.innerHeight - box.bottom - 14, above = box.top - 14;
            node.style.width = width + 'px';
            node.style.maxHeight = Math.max(260, Math.max(below, above)) + 'px';
            var left = window.scrollX + box.right - width;
            left = Math.max(window.scrollX + 8, Math.min(left, window.scrollX + window.innerWidth - width - 8));
            var up = node.offsetHeight > below && above > below;
            node.style.left = left + 'px';
            node.style.top = (up ? window.scrollY + box.top - node.offsetHeight - 6 : window.scrollY + box.bottom + 6) + 'px';
        }
        place();
        function redraw(next) { body.textContent = ''; body.appendChild(manager(next, redraw)); onState(next); place(); }
        body.appendChild(manager(state, redraw));
        place();
        openPop = {
            node: node,
            out: function (event) { if (!node.contains(event.target) && !anchor.contains(event.target)) closePop(); },
            key: function (event) { if (event.key === 'Escape') closePop(); },
            size: place
        };
        document.addEventListener('mousedown', openPop.out, true);
        document.addEventListener('keydown', openPop.key, true);
        window.addEventListener('resize', place);
    }

    function cell(node) {
        var state;
        try { state = JSON.parse(node.getAttribute('data-state') || ''); } catch (error) { return; }
        var manage = null; // One button for good: the popover is placed under it, and it stays when the chips are drawn again.
        function draw(next) {
            state = next;
            node.textContent = '';
            node.appendChild(chips(state));
            if (state.can) {
                if (!manage) {
                    manage = button('', 'sliders', 'is-icon baza-helper-tl-manage', t.manage);
                    manage.addEventListener('click', function (event) { event.preventDefault(); popover(manage, state, draw); });
                }
                node.appendChild(manage);
            }
        }
        draw(state);
    }

    // ── The overview tab ────────────────────────────────────────────────────

    function overview(root) {
        var types = JSON.parse(root.getAttribute('data-types') || '[]'), labels = JSON.parse(root.getAttribute('data-labels') || '{}');
        var query = { type: root.getAttribute('data-type') || types[0] || 'post', filter: 'problems', page: 1, q: '' };
        var tools = el('div', 'baza-helper-tl-tools'), pills = el('div', 'baza-helper-tl-pills'), list = el('div', 'baza-helper-tl-overview-list'), pager = root.querySelector('[data-pager="tl-overview"]');
        var select = el('select', 'baza-helper-tl-select'), search = el('input', 'baza-helper-tl-search'), timer = 0;
        types.forEach(function (type) { select.appendChild(new Option(labels[type] || type, type)); });
        select.value = query.type;
        search.type = 'search'; search.placeholder = t.search;
        tools.appendChild(select);
        tools.appendChild(search);
        root.appendChild(tools);
        root.appendChild(pills);
        root.appendChild(list);
        root.appendChild(pager);
        var names = { problems: root.getAttribute('data-l-problems'), none: root.getAttribute('data-l-none'), partial: root.getAttribute('data-l-partial'), nodefault: root.getAttribute('data-l-nodefault'), full: root.getAttribute('data-l-full'), all: root.getAttribute('data-l-all') };
        function load() {
            list.classList.add('is-busy');
            post('baza_helper_tl_overview', query).then(function (data) {
                list.classList.remove('is-busy');
                pills.textContent = '';
                [['problems', data.counts.none + data.counts.partial], ['none', data.counts.none], ['partial', data.counts.partial], ['nodefault', data.counts.nodefault], ['full', data.counts.full], ['all', data.counts.none + data.counts.partial + data.counts.full]].forEach(function (pair) {
                    var pill = el('button', 'baza-helper-tl-pill' + (query.filter === pair[0] ? ' is-on' : ''));
                    pill.type = 'button';
                    pill.appendChild(el('span', null, names[pair[0]]));
                    pill.appendChild(el('b', null, String(pair[1])));
                    pill.addEventListener('click', function () { query.filter = pair[0]; query.page = 1; load(); });
                    pills.appendChild(pill);
                });
                list.textContent = '';
                if (!data.rows.length) list.appendChild(el('p', 'baza-helper-tl-empty', root.getAttribute('data-l-empty')));
                data.rows.forEach(function (item) {
                    var row = el('div', 'baza-helper-tl-line'), main = el('div', 'baza-helper-tl-line-main'), holder = el('div', 'baza-helper-tl-cell');
                    var title = el(item.title.edit_url ? 'a' : 'span', 'baza-helper-tl-line-title', item.title.title);
                    if (item.title.edit_url) title.href = item.title.edit_url;
                    main.appendChild(title);
                    main.appendChild(el('small', null, (item.title.status_label || '') + ' · #' + item.title.id));
                    holder.setAttribute('data-state', JSON.stringify(item.state));
                    row.appendChild(main);
                    row.appendChild(holder);
                    list.appendChild(row);
                    cell(holder);
                });
                BazaHelperPager.draw(pager, data.page, data.pages);
                var note = root.querySelector('.baza-helper-tl-limit');
                if (note) note.remove();
                if (data.limited) root.appendChild(el('small', 'baza-helper-tl-limit', root.getAttribute('data-l-limit')));
            }).catch(function (error) { list.classList.remove('is-busy'); list.textContent = ''; list.appendChild(el('p', 'baza-helper-tl-empty', error.message)); });
        }
        root.addEventListener('baza-helper:page', function (event) { query.page = event.detail.page; load(); });
        select.addEventListener('change', function () { query.type = select.value; query.page = 1; load(); });
        search.addEventListener('input', function () { window.clearTimeout(timer); timer = window.setTimeout(function () { query.q = search.value; query.page = 1; load(); }, 300); });
        load();
    }

    function repair() {
        document.addEventListener('click', function (event) {
            var button = event.target.closest && event.target.closest('[data-tl-repair]');
            if (!button) return;
            var result = button.closest('.baza-helper-tl-repair') && button.closest('.baza-helper-tl-repair').querySelector('.baza-helper-tl-repair-result');
            function show(message, bad) { notice(message, bad); if (result) { result.textContent = message; result.hidden = !message; result.style.color = bad ? '#b32d2e' : ''; } }
            button.disabled = true;
            post('baza_helper_tl_repair', {}).then(function (data) {
                show(data.fixed ? t.repaired.replace('%d', data.fixed) : t.repairNone);
            }).catch(function (error) { show(error.message, true); }).then(function () { button.disabled = false; });
        });
    }

    // The lists of WordPress (posts, terms) do not load the plugin's core script, which asks before a link marked data-baza-confirm ("Delete with
    // translations" deletes terms for good). Without it the link would just go; the native question is the fallback the rules allow for a missing script.
    document.addEventListener('click', function (event) {
        var link = event.target.closest && event.target.closest('a[data-baza-confirm]');
        if (!link || event.defaultPrevented || window.BazaHelperAsk) return;
        if (!window.confirm(link.getAttribute('data-baza-confirm'))) event.preventDefault();
    });

    function init() {
        repair();
        document.querySelectorAll('.baza-helper-tl-cell[data-state]').forEach(function (node) { if (!node.hasChildNodes()) cell(node); });
        document.querySelectorAll('.baza-helper-tl-box[data-post]').forEach(function (node) { if (!node.hasChildNodes()) mount(node, parseInt(node.getAttribute('data-post'), 10)); });
        var root = document.getElementById('baza-helper-tl-overview');
        if (root && !root.hasChildNodes()) { if (window.BazaHelperTab) BazaHelperTab.whenShown(root, function () { overview(root); }); else overview(root); }
    }

    window.BazaHelperTL = { mount: mount, chips: chips };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
}());
