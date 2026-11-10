/* Baza Helper, Translation links: the "Translations" panel in the block editor's document sidebar. The manager itself is drawn by translation-links.js. */
(function () {
    'use strict';
    var cfg = window.bazaHelperTL || {};
    var plugins = window.wp && wp.plugins, element = window.wp && wp.element, data = window.wp && wp.data;
    var Panel = window.wp && ((wp.editor && wp.editor.PluginDocumentSettingPanel) || (wp.editPost && wp.editPost.PluginDocumentSettingPanel));
    if (!plugins || !element || !data || !Panel || !window.BazaHelperTL) return;
    var el = element.createElement;
    plugins.registerPlugin('baza-helper-translation-links', {
        render: function () {
            var info = data.useSelect(function (select) {
                var editor = select('core/editor');
                return { id: editor.getCurrentPostId(), type: editor.getCurrentPostType() };
            }, []);
            if (!info.id || !info.type || (cfg.types || []).indexOf(info.type) < 0) return null;
            return el(Panel, { name: 'baza-helper-translation-links', title: (cfg.i18n && cfg.i18n.title) || 'Translations', className: 'baza-helper-tl-panel' },
                el('div', {
                    className: 'baza-helper-tl-box',
                    ref: function (node) {
                        if (node && node.getAttribute('data-mounted') !== String(info.id)) {
                            node.setAttribute('data-mounted', String(info.id));
                            window.BazaHelperTL.mount(node, info.id);
                        }
                    }
                }));
        }
    });
})();
