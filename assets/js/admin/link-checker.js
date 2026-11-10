/**
 * Link checker tab: scans in batches (so a large site never times out), lists the wrong links
 * with a suggested replacement, and fixes one or all of them.
 */
(function ($) {
    'use strict';

    var cfg = window.bazaHelperLinkChecker || { i18n: {} };
    var t = cfg.i18n;
    var $root = $('#baza-helper-link-checker');
    if (!$root.length) return;

    var $scan = $root.find('[data-links-scan]');
    var $fixAll = $root.find('[data-links-fixall]');
    var $bar = $root.find('.baza-helper-links-progress');
    // Progress and short results are one pop-up toast changed in place (no status line on the page).
    var say = window.BazaHelperToast && BazaHelperToast.status ? BazaHelperToast.status() : function (text, isError) { if (text && window.BazaHelperNotice) BazaHelperNotice(text, !!isError); };
    var $results = $root.find('.baza-helper-links-results');
    var issues = [];
    var busy = false;

    function format(template) {
        var args = Array.prototype.slice.call(arguments, 1);
        var index = 0;
        return String(template).replace(/%(\d+\$)?d/g, function (m, pos) { return args[pos ? parseInt(pos, 10) - 1 : index++]; });
    }

    function call(action, data) {
        return $.ajax({ url: cfg.ajaxUrl, method: 'POST', timeout: 60000, data: $.extend({ action: action, nonce: cfg.nonce }, data) });
    }

    function why(issue) {
        return 'wrong_language' === issue.reason ? t.wrongLang : ('broken_path' === issue.reason ? t.brokenPath : t.noFix);
    }

    function fixable() {
        return issues.filter(function (issue) { return issue.new_url && !issue.done; });
    }

    function render() {
        $results.empty().prop('hidden', !issues.length);
        if (!issues.length) return;
        var $table = $('<table class="baza-helper-links-table"><thead><tr></tr></thead><tbody></tbody></table>');
        [t.colPost, t.colLink, t.colWhy, t.colAction].forEach(function (label) { $table.find('tr').append($('<th></th>').text(label)); });
        issues.forEach(function (issue, index) {
            var $row = $('<tr></tr>').toggleClass('is-done', !!issue.done);
            var $post = $('<td></td>');
            $post.append($('<strong></strong>').text(issue.post_title || '#' + issue.post_id));
            if (issue.lang) $post.append($('<span class="baza-helper-links-lang"></span>').text(issue.lang));
            if (issue.edit_url) $post.append($('<a target="_blank" rel="noopener"></a>').attr('href', issue.edit_url).text(t.edit));
            var $link = $('<td class="baza-helper-links-url"></td>').append($('<code></code>').text(issue.old_url));
            if (issue.new_url) $link.append($('<span></span>').text('> ' + issue.new_url));
            else if (issue.link_title) $link.append($('<span></span>').text('> ' + issue.link_title));
            var $act = $('<td></td>');
            if (issue.done) $act.append($('<span class="baza-helper-links-ok"></span>').text(t.fixed));
            else if (issue.new_url) $act.append($('<button type="button" class="bbc-button"></button>').text(t.fix).on('click', function () { fix([issue], $(this)); }));
            else $act.append($('<span class="baza-helper-links-muted"></span>').text(t.noFix));
            $row.append($post, $link, $('<td></td>').text(why(issue)), $act);
            $table.find('tbody').append($row);
        });
        $results.append($table);
        var left = fixable().length;
        $fixAll.prop('hidden', left < 2).text(t.fixAll + ' (' + left + ')');
    }

    function fix(list, $button) {
        if (busy || !list.length) return;
        busy = true;
        $button && $button.prop('disabled', true);
        $fixAll.prop('disabled', true);
        call('baza_helper_links_fix', { fixes: JSON.stringify(list.map(function (i) { return { post_id: i.post_id, old_url: i.old_url, new_url: i.new_url }; })) })
            .done(function (response) {
                var results = (response && response.success && response.data.results) || [], fixed = 0, left = 0;
                results.forEach(function (res) {
                    if (!res.ok) { left++; return; }
                    fixed++;
                    issues.forEach(function (issue) { if (issue.post_id === res.post_id && issue.old_url === res.old_url) issue.done = true; });
                });
                if (response && !response.success && window.BazaHelperNotice) BazaHelperNotice((response.data && response.data.message) || t.failed, true);
                // The result in the pop-up: how many links were changed and how many were not.
                else if (window.BazaHelperNotice && results.length) BazaHelperNotice(left ? format(t.fixedPart, fixed, left) : format(t.fixedDone, fixed), !fixed);
            })
            .fail(function () { if (window.BazaHelperNotice) BazaHelperNotice(t.failed, true); })
            .always(function () { busy = false; $fixAll.prop('disabled', false); render(); });
    }

    function scan(offset) {
        call('baza_helper_links_scan', { offset: offset }).done(function (response) {
            if (!response || !response.success) {
                say((response && response.data && response.data.message) || t.failed, true);
                if (window.BazaHelperNotice) BazaHelperNotice((response && response.data && response.data.message) || t.failed, true);
                finish(true);
                return;
            }
            var data = response.data;
            issues = issues.concat(data.issues || []);
            $bar.find('span').css('width', Math.min(100, data.total ? (data.next / data.total) * 100 : 100) + '%');
            say(format(t.progress, data.next, data.total), false, true);
            render();
            if (data.done) finish(); else scan(data.next);
        }).fail(function () { say(t.failed, true); finish(true); });
    }

    function finish(failed) {
        busy = false;
        $scan.prop('disabled', false);
        $bar.prop('hidden', true);
        say(issues.length ? format(t.found, issues.length) : t.clean);
        if (!failed && window.BazaHelperNotice) BazaHelperNotice(issues.length ? format(t.found, issues.length) : t.clean, false);
        render();
    }

    $scan.on('click', function () {
        if (busy) return;
        busy = true;
        issues = [];
        $scan.prop('disabled', true);
        $bar.prop('hidden', false).find('span').css('width', '0%');
        say(t.scanning, false, true);
        render();
        scan(0);
    });
    $fixAll.on('click', function () { fix(fixable()); });
})(jQuery);
