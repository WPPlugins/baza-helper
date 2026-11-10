(function ($) {
    'use strict';
    var cfg = window.bazaHelperCacheAdmin || {};
    $(function () {
        var card = document.getElementById('baza-helper-browser-cache');
        if (!card) return;
        var rules = document.getElementById('baza-helper-browser-cache-state'), headers = document.getElementById('baza-helper-browser-cache-headers');
        var files = document.getElementById('baza-helper-browser-cache-files'), note = document.getElementById('baza-helper-browser-cache-note');
        var remove = card.querySelector('[data-bc="remove"]');
        var count = document.getElementById('baza-helper-browser-cache-count'), ruleNote = document.getElementById('baza-helper-browser-cache-rules-note');
        function days(seconds) { return seconds >= 86400 ? Math.round(seconds / 86400) + ' ' + (cfg.bcDays || 'days') : seconds + ' s'; }
        function show(data) {
            if (data.rules) rules.textContent = data.rules;
            if (ruleNote) { ruleNote.textContent = data.rules_note || ''; ruleNote.hidden = !data.rules_note; }
            if (data.verdict) { headers.textContent = data.verdict; headers.setAttribute('data-verdict', (data.check && data.check.verdict) || ''); }
            if (data.status && remove) remove.hidden = !data.status.rules;
            files.replaceChildren();
            var list = (data.check && data.check.files) || [], good = 0;
            list.forEach(function (file) {
                if (file.ok) good++;
                var li = document.createElement('li');
                li.setAttribute('data-ok', file.ok ? '1' : '0');
                var name = document.createElement('strong'); name.textContent = file.label;
                var value = document.createElement('span');
                value.textContent = file.error ? file.error : (file.control || (cfg.bcNoHeader || 'no Cache-Control')) + (file.expires ? ' | Expires: ' + file.expires : '') + ' (' + days(file.seconds) + ')';
                li.appendChild(name); li.appendChild(value);
                files.appendChild(li);
            });
            if (count && list.length) count.textContent = (cfg.bcOf || '%1$d / %2$d').replace('%1$d', good).replace('%2$d', list.length);
        }
        function request(what, button) {
            var original = button && button.textContent;
            if (button) button.disabled = true;
            // The answer is told in the pop-up notice (only when a button was pressed: the check made on opening the card is silent).
            var tell = function (text, isError) { if (button && text && window.BazaHelperNotice) BazaHelperNotice(text, !!isError); };
            note.textContent = ''; note.hidden = true; note.classList.remove('is-error');
            return $.post(cfg.ajaxUrl, { action: 'baza_helper_browser_cache', nonce: cfg.nonce, do: what }).done(function (res) {
                tell(res.data.note, false);
                show(res.data);
            }).fail(function (xhr) {
                tell(xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message || cfg.error, true);
                if (what === 'check') headers.textContent = '';
            }).always(function () { if (button) { button.disabled = false; button.textContent = original; } });
        }
        card.querySelectorAll('[data-bc]').forEach(function (button) {
            button.addEventListener('click', function () {
                var what = button.getAttribute('data-bc');
                if (what !== 'remove') { request(what, button); return; }
                var message = cfg.rulesRemoveConfirm || 'Remove the rules from the server configuration?';
                (window.BazaHelperConfirm && BazaHelperConfirm.confirm ? BazaHelperConfirm.confirm(message) : Promise.resolve(false)).then(function (yes) { if (yes) request(what, button); });
            });
        });
        request('check', null); // What the server really sends is read once when the card is shown.
    });
})(jQuery);
