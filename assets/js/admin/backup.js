(function ($) {
    'use strict';
    var cfg = window.bazaHelperBackup || {};
    var $root = $('#baza-helper-backup');
    if (!$root.length) return;

    var t = cfg.i18n || {};
    var source = '';
    var busy = false;

    function notice(message, isError) {
        if (window.BazaHelperNotice) BazaHelperNotice(message, !!isError);
    }
    function post(action, data, extra) {
        return $.ajax($.extend({
            url: cfg.ajaxUrl,
            method: 'POST',
            data: $.extend({ action: 'baza_helper_backup_' + action, nonce: cfg.nonce }, data || {})
        }, extra || {})).then(function (response) {
            if (response && response.success) return response.data;
            return $.Deferred().reject((response && response.data && response.data.message) || t.failed).promise();
        }, function (xhr) {
            var message = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
            return $.Deferred().reject(message || t.failed).promise();
        });
    }
    function sleep(ms) { return new Promise(function (resolve) { setTimeout(resolve, ms); }); }
    function confirmBox(message) {
        if (window.BazaHelperConfirm && BazaHelperConfirm.confirm) return BazaHelperConfirm.confirm(message);
        return Promise.resolve(false);
    }

    // ── Progress card ────────────────────────────────────────────────────────
    var $run = $root.find('[data-bk-run]');
    function runShow(title) {
        $run.prop('hidden', false);
        $run.find('[data-bk-run-title]').text(title);
        runUpdate(0, '');
        $run[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    function runUpdate(pct, text) {
        pct = Math.max(0, Math.min(100, Math.round(pct || 0)));
        $run.find('[data-bk-run-pct]').text(pct + '%');
        $run.find('[data-bk-run-bar]').css('width', pct + '%');
        if (text != null) {
            var same = text === $run.find('[data-bk-run-title]').text();
            $run.find('[data-bk-run-text]').text(same ? '' : text).prop('hidden', same || !text);
        }
    }
    function lock(on) {
        busy = on;
        $root.find('button, [data-bk-drop]').prop('disabled', on).toggleClass('is-busy', on);
        // Links that look like buttons (Download) cannot be disabled: they are made inert while a job runs.
        $root.find('a.bbc-button').attr('aria-disabled', on ? 'true' : null).css({ 'pointer-events': on ? 'none' : '', opacity: on ? '.5' : '' }).toggleClass('is-busy', on);
    }

    // ── Generic stepped job ──────────────────────────────────────────────────
    // start() returns the first state; step(state) the next one. Resolves with the final state.
    function drive(first, step, label) {
        var attempts = 0;
        return new Promise(function (resolve, reject) {
            function handle(state) {
                attempts = 0;
                runUpdate(state.progress, label);
                if (state.error) { reject(state.error); return; }
                if (state.done) { resolve(state); return; }
                next(state);
            }
            function next(state) {
                step(state).then(handle, function (message) {
                    if (++attempts <= 5) { sleep(1500).then(function () { next(state); }); return; }
                    reject(message);
                });
            }
            handle(first);
        });
    }

    // ── Export ───────────────────────────────────────────────────────────────
    function runExport(options, title) {
        runShow(title);
        return post('export_start', options).then(function (first) {
            return drive(first, function (s) { return post('export_step', { id: s.id }); }, t.exporting);
        });
    }
    function addArchiveRow(state) {
        var $list = $root.find('[data-bk-archives]');
        var $li = $('<li></li>').attr('data-bk-source', 'archives/' + state.archive);
        $('<span class="baza-helper-bk-name"></span>').text(state.archive).appendTo($li);
        $('<span class="baza-helper-bk-meta"></span>').text(state.size).appendTo($li);
        $('<a class="bbc-button"></a>').attr('href', state.download).text(t.download).appendTo($li);
        $('<button type="button" class="bbc-button" data-bk-use></button>').text(t.restore).appendTo($li);
        $('<button type="button" class="bbc-button" data-bk-delete></button>').text(t.remove).appendTo($li);
        $list.prop('hidden', false).prepend($li);
        syncLists();
    }

    $root.on('click', '[data-bk-export]', function () {
        if (busy) return;
        var parts = $root.find('[data-bk-part]:checked').map(function () { return $(this).data('bk-part'); }).get();
        var db = $root.find('[data-bk-db]').is(':checked') ? '1' : '0';
        if (db === '0' && !parts.length) { notice(t.chooseWhat, true); return; }
        lock(true);
        runExport({ db: db, parts: parts, label: $root.find('[data-bk-label]').val() }, t.exporting).then(function (state) {
            runUpdate(100, t.exported);
            addArchiveRow(state);
            notice(t.exported, false);
        }).catch(function (message) {
            runUpdate(0, message);
            notice(message, true);
        }).then(function () { lock(false); });
    });

    // ── Getting a file in ────────────────────────────────────────────────────
    function uid() {
        var out = '';
        for (var i = 0; i < 16; i++) out += Math.floor(Math.random() * 16).toString(16);
        return out;
    }
    function upload(file) {
        if (busy) return;
        if (!/\.(zip|bbcz|sql)$/i.test(file.name)) { notice(t.badType, true); return; }
        lock(true);
        runShow(t.uploading + ' ' + file.name);
        var id = uid(), size = file.size, chunk = cfg.chunk || 2097152, offset = 0;
        function send() {
            var end = Math.min(size, offset + chunk), form = new FormData();
            form.append('action', 'baza_helper_backup_upload');
            form.append('nonce', cfg.nonce);
            form.append('uid', id);
            form.append('name', file.name);
            form.append('offset', offset);
            form.append('last', end >= size ? '1' : '0');
            form.append('chunk', file.slice(offset, end), 'chunk');
            return post('upload', null, { data: form, processData: false, contentType: false }).then(function (data) {
                offset = end;
                runUpdate(size ? (offset / size) * 100 : 100, '');
                if (!data.done) return send();
                return data;
            });
        }
        send().then(function (data) {
            runUpdate(100, t.uploaded);
            lock(false);
            return choose(data.source);
        }).catch(function (message) {
            runUpdate(0, message);
            notice(message, true);
            lock(false);
        });
    }
    var $drop = $root.find('[data-bk-drop]'), $file = $root.find('[data-bk-file]');
    // The file input sits inside the drop area, so its own click bubbles back here: ignored, or it would open itself again and again.
    $drop.on('click keydown', function (e) {
        if (e.target === $file[0] || busy) return;
        if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
        e.preventDefault();
        $file[0].click();
    });
    $file.on('click', function (e) { e.stopPropagation(); });
    $file.on('change', function () { if (this.files[0]) upload(this.files[0]); this.value = ''; });
    $drop.on('dragenter dragover', function (e) { e.preventDefault(); $drop.addClass('is-over'); });
    $drop.on('dragleave drop', function (e) { e.preventDefault(); $drop.removeClass('is-over'); });
    $drop.on('drop', function (e) {
        var files = e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files;
        if (files && files[0]) upload(files[0]);
    });
    document.addEventListener('paste', function (e) {
        if (!$root.is(':visible') || busy) return;
        var data = e.clipboardData;
        if (!data) return;
        if (data.files && data.files[0]) { e.preventDefault(); upload(data.files[0]); return; }
    });


    // Lists and their empty messages follow what is actually in them (after a delete, an add, an import).
    function syncLists() {
        var $archives = $root.find('[data-bk-archives]'), $in = $root.find('[data-bk-incoming]');
        var hasArchives = $archives.children('li').length > 0;
        $archives.prop('hidden', !hasArchives);
        $root.find('[data-bk-none]').prop('hidden', hasArchives);
        $in.prop('hidden', $in.find('li').length === 0);
    }

    // ── Choosing what to import ──────────────────────────────────────────────
    var $plan = $root.find('[data-bk-plan]');
    function choose(src) {
        return post('inspect', { source: src }).then(function (info) {
            source = src;
            $plan.prop('hidden', false);
            $plan.find('[data-bk-plan-name]').text(src.replace(/^[a-z]+\//, ''));
            var facts = [[t.size, info.size], [t.created, info.created], [t.site, info.site], [t.wp, info.wp], [t.tables, info.tables], [t.files, info.files]];
            var $dl = $plan.find('[data-bk-facts]').empty();
            facts.forEach(function (f) {
                if (f[1] === '' || f[1] == null || f[1] === 0) return;
                $('<div></div>').append($('<dt></dt>').text(f[0])).append($('<dd></dd>').text(f[1])).appendTo($dl);
            });
            var $w = $plan.find('[data-bk-warnings]').empty();
            (info.warnings || []).forEach(function (w) { $('<li></li>').text(w).appendTo($w); });
            $plan.find('[data-bk-do-db]').prop('checked', !!info.has_db).prop('disabled', !info.has_db || info.mode === 'sql');
            $plan.find('[data-bk-do-files]').prop('checked', !!info.has_files).prop('disabled', !info.has_files);
            $plan.find('[data-bk-safety]').prop('checked', true);
            $plan.find('[data-bk-from]').val(info.from);
            $plan.find('[data-bk-to]').val(info.to);
            $plan[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }, function (message) {
            notice(message, true);
        });
    }
    $root.on('click', '[data-bk-use]', function () {
        if (busy) return;
        choose($(this).closest('[data-bk-source]').data('bk-source'));
    });
    $root.on('click', '[data-bk-delete]', function () {
        if (busy) return;
        var $li = $(this).closest('[data-bk-source]'), src = $li.data('bk-source');
        var name = src.replace(/^[a-z]+\//, '');
        confirmBox(t.confirmDelete.replace('%s', name)).then(function (ok) {
            if (!ok) return;
            // While it is deleted every button waits and the card says what is going on.
            lock(true);
            var $button = $li.find('[data-bk-delete]').text(t.deleting || 'Deleting…');
            $li.addClass('is-deleting');
            runShow((t.deleting || 'Deleting…') + ' ' + name);
            runUpdate(50, '');
            post('delete', { source: src }).then(function () {
                runUpdate(100, '');
                $li.remove();
                syncLists();
                if (source === src) { source = ''; $plan.prop('hidden', true); }
            }, function (message) {
                $li.removeClass('is-deleting');
                $button.text(t.remove);
                notice(message, true);
            }).always(function () {
                lock(false);
                setTimeout(function () { $run.prop('hidden', true); }, 600);
            });
        });
    });

    // ── Import ───────────────────────────────────────────────────────────────
    $root.on('click', '[data-bk-import]', function () {
        if (busy || !source) return;
        var db = $plan.find('[data-bk-do-db]').is(':checked'), files = $plan.find('[data-bk-do-files]').is(':checked');
        if (!db && !files) { notice(t.chooseWhat, true); return; }
        var data = {
            source: source,
            db: db ? '1' : '0',
            files: files ? '1' : '0',
            from: $.trim($plan.find('[data-bk-from]').val()),
            to: $.trim($plan.find('[data-bk-to]').val())
        };
        var safety = db && $plan.find('[data-bk-safety]').is(':checked');
        confirmBox(t.confirmImport).then(function (ok) {
            if (!ok) return;
            lock(true);
            var before = safety ? runExport({ db: '1', parts: [], label: 'before-import' }, t.safety).then(function (state) {
                addArchiveRow(state);
            }) : Promise.resolve();
            before.then(function () {
                runShow(t.importing);
                return post('import_start', data);
            }).then(function (first) {
                var token = first.token;
                return drive(first, function (s) {
                    // The login may be replaced mid-way; the job's own token carries on.
                    return post('import_step', { id: s.id, token: token, nonce: '' });
                }, t.importing);
            }).then(function (state) {
                runUpdate(100, t.imported.replace('%d', state.replaced));
                $run.find('[data-bk-run-text]').append(' ').append($('<a></a>').attr('href', state.login).text(t.signIn));
                notice(t.imported.replace('%d', state.replaced), false);
            }).catch(function (message) {
                runUpdate(0, message);
                notice(message, true);
            }).then(function () { lock(false); });
        });
    });
})(jQuery);
