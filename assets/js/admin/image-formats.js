(function ($) {
    'use strict';
    var cfg = window.bazaHelperImageFormats || {}, panel, timer, status = {}, saving = null, busy = false, errorsSelected = {}, errorsOpen = {}, errorsHidden = false, errorsSeen = 0;
    function request(action, data) {
        var body = new FormData(); body.append('action', action); body.append('nonce', cfg.nonce || '');
        if (data instanceof FormData) data.forEach(function (value, key) { body.append(key, value); });
        else Object.keys(data || {}).forEach(function (key) { if (Array.isArray(data[key])) data[key].forEach(function (item) { body.append(key + '[]', item); }); else body.append(key, data[key]); });
        return $.ajax({ url: cfg.ajaxUrl, method: 'POST', data: body, processData: false, contentType: false }).then(function (response) {
            if (!response || !response.success) return $.Deferred().reject({ responseJSON: response }).promise();
            return response.data || {};
        });
    }
    function notice(error) { var message = error && error.responseJSON && error.responseJSON.data && error.responseJSON.data.message; window.BazaHelperNotice && BazaHelperNotice(message || cfg.error || 'Request failed', true); }
    function active() { return panel && panel.classList.contains('is-active') && !document.hidden; }
    function render(next) {
        var before = status.state;
        status = next || {}; var state = status.state || 'idle';
        // A job seen running or paused that is now complete: two rising notes, or the low falling pair when some pictures failed.
        if (state === 'complete' && (before === 'running' || before === 'paused') && window.BazaHelperSound) window.BazaHelperSound.play(Number(status.failed || 0) > 0 ? 'warning' : 'done');
        var label = (cfg.states || {})[state] || state;
        var retrying = state === 'running' && status.phase === 'retry' && Number(status.retry_total || 0) > 0;
        if (state === 'complete' && Number(status.failed || 0) > 0 && cfg.completeErrors) label = cfg.completeErrors;
        if (status.phase && state === 'running') label += ', ' + ((cfg.phases || {})[status.phase] || status.phase);
        if (retrying) label += ' ' + Number(status.retry_done || 0) + ' / ' + Number(status.retry_total || 0);
        $('#baza-helper-image-state').text(label);
        document.getElementById('baza-helper-image-progress').dataset.state = state;
        var total = Number(status.total || 0), processed = Number(status.processed || 0);
        var progress = document.getElementById('baza-helper-image-progress-bar');
        // The bar counts media items only; the closing phases (theme and plugin images, styles) come after, so a running job never shows 100%. A retry counts its own pictures.
        var tail = state === 'running' && ['media', 'uploads', 'retry'].indexOf(status.phase) === -1;
        var share = retrying ? Number(status.retry_done || 0) / Number(status.retry_total) : (total ? processed / total : 0);
        var percent = state === 'complete' ? 100 : Math.min(state === 'running' ? 99 : 100, Math.round(share * 100));
        $('#baza-helper-image-percent').text(tail ? '99%' : percent + '%');
        if (progress) { if (state === 'running' && !total && !retrying) progress.removeAttribute('value'); else progress.value = state === 'complete' ? 100 : tail ? 99 : Math.min(100, share * 100); }
        panel.querySelectorAll('[data-image-metric]').forEach(function (node) {
            var key = node.dataset.imageMetric;
            if (key === 'saved') {
                var bytes = Math.max(0, Number(status.bytes_original || 0) - Number(status.bytes_generated || 0));
                var unit = bytes ? Math.min(3, Math.floor(Math.log(bytes) / Math.log(1024))) : 0;
                node.textContent = (bytes / Math.pow(1024, unit)).toLocaleString(undefined, { maximumFractionDigits: unit ? 1 : 0 }) + ' ' + ['B', 'KB', 'MB', 'GB'][unit];
            }
            else if (key === 'processed') node.textContent = processed + ' / ' + total;
            else node.textContent = Number(status[key] || 0).toLocaleString();
            if (node.parentNode) node.parentNode.classList.toggle('is-alert', key === 'failed' && Number(status.failed || 0) > 0);
        });
        renderErrors();
        panel.querySelectorAll('[data-image-command]').forEach(function (button) {
            var command = button.dataset.imageCommand;
            var allowed = command === 'start' || command === 'regenerate' ? !['running','paused'].includes(state) : command === 'pause' ? state === 'running' : command === 'resume' ? state === 'paused' : command === 'retry' ? Number(status.failed || 0) > 0 && state !== 'running' : ['running','paused'].includes(state);
            button.disabled = busy || !allowed;
            button.hidden = !allowed;
        });
    }
    function el(tag, className, text) { var node = document.createElement(tag); if (className) node.className = className; if (text != null) node.textContent = text; return node; }
    // The error list: the same cause is listed once with the pictures it hit, WebP / AVIF of one picture together.
    function groupErrors(list) {
        var groups = {}, order = [];
        list.forEach(function (error) {
            var id = (error.code || '') + '|' + (error.message || '');
            if (!groups[id]) { groups[id] = { message: error.message || '', files: {}, order: [] }; order.push(id); }
            var group = groups[id], name = error.file || '', key = error.key || name;
            if (!group.files[key]) { group.files[key] = { name: name, key: error.key || '', formats: [], details: [] }; group.order.push(key); }
            var item = group.files[key];
            if (error.format && item.formats.indexOf(error.format) === -1) item.formats.push(error.format);
            if (error.detail && item.details.indexOf(error.detail) === -1) item.details.push(error.detail);
        });
        return order.map(function (id) { var group = groups[id]; group.items = group.order.map(function (key) { return group.files[key]; }); return group; });
    }
    function renderErrors() {
        var box = document.getElementById('baza-helper-image-error-groups'), ui = cfg.errorsUi || {};
        if (!box) return;
        var list = status.errors || [], retryable = status.retryable || [], failed = Number(status.failed || 0);
        box.replaceChildren();
        if (!list.length) { box.hidden = true; errorsSelected = {}; return; }
        if (failed > errorsSeen) errorsHidden = false;
        errorsSeen = failed;
        box.hidden = false; box.dataset.collapsed = errorsHidden ? 'true' : 'false';
        var groups = groupErrors(list), files = groups.reduce(function (sum, group) { return sum + group.items.length; }, 0);
        var picked = Object.keys(errorsSelected).filter(function (key) { return errorsSelected[key] && retryable.indexOf(key) !== -1; });
        var head = el('div', 'baza-helper-image-errors-head'), title = el('strong', '', (ui.title || 'Errors') + ' '); title.appendChild(el('span', 'baza-helper-image-errors-total', String(files)));
        var actions = el('div', 'baza-helper-image-errors-actions'), canRetry = retryable.length && status.state !== 'running';
        var retry = el('button', 'bbc-button', picked.length ? (ui.retrySel || 'Retry selected') + ' (' + picked.length + ')' : (ui.retryAll || 'Retry all'));
        retry.type = 'button'; retry.disabled = busy || !canRetry; retry.dataset.errorsRetry = '1'; actions.appendChild(retry);
        var toggle = el('button', 'bbc-button', errorsHidden ? (ui.show || 'Show errors') : (ui.hide || 'Hide')); toggle.type = 'button'; toggle.dataset.errorsToggle = '1'; actions.appendChild(toggle);
        var clear = el('button', 'bbc-button', ui.clear || 'Clear list'); clear.type = 'button'; clear.disabled = busy; clear.dataset.errorsClear = '1'; actions.appendChild(clear);
        head.appendChild(title); head.appendChild(actions); box.appendChild(head);
        if (errorsHidden) return;
        groups.forEach(function (group, index) {
            var title = document.createDocumentFragment();
            title.appendChild(el('span', 'baza-helper-image-error-count', String(group.items.length)));
            title.appendChild(el('span', 'baza-helper-image-error-message', group.message));
            var open = errorsOpen[group.message] !== undefined ? errorsOpen[group.message] : index === 0;
            var acc = window.BazaHelperAccordion.create({ title: title, open: open, className: 'baza-helper-image-error-group is-compact' });
            acc[0].dataset.group = group.message;
            acc.on('baza:accordion', function (event, isOpen) { errorsOpen[group.message] = isOpen; });
            var rows = el('ul', 'baza-helper-image-error-files');
            group.items.forEach(function (item) {
                var row = el('li', 'baza-helper-image-error-file'), label = el('label');
                if (item.key && retryable.indexOf(item.key) !== -1) {
                    var box_ = document.createElement('input'); box_.type = 'checkbox'; box_.value = item.key; box_.checked = !!errorsSelected[item.key]; box_.dataset.errorsPick = item.key; label.appendChild(box_);
                }
                label.appendChild(el('code', '', item.name || ui.general || 'Job'));
                item.formats.forEach(function (format) { label.appendChild(el('span', 'baza-helper-image-error-format', format === 'avif' ? 'AVIF' : 'WebP')); });
                if (item.details.length) label.appendChild(el('small', '', item.details.join('; ')));
                row.appendChild(label); rows.appendChild(row);
            });
            acc.find('.baza-helper-acc-body').append(rows); box.appendChild(acc[0]);
        });
    }
    // The background look at the conversion state: no pop-up at the first failure (an expired nonce, 403, would repeat it every 10 s for ever): a 403 stops
    // the polling, other failures slow it down, and the person is told once.
    var pollFails = 0, pollStopped = false, pollTold = false;
    function poll() {
        clearTimeout(timer); if (!active() || pollStopped) return;
        request('baza_helper_image_status', {}).done(function (data) { pollFails = 0; render(data.status); }).fail(function (error) {
            pollFails++;
            if ((error && 403 === error.status) || (3 === pollFails && !pollTold)) { pollStopped = !!(error && 403 === error.status); pollTold = true; notice(error); }
        }).always(function () { if (active() && !pollStopped) timer = setTimeout(poll, pollFails >= 3 ? 60000 : (status.state === 'running' ? 2000 : 10000)); });
    }
    function values() {
        var form = new FormData();
        panel.querySelectorAll('[name^="baza_helper_image_settings["]').forEach(function (input) { if (!input.disabled && (input.type !== 'checkbox' || input.checked)) form.append(input.name, input.value); });
        return form;
    }
    function save() {
        if (saving) return saving;
        var invalid = Array.from(panel.querySelectorAll('input')).find(function (input) { return input.willValidate && !input.checkValidity(); });
        if (invalid) { invalid.reportValidity(); return $.Deferred().reject({}).promise(); }
        var submit = document.querySelector('#baza-helper-settings-form input[type="submit"]'), text = submit && submit.value;
        if (submit) { submit.disabled = true; submit.value = cfg.saving || 'Saving'; }
        window.BazaHelperNotice && BazaHelperNotice(cfg.saving || 'Saving', false);
        saving = request('baza_helper_image_save', values());
        saving.done(function (data) { render(data.status); window.BazaHelperNotice && BazaHelperNotice(data.message || cfg.saved || 'Saved', false); }).fail(notice).always(function () { saving = null; if (submit) { submit.disabled = false; submit.value = text; } });
        return saving;
    }
    $(function () {
        panel = document.getElementById('baza-helper-panel-image-formats'); if (!panel) return;
        window.BazaHelperImages = { save: save };
        panel.addEventListener('click', function (event) {
            var button = event.target.closest('[data-image-command]'); if (!button || busy) return;
            var command = button.dataset.imageCommand;
            // Re-encoding the whole library is asked about first, in the plugin's own dialog.
            if (command === 'regenerate') {
                var ask = window.BazaHelperConfirm && BazaHelperConfirm.confirm ? Promise.resolve(BazaHelperConfirm.confirm(cfg.confirmRegenerate || '')) : Promise.resolve(false);
                ask.then(function (ok) { if (ok) run(command); });
                return;
            }
            run(command);
        });
        var errorBox = document.getElementById('baza-helper-image-error-groups');
        if (errorBox) {
            errorBox.addEventListener('change', function (event) { var pick = event.target.closest('[data-errors-pick]'); if (!pick) return; errorsSelected[pick.dataset.errorsPick] = pick.checked; renderErrors(); });
            errorBox.addEventListener('click', function (event) {
                if (event.target.closest('[data-errors-toggle]')) { errorsHidden = !errorsHidden; renderErrors(); return; }
                if (event.target.closest('[data-errors-clear]')) { errorsSelected = {}; run('clear_errors'); return; }
                if (event.target.closest('[data-errors-retry]')) {
                    var keys = Object.keys(errorsSelected).filter(function (key) { return errorsSelected[key] && (status.retryable || []).indexOf(key) !== -1; });
                    errorsSelected = {}; run('retry', keys);
                }
            });
        }
        function run(command, keys) {
            if (busy) return; busy = true; render(status);
            var before = command === 'start' || command === 'regenerate' ? save() : $.Deferred().resolve().promise();
            before.then(function () { return request('baza_helper_image_job', { command: command, job_id: status.id || '', keys: keys || [] }); }).done(function (data) { render(data.status); poll(); }).fail(notice).always(function () { busy = false; render(status); });
        }
        document.addEventListener('baza:settings-tab', function () { if (active()) poll(); else clearTimeout(timer); });
        document.addEventListener('visibilitychange', function () { if (active()) poll(); else clearTimeout(timer); });
        poll();
    });
})(jQuery);
