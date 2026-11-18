(function ($) {
    'use strict';
    var cfg = window.bazaHelperCrConnector || {}, t = cfg.i18n || {};
    var $root = $('#baza-helper-cr-connector');
    if (!$root.length) return;

    function when(ts) { return ts ? new Date(ts * 1000).toLocaleString() : ''; }
    function draw(links) {
        var $list = $root.find('[data-conn-list]').empty();
        if (!links || !links.length) { $list.append($('<li></li>').text(t.none || '')); return; }
        links.forEach(function (link) {
            var $li = $('<li></li>');
            $li.append($('<strong></strong>').text(link.label || link.id)).append(document.createTextNode(' · ' + (t.user || '') + ': ' + link.user + ' · ' + (t.tools || '') + ': ' + link.apis.join(', ') + ' · ' + (link.used ? (t.lastUsed || '') + ' ' + when(link.used) : (t.neverUsed || '')) + ' '));
            $li.append($('<button type="button" class="bbc-button"></button>').attr('data-conn-revoke', link.id).text(t.revoke || 'Revoke'));
            $list.append($li);
        });
    }
    function say(text, error) { if (window.BazaHelperNotice) window.BazaHelperNotice(text, !!error); }
    function post(data) { return $.post(cfg.ajaxUrl, $.extend({ action: 'baza_helper_cr_connector', nonce: cfg.nonce }, data)); }

    draw(cfg.links);

    $root.on('click', '[data-conn-make]', function () {
        var $button = $(this).prop('disabled', true);
        var apis = $root.find('[data-conn-api]:checked').map(function () { return this.value; }).get();
        post({ op: 'create', label: $('#baza-helper-conn-label').val(), user: $('#baza-helper-conn-user').val(), apis: apis }).done(function (response) {
            if (response && response.success) {
                $root.find('[data-conn-url]').val(response.data.url);
                // For Claude Code: the secret is in the address, so no header and no variable is needed (a terminal variable is not seen by the app).
                $root.find('[data-conn-claude="remove"]').val('claude mcp remove baza-content-review');
                $root.find('[data-conn-claude="add"]').val('claude mcp add --transport http baza-content-review "' + response.data.url + '"');
                $root.find('[data-conn-result]').prop('hidden', false);
                draw(response.data.links);
            } else { say((response && response.data && response.data.message) || t.error, true); }
        }).fail(function (xhr) { var d = xhr && xhr.responseJSON && xhr.responseJSON.data; say((d && d.message) || t.error, true); }).always(function () { $button.prop('disabled', false); });
    });

    $root.on('click', '[data-conn-copy]', function () {
        var field = $root.find('[data-conn-url]')[0];
        field.select();
        var done = function () { say(t.copied); };
        if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(field.value).then(done); else { document.execCommand('copy'); done(); }
    });

    $root.on('click', '[data-conn-copy-field]', function () {
        var field = $root.find('[data-conn-claude="' + $(this).attr('data-conn-copy-field') + '"]')[0];
        field.select();
        var done = function () { say(t.copied); };
        if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(field.value).then(done); else { document.execCommand('copy'); done(); }
    });

    $root.on('click', '[data-conn-revoke]', function () {
        var id = $(this).attr('data-conn-revoke');
        var ask = window.BazaHelperConfirm && BazaHelperConfirm.confirm ? BazaHelperConfirm.confirm(t.revokeAsk) : Promise.resolve(window.confirm(t.revokeAsk));
        ask.then(function (ok) {
            if (!ok) return;
            post({ op: 'revoke', id: id }).done(function (response) { if (response && response.success) { draw(response.data.links); $root.find('[data-conn-result]').prop('hidden', true); } });
        });
    });
})(jQuery);
