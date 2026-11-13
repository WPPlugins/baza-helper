(function ($) {
    'use strict';
    var cfg = window.bazaHelperOrder || {}, t = cfg.i18n || {}, $list = $('#the-list'), $table, $status, dragging = false, saveTimer = 0, flashed = null;
    if (!cfg.action || !$list.length || !$.fn.sortable) return;

    var grip = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><g fill="currentColor"><circle cx="9" cy="6" r="1.7"/><circle cx="15" cy="6" r="1.7"/><circle cx="9" cy="12" r="1.7"/><circle cx="15" cy="12" r="1.7"/><circle cx="9" cy="18" r="1.7"/><circle cx="15" cy="18" r="1.7"/></g></svg>';
    var rows = cfg.row + '[id^="' + cfg.prefix + '"]';
    $table = $list.closest('table').addClass('baza-helper-order-table');

    // A failed save is the only message; a saved order shows by a short highlight of the row that moved.
    function fail() {
        if (!$status) $status = $('<span class="baza-helper-order-status is-error" role="alert"></span>').insertAfter($('.wp-header-end').first());
        $status.text(t.failed);
    }

    function level($row) {
        var match = /(?:^|\s)level-(\d+)(?:\s|$)/.exec($row.attr('class') || '');
        return match ? parseInt(match[1], 10) : 0;
    }

    // The rows below a row that are its children (deeper level), in a tree list of pages or terms.
    function family($row) {
        var depth = level($row), found = $();
        $row.nextAll(rows).each(function () {
            if (level($(this)) <= depth) return false;
            found = found.add(this);
        });
        return found;
    }

    // The row a row hangs under: the nearest row above it that is one level up (null at the top level).
    function parentOf($row) {
        var depth = level($row), parent = null;
        if (!depth) return null;
        $row.prevAll(rows).each(function () {
            if (level($(this)) < depth) { parent = this; return false; }
        });
        return parent;
    }

    // Every row carries a handle: in the check column when the user has one (bulk actions), else in the row's first cell.
    function handles() {
        $list.children(rows).each(function () {
            var $row = $(this);
            if ($row.find('.baza-helper-order-handle').length) return;
            var $handle = $('<span class="baza-helper-order-handle" role="button" tabindex="0"></span>').attr('aria-label', t.label || '').attr('data-baza-helper-tip', t.label || '').html(grip), $check = $row.children('.check-column').first();
            if ($check.length) $check.append($handle);
            else $row.children('th,td').first().prepend($handle.addClass('is-inline'));
        });
    }

    function rowIds() {
        return $list.children(rows).map(function () { return this.id.replace(cfg.prefix, ''); }).get();
    }

    function save() {
        var ids = rowIds(), data = { action: cfg.action, nonce: cfg.nonce, ids: ids }, $moved = flashed;
        data[cfg.field] = cfg.key;
        $list.sortable('disable');
        $.post(cfg.ajaxUrl, data).done(function (response) {
            if (!(response && response.success)) { fail(); return; }
            if ($status) { $status.remove(); $status = null; }
            if ($moved && $moved.length) {
                $moved.addClass('baza-helper-order-saved');
                window.setTimeout(function () { $moved.removeClass('baza-helper-order-saved'); }, 1600);
            }
        }).fail(fail).always(function () { $list.sortable('enable'); });
    }

    handles();
    // Rows added later (a term added without reloading) get theirs too. The list also changes while a row is dragged (the placeholder);
    // that must not touch the drag, so only real rows added outside a drag count.
    if (window.MutationObserver) {
        new MutationObserver(function (records) {
            if (dragging) return;
            var added = records.some(function (record) {
                return Array.prototype.some.call(record.addedNodes, function (node) { return node.nodeType === 1 && $(node).is(rows) && !$(node).is('.ui-sortable-helper,.ui-sortable-placeholder'); });
            });
            if (added) { handles(); $list.sortable('refresh'); }
        }).observe($list[0], { childList: true });
    }

    var origin = null, before = '';

    // While a row is dragged the rest of the table must stay as it is. The dragged row is taken out of the table, and a table that sizes its columns
    // from its content (one with a wide cell in that row: the language flags) shares the room again among the rows that are left, so the columns
    // jump and the titles wrap. The columns are pinned to the widths they have now, with the table, and let go when the row is dropped.
    function freeze() {
        var $heads = $table.find('thead tr').first().children().filter(function () { return $(this).css('display') !== 'none'; });
        if (!$heads.length) return;
        var $cols = $('<colgroup class="baza-helper-order-cols"></colgroup>');
        $heads.each(function () { $cols.append($('<col>').css('width', this.getBoundingClientRect().width + 'px')); });
        var box = $table[0].getBoundingClientRect().width;
        $table.children('.baza-helper-order-cols').remove();
        $table.prepend($cols).css({ tableLayout: 'fixed', width: box + 'px' });
    }
    function thaw() {
        $table.children('.baza-helper-order-cols').remove();
        $table.css({ tableLayout: '', width: '' });
    }

    $list.addClass('baza-helper-order-on').sortable({
        items: '> ' + rows,
        handle: '.baza-helper-order-handle',
        cancel: '',
        axis: 'y',
        cursor: 'grabbing',
        tolerance: 'pointer',
        forcePlaceholderSize: true,
        placeholder: 'baza-helper-order-placeholder',
        helper: function (event, row) {
            // The dragged row keeps the size of the row it was lifted from. Taken out of the table it would measure its cells on its own and come
            // out wider than the table (wrapped titles, long words, a column more or less than the others), so every cell gets the exact width it
            // has now (border box, as it is drawn - the content width of .width() ignores the padding and the borders) and the row is a fixed layout.
            freeze();
            var box = $table[0].getBoundingClientRect().width;
            var widths = row.children().map(function () { return this.getBoundingClientRect().width; }).get();
            row.children().each(function (i) {
                $(this).css({ boxSizing: 'border-box', width: widths[i] + 'px', minWidth: widths[i] + 'px', maxWidth: widths[i] + 'px', overflow: 'hidden' });
            });
            row.css({ display: 'table', tableLayout: 'fixed', width: box + 'px' });
            return row;
        },
        start: function (event, ui) {
            dragging = true;
            var kids = family(ui.item);
            before = rowIds().join(',');
            origin = { prev: ui.item.prevAll(rows).first(), parent: parentOf(ui.item), kids: kids };
            // A row of a tree travels with its children; they are out of the way while it is dragged.
            kids.hide();
            ui.placeholder.html('<td colspan="' + ui.item.children().length + '"></td>').css('height', ui.item.outerHeight());
            $table.addClass('is-sorting');
            ui.item.addClass('is-lifted');
        },
        stop: function (event, ui) {
            var item = ui.item, kids = origin ? origin.kids : $();
            item.removeAttr('style').children().removeAttr('style');
            // Under another parent is not an order change: the row goes back where it was.
            if (origin && parentOf(item) !== origin.parent) {
                if (origin.prev.length) origin.prev.after(item); else $list.prepend(item);
            }
            // The children come back right behind their row, then the new order is compared with the old one.
            if (kids.length) item.after(kids.show());
            item.removeClass('is-lifted');
            $table.removeClass('is-sorting');
            thaw();
            window.setTimeout(function () { dragging = false; }, 0);
            if (rowIds().join(',') !== before) {
                flashed = item.add(kids);
                save();
            }
        }
    });

    // The keyboard: Up and Down on a focused handle move the row one place.
    $list.on('keydown', '.baza-helper-order-handle', function (event) {
        if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
        var $row = $(this).closest(rows), kids = family($row), depth = level($row), parent = parentOf($row), target;
        event.preventDefault();
        if (event.key === 'ArrowUp') {
            target = $row.prevAll(rows).filter(function () { return level($(this)) === depth; }).first();
            if (!target.length || parentOf(target) !== parent) return;
            target.before($row);
            $row.after(kids);
        } else {
            target = $row.nextAll(rows).filter(function () { return level($(this)) === depth; }).first();
            if (!target.length || parentOf(target) !== parent) return;
            var below = family(target);
            $row.insertAfter(below.length ? below.last() : target);
            $row.after(kids);
        }
        $(this).trigger('focus');
        flashed = $row.add(kids);
        window.clearTimeout(saveTimer);
        saveTimer = window.setTimeout(save, 450);
    });
})(jQuery);
