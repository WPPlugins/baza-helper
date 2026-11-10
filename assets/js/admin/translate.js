(function ($) {
    'use strict';
    var root = document.getElementById('baza-helper-translate');
    if (!root) return;
    var cfg = window.bazaHelperTranslate || {};
    var running = false;

    function post(action, data) {
        return $.post(cfg.ajaxUrl, $.extend({ action: 'baza_helper_translate_' + action, nonce: cfg.nonce }, data || {})).then(function (response) {
            if (response && response.success) return response.data;
            return $.Deferred().reject((response && response.data && response.data.message) || cfg.error).promise();
        }, function (xhr) { var d = xhr && xhr.responseJSON && xhr.responseJSON.data; return $.Deferred().reject((d && d.message) || (cfg.error + (xhr && xhr.status ? ' (HTTP ' + xhr.status + ')' : ''))).promise(); });
    }
    // Every message is told in the pop-up notice.
    function say(message, isError) {
        var out = document.getElementById('baza-helper-tr-msg');
        if (out) { out.textContent = ''; out.hidden = true; }
        if (message && window.BazaHelperNotice) BazaHelperNotice(message, !!isError);
    }

    // ── Service cards ───────────────────────────────────────────────────────
    root.querySelectorAll('.baza-helper-tr-head').forEach(function (head) {
        head.addEventListener('click', function () {
            var card = head.closest('.baza-helper-tr-card'), body = card.querySelector('.baza-helper-tr-body');
            var open = body.hidden;
            body.hidden = !open;
            card.classList.toggle('is-open', open);
            head.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });
    // The chip on each card follows what is on the screen at once: key typed or saved, switch, and the test result.
    function refreshState(card) {
        var typed = false, secret = card.querySelector('input[type="password"]'), clear = card.querySelector('input[name$="_clear]"]');
        if (secret && secret.value.trim() !== '') typed = true;
        var has = (card.getAttribute('data-ready') === '1' && !(clear && clear.checked)) || typed || card.getAttribute('data-verified') === '1';
        var toggle = card.querySelector('input[name$="[enabled]"]'), on = !!(toggle && toggle.checked);
        var failed = card.getAttribute('data-failed') === '1';
        var label = failed ? cfg.notworking : (!has ? cfg.notset : (on ? cfg.connected : cfg.paused));
        var chip = card.querySelector('.baza-helper-tr-state');
        if (chip) chip.textContent = label;
        card.classList.toggle('is-on', has && on && !failed);
        card.classList.toggle('is-failed', failed);
    }
    root.querySelectorAll('.baza-helper-tr-card').forEach(function (card) {
        card.querySelectorAll('input').forEach(function (input) {
            input.addEventListener(input.type === 'checkbox' ? 'change' : 'input', function () {
                if (input.type !== 'checkbox') { card.removeAttribute('data-verified'); card.removeAttribute('data-failed'); }
                refreshState(card);
            });
        });
    });
    // A message right beside the button that was pressed (the toast at the bottom of the screen is easy to miss).
    function inline(button, text, ok) {
        var host = button.parentNode, out = host.querySelector('.baza-helper-tr-result');
        if (!out) { out = document.createElement('span'); out.className = 'baza-helper-tr-result'; out.setAttribute('role', 'status'); button.after(out); }
        out.textContent = text || '';
        out.classList.toggle('is-ok', !!ok);
        out.classList.toggle('is-error', !ok);
    }
    root.querySelectorAll('[data-tr-test]').forEach(function (button) {
        button.addEventListener('click', function () {
            var card = button.closest('.baza-helper-tr-card'), values = {};
            // What is typed in the card is tested as it is, saved or not; an empty key field means "the saved key".
            card.querySelectorAll('input[name]').forEach(function (input) {
                var m = /\[([a-z_]+)\]$/.exec(input.name);
                if (m && (input.type === 'text' || input.type === 'password' || input.type === 'url') && input.value.trim() !== '') values[m[1]] = input.value.trim();
            });
            var original = button.textContent;
            button.style.minWidth = button.offsetWidth + 'px';
            button.disabled = true;
            button.textContent = cfg.testing;
            inline(button, '', true);
            post('test', { provider: card.getAttribute('data-provider'), cfg: values }).then(function (res) {
                card.setAttribute('data-verified', '1'); card.removeAttribute('data-failed');
                var toggle = card.querySelector('input[name$="[enabled]"]');
                // A tested service is one you want to use: switch it on (nothing else is switched off), and say it still needs saving.
                if (toggle && !toggle.checked) { toggle.checked = true; toggle.dispatchEvent(new Event('change', { bubbles: true })); }
                refreshState(card);
                inline(button, res.message + (card.querySelector('input[type="password"]').value.trim() !== '' ? ' ' + cfg.saveToKeep : ''), true);
            }, function (m) { card.setAttribute('data-failed', '1'); card.removeAttribute('data-verified'); refreshState(card); inline(button, m, false); }).always(function () { button.disabled = false; button.textContent = original; button.style.minWidth = ''; });
        });
    });
    root.querySelectorAll('[data-tr-reset]').forEach(function (button) {
        button.addEventListener('click', function () {
            var which = button.getAttribute('data-tr-reset');
            post('reset_prompt', { which: which }).then(function (res) {
                var area = document.getElementById('baza-helper-tr-prompt-' + which);
                area.value = res.prompt;
                area.dispatchEvent(new Event('input', { bubbles: true }));
            }, function (m) { say(m, true); });
        });
    });

    // ── Choosing what to translate ──────────────────────────────────────────
    var $items = $('#baza-helper-tr-items'), $type = $('#baza-helper-tr-type'), $search = $('#baza-helper-tr-search'), timer = null;
    function kindType() { var p = String($type.val() || 'post:page').split(':'); return { kind: p[0], type: p[1] }; }
    function list() {
        var k = kindType();
        post('find', { kind: k.kind, type: k.type, search: $search.val() }).then(function (res) {
            $items.empty();
            $('#baza-helper-tr-all').prop('checked', false);
            if (!res.items.length) { $items.text(cfg.nothing); return; }
            res.items.forEach(function (item) {
                var $l = $('<label></label>');
                $('<input type="checkbox">').val(item.id).appendTo($l);
                $l.append(document.createTextNode(' ' + item.title));
                if (item.lang) $('<span class="baza-helper-tr-job-status"></span>').text(' (' + item.lang + ')').appendTo($l);
                $items.append($l);
            });
        }, function (m) { say(m, true); });
    }
    $type.on('change', list);
    $search.on('input', function () { clearTimeout(timer); timer = setTimeout(list, 350); });
    $('#baza-helper-tr-all').on('change', function () { $items.find('input').prop('checked', this.checked); });
    list();

    function picked() { return $items.find('input:checked').map(function () { return this.value; }).get(); }
    function langs() { return $('#baza-helper-tr-into input:checked').map(function () { return this.value; }).get(); }

    // ── Queue ───────────────────────────────────────────────────────────────
    var $queue = $('#baza-helper-tr-queue');
    var $retry = $('[data-tr-queue="retry"]'), $clear = $('[data-tr-queue="clear"]');
    function count(queue, status) { return (queue || []).filter(function (job) { return job.status === status; }).length; }
    function draw(queue) {
        $queue.empty();
        $retry.prop('disabled', !count(queue, 'error'));
        $clear.prop('disabled', !count(queue, 'done'));
        if (!queue || !queue.length) { $queue.text(cfg.empty); return; }
        queue.slice(0, 40).forEach(function (job) {
            var $row = $('<div class="baza-helper-tr-job"></div>').addClass('is-' + job.status);
            $('<span class="baza-helper-tr-job-title"></span>').text(job.label + ' > ' + job.to).appendTo($row);
            var text = cfg.status[job.status] || job.status;
            if (job.message) text += ': ' + job.message;
            $('<span class="baza-helper-tr-job-status"></span>').text(text).appendTo($row);
            if (job.edit) $('<a target="_blank" rel="noopener noreferrer"></a>').attr('href', job.edit).text(cfg.open).appendTo($row);
            $queue.append($row);
        });
    }
    function add() {
        var ids = picked(), to = langs(), k = kindType();
        if (!ids.length || !to.length) { say(cfg.choose, true); return $.Deferred().reject().promise(); }
        return post('enqueue', { kind: k.kind, taxonomy: k.kind === 'term' ? k.type : '', ids: ids, langs: to }).then(function (res) { draw(res.queue); say(res.message, false); return res; }, function (m) { say(m, true); return $.Deferred().reject(m).promise(); });
    }
    function loop() {
        if (running) return;
        running = true;
        $('#baza-helper-tr-go').prop('disabled', true);
        (function step() {
            post('next').then(function (res) {
                draw(res.queue);
                if (res.job && res.waiting) return step();
                running = false;
                $('#baza-helper-tr-go').prop('disabled', false);
                say(cfg.finished, false);
            }, function (m) { running = false; $('#baza-helper-tr-go').prop('disabled', false); say(m, true); });
        })();
    }
    $('#baza-helper-tr-add').on('click', add);
    $('#baza-helper-tr-go').on('click', function () {
        // Whatever is chosen joins the queue; with nothing chosen, the queue that is already waiting is worked through.
        if (picked().length && langs().length) add().then(loop); else loop();
    });
    root.querySelectorAll('[data-tr-queue]').forEach(function (button) {
        button.addEventListener('click', function () {
            var retry = 'retry' === button.getAttribute('data-tr-queue');
            post('queue', { do: button.getAttribute('data-tr-queue') }).then(function (res) { draw(res.queue); say(retry ? cfg.retried : cfg.cleared, false); }, function (m) { say(m, true); });
        });
    });
    post('status').then(function (res) { draw(res.queue); });
})(jQuery);
