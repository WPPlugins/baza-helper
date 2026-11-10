(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {}, str = window.bazaHelperUnload || {};
    var $root = $('.baza-helper-el');
    if (!$root.length) return;
    var $rules = $root.find('textarea[name="baza_helper_unload[rules]"]');
    function kb(bytes) { return bytes ? (Math.round(bytes / 102.4) / 10) + ' KB' : ''; }
    function lines() { return $rules.val().split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean); }
    function line(handle, scope) { return handle + (scope ? ' @' + scope : ''); }
    function parse(l) { var m = l.match(/^(\S+)\s*(?:@\s*(\S+))?$/); return m ? { handle: m[1], scope: m[2] || '' } : null; }
    // The place chosen in the form: '' = whole site, 'front', or '/path/' (every address that starts with it, e.g. /blog/ or /shop/cart/).
    function chosenScope() {
        var scope = $('#baza-helper-el-newscope').val();
        if (scope === 'path') scope = '/' + $.trim($('#baza-helper-el-newpath').val()).replace(/^\/+/, '').replace(/[^A-Za-z0-9_\-.\/]/g, '');
        return scope;
    }
    function save(list) { $rules.val(list.join('\n')).trigger('input').trigger('change'); drawRules(); }
    function toggle(handle, on) {
        var scope = chosenScope();
        var list = lines().filter(function (l) { var r = parse(l); return !(r && r.handle === handle && r.scope === scope); });
        if (on) list.push(line(handle, scope));
        save(list);
    }
    function scopeLabel(scope) {
        if (!scope) return str.wholeSite || 'the whole site';
        if (scope === 'front') return str.homeOnly || 'the home page only';
        return (str.pathStarts || 'addresses starting with') + ' ' + scope;
    }
    // The rules as a list: the file, where it is left out, and a button to remove that one rule.
    function drawRules() {
        var $box = $('#baza-helper-el-rulelist').empty(), items = lines().map(parse).filter(Boolean);
        if (!items.length) { $box.append($('<p class="description"></p>').text(str.noRules || 'No rules yet.')); return; }
        items.forEach(function (r) {
            var $row = $('<div class="baza-helper-el__rule"></div>');
            $row.append($('<code></code>').text(r.handle)).append($('<span class="baza-helper-el__where"></span>').text(scopeLabel(r.scope)));
            $row.append($('<button type="button" class="bbc-button" data-unrule></button>').attr({ 'data-handle': r.handle, 'data-scope': r.scope, 'aria-label': (str.remove || 'Remove') + ' ' + r.handle }).text(str.remove || 'Remove'));
            $box.append($row);
        });
    }
    // An address as one short line: a long address is cut, and a file written into the page itself (data:...;base64,...) is named, never printed.
    function shorten(file) {
        file = String(file || '');
        // The scan may hand the address with or without its "data:" start.
        if (/^(?:data:)?[a-z]+\/[a-z0-9.+-]+;base64,/i.test(file) || /^data:/i.test(file)) {
            var mime = (file.match(/^(?:data:)?([^;,]*)/i) || [])[1] || '';
            return 'data: ' + (mime || 'inline') + ', ' + kb(file.length);
        }
        return file.length > 110 ? file.slice(0, 80) + '…' + file.slice(-24) : file;
    }
    function render(data) {
        var $out = $('#baza-helper-el-result').empty();
        var ruled = {}, scope = chosenScope(), $names = $('#baza-helper-el-handles').empty();
        lines().map(parse).filter(Boolean).forEach(function (r) { if (r.scope === scope) ruled[r.handle] = true; });
        if (!data.groups || !data.groups.length) { $out.append($('<p class="description"></p>').text(str.empty || '')); return; }
        data.groups.forEach(function (group) {
            var title = document.createDocumentFragment();
            title.appendChild($('<strong></strong>').text(group.label)[0]);
            title.appendChild($('<span></span>').text((str.total || '') + ': ' + group.items.length + (group.bytes ? ', ' + kb(group.bytes) : ''))[0]);
            var $box = window.BazaHelperAccordion.create({ title: title, className: 'baza-helper-el__group is-compact' });
            var $list = $('<ul></ul>');
            group.items.forEach(function (item) {
                var $li = $('<li></li>');
                var $label = $('<label></label>');
                var $check = $('<input type="checkbox">').prop('disabled', !item.handle || group.type === 'core').prop('checked', !!ruled[item.handle]).attr('data-handle', item.handle);
                if (item.handle) $names.append($('<option></option>').attr('value', item.handle));
                $label.append($check).append($('<code></code>').text(item.handle || shorten(item.file)).attr('title', item.handle ? '' : String(item.file || '').slice(0, 300)));
                var where = item.pages ? ', ' + (str.onPages || '').replace('%1$d', item.pages.length).replace('%2$d', data.total) : '';
                var $note = $('<small></small>').text((item.kind === 'js' ? str.js : str.css) + (item.bytes ? ', ' + kb(item.bytes) : '') + where + (item.handle ? '' : ', ' + str.noHandle));
                if (item.pages) $note.attr('title', item.pages.slice(0, 12).join('\n') + (item.pages.length > 12 ? '\n…' : ''));
                $li.append($label).append($note);
                $list.append($li);
            });
            $box.find('.baza-helper-acc-body').append($list);
            $out.append($box);
        });
    }
    // The ticks of the scan follow the place chosen in the form (a file can be ruled out on one page and not on another).
    function syncTicks() {
        var scope = chosenScope(), ruled = {};
        lines().map(parse).filter(Boolean).forEach(function (r) { if (r.scope === scope) ruled[r.handle] = true; });
        $('#baza-helper-el-result input[type="checkbox"]').each(function () { $(this).prop('checked', !!ruled[$(this).attr('data-handle')]); });
    }
    $root.on('change', '#baza-helper-el-newscope', function () { $root.find('.baza-helper-el__addpath').prop('hidden', this.value !== 'path'); syncTicks(); });
    $root.on('input', '#baza-helper-el-newpath', syncTicks);
    $root.on('click', '[data-unrule]', function () {
        var handle = $(this).attr('data-handle'), scope = $(this).attr('data-scope');
        save(lines().filter(function (l) { var r = parse(l); return !(r && r.handle === handle && r.scope === scope); }));
    });
    $root.on('click', '#baza-helper-el-addrule', function () {
        var handle = $.trim($('#baza-helper-el-newhandle').val()).replace(/[^A-Za-z0-9_.\-]/g, '');
        var scope = chosenScope();
        if (!handle || scope === '/') { if (window.BazaHelperNotice) BazaHelperNotice(str.needHandle || 'Type the handle of a file and, for a section, its address.', true); return; }
        if (!lines().some(function (l) { var r = parse(l); return r && r.handle === handle && r.scope === scope; })) save(lines().concat(line(handle, scope)));
        $('#baza-helper-el-newhandle').val('');
    });
    $rules.on('input change', drawRules);
    drawRules();
    $root.on('change', '#baza-helper-el-result input[type="checkbox"]', function () { toggle($(this).attr('data-handle'), this.checked); });
    $root.on('click', '#baza-helper-el-scan', function () {
        var $button = $(this);
        if (!$button.data('label')) $button.data('label', $button.text());
        $button.prop('disabled', true).text(str.scanning || '');
        $.post(cfg.ajaxUrl, { action: 'baza_helper_unload_scan', nonce: cfg.nonce }).done(function (response) {
            if (response && response.success) render(response.data);
            else if (window.BazaHelperNotice) BazaHelperNotice((response && response.data && response.data.message) || cfg.error, true);
        }).fail(function (xhr) {
            var d = xhr && xhr.responseJSON && xhr.responseJSON.data;
            if (window.BazaHelperNotice) BazaHelperNotice((d && d.message) || cfg.error, true);
        }).always(function () { $button.prop('disabled', false).text($button.data('label')); });
    });
    // The whole site: the plugin lists a sample of its pages (the home page, the archives, a few of each type), each page is read in turn, and the files
    // are shown with the number of pages that load them, so a file that only a shop or a form page needs is not ruled out of the home page by mistake.
    $root.on('click', '#baza-helper-el-scan-all', function () {
        var $button = $(this).prop('disabled', true), toast = window.BazaHelperToast, live = null, failed = 0;
        var done = function () { $button.prop('disabled', false); if (live && toast) toast.dismiss(live, 0); };
        $.post(cfg.ajaxUrl, { action: 'baza_helper_unload_plan', nonce: cfg.nonce }).done(function (response) {
            var pages = response && response.success && response.data ? response.data.pages : [];
            if (!pages.length) { done(); if (window.BazaHelperNotice) BazaHelperNotice(cfg.error, true); return; }
            var merged = {}, order = [], read = 0, index = 0;
            if (toast) live = toast.show(str.scanning || 'Scanning…', { type: 'working', timeout: 0 });
            var next = function () {
                if (index >= pages.length) { finish(); return; }
                var page = pages[index++];
                if (toast && live) toast.update(live, (str.scanPage || '').replace('%1$d', index).replace('%2$d', pages.length));
                $.post(cfg.ajaxUrl, { action: 'baza_helper_unload_scan', nonce: cfg.nonce, url: page.url }).done(function (r) {
                    if (!(r && r.success)) { failed++; return; }
                    read++;
                    (r.data.groups || []).forEach(function (group) {
                        var g = merged[group.key] = merged[group.key] || { key: group.key, label: group.label, type: group.type, items: {}, bytes: 0 };
                        group.items.forEach(function (item) {
                            var id = item.kind + '|' + (item.handle || '') + '|' + item.file;
                            var m = g.items[id] = g.items[id] || { kind: item.kind, handle: item.handle, file: item.file, bytes: item.bytes, pages: [] };
                            m.pages.push(page.label);
                        });
                    });
                }).fail(function () { failed++; }).always(next);
            };
            var finish = function () {
                var groups = Object.keys(merged).map(function (k) {
                    var g = merged[k], items = Object.keys(g.items).map(function (i) { return g.items[i]; }).sort(function (a, b) { return b.pages.length - a.pages.length; });
                    return { key: g.key, label: g.label, type: g.type, items: items, bytes: items.reduce(function (t, i) { return t + (i.bytes || 0); }, 0) };
                }).sort(function (a, b) { return b.bytes - a.bytes; });
                done();
                render({ groups: groups, total: read });
                if (window.BazaHelperNotice) BazaHelperNotice((str.scanDone || '').replace('%d', read) + (failed ? ' ' + failed + ' ' + (str.pagesFailed || '') : ''), failed > 0 && !read);
            };
            next();
        }).fail(function () { done(); if (window.BazaHelperNotice) BazaHelperNotice(cfg.error, true); });
    });
})(jQuery);
