/**
 * Menu studio: the site's own menu tree editor.
 *
 * A flat array of items (id, parent, order, type, url, hall_id, labels, blocks; see includes/menu/menu-data.php) drawn as a canvas of cards
 * or as an indented list. Both views move an item with its children to any level by pointer (canvas: drop on a card or its edge; list: drag
 * the handle, a line shows the place and the level) or by keyboard (list: Space on the handle, arrows, Space). Nothing is saved until the Save
 * button (or Ctrl/Cmd+S) is used; every result goes through the shared pop-up notice (BazaHelperNotice).
 */
(function ($) {
    // Shortcut wording for the platform: Command on a Mac, Ctrl elsewhere.
    var MOD = /mac|iphone|ipad/i.test((navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || '') ? '\u2318' : 'Ctrl+';
    'use strict';

    var cfg = window.bazaHelperMenu || { items: [], languages: [], halls: [], i18n: {} };
    var $mount = $('#baza-helper-menu-builder');
    if (!$mount.length) return;


    // Keep the editor usable when a cached admin response contains an older dictionary.
    var i18n = $.extend({
    "editorTitle": "Menu studio",
    "editorHint": "Build your navigation, then shape the content of each mega panel.",
    "unsaved": "Unsaved changes",
    "saveMenu": "Save menu",
    "structure": "Menu structure",
    "search": "Find a menu item…",
    "empty": "Add your first link, hall or mega panel to get started.",
    "itemSettings": "Item settings",
    "selectItem": "Select an item to edit its details.",
    "toggleChildren": "Expand or collapse children",
    "close": "Close item settings",
    "addChild": "Add child",
    "duplicate": "Duplicate",
    "moveUp": "Move up",
    "moveDown": "Move down",
    "topLevel": "Top level",
    "parent": "Parent item",
    "panelBg": "Panel background",
    "panelText": "Panel text color",
    "inheritColor": "Use theme color",
    "saving": "Saving…",
    "saved": "Menu saved.",
    "saveError": "Failed to save the menu.",
    "newItem": "New item",
    "untitled": "(untitled)",
    "confirmDelete": "Remove this menu item and everything under it?",
    "addItem": "Add item",
    "addBlock": "Add block",
    "typeCustom": "Custom link",
    "typeHall": "A hall",
    "typeMega": "Mega panel",
    "blockText": "Text",
    "blockImage": "Image",
    "blockLinks": "Link group",
    "blockHallGrid": "Halls",
    "columns": "Columns",
    "chooseImage": "Choose image",
    "imageAlt": "Alternative text (leave empty for decorative images)",
    "imageLinkLabel": "Image link accessible name",
    "addLink": "Add link",
    "title": "Title",
    "type": "Type",
    "url": "URL",
    "remove": "Remove",
    "undo": "Undo",
    "redo": "Redo",
    "library": "Library",
    "libPages": "Pages",
    "libHalls": "Halls",
    "libNew": "New",
    "libSearch": "Search pages and halls… (press / )",
    "libSearchPages": "Search pages… (press / )",
    "emptyNoHalls": "Add your first link or mega panel to get started.",
    "tplClassicHintNoHalls": "Home, a mega panel, About, Contacts",
    "tplMore": "More",
    "libEmpty": "Nothing found.",
    "libHint": "Drag onto a card to nest it, onto its edge to place it beside, or onto empty canvas to add at the end.",
    "missing": "missing translations",
    "rename": "Rename",
    "allTranslated": "All translated",
    "selected": "selected",
    "clearSelection": "Clear selection",
    "confirmDeleteMany": "Remove the selected items and everything under them?",
    "issues": "to check",
    "issueNoLink": "This link has no address yet.",
    "issueUnknown": "No page found for this address.",
    "issueHall": "The hall this points to no longer exists.",
    "issueEmpty": "This mega panel is empty.",
    "templates": "Templates",
    "tplClassic": "Classic",
    "tplClassicHint": "Home, a mega panel with your halls, About, Contacts",
    "tplBooking": "Booking site",
    "tplBookingHint": "Halls, Prices, Gallery, a Help group",
    "tplMinimal": "Minimal",
    "tplMinimalHint": "Home, Book, Contacts",
    "tplHalls": "Halls",
    "tplAbout": "About",
    "tplContacts": "Contacts",
    "tplHome": "Home",
    "tplPrices": "Prices",
    "tplGallery": "Gallery",
    "tplHelp": "Help",
    "tplFaq": "FAQ",
    "tplBook": "Book",
    "minimap": "Overview"
}, cfg.i18n || {});
    // Halls are the booking calendar's services: every hall control exists only when that plugin is installed.
    var HALLS = !!cfg.hasHalls;
    var items = (cfg.items || []).map(function (item) { return $.extend(true, {}, item); });
    var activeId = items.length ? items[0].id : null;
    // Several menus: `current` is the one on the canvas; `overview` lists them and the theme's locations.
    var overview = cfg.overview || { menus: [{ id: 'main', name: 'Main menu', count: items.length }], locations: [], assigned: {} };
    var current = 'main';
    var query = '';
    var collapsed = {};
    var revision = 0;
    var saving = false;
    var saveState = 'saved';
    var fieldSequence = 0;
    var dirty = false;
    var blockExpansion = new WeakMap();
    var undoStack = [];
    var redoStack = [];
    var lastSnap = JSON.stringify(items);
    var lastPush = 0;
    var restoring = false;
    var libraryTab = 'pages';
    var libraryQuery = '';
    var onlyMissing = false;
    var onlyIssues = false;
    var selected = {};

    // The exact glyphs blocks.js already ported from the plugin's own admin icon set
    // (assets/js/admin/bbc-admin-utils.js) for its FAQ/video-slider editors - restated here
    // rather than re-copied from the plugin a second time, so every one of the theme's own
    // editors draws the same up/down/remove from the same source.
    // Every icon comes from the plugin's icon set (window.BazaHelperIcons), read when it is drawn.
    function setIcon(name) {
        return (window.BazaHelperIcons || {})[name] || '';
    }
    function fromSet(map) {
        var out = {};
        Object.keys(map).forEach(function (key) {
            Object.defineProperty(out, key, { enumerable: true, get: function () { return (window.BazaHelperIcons || {})[map[key]] || ''; } });
        });
        return out;
    }
    var ICONS = fromSet({ chevron: 'chevron-down', trash: 'trash', close: 'close', plus: 'plus' });

    var CANVAS_ICONS = fromSet({ minus: 'minus', plus: 'plus', expand: 'expand', compress: 'compress' });

    function icon(name, extraClass) {
        return $('<span class="theme-icon theme-icon-' + name + (extraClass ? ' ' + extraClass : '') + '"></span>').html((window.BazaHelperIcons || {})[name] || ICONS[name]);
    }

    function uid() {
        return 'itm_' + Math.random().toString(36).slice(2, 10) + Date.now().toString(36);
    }

    function say(message, isError) {
        if (window.BazaHelperNotice) BazaHelperNotice(message, isError);
    }

    /** The plugin's own dialog. Without it nothing is confirmed, so the answer is no. */
    function confirmDialog(message) {
        if (window.BazaHelperConfirm) return BazaHelperConfirm.confirm(message);
        return $.Deferred().resolve(false).promise();
    }

    function findItem(id) {
        for (var i = 0; i < items.length; i++) {
            if (items[i].id === id) return items[i];
        }
        return null;
    }

    function childrenOf(parentId) {
        return items
            .filter(function (item) { return item.parent === parentId; })
            .sort(function (a, b) { return a.order - b.order; });
    }

    function descendantIds(id) {
        var out = [];
        childrenOf(id).forEach(function (child) {
            out.push(child.id);
            out = out.concat(descendantIds(child.id));
        });
        return out;
    }

    /**
     * cfg.languages, with the site's own default language (cfg.defaultLang, from
     * baza_helper_menu_default_lang() - not necessarily the same one baza_helper_menu_languages()
     * happens to list first) moved to the front - so the tab strip always opens on the site's
     * main language, whatever order the active multilingual plugin itself returns them in.
     */
    function orderedLanguages() {
        var langs = cfg.languages || [];
        if (!cfg.defaultLang) return langs;

        var index = -1;
        for (var i = 0; i < langs.length; i++) {
            if (langs[i].code === cfg.defaultLang) { index = i; break; }
        }
        if (index <= 0) return langs;

        var reordered = langs.slice();
        var found = reordered.splice(index, 1)[0];
        reordered.unshift(found);
        return reordered;
    }

    function firstLabel(labels) {
        labels = labels || {};
        var langs = orderedLanguages();
        for (var i = 0; i < langs.length; i++) {
            var code = langs[i].code;
            if (labels[code]) return labels[code];
        }
        for (var code2 in labels) {
            if (labels[code2]) return labels[code2];
        }
        return '';
    }

    function itemLabel(item) {
        return firstLabel(item.labels) || i18n.untitled || '(untitled)';
    }

    function typeLabel(type) {
        var key = 'type' + type.charAt(0).toUpperCase() + type.slice(1);
        return i18n[key] || type;
    }

    // ── Persistence ──────────────────────────────────────────────────────────

    function status(state) {
        saveState = state;
        var messages = { saving: i18n.saving, dirty: i18n.unsaved };
        $mount.find('.baza-helper-menu-save-status').text(messages[state] || '').attr('data-state', state).prop('hidden', !messages[state]);
        $mount.find('.baza-helper-menu-save').prop('disabled', saving || !dirty);
    }

    /** Remember the state before a change; edits made in quick succession count as one step. */
    function remember() {
        var now = Date.now();
        var snap = JSON.stringify(items);
        if (restoring || snap === lastSnap) return;
        if (now - lastPush > 700) {
            undoStack.push(lastSnap);
            if (undoStack.length > 80) undoStack.shift();
            redoStack = [];
        }
        lastPush = now;
        lastSnap = snap;
        renderHistory();
    }

    function restore(snapshot) {
        restoring = true;
        items = JSON.parse(snapshot);
        lastSnap = snapshot;
        lastPush = 0;
        if (activeId && !findItem(activeId)) activeId = null;
        draw();
        renderEditPanel(activeId);
        scheduleSave();
        restoring = false;
        renderHistory();
    }

    function undo() {
        if (!undoStack.length) return;
        redoStack.push(JSON.stringify(items));
        restore(undoStack.pop());
    }

    function redo() {
        if (!redoStack.length) return;
        undoStack.push(JSON.stringify(items));
        restore(redoStack.pop());
    }

    function renderHistory() {
        $mount.find('.baza-helper-undo').prop('disabled', !undoStack.length);
        $mount.find('.baza-helper-redo').prop('disabled', !redoStack.length);
    }

    /** A change was made: remembered for undo and marked as unsaved. Nothing is sent until the Save button is pressed. */
    function scheduleSave() {
        remember();
        dirty = true;
        revision++;
        status('dirty');
    }

    // Serialize requests: an older response must never acknowledge newer edits.
    function save() {
        if (!dirty || saving) return $.Deferred().resolve(false).promise();
        var sentRevision = revision;
        var payload = JSON.stringify(items);
        saving = true;
        status('saving');
        return $.ajax({ url: cfg.ajaxUrl, method: 'POST', timeout: 20000, data: {
            action: 'baza_helper_save_menu', nonce: cfg.nonce, menu: current, items: payload
        }}).then(function (response) {
            if (!response || !response.success) {
                say((response && response.data && response.data.message) || i18n.saveError, true);
                return false;
            }
            dirty = revision !== sentRevision;
            say(i18n.saved, false);
            return true;
        }, function () {
            say(i18n.saveError, true);
            return false;
        }).always(function () {
            saving = false;
            status(dirty ? 'dirty' : 'saved');
        });
    }

    $(window).on('beforeunload.bazaHelperMenu', function (event) {
        if (!dirty) return;
        event.preventDefault();
        event.originalEvent.returnValue = '';
    });
    $mount.on('baza-helper-menu-save', save);

    function button(text, handler, className) {
        return $('<button type="button"></button>').addClass(className || 'bbc-button bbc-button-secondary').text(text).on('click', handler);
    }

    // ── The studio: a node tree on a pannable canvas ─────────────────────────
    //
    // Every menu item is a card; branches are drawn as curves from a parent to its children.
    // Cards are positioned absolutely by a tidy-tree layout and keyed by item id, so any change -
    // adding, moving, collapsing - slides the existing cards to their new places instead of
    // redrawing the page. Pointer dragging re-orders (drop on a card's top or bottom edge) or nests
    // (drop on its middle); the data model underneath is still the flat items[] array.

    var NODE_W = 196, NODE_H = 52, COL_GAP = 84, ROW_GAP = 14, PAD = 36;
    var zoom = 1;
    var nodeEls = {};
    var firstDraw = true;
    var drag = null;

    var TYPE_ICONS = fromSet({ custom: 'custom', mega: 'mega', hall: 'hall', root: 'root' });

    function visibleChildren(parentId) {
        return collapsed[parentId] ? [] : childrenOf(parentId);
    }

    /** Tidy-tree layout: leaves take consecutive rows, parents sit centred on their children. */
    function layoutTree() {
        var pos = {};
        var row = 0;
        var depthMax = 0;

        function place(parentId, depth) {
            var ys = [];
            depthMax = Math.max(depthMax, depth);
            childrenOf(parentId).forEach(function (item) {
                var y;
                var kids = visibleChildren(item.id);
                if (kids.length) {
                    var childYs = place(item.id, depth + 1);
                    y = (childYs[0] + childYs[childYs.length - 1]) / 2;
                } else {
                    y = row++;
                }
                pos[item.id] = { d: depth, y: y };
                ys.push(y);
            });
            return ys;
        }

        var top = place('', 1);
        var rootY = top.length ? (top[0] + top[top.length - 1]) / 2 : 0;
        pos[''] = { d: 0, y: rootY };

        return { pos: pos, rows: Math.max(row, 1), depth: depthMax };
    }

    function nodeX(d) { return PAD + d * (NODE_W + COL_GAP); }
    function nodeY(y) { return PAD + y * (NODE_H + ROW_GAP); }

    function badgeFor(item) {
        if ('mega' === item.type) return (item.blocks || []).length + ' ' + (i18n.blocksShort || 'blocks');
        if ('hall' === item.type) {
            var hall = (cfg.halls || []).filter(function (h) { return h.id === item.hall_id; })[0];
            return hall ? hall.title : '-';
        }
        return item.url ? item.url.replace(/^https?:\/\/(www\.)?/, '').slice(0, 24) : '#';
    }

    function makeNode(item) {
        var id = item ? item.id : '';
        var type = item ? item.type : 'root';
        var $n = $('<div class="baza-helper-node" role="treeitem" tabindex="-1"></div>').attr({ 'data-id': id, 'data-type': type });
        $n.append($('<span class="baza-helper-node-icon"></span>').html(TYPE_ICONS[type] || TYPE_ICONS.custom));
        $n.append($('<span class="baza-helper-node-text"><b></b><i></i></span>'));
        if (item) {
            $n.append($('<span class="baza-helper-node-langs" aria-hidden="true"></span>'));
            $n.append($('<span class="baza-helper-node-issue" aria-hidden="true">!</span>'));
            $n.append($('<button type="button" class="baza-helper-node-fold" tabindex="-1"></button>').attr('aria-label', i18n.toggleChildren));
            $n.append($('<button type="button" class="baza-helper-node-delete" tabindex="-1"></button>').html(ICONS.trash).attr('aria-label', i18n.remove));
        }
        $n.append($('<button type="button" class="baza-helper-node-add" tabindex="-1"></button>').html(ICONS.plus).attr('aria-label', i18n.addChild));
        return $n;
    }

    function updateNode($n, item) {
        var id = item ? item.id : '';
        var type = item ? item.type : 'root';
        $n.attr('data-type', type);
        $n.find('.baza-helper-node-icon').html(TYPE_ICONS[type] || TYPE_ICONS.custom);
        $n.find('b').text(item ? itemLabel(item) : (i18n.menuRoot || 'Menu'));
        $n.find('i').text(item ? (typeLabel(item.type) + ', ' + badgeFor(item)) : (childrenOf('').length + ' ' + (i18n.itemsShort || 'items')));
        $n.toggleClass('is-active', id === activeId && !!item);
        $n.attr({ 'aria-selected': id === activeId, tabindex: id === activeId ? 0 : -1 });
        if (item) {
            var missing = missingLanguages(item);
            var $dots = $n.find('.baza-helper-node-langs').empty().toggle(!!(cfg.languages && cfg.languages.length > 1));
            var total = (cfg.languages || []).length;
            if (total > 6) {
                // Too many for dots: a short "done/total" instead.
                $dots.addClass('is-count').append($('<b></b>').toggleClass('is-missing', missing.length > 0).text((total - missing.length) + '/' + total).attr('title', missing.map(function (c) { return c.toUpperCase(); }).join(', ')));
            } else {
                $dots.removeClass('is-count');
                (cfg.languages || []).forEach(function (lang) {
                    $dots.append($('<span></span>').toggleClass('is-on', missing.indexOf(lang.code) === -1).attr('title', lang.code.toUpperCase()));
                });
            }
            $n.toggleClass('has-missing', missing.length > 0);
            var problems = issuesFor(item);
            $n.toggleClass('has-issue', problems.length > 0).find('.baza-helper-node-issue').attr('title', problems.join(' '));
            $n.toggleClass('is-selected', !!selected[item.id]);
            var count = childrenOf(item.id).length;
            var $fold = $n.find('.baza-helper-node-fold');
            $fold.toggle(count > 0).text(count).toggleClass('is-collapsed', !!collapsed[item.id]).attr('aria-expanded', !collapsed[item.id]);
            $n.attr('aria-expanded', count ? !collapsed[item.id] : null);
        }
    }

    function curve(x1, y1, x2, y2) {
        var dx = Math.max(36, (x2 - x1) * 0.55);
        return 'M' + x1 + ',' + y1 + ' C' + (x1 + dx) + ',' + y1 + ' ' + (x2 - dx) + ',' + y2 + ' ' + x2 + ',' + y2;
    }

    function pathToActive() {
        var ids = {};
        var current = findItem(activeId);
        while (current) { ids[current.id] = true; current = findItem(current.parent); }
        return ids;
    }

    /** Position every card, draw every branch. Safe to call after any change. */
    function draw() {
        var $stage = $mount.find('.baza-helper-stage');
        if (!$stage.length) return;
        $mount.find('.baza-helper-viewport > .baza-helper-menu-empty').prop('hidden', items.length > 0);
        var layout = layoutTree();
        var needle = query.toLocaleLowerCase().trim();
        var active = pathToActive();
        var wanted = { '': true };
        items.forEach(function (item) { wanted[item.id] = true; });

        // Which cards are visible (not inside a collapsed branch).
        var shown = { '': true };
        (function mark(parentId) {
            visibleChildren(parentId).forEach(function (item) { shown[item.id] = true; mark(item.id); });
        })('');

        // Create, update, remove.
        var order = 0;
        Object.keys(wanted).forEach(function (id) {
            var item = id ? findItem(id) : null;
            if (!nodeEls[id]) {
                nodeEls[id] = makeNode(item).appendTo($stage.find('.baza-helper-nodes'));
                if (!firstDraw) nodeEls[id].addClass('is-new');
                else nodeEls[id].css('animationDelay', (order * 28) + 'ms').addClass('is-intro');
            }
            order++;
            var $n = nodeEls[id];
            updateNode($n, item);
            var p = layout.pos[id];
            var visible = !!shown[id] && !!p;
            $n.toggleClass('is-hidden', !visible);
            if (p) $n.css('transform', 'translate(' + nodeX(p.d) + 'px,' + nodeY(p.y) + 'px)');
            $n.toggleClass('is-dim', (!!needle && !(item ? itemLabel(item).toLocaleLowerCase().indexOf(needle) !== -1 : true)) || (onlyMissing && !!item && !missingLanguages(item).length) || (onlyIssues && !!item && !issuesFor(item).length));
            $n.toggleClass('is-trail', !!active[id]);
        });
        Object.keys(nodeEls).forEach(function (id) {
            if (!wanted[id]) { nodeEls[id].remove(); delete nodeEls[id]; }
        });

        // Branches.
        var width = PAD * 2 + (layout.depth + 1) * (NODE_W + COL_GAP) - COL_GAP;
        var height = PAD * 2 + layout.rows * (NODE_H + ROW_GAP) - ROW_GAP;
        var svg = '';
        items.forEach(function (item) {
            if (!shown[item.id]) return;
            var from = layout.pos[item.parent], to = layout.pos[item.id];
            if (!from || !to) return;
            var d = curve(nodeX(from.d) + NODE_W, nodeY(from.y) + NODE_H / 2, nodeX(to.d), nodeY(to.y) + NODE_H / 2);
            svg += '<path class="baza-helper-branch' + (active[item.id] ? ' is-trail' : '') + '" pathLength="1" d="' + d + '"/>';
        });
        $stage.find('.baza-helper-branches').attr({ width: width, height: height }).html(svg);
        $stage.css({ width: width, height: height });
        $stage.parent().css({ width: width * zoom, height: height * zoom });
        $stage.css('transform', 'scale(' + zoom + ')');
        $mount.find('.baza-helper-studio-count').text(items.length);
        var missing = missingCount();
        $mount.find('.baza-helper-missing').prop('hidden', missing < 1).toggleClass('is-on', onlyMissing).attr('aria-pressed', String(onlyMissing)).find('b').text(missing);
        if (!missing && onlyMissing) onlyMissing = false;
        var issues = issueCount();
        $mount.find('.baza-helper-issues').prop('hidden', issues < 1).toggleClass('is-on', onlyIssues).attr('aria-pressed', String(onlyIssues)).find('b').text(issues);
        if (!issues && onlyIssues) onlyIssues = false;
        var picked = selectedIds().length;
        $mount.find('.baza-helper-selection').prop('hidden', picked < 2).find('b').text(picked);
        drawMinimap(layout, width, height);
        drawOutline();
        firstDraw = false;
    }


    // ── List view: the same tree as an indented outline, for big menus ───────

    var viewMode = 'canvas';
    try { if (window.localStorage && localStorage.getItem('bazaHelperMenuView') === 'list') viewMode = 'list'; } catch (e) { /* storage blocked: stay on the canvas */ }

    function setView(mode) {
        viewMode = mode;
        try { if (window.localStorage) localStorage.setItem('bazaHelperMenuView', mode); } catch (e) { /* ignore */ }
        $mount.find('.baza-helper-studio').toggleClass('is-list', mode === 'list');
        $mount.find('.baza-helper-menu-workspace').toggleClass('is-list', mode === 'list');
        $mount.closest('.bbc-inner-tab-content').add($mount).find('.baza-helper-view button').each(function () {
            var on = $(this).data('view') === mode;
            $(this).toggleClass('is-on', on).attr('aria-pressed', String(on));
        });
        draw();
    }

    /** Make an item the last child of the sibling just above it. */
    function indentItem(item) {
        var siblings = childrenOf(item.parent);
        var at = siblings.indexOf(item);
        if (at < 1) return;
        var parent = siblings[at - 1];
        item.parent = parent.id;
        item.order = childrenOf(parent.id).length;
        collapsed[parent.id] = false;
        normalizeOrders();
        scheduleSave();
        draw();
        focusItem(item.id);
    }

    /** Move an item out of its parent, to sit right after it. */
    function outdentItem(item) {
        var parent = findItem(item.parent);
        if (!parent) return;
        var target = parent.parent;
        var siblings = childrenOf(target).filter(function (sibling) { return sibling !== item; });
        siblings.splice(siblings.indexOf(parent) + 1, 0, item);
        item.parent = target;
        siblings.forEach(function (sibling, order) { sibling.order = order; });
        normalizeOrders();
        scheduleSave();
        draw();
        focusItem(item.id);
    }

    /** Put the keyboard focus back on an item after the tree was redrawn. */
    function focusItem(id) {
        if (viewMode === 'list') {
            $mount.find('.baza-helper-outline-main[data-id="' + id + '"]').trigger('focus');
        } else if (nodeEls[id]) {
            nodeEls[id].trigger('focus');
        }
    }

    function outlineIndent() {
        var $list = $mount.find('.baza-helper-outline-list').first();
        return $list.length ? (parseFloat(window.getComputedStyle($list[0]).getPropertyValue('--baza-helper-outline-indent')) || 24) : 24;
    }

    /** The rows that can be dropped between: every visible row except the dragged item and what hangs under it. */
    function outlineDropRows() {
        var rows = [];
        outlineDrag.$list.find('.baza-helper-outline-row').each(function () {
            if (outlineDrag.$li[0].contains(this)) return;
            var rect = this.getBoundingClientRect();
            rows.push({ id: this.getAttribute('data-id'), depth: +this.getAttribute('data-depth'), top: rect.top, bottom: rect.bottom, mid: (rect.top + rect.bottom) / 2 });
        });
        return rows;
    }

    /** Where a drop at this gap and level lands: the new parent and the position among its children. */
    function outlineDropPlan(rows, slot, depth) {
        var above = rows[slot - 1] || null;
        var below = rows[slot] || null;
        var minDepth = below ? below.depth : 0;
        var maxDepth = above ? above.depth + 1 : 0;
        if (minDepth > maxDepth) minDepth = maxDepth;
        depth = Math.max(minDepth, Math.min(maxDepth, depth));
        var parent = '';
        var after = null;
        if (above) {
            if (depth === above.depth + 1) {
                parent = above.id;
            } else {
                var node = findItem(above.id);
                var level = above.depth;
                while (level > depth) { node = findItem(node.parent); level--; }
                parent = node.parent;
                after = node.id;
            }
        }
        var siblings = childrenOf(parent).filter(function (sibling) { return sibling.id !== outlineDrag.id; });
        var index = after ? siblings.indexOf(findItem(after)) + 1 : (above && collapsed[above.id] ? siblings.length : 0);
        return { slot: slot, depth: depth, minDepth: minDepth, maxDepth: maxDepth, parent: parent, index: index, rows: rows };
    }

    function outlineShowDrop(plan) {
        var d = outlineDrag;
        var listRect = d.$list[0].getBoundingClientRect();
        var rows = plan.rows;
        var y = plan.slot > 0 ? rows[plan.slot - 1].bottom : (rows[0] ? rows[0].top : listRect.top);
        var left = plan.depth * outlineIndent();
        if (!d.$drop) d.$drop = $('<div class="baza-helper-outline-drop" aria-hidden="true"><span></span></div>').appendTo(d.$list);
        var parentItem = plan.parent ? findItem(plan.parent) : null;
        var where = parentItem ? (t('dropInside', 'Inside: ') + itemLabel(parentItem)) : t('topLevel', 'Top level');
        d.$drop.css({ top: y - listRect.top, left: left }).children().text(where);
        d.plan = plan;
        d.$live.text(itemLabel(findItem(d.id)) + ': ' + where + ', ' + t('dropPosition', 'position') + ' ' + (plan.index + 1));
    }

    function outlineDropFromPointer(x, y) {
        var rows = outlineDropRows();
        var slot = 0;
        rows.forEach(function (row) { if (row.mid < y) slot++; });
        var listLeft = outlineDrag.$list[0].getBoundingClientRect().left;
        outlineShowDrop(outlineDropPlan(rows, slot, Math.round((x - listLeft - 36) / outlineIndent())));
    }

    function outlineStopDrag(commit) {
        var d = outlineDrag;
        if (!d) return;
        outlineDrag = null;
        cancelAnimationFrame(d.raf);
        $(document).off('.bazaHelperOutline');
        d.$li.removeClass('is-dragging');
        d.$list.removeClass('is-sorting');
        d.$grip.attr('aria-pressed', 'false');
        if (d.$drop) d.$drop.remove();
        if (d.$ghost) d.$ghost.remove();
        d.$live.text('');
        var plan = d.plan;
        if (!commit || !plan) return;
        var item = findItem(d.id);
        var siblings = childrenOf(plan.parent).filter(function (sibling) { return sibling !== item; });
        var unchanged = item.parent === plan.parent && childrenOf(plan.parent).indexOf(item) === plan.index;
        if (unchanged) return;
        item.parent = plan.parent;
        siblings.splice(plan.index, 0, item);
        siblings.forEach(function (sibling, order) { sibling.order = order; });
        if (plan.parent) collapsed[plan.parent] = false;
        normalizeOrders();
        scheduleSave();
        draw();
        renderEditPanel(activeId);
        if (d.mode === 'keyboard') focusOutlineGrip(d.id);
    }

    function focusOutlineGrip(id) {
        $mount.find('.baza-helper-outline-grip[data-id="' + id + '"]').trigger('focus');
    }

    /** Start moving one list row: with the pointer (the handle is held) or with the keyboard (Space or Enter on the handle). */
    function outlineStartDrag(item, mode, $grip, event) {
        if (outlineDrag) outlineStopDrag(false);
        var $list = $mount.find('.baza-helper-outline-list').first();
        var $li = $list.find('li[data-id="' + item.id + '"]').first();
        outlineDrag = { id: item.id, mode: mode, $list: $list, $li: $li, $grip: $grip, $live: $mount.find('.baza-helper-outline-live'), plan: null, y: 0 };
        $li.addClass('is-dragging');
        $list.addClass('is-sorting');
        $grip.attr('aria-pressed', 'true');
        var rows = outlineDropRows();
        if (mode === 'pointer') {
            var $ghost = $('<div class="baza-helper-outline-ghost"></div>').text(itemLabel(item));
            var kids = descendantIds(item.id).length;
            if (kids) $ghost.append($('<small></small>').text('+' + kids));
            outlineDrag.$ghost = $ghost.appendTo('body').css({ left: event.clientX + 12, top: event.clientY + 8 });
            outlineDropFromPointer(event.clientX, event.clientY);
            var loop = function () {
                var d = outlineDrag;
                if (!d) return;
                if (d.y < 64) window.scrollBy(0, -16); else if (d.y > window.innerHeight - 64) window.scrollBy(0, 16);
                d.raf = requestAnimationFrame(loop);
            };
            outlineDrag.raf = requestAnimationFrame(loop);
            $(document).on('pointermove.bazaHelperOutline', function (e) {
                if (!outlineDrag) return;
                outlineDrag.y = e.clientY;
                outlineDrag.$ghost.css({ left: e.clientX + 12, top: e.clientY + 8 });
                outlineDropFromPointer(e.clientX, e.clientY);
            }).on('pointerup.bazaHelperOutline', function () { outlineStopDrag(true); })
              .on('pointercancel.bazaHelperOutline', function () { outlineStopDrag(false); })
              .on('keydown.bazaHelperOutline', function (e) { if (e.key === 'Escape') outlineStopDrag(false); });
        } else {
            var original = 0;
            $list.find('.baza-helper-outline-row').each(function (index) { if (this.getAttribute('data-id') === item.id) original = index; });
            var slot = original;
            var depth = +$li.children('.baza-helper-outline-row').attr('data-depth');
            outlineShowDrop(outlineDropPlan(rows, slot, depth));
            $(document).on('keydown.bazaHelperOutline', function (e) {
                if (!outlineDrag) return;
                var fresh = outlineDropRows();
                var current = outlineDrag.plan;
                var move = true;
                if (e.key === 'ArrowUp') slot = Math.max(0, slot - 1);
                else if (e.key === 'ArrowDown') slot = Math.min(fresh.length, slot + 1);
                else if (e.key === 'ArrowLeft') depth = current.depth - 1;
                else if (e.key === 'ArrowRight') depth = current.depth + 1;
                else move = false;
                if (move) {
                    e.preventDefault();
                    if (e.key === 'ArrowUp' || e.key === 'ArrowDown') depth = current.depth;
                    outlineShowDrop(outlineDropPlan(fresh, slot, depth));
                    depth = outlineDrag.plan.depth;
                } else if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    outlineStopDrag(true);
                } else if (e.key === 'Escape' || e.key === 'Tab') {
                    if (e.key === 'Escape') e.preventDefault();
                    outlineStopDrag(false);
                }
            });
            $grip.one('blur.bazaHelperOutline', function () { outlineStopDrag(false); });
        }
    }

    var outlineDrag = null;

    function drawOutline() {
        var $outline = $mount.find('.baza-helper-outline');
        if (!$outline.length || viewMode !== 'list') return;
        if (outlineDrag) outlineStopDrag(false);
        var needle = query.toLocaleLowerCase().trim();
        var $ul = $('<ul class="baza-helper-outline-list" role="tree"></ul>');
        function matches(item) {
            if (!needle) return true;
            if (itemLabel(item).toLocaleLowerCase().indexOf(needle) !== -1) return true;
            return childrenOf(item.id).some(matches);
        }
        function row(item, depth) {
            var kids = childrenOf(item.id);
            var open = !collapsed[item.id] || !!needle;
            var $li = $('<li role="treeitem"></li>').attr({ 'data-id': item.id, 'aria-level': depth + 1, 'aria-expanded': kids.length ? String(open) : null });
            var $row = $('<div class="baza-helper-outline-row"></div>').attr({ 'data-id': item.id, 'data-depth': depth }).css('--baza-helper-depth', depth).toggleClass('is-active', item.id === activeId);
            var $grip = $('<button type="button" class="baza-helper-outline-grip"></button>')
                .attr({ 'data-id': item.id, 'aria-pressed': 'false', 'aria-label': t('dragHandle', 'Move this item. Hold and drag, or press Space and use the arrow keys.'), title: t('dragHandleShort', 'Drag to move') })
                .prop('disabled', !!needle)
                .html(setIcon('more'))
                .on('pointerdown', function (event) {
                    if (event.button !== 0 || needle) return;
                    event.preventDefault();
                    outlineStartDrag(item, 'pointer', $grip, event.originalEvent);
                })
                .on('keydown', function (event) {
                    if (event.key !== ' ' && event.key !== 'Enter') return;
                    event.preventDefault();
                    if (outlineDrag) return;
                    event.stopPropagation();
                    outlineStartDrag(item, 'keyboard', $grip, event.originalEvent);
                });
            var $caret = $('<button type="button" class="baza-helper-outline-caret"></button>').attr('aria-label', open ? (i18n.collapse || 'Collapse') : (i18n.expand || 'Expand'));
            if (kids.length) {
                $caret.html(setIcon('caret')).toggleClass('is-open', open).on('click', function () { collapsed[item.id] = open; draw(); });
            } else { $caret.prop('disabled', true).addClass('is-leaf'); }
            var $main = $('<button type="button" class="baza-helper-outline-main"></button>').attr('data-id', item.id).on('click', function () { openEdit(item.id); })
                .on('keydown', function (event) {
                    if (!event.altKey) return;
                    var map = { ArrowUp: function () { shift(item, -1); }, ArrowDown: function () { shift(item, 1); }, ArrowLeft: function () { outdentItem(item); }, ArrowRight: function () { indentItem(item); } };
                    if (map[event.key]) { event.preventDefault(); map[event.key](); }
                });
            $main.append($('<span class="baza-helper-outline-label"></span>').text(itemLabel(item)));
            if (item.type !== 'custom') $main.append($('<span class="baza-helper-outline-type"></span>').text(typeLabel(item.type)));
            if (issuesFor(item).length) $main.append($('<span class="baza-helper-outline-warn"></span>').attr('title', issuesFor(item).join(' ')).html(setIcon('warning')));
            var $add = $('<button type="button" class="baza-helper-outline-add-child"></button>').attr({ 'aria-label': i18n.addChild || 'Add a sub-item', title: i18n.addChild || 'Add a sub-item' })
                .html(setIcon('plus')).on('click', function (event) { event.stopPropagation(); addItem(item.id); });
            $row.append($grip, $caret, $main, $add);
            $li.append($row);
            if (kids.length && open) {
                var $sub = $('<ul role="group"></ul>');
                kids.filter(matches).forEach(function (kid) { $sub.append(row(kid, depth + 1)); });
                $li.append($sub);
            }
            return $li;
        }
        childrenOf('').filter(matches).forEach(function (item) { $ul.append(row(item, 0)); });
        var $addRoot = $('<button type="button" class="bbc-button bbc-button-secondary baza-helper-outline-add"></button>').text(i18n.addItem || 'Add an item').on('click', function () { addItem(''); });
        var $live = $('<p class="screen-reader-text baza-helper-outline-live" role="status" aria-live="polite"></p>');
        var $hint = $('<p class="baza-helper-outline-hint"></p>').text(t('outlineHint', 'Drag the handle to move an item to any level, with everything under it. With the keyboard: Space on the handle, arrows to choose the place and the level, Space to drop.'));
        $outline.empty().append($hint, $ul, $addRoot, $live);
    }

    // ── Several menus: switcher, create / rename / delete, and where each one is shown ──────────────────

    function t(key, fallback) { return i18n[key] || fallback; }

    function menuName(id) {
        var found = overview.menus.filter(function (menu) { return menu.id === id; })[0];
        return found ? found.name : id;
    }

    function manage(data) {
        return $.ajax({ url: cfg.ajaxUrl, method: 'POST', timeout: 20000, data: $.extend({ action: 'baza_helper_menu_manage', nonce: cfg.nonce }, data) });
    }

    /** Runs `then` at once when nothing is unsaved; otherwise asks first, because the unsaved changes are dropped by what `then` does. */
    function afterSaved(then) {
        if (!dirty) { then(); return; }
        confirmDialog(t('unsavedLeave', 'You have unsaved changes. Continue without saving them?')).then(function (yes) {
            if (!yes) return;
            dirty = false;
            status('saved');
            then();
        });
    }

    /** Puts a menu on the canvas (items come from the server). */
    function openMenu(id, data) {
        overview = $.extend({}, overview, { menus: data.menus, locations: data.locations, assigned: data.assigned, isBlock: data.isBlock, wpMenus: data.wpMenus || [] });
        current = id;
        items = (data.items || []).map(function (item) { return $.extend(true, {}, item); });
        activeId = items.length ? items[0].id : null;
        collapsed = {};
        undoStack = []; redoStack = [];
        lastSnap = JSON.stringify(items);
        lastPush = 0;
        dirty = false;
        saveState = 'saved';
        render();
        draw();
        renderEditPanel(activeId);
    }

    function switchTo(id) {
        if (id === current) return;
        afterSaved(function () {
            $.ajax({ url: cfg.ajaxUrl, method: 'POST', timeout: 20000, data: { action: 'baza_helper_menu_load', nonce: cfg.nonce, menu: id } })
                .done(function (response) {
                    if (!response || !response.success) { say((response && response.data && response.data.message) || i18n.saveError, true); return; }
                    openMenu(response.data.menu, response.data);
                })
                .fail(function () { say(i18n.saveError, true); });
        });
    }

    // The button keeps its text; the answer is a pop-up notice.
    function copyText(text) {
        if (window.BazaHelperToast && BazaHelperToast.copy) { BazaHelperToast.copy(text, t('copied', 'Copied to the clipboard.')); return; }
        window.prompt('', text);
    }

    function buildMenusBar() {
        var $bar = $('<div class="baza-helper-menus"></div>');
        var $row = $('<div class="baza-helper-menus__row"></div>');
        var $select = $('<select class="baza-helper-menus__select"></select>').attr('aria-label', t('menuSelect', 'Menu'));
        overview.menus.forEach(function (menu) {
            $('<option></option>').val(menu.id).text(menu.name).prop('selected', menu.id === current).appendTo($select);
        });
        $select.on('change', function () { switchTo(this.value); });

        var $form = $('<form class="baza-helper-menus__form" hidden></form>');
        var $name = $('<input type="text" maxlength="60">').attr('aria-label', t('menuName', 'Menu name'));
        var formMode = '';
        var $ok = $('<button type="submit" class="bbc-button bbc-button-primary"></button>').text(t('menuOk', 'OK'));
        var $no = $('<button type="button" class="bbc-button bbc-button-secondary"></button>').text(t('menuCancel', 'Cancel')).on('click', function () { $form.prop('hidden', true); $row.find('.baza-helper-menus__actions').prop('hidden', false); });
        $form.append($name, $ok, $no).on('submit', function (event) {
            event.preventDefault();
            var value = $.trim($name.val());
            if (!value) { $name.trigger('focus'); return; }
            $ok.prop('disabled', true);
            var run = function (data) {
                manage(data).done(function (response) {
                    if (!response || !response.success) { say((response && response.data && response.data.message) || i18n.saveError, true); $ok.prop('disabled', false); return; }
                    openMenu(response.data.menu, response.data);
                }).fail(function () { say(i18n.saveError, true); $ok.prop('disabled', false); });
            };
            if (formMode === 'create') afterSaved(function () { run({ do: 'create', name: value }); });
            else run({ do: 'rename', menu: current, name: value });
        });
        function askName(mode, initial) {
            formMode = mode;
            $name.val(initial);
            $ok.prop('disabled', false);
            $row.find('.baza-helper-menus__actions').prop('hidden', true);
            $form.prop('hidden', false);
            $name.trigger('focus').trigger('select');
        }

        // New / Rename / Delete live in one "more" menu so the toolbar keeps to the menu picker, the placement and the save button.
        var $actions = $('<div class="baza-helper-menus__actions"></div>');
        var $more = $('<button type="button" class="bbc-button bbc-button-secondary baza-helper-menus__more" aria-haspopup="true" aria-expanded="false"></button>')
            .attr({ 'aria-label': t('menuMore', 'Menu actions'), title: t('menuMore', 'Menu actions') })
            .html(setIcon('more'));
        var $list = $('<div class="baza-helper-menus__list" role="menu" hidden></div>');
        function closeMore() { $list.prop('hidden', true); $more.attr('aria-expanded', 'false'); }
        function entry(label, fn, extra) {
            return $('<button type="button" role="menuitem"></button>').addClass(extra || '').text(label).on('click', function () { closeMore(); fn(); });
        }
        $list.append(
            entry(t('menuNew', 'New menu'), function () { askName('create', ''); }),
            entry(t('menuRename', 'Rename'), function () { askName('rename', menuName(current)); })
        );
        if ((overview.wpMenus || []).length) {
            $list.append(entry(t('menuImport', 'Import a WordPress menu'), function () { $bar.find('.baza-helper-import').prop('hidden', false); }));
        }
        if (current !== 'main') {
            $list.append(entry(t('menuDelete', 'Delete'), function () {
                confirmDialog(t('menuDeleteConfirm', 'Delete this menu and its items? Places that use it go back to the theme’s own menu.')).then(function (yes) {
                    if (!yes) return;
                    manage({ do: 'delete', menu: current }).done(function (response) {
                        if (response && response.success) openMenu(response.data.menu, response.data);
                        else say((response && response.data && response.data.message) || i18n.saveError, true);
                    });
                });
            }, 'baza-helper-menus__delete'));
        }
        $more.on('click', function () {
            var open = $list.prop('hidden');
            $list.prop('hidden', !open);
            $more.attr('aria-expanded', String(open));
        });
        $(document).off('mousedown.bazaHelperMore keydown.bazaHelperMore').on('mousedown.bazaHelperMore', function (event) {
            if (!$list.prop('hidden') && !$(event.target).closest($actions).length) closeMore();
        }).on('keydown.bazaHelperMore', function (event) {
            if (event.key === 'Escape' && !$list.prop('hidden')) { closeMore(); $more.trigger('focus'); }
        });
        $actions.append($more, $list);
        var $toggle = $('<button type="button" class="bbc-button bbc-button-secondary baza-helper-menus__place-toggle" aria-expanded="false"></button>')
            .text(t('menuWhere', 'Where to show it'))
            .on('click', function () {
                var $panel = $bar.find('.baza-helper-place');
                var open = $panel.prop('hidden');
                $panel.prop('hidden', !open);
                $(this).attr('aria-expanded', String(open));
            });
        // The panel is a popover: it closes on a click anywhere else, on Escape and with its own cross.
        function closePlace() {
            $bar.find('.baza-helper-place').prop('hidden', true);
            $toggle.attr('aria-expanded', 'false');
        }
        $bar.data('closePlace', closePlace);
        $(document).off('mousedown.bazaHelperPlace keydown.bazaHelperPlace').on('mousedown.bazaHelperPlace', function (event) {
            if ($bar.find('.baza-helper-place').prop('hidden')) return;
            if ($(event.target).closest('.baza-helper-place, .baza-helper-menus__place-toggle, .bbc-confirm, .baza-helper-confirm').length) return;
            closePlace();
        }).on('keydown.bazaHelperPlace', function (event) {
            if (event.key === 'Escape' && !$bar.find('.baza-helper-place').prop('hidden')) { closePlace(); $toggle.trigger('focus'); }
        });
        $row.append($select, $actions, $form, $toggle);

        var $import = buildImport();
        // A menu that is still empty on a site that already has one made with WordPress: offer it at once.
        $import.prop('hidden', items.length > 0 || !(overview.wpMenus || []).length);
        return $bar.append($row, $import, buildPlacement().prop('hidden', true));
    }

    /** Takes a menu made with WordPress (Appearance > Menus) into the studio as a new menu. */
    function buildImport() {
        var $panel = $('<div class="baza-helper-import" hidden></div>');
        var list = overview.wpMenus || [];
        if (!list.length) return $panel;
        var $select = $('<select class="baza-helper-import__select"></select>').attr('aria-label', t('importSelect', 'WordPress menu'));
        list.forEach(function (menu) {
            var label = menu.name + ' (' + menu.count + ')' + (menu.places && menu.places.length ? ' | ' + menu.places.join(', ') : '');
            $('<option></option>').val(menu.id).text(label).appendTo($select);
        });
        var $assign = $('<input type="checkbox" checked>');
        var $go = $('<button type="button" class="bbc-button bbc-button-primary"></button>').text(t('importGo', 'Import'));
        var $no = $('<button type="button" class="bbc-button bbc-button-secondary"></button>').text(t('menuCancel', 'Cancel')).on('click', function () { $panel.prop('hidden', true); });
        $go.on('click', function () {
            $go.prop('disabled', true);
            afterSaved(function () {
                manage({ do: 'import', wp_menu: $select.val(), assign: $assign.prop('checked') ? 1 : 0 }).done(function (response) {
                    if (!response || !response.success) { say((response && response.data && response.data.message) || i18n.saveError, true); $go.prop('disabled', false); return; }
                    openMenu(response.data.menu, response.data);
                    say(t('importDone', 'The menu was imported. The WordPress menu itself is unchanged.'));
                }).fail(function () { say(i18n.saveError, true); $go.prop('disabled', false); });
            });
        });
        return $panel.append(
            $('<strong></strong>').text(t('importTitle', 'This site already has a menu made with WordPress')),
            $('<span></span>').text(t('importHint', 'Take it into the studio to add icons, mega panels and languages. The WordPress menu stays as it is.')),
            $('<div class="baza-helper-import__row"></div>').append($select, $('<label></label>').append($assign, $('<span></span>').text(t('importAssign', 'Show it in the same places'))), $go, $no)
        );
    }

    function buildPlacement() {
        var $panel = $('<div class="baza-helper-place"></div>');
        var shortcode = current === 'main' ? '[baza_helper_menu]' : '[baza_helper_menu id="' + current + '"]';
        var phpCode = "<?php baza_helper_menu( array( 'menu' => '" + current + "' ) ); ?>";
        function snippet(title, hint, code) {
            var $copy = $('<button type="button" class="baza-helper-codebox-copy"></button>').attr({ title: t('copy', 'Copy'), 'aria-label': t('copy', 'Copy') }).html((window.BazaHelperIcons || {}).copy || '').on('click', function () { copyText(code, $copy); });
            return $('<div class="baza-helper-place__snippet"></div>').append(
                $('<strong></strong>').text(title),
                $('<span></span>').text(hint),
                $('<div class="baza-helper-place__code baza-helper-codebox"></div>').append($('<code></code>').text(code), $copy)
            );
        }

        // 1. Places the active theme already has: one click and the theme prints this menu there.
        var $places = $('<div class="baza-helper-place__group"></div>');
        $places.append($('<h4></h4>').text(t('placeThemeTitle', 'Places in your theme')));
        if (overview.locations.length) {
            $places.append($('<p></p>').text(t('placeThemeHint', 'Pick a place and the theme prints this menu there instead of its own.')));
            var $list = $('<ul class="baza-helper-place__locations"></ul>');
            overview.locations.forEach(function (location) {
                var assigned = overview.assigned[location.slug] || '';
                var $item = $('<li></li>');
                var $check = $('<input type="checkbox">').prop('checked', assigned === current);
                var $label = $('<label></label>').append($check, $('<span></span>').text(location.label));
                var $note = $('<small></small>');
                if (assigned && assigned !== current) $note.text(t('placeTaken', 'Now: ') + menuName(assigned));
                $check.on('change', function () {
                    var map = $.extend({}, overview.assigned);
                    if (this.checked) map[location.slug] = current; else delete map[location.slug];
                    $check.prop('disabled', true);
                    manage({ do: 'locations', menu: current, locations: JSON.stringify(map) }).done(function (response) {
                        if (response && response.success) {
                            overview = $.extend({}, overview, { menus: response.data.menus, locations: response.data.locations, assigned: response.data.assigned, wpMenus: response.data.wpMenus || overview.wpMenus });
                            $panel.replaceWith(buildPlacement().prop('hidden', false));
                            say(t('placeSaved', 'Saved.'));
                        } else { say((response && response.data && response.data.message) || i18n.saveError, true); $check.prop('disabled', false); }
                    }).fail(function () { say(i18n.saveError, true); $check.prop('disabled', false); });
                });
                $list.append($item.append($label, $note));
            });
            $places.append($list);
        } else {
            $places.append($('<p></p>').text(overview.isBlock
                ? t('placeBlockTheme', 'This is a block theme: open Appearance > Editor, add the “Baza menu” block to the header or any page and choose this menu.')
                : t('placeNoLocations', 'This theme has no menu places. Use the shortcode or the code below.')));
        }
        var $manual = $('<div class="baza-helper-place__group"></div>').append(
            $('<h4></h4>').text(t('placeAnywhere', 'Anywhere else')),
            snippet(t('placeShortcode', 'Shortcode'), t('placeShortcodeHint', 'In a page, a text widget or a builder’s shortcode block.'), shortcode),
            snippet(t('placeTemplate', 'Theme template'), t('placeTemplateHint', 'In header.php or any template file.'), phpCode),
            overview.isBlock ? $('<p class="baza-helper-place__note"></p>').text(t('placeBlockNote', 'Block themes: add the “Baza menu” block in Appearance > Editor.')) : $()
        );
        var $close = $('<button type="button" class="baza-helper-place__close"></button>').attr('aria-label', t('placeClose', 'Close')).html(setIcon('close')).on('click', function () {
            $panel.prop('hidden', true);
            $('.baza-helper-menus__place-toggle').attr('aria-expanded', 'false').trigger('focus');
        });
        return $panel.append($close, $places, $manual);
    }

    function render() {
        $mount.empty();
        nodeEls = {};
        firstDraw = true;

        var $toolbar = $('<div class="baza-helper-menu-toolbar"></div>');
        $toolbar.append($('<div><h2></h2><p></p></div>').find('h2').text(i18n.editorTitle).end().find('p').text(i18n.editorHint).end());
        var $history = $('<div class="baza-helper-history" role="group"></div>').append(
            $('<button type="button" class="baza-helper-undo"></button>').attr({ 'aria-label': i18n.undo, title: i18n.undo + ' (' + MOD + 'Z)' }).html(setIcon('undo')).on('click', undo),
            $('<button type="button" class="baza-helper-redo"></button>').attr({ 'aria-label': i18n.redo, title: i18n.redo + ' (' + MOD + 'Shift+Z)' }).html(setIcon('redo')).on('click', redo)
        );
        var $tpl = $('<button type="button" class="bbc-button bbc-button-secondary baza-helper-templates"></button>').text(i18n.templates).on('click', function () { openTemplates($(this)); });
        $toolbar.append($('<span class="baza-helper-menu-save-status" role="status" aria-live="polite"></span>'), $tpl, $history);
        $toolbar.append(button(i18n.saveMenu, save, 'bbc-button bbc-button-primary baza-helper-menu-save'));

        // Canvas.
        var $workspace = $('<div class="baza-helper-menu-workspace"></div>');
        var $canvasCard = $('<section class="baza-helper-studio"></section>').attr('aria-label', i18n.structure);
        var $bar = $('<div class="baza-helper-studio-bar"></div>');
        var $search = $('<input type="search" class="baza-helper-menu-search">').attr({ placeholder: i18n.search, 'aria-label': i18n.search }).val(query);
        $search.on('input', function () { query = this.value; draw(); });
        var $zoom = $('<div class="baza-helper-zoom" role="group"></div>');
        $zoom.append(
            $('<button type="button"></button>').html(CANVAS_ICONS.minus).attr('aria-label', i18n.zoomOut || 'Zoom out').on('click', function () { setZoom(zoom - 0.1); }),
            $('<button type="button" class="baza-helper-zoom-level">100%</button>').attr('aria-label', i18n.zoomReset || 'Reset zoom').on('click', function () { setZoom(1); }),
            $('<button type="button"></button>').html(CANVAS_ICONS.plus).attr('aria-label', i18n.zoomIn || 'Zoom in').on('click', function () { setZoom(zoom + 0.1); })
        );
        // Full screen: the canvas takes the whole window; Esc or the same button brings it back.
        var $full = $('<button type="button" class="baza-helper-fullscreen"></button>').html(CANVAS_ICONS.expand)
            .attr({ 'aria-label': i18n.fullscreen || 'Full screen', 'aria-pressed': 'false', title: i18n.fullscreen || 'Full screen' });
        // A fixed overlay over the whole editor (toolbar, canvas and item settings), not the browser's full-screen mode:
        // that would hide everything appended to <body> (the add menus, the media library, confirm dialogs).
        // The Canvas / List switch sits at the right of the tab heading; in full screen (the heading is covered) it goes back into the toolbar.
        function placeView() {
            var $heading = $mount.closest('.bbc-inner-tab-content').children('.baza-helper-panel-heading');
            if ($mount.hasClass('is-fullscreen') || !$heading.length) { $view.insertBefore($search); return; }
            $heading.append($view);
        }
        function setFullscreen(on) {
            $mount.toggleClass('is-fullscreen', on);
            placeView();
            document.documentElement.classList.toggle('baza-helper-studio-locked', on);
            $full.html(on ? CANVAS_ICONS.compress : CANVAS_ICONS.expand).attr({ 'aria-pressed': String(on), 'aria-label': on ? (i18n.exitFullscreen || 'Exit full screen') : (i18n.fullscreen || 'Full screen'), title: on ? (i18n.exitFullscreen || 'Exit full screen') : (i18n.fullscreen || 'Full screen') });
            requestAnimationFrame(function () { draw(); syncMinimap(); });
        }
        $full.on('click', function () { setFullscreen(!$mount.hasClass('is-fullscreen')); });
        $(document).off('.bazaHelperFullscreen').on('keydown.bazaHelperFullscreen', function (event) {
            if (event.key === 'Escape' && $mount.hasClass('is-fullscreen') && !$(event.target).is('input, textarea, select') && !$('.bbc-confirm-overlay, .media-modal:visible').length) setFullscreen(false);
        });
        function counter(className, iconName, label, tip, onClick) {
            var $c = $('<button type="button" class="baza-helper-counter ' + className + '" hidden></button>').attr({ 'data-baza-helper-tip': tip, 'aria-pressed': 'false' })
                .append($('<span class="baza-helper-counter-icon"></span>').html(setIcon(iconName)), $('<b></b>'), $('<span></span>').text(label));
            return $c.on('click', onClick);
        }
        var $missing = counter('baza-helper-missing', 'translate', i18n.missing, t('missingTip', 'Items that are not translated into every language. Click to show only them, click again to show all.'), function () { onlyMissing = !onlyMissing; draw(); });
        var $issues = counter('baza-helper-issues', 'warning', i18n.issues, t('issuesTip', 'Items with a problem: no address, a page that does not exist, a deleted hall or an empty panel. Click to show only them, click again to show all.'), function () { onlyIssues = !onlyIssues; draw(); });
        var $selection = $('<span class="baza-helper-counter baza-helper-selection" hidden data-baza-helper-tip=""></span>').attr('data-baza-helper-tip', t('selectedTip', 'Items selected with Shift or Ctrl and a click. Press Delete to remove them, or use the cross to clear the selection.'))
            .append($('<b></b>'), $('<span></span>').text(i18n.selected), $('<button type="button" class="baza-helper-counter-clear"></button>').attr('aria-label', i18n.clearSelection).html(setIcon('close')).on('click', clearSelection));
        var $view = $('<div class="baza-helper-view" role="group"></div>').attr('aria-label', t('viewLabel', 'View'));
        [['canvas', t('viewCanvas', 'Canvas')], ['list', t('viewList', 'List')]].forEach(function (pair) {
            $('<button type="button"></button>').data('view', pair[0]).text(pair[1]).on('click', function () { setView(pair[0]); }).appendTo($view);
        });
        $bar.append($('<h3></h3>').text(i18n.structure).append(' <span class="baza-helper-studio-count"></span>'), $selection, $issues, $missing, $view, $search, $zoom, $full);
        $mount.closest('.bbc-inner-tab-content').find('.baza-helper-panel-heading .baza-helper-view').remove();
        placeView();
        var $viewport = $('<div class="baza-helper-viewport" tabindex="-1"></div>');
        var $sizer = $('<div class="baza-helper-sizer"></div>');
        var $stage = $('<div class="baza-helper-stage"><svg class="baza-helper-branches" aria-hidden="true"></svg><div class="baza-helper-nodes" role="tree"></div></div>');
        $sizer.append($stage);
        $viewport.append($sizer);
        // Always present, shown only while the menu has no items (also after the last one is removed).
        $viewport.append($('<p class="baza-helper-menu-empty"></p>').text(HALLS ? i18n.empty : i18n.emptyNoHalls).prop('hidden', items.length > 0));
        var $library = $('<div class="baza-helper-library"></div>');
        var $minimap = $('<div class="baza-helper-minimap is-hidden" role="img"></div>').attr('aria-label', i18n.minimap);
        $canvasCard.append($bar, $library, $viewport, $('<div class="baza-helper-outline"></div>'), $minimap, $('<p class="baza-helper-studio-hint"></p>').text(i18n.studioHint || 'Drag a card onto another to nest it, or to a card’s edge to reorder. Hover a card for + and delete.'));

        var $inspector = $('<section class="baza-helper-menu-inspector"></section>').attr('aria-label', i18n.itemSettings);
        $workspace.append($canvasCard, $inspector);
        // The menu switcher lives in the toolbar row itself (one line); its placement panel opens as a popover under it.
        $toolbar.children().first().after(buildMenusBar());
        $mount.append($toolbar, $workspace);

        $canvasCard.toggleClass('is-list', viewMode === 'list');
        $workspace.toggleClass('is-list', viewMode === 'list');
        $view.find('button').each(function () { var on = $(this).data('view') === viewMode; $(this).toggleClass('is-on', on).attr('aria-pressed', String(on)); });
        bindStage($viewport, $stage);
        $viewport.on('scroll', syncMinimap);
        $minimap.on('pointerdown', function (event) {
            var scale = $minimap.data('scale');
            if (!scale) return;
            var move = function (e) {
                var sx = $minimap.data('sx') || scale, sy = $minimap.data('sy') || scale;
                // The map's content box starts inside its border and padding.
                var svgRect = $minimap.find('svg')[0].getBoundingClientRect();
                var el = $viewport[0];
                el.scrollLeft = (e.clientX - svgRect.left) / sx - el.clientWidth / 2;
                el.scrollTop = (e.clientY - svgRect.top) / sy - el.clientHeight / 2;
            };
            move(event.originalEvent);
            $(document).on('pointermove.bazaHelperMinimap', function (e) { move(e.originalEvent); }).one('pointerup.bazaHelperMinimap', function () { $(document).off('.bazaHelperMinimap'); });
        });
        renderLibrary();
        draw();
        renderEditPanel(activeId);
        renderHistory();
        status(saveState);
    }

    function setZoom(value) {
        zoom = Math.max(0.5, Math.min(1.5, Math.round(value * 10) / 10));
        $mount.find('.baza-helper-zoom-level').text(Math.round(zoom * 100) + '%');
        draw();
    }

    /** The kinds of item that can be added: a hall only exists with the booking calendar. */
    function itemTypes() {
        var types = [['custom', i18n.typeCustom], ['mega', i18n.typeMega]];
        if (HALLS) types.push(['hall', i18n.typeHall]);
        return types;
    }

    // ── Library: pages, halls and blanks to drag onto the canvas ─────────────

    function defaultLangCode() {
        return cfg.defaultLang || (orderedLanguages()[0] || {}).code || 'default';
    }

    /** The language key a card's visible label is stored under (what itemLabel() shows). */
    function labelKey(item) {
        var labels = item.labels || {};
        var langs = orderedLanguages();
        for (var i = 0; i < langs.length; i++) { if (labels[langs[i].code]) return langs[i].code; }
        for (var key in labels) { if (labels[key]) return key; }
        return defaultLangCode();
    }

    function sourceList() {
        var needle = libraryQuery.toLocaleLowerCase().trim();
        var list = [];
        if ('pages' === libraryTab) {
            (cfg.pages || []).forEach(function (page) {
                list.push({ type: 'custom', url: page.url, label: page.title, sub: page.url.replace(/^https?:\/\/[^/]+/, '') || '/' });
            });
        } else if ('halls' === libraryTab) {
            (cfg.halls || []).forEach(function (hall) {
                list.push({ type: 'hall', hall_id: hall.id, label: hall.title, sub: typeLabel('hall') });
            });
        } else {
            itemTypes().forEach(function (pair) {
                list.push({ type: pair[0], label: pair[1], blank: true, sub: '' });
            });
        }
        return list.filter(function (entry) { return !needle || (entry.label + ' ' + entry.sub).toLocaleLowerCase().indexOf(needle) !== -1; });
    }

    function renderLibrary() {
        var $lib = $mount.find('.baza-helper-library');
        if (!$lib.length) return;
        var hadFocus = $lib.find('.baza-helper-library-search').is(':focus');
        $lib.empty();
        var $tabs = $('<div class="baza-helper-library-tabs" role="tablist"></div>');
        [['pages', i18n.libPages], ['halls', i18n.libHalls], ['new', i18n.libNew]].filter(function (pair) { return HALLS || pair[0] !== 'halls'; }).forEach(function (pair) {
            $tabs.append($('<button type="button" role="tab"></button>').text(pair[1]).attr('aria-selected', libraryTab === pair[0]).toggleClass('is-active', libraryTab === pair[0]).on('click', function () {
                libraryTab = pair[0];
                renderLibrary();
            }));
        });
        var $search = $('<input type="search" class="baza-helper-library-search">').attr({ placeholder: HALLS ? i18n.libSearch : i18n.libSearchPages, 'aria-label': HALLS ? i18n.libSearch : i18n.libSearchPages }).val(libraryQuery);
        $search.on('input', function () { libraryQuery = this.value; renderLibraryChips(); });
        $search.on('keydown', function (event) {
            if (event.key === 'Enter') {
                var first = sourceList()[0];
                if (first) {
                    event.preventDefault();
                    var item = itemFromSource(first);
                    item.parent = activeId && findItem(activeId) ? activeId : '';
                    item.order = childrenOf(item.parent).length;
                    items.push(item);
                    collapsed[item.parent] = false;
                    activeId = item.id;
                    draw(); renderEditPanel(item.id); scheduleSave();
                    if (nodeEls[item.id] && nodeEls[item.id][0].scrollIntoView) nodeEls[item.id][0].scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
                }
            } else if (event.key === 'Escape') { this.blur(); }
        });
        $lib.append($tabs, $search, $('<div class="baza-helper-library-chips"></div>'));
        renderLibraryChips();
        if (hadFocus) $search.trigger('focus');
    }

    function renderLibraryChips() {
        var $chips = $mount.find('.baza-helper-library-chips').empty();
        var list = sourceList();
        list.forEach(function (entry) {
            var $chip = $('<button type="button" class="baza-helper-chip"></button>').attr('data-type', entry.type);
            $chip.append($('<span class="baza-helper-chip-icon"></span>').html(TYPE_ICONS[entry.type] || TYPE_ICONS.custom), $('<span class="baza-helper-chip-text"></span>').append($('<b></b>').text(entry.label), entry.sub ? $('<i></i>').text(entry.sub) : null));
            $chip.on('pointerdown', function (event) {
                if (event.button !== 0) return;
                drag = { source: entry, startX: event.clientX, startY: event.clientY, active: false, $viewport: $mount.find('.baza-helper-viewport'), $stage: $mount.find('.baza-helper-stage') };
            });
            // Keyboard and touch-free path: Enter or click adds it under the selected card.
            $chip.on('click', function () {
                var item = itemFromSource(entry);
                item.parent = activeId && findItem(activeId) ? activeId : '';
                item.order = childrenOf(item.parent).length;
                items.push(item);
                collapsed[item.parent] = false;
                activeId = item.id;
                draw(); renderEditPanel(item.id); scheduleSave();
            });
            $chips.append($chip);
        });
        if (!list.length) $chips.append($('<p class="baza-helper-library-empty"></p>').text(i18n.libEmpty));
    }

    function itemFromSource(entry) {
        var item = { id: uid(), parent: '', order: 0, type: entry.type, url: entry.url || '', hall_id: entry.hall_id || 0, labels: {}, blocks: [] };
        item.labels[defaultLangCode()] = entry.blank ? i18n.newItem : entry.label;
        return item;
    }

    // ── Things worth a second look: empty links, vanished halls, empty panels ──

    function issuesFor(item) {
        var out = [];
        if ('custom' === item.type) {
            var url = (item.url || '').trim();
            if (!url || '#' === url) {
                if (!childrenOf(item.id).length) out.push(i18n.issueNoLink);
            } else {
                var home = (cfg.home || '').replace(/\/$/, '');
                var path = null;
                if (url.charAt(0) === '/') path = url;
                else if (home && url.indexOf(home) === 0) path = url.slice(home.length) || '/';
                if (null !== path && '/' !== path.split(/[?#]/)[0]) {
                    var clean = path.split(/[?#]/)[0].replace(/\/$/, '');
                    var known = (cfg.pages || []).some(function (page) {
                        var pagePath = page.url.replace(/^https?:\/\/[^/]+/, '').split(/[?#]/)[0].replace(/\/$/, '');
                        return pagePath === clean;
                    });
                    if (!known && (cfg.pages || []).length) out.push(i18n.issueUnknown);
                }
            }
        } else if ('hall' === item.type) {
            if (!(cfg.halls || []).some(function (hall) { return hall.id === item.hall_id; })) out.push(i18n.issueHall);
        } else if ('mega' === item.type) {
            if (!(item.blocks || []).length && !childrenOf(item.id).length) out.push(i18n.issueEmpty);
        }
        return out;
    }

    function issueCount() {
        return items.filter(function (item) { return issuesFor(item).length; }).length;
    }

    // ── Selection: shift/ctrl-click several cards, then move or remove them together ──

    function selectedIds() {
        return Object.keys(selected).filter(function (id) { return selected[id] && findItem(id); });
    }

    /** The cards a gesture on `id` acts on: the whole selection when `id` is part of it. */
    function groupFor(id) {
        var ids = selectedIds();
        if (ids.length < 2 || !selected[id]) return [id];
        return ids.filter(function (candidate) {
            var up = findItem(candidate).parent;
            while (up) { if (selected[up]) return false; up = (findItem(up) || {}).parent; }
            return true;
        });
    }

    function clearSelection() {
        selected = {};
        draw();
    }

    function removeSelected() {
        var ids = selectedIds();
        if (!ids.length) return;
        confirmDialog(i18n.confirmDeleteMany).then(function (ok) {
            if (!ok) return;
            var gone = {};
            ids.forEach(function (id) { gone[id] = true; descendantIds(id).forEach(function (d) { gone[d] = true; }); });
            items = items.filter(function (item) { return !gone[item.id]; });
            if (activeId && gone[activeId]) activeId = null;
            selected = {};
            normalizeOrders();
            draw(); renderEditPanel(activeId); scheduleSave();
        });
    }

    // ── Templates: start from a sensible menu ────────────────────────────────

    function tplItem(parent, type, label, extra) {
        var item = $.extend({ id: uid(), parent: parent, order: 0, type: type, url: '', hall_id: 0, labels: {}, blocks: [] }, extra || {});
        item.labels[defaultLangCode()] = label;
        return item;
    }

    function pageUrl(match) {
        var hit = (cfg.pages || []).filter(function (page) { return page.title.toLocaleLowerCase().indexOf(match) !== -1; })[0];
        return hit ? hit.url : '';
    }

    function templateItems(name) {
        var out = [];
        var halls = (cfg.halls || []).map(function (hall) { return hall.id; });
        var home = cfg.home || '/';
        if ('classic' === name) {
            out.push(tplItem('', 'custom', i18n.tplHome, { url: home }));
            var mega = HALLS ? tplItem('', 'mega', i18n.tplHalls, { blocks: [{ type: 'hall_grid', hall_ids: halls, columns: 3 }] }) : tplItem('', 'mega', i18n.tplMore, { blocks: [{ type: 'links', links: [], columns: 3 }] });
            out.push(mega);
            out.push(tplItem('', 'custom', i18n.tplAbout, { url: pageUrl('about') }));
            out.push(tplItem('', 'custom', i18n.tplContacts, { url: pageUrl('contact') }));
        } else if ('booking' === name) {
            out.push(tplItem('', 'mega', i18n.tplHalls, { blocks: [{ type: 'hall_grid', hall_ids: halls, columns: 3 }] }));
            out.push(tplItem('', 'custom', i18n.tplPrices, { url: pageUrl('price') }));
            out.push(tplItem('', 'custom', i18n.tplGallery, { url: pageUrl('gallery') }));
            var help = tplItem('', 'custom', i18n.tplHelp, { url: '#' });
            out.push(help);
            out.push(tplItem(help.id, 'custom', i18n.tplFaq, { url: pageUrl('faq') }));
            out.push(tplItem(help.id, 'custom', i18n.tplContacts, { url: pageUrl('contact') }));
        } else {
            out.push(tplItem('', 'custom', i18n.tplHome, { url: home }));
            out.push(tplItem('', 'custom', i18n.tplBook, { url: home }));
            out.push(tplItem('', 'custom', i18n.tplContacts, { url: pageUrl('contact') }));
        }
        return out;
    }

    function applyTemplate(name) {
        var fresh = templateItems(name);
        var base = childrenOf('').length;
        var order = {};
        fresh.forEach(function (item) {
            order[item.parent] = order[item.parent] || (item.parent ? 0 : base);
            item.order = order[item.parent]++;
            items.push(item);
        });
        activeId = fresh[0].id;
        draw(); renderEditPanel(activeId); scheduleSave();
    }

    function openTemplates($anchor) {
        closeAddMenu();
        var $menu = $('<div class="baza-helper-add-menu baza-helper-template-menu" role="menu"></div>');
        [['classic', i18n.tplClassic, HALLS ? i18n.tplClassicHint : i18n.tplClassicHintNoHalls], ['booking', i18n.tplBooking, i18n.tplBookingHint], ['minimal', i18n.tplMinimal, i18n.tplMinimalHint]].filter(function (tpl) { return HALLS || tpl[0] !== 'booking'; }).forEach(function (tpl) {
            $menu.append($('<button type="button" role="menuitem"></button>').append($('<span></span>').append($('<b></b>').text(tpl[1]), $('<small></small>').text(tpl[2]))).on('click', function () {
                closeAddMenu();
                applyTemplate(tpl[0]);
            }));
        });
        $('body').append($menu);
        var rect = $anchor[0].getBoundingClientRect();
        $menu.css({ top: rect.bottom + window.scrollY + 6, left: Math.max(8, rect.right + window.scrollX - 260) });
        $menu.find('button').first().trigger('focus');
        $(document).on('mousedown.bazaHelperAddMenu keydown.bazaHelperAddMenu', function (event) {
            if (event.type === 'keydown' && event.key !== 'Escape') return;
            if (event.type === 'mousedown' && $(event.target).closest('.baza-helper-add-menu').length) return;
            closeAddMenu();
        });
    }

    // ── Minimap: the whole tree at a glance, click to jump ───────────────────

    function drawMinimap(layout, width, height) {
        var $map = $mount.find('.baza-helper-minimap');
        var $viewport = $mount.find('.baza-helper-viewport');
        if (!$map.length || !$viewport.length) return;
        var vw = $viewport[0].clientWidth, vh = $viewport[0].clientHeight;
        var cw = width * zoom, ch = height * zoom;
        var fits = cw <= vw + 4 && ch <= vh + 4;
        $map.toggleClass('is-hidden', fits);
        if (fits) return;
        var scale = Math.min(150 / cw, 96 / ch);
        var w = Math.max(40, cw * scale), h = Math.max(24, ch * scale);
        // One scale per axis, from the real map size, so a very flat or tall tree is not drawn out of proportion.
        var sx = w / cw, sy = h / ch;
        var svg = '';
        Object.keys(layout.pos).forEach(function (id) {
            if (!nodeEls[id] || nodeEls[id].hasClass('is-hidden')) return;
            var p = layout.pos[id];
            svg += '<rect class="' + (id === activeId ? 'is-active' : '') + '" x="' + (nodeX(p.d) * zoom * sx) + '" y="' + (nodeY(p.y) * zoom * sy) + '" width="' + (NODE_W * zoom * sx) + '" height="' + Math.max(2, NODE_H * zoom * sy) + '" rx="1.5"/>';
        });
        $map.css({ width: w, height: h }).data({ sx: sx, sy: sy, scale: scale, cw: cw, ch: ch }).html('<svg width="' + w + '" height="' + h + '">' + svg + '</svg><span class="baza-helper-minimap-view"></span>');
        syncMinimap();
    }

    function syncMinimap() {
        var $map = $mount.find('.baza-helper-minimap');
        var $viewport = $mount.find('.baza-helper-viewport');
        var scale = $map.data('scale');
        if (!$map.length || !scale || $map.hasClass('is-hidden')) return;
        var el = $viewport[0];
        // The frame never reaches past the map: the visible part of the canvas is at most the canvas itself.
        var cw = $map.data('cw') || el.scrollWidth, ch = $map.data('ch') || el.scrollHeight;
        var seenW = Math.min(el.clientWidth, cw), seenH = Math.min(el.clientHeight, ch);
        var left = Math.max(0, Math.min(el.scrollLeft, cw - seenW)), top = Math.max(0, Math.min(el.scrollTop, ch - seenH));
        var sx = $map.data('sx') || scale, sy = $map.data('sy') || scale;
        $map.find('.baza-helper-minimap-view').css({ left: left * sx, top: top * sy, width: seenW * sx, height: seenH * sy });
    }

    // ── Translations: which cards still lack a label in some language ────────

    function missingLanguages(item) {
        var langs = cfg.languages || [];
        if (langs.length < 2) return [];
        return langs.filter(function (lang) { return !(item.labels || {})[lang.code]; }).map(function (lang) { return lang.code; });
    }

    function missingCount() {
        return items.filter(function (item) { return missingLanguages(item).length; }).length;
    }

    // ── Inline rename ────────────────────────────────────────────────────────

    function renameInline(id) {
        var item = findItem(id);
        var $n = nodeEls[id];
        if (!item || !$n || $n.hasClass('is-renaming')) return;
        var code = labelKey(item);
        var $input = $('<input type="text" class="baza-helper-node-rename">').attr('aria-label', i18n.rename).val((item.labels || {})[code] || '');
        $n.addClass('is-renaming').append($input);
        $input.trigger('focus').trigger('select');
        var done = false;
        function finish(commit) {
            if (done) return;
            done = true;
            if (commit) { item.labels = item.labels || {}; item.labels[code] = $input.val(); }
            $input.remove();
            $n.removeClass('is-renaming').trigger('focus');
            if (commit) { draw(); renderEditPanel(activeId); scheduleSave(); }
        }
        $input.on('keydown', function (event) {
            event.stopPropagation();
            if (event.key === 'Enter') { event.preventDefault(); finish(true); }
            else if (event.key === 'Escape') { event.preventDefault(); finish(false); }
        }).on('blur', function () { finish(true); }).on('pointerdown click dblclick', function (event) { event.stopPropagation(); });
    }

    // ── Interaction ──────────────────────────────────────────────────────────

    function closeAddMenu() { $('.baza-helper-add-menu').remove(); $(document).off('.bazaHelperAddMenu'); }

    function openAddMenu($anchor, parentId) {
        closeAddMenu();
        var $menu = $('<div class="baza-helper-add-menu" role="menu"></div>');
        itemTypes().forEach(function (pair) {
            $menu.append($('<button type="button" role="menuitem"></button>').html(TYPE_ICONS[pair[0]]).append($('<span></span>').text(pair[1])).on('click', function () {
                closeAddMenu();
                addItem(parentId, pair[0]);
            }));
        });
        $('body').append($menu);
        var rect = $anchor[0].getBoundingClientRect();
        $menu.css({ top: rect.bottom + window.scrollY + 6, left: Math.max(8, rect.left + window.scrollX - 60) });
        $menu.find('button').first().trigger('focus');
        $(document).on('mousedown.bazaHelperAddMenu keydown.bazaHelperAddMenu', function (event) {
            if (event.type === 'keydown' && event.key !== 'Escape') return;
            if (event.type === 'mousedown' && $(event.target).closest('.baza-helper-add-menu').length) return;
            closeAddMenu();
        });
    }

    function bindStage($viewport, $stage) {
        // Buttons on a card.
        $stage.on('click', '.baza-helper-node-add', function (event) {
            event.stopPropagation();
            openAddMenu($(this), $(this).closest('.baza-helper-node').attr('data-id'));
        });
        $stage.on('click', '.baza-helper-node-delete', function (event) {
            event.stopPropagation();
            removeItem($(this).closest('.baza-helper-node').attr('data-id'));
        });
        $stage.on('click', '.baza-helper-node-fold', function (event) {
            event.stopPropagation();
            var id = $(this).closest('.baza-helper-node').attr('data-id');
            collapsed[id] = !collapsed[id];
            draw();
        });
        $stage.on('click', '.baza-helper-node', function (event) {
            var id = $(this).attr('data-id');
            if (id && (event.shiftKey || event.ctrlKey || event.metaKey)) {
                if (activeId && !selected[activeId] && !selectedIds().length) selected[activeId] = true;
                selected[id] = !selected[id];
                draw();
                return;
            }
            if (selectedIds().length) selected = {};
            if (id) openEdit(id); else { activeId = null; draw(); renderEditPanel(null); }
        });

        $stage.on('dblclick', '.baza-helper-node', function (event) {
            var id = $(this).attr('data-id');
            if (id && !$(event.target).closest('button, input').length) renameInline(id);
        });

        // Keyboard: arrows walk the tree, Enter edits, Delete removes, + adds a child.
        $stage.on('keydown', '.baza-helper-node', function (event) {
            var id = $(this).attr('data-id');
            var item = findItem(id);
            var key = event.key;
            var go = function (target) { if (target) { event.preventDefault(); openEdit(target.id); nodeEls[target.id].trigger('focus'); } };
            if (!item) return;
            var siblings = childrenOf(item.parent);
            var at = siblings.indexOf(item);
            if (event.altKey && (key === 'ArrowLeft' || key === 'ArrowRight')) {
                event.preventDefault();
                if (key === 'ArrowLeft') outdentItem(item); else indentItem(item);
                return;
            }
            if (key === 'ArrowDown') {
                if (event.altKey) { event.preventDefault(); shift(item, 1); return; }
                go(siblings[at + 1]);
            } else if (key === 'ArrowUp') {
                if (event.altKey) { event.preventDefault(); shift(item, -1); return; }
                go(siblings[at - 1]);
            } else if (key === 'ArrowLeft') {
                if (childrenOf(id).length && !collapsed[id]) { event.preventDefault(); collapsed[id] = true; draw(); } else go(findItem(item.parent));
            } else if (key === 'ArrowRight') {
                if (collapsed[id]) { event.preventDefault(); collapsed[id] = false; draw(); } else go(childrenOf(id)[0]);
            } else if (key === 'F2') {
                event.preventDefault(); renameInline(id);
            } else if (key === 'Delete') {
                event.preventDefault();
                if (selectedIds().length > 1 && selected[id]) removeSelected(); else removeItem(id);
            } else if (key === '+' || key === '=') {
                event.preventDefault(); addItem(id, 'custom');
            } else if (key === 'Enter') {
                event.preventDefault(); $mount.find('.baza-helper-menu-lang-panels input:visible').first().trigger('focus');
            }
        });

        // Pointer: drag a card to re-order / nest; drag the empty canvas to pan.
        $stage.on('pointerdown', '.baza-helper-node', function (event) {
            if (event.button !== 0 || $(event.target).closest('button, input').length) return;
            var id = $(this).attr('data-id');
            if (!id) return;
            drag = { id: id, group: groupFor(id), startX: event.clientX, startY: event.clientY, active: false, $viewport: $viewport, $stage: $stage };
            this.setPointerCapture && this.setPointerCapture(event.pointerId);
        });
        $viewport.on('pointerdown', function (event) {
            if (event.button !== 0 || $(event.target).closest('.baza-helper-node').length) return;
            var el = $viewport[0];
            drag = { pan: true, x: event.clientX, y: event.clientY, left: el.scrollLeft, top: el.scrollTop };
            $viewport.addClass('is-panning');
        });
        $(document).off('.bazaHelperStudio').on('pointermove.bazaHelperStudio', onPointerMove).on('pointerup.bazaHelperStudio pointercancel.bazaHelperStudio', onPointerUp);
        $(document).on('keydown.bazaHelperStudio', function (event) {
            if (!$mount.is(':visible')) return;
            var typing = $(event.target).is('input, textarea, select, [contenteditable]');
            if ((event.ctrlKey || event.metaKey) && !event.altKey && (event.key === 's' || event.key === 'S')) { event.preventDefault(); save(); return; }
            if ((event.ctrlKey || event.metaKey) && !event.altKey && (event.key === 'z' || event.key === 'Z') && !typing) {
                event.preventDefault();
                if (event.shiftKey) redo(); else undo();
            } else if ((event.ctrlKey || event.metaKey) && (event.key === 'y' || event.key === 'Y') && !typing) {
                event.preventDefault(); redo();
            } else if (event.key === '/' && !typing && !event.ctrlKey && !event.metaKey) {
                event.preventDefault();
                $mount.find('.baza-helper-library-search').trigger('focus');
            }
        });
        $viewport.on('wheel', function (event) {
            if (!(event.ctrlKey || event.metaKey)) return;
            event.preventDefault();
            setZoom(zoom + (event.originalEvent.deltaY < 0 ? 0.1 : -0.1));
        });
    }

    function stagePoint(event) {
        var rect = drag.$stage[0].getBoundingClientRect();
        return { x: (event.clientX - rect.left) / zoom, y: (event.clientY - rect.top) / zoom };
    }

    /** Which card is under the pointer, and which part of it (before / inside / after)? */
    function dropTarget(point) {
        var banned = {};
        (drag.group || [drag.id]).forEach(function (gid) {
            banned[gid] = true;
            descendantIds(gid).forEach(function (id) { banned[id] = true; });
        });
        var layout = layoutTree();
        var found = null;
        Object.keys(layout.pos).forEach(function (id) {
            if (banned[id] || !nodeEls[id] || nodeEls[id].hasClass('is-hidden')) return;
            var p = layout.pos[id], x = nodeX(p.d), y = nodeY(p.y);
            if (point.x >= x - 6 && point.x <= x + NODE_W + 6 && point.y >= y - ROW_GAP / 2 && point.y <= y + NODE_H + ROW_GAP / 2) {
                var rel = (point.y - y) / NODE_H;
                var zone = id === '' ? 'inside' : (rel < 0.28 ? 'before' : (rel > 0.72 ? 'after' : 'inside'));
                found = { id: id, zone: zone, x: x, y: y };
            }
        });
        return found;
    }

    function onPointerMove(event) {
        if (!drag) return;
        if (drag.pan) {
            var el = drag.$viewport ? drag.$viewport[0] : $mount.find('.baza-helper-viewport')[0];
            el.scrollLeft = drag.left - (event.clientX - drag.x);
            el.scrollTop = drag.top - (event.clientY - drag.y);
            return;
        }
        if (!drag.active) {
            if (Math.abs(event.clientX - drag.startX) + Math.abs(event.clientY - drag.startY) < 6) return;
            drag.active = true;
            if (drag.source) {
                drag.$ghost = $('<div class="baza-helper-node baza-helper-node-ghost"></div>').attr('data-type', drag.source.type)
                    .append($('<span class="baza-helper-node-icon"></span>').html(TYPE_ICONS[drag.source.type] || TYPE_ICONS.custom), $('<span class="baza-helper-node-text"><b></b><i></i></span>')).appendTo('body');
                drag.$ghost.find('b').text(drag.source.label);
                drag.$ghost.find('i').text(drag.source.sub || '');
            } else {
                (drag.group || [drag.id]).forEach(function (gid) { nodeEls[gid] && nodeEls[gid].addClass('is-dragging'); });
                drag.$ghost = nodeEls[drag.id].clone().removeAttr('data-id').addClass('baza-helper-node-ghost').removeClass('is-dragging is-active').css('transform', '').appendTo('body');
            }
            $mount.addClass('is-sorting');
        }
        drag.lastX = event.clientX; drag.lastY = event.clientY;
        drag.$ghost.css({ left: event.clientX + 12, top: event.clientY + 8 });
        var target = dropTarget(stagePoint(event));
        drag.target = target;
        $mount.find('.baza-helper-node').removeClass('is-drop-in');
        $mount.find('.baza-helper-drop-line').remove();
        if (!target) return;
        if (target.zone === 'inside') {
            nodeEls[target.id].addClass('is-drop-in');
        } else {
            var top = target.zone === 'before' ? target.y - ROW_GAP / 2 - 1 : target.y + NODE_H + ROW_GAP / 2 - 1;
            $('<div class="baza-helper-drop-line"></div>').css({ transform: 'translate(' + target.x + 'px,' + top + 'px)', width: NODE_W }).appendTo(drag.$stage.find('.baza-helper-nodes'));
        }
        // Edge auto-scroll while dragging.
        var vp = drag.$viewport[0], r = vp.getBoundingClientRect();
        if (event.clientY < r.top + 40) vp.scrollTop -= 14; else if (event.clientY > r.bottom - 40) vp.scrollTop += 14;
        if (event.clientX < r.left + 40) vp.scrollLeft -= 14; else if (event.clientX > r.right - 40) vp.scrollLeft += 14;
    }

    function onPointerUp() {
        if (!drag) return;
        var state = drag;
        drag = null;
        $mount.find('.baza-helper-viewport').removeClass('is-panning');
        if (state.pan || !state.active) return;
        $mount.removeClass('is-sorting').find('.baza-helper-drop-line').remove();
        $mount.find('.baza-helper-node').removeClass('is-drop-in is-dragging');
        state.$ghost && state.$ghost.remove();
        var target = state.target;
        var moving;
        if (state.source) {
            var vp = state.$viewport[0].getBoundingClientRect();
            var over = state.lastX >= vp.left && state.lastX <= vp.right && state.lastY >= vp.top && state.lastY <= vp.bottom;
            if (!target && !over) return;
            var made = itemFromSource(state.source);
            items.push(made);
            activeId = made.id;
            moving = [made];
        } else {
            if (!target) return;
            moving = (state.group || [state.id]).map(findItem).filter(Boolean);
        }
        if (!moving.length) return;
        var movingIds = moving.map(function (m) { return m.id; });
        var others = function (list) { return list.filter(function (sibling) { return movingIds.indexOf(sibling.id) === -1; }); };
        if (!target) {
            moving.forEach(function (item, at) { item.parent = ''; item.order = others(childrenOf('')).length + at; });
        } else if (target.zone === 'inside') {
            var base = others(childrenOf(target.id)).length;
            moving.forEach(function (item, at) { item.parent = target.id; item.order = base + at; });
            collapsed[target.id] = false;
        } else {
            var ref = findItem(target.id);
            var siblings = others(childrenOf(ref.parent));
            var index = siblings.indexOf(ref) + (target.zone === 'after' ? 1 : 0);
            moving.forEach(function (item) { item.parent = ref.parent; });
            Array.prototype.splice.apply(siblings, [index, 0].concat(moving));
            siblings.forEach(function (sibling, order) { sibling.order = order; });
        }
        normalizeOrders();
        scheduleSave();
        draw();
        renderEditPanel(activeId);
    }

    function normalizeOrders() {
        var groups = {};
        items.forEach(function (item) { (groups[item.parent] = groups[item.parent] || []).push(item); });
        Object.keys(groups).forEach(function (parent) {
            groups[parent].sort(function (a, b) { return a.order - b.order; }).forEach(function (item, order) { item.order = order; });
        });
    }

    function shift(item, direction) {
        var siblings = childrenOf(item.parent);
        var at = siblings.indexOf(item);
        var target = at + direction;
        if (target < 0 || target >= siblings.length) return;
        siblings.splice(at, 1);
        siblings.splice(target, 0, item);
        siblings.forEach(function (sibling, order) { sibling.order = order; });
        scheduleSave();
        draw();
        focusItem(item.id);
    }

    function rootOf(id) {
        var current = findItem(id);
        while (current && current.parent) current = findItem(current.parent);
        return current ? current.id : '';
    }

    function openEdit(id) {
        activeId = id;
        draw();
        renderEditPanel(id);
        if (window.matchMedia('(max-width: 767px)').matches && $mount.find('.baza-helper-menu-inspector')[0]) {
            $mount.find('.baza-helper-menu-inspector')[0].scrollIntoView({ block: 'start', behavior: 'auto' });
        }
    }

    function closeEdit() {
        activeId = null;
        draw();
        renderEditPanel(null);
    }

    function addItem(parentId, type) {
        var item = {
            id: uid(),
            parent: parentId,
            order: childrenOf(parentId).length,
            type: type || 'custom',
            url: '',
            hall_id: 0,
            labels: {},
            blocks: [],
        };
        item.labels[cfg.defaultLang || (orderedLanguages()[0] || {}).code || 'default'] = i18n.newItem;
        collapsed[parentId] = false;
        items.push(item);
        activeId = item.id;
        draw();
        renderEditPanel(item.id);
        scheduleSave();
        $mount.find('.baza-helper-menu-edit-panel .baza-helper-menu-lang-panels input').first().trigger('focus').trigger('select');
        var $n = nodeEls[item.id];
        if ($n && $n[0].scrollIntoView) $n[0].scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
    }

    function removeItem(id) {
        confirmDialog(i18n.confirmDelete || 'Remove this item?').then(function (ok) {
            if (!ok) return;
            var toRemove = [id].concat(descendantIds(id));
            items = items.filter(function (item) { return toRemove.indexOf(item.id) === -1; });
            if (activeId && toRemove.indexOf(activeId) !== -1) activeId = null;
            normalizeOrders();
            draw();
            renderEditPanel(activeId);
            scheduleSave();
        });
    }

    // ── Edit panel ───────────────────────────────────────────────────────────

    // Up to six languages are tabs on the label row. More than that (up to dozens) collapse into one
    // switcher button that opens a small grid, so the row never grows or wraps.
    var LANG_CHIPS_MAX = 6;
    var langPopSeq = 0;

    function languageTabs(labels, onChange, multiline) {
        var $wrap = $('<div class="baza-helper-menu-lang-field"></div>');
        var langs = cfg.languages && cfg.languages.length ? orderedLanguages() : [{ code: 'default', name: i18n.title || 'Text' }];
        var compact = langs.length > LANG_CHIPS_MAX;
        var $tabs = $('<div class="baza-helper-menu-lang-tabs"></div>');
        var $panels = $('<div class="baza-helper-menu-lang-panels"></div>');
        var $current = null, $pop = null, $count = null, $label = null;

        function filledCount() {
            return langs.filter(function (l) { return $.trim(labels[l.code] || '') !== ''; }).length;
        }
        function closePop() {
            if (!$pop) return;
            $pop.prop('hidden', true);
            $current.attr('aria-expanded', 'false');
        }

        if (compact) {
            var popId = 'baza-helper-lang-pop-' + (++langPopSeq);
            $current = $('<button type="button" class="baza-helper-menu-lang-current" aria-haspopup="true" aria-expanded="false"></button>').attr('aria-controls', popId);
            $label = $('<span class="baza-helper-menu-lang-current-code"></span>');
            $count = $('<span class="baza-helper-menu-lang-current-count"></span>');
            $current.append($label, $count, $('<span class="baza-helper-menu-lang-current-chevron" aria-hidden="true"></span>'));
            $pop = $('<div class="baza-helper-menu-lang-pop" hidden></div>').attr('id', popId);
            $tabs.addClass('is-compact').append($current, $pop);
            $current.on('click', function (e) {
                e.stopPropagation();
                var open = $pop.prop('hidden');
                $('.baza-helper-menu-lang-pop').not($pop).prop('hidden', true);
                $pop.prop('hidden', !open);
                $current.attr('aria-expanded', open ? 'true' : 'false');
                if (open) $pop.find('.is-active').trigger('focus');
            });
            $(document).on('click.bazaHelperLangPop' + popId, function (e) {
                if (!$.contains(document.documentElement, $tabs[0])) { $(document).off('.bazaHelperLangPop' + popId); return; }
                if (!$(e.target).closest($tabs).length) closePop();
            });
            $tabs.on('keydown', function (e) {
                if (e.key === 'Escape' && !$pop.prop('hidden')) { e.stopPropagation(); closePop(); $current.trigger('focus'); }
            });
        }

        function refreshCount() {
            if ($count) $count.text(filledCount() + '/' + langs.length);
        }

        langs.forEach(function (lang, index) {
            var $tab = $('<button type="button" class="baza-helper-menu-lang-tab"></button>')
                .text(lang.code.toUpperCase())
                .attr('title', lang.name || lang.code);
            if (index === 0) $tab.addClass('is-active');
            $tab.attr('aria-pressed', index === 0);
            $tab.toggleClass('is-filled', $.trim(labels[lang.code] || '') !== '');

            var $field = multiline
                ? $('<textarea rows="3"></textarea>')
                : $('<input type="text">');
            $field.attr('aria-label', (multiline ? i18n.blockText : i18n.title) + ', ' + (lang.name || lang.code));
            $field.val(labels[lang.code] || '');
            // The label is the language switcher, so the field says what it holds.
            if (compact) $field.attr('placeholder', multiline ? (i18n.blockText || 'Text') : (i18n.title || 'Title'));
            if (index !== 0) $field.hide();

            $field.on('input', function () {
                labels[lang.code] = $field.val();
                $tab.toggleClass('is-filled', $.trim($field.val()) !== '');
                refreshCount();
                onChange();
            });

            $tab.on('click', function () {
                $tabs.find('.baza-helper-menu-lang-tab').removeClass('is-active').attr('aria-pressed', 'false');
                $tab.addClass('is-active').attr('aria-pressed', 'true');
                $panels.find('input, textarea').hide();
                $field.show();
                if (compact) { $label.text(lang.name || lang.code.toUpperCase()); closePop(); $current.trigger('focus'); }
            });

            (compact ? $pop : $tabs).append($tab);
            $panels.append($field);
        });
        if (compact) { $label.text(langs[0].name || langs[0].code.toUpperCase()); refreshCount(); }

        return $wrap.append($tabs).append($panels);
    }

    // ── Checks for the icon, class and attribute fields ──────────────────────
    // Each returns an empty string when the value is fine, else the reason. The server checks again;
    // these only keep a wrong value from being saved and say why.
    var SVG_TAGS = ['svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'defs', 'lineargradient', 'radialgradient', 'stop', 'clippath'];
    var SVG_ATTRS = ['id', 'viewbox', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'width', 'height', 'd', 'points', 'transform', 'gradienttransform', 'gradientunits', 'clippathunits', 'fill', 'stroke', 'color', 'fill-rule', 'clip-rule', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'opacity', 'fill-opacity', 'stroke-opacity', 'offset', 'stop-color', 'stop-opacity', 'clip-path', 'preserveaspectratio'];

    function fmt(text) {
        var args = Array.prototype.slice.call(arguments, 1), i = 0;
        return String(text || '').replace(/%(?:(\d+)\$)?s/g, function (match, n) { return n ? args[Number(n) - 1] : args[i++]; });
    }
    function checkClasses(value) {
        var tokens = $.trim(value).split(/\s+/).filter(Boolean);
        if (tokens.length > 10) return i18n.errClassCount;
        for (var i = 0; i < tokens.length; i++) {
            if (tokens[i].length > 60 || !/^-?[_a-zA-Z][_a-zA-Z0-9-]*$/.test(tokens[i])) return fmt(i18n.errClass, tokens[i]);
        }
        return '';
    }
    function checkId(value, item) {
        value = $.trim(value);
        if (!value) return '';
        if (!/^[A-Za-z][A-Za-z0-9_-]{0,63}$/.test(value)) return i18n.errId;
        var clash = items.some(function (other) { return other.id !== item.id && (other.html_id || '') === value; });
        if (clash) return i18n.errIdUsed;
        if (document.getElementById(value) && !$mount[0].contains(document.getElementById(value))) return i18n.errIdPage;
        return '';
    }
    function checkShort(value) { return value.length > 120 ? fmt(i18n.errLength, 120) : ''; }
    function checkSvg(source) {
        source = $.trim(source);
        if (!source) return '';
        if (source.length > 65536) return i18n.errSvgSize;
        var doc = new DOMParser().parseFromString(source, 'image/svg+xml');
        if (doc.getElementsByTagName('parsererror').length) return i18n.errSvgInvalid;
        var root = doc.documentElement;
        if (!root || root.localName !== 'svg') return i18n.errSvgRoot;
        if (!root.hasAttribute('viewBox') && !(root.hasAttribute('width') && root.hasAttribute('height'))) return i18n.errSvgBox;
        var all = [root].concat(Array.prototype.slice.call(root.getElementsByTagName('*')));
        for (var i = 0; i < all.length; i++) {
            var node = all[i], tag = node.localName.toLowerCase();
            if (tag === 'title' || tag === 'desc' || tag === 'metadata') continue;
            if (SVG_TAGS.indexOf(tag) === -1) return fmt(i18n.errSvgTag, tag);
            for (var j = 0; j < node.attributes.length; j++) {
                var attr = node.attributes[j], name = attr.name.toLowerCase();
                if (attr.namespaceURI === 'http://www.w3.org/2000/xmlns/' || name === 'xmlns' || name.indexOf('xmlns:') === 0 || name === 'version' || name === 'xml:space') continue;
                if (name === 'style') {
                    var rules = attr.value.split(';');
                    for (var k = 0; k < rules.length; k++) {
                        var prop = rules[k].split(':')[0].trim().toLowerCase();
                        if (prop && SVG_ATTRS.indexOf(prop) === -1) return fmt(i18n.errSvgAttr, 'style: ' + prop);
                    }
                    continue;
                }
                if (SVG_ATTRS.indexOf(name) === -1) return fmt(i18n.errSvgAttr, attr.name);
            }
        }
        return '';
    }
    /** @return {{error:string, value:Object}} Parsed data-* / aria-* lines, or why a line is refused. */
    function checkAttrs(text) {
        var out = {}, lines = text.split(/\r?\n/).filter(function (l) { return $.trim(l) !== ''; });
        if (lines.length > 12) return { error: i18n.errAttrCount, value: null };
        for (var i = 0; i < lines.length; i++) {
            var at = lines[i].indexOf('=');
            var name = (at < 0 ? lines[i] : lines[i].slice(0, at)).trim().toLowerCase();
            var val = at < 0 ? '' : lines[i].slice(at + 1).trim();
            if (!/^(data|aria)-[a-z0-9_-]{1,40}$/.test(name)) return { error: fmt(i18n.errAttrName, i + 1, name), value: null };
            if (val.length > 200) return { error: fmt(i18n.errAttrValue, i + 1), value: null };
            out[name] = val;
        }
        return { error: '', value: out };
    }
    /** Show or clear a field's error; the control is marked invalid for assistive technology. */
    function showError($field, $control, message) {
        $field.toggleClass('has-error', !!message);
        $control.attr('aria-invalid', message ? 'true' : null);
        var $msg = $field.find('> .baza-helper-menu-field-error');
        if (!message) { $msg.remove(); return; }
        if (!$msg.length) $msg = $('<p class="baza-helper-menu-field-error" role="alert"></p>').appendTo($field);
        $msg.text(i18n.notSaved + ' ' + message);
    }

    var TOOL_ICONS = fromSet({ add: 'plus', copy: 'copy', up: 'chevron-up', down: 'chevron-down', trash: 'trash' });
    var appearanceOpen = false;
    var REL_TOKENS = ['nofollow', 'noopener', 'noreferrer', 'sponsored', 'ugc', 'external'];

    function svgPreviewUrl(svg) {
        // An <img> needs the namespace; pasted icons often leave it out. (An image never runs script.)
        svg = String(svg || '');
        if (svg && !/xmlns=/.test(svg)) svg = svg.replace(/<svg\b/i, '<svg xmlns="http://www.w3.org/2000/svg"');
        return 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
    }

    /** Icon, classes and attributes of the link: everything the markup of an item can carry. */
    function renderAppearance(item) {
        var $acc = BazaHelperAccordion.create({ title: i18n.appearance, open: appearanceOpen, className: 'baza-helper-menu-appearance is-compact' });
        $acc.on('baza:accordion', function (event, open) { appearanceOpen = open; });
        var $body = $acc.find('.baza-helper-acc-body');

        function field(label, $control, wide) {
            var $f = $('<div class="baza-helper-menu-field"></div>').toggleClass('is-wide', !!wide);
            return $f.append($('<label class="baza-helper-menu-edit-label"></label>').text(label), $control);
        }
        function text(key, label, placeholder, check) {
            var $in = $('<input type="text" class="baza-helper-field">').val(item[key] || '').attr('placeholder', placeholder || '');
            var $f = field(label, $in);
            $in.on('input', function () {
                var message = check ? check($in.val()) : '';
                showError($f, $in, message);
                if (!message) { item[key] = $.trim($in.val()); scheduleSave(); }
            });
            return $f;
        }

        // Icon: none, pasted SVG or an image from the library.
        var type = item.icon_type || '';
        var $seg = $('<div class="baza-helper-menu-seg" role="group"></div>').attr('aria-label', i18n.iconLabel);
        [['', i18n.iconNone], ['svg', 'SVG'], ['image', i18n.iconImage]].forEach(function (pair) {
            $('<button type="button" class="baza-helper-menu-seg-btn"></button>').text(pair[1]).attr('aria-pressed', type === pair[0]).toggleClass('is-active', type === pair[0])
                .on('click', function () { item.icon_type = pair[0]; scheduleSave(); renderEditPanel(item.id); }).appendTo($seg);
        });
        var $icon = $('<div class="baza-helper-menu-icon-field"></div>').append(field(i18n.iconLabel, $seg, true));
        if ('svg' === type) {
            var $preview = $('<img class="baza-helper-menu-icon-preview" alt="">').attr('src', svgPreviewUrl(item.icon_svg));
            var $ta = $('<textarea rows="4" class="baza-helper-menu-code" spellcheck="false" placeholder="<svg viewBox=&quot;0 0 24 24&quot;>…</svg>"></textarea>').val(item.icon_svg || '');
            var $svgBox = $('<div class="baza-helper-menu-icon-svg"></div>');
            $ta.on('input', function () {
                var message = checkSvg($ta.val());
                showError($svgBox, $ta, message);
                $preview.toggleClass('is-invalid', !!message);
                if (!message) { item.icon_svg = $.trim($ta.val()); $preview.attr('src', svgPreviewUrl($ta.val())); scheduleSave(); }
            });
            $svgBox.append($('<div class="baza-helper-menu-icon-row"></div>').append($ta, $preview), $('<p class="description"></p>').text(i18n.iconSvgHint));
            $icon.append($svgBox);
            // A value that was saved before the checks existed is checked once when the panel opens.
            if (item.icon_svg) { var existing = checkSvg(item.icon_svg); if (existing) showError($svgBox, $ta, existing); }
        }
        if ('image' === type) {
            var $thumb = $('<img class="baza-helper-menu-icon-preview" alt="">').prop('hidden', !item.icon_id);
            if (item.icon_id && window.wp && wp.media && wp.media.attachment) {
                var model = wp.media.attachment(item.icon_id);
                var showThumb = function () { var sizes = model.get('sizes') || {}; $thumb.attr('src', (sizes.thumbnail || {}).url || model.get('url')).prop('hidden', false); };
                if (model.get('url')) showThumb(); else model.fetch().done(showThumb);
            }
            var $pick = button(i18n.chooseImage || 'Choose image', function () {
                if (!window.wp || !wp.media) { say(t('mediaMissing', 'The media library is not available on this screen.'), true); return; }
                var frame = wp.media({ multiple: false, library: { type: 'image' } });
                frame.on('select', function () { item.icon_id = frame.state().get('selection').first().id; scheduleSave(); renderEditPanel(item.id); });
                frame.open();
            });
            var $clear = button(i18n.removeImage, function () { item.icon_id = 0; scheduleSave(); renderEditPanel(item.id); }).prop('hidden', !item.icon_id);
            $icon.append($('<div class="baza-helper-menu-icon-row"></div>').append($thumb, $pick, $clear));
        }
        $body.append($icon);
        if (type) {
            var $pos = $('<select></select>');
            [['before', i18n.posBefore], ['after', i18n.posAfter], ['only', i18n.posOnly]].forEach(function (pair) { $pos.append($('<option></option>').val(pair[0]).text(pair[1])); });
            $pos.val(item.icon_pos || 'before').on('change', function () { item.icon_pos = $pos.val(); scheduleSave(); });
            $body.append(field(i18n.iconPosition, $pos, true));
        }

        // Classes, id and attributes: open editing of the markup.
        var $grid = $('<div class="baza-helper-menu-attr-grid"></div>');
        $grid.append(
            text('class_item', i18n.classItem, 'my-class another-class', checkClasses),
            text('class_link', i18n.classLink, 'btn btn-primary', checkClasses),
            text('html_id', i18n.htmlId, 'menu-events', function (v) { return checkId(v, item); }),
            text('title_attr', i18n.titleAttr, '', checkShort),
            text('aria_label', i18n.ariaLabel, '', checkShort)
        );
        $body.append($grid);

        if ('mega' !== item.type) {
            var rel = item.rel || [];
            var $rel = $('<div class="baza-helper-menu-rel"></div>');
            REL_TOKENS.forEach(function (token) {
                var $c = $('<input type="checkbox">').prop('checked', rel.indexOf(token) !== -1).on('change', function () {
                    var now = REL_TOKENS.filter(function (t) { return $rel.find('input[data-rel="' + t + '"]').is(':checked'); });
                    item.rel = now; scheduleSave();
                }).attr('data-rel', token);
                $rel.append($('<label></label>').append($c, document.createTextNode(' ' + token)));
            });
            var $blank = $('<input type="checkbox">').prop('checked', !!item.target_blank).on('change', function () { item.target_blank = $blank.is(':checked'); scheduleSave(); });
            $body.append(field(i18n.relLabel, $rel, true), $('<label class="baza-helper-menu-inline-check"></label>').append($blank, document.createTextNode(' ' + i18n.targetBlank)));
        }

        var lines = Object.keys(item.attrs || {}).map(function (k) { return k + '=' + item.attrs[k]; }).join('\n');
        var $attrs = $('<textarea rows="3" class="baza-helper-menu-code" spellcheck="false" placeholder="data-track=menu"></textarea>').val(lines);
        var $attrsField = field(i18n.customAttrs, $attrs, true);
        $attrs.on('input', function () {
            var result = checkAttrs($attrs.val());
            showError($attrsField, $attrs, result.error);
            if (!result.error) { item.attrs = result.value; scheduleSave(); }
        });
        $body.append($attrsField, $('<p class="description"></p>').text(i18n.customAttrsHint));
        return $acc;
    }

    function renderEditPanel(id) {
        var item = findItem(id);
        $mount.find('.baza-helper-menu-edit-panel').remove();
        if (!item) { $mount.find('.baza-helper-menu-inspector').empty().append($('<p class="baza-helper-menu-empty"></p>').text(i18n.selectItem)); return; }

        var $panel = $('<div class="baza-helper-menu-edit-panel"></div>');
        var $close = $('<button type="button" class="bbc-action baza-helper-menu-edit-close"></button>').append(icon('close')).on('click', closeEdit);
        $close.attr('aria-label', i18n.close);
        var $heading = $('<div class="baza-helper-menu-edit-panel-heading"></div>').append($('<h3 class="baza-helper-menu-selected-title"></h3>').text(itemLabel(item)), $('<p class="baza-helper-menu-selected-type"></p>').text(typeLabel(item.type)));
        var $header = $('<div class="baza-helper-menu-edit-panel-header"></div>');
        var $tools = $('<div class="baza-helper-menu-item-tools" role="toolbar"></div>').attr('aria-label', i18n.itemSettings);
        function tool(name, label, handler, disabled) {
            return $('<button type="button" class="baza-helper-menu-tool"></button>').attr({ 'aria-label': label, title: label }).html(TOOL_ICONS[name]).prop('disabled', !!disabled).on('click', handler);
        }
        $tools.append(tool('add', i18n.addChild, function () { addItem(item.id); }));
        $tools.append(tool('copy', i18n.duplicate, function () {
            var copy = $.extend(true, {}, item); copy.id = uid(); copy.order = childrenOf(item.parent).length;
            items.push(copy); activeId = copy.id; scheduleSave(); render();
        }));
        [-1, 1].forEach(function (direction) {
            var siblings = childrenOf(item.parent); var at = siblings.indexOf(item);
            $tools.append(tool(direction < 0 ? 'up' : 'down', direction < 0 ? i18n.moveUp : i18n.moveDown, function () {
                var moved = siblings.splice(at, 1)[0]; siblings.splice(at + direction, 0, moved);
                siblings.forEach(function (sibling, order) { sibling.order = order; }); scheduleSave(); render();
            }, at + direction < 0 || at + direction >= siblings.length));
        });
        $tools.append(tool('trash', i18n.remove, function () { removeItem(item.id); }).addClass('is-danger'));
        $tools.append($close);
        $header.append($heading, $tools);
        $panel.append($header);
        var $parent = $('<select id="baza-helper-menu-parent"></select>').append($('<option></option>').val('').text(i18n.topLevel));
        var excluded = [item.id].concat(descendantIds(item.id));
        items.filter(function (candidate) { return excluded.indexOf(candidate.id) === -1; }).forEach(function (candidate) {
            $parent.append($('<option></option>').val(candidate.id).text(itemLabel(candidate)));
        });
        $parent.val(item.parent).on('change', function () { item.parent = this.value; item.order = childrenOf(item.parent).length; scheduleSave(); render(); });


        $panel.append($('<label class="baza-helper-menu-edit-label"></label>').text(i18n.title || 'Title'));
        $panel.append(languageTabs(item.labels, function () {
            draw();
            $panel.find('.baza-helper-menu-selected-title').text(itemLabel(item));
            scheduleSave();
        }, false));

        var $typeField = $('<select class="baza-helper-menu-edit-type"></select>');
        [['custom', i18n.typeCustom], ['hall', i18n.typeHall], ['mega', i18n.typeMega]].filter(function (pair) { return HALLS || pair[0] !== 'hall' || item.type === 'hall'; }).forEach(function (pair) {
            $typeField.append($('<option></option>').val(pair[0]).text(pair[1] || pair[0]));
        });
        $typeField.val(item.type);
        $typeField.on('change', function () {
            item.type = $typeField.val();
            scheduleSave();
            render();
        });
        $panel.append($('<label class="baza-helper-menu-edit-label"></label>').text(i18n.type || 'Type')).append($typeField);

        // A mega panel's content comes first, right under the type: it is the point of that item type.
        if ('mega' === item.type) {
            var $content = $('<section class="baza-helper-menu-panel-content"></section>').attr('aria-label', t('panelContent', 'Panel content'));
            $content.append(
                $('<div class="baza-helper-menu-panel-content__head"></div>').append(
                    $('<h4></h4>').text(t('panelContent', 'Panel content')),
                    $('<span class="baza-helper-menu-panel-content__count"></span>').text((item.blocks || []).length + ' ' + (i18n.blocksShort || 'blocks'))
                ),
                $('<p class="baza-helper-menu-panel-content__hint"></p>').text(t('panelContentHint', 'What opens under this item: text, an image, a list of links or a grid of halls. Add blocks and put them in order.')),
                renderBlockList(item)
            );
            $panel.append($content);
        }

        if ('custom' === item.type) {
            var $url = $('<input type="text" class="baza-helper-field">').val(item.url || '');
            $url.on('input', function () { item.url = $url.val(); scheduleSave(); });
            $panel.append($('<label class="baza-helper-menu-edit-label"></label>').text(i18n.url || 'URL')).append($url);
        }

        if ('hall' === item.type) {
            var $hall = $('<select></select>');
            $hall.append($('<option></option>').val(0).text('-'));
            (cfg.halls || []).forEach(function (hall) {
                $hall.append($('<option></option>').val(hall.id).text(hall.title));
            });
            $hall.val(item.hall_id || 0);
            $hall.on('change', function () { item.hall_id = parseInt($hall.val(), 10) || 0; scheduleSave(); });
            $panel.append($('<label class="baza-helper-menu-edit-label"></label>').text(i18n.typeHall || 'Hall')).append($hall);
        }

        $panel.append($('<label class="baza-helper-menu-edit-label" for="baza-helper-menu-parent"></label>').text(i18n.parent), $parent);

        if ('mega' === item.type) {
            var $colors = $('<div class="baza-helper-menu-panel-colors"></div>');
            [['panel_bg', i18n.panelBg], ['panel_text', i18n.panelText]].forEach(function (pair) {
                var $field = $('<input type="text" class="color-picker">').attr('aria-label', pair[1]).val(item[pair[0]] || '');
                $field.on('input change', function () { item[pair[0]] = this.value; scheduleSave(); });
                var $color = $('<div class="baza-helper-field-input"></div>').append($('<label></label>').text(pair[1]), $field,
                    button(i18n.inheritColor, function () { $field.val('').trigger('input'); $field.trigger('change'); }));
                $colors.append($color);
            });
            $panel.append($colors);
        }

        $mount.find('.baza-helper-menu-inspector').empty().append($panel);
        // Related controls are a single field, rather than an uninterrupted label/input stream.
        $panel.children('label.baza-helper-menu-edit-label').each(function () {
            var $label = $(this), $control = $label.next();
            if (!$control.is('input, select, .baza-helper-menu-lang-field')) return;
            var $field = $('<div class="baza-helper-menu-field"></div>');

            $label.before($field); $field.append($label, $control);
        });
        $panel.append(renderAppearance(item));
        $panel.find('input, textarea, select').each(function () {
            if (!this.id) this.id = 'baza-helper-menu-field-' + (++fieldSequence);
            var $previous = $(this).prev('label');
            if ($previous.length) $previous.attr('for', this.id);
        });
        if (window.BazaHelperInitColors) BazaHelperInitColors($panel);
    }

    // ── Mega panel blocks ────────────────────────────────────────────────────

    function moveBlock(item, index, delta) {
        var target = index + delta;
        if (target < 0 || target >= item.blocks.length) return;
        var moved = item.blocks.splice(index, 1)[0];
        item.blocks.splice(target, 0, moved);
        scheduleSave();
        renderEditPanel(item.id);
    }

    function addBlock(item, type) {
        var block = { type: type };
        if ('links' === type) { block.links = []; block.columns = 1; }
        if ('hall_grid' === type) { block.hall_ids = []; block.columns = 3; }
        if ('text' === type) block.labels = {};
        if ('image' === type) { block.url = ''; block.link = ''; }
        item.blocks.push(block);
        scheduleSave();
        renderEditPanel(item.id);
    }

    function removeBlock(item, index) {
        item.blocks.splice(index, 1);
        scheduleSave();
        renderEditPanel(item.id);
    }

    // How many columns a block lays its entries out in: 1 is a list, more is a grid.
    function columnsControl(block) {
        var $wrap = $('<div class="baza-helper-menu-columns" role="group"></div>').attr('aria-label', i18n.columns || 'Columns');
        $wrap.append($('<span class="baza-helper-menu-columns-label"></span>').text(i18n.columns || 'Columns'));
        [1, 2, 3, 4].forEach(function (n) {
            var $b = $('<button type="button" class="baza-helper-menu-columns-option"></button>').text(n).attr('aria-pressed', (block.columns || 1) === n ? 'true' : 'false');
            $b.on('click', function () {
                block.columns = n;
                $wrap.find('button').each(function () { this.setAttribute('aria-pressed', String(Number(this.textContent) === n)); });
                scheduleSave();
            });
            $wrap.append($b);
        });
        return $wrap;
    }

    function renderBlockList(item) {
        var $wrap = $('<div class="baza-helper-menu-blocks"></div>');

        item.blocks.forEach(function (block, index) {
            var blockTitle = i18n['block' + block.type.charAt(0).toUpperCase() + block.type.slice(1).replace(/_([a-z])/g, function (m, c) { return c.toUpperCase(); })] || block.type;

            var $up = $('<button type="button" class="bbc-action"></button>').append(icon('chevron', 'theme-icon-rotate-180')).prop('disabled', index === 0).on('click', function () { moveBlock(item, index, -1); });
            var $down = $('<button type="button" class="bbc-action"></button>').append(icon('chevron')).prop('disabled', index === item.blocks.length - 1).on('click', function () { moveBlock(item, index, 1); });
            var $remove = $('<button type="button" class="bbc-action bbc-action-danger"></button>').append(icon('trash')).on('click', function () { removeBlock(item, index); });
            $up.attr('aria-label', i18n.moveUp); $down.attr('aria-label', i18n.moveDown); $remove.attr('aria-label', i18n.remove);

            var $acc = BazaHelperAccordion.create({ title: blockTitle, open: blockExpansion.get(block) !== false, className: 'baza-helper-menu-block is-compact', actions: $up.add($down).add($remove) });
            $acc.on('baza:accordion', function (event, open) { blockExpansion.set(block, open); });
            var $block = $acc.find('> .baza-helper-acc-panel > .baza-helper-acc-inner > .baza-helper-acc-body');

            if ('text' === block.type) {
                $block.append(languageTabs(block.labels, function () { scheduleSave(); }, true));
            }

            if ('image' === block.type) {
                // A picture with its buttons, then the fields one under the other in the same label-above-field form as the rest of this panel.
                function pickImage() {
                    if (!window.wp || !wp.media) { say(t('mediaMissing', 'The media library is not available on this screen.'), true); return; }
                    var frame = wp.media({ multiple: false, library: { type: 'image' } });
                    frame.on('select', function () {
                        var attachment = frame.state().get('selection').first().toJSON();
                        block.url = attachment.url;
                        scheduleSave();
                        renderEditPanel(item.id);
                    });
                    frame.open();
                }
                var $media = $('<div class="baza-helper-menu-image-pick"></div>');
                if (block.url) $media.append($('<img class="baza-helper-menu-block-image-preview" alt="">').attr('src', block.url));
                var $mediaActions = $('<div class="baza-helper-menu-image-actions"></div>').append(
                    $('<button type="button" class="bbc-button bbc-button-secondary"></button>').text(block.url ? (i18n.changeImage || i18n.chooseImage || 'Choose image') : (i18n.chooseImage || 'Choose image')).on('click', pickImage)
                );
                if (block.url) {
                    $mediaActions.append($('<button type="button" class="bbc-button bbc-button-secondary"></button>').text(i18n.removeImage || 'Remove').on('click', function () {
                        block.url = '';
                        scheduleSave();
                        renderEditPanel(item.id);
                    }));
                }
                $media.append($mediaActions);
                $block.append($media);

                var $fields = $('<div class="baza-helper-menu-block-fields"></div>');
                [['link', i18n.imageLinkUrl || i18n.url || 'URL', 'https://'], ['alt', i18n.imageAlt, ''], ['link_label', i18n.imageLinkLabel, '']].forEach(function (field) {
                    var $input = $('<input type="text">').attr('placeholder', field[2]).val(block[field[0]] || '');
                    $input.on('input', function () { block[field[0]] = $input.val(); scheduleSave(); });
                    $fields.append($('<div class="baza-helper-menu-field"></div>').append($('<label class="baza-helper-menu-edit-label"></label>').text(field[1]), $input));
                });
                $block.append($fields);
            }

            if ('hall_grid' === block.type) {
                $block.append(columnsControl(block));
                var $list = $('<div class="baza-helper-menu-hall-picker"></div>');
                (cfg.halls || []).forEach(function (hall) {
                    var checked = block.hall_ids.indexOf(hall.id) !== -1;
                    var $cb = $('<label class="baza-helper-menu-hall-option"></label>');
                    var $input = $('<input type="checkbox" class="baza-helper-toggle">').prop('checked', checked).val(hall.id);
                    $input.on('change', function () {
                        var id = hall.id;
                        var at = block.hall_ids.indexOf(id);
                        if ($input.is(':checked') && at === -1) block.hall_ids.push(id);
                        if (!$input.is(':checked') && at !== -1) block.hall_ids.splice(at, 1);
                        scheduleSave();
                    });
                    $cb.append($input).append($('<span></span>').text(hall.title));
                    $list.append($cb);
                });
                $block.append($list);
            }

            if ('links' === block.type) {
                $block.append(columnsControl(block));
                var $links = $('<div class="baza-helper-menu-links"></div>');
                block.links.forEach(function (link, linkIndex) {
                    var $row = $('<div class="baza-helper-menu-link-row"></div>');
                    var $url = $('<input type="text" placeholder="' + (i18n.url || 'URL') + '">').val(link.url || '');
                    $url.on('input', function () { link.url = $url.val(); scheduleSave(); });
                    var $remove = $('<button type="button" class="bbc-action bbc-action-danger"></button>').append(icon('trash')).on('click', function () {
                        block.links.splice(linkIndex, 1);
                        scheduleSave();
                        renderEditPanel(item.id);
                    });
                    $url.attr('aria-label', i18n.url); $remove.attr('aria-label', i18n.remove);
                    $row.append($('<div class="baza-helper-menu-link-title"></div>').append(languageTabs(link.labels || (link.labels = {}), function () { scheduleSave(); }, false)), $('<div class="baza-helper-menu-link-url"></div>').append($url), $remove);
                    $links.append($row);
                });
                var $addLink = $('<button type="button" class="bbc-button bbc-button-secondary"></button>').text(i18n.addLink || 'Add link');
                $addLink.on('click', function () {
                    block.links.push({ url: '', labels: {} });
                    scheduleSave();
                    renderEditPanel(item.id);
                });
                $block.append($links).append($addLink);
            }

            $wrap.append($acc);
        });

        var $addBlock = $('<div class="baza-helper-menu-add-block"></div>');
        [['text', i18n.blockText], ['image', i18n.blockImage], ['links', i18n.blockLinks], ['hall_grid', i18n.blockHallGrid]].filter(function (pair) { return HALLS || pair[0] !== 'hall_grid'; }).forEach(function (pair) {
            var $btn = $('<button type="button" class="bbc-button bbc-button-secondary"></button>').text(pair[1] || pair[0]).prepend(icon('plus'));
            $btn.on('click', function () { addBlock(item, pair[0]); });
            $addBlock.append($btn);
        });
        $wrap.append($addBlock);

        return $wrap;
    }

    render();
})(jQuery);
