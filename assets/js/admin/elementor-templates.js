(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};
    var $root = $('.baza-helper-el');
    if (!$root.length) return;

    function say(message, error) { if (message && window.BazaHelperNotice) BazaHelperNotice(message, !!error); }
    function failed(xhr) {
        var d = xhr && xhr.responseJSON && xhr.responseJSON.data;
        say((d && d.message) || cfg.error, true);
    }
    function addOption(id, label) {
        $root.find('select[name$="[header_id]"], select[name$="[footer_id]"]').each(function () {
            if (!$(this).find('option[value="' + id + '"]').length) $('<option></option>').val(id).text(label).appendTo(this);
        });
    }

    // A new empty template: it is put in the list of its part, selected, and can be opened in the editor.
    $root.on('click', '[data-elhf-create]', function () {
        var part = $(this).data('elhf-create'), $button = $(this).prop('disabled', true);
        $.post(cfg.ajaxUrl, { action: 'baza_helper_elhf_create', nonce: cfg.nonce, part: part }).done(function (response) {
            var data = (response && response.data) || {};
            addOption(data.id, data.label);
            $root.find('select[name$="[' + part + '_id]"]').val(String(data.id)).trigger('change');
            $('#baza-helper-elhf-edit-' + part).attr('href', data.edit).prop('hidden', false);
            say(data.message, false);
        }).fail(failed).always(function () { $button.prop('disabled', false); });
    });

    // A chosen, dropped or pasted file is imported at once; the drop area is busy meanwhile.
    var $drop = $('#baza-helper-elhf-drop'), $file = $('#baza-helper-elhf-file'), busy = false;

    function importFile(file) {
        if (!file || busy) return;
        busy = true;
        $drop.addClass('is-busy');
        var form = new FormData();
        form.append('action', 'baza_helper_elhf_import');
        form.append('nonce', cfg.nonce);
        form.append('file', file);
        $.ajax({ url: cfg.ajaxUrl, method: 'POST', data: form, processData: false, contentType: false }).done(function (response) {
            var data = (response && response.data) || {};
            var $list = $('#baza-helper-elhf-imported').empty();
            (data.items || []).forEach(function (item) {
                addOption(item.id, item.title + (item.type ? ' (' + item.type + ')' : ''));
                var $li = $('<li class="baza-helper-sr-item"></li>');
                var $row = $('<div class="baza-helper-si-row"></div>').appendTo($li);
                $('<span class="baza-helper-sr-where"></span>').text(item.title + (item.type ? ', ' + item.type : '')).appendTo($row);
                if (item.edit) $('<a class="bbc-button" target="_blank" rel="noopener noreferrer"></a>').attr('href', item.edit).text($('#baza-helper-elhf-edit-header').text()).appendTo($row);
                $list.append($li);
            });
            say(data.message, false);
        }).fail(failed).always(function () { busy = false; $drop.removeClass('is-busy'); });
    }

    // The file input sits inside the drop area, so its own click bubbles back here: ignored, or it would open itself again and again.
    $drop.on('click keydown', function (e) {
        if (e.target === $file[0] || busy) return;
        if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
        e.preventDefault();
        $file[0].click();
    });
    $file.on('click', function (e) { e.stopPropagation(); });
    $file.on('change', function () { if (this.files[0]) importFile(this.files[0]); this.value = ''; });
    $drop.on('dragenter dragover', function (e) { e.preventDefault(); $drop.addClass('is-over'); });
    $drop.on('dragleave drop', function (e) { e.preventDefault(); $drop.removeClass('is-over'); });
    $drop.on('drop', function (e) {
        var files = e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files;
        if (files && files[0]) importFile(files[0]);
    });
})(jQuery);
