/**
 * A round flag at the start of the block editor's top-right controls: the language of the page being edited.
 * Polylang keeps the language as the page's `lang` attribute, so the flag follows a change made in its panel
 * at once; the language the page was opened in is the starting point.
 */
(function () {
    'use strict';
    var cfg = window.bazaHelperEditorLanguage || {};
    var languages = cfg.languages || {};
    if (!window.wp || !wp.data || !Object.keys(languages).length) return;

    var badge = document.createElement('span');
    badge.className = 'baza-helper-editor-lang';
    badge.setAttribute('role', 'img');

    function slug() {
        var editor = wp.data.select('core/editor');
        var live = editor && editor.getEditedPostAttribute ? editor.getEditedPostAttribute('lang') : '';
        return (typeof live === 'string' && languages[live]) ? live : (cfg.current || '');
    }
    function paint() {
        var lang = languages[slug()];
        badge.hidden = !lang;
        if (!lang) return;
        var text = (cfg.label || '%s').replace('%s', lang.name);
        badge.title = text;
        badge.setAttribute('aria-label', text);
        badge.setAttribute('data-lang', lang.slug);
        badge.textContent = '';
        if (lang.flag) {
            var img = document.createElement('img');
            img.src = lang.flag;
            img.alt = '';
            img.decoding = 'async';
            badge.appendChild(img);
        } else {
            badge.textContent = lang.slug.slice(0, 2);
        }
    }
    // The top bar is drawn by React and can be redrawn; the flag is put back at its start whenever it is gone.
    function place() {
        var bar = document.querySelector('.editor-header__settings, .edit-post-header__settings');
        if (bar && bar.firstChild !== badge) bar.insertBefore(badge, bar.firstChild);
    }
    paint();
    wp.data.subscribe(function () { paint(); });
    new MutationObserver(place).observe(document.body, { childList: true, subtree: true });
    place();
})();
