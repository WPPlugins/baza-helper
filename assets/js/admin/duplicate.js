/* Baza Helper, Duplicate: the bulk action of the post and term lists (copied in batches over ajax, with a progress notice) and the notice
   that says a copy was made, with a link to edit it. The link under a row and the editor button are plain links. */
(function () {
    'use strict';
    var cfg = window.bazaHelperDuplicate || {}, t = cfg.i18n || {}, toasts = window.BazaHelperToast;
    var RESULT_ARGS = ['baza_helper_duplicated', 'baza_helper_dup_kind', 'baza_helper_dup_id', 'baza_helper_dup_failed', '_wpnonce'];

    function fmt(text) {
        var args = Array.prototype.slice.call(arguments, 1), i = 0;
        return String(text).replace(/%(?:(\d+)\$)?d/g, function (m, n) { var v = n ? args[n - 1] : args[i++]; return v === undefined ? m : v; });
    }

    function say(message, error, link) {
        if (!toasts) return null;
        var toast = toasts.show(message, { type: error ? 'error' : 'success', timeout: link ? 9000 : 4500 });
        if (link && toast) addLink(toast, link, t.edit);
        return toast;
    }

    function addLink(toast, url, label) {
        var text = toast.querySelector('.baza-helper-toast-text');
        if (!text || !url) return;
        var a = document.createElement('a');
        a.className = 'baza-helper-duplicate-toast-link';
        a.href = url;
        a.textContent = label;
        text.appendChild(document.createTextNode(' '));
        text.appendChild(a);
    }

    // The page was opened after a copy: say so once, then take the arguments out of the address.
    function announce() {
        var r = cfg.result;
        if (!r) return;
        var failed = parseInt(new URLSearchParams(location.search).get('baza_helper_dup_failed') || '0', 10);
        if (r.kind === 'bulk') {
            say(failed ? fmt(t.partial, r.count, failed) : (r.count === 1 ? t.doneOne : fmt(t.doneMany, r.count)), !r.count && failed > 0);
        } else {
            say(t.doneOne, false, r.url && r.url !== location.href ? r.url : '');
        }
        if (window.history && history.replaceState) {
            var url = new URL(location.href);
            RESULT_ARGS.forEach(function (name) { url.searchParams.delete(name); });
            history.replaceState(null, '', url.toString());
        }
    }

    function post(kind, ids) {
        var body = new URLSearchParams();
        body.set('action', 'baza_helper_duplicate_batch');
        body.set('nonce', cfg.nonce);
        body.set('kind', kind);
        ids.forEach(function (id) { body.append('ids[]', id); });
        return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); }).then(function (json) {
            if (json && json.success) return json.data;
            throw new Error((json && json.data && json.data.message) || t.failed);
        });
    }

    function bar(toast) {
        var holder = document.createElement('span'), fill = document.createElement('i');
        holder.className = 'baza-helper-duplicate-bar';
        holder.setAttribute('aria-hidden', 'true');
        holder.appendChild(fill);
        return function (percent) {
            // Changing the notice's text removes the bar with it, so the bar is put back every time.
            var text = toast.querySelector('.baza-helper-toast-text');
            if (text && holder.parentNode !== text) text.appendChild(holder);
            holder.style.setProperty('--baza-helper-duplicate-progress', String(percent));
        };
    }

    // Runs the batches one after the other; a batch that ran out of time hands the rest back and it goes first in the next request.
    function run(kind, ids) {
        var total = ids.length, done = 0, failed = 0, queue = ids.slice(), toast = toasts ? toasts.show(t.working, { type: 'working', timeout: 0 }) : null, setBar = toast ? bar(toast) : function () {};
        function progress() {
            if (toast) toasts.update(toast, fmt(t.progress, done + failed, total));
            setBar(Math.round(((done + failed) / total) * 100));
        }
        function next() {
            if (!queue.length) return Promise.resolve();
            var chunk = queue.splice(0, cfg.batch || 10);
            return post(kind, chunk).then(function (data) {
                done += (data.created || []).length;
                failed += (data.failed || []).length;
                if (data.rest && data.rest.length) queue = data.rest.concat(queue);
                progress();
                return next();
            });
        }
        progress();
        return next().then(function () {
            var url = new URL(location.href);
            RESULT_ARGS.forEach(function (name) { url.searchParams.delete(name); });
            url.searchParams.set('baza_helper_duplicated', String(done));
            url.searchParams.set('baza_helper_dup_kind', 'bulk');
            if (failed) url.searchParams.set('baza_helper_dup_failed', String(failed));
            location.href = url.toString();
        }).catch(function (error) {
            if (toast) toasts.dismiss(toast, 0);
            say((error && error.message) || t.failed, true);
        });
    }

    // The question is a notice with two buttons (the plugin's confirm dialog is styled for its own pages only, not for the WordPress lists).
    function ask(message) {
        if (!toasts) return Promise.resolve(false);
        return new Promise(function (resolve) {
            var toast = toasts.show(message, { timeout: 0 }), row = document.createElement('span'), yes = document.createElement('button'), no = document.createElement('button');
            row.className = 'baza-helper-duplicate-ask';
            yes.type = no.type = 'button';
            yes.className = 'button button-primary';
            no.className = 'button';
            yes.textContent = t.confirmGo;
            no.textContent = t.cancel;
            row.appendChild(yes);
            row.appendChild(no);
            var text = toast.querySelector('.baza-helper-toast-text');
            if (text) text.appendChild(row);
            function done(answer) { document.removeEventListener('keydown', onKey, true); toasts.dismiss(toast, 0); resolve(answer); }
            function onKey(event) { if (event.key === 'Escape') done(false); }
            document.addEventListener('keydown', onKey, true);
            yes.addEventListener('click', function () { done(true); });
            no.addEventListener('click', function () { done(false); });
            toast.querySelector('.baza-helper-toast-close').addEventListener('click', function () { done(false); });
            yes.focus();
        });
    }

    function chosen(form) {
        var name = cfg.kind === 'term' ? 'delete_tags[]' : 'post[]';
        return Array.prototype.map.call(form.querySelectorAll('input[name="' + name + '"]:checked'), function (input) { return input.value; });
    }

    function intercept(event) {
        var form = event.target;
        if (!form || !form.querySelector || !form.querySelector('select[name="action"]')) return;
        var top = form.querySelector('select[name="action"]'), bottom = form.querySelector('select[name="action2"]');
        var value = top && top.value !== '-1' ? top.value : (bottom ? bottom.value : '');
        if (value !== cfg.action) return;
        event.preventDefault();
        var ids = chosen(form);
        if (!ids.length) { say(t.none, true); return; }
        ask(t.confirm).then(function (yes) { if (yes) run(cfg.kind, ids); });
    }

    announce();
    if (cfg.kind) document.addEventListener('submit', intercept, true);
})();
