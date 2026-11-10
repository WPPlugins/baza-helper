(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};
    var t = (window.bazaHelperMediaSync || {}).i18n || {};
    var $results, $progress, $apply, $bar, $report;

    function notice(message, isError) {
        if (window.BazaHelperNotice) BazaHelperNotice(message, !!isError);
    }
    function fmt(text) {
        var args = Array.prototype.slice.call(arguments, 1), i = 0;
        return String(text).replace(/%(\d+\$)?d/g, function () { return args[i++]; });
    }
    function el(tag, cls, text) {
        var $node = $(document.createElement(tag));
        if (cls) $node.addClass(cls);
        if (text !== undefined && text !== null) $node.text(text);
        return $node;
    }

    // A small picture with its name (names and addresses are set as text, never as markup).
    function thumb(image) {
        var $box = el('span', 'baza-helper-ms__img');
        if (image.thumb) $box.append($(document.createElement('img')).attr({ src: image.thumb, alt: '', loading: 'lazy' }));
        $box.append(el('span', 'baza-helper-ms__name', image.label || ''));
        return $box;
    }

    function previewRow(label, parts) {
        var $row = el('div', 'baza-helper-ms__strip');
        $row.append(el('span', 'baza-helper-ms__tag', label));
        parts.forEach(function (part) { $row.append(part); });
        return $row;
    }

    function itemNode(item, orig, trans) {
        var $li = el('li', 'baza-helper-ms__item is-' + item.status);
        var $head = el('div', 'baza-helper-ms__head');
        if (item.status === 'insert') {
            var $box = $(document.createElement('input')).attr({ type: 'checkbox', checked: 'checked' }).addClass('baza-helper-ms-pick').data({ orig: orig, trans: trans, uid: item.uid });
            $head.append($box);
        } else {
            $head.append(el('span', 'baza-helper-ms__nobox'));
        }
        $head.append(thumb(item.image));
        if (item.images && item.images.length > 1) $head.append(el('span', 'baza-helper-ms__more', '+' + (item.images.length - 1) + ' ' + (t.more || '')));
        $head.append(el('span', 'baza-helper-ms__chip is-' + item.status, t[item.status] || item.status));
        $li.append($head);
        if (item.where) $li.append(el('p', 'baza-helper-ms__where', item.where));
        if (item.reason) $li.append(el('p', 'description', item.reason));
        if (item.status === 'insert') {
            var beforeParts = [], afterParts = [];
            if (item.prev) { beforeParts.push(el('span', 'baza-helper-ms__block', item.prev)); afterParts.push(el('span', 'baza-helper-ms__block', item.prev)); }
            else { beforeParts.push(el('span', 'baza-helper-ms__block is-edge', item.next ? t.startOfPage : t.empty)); afterParts.push(el('span', 'baza-helper-ms__block is-edge', item.next ? t.startOfPage : '')); }
            afterParts.push(thumb(item.image).addClass('is-new'));
            if (item.next) { beforeParts.push(el('span', 'baza-helper-ms__block', item.next)); afterParts.push(el('span', 'baza-helper-ms__block', item.next)); }
            else if (item.prev) { beforeParts.push(el('span', 'baza-helper-ms__block is-edge', t.endOfPage)); afterParts.push(el('span', 'baza-helper-ms__block is-edge', t.endOfPage)); }
            $li.append(previewRow(t.before, beforeParts), previewRow(t.after, afterParts));
            if (item.caption) $li.append(el('p', 'description', t.caption));
        }
        return $li;
    }

    function link(url, text) {
        return $(document.createElement('a')).attr({ href: url, target: '_blank', rel: 'noopener' }).text(text);
    }

    function groupNode(group) {
        var $card = el('section', 'baza-helper-ms__group');
        var $title = el('h4');
        $title.append(el('span', 'baza-helper-ms__lang', group.lang || ''), ' ', link(group.edit, group.title || ('#' + group.id)));
        $card.append($title);
        group.translations.forEach(function (tr) {
            var $tr = el('div', 'baza-helper-ms__trans');
            var $h = el('div', 'baza-helper-ms__transhead');
            var $all = $(document.createElement('input')).attr({ type: 'checkbox', checked: 'checked', 'aria-label': t.selectAll }).addClass('baza-helper-ms-all');
            $h.append($all, el('span', 'baza-helper-ms__lang', tr.lang), ' ', link(tr.edit, tr.title || ('#' + tr.id)), el('span', 'description', ', ' + tr.kind + ', ' + tr.status));
            $tr.append($h);
            var $list = el('ul', 'baza-helper-ms__items');
            tr.items.forEach(function (item) { $list.append(itemNode(item, group.id, tr.id)); });
            $tr.append($list);
            if (!$list.find('.baza-helper-ms-pick').length) $all.prop({ checked: false, disabled: true });
            $card.append($tr);
        });
        return $card;
    }

    function recount() {
        var n = $results.find('.baza-helper-ms-pick:checked').length;
        $apply.prop('disabled', n === 0).text(n ? fmt(t.applyCount, n) : t.apply);
    }

    function scan(offset) {
        $.post(cfg.ajaxUrl, { action: 'baza_helper_media_sync_scan', nonce: cfg.nonce, offset: offset }).done(function (response) {
            if (!response || !response.success) {
                notice((response && response.data && response.data.message) || cfg.error, true);
                $('#baza-helper-ms-scan').prop('disabled', false);
                $progress.text('');
                return;
            }
            var d = response.data;
            (d.groups || []).forEach(function (g) { $results.append(groupNode(g)); });
            showResults();
            $progress.text(fmt(t.progress, Math.min(d.next || d.total, d.total), d.total));
            recount();
            if (d.done || !d.next) {
                $('#baza-helper-ms-scan').prop('disabled', false);
                $progress.text('');
                if (!$results.children().length) $results.append(el('p', 'description', t.nothing));
                showResults();
                $bar.prop('hidden', !$results.find('.baza-helper-ms-pick').length);
            } else {
                scan(d.next);
            }
        }).fail(function () {
            notice(cfg.error, true);
            $('#baza-helper-ms-scan').prop('disabled', false);
        });
    }

    // The plugin's own question dialog, not the browser's.
    function ask(message) {
        return window.BazaHelperConfirm && BazaHelperConfirm.confirm ? BazaHelperConfirm.confirm(message) : Promise.resolve(false);
    }
    // The results box is hidden while it is empty.
    function showResults() { $results.prop('hidden', !$results.children().length); }

    $(document).on('click', '#baza-helper-ms-scan', function () {
        $results = $('#baza-helper-ms-results').empty().prop('hidden', true);
        $progress = $('#baza-helper-ms-progress').text(t.scanning);
        $apply = $('#baza-helper-ms-apply');
        $bar = $('#baza-helper-ms-bar').prop('hidden', true);
        $report = $('#baza-helper-ms-report').empty().prop('hidden', true);
        $(this).prop('disabled', true);
        scan(0);
    });

    $(document).on('change', '.baza-helper-ms-pick', recount);
    $(document).on('change', '.baza-helper-ms-all', function () {
        $(this).closest('.baza-helper-ms__trans').find('.baza-helper-ms-pick').prop('checked', this.checked);
        recount();
    });

    function reportNode(data) {
        var $out = el('div', 'baza-helper-ms__done');
        $out.append(el('h4', null, t.report));
        var $posts = el('div', 'baza-helper-ms__posts');
        (data.posts || []).forEach(function (p) {
            var $p = el('div', 'baza-helper-ms__post'), $head = el('div', 'baza-helper-ms__posthead');
            $head.append(link(p.edit, p.title || ('#' + p.id)), ' ', el('code', null, p.lang || ''));
            $p.append($head);
            if (p.error) $p.append(el('p', 'baza-helper-ms__err', p.error));
            var $ul = el('ul', 'baza-helper-ms__changes');
            (p.changes || []).forEach(function (c) { $ul.append(el('li', null, t.inserted + ': ' + c.image + (c.where ? ' (' + c.where + ')' : ''))); });
            (p.failed || []).forEach(function (c) { $ul.append(el('li', 'baza-helper-ms__err', t.failed + ': ' + c.image)); });
            $p.append($ul);
            $posts.append($p);
        });
        $out.append($posts);
        return $out;
    }

    $(document).on('click', '#baza-helper-ms-apply', function () {
        var map = {};
        $results.find('.baza-helper-ms-pick:checked').each(function () {
            var d = $(this).data(), key = d.orig + '>' + d.trans;
            (map[key] = map[key] || { orig: d.orig, trans: d.trans, uids: [] }).uids.push(d.uid);
        });
        var selection = Object.keys(map).map(function (k) { return map[k]; });
        if (!selection.length) return;
        var $clicked = $(this);
        ask(t.confirm).then(function (ok) {
            if (!ok) return;
            var $button = $clicked.prop('disabled', true).text(t.applying);
            $.post(cfg.ajaxUrl, { action: 'baza_helper_media_sync_apply', nonce: cfg.nonce, selection: JSON.stringify(selection) }).done(function (response) {
                if (!response || !response.success) {
                    notice((response && response.data && response.data.message) || cfg.error, true);
                    return;
                }
                $results.empty().prop('hidden', true);
                $bar.prop('hidden', true);
                $report.empty().append(reportNode(response.data)).prop('hidden', false);
                notice(t.report + ': OK');
            }).fail(function () { notice(cfg.error, true); }).always(function () { $button.prop('disabled', false).text(t.apply); });
        });
    });

    function undo(run, force, $button) {
        $.post(cfg.ajaxUrl, { action: 'baza_helper_media_sync_undo', nonce: cfg.nonce, run: run, force: force ? 1 : 0 }).done(function (response) {
            if (!response || !response.success) { notice(cfg.error, true); return; }
            var d = response.data;
            if (d.changed && d.changed.length && !force) {
                return ask(t.undoForce).then(function (ok) { if (ok) undo(run, true, $button); });
            }
            if (d.restored && d.restored.length) {
                notice(t.undone);
                $button.closest('.baza-helper-ms__run').find('.baza-helper-ms__post').addClass('is-undone');
                $button.replaceWith(el('em', 'baza-helper-ms__by', t.undone));
            }
        }).fail(function () { notice(cfg.error, true); });
    }

    $(document).on('click', '.baza-helper-ms-undo', function () {
        var $button = $(this), run = $button.closest('.baza-helper-ms__run').data('run');
        ask(t.undoConfirm).then(function (ok) { if (ok) undo(run, false, $button); });
    });
})(jQuery);
