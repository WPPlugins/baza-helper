(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {}, text = '';
    function say(message, error) { if (message && window.BazaHelperNotice) BazaHelperNotice(message, !!error); }
    // A failed request says why: the server's own message, else the HTTP status and the start of what the server answered (a firewall page, a PHP warning).
    function failed(xhr) {
        var d = xhr && xhr.responseJSON && xhr.responseJSON.data;
        if (d && d.message) { say(d.message, true); return; }
        var status = xhr && typeof xhr.status === 'number' ? xhr.status : null, body = '';
        if (xhr && typeof xhr.responseText === 'string') { body = xhr.responseText.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140); }
        say((cfg.error || 'Request failed.') + (status !== null ? ' (' + (0 === status ? 'no answer from the server' : 'HTTP ' + status) + (body ? ': ' + body : '') + ')' : ''), true);
    }
    $(document).on('click', '#baza-helper-porter-export', function () {
        var $button = $(this).prop('disabled', true);
        $.post(cfg.ajaxUrl, { action: 'baza_helper_settings_export', nonce: cfg.nonce }).done(function (response) {
            if (!response || !response.success) { say((response && response.data && response.data.message) || cfg.error, true); return; }
            var blob = new Blob([JSON.stringify(response.data.file, null, 2)], { type: 'application/json' });
            var link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = 'baza-helper-settings-' + new Date().toISOString().slice(0, 10) + '.json';
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(function () { URL.revokeObjectURL(link.href); }, 1000);
            say(cfg.porterExported || 'Settings exported.', false);
        }).fail(failed).always(function () { $button.prop('disabled', false); });
    });
    function load(file) {
        if (!file) return;
        $('#baza-helper-porter-drop-title').text(file.name);
        var reader = new FileReader();
        reader.onload = function () {
            text = String(reader.result);
            $.post(cfg.ajaxUrl, { action: 'baza_helper_settings_preview', nonce: cfg.nonce, payload: text }).done(function (response) {
                if (!response || !response.success) return;
                var $list = $('#baza-helper-porter-list').empty();
                response.data.rows.forEach(function (row) {
                    var $label = $('<label></label>');
                    $label.append($('<input type="checkbox">').val(row.name).prop('checked', row.status !== 'same'));
                    $label.append($('<code></code>').text(row.name.replace(/^baza_helper_/, '')));
                    $label.append($('<span class="baza-helper-porter-chip is-' + row.status + '"></span>').text(row.status));
                    $list.append($('<li></li>').append($label));
                });
                $('#baza-helper-porter-preview').prop('hidden', !response.data.rows.length);
            }).fail(failed);
        };
        reader.readAsText(file);
    }
    // The drop panel: click or Enter / Space chooses a file, a dropped file is read at once. The hidden input sits inside the panel, so its own click is kept from bubbling back (it would open itself again).
    $(document).on('click keydown', '#baza-helper-porter-drop', function (event) {
        if (event.target.id === 'baza-helper-porter-file') return;
        if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') return;
        event.preventDefault();
        $('#baza-helper-porter-file')[0].click();
    });
    $(document).on('click', '#baza-helper-porter-file', function (event) { event.stopPropagation(); });
    $(document).on('change', '#baza-helper-porter-file', function () { load(this.files && this.files[0]); this.value = ''; });
    $(document).on('dragenter dragover', '#baza-helper-porter-drop', function (event) { event.preventDefault(); $(this).addClass('is-over'); });
    $(document).on('dragleave drop', '#baza-helper-porter-drop', function (event) { event.preventDefault(); $(this).removeClass('is-over'); });
    $(document).on('drop', '#baza-helper-porter-drop', function (event) {
        var files = event.originalEvent.dataTransfer && event.originalEvent.dataTransfer.files;
        if (files && files[0]) load(files[0]);
    });
    function ask(message) {
        if (window.BazaHelperConfirm && BazaHelperConfirm.confirm) return BazaHelperConfirm.confirm(message);
        return Promise.resolve(false);
    }
    $(document).on('click', '#baza-helper-porter-import', function () {
        var names = $('#baza-helper-porter-list input:checked').map(function () { return this.value; }).get();
        if (!names.length) return;
        var $button = $(this);
        ask((cfg.porterImportConfirm || 'Import these settings? They replace the current ones on this site.')).then(function (yes) { if (yes) run(names, $button); });
    });
    function run(names, $button) {
        $button.prop('disabled', true);
        $.post(cfg.ajaxUrl, { action: 'baza_helper_settings_import', nonce: cfg.nonce, payload: text, names: names }).done(function (response) {
            say(response && response.data && response.data.message, !(response && response.success));
            if (response && response.success) { $('#baza-helper-porter-preview').prop('hidden', true); $('#baza-helper-porter-drop-title').text(cfg.porterDrop || $('#baza-helper-porter-drop-title').data('title')); }
        }).fail(failed).always(function () { $button.prop('disabled', false); });
    }
})(jQuery);
