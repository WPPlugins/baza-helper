(function ($) {
    'use strict';
    var cfg = window.bazaHelperSiteTools || {};

    function say(response) {
        var data = (response && response.data) || {};
        if (data.message && window.BazaHelperNotice) BazaHelperNotice(data.message, !(response && response.success));
    }

    // The fields of one channel, as they are typed (not yet saved): the same names the save sends, without the prefix.
    function typed(channel) {
        var data = {}, prefix = 'baza_helper_' + channel + '[';
        $('[name^="' + prefix + '"]').each(function () {
            data[this.name.slice(prefix.length, -1)] = this.value;
        });
        return data;
    }

    function request(action, button, done, channel) {
        var $button = $(button).prop('disabled', true);
        $.post(cfg.ajaxUrl, $.extend(typed(channel || 'telegram'), { action: action, nonce: cfg.nonce, channel: channel || '' })).done(function (response) { done && done(response); say(response); })
            .fail(function (xhr) {
                var d = xhr && xhr.responseJSON && xhr.responseJSON.data;
                if (window.BazaHelperNotice) BazaHelperNotice((d && d.message) || cfg.error, true);
            }).always(function () { $button.prop('disabled', false); });
    }

    $(document).on('click', '[data-messenger-test]', function () {
        var channel = $(this).attr('data-messenger-test');
        request('baza_helper_messengers_test', this, null, channel);
    });

    // The chats that wrote to the bot: one click puts a chat into the list.
    $(document).on('click', '#baza-helper-tg-find', function () {
        var $list = $('#baza-helper-tg-chats').prop('hidden', true).empty();
        request('baza_helper_telegram_chats', this, function (response) {
            var chats = (response && response.success && response.data.chats) || [];
            if (!chats.length) {
                $('<p class="description"></p>').text($list.data('empty')).appendTo($list);
            }
            chats.forEach(function (chat) {
                $('<button type="button" class="bbc-button"></button>').text(chat.name ? chat.name + ' (' + chat.id + ')' : chat.id)
                    .on('click', function () {
                        var $field = $('[name="baza_helper_telegram[chats]"]'), have = $field.val().split(/\s+/).filter(Boolean);
                        if (have.indexOf(chat.id) === -1) have.push(chat.id);
                        $field.val(have.join('\n')).trigger('input').trigger('change');
                    }).appendTo($list);
            });
            $list.prop('hidden', false);
        });
    });
})(jQuery);
