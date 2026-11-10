(function ($) {
    'use strict';
    var root = document.getElementById('baza-helper-redirects');
    if (!root) return;
    var cfg = window.bazaHelperSiteTools || {}, t = window.bazaHelperRedirects || {};
    var $root = $(root), page = 1, pages = 1, editing = 0, timer = null;

    function post(action, data) {
        return $.post(cfg.ajaxUrl, $.extend({ action: 'baza_helper_redirects_' + action, nonce: cfg.nonce }, data || {})).then(function (response) {
            if (response && response.success) return response.data;
            return $.Deferred().reject((response && response.data && response.data.message) || cfg.error).promise();
        }, function (xhr) { var d = xhr && xhr.responseJSON && xhr.responseJSON.data; return $.Deferred().reject((d && d.message) || (cfg.error + (xhr && xhr.status ? ' (HTTP ' + xhr.status + ')' : ''))).promise(); });
    }
    // A long address is cut in the table: a click on it opens the whole address and closes it again. Only an address that really is cut reacts
    // (and shows the hand): a short one has nothing more to show, so it neither changes nor looks clickable.
    function cutCheck(td) {
        var $td = $(td);
        if ($td.hasClass('is-open')) return;
        var cut = false;
        $td.find('code').each(function () { if (this.scrollWidth > this.clientWidth + 1) cut = true; });
        $td.toggleClass('is-cut', cut);
    }
    $root.on('mouseover', 'td.baza-helper-rd-url', function () { cutCheck(this); });
    $root.on('click', 'td.baza-helper-rd-url code', function () {
        var $td = $(this).closest('td');
        cutCheck($td[0]);
        if ($td.hasClass('is-cut') || $td.hasClass('is-open')) $td.toggleClass('is-open');
    });

    // An action of a row: a square button with the icon of the plugin's set, its name in the tooltip and for screen readers.
    function iconButton(name, label) {
        return $('<button type="button" class="bbc-button baza-helper-rd-icon-btn"></button>').attr({ title: label, 'aria-label': label }).html((window.BazaHelperIcons || {})[name] || '');
    }
    function say(message, isError) { if (window.BazaHelperNotice) BazaHelperNotice(message, !!isError); }
    function confirmBox(message) {
        if (window.BazaHelperConfirm && BazaHelperConfirm.confirm) return BazaHelperConfirm.confirm(message);
        return Promise.resolve(false);
    }
    // The filters of a list: the search box and the marked choice of each group of the filter pop-up.
    function filters(scope) {
        var out = {};
        $root.find('[data-rd-card="' + scope + '"] input[data-rd-filter]').each(function () { out[$(this).data('rd-filter')] = $(this).val(); });
        $root.find('[data-rd-card="' + scope + '"] [data-rd-opt].is-active').each(function () { out[$(this).attr('data-rd-opt')] = $(this).attr('data-value'); });
        return out;
    }

    // ── Rules ────────────────────────────────────────────────────────────────
    function row(item) {
        var $tr = $('<tr></tr>').attr('data-id', item.id).toggleClass('is-off', String(item.enabled) !== '1');
        $('<td class="is-check"></td>').append($('<input type="checkbox" data-rd-pick>').attr('aria-label', t.select)).appendTo($tr);
        // From and to share one cell: the address that is asked for, and under it, smaller, where it leads (the arrow is the plugin's own icon).
        var $from = $('<td class="baza-helper-rd-url baza-helper-rd-pair"></td>').append($('<code></code>').text(item.source).attr('title', item.source));
        if (item.match_type !== 'exact') $from.append($('<span class="baza-helper-diag-tag baza-helper-rd-tag"></span>').text(t.types[item.match_type] || item.match_type));
        if (item.target) {
            $from.append($('<div class="baza-helper-rd-to"></div>').append($('<span class="baza-helper-rd-to__icon" aria-hidden="true"></span>').html((window.BazaHelperIcons || {})['arrow-right'] || ''), $('<code></code>').text(item.target).attr('title', item.target)));
        }
        if (item.group_name) $from.append($('<span class="baza-helper-rd-group"></span>').text(item.group_name));
        $tr.append($from);
        $tr.append($('<td></td>').text(item.code));
        $tr.append($('<td class="is-num"></td>').text(Number(item.hits).toLocaleString()).attr('title', item.last_hit_at || ''));
        var $act = $('<td class="baza-helper-rd-row-actions"></td>');
        var $on = $('<input type="checkbox" class="baza-helper-toggle">').prop('checked', String(item.enabled) === '1').attr('aria-label', t.enabled);
        $on.on('change', function () {
            post('toggle', { id: item.id, enabled: $on.is(':checked') ? '1' : '0' }).then(function () { $tr.toggleClass('is-off', !$on.is(':checked')); }, function (m) { $on.prop('checked', !$on.is(':checked')); say(m, true); });
        });
        $act.append($on);
        $act.append(iconButton('edit', t.edit).on('click', function () { edit(item); }));
        $act.append(iconButton('trash', t.remove).on('click', function () {
            confirmBox(t.confirmDelete).then(function (ok) { if (ok) post('delete', { id: item.id }).then(function () { load(); }, function (m) { say(m, true); }); });
        }));
        return $tr.append($act);
    }
    // A list that loads dims and says so (toast.js); the table's holder carries it, a table cannot hold a note.
    var Loading = window.BazaHelperLoading || { start: function () {}, stop: function () {} };
    function holder(selector) { return $root.find(selector).closest('table').parent(); }
    function load() {
        var data = $.extend({ page: page }, filters('rules'));
        var $holder = holder('[data-rd-rows]');
        Loading.start($holder);
        post('list', data).always(function () { Loading.stop($holder); }).then(function (res) {
            pages = res.pages;
            var $body = $root.find('[data-rd-rows]').empty();
            res.items.forEach(function (item) { $body.append(row(item)); });
            $root.find('[data-rd-empty]').prop('hidden', res.items.length > 0);
            $root.find('table').first().prop('hidden', res.items.length === 0);
            BazaHelperPager.draw($root.find('[data-pager="rd-rules"]')[0], page, pages);
            ['rules', 'hits', 'missing'].forEach(function (k) { $root.find('[data-rd-count="' + k + '"]').text(Number(res.counts[k]).toLocaleString()); });
            $root.find('[data-rd-all]').prop('checked', false);
        }, function (m) { say(m, true); });
    }

    // ── The form ─────────────────────────────────────────────────────────────
    function field(name) { return $root.find('[data-rd-field="' + name + '"]'); }
    function reset() {
        editing = 0;
        ['source', 'target', 'group_name'].forEach(function (n) { field(n).val(''); });
        field('match_type').val('exact'); field('code').val('301');
        $root.find('[data-rd-form-title]').text(t.addTitle);
        $root.find('[data-rd-save]').text(t.add);
        $root.find('[data-rd-cancel]').prop('hidden', true);
        field('target').prop('disabled', false);
    }
    function edit(item) {
        editing = item.id;
        field('source').val(item.source); field('target').val(item.target); field('group_name').val(item.group_name);
        field('match_type').val(item.match_type); field('code').val(String(item.code)).trigger('change');
        $root.find('[data-rd-form-title]').text(t.editTitle);
        $root.find('[data-rd-save]').text(t.save);
        $root.find('[data-rd-cancel]').prop('hidden', false);
        $('#baza-helper-rd-form-card')[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        field('source').trigger('focus');
    }
    // 410 and 451 answer without a target.
    $root.on('change', '[data-rd-field="code"]', function () {
        var none = ['410', '451'].indexOf($(this).val()) !== -1;
        field('target').prop('disabled', none).toggleClass('is-disabled', none);
        if (none) field('target').val('');
    });
    $root.on('click', '[data-rd-save]', function () {
        var $b = $(this).prop('disabled', true);
        var data = { id: editing };
        ['source', 'target', 'match_type', 'code', 'group_name'].forEach(function (n) { data[n] = field(n).val(); });
        post('save', data).then(function (res) { say(res.message, false); reset(); load(); }, function (m) { say(m, true); }).always(function () { $b.prop('disabled', false); });
    });
    $root.on('click', '[data-rd-cancel]', reset);

    // ── Filters, paging, bulk ────────────────────────────────────────────────
    $root.on('input', '[data-rd-card="rules"] [data-rd-filter="search"]', function () { clearTimeout(timer); timer = setTimeout(function () { page = 1; load(); }, 300); });
    $root.on('baza-helper:page', function (event) {
        var detail = event.originalEvent.detail;
        if ('rd-rules' !== detail.key || detail.page < 1 || detail.page > pages) return;
        page = detail.page;
        load();
    });
    $root.on('change', '[data-rd-all]', function () { $root.find('[data-rd-pick]').prop('checked', this.checked); });
    // The actions for the ticked rows: links in the pop-up of the icon (turn on, turn off, delete).
    $root.on('click', '[data-rd-bulk-op]', function (event) {
        event.preventDefault();
        var what = $(this).attr('data-rd-bulk-op'), $pop = $(this).closest('.baza-helper-act-pop');
        $pop.prop('hidden', true).siblings('[data-fb-toggle]').attr('aria-expanded', 'false');
        var ids = $root.find('[data-rd-pick]:checked').map(function () { return $(this).closest('tr').data('id'); }).get();
        if (!ids.length) { say(t.pickSome, true); return; }
        var run = function () { post('bulk', { do: what, ids: ids.join(',') }).then(function () { load(); }, function (m) { say(m, true); }); };
        if (what === 'delete') confirmBox(t.confirmBulk.replace('%d', ids.length)).then(function (ok) { if (ok) run(); }); else run();
    });

    // The tabs of the screen: what is missing first, then the redirects, then the rest. The address keeps `view=`.
    function showTab(name, push) {
        var $tab = $root.find('[data-rd-tab="' + name + '"]');
        if (!$tab.length) return;
        $root.find('[data-rd-tab]').each(function () {
            var on = $(this).attr('data-rd-tab') === name;
            $(this).toggleClass('is-active', on).attr('aria-selected', on ? 'true' : 'false');
        });
        $root.find('[data-rd-panel]').each(function () { $(this).prop('hidden', $(this).attr('data-rd-panel') !== name); });
        if (window.history && history.pushState) {
            var url = new URL(window.location.href);
            url.searchParams.set('view', name);
            url.hash = '';
            history[push ? 'pushState' : 'replaceState']({ rd: 1 }, '', url.toString());
        }
    }
    $root.on('click', '[data-rd-tab]', function (event) {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || 1 === event.button) return;
        event.preventDefault();
        showTab($(this).attr('data-rd-tab'), true);
    });
    window.addEventListener('popstate', function () { showTab(new URL(window.location.href).searchParams.get('view') || 'log', false); });

    // A missing address becomes the source of a new redirect: the form is filled and focused (from the list and from the alert).
    function redirectFrom(url) {
        showTab('rules', true);
        reset();
        field('source').val(String(url).split('?')[0]);
        $('#baza-helper-rd-form-card')[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        field('target').trigger('focus');
    }

    // ── 404 list ─────────────────────────────────────────────────────────────
    var logPage = 1, logPages = 1;
    function loadLog() {
        var $holder = holder('[data-rd-log-rows]');
        Loading.start($holder);
        post('log_list', $.extend({ page: logPage }, filters('log'))).always(function () { Loading.stop($holder); }).then(function (res) {
            logPages = Math.max(1, Math.ceil((res.total || 0) / (res.per || 25)));
            // A page that no longer exists (rows deleted or filtered away): go back to the last one.
            if (logPage > logPages) { logPage = logPages; loadLog(); return; }
            BazaHelperPager.draw($root.find('[data-pager="rd-log"]')[0], logPage, logPages);
            var $body = $root.find('[data-rd-log-rows]').empty();
            res.items.forEach(function (item) {
                var $tr = $('<tr></tr>');
                $tr.append($('<td class="baza-helper-rd-url"></td>').append($('<code></code>').text(item.url).attr('title', item.url)));
                $tr.append($('<td class="baza-helper-rd-whocell"></td>').html(item.who || ''));
                $tr.append($('<td class="is-num"></td>').text(Number(item.hits).toLocaleString()));
                $tr.append($('<td class="is-time"></td>').text(item.last_seen).attr('title', item.last_seen_at || ''));
                $tr.append($('<td class="baza-helper-rd-ref"></td>').text(item.referrer || '').attr('title', item.referrer || ''));
                var $act = $('<td class="baza-helper-rd-row-actions"></td>');
                $act.append(iconButton('arrow-right', t.redirect).on('click', function () { redirectFrom(item.url); }));
                $act.append(iconButton('trash', t.ignore).on('click', function () {
                    post('log_delete', { id: item.id }).then(function () { loadLog(); load(); }, function (m) { say(m, true); });
                }));
                $body.append($tr.append($act));
            });
            // Who asked in the period (the badges are made on the server), and the alert for Google's bots.
            var $who = $root.find('[data-rd-who]').empty();
            (res.summary || []).forEach(function (row) {
                $who.append($('<div class="baza-helper-rd-who-tile"></div>').append($('<div class="baza-helper-rd-who-tile__name"></div>').html(row.who), $('<div class="baza-helper-rd-who-tile__nums"></div>').append($('<strong></strong>').text(Number(row.hits).toLocaleString()), $('<span></span>').text(t.addresses.replace('%d', row.urls)))));
            });
            $who.prop('hidden', !(res.summary || []).length);
            var $alert = $root.find('[data-rd-alert]').empty();
            if ((res.alerts || []).length) {
                var icons = window.BazaHelperIcons || {};
                $alert.append($('<div class="baza-helper-rd-alert__head"></div>').append($('<span class="baza-helper-rd-alert__icon" aria-hidden="true"></span>').html(icons.warning || ''), $('<strong></strong>').text(t.alertTitle), $('<button type="button" class="bbc-button"></button>').text(t.alertAck).on('click', function () {
                    post('log_ack').then(function (r) { say(r.message, false); loadLog(); }, function (m) { say(m, true); });
                })), $('<p></p>').text(t.alertText));
                var $list = $('<ul></ul>');
                res.alerts.forEach(function (a) {
                    $list.append($('<li></li>').append(
                        $('<code></code>').text(a.url),
                        $('<span class="baza-helper-rd-alert__who"></span>').html(a.who),
                        $('<span class="baza-helper-rd-alert__when"></span>').append($('<b></b>').text(Number(a.hits).toLocaleString() + '×'), document.createTextNode(' ' + a.when)),
                        $('<span class="baza-helper-rd-alert__actions"></span>').append(
                            iconButton('arrow-right', t.redirect).on('click', function () { redirectFrom(a.url); }),
                            iconButton('trash', t.ignore).on('click', function () {
                                post('log_delete', { id: a.id }).then(function () { loadLog(); load(); }, function (m) { say(m, true); });
                            })
                        )
                    ));
                });
                $alert.append($list);
            }
            $alert.prop('hidden', !(res.alerts || []).length);
            $root.find('[data-rd-log-empty]').prop('hidden', res.items.length > 0);
            $root.find('[data-rd-card="log"] table').prop('hidden', res.items.length === 0);
        }, function (m) { say(m, true); });
    }
    // ── The filter pop-ups (icon, groups of link choices, the choice kept with the person) ──
    function closeFilters() { $root.find('.baza-helper-act-pop').prop('hidden', true); $root.find('[data-rd-filter-toggle]').attr('aria-expanded', 'false'); }
    $root.on('click', '[data-rd-filter-toggle]', function (event) {
        event.stopPropagation();
        var $pop = $(this).siblings('.baza-helper-act-pop'), open = $pop.prop('hidden');
        closeFilters();
        $pop.prop('hidden', !open);
        if (open && window.BazaHelperPop) BazaHelperPop.fit($pop);
        $(this).attr('aria-expanded', open ? 'true' : 'false');
    });
    $root.on('click', '.baza-helper-act-pop', function (event) { event.stopPropagation(); });
    $(document).on('click', closeFilters).on('keydown', function (event) { if ('Escape' === event.key) closeFilters(); });
    $(window).on('resize scroll', function () { if (window.BazaHelperPop) $root.find('.baza-helper-act-pop:visible').each(function () { BazaHelperPop.fit($(this)); }); });
    $root.on('click', '[data-rd-opt]', function (event) {
        event.preventDefault();
        var $a = $(this), $box = $a.closest('[data-rd-filterbox]'), scope = $box.attr('data-rd-filterbox'), name = $a.attr('data-rd-opt'), value = $a.attr('data-value');
        $box.find('[data-rd-opt="' + name + '"]').removeClass('is-active');
        $a.addClass('is-active');
        // The dot on the icon: some group is off its first (default) choice.
        $box.find('.baza-helper-act-filterdot').prop('hidden', !$box.find('.baza-helper-cr-filtergroup').filter(function () { return !$(this).find('[data-rd-opt]').first().hasClass('is-active'); }).length);
        if (window.ajaxurl && $box.attr('data-filter-nonce')) $.post(window.ajaxurl, { action: 'baza_helper_filter_save', nonce: $box.attr('data-filter-nonce'), screen: 'redirects', key: scope + '_' + name, value: $a.is(':first-of-type') || $a.attr('data-value') === $box.find('[data-rd-opt="' + name + '"]').first().attr('data-value') ? '' : value });
        closeFilters();
        if ('log' === scope) { logPage = 1; loadLog(); } else { page = 1; load(); }
    });
    $root.on('baza-helper:page', function (event) {
        var detail = event.originalEvent.detail;
        if ('rd-log' !== detail.key || detail.page < 1 || detail.page > logPages) return;
        logPage = detail.page;
        loadLog();
    });
    $root.on('click', '[data-rd-log-clear]', function () {
        confirmBox(t.confirmClear).then(function (ok) { if (ok) post('log_clear').then(function (r) { say(r.message, false); loadLog(); load(); }, function (m) { say(m, true); }); });
    });

    // ── Import ───────────────────────────────────────────────────────────────
    $root.on('click', '[data-rd-import-pick]', function () { $root.find('[data-rd-import-file]').trigger('click'); });
    $root.on('change', '[data-rd-import-file]', function () {
        var file = this.files[0];
        if (!file) return;
        var reader = new FileReader();
        reader.onload = function () { $root.find('[data-rd-import-text]').val(String(reader.result || '')); };
        reader.readAsText(file);
        this.value = '';
    });
    $root.on('click', '[data-rd-import]', function () {
        var $b = $(this).prop('disabled', true);
        post('import', { data: $root.find('[data-rd-import-text]').val() }).then(function (r) { say(r.message, false); $root.find('[data-rd-import-text]').val(''); load(); }, function (m) { say(m, true); }).always(function () { $b.prop('disabled', false); });
    });

    reset();
    // The list and the log are asked for when the tab is shown, not when the settings page opens.
    var start = function () { load(); loadLog(); };
    if (window.BazaHelperTab) BazaHelperTab.whenShown($root[0], start); else start();
    // Check the redirects: duplicates, chains, loops, rules that never fire.
    $root.on('click', '#baza-helper-rd-audit-run', function () {
        var $button = $(this), $list = $('#baza-helper-rd-audit-list');
        $button.prop('disabled', true);
        post('audit').then(function (data) {
            $list.empty().prop('hidden', !data.findings.length);
            data.findings.forEach(function (f) {
                $('<li></li>').append($('<span class="baza-helper-diag-level"></span>').text(f.type)).append($('<span class="baza-helper-diag-msg"></span>').text(f.message)).appendTo($list);
            });
            say(data.message, data.findings.length > 0);
        }, function (message) { say(message, true); }).always(function () { $button.prop('disabled', false); });
    });
})(jQuery);
