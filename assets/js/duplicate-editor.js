/* Baza Helper, Duplicate: a "Duplicate" row in the block editor's Summary panel. It follows a link made on the server (with its nonce). */
(function () {
    'use strict';
    var cfg = window.bazaHelperDuplicateEditor || {};
    var plugins = window.wp && wp.plugins, element = window.wp && wp.element, components = window.wp && wp.components;
    var slot = window.wp && ((wp.editor && wp.editor.PluginPostStatusInfo) || (wp.editPost && wp.editPost.PluginPostStatusInfo));
    if (!cfg.url || !plugins || !element || !components || !slot) return;
    var el = element.createElement;
    plugins.registerPlugin('baza-helper-duplicate', {
        render: function () {
            return el(slot, { className: 'baza-helper-duplicate-status' },
                el(components.Button, { variant: 'secondary', size: 'compact', href: cfg.url }, cfg.label || 'Duplicate'));
        }
    });
})();
