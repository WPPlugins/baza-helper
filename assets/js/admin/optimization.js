(function ($) {
    'use strict';
    var cfg = window.bazaHelperCacheAdmin || {}, edited = false, panel, timer, saving, busy = false, status = {}, nativeStatus = {}, verifying = false, lastDone = -1, still = 0, stepping = false;
    function request(action, values) {
        var body = new FormData(); body.append('action', 'baza_helper_cache_' + action); body.append('nonce', cfg.nonce || '');
        if (values instanceof FormData) values.forEach(function (value, key) { body.append(key, value); });
        else Object.keys(values || {}).forEach(function (key) { body.append(key, values[key]); });
        return $.ajax({url:cfg.ajaxUrl,method:'POST',timeout:120000,data:body,processData:false,contentType:false}).then(function (response) {
            return response && response.success ? response.data : $.Deferred().reject({responseJSON:response}).promise();
        });
    }
    function fail(error) { if(error && error.responseJSON && error.responseJSON.data && error.responseJSON.data.native)renderNative(error.responseJSON.data.native); var message = error && error.responseJSON && error.responseJSON.data && error.responseJSON.data.message; if (window.BazaHelperNotice) BazaHelperNotice(message || cfg.error, true); }
    function active() { return panel && panel.classList.contains('is-active') && !document.hidden; }
    function fields() {
        var values = new FormData();
        panel.querySelectorAll('[name^="baza_helper_cache_settings["]').forEach(function (input) { if ((!input.disabled || (input.id==='baza-helper-cache-static_enabled' && nativeStatus.ready)) && (input.type !== 'checkbox' || input.checked)) values.append(input.name,input.value); });
        return values;
    }
    // Direct HTML delivery is a Pro option: the free builds keep these two calls and nothing behind them.
    function nativeLocks() {}
    function renderNative() {}
    var lastJobState = '', pollStopped = false;
    // The background status reads the Direct HTML state with the SAVED settings, while the check and the rules buttons use the settings on the screen.
    // With an unsaved change a passed check turned into "Configuration changed" a few seconds later and the switch went off: so the status only
    // updates it while the screen holds no unsaved change (edited = false); the check, the rules buttons and Save always do.
    function render(next, withNative) {
        status = next || {}; if(withNative && status.native)renderNative(status.native); var job = status.job || {}, conflicts = status.conflicts || [];
        // The warm-up has just finished: one pop-up that stays until it is closed (nobody is looking at the card while it runs).
        if ('running' === lastJobState && 'complete' === job.state && window.BazaHelperToast) {
            window.BazaHelperToast.show((cfg.warmDone || 'Complete') + (job.total ? ' ' + Number(job.processed || 0) + ' / ' + job.total + (job.failed ? ', ' + String(cfg.errorsCount || '%d').replace('%d', Number(job.failed)) : '') : ''), { type: 'success', timeout: 0 });
        }
        lastJobState = job.state || '';
        var warning = document.getElementById('baza-helper-cache-conflict'); warning.hidden = !conflicts.length && !status.asset_conflict;
        warning.querySelector('p').textContent = conflicts.length ? cfg.cacheOwner + ' ' + conflicts.join(', ') : status.asset_conflict ? cfg.assetOwner : '';
        document.getElementById('baza-helper-cache-cron-warning').hidden = !status.cron_disabled;
        panel.querySelectorAll('[data-cache-metric]').forEach(function (node) { node.textContent = Number((status.storage || {})[node.dataset.cacheMetric] || 0).toLocaleString(); });
        document.getElementById('baza-helper-cache-warm-status').textContent = (cfg.states || {})[job.state || 'ready'] + (job.total ? ', ' + Number(job.processed || 0) + ' / ' + job.total + ', ' + String(cfg.errorsCount || '%d').replace('%d', Number(job.failed || 0)) : '');
        var pct = job.total ? Math.min(100, Number(job.processed || 0) / job.total * 100) : 0;
        document.getElementById('baza-helper-cache-warm-progress').value = pct;
        document.getElementById('baza-helper-cache-percent').textContent = Math.round(pct) + '%';
        document.getElementById('baza-helper-cache-card').dataset.state = job.state || 'ready';
        panel.querySelectorAll('[data-cache-command]').forEach(function (button) { button.disabled = busy || (button.dataset.cacheCommand === 'warm' ? conflicts.length > 0 || !(status.settings || {}).enabled || job.state === 'running' : button.dataset.cacheCommand === 'cancel' ? job.state !== 'running' : false); });
        var list = document.getElementById('baza-helper-cache-errors'); list.replaceChildren(); (job.errors || []).concat(job.bypasses || []).forEach(function (error) { var li = document.createElement('li'); li.textContent = error.url + ': ' + error.message; list.appendChild(li); });
    }
    // A warmup that has not moved for four polls (12 seconds) is pushed one step from here: WP-Cron may be asleep on a quiet site.
    function nudge(job) {
        if (job.state !== 'running') { still = 0; lastDone = -1; return; }
        still = Number(job.processed || 0) === lastDone ? still + 1 : 0;
        lastDone = Number(job.processed || 0);
        if (still >= 4 && !stepping) {
            stepping = true;
            request('command', { command: 'step' }).done(function (data) { render(data.status); still = 0; }).always(function () { stepping = false; });
        }
    }
    // The background look at the cache state (every 15 s, every 3 s while a warm-up runs). It never raises a pop-up on its own at the first failure: a page that
    // was left open for a day has an expired nonce (403) and every poll would fail for ever, and a slow or busy server is not worth a message every 15 s.
    // A 403 stops the polling and says once that the page has to be reloaded; other failures slow it down and say so once, at the third one in a row.
    var pollFails = 0, pollTold = false;
    function poll() {
        clearTimeout(timer); if (!active() || pollStopped) return;
        request('status').done(function (data) { pollFails = 0; render(data.status, !edited); nudge((data.status || {}).job || {}); }).fail(function (error) {
            pollFails++;
            if (!edited && error && error.responseJSON && error.responseJSON.data && error.responseJSON.data.native) renderNative(error.responseJSON.data.native);
            if (error && 403 === error.status) { pollStopped = true; if (!pollTold && window.BazaHelperNotice) { pollTold = true; BazaHelperNotice(cfg.expired || cfg.error, true); } return; }
            if (3 === pollFails && !pollTold && window.BazaHelperNotice) { pollTold = true; BazaHelperNotice(cfg.error, true); }
        }).always(function () { if (active() && !pollStopped) timer = setTimeout(poll, pollFails >= 3 ? 60000 : ((status.job || {}).state === 'running' ? 3000 : 15000)); });
    }
    function save() {
        if(verifying){ if (window.BazaHelperNotice) BazaHelperNotice(cfg.checking || cfg.error, true); return $.Deferred().reject({}).promise(); }
        if (saving) return saving;
        var invalid = Array.from(panel.querySelectorAll('input,textarea')).find(function (input) { return input.willValidate && !input.checkValidity(); }); if (invalid) {
            // The browser's own bubble is not shown for a field in a section that is out of sight, so the save seemed to do nothing: say which field.
            var label = invalid.id && panel.querySelector('label[for="' + invalid.id + '"]');
            if (invalid.scrollIntoView) invalid.scrollIntoView({ block: 'center' });
            invalid.focus();
            if (window.BazaHelperNotice) BazaHelperNotice(((label && label.textContent) ? label.textContent + ': ' : '') + (invalid.validationMessage || cfg.error), true);
            return $.Deferred().reject({}).promise();
        }
        var values = fields();
        var button = document.querySelector('#baza-helper-settings-form input[type="submit"]'); if (button) button.disabled = true;
        saving = request('save', values); saving.done(function (data) { edited = false; render(data.status, true); document.dispatchEvent(new CustomEvent('baza-helper:saved')); if (window.BazaHelperNotice) BazaHelperNotice(data.message || cfg.saved,false); }).fail(fail).always(function () { saving = null; if (button) button.disabled = false; }); return saving;
    }
    window.BazaHelperCache = {save:save};
    $(function () {
        panel = document.getElementById('baza-helper-panel-optimization'); if (!panel) return;
        // A change of a setting on the screen (not yet saved): from now on the background status no longer rewrites the Direct HTML state.
        panel.addEventListener('input', function (event) { if (event.target && /^baza_helper_cache_settings\[/.test(event.target.name || '')) edited = true; });
        panel.addEventListener('change', function (event) { if (event.target && /^baza_helper_cache_settings\[/.test(event.target.name || '')) edited = true; });
        panel.addEventListener('click',function (event) {
            var button = event.target.closest('[data-cache-command]'); if (!button || busy) return;
            var command = button.dataset.cacheCommand; busy = true; render(status);
            var ready = command === 'warm' ? save() : $.Deferred().resolve().promise();
            ready.then(function () { return request('command',{command:command}); }).done(function (data) { render(data.status); if (data.message && window.BazaHelperNotice) window.BazaHelperNotice(data.message, false); }).fail(fail).always(function () { busy = false; render(status); poll(); });
        });
        document.addEventListener('baza:settings-tab',poll); document.addEventListener('visibilitychange',poll); poll();
    });
})(jQuery);
