(function ($) {
    'use strict';
    var $root = $('.baza-helper-sc');
    if (!$root.length) return;
    var $rules = $('#baza-helper-sc-rules'), $empty = $('#baza-helper-sc-empty'), $active = $();

    function sync() { $empty.prop('hidden', $rules.children().length > 0); }

    // What each choice of a rule shows: the post types (scope "type"), the IDs (scope "post"), the shortcodes (mode "list").
    function show($rule) {
        var scope = $rule.find('[data-sc-scope]').val(), mode = $rule.find('[data-sc-mode]').val();
        $rule.find('[data-sc-types]').prop('hidden', scope !== 'type');
        $rule.find('[data-sc-ids]').prop('hidden', scope !== 'post');
        $rule.find('[data-sc-tags], [data-sc-chips]').prop('hidden', mode !== 'list');
    }

    // ── Post types: a searchable grid of chips with "x of y selected", all and none (for a site with twenty types) ──────────────────────────
    function typesCount($rule) {
        var $boxes = $rule.find('.baza-helper-sc-type input'), $count = $rule.find('[data-sc-count]');
        var text = ($count.data('format') || '%1$d / %2$d').replace('%1$d', $boxes.filter(':checked').length).replace('%2$d', $boxes.length);
        $count.text(text);
    }
    function typesFind($rule) {
        var term = $.trim($rule.find('[data-sc-type-find]').val() || '').toLowerCase();
        $rule.find('.baza-helper-sc-type').each(function () {
            $(this).prop('hidden', !!term && String($(this).data('scTypeName') || '').indexOf(term) === -1);
        });
    }
    $(document).on('change', '.baza-helper-sc-type input', function () { typesCount($(this).closest('[data-sc-rule]')); });
    $(document).on('input', '[data-sc-type-find]', function () { typesFind($(this).closest('[data-sc-rule]')); });
    // "Select all" takes the types that are shown (a search narrows it), "Clear" takes the choice away from all of them.
    $(document).on('click', '[data-sc-all], [data-sc-none]', function () {
        var $rule = $(this).closest('[data-sc-rule]'), all = $(this).is('[data-sc-all]');
        $rule.find('.baza-helper-sc-type').filter(function () { return all ? !this.hidden : true; }).find('input').prop('checked', all).first().trigger('change');
        typesCount($rule);
    });

    // ── Shortcodes: chips over a hidden comma list (the field the server reads keeps its name and its form) ─────────────────────────────
    function listOf(value) {
        var seen = {}, out = [];
        String(value || '').split(/[\s,;]+/).forEach(function (tag) {
            tag = tag.replace(/^\[+|\]+$/g, '');
            if (tag && !seen[tag.toLowerCase()]) { seen[tag.toLowerCase()] = true; out.push(tag); }
        });
        return out;
    }
    function enhance($rule) {
        var $field = $rule.find('[data-sc-tags]');
        if (!$field.length || $rule.data('chips')) return;
        $rule.data('chips', true);
        var $chips = $('<div class="baza-helper-sc-chips" data-sc-chips></div>'), $type = $('<input type="text" class="baza-helper-sc-chip-input" autocomplete="off" list="baza-helper-sc-list">').attr('placeholder', $field.attr('placeholder') || '');
        $field.attr('type', 'hidden').prop('hidden', false).removeAttr('list').removeAttr('placeholder').after($chips);
        function save(tags) {
            $field.val(tags.join(', ')).trigger('input').trigger('change');
            draw(tags);
        }
        function draw(tags) {
            $chips.empty();
            tags.forEach(function (tag) {
                $('<span class="baza-helper-sc-chip"></span>').append($('<code></code>').text(tag), $('<button type="button" class="baza-helper-sc-chip-x" aria-label="×"></button>').text('×').attr('data-sc-chip-x', tag)).appendTo($chips);
            });
            $chips.append($type);
        }
        function add(raw) {
            var tags = listOf($field.val()), more = listOf(raw);
            if (!more.length) return;
            more.forEach(function (tag) { if (tags.map(function (t) { return t.toLowerCase(); }).indexOf(tag.toLowerCase()) === -1) tags.push(tag); });
            $type.val('');
            save(tags);
            $type.trigger('focus');
        }
        $rule.data('scAdd', add);
        draw(listOf($field.val()));
        $chips.on('click', '[data-sc-chip-x]', function () {
            var gone = String($(this).attr('data-sc-chip-x')).toLowerCase();
            save(listOf($field.val()).filter(function (tag) { return tag.toLowerCase() !== gone; }));
        });
        $chips.on('click', function (event) { if (event.target === $chips[0]) $type.trigger('focus'); });
        $type.on('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ',' || event.key === ' ') {
                if (!$.trim($type.val())) { if (event.key === 'Enter') event.preventDefault(); return; }
                event.preventDefault();
                add($type.val());
            } else if (event.key === 'Backspace' && !$type.val()) {
                var tags = listOf($field.val());
                if (tags.length) { tags.pop(); save(tags); }
            }
        });
        // A name picked from the suggestions (or pasted) is a chip as soon as the field loses focus or the list is used.
        $type.on('change blur', function () { if ($.trim($type.val())) add($type.val()); });
        show($rule);
    }

    function setup($rule) {
        enhance($rule);
        typesCount($rule);
        show($rule);
    }
    $rules.children('[data-sc-rule]').each(function () { setup($(this)); });
    $active = $rules.children().last();

    // A new rule is the template with its number filled in: rule names must stay unique, so the next number is above every one in use.
    $(document).on('click', '#baza-helper-sc-add', function () {
        var next = 0;
        $rules.find('[name^="baza_helper_shortcodes[rules]["]').each(function () {
            var n = parseInt(this.name.replace(/^baza_helper_shortcodes\[rules\]\[(\d+)\].*/, '$1'), 10);
            if (n >= next) next = n + 1;
        });
        var html = document.getElementById('baza-helper-sc-template').innerHTML.replace(/__i__/g, String(next));
        $rules.append(html);
        sync();
        $active = $rules.children().last();
        setup($active);
        $active.find('select').first().trigger('focus');
    });
    $(document).on('click', '[data-sc-remove]', function () {
        var $rule = $(this).closest('[data-sc-rule]');
        if ($rule.is($active)) $active = $();
        $rule.remove();
        sync();
    });
    $(document).on('change', '[data-sc-scope], [data-sc-mode]', function () { show($(this).closest('[data-sc-rule]')); });
    $(document).on('focusin click', '[data-sc-rule]', function () { $active = $(this); });

    // ── The shortcodes of the site: a name is found by a part of it, and a click puts it in the rule being worked on ───────────────────────
    $(document).on('input', '[data-sc-search]', function () {
        var term = $.trim($(this).val()).toLowerCase().replace(/[\[\]]/g, '');
        var $codes = $('#baza-helper-sc-known .baza-helper-sc-code'), shown = 0;
        $codes.each(function () {
            var hit = !term || String($(this).attr('data-sc-code')).toLowerCase().indexOf(term) !== -1;
            $(this).prop('hidden', !hit);
            if (hit) shown++;
        });
        var $found = $('#baza-helper-sc-found');
        if (!term) { $found.prop('hidden', true); return; }
        $found.text(shown ? shown + ' / ' + $codes.length : ($found.data('none') || '')).prop('hidden', false);
    });
    $(document).on('click', '.baza-helper-sc-code', function () {
        var tag = $(this).attr('data-sc-code');
        if (!$active.length || !$active.closest('body').length) {
            if (!$rules.children().length) $('#baza-helper-sc-add').trigger('click');
            $active = $rules.children().last();
        }
        var $mode = $active.find('[data-sc-mode]');
        if ($mode.val() !== 'list') { $mode.val('list').trigger('change'); }
        var add = $active.data('scAdd');
        if (add) add(tag);
        $active.addClass('is-touched');
        window.setTimeout(function () { $active.removeClass('is-touched'); }, 700);
    });
})(jQuery);
