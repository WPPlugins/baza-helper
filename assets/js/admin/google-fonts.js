(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {}, str = window.bazaHelperGoogleFonts || {};
    var $root = $('.baza-helper-gf');
    if (!$root.length) return;
    /* ---- Google Fonts: what the home page asks for and what it becomes with the values in the form ---- */
    function formValues() {
        var data = { action: 'baza_helper_fonts_check', nonce: cfg.nonce };
        $root.find('[name^="baza_helper_fonts["]').each(function () {
            if (this.type === 'checkbox' && !this.checked) return;
            data[this.name] = this.value;
        });
        return data;
    }
    // The allowed families: a name is letters, digits, spaces and hyphens (the same rule as the server), at most 30.
    var $allowed = $root.find('input[name="baza_helper_fonts[fonts_allowed]"]');
    var $allowedNote = $('<p class="baza-helper-note baza-helper-note--warn" hidden></p>');
    $allowed.closest('.baza-helper-field').find('.baza-helper-field-input, .description').first().after($allowedNote);
    function allowedProblems(text) {
        var bad = [], seen = {}, count = 0;
        text.split(/[,;|\r\n]+/).forEach(function (piece) {
            var name = piece.replace(/^[\s"']+|[\s"']+$/g, '').replace(/\+/g, ' ').replace(/\s+/g, ' ').trim();
            if (!name) return;
            if (!/^[A-Za-z0-9][A-Za-z0-9 -]{0,59}$/.test(name) || count >= 30) { bad.push(name.slice(0, 60)); return; }
            if (!seen[name.toLowerCase()]) { seen[name.toLowerCase()] = true; count++; }
        });
        return bad;
    }
    function showAllowedNote(bad) {
        $allowedNote.prop('hidden', !bad.length).text(bad.length ? (str.badName || '') + ' ' + bad.join(', ') : '');
        $allowed.attr('aria-invalid', bad.length ? 'true' : 'false');
    }
    $allowed.on('input blur', function () { showAllowedNote(allowedProblems(this.value)); });
    showAllowedNote(allowedProblems($allowed.val() || ''));
    function renderFonts(data) {
        var $out = $('#baza-helper-gf-result').empty();
        if (data.rejected && data.rejected.length) $out.append($('<p class="baza-helper-note baza-helper-note--warn"></p>').text((str.badName || '') + ' ' + data.rejected.join(', ')));
        if (data.usage === 'uncertain') $out.append($('<p class="baza-helper-note baza-helper-note--warn"></p>').text(str.usageUncertain || ''));
        if (!data.links || !data.links.length) { $out.append($('<p class="description"></p>').text(str.fontsNone || '')); return; }
        data.links.forEach(function (link) {
            var $box = $('<div class="baza-helper-gf__font"></div>');
            var $list = $('<ul></ul>');
            link.families.forEach(function (family) {
                var removed = !family.after.length || family.not_allowed;
                var $li = $('<li></li>').toggleClass('is-removed', removed);
                $li.append($('<strong></strong>').text(family.name));
                $li.append($('<span></span>').text((str.fontsFound || '') + ' ' + family.before.join(', ')));
                $li.append($('<span></span>').text(family.not_allowed ? (str.notAllowed || '') : removed ? (family.why && family.why.type === 'unused' ? (str.whyUnused || '') : (str.fontsGone || '')) : (str.fontsKept || '') + ' ' + family.after.join(', ')));
                if (family.why && family.why.type !== 'unused') {
                    var $why = $('<p class="baza-helper-gf__why"></p>').append($('<small></small>').text(str.whyKept || ''));
                    $why.append($('<code></code>').text(family.why.selector + ' { ' + family.why.declaration + ' }'));
                    if (family.why.variable) $why.append($('<small></small>').text(' ' + (str.whyVariable || ''))).append($('<code></code>').text(family.why.variable));
                    $li.append($why);
                }
                $list.append($li);
            });
            $box.append($list);
            $box.append($('<p class="baza-helper-gf__url"></p>').append($('<small></small>').text(str.fontsOriginal || '')).append($('<code></code>').text(link.original)));
            $box.append($('<p class="baza-helper-gf__url"></p>').append($('<small></small>').text(str.fontsResult || '')).append($('<code></code>').text(link.result)));
            (link.notes || []).forEach(function (code) { $box.append($('<p class="baza-helper-note baza-helper-note--warn"></p>').text((str.fontsNotes || {})[code] || code)); });
            if (!(link.notes || []).length && link.result === link.original) $box.append($('<p class="description"></p>').text(str.fontsSame || ''));
            $out.append($box);
        });
    }
    $root.on('click', '#baza-helper-gf-check', function () {
        var $button = $(this);
        if (!$button.data('label')) $button.data('label', $button.text());
        $button.prop('disabled', true).text(str.checking || '');
        $.post(cfg.ajaxUrl, formValues()).done(function (response) {
            if (response && response.success) renderFonts(response.data);
            else if (window.BazaHelperNotice) BazaHelperNotice((response && response.data && response.data.message) || cfg.error, true);
        }).fail(function (xhr) {
            var d = xhr && xhr.responseJSON && xhr.responseJSON.data;
            if (window.BazaHelperNotice) BazaHelperNotice((d && d.message) || cfg.error, true);
        }).always(function () { $button.prop('disabled', false).text($button.data('label')); });
    });
})(jQuery);
