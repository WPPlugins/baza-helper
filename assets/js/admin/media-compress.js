(function ($) {
    'use strict';
    var cfg = window.bazaHelperMediaCompress || {}, t = cfg.i18n || {};

    function status($box, text, isError, link) {
        var $s = $box.find('.baza-helper-compress-status').empty().toggleClass('is-error', !!isError);
        $s.append(document.createTextNode(text || ''));
        if (link) $s.append(' ').append($('<a target="_blank" rel="noopener"></a>').attr('href', link).text(t.open));
    }
    // The previewed result as a small card: a bar of the new size against the old, the new size, the saving, the pixels and a link to look.
    function showResult($box, d) {
        var $s = $box.find('.baza-helper-compress-status').empty().removeClass('is-error');
        if (!d.smaller) {
            $s.addClass('is-error').text((t.notSmaller || '').replace('%1$s', d.after_text).replace('%2$s', d.before_text));
            return;
        }
        var ratio = d.before > 0 ? Math.max(4, Math.round(d.after / d.before * 100)) : 100;
        var $r = $('<div class="baza-helper-compress-result"></div>');
        $r.append($('<div class="baza-helper-compress-bar"><i></i></div>').find('i').css('width', ratio + '%').end());
        $r.append($('<p class="baza-helper-compress-line"></p>')
            .append($('<strong></strong>').text(d.after_text))
            .append(' ')
            .append($('<span class="baza-helper-compress-instead"></span>').text((t.instead || '').replace('%s', d.before_text)))
            .append($('<span class="baza-helper-compress-badge"></span>').text('\u2212' + d.saved_pct + '%')));
        $r.append($('<p class="baza-helper-compress-dims"></p>').text(d.width + ' \u00d7 ' + d.height + ' \u00b7 ').append($('<a target="_blank" rel="noopener"></a>').attr('href', d.url).text(t.open)));
        $s.append($r);
    }
    // The result that was previewed is the one that gets applied: any change of the two settings asks for a new preview.
    function key($box) { return $box.find('.baza-helper-compress-q').val() + '|' + ($box.find('.baza-helper-compress-w').val() || '0'); }
    function sync($box) { $box.find('.baza-helper-compress-apply').prop('disabled', $box.data('ok') !== key($box) || !$box.data('smaller')); }
    function busy($box, on) {
        $box.toggleClass('is-busy', on).find('button').prop('disabled', on);
        if (!on) sync($box);
    }
    function post(action, $box) {
        return $.post(cfg.ajaxUrl, {
            action: action,
            nonce: cfg.nonce,
            id: $box.data('id'),
            quality: $box.find('.baza-helper-compress-q').val(),
            side: $box.find('.baza-helper-compress-w').val() || 0
        });
    }
    function message(xhr) { return (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || t.failed; }

    // The page shows the new file at once: the model of the media modal, the pictures, the facts beside them.
    function refresh($box, d) {
        if (window.BazaHelperMediaRefresh) {
            window.BazaHelperMediaRefresh.visuals(d.id, d.url);
        } else if (window.wp && wp.media && wp.media.attachment) {
            var model = wp.media.attachment(d.id);
            if (model && model.fetch) model.fetch();
        }
        $('.wp_attachment_image img, #attachment_content img.thumbnail, .attachment-media-view img, .details-image, img.thumbnail').each(function () {
            $(this).removeAttr('srcset sizes').attr('src', d.url);
        });
        $('img').filter(function () { return (this.getAttribute('src') || '').split('?')[0] === d.url.split('?')[0]; }).attr('src', d.url);
        $('.misc-pub-filesize strong').text(d.size);
        $('.misc-pub-dimensions strong, .misc-pub-dimensions span').text(d.width + ' by ' + d.height + ' pixels');
        $box.find('.baza-helper-compress-now').empty()
            .append($('<span class="baza-helper-compress-pill"></span>').text(d.size_text))
            .append($('<span class="baza-helper-compress-pill"></span>').text(d.width + ' \u00d7 ' + d.height));
        $box.find('.baza-helper-compress-state').html(d.state);
        $box.removeData('ok').removeData('smaller');
    }

    $(document).on('input change', '.baza-helper-compress-q, .baza-helper-compress-w', function () {
        var $box = $(this).closest('.baza-helper-compress');
        var $range = $box.find('.baza-helper-compress-q');
        $box.find('.baza-helper-compress-q-out').text($range.val());
        // The filled part of the slider track (our own slider look, see _media-replace.scss).
        $range[0].style.setProperty('--baza-helper-fill', Math.round(($range.val() - 10) / 90 * 100) + '%');
        sync($box);
        if ($box.data('ok') !== key($box)) status($box, t.lookFirst, false);
    });

    $(document).on('click', '.baza-helper-compress-preview', function () {
        var $box = $(this).closest('.baza-helper-compress');
        busy($box, true);
        status($box, t.busy, false);
        post('baza_helper_compress_preview', $box).done(function (response) {
            if (!response || !response.success) { status($box, (response && response.data && response.data.message) || t.failed, true); return; }
            var d = response.data;
            $box.data('ok', key($box)).data('smaller', !!d.smaller);
            showResult($box, d);
        }).fail(function (xhr) { status($box, message(xhr), true); }).always(function () { busy($box, false); });
    });

    $(document).on('click', '.baza-helper-compress-apply', function () {
        var $box = $(this).closest('.baza-helper-compress');
        busy($box, true);
        status($box, t.busy, false);
        post('baza_helper_compress_apply', $box).done(function (response) {
            if (!response || !response.success) { status($box, (response && response.data && response.data.message) || t.failed, true); return; }
            refresh($box, response.data);
            status($box, t.applied, false);
        }).fail(function (xhr) { status($box, message(xhr), true); }).always(function () { busy($box, false); });
    });

    function act(button, action, confirmText, doneText) {
        var $box = $(button).closest('.baza-helper-compress');
        window.BazaHelperAsk(confirmText).then(function (yes) {
            if (!yes) return;
            busy($box, true);
            status($box, t.busy, false);
            post(action, $box).done(function (response) {
                if (!response || !response.success) { status($box, (response && response.data && response.data.message) || t.failed, true); return; }
                refresh($box, response.data);
                status($box, doneText, false);
            }).fail(function (xhr) { status($box, message(xhr), true); }).always(function () { busy($box, false); });
        });
    }
    $(document).on('click', '.baza-helper-compress-restore', function () { act(this, 'baza_helper_compress_restore', t.confirmRestore, t.restored); });
    $(document).on('click', '.baza-helper-compress-discard', function () { act(this, 'baza_helper_compress_discard', t.confirmDiscard, t.discarded); });
})(jQuery);
