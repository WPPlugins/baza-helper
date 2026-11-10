(function () {
    'use strict';
    // ARIA value attributes only mean something on a role that has a value. Builders print or script them on plain elements
    // (Elementor's progress bar gets aria-valuenow from its own script); the browser ignores them and PageSpeed flags them
    // ("[aria-*] attributes do not match their roles"). They are removed where no role can use them, once now and whenever a script sets them again.
    var ROLES = ' progressbar slider spinbutton scrollbar meter separator scrollbar ';
    var ATTRS = ['aria-valuenow', 'aria-valuemin', 'aria-valuemax', 'aria-valuetext'];
    var SELECTOR = ATTRS.map(function (a) { return '[' + a + ']'; }).join(',');
    function fix(el) {
        if (!el || el.nodeType !== 1) return;
        var role = (el.getAttribute('role') || '').toLowerCase().split(/\s+/)[0];
        if (role && ROLES.indexOf(' ' + role + ' ') !== -1) return;
        ATTRS.forEach(function (a) { if (el.hasAttribute(a)) el.removeAttribute(a); });
    }
    // A plain div or span cannot carry a name ("ARIA attributes are not allowed on the element"): one that has an aria-label and no role is a
    // labelled group, the same repair the server makes in the page it prints (LinkNames::label_roles()), here for labels a script adds afterwards.
    function labelled(el) {
        if (!el || el.nodeType !== 1 || (el.tagName !== 'DIV' && el.tagName !== 'SPAN') || el.hasAttribute('role')) return;
        if ((el.getAttribute('aria-label') || '').trim() !== '') el.setAttribute('role', 'group');
    }
    // A list item needs a list around it ("List items are not contained within ul or ol"). A carousel script (Owl, Slick) moves the items of a
    // product list into plain divs; such an item is told to be a plain block, the way it looks.
    function orphan(li) {
        if (li.hasAttribute('role')) return;
        var parent = li.parentElement, tag = parent ? parent.tagName : '';
        if (parent && tag !== 'UL' && tag !== 'OL' && tag !== 'MENU' && !/^(list|group|menu|menubar|listbox|tablist|tree|radiogroup)$/.test(parent.getAttribute('role') || '')) li.setAttribute('role', 'presentation');
    }
    function scan(root) {
        if (!root || !root.querySelectorAll) return;
        if (root.matches && root.matches(SELECTOR)) fix(root);
        labelled(root);
        var named = root.querySelectorAll('div[aria-label]:not([role]), span[aria-label]:not([role])');
        for (var n = 0; n < named.length; n++) labelled(named[n]);
        var list = root.querySelectorAll(SELECTOR);
        for (var i = 0; i < list.length; i++) fix(list[i]);
        if (root.tagName === 'LI') orphan(root);
        var items = root.querySelectorAll('li:not([role])');
        for (var k = 0; k < items.length; k++) orphan(items[k]);
    }
    scan(document);
    if (!window.MutationObserver) return;
    new MutationObserver(function (records) {
        for (var i = 0; i < records.length; i++) {
            var r = records[i];
            if (r.type === 'attributes') { fix(r.target); labelled(r.target); }
            else for (var j = 0; j < r.addedNodes.length; j++) scan(r.addedNodes[j]);
        }
    }).observe(document.documentElement, { attributes: true, attributeFilter: ATTRS.concat(['aria-label']), childList: true, subtree: true });
})();
