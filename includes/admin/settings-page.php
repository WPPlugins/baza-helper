<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ── Menu ──────────────────────────────────────────────────────────────────────

/**
 * The theme's own mark, as a plain file - exactly how the calendar plugin gives add_menu_page()
 * its own icon (assets/images/baza-developers-icon.svg, the same path). A base64 data: URI here
 * used to render this icon oversized next to that one: WordPress gives the two a different CSS
 * treatment (a `data:image/svg+xml;base64,` URL is detected as an invertible mask icon and sized
 * accordingly; a plain file is just a background image at its own, already-correct proportions).
 */
function baza_helper_settings_menu_icon(): string {
	return BAZA_HELPER_URL . 'assets/images/menu-icon.svg';
}

add_action(
	'admin_menu',
	static function (): void {
		if ( ! \BazaHelper\Access::can() ) {
			return;
		}
		add_menu_page(
			__( 'Baza Helper', 'baza-helper' ),
			__( 'Baza Helper', 'baza-helper' ),
			'manage_options',
			'baza-helper',
			'baza_helper_settings_render_page',
			baza_helper_settings_menu_icon(),
			58.5 // Directly under the calendar plugin's own top-level item (58.4), in the same group.
		);
	}
);


// ── Assets ────────────────────────────────────────────────────────────────────

// The plugin's admin.css puts almost everything it draws - inner tabs, form fields, buttons -
// inside a `.baza-helper-body { ... }` wrapper (matching the class its own pages get
// from baza_helper_add_admin_body_classes()), not at the stylesheet's top level. This page borrows the
// plugin's own admin.css, but has never been in that allowlist, so none of the styling nested
// under that class ever applied here: the header and outer card looked right, everything a
/**
 * The colour scheme the visitor left the admin page in: "dark", "light" or '' (never chosen here).
 *
 * The choice lives in the browser; the script also writes the palette it resolved into a cookie, so the server can print the page already
 * dark (the wrapper's data-scheme and the body class) and a reload does not flash white before the script runs.
 */
function baza_helper_admin_scheme(): string {
	$scheme = isset( $_COOKIE['baza_helper_scheme'] ) ? sanitize_key( wp_unslash( $_COOKIE['baza_helper_scheme'] ) ) : '';

	return in_array( $scheme, array( 'dark', 'light' ), true ) ? $scheme : '';
}

/** The attribute for a page wrapper: its palette, when it is known. */
function baza_helper_admin_scheme_attr(): string {
	$scheme = baza_helper_admin_scheme();

	return '' === $scheme ? '' : ' data-scheme="' . esc_attr( $scheme ) . '"';
}

// level deeper did not.
add_filter(
	'admin_body_class',
	static function ( string $classes ): string {
		if ( 'baza-helper' === sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation state.
			// The plugin's own two, borrowed for its styling (see above), and one of this page's
			// own - for the handful of rules (see admin.scss) that are this page's alone rather
			// than shared with the plugin's own screens.
			$classes .= ' baza-helper-body baza-helper-admin-page baza-helper-settings-page';
			$classes .= 'dark' === baza_helper_admin_scheme() ? ' bbc-theme-dark' : '';
		}
		return $classes;
	}
);

add_action(
	'admin_enqueue_scripts',
	static function ( string $hook ): void {
		if ( 'toplevel_page_baza-helper' !== $hook ) {
			return;
		}

		// The stylesheet, the core script, the colour picker, the media library and the settings script (includes/assets.php).
		\BazaHelper\Assets::script( 'settings' );

		// Shell behaviour: colour scheme, settings search, unsaved-changes guard.
		wp_localize_script(
			\BazaHelper\Assets::ADMIN,
			'bazaHelperShell',
			array(
				'search'    => __( 'Search settings…', 'baza-helper' ),
				'noResults' => __( 'Nothing matches your search.', 'baza-helper' ),
				'scheme'    => array(
					'auto'  => __( 'Appearance: automatic', 'baza-helper' ),
					'light' => __( 'Appearance: light', 'baza-helper' ),
					'dark'  => __( 'Appearance: dark', 'baza-helper' ),
				),
				'leave'     => __( 'You have unsaved changes.', 'baza-helper' ),
				'saving'    => __( 'Saving', 'baza-helper' ),
				'copy'      => __( 'Copy', 'baza-helper' ),
				'copied'    => __( 'Copied to the clipboard.', 'baza-helper' ),
			)
		);

		// The Save button's own AJAX submission - see wp_ajax_baza_helper_save_settings below.
		\BazaHelper\Assets::data(
			'settings',
			'bazaHelperSettingsSave',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'baza_helper_settings_save' ),
				'saving'    => __( 'Saving…', 'baza-helper' ),
				'saved'     => __( 'Settings saved.', 'baza-helper' ),
				'saveError' => __( 'Failed to save settings.', 'baza-helper' ),
			)
		);

		// The menu studio edits the plugin's own menu tree (options baza_helper_menu_items_*), so it needs no particular theme.
		if ( \BazaHelper\Modules::enabled( 'menu' ) && \BazaHelper\Assets::script( 'menu' ) ) {
			wp_localize_script(
				'baza-helper-menu',
				'bazaHelperMenu',
				array(
					'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
					'nonce'       => wp_create_nonce( 'baza_helper_menu_save' ),
					'items'       => baza_helper_menu_get(),
					'overview'    => baza_helper_menu_overview(),
					'languages'   => baza_helper_menu_languages(),
					'defaultLang' => baza_helper_menu_default_lang(),
					'halls'       => baza_helper_menu_halls_for_picker(),
					'home'        => home_url( '/' ),
					// Halls are the booking calendar's services; the studio shows nothing about them without it.
					'hasHalls'    => baza_helper_plugin_is_current(),
					'pages'       => array_map(
						static fn( WP_Post $page ): array => array(
							'id'    => (int) $page->ID,
							'title' => '' !== $page->post_title ? $page->post_title : __( '(untitled)', 'baza-helper' ),
							'url'   => (string) get_permalink( $page ),
						),
						get_pages(
							array(
								'post_status' => 'publish',
								'number'      => 200,
								'sort_column' => 'post_title',
							)
						)
					),
					'i18n'        => array(
						'menuSelect'        => __( 'Menu', 'baza-helper' ),
						'menuNew'           => __( 'New menu', 'baza-helper' ),
						'menuImport'        => __( 'Import a WordPress menu', 'baza-helper' ),
						'importTitle'       => __( 'This site already has a menu made with WordPress', 'baza-helper' ),
						'importHint'        => __( 'Take it into the studio to add icons, mega panels and languages. The WordPress menu stays as it is.', 'baza-helper' ),
						'importSelect'      => __( 'WordPress menu', 'baza-helper' ),
						'importAssign'      => __( 'Show it in the same places', 'baza-helper' ),
						'importGo'          => __( 'Import', 'baza-helper' ),
						'importDone'        => __( 'The menu was imported. The WordPress menu itself is unchanged.', 'baza-helper' ),
						'menuMore'          => __( 'Menu actions', 'baza-helper' ),
						'menuRename'        => __( 'Rename', 'baza-helper' ),
						'menuDelete'        => __( 'Delete', 'baza-helper' ),
						'menuName'          => __( 'Menu name', 'baza-helper' ),
						'menuOk'            => __( 'OK', 'baza-helper' ),
						'menuCancel'        => __( 'Cancel', 'baza-helper' ),
						'menuDeleteConfirm' => __( 'Delete this menu and its items? Places that use it go back to the theme’s own menu.', 'baza-helper' ),
						'menuWhere'         => __( 'Where to show it', 'baza-helper' ),
						'copy'              => __( 'Copy', 'baza-helper' ),
						'copied'            => __( 'Copied to the clipboard.', 'baza-helper' ),
						'placeThemeTitle'   => __( 'Places in your theme', 'baza-helper' ),
						'placeThemeHint'    => __( 'Pick a place and the theme prints this menu there instead of its own.', 'baza-helper' ),
						'placeTaken'        => __( 'Now: ', 'baza-helper' ),
						'placeSaved'        => __( 'Saved.', 'baza-helper' ),
						'placeBlockTheme'   => __( 'This is a block theme: open Appearance > Editor, add the “Baza menu” block to the header or any page and choose this menu.', 'baza-helper' ),
						'placeNoLocations'  => __( 'This theme has no menu places. Use the shortcode or the code below.', 'baza-helper' ),
						'placeAnywhere'     => __( 'Anywhere else', 'baza-helper' ),
						'placeShortcode'    => __( 'Shortcode', 'baza-helper' ),
						'placeShortcodeHint' => __( 'In a page, a text widget or a builder’s shortcode block.', 'baza-helper' ),
						'placeTemplate'     => __( 'Theme template', 'baza-helper' ),
						'placeTemplateHint' => __( 'In header.php or any template file.', 'baza-helper' ),
						'placeBlockNote'    => __( 'Block themes: add the “Baza menu” block in Appearance > Editor.', 'baza-helper' ),
						'editorTitle'    => __( 'Menu studio', 'baza-helper' ),
						'editorHint'     => __( 'Build your navigation, then shape the content of each mega panel.', 'baza-helper' ),
						'unsaved'        => __( 'Unsaved changes', 'baza-helper' ),
						'saveMenu'       => __( 'Save menu', 'baza-helper' ),
						'structure'      => __( 'Menu structure', 'baza-helper' ),
						'search'         => __( 'Find a menu item…', 'baza-helper' ),
						'empty'          => __( 'Add your first link, hall or mega panel to get started.', 'baza-helper' ),
						'itemSettings'   => __( 'Item settings', 'baza-helper' ),
						'selectItem'     => __( 'Select an item to edit its details.', 'baza-helper' ),
						'toggleChildren' => __( 'Expand or collapse children', 'baza-helper' ),
						'close'          => __( 'Close item settings', 'baza-helper' ),
						'addChild'       => __( 'Add child', 'baza-helper' ),
						'duplicate'      => __( 'Duplicate', 'baza-helper' ),
						'moveUp'         => __( 'Move up', 'baza-helper' ),
						'moveDown'       => __( 'Move down', 'baza-helper' ),
						'dragHandle'     => __( 'Move this item: hold and drag, or press Space and use the arrow keys', 'baza-helper' ),
						'dragHandleShort' => __( 'Drag to move', 'baza-helper' ),
						'unsavedLeave'   => __( 'You have unsaved changes. Continue without saving them?', 'baza-helper' ),
						'mediaMissing'   => __( 'The media library is not available on this screen.', 'baza-helper' ),
						'missingTip'     => __( 'Items that are not translated into every language. Click to show only them, click again to show all.', 'baza-helper' ),
						'issuesTip'      => __( 'Items with a problem: no address, a page that does not exist, a deleted hall or an empty panel. Click to show only them, click again to show all.', 'baza-helper' ),
						'selectedTip'    => __( 'Items selected with Shift or Ctrl and a click. Press Delete to remove them, or use the cross to clear the selection.', 'baza-helper' ),
						'dropInside'     => __( 'Inside: ', 'baza-helper' ),
						'dropPosition'   => __( 'position', 'baza-helper' ),
						'outlineHint'    => __( 'Drag the handle to move an item to any level, with everything under it. With the keyboard: Space on the handle, arrows to choose the place and the level, Space to drop.', 'baza-helper' ),
						'topLevel'       => __( 'Top level', 'baza-helper' ),
						'parent'         => __( 'Parent item', 'baza-helper' ),
						'panelBg'        => __( 'Panel background', 'baza-helper' ),
						'panelContent'   => __( 'Panel content', 'baza-helper' ),
						'panelContentHint' => __( 'What opens under this item: text, an image, a list of links or a grid of halls. Add blocks and put them in order.', 'baza-helper' ),
						'panelText'      => __( 'Panel text color', 'baza-helper' ),
						'inheritColor'   => __( 'Use theme color', 'baza-helper' ),
						'saving'         => __( 'Saving…', 'baza-helper' ),
						'saved'          => __( 'Menu saved.', 'baza-helper' ),
						'saveError'      => __( 'Failed to save the menu.', 'baza-helper' ),
						'newItem'        => __( 'New item', 'baza-helper' ),
						'untitled'       => __( '(untitled)', 'baza-helper' ),
						'confirmDelete'  => __( 'Remove this menu item and everything under it?', 'baza-helper' ),
						'addItem'        => __( 'Add item', 'baza-helper' ),
						'addBlock'       => __( 'Add block', 'baza-helper' ),
						'typeCustom'     => __( 'Custom link', 'baza-helper' ),
						'typeHall'       => __( 'A hall', 'baza-helper' ),
						'typeMega'       => __( 'Mega panel', 'baza-helper' ),
						'blockText'      => __( 'Text', 'baza-helper' ),
						'blockImage'     => __( 'Image', 'baza-helper' ),
						'blockLinks'     => __( 'Link group', 'baza-helper' ),
						'blockHallGrid'  => __( 'Halls', 'baza-helper' ),
						'columns'        => __( 'Columns', 'baza-helper' ),
						'chooseImage'    => __( 'Choose image', 'baza-helper' ),
						'appearance'     => __( 'Icon, classes and attributes', 'baza-helper' ),
						'iconLabel'      => __( 'Icon', 'baza-helper' ),
						'iconNone'       => __( 'None', 'baza-helper' ),
						'iconImage'      => __( 'Image', 'baza-helper' ),
						'iconSvgHint'    => __( 'Paste the SVG code. It is rebuilt on save: only static shapes are kept.', 'baza-helper' ),
						'iconPosition'   => __( 'Icon position', 'baza-helper' ),
						'posBefore'      => __( 'Before the text', 'baza-helper' ),
						'posAfter'       => __( 'After the text', 'baza-helper' ),
						'posOnly'        => __( 'Icon only (text for screen readers)', 'baza-helper' ),
						'classItem'      => __( 'CSS classes of the item', 'baza-helper' ),
						'classLink'      => __( 'CSS classes of the link', 'baza-helper' ),
						'htmlId'         => __( 'HTML id', 'baza-helper' ),
						'titleAttr'      => __( 'Title (tooltip)', 'baza-helper' ),
						'ariaLabel'      => __( 'ARIA label', 'baza-helper' ),
						'relLabel'       => __( 'Link relation (rel)', 'baza-helper' ),
						'targetBlank'    => __( 'Open in a new tab', 'baza-helper' ),
						'customAttrs'    => __( 'Custom attributes', 'baza-helper' ),
						'customAttrsHint'=> __( 'One per line, as name=value. Only data-* and aria-* names are accepted.', 'baza-helper' ),
						'removeImage'    => __( 'Remove image', 'baza-helper' ),
						'notSaved'       => __( 'Not saved:', 'baza-helper' ),
						/* translators: %s: the class name that is not valid. */
						'errClass'       => __( '"%s" is not a valid class name (letters, digits, hyphen and underscore; it cannot start with a digit).', 'baza-helper' ),
						'errClassCount'  => __( 'Use at most 10 classes.', 'baza-helper' ),
						'errId'          => __( 'An id starts with a letter and uses letters, digits, hyphen and underscore (up to 64).', 'baza-helper' ),
						'errIdUsed'      => __( 'Another menu item already uses this id.', 'baza-helper' ),
						'errIdPage'      => __( 'This id is already used elsewhere on the page.', 'baza-helper' ),
						/* translators: %s: maximum number of characters. */
						'errLength'      => __( 'Too long (at most %s characters).', 'baza-helper' ),
						'errSvgSize'     => __( 'The SVG is too large (at most 64 KB).', 'baza-helper' ),
						'errSvgInvalid'  => __( 'This is not valid SVG code.', 'baza-helper' ),
						'errSvgRoot'     => __( 'The code must start with an <svg> element.', 'baza-helper' ),
						'errSvgBox'      => __( 'Add a viewBox (or width and height) to the <svg> element.', 'baza-helper' ),
						/* translators: %s: SVG element name. */
						'errSvgTag'      => __( 'The element <%s> is not supported (only static shapes: path, rect, circle, ellipse, line, polyline, polygon, g, defs, gradients and clipPath).', 'baza-helper' ),
						/* translators: %s: SVG attribute name. */
						'errSvgAttr'     => __( 'The attribute "%s" is not supported.', 'baza-helper' ),
						'errAttrCount'   => __( 'Use at most 12 attributes.', 'baza-helper' ),
						/* translators: 1: line number, 2: attribute name. */
						'errAttrName'    => __( 'Line %1$s: "%2$s" is not allowed. Use names like data-track or aria-label.', 'baza-helper' ),
						/* translators: %s: line number. */
						'errAttrValue'   => __( 'Line %s: the value is too long (at most 200 characters).', 'baza-helper' ),
						'imageAlt'       => __( 'Alternative text (leave empty for decorative images)', 'baza-helper' ),
						'imageLinkLabel' => __( 'Image link accessible name', 'baza-helper' ),
						'imageLinkUrl'   => __( 'Image link (where the picture leads)', 'baza-helper' ),
						'addLink'        => __( 'Add link', 'baza-helper' ),
						'title'          => __( 'Title', 'baza-helper' ),
						'type'           => __( 'Type', 'baza-helper' ),
						'url'            => __( 'URL', 'baza-helper' ),
						'remove'         => __( 'Remove', 'baza-helper' ),
						'zoomIn' => __( 'Zoom in', 'baza-helper' ),
						'fullscreen' => __( 'Full screen', 'baza-helper' ),
						'exitFullscreen' => __( 'Exit full screen', 'baza-helper' ),
						'zoomOut' => __( 'Zoom out', 'baza-helper' ),
						'zoomReset' => __( 'Reset zoom', 'baza-helper' ),
						'undo' => __( 'Undo', 'baza-helper' ),
						'redo' => __( 'Redo', 'baza-helper' ),
						'libPages' => __( 'Pages', 'baza-helper' ),
						'libHalls' => __( 'Halls', 'baza-helper' ),
						'libNew' => __( 'New', 'baza-helper' ),
						'libSearch' => __( 'Search pages and halls… (press /)', 'baza-helper' ),
						'libSearchPages' => __( 'Search pages… (press /)', 'baza-helper' ),
						'emptyNoHalls' => __( 'Add your first link or mega panel to get started.', 'baza-helper' ),
						'tplClassicHintNoHalls' => __( 'Home, a mega panel, About, Contacts', 'baza-helper' ),
						'tplMore' => __( 'More', 'baza-helper' ),
						'libEmpty' => __( 'Nothing found.', 'baza-helper' ),
						'missing' => __( 'missing translations', 'baza-helper' ),
						'rename' => __( 'Rename', 'baza-helper' ),
						'selected' => __( 'selected', 'baza-helper' ),
						'clearSelection' => __( 'Clear selection', 'baza-helper' ),
						'confirmDeleteMany' => __( 'Remove the selected items and everything under them?', 'baza-helper' ),
						'issues' => __( 'to check', 'baza-helper' ),
						'issueNoLink' => __( 'This link has no address yet.', 'baza-helper' ),
						'issueUnknown' => __( 'No page found for this address.', 'baza-helper' ),
						'issueHall' => __( 'The hall this points to no longer exists.', 'baza-helper' ),
						'issueEmpty' => __( 'This mega panel is empty.', 'baza-helper' ),
						'templates' => __( 'Templates', 'baza-helper' ),
						'tplClassic' => __( 'Classic', 'baza-helper' ),
						'tplClassicHint' => __( 'Home, a mega panel with your halls, About, Contacts', 'baza-helper' ),
						'tplBooking' => __( 'Booking site', 'baza-helper' ),
						'tplBookingHint' => __( 'Halls, Prices, Gallery, a Help group', 'baza-helper' ),
						'tplMinimal' => __( 'Minimal', 'baza-helper' ),
						'tplMinimalHint' => __( 'Home, Book, Contacts', 'baza-helper' ),
						'tplHalls' => __( 'Halls', 'baza-helper' ),
						'tplAbout' => __( 'About', 'baza-helper' ),
						'tplContacts' => __( 'Contacts', 'baza-helper' ),
						'tplHome' => __( 'Home', 'baza-helper' ),
						'tplPrices' => __( 'Prices', 'baza-helper' ),
						'tplGallery' => __( 'Gallery', 'baza-helper' ),
						'tplHelp' => __( 'Help', 'baza-helper' ),
						'tplFaq' => __( 'FAQ', 'baza-helper' ),
						'tplBook' => __( 'Book', 'baza-helper' ),
						'minimap' => __( 'Overview', 'baza-helper' ),
					),
				)
			);
		}
	}
);

// ── Page ──────────────────────────────────────────────────────────────────────

/**
 * The tabs of the settings page, in the order they are shown (tools that are switched off have none), and the nav groups.

 * @return array{0:array<string,array<string,mixed>>,1:array<string,string>}
 */
function baza_helper_settings_tabs(): array {
	$baza_helper_inner_tabs = array(
		'dashboard' => array(
			'group'    => 'overview',
			'title'    => __( 'Dashboard', 'baza-helper' ),
			'heading'  => __( 'Dashboard', 'baza-helper' ),
			'includes' => array( 'tab-dashboard.php' ),
		),
	);

	$baza_helper_inner_tabs['activity'] = array(
		'group'    => 'overview',
		'title'    => __( 'Activity', 'baza-helper' ),
		'heading'  => __( 'What Baza Helper is doing on this site', 'baza-helper' ),
		'includes' => array( 'tab-activity.php' ),
	);

	// The menu studio edits the plugin's own tree; any theme can print it with [baza_helper_menu] or baza_helper_menu().
	if ( \BazaHelper\Modules::enabled( 'menu' ) ) {
		$baza_helper_inner_tabs['menu'] = array(
			'group'    => 'content',
			'title'    => __( 'Menu', 'baza-helper' ),
			'heading'  => __( 'Menu', 'baza-helper' ),
			'includes' => array( 'tab-menu.php' ),
		);
	}

	$baza_helper_inner_tabs['translate']     = array(
		'group'    => 'content',
		'title'    => __( 'Translation', 'baza-helper' ),
		'includes' => array( 'tab-translate.php' ),
	);
	$baza_helper_inner_tabs['image-formats'] = array(
		'group'    => 'performance',
		'title'    => __( 'Images', 'baza-helper' ),
		'heading'  => __( 'Image optimization', 'baza-helper' ),
		'includes' => array( 'tab-image-formats.php' ),
	);
	$baza_helper_inner_tabs['optimization']  = array(
		'group'    => 'performance',
		'title'    => __( 'Cache & Optimization', 'baza-helper' ),
		'heading'  => __( 'Cache & Optimization', 'baza-helper' ),
		'includes' => array( 'tab-optimization.php' ),
	);
	// Google Fonts: for any theme or builder that prints a Google Fonts stylesheet.
	$baza_helper_inner_tabs['fonts'] = array(
		'group'    => 'performance',
		'title'    => __( 'Google Fonts', 'baza-helper' ),
		'heading'  => __( 'Google Fonts', 'baza-helper' ),
		'includes' => array( 'tab-fonts.php' ),
	);
	// Leave out files a page does not need: any theme, plugin or builder.
	$baza_helper_inner_tabs['unload'] = array(
		'group'    => 'performance',
		'title'    => __( 'Scripts and styles', 'baza-helper' ),
		'heading'  => __( 'Scripts and styles', 'baza-helper' ),
		'includes' => array( 'tab-unload.php' ),
	);
	// Only for a site that runs Elementor.
	if ( class_exists( '\BazaHelper\ElementorKit\Settings' ) && \BazaHelper\ElementorKit\Settings::available() ) {
		$baza_helper_inner_tabs['elementor'] = array(
			'group'    => 'performance',
			'title'    => __( 'Elementor', 'baza-helper' ),
			'heading'  => __( 'Elementor', 'baza-helper' ),
			'includes' => array( 'tab-elementor.php' ),
		);
	}
	$baza_helper_inner_tabs['site-identity'] = array(
		'group'    => 'seo',
		'title'    => __( 'Site Icon & Manifest', 'baza-helper' ),
		'includes' => array( 'tab-site-identity.php' ),
	);
	$baza_helper_inner_tabs['seo-technical'] = array(
		'group'    => 'seo',
		'title'    => __( 'Technical SEO', 'baza-helper' ),
		'includes' => array( 'tab-seo-technical.php' ),
	);
	$baza_helper_inner_tabs['breadcrumbs']   = array(
		'group'    => 'seo',
		'title'    => __( 'Breadcrumbs', 'baza-helper' ),
		'includes' => array( 'tab-breadcrumbs.php' ),
	);
	$baza_helper_inner_tabs['seo-import']    = array(
		'group'    => 'seo',
		'title'    => __( 'SEO import', 'baza-helper' ),
		'includes' => array( 'tab-seo-import.php' ),
	);
	$baza_helper_inner_tabs['redirects']     = array(
		'group'    => 'seo',
		'title'    => __( 'Redirects and 404', 'baza-helper' ),
		'includes' => array( 'tab-redirects.php' ),
	);
	$baza_helper_inner_tabs['cta']           = array(
		'group'    => 'content',
		'title'    => __( 'Call to action', 'baza-helper' ),
		'includes' => array( 'tab-cta.php' ),
	);
	$baza_helper_inner_tabs['llms']           = array(
		'group'    => 'seo',
		'title'    => __( 'llms.txt', 'baza-helper' ),
		'includes' => array( 'tab-llms.php' ),
	);
	$baza_helper_inner_tabs['html-sitemap']   = array(
		'group'    => 'seo',
		'title'    => __( 'HTML sitemap', 'baza-helper' ),
		'includes' => array( 'tab-html-sitemap.php' ),
	);
	$baza_helper_inner_tabs['media-sync']     = array(
		'group'    => 'content',
		'title'    => __( 'Image sync', 'baza-helper' ),
		'includes' => array( 'tab-media-sync.php' ),
	);
	$baza_helper_inner_tabs['order']          = array(
		'group'    => 'content',
		'title'    => __( 'Content order', 'baza-helper' ),
		'includes' => array( 'tab-order.php' ),
	);
	$baza_helper_inner_tabs['duplicate']      = array(
		'group'    => 'content',
		'title'    => __( 'Duplicate', 'baza-helper' ),
		'includes' => array( 'tab-duplicate.php' ),
	);
	$baza_helper_inner_tabs['list-columns']   = array(
		'group'    => 'content',
		'title'    => __( 'List columns', 'baza-helper' ),
		'includes' => array( 'tab-list-columns.php' ),
	);
	$baza_helper_inner_tabs['helpers']        = array(
		'group'    => 'content',
		'title'    => __( 'Helpers', 'baza-helper' ),
		'includes' => array( 'tab-helpers.php' ),
	);
	$baza_helper_inner_tabs['cyr-to-lat']     = array(
		'group'    => 'content',
		'title'    => __( 'Cyrillic to Latin', 'baza-helper' ),
		'includes' => array( 'tab-cyr-to-lat.php' ),
	);
	$baza_helper_inner_tabs['search-replace'] = array(
		'group'    => 'content',
		'title'    => __( 'Find and replace', 'baza-helper' ),
		'includes' => array( 'tab-search-replace.php' ),
	);
	$baza_helper_inner_tabs['shortcodes']    = array(
		'group'    => 'content',
		'title'    => __( 'Shortcode blocker', 'baza-helper' ),
		'includes' => array( 'tab-shortcodes.php' ),
	);
	$baza_helper_inner_tabs['link-checker']  = array(
		'group'    => 'seo',
		'title'    => __( 'Link checker', 'baza-helper' ),
		'includes' => array( 'tab-link-checker.php' ),
	);
	$baza_helper_inner_tabs['content-review']     = array(
		'group'    => 'overview', // Stands right after the Dashboard: the proposals are what the owner comes here to decide.
		'title'    => __( 'Content Review', 'baza-helper' ),
		'includes' => array( 'tab-content-review.php' ),
	);
	$baza_helper_inner_tabs['translation-links']  = array(
		'group'    => 'content',
		'title'    => __( 'Translation links', 'baza-helper' ),
		'includes' => array( 'tab-translation-links.php' ),
	);
	// Only for a site that runs Contact Form 7.
	if ( defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7_ContactForm', false ) ) {
		$baza_helper_inner_tabs['cf7'] = array(
			'group'    => 'content',
			'title'    => __( 'Contact Form 7', 'baza-helper' ),
			'includes' => array( 'tab-cf7.php' ),
		);
	}
	$baza_helper_inner_tabs['external-links']     = array(
		'group'    => 'seo',
		'title'    => __( 'External links', 'baza-helper' ),
		'includes' => array( 'tab-external-links.php' ),
	);
	$baza_helper_inner_tabs['search-insights']    = array(
		'group'    => 'overview', // Stands right after Content Review: both are about what the assistant sees and proposes.
		'title'    => __( 'Search Insights', 'baza-helper' ),
		'includes' => array( 'tab-search-insights.php' ),
	);
	$baza_helper_inner_tabs['internal-links']     = array(
		'group'    => 'content',
		'title'    => __( 'Internal links', 'baza-helper' ),
		'includes' => array( 'tab-internal-links.php' ),
	);
	$baza_helper_inner_tabs['custom-code']   = array(
		'group'    => 'developer',
		'title'    => __( 'Custom CSS & JavaScript', 'baza-helper' ),
		'includes' => array( 'tab-code-snippets.php' ),
	);
	$baza_helper_inner_tabs['messengers']    = array(
		'group'    => 'developer',
		'title'    => __( 'Messenger alerts', 'baza-helper' ),
		'includes' => array( 'tab-messengers.php' ),
	);
	$baza_helper_inner_tabs['smtp']          = array(
		'group'    => 'developer',
		'title'    => __( 'Email (SMTP)', 'baza-helper' ),
		'includes' => array( 'tab-smtp.php' ),
	);
	$baza_helper_inner_tabs['db-cleanup']    = array(
		'group'    => 'developer',
		'title'    => __( 'Database cleanup', 'baza-helper' ),
		'includes' => array( 'tab-db-cleanup.php' ),
	);
	$baza_helper_inner_tabs['antivirus']     = array(
		'group'    => 'developer',
		'title'    => __( 'Antivirus', 'baza-helper' ),
		'includes' => array( 'tab-antivirus.php' ),
	);
	$baza_helper_inner_tabs['unused-images'] = array(
		'group'    => 'content',
		'title'    => __( 'Unused images', 'baza-helper' ),
		'includes' => array( 'tab-unused-images.php' ),
	);
	$baza_helper_inner_tabs['diagnostics']   = array(
		'group'    => 'developer',
		'title'    => __( 'Diagnostics', 'baza-helper' ),
		'includes' => array( 'tab-diagnostics.php' ),
	);
	$baza_helper_inner_tabs['security']      = array(
		'group'    => 'developer',
		'title'    => __( 'Security', 'baza-helper' ),
		'includes' => array( 'tab-security.php' ),
	);
	$baza_helper_inner_tabs['git-update']    = array(
		'group'    => 'developer',
		'title'    => __( 'Git updates', 'baza-helper' ),
		'includes' => array( 'tab-git-update.php' ),
	);
	$baza_helper_inner_tabs['backup']        = array(
		'group'    => 'developer',
		'title'    => __( 'Backup & migration', 'baza-helper' ),
		'includes' => array( 'tab-backup.php' ),
	);
	$baza_helper_inner_tabs['settings-porter'] = array(
		'group'    => 'developer',
		'title'    => __( 'Export & import settings', 'baza-helper' ),
		'includes' => array( 'tab-settings-porter.php' ),
	);
	$baza_helper_inner_tabs['coming-soon']   = array(
		'group'    => 'developer',
		'title'    => __( 'Coming soon page', 'baza-helper' ),
		'includes' => array( 'tab-coming-soon.php' ),
	);
	$baza_helper_inner_tabs['environment']   = array(
		'group'    => 'developer',
		'title'    => __( 'Dev / staging', 'baza-helper' ),
		'includes' => array( 'tab-environment.php' ),
	);
	$baza_helper_inner_tabs['storage']       = array(
		'group'    => 'developer',
		'title'    => __( 'Data & storage', 'baza-helper' ),
		'heading'  => __( 'Data and storage', 'baza-helper' ),
		'includes' => array( 'tab-storage.php' ),
	);
	$baza_helper_inner_tabs['access']        = array(
		'group'    => 'developer',
		'title'    => __( 'Access & data', 'baza-helper' ),
		'heading'  => __( 'Access and data', 'baza-helper' ),
		'includes' => array( 'tab-access.php' ),
	);
	$baza_helper_inner_tabs['analytics']     = array(
		'group'    => 'seo',
		'title'    => __( 'Analytics & Verification', 'baza-helper' ),
		'heading'  => __( 'Analytics & Verification', 'baza-helper' ),
		'includes' => array(),
		'module'   => true,
	);

	$baza_helper_inner_tabs['cookies']       = array(
		'group'    => 'seo',
		'title'    => __( 'Cookie banner', 'baza-helper' ),
		'heading'  => __( 'Cookie banner', 'baza-helper' ),
		'includes' => array(),
		'module'   => true,
	);

	// A tool that is switched off has no tab (and is not loaded at all).
	// A tool that is off has no tab - the ones that only have a switch of their own (cookie banner, SMTP) included: their dashboard card brings them back.
	foreach ( array_merge( \BazaHelper\Modules::TOGGLEABLE, \BazaHelper\Modules::SWITCHES ) as $baza_helper_tool_key ) {
		if ( \BazaHelper\Modules::locked( $baza_helper_tool_key ) && isset( $baza_helper_inner_tabs[ $baza_helper_tool_key ] ) ) {
			// A Pro tool without the licence keeps its tab, with the note instead of the screen.
			$baza_helper_inner_tabs[ $baza_helper_tool_key ]['includes'] = array( 'tab-pro-locked.php' );
			continue;
		}
		if ( ! \BazaHelper\Modules::enabled( $baza_helper_tool_key ) ) {
			unset( $baza_helper_inner_tabs[ $baza_helper_tool_key ] );
		}
	}
	// The Pro tools that have no licence here get the shared template (what it does, a screenshot, the plans, the product page, the documentation);
	// Journey analytics has no tool of its own in this list, so it gets a tab for it.
	foreach ( \BazaHelper\ProTeaser::items() as $baza_helper_teaser_key => $baza_helper_teaser ) {
		if ( ! \BazaHelper\ProTeaser::due( $baza_helper_teaser_key ) ) {
			continue;
		}
		if ( isset( $baza_helper_inner_tabs[ $baza_helper_teaser_key ] ) ) {
			$baza_helper_inner_tabs[ $baza_helper_teaser_key ]['includes'] = array( 'tab-pro-teaser.php' );
		} elseif ( 'journey-analytics' === $baza_helper_teaser_key ) {
			$baza_helper_inner_tabs[ $baza_helper_teaser_key ] = array(
				'group'    => 'overview',
				'title'    => (string) $baza_helper_teaser['title'],
				'icon'     => (string) $baza_helper_teaser['icon'],
				'includes' => array( 'tab-pro-teaser.php' ),
			);
		}
	}

	// Navigation is grouped; the order of groups is fixed. Inside a group the items stand in alphabetical order, to find one at a glance; only the
	// first group (Dashboard, Content Review, then Activity) keeps the order it was declared in, Content Review moved up to second place.
	$baza_helper_groups = array(
		'overview'    => __( 'Overview', 'baza-helper' ),
		'performance' => __( 'Performance', 'baza-helper' ),
		'seo'         => __( 'SEO & analytics', 'baza-helper' ),
		'content'     => __( 'Content', 'baza-helper' ),
		'developer'   => __( 'Developer', 'baza-helper' ),
	);
	// A tool narrowed to a list of administrators: the others do not get its tab.
	foreach ( array_keys( $baza_helper_inner_tabs ) as $baza_helper_tab_key ) {
		if ( ! \BazaHelper\Access::can_module( (string) $baza_helper_tab_key ) ) {
			unset( $baza_helper_inner_tabs[ $baza_helper_tab_key ] );
		}
	}
	$baza_helper_order  = array_flip( array_keys( $baza_helper_groups ) );
	$baza_helper_pos    = array_flip( array_keys( $baza_helper_inner_tabs ) );
	if ( isset( $baza_helper_pos['content-review'], $baza_helper_pos['dashboard'] ) ) {
		$baza_helper_pos['content-review'] = $baza_helper_pos['dashboard'] + 0.5;
	}
	if ( isset( $baza_helper_pos['search-insights'], $baza_helper_pos['dashboard'] ) ) {
		$baza_helper_pos['search-insights'] = $baza_helper_pos['dashboard'] + 0.4;
	}
	if ( isset( $baza_helper_pos['journey-analytics'], $baza_helper_pos['dashboard'] ) ) {
		$baza_helper_pos['journey-analytics'] = $baza_helper_pos['dashboard'] + 0.6;
	}
	$baza_helper_name   = static function ( string $key ) use ( &$baza_helper_name, $baza_helper_inner_tabs ): string {
		// Redirects and 404 stand right after Analytics & Verification, whatever the alphabet says in the language of the site (the sort name is that of Analytics plus a mark that sorts after it and before every other name).
		if ( 'redirects' === $key && isset( $baza_helper_inner_tabs['analytics'] ) ) {
			return $baza_helper_name( 'analytics' ) . "\x01";
		}
		return mb_strtolower( remove_accents( wp_strip_all_tags( (string) ( $baza_helper_inner_tabs[ $key ]['title'] ?? $key ) ) ) );
	};
	// What the person opens decides the order inside a group (menu-usage.php); the tabs set up once and left alone stand last.
	$baza_helper_by_use = \BazaHelper\MenuUsage::enabled();
	$baza_helper_scores = $baza_helper_by_use ? \BazaHelper\MenuUsage::scores() : array();
	uksort(
		$baza_helper_inner_tabs,
		static function ( $a, $b ) use ( $baza_helper_inner_tabs, $baza_helper_order, $baza_helper_pos, $baza_helper_name, $baza_helper_by_use, $baza_helper_scores ) {
			$group_a = $baza_helper_inner_tabs[ $a ]['group'] ?? '';
			$group_b = $baza_helper_inner_tabs[ $b ]['group'] ?? '';
			if ( $group_a !== $group_b ) {
				return ( $baza_helper_order[ $group_a ] ?? 99 ) <=> ( $baza_helper_order[ $group_b ] ?? 99 );
			}
			if ( 'overview' === $group_a ) {
				return $baza_helper_pos[ $a ] <=> $baza_helper_pos[ $b ];
			}
			if ( $baza_helper_by_use ) {
				$bucket_a = \BazaHelper\MenuUsage::bucket( (string) $a, $baza_helper_scores );
				$bucket_b = \BazaHelper\MenuUsage::bucket( (string) $b, $baza_helper_scores );
				if ( $bucket_a !== $bucket_b ) {
					return $bucket_a <=> $bucket_b;
				}
				// Among the tabs that are opened often: the one opened more (and later) first.
				if ( 0 === $bucket_a ) {
					$by_use = (float) ( $baza_helper_scores[ $b ] ?? 0 ) <=> (float) ( $baza_helper_scores[ $a ] ?? 0 );
					return $by_use ? $by_use : strnatcmp( $baza_helper_name( $a ), $baza_helper_name( $b ) );
				}
			}
			// The HTML sitemap closes its group: the rest stand in alphabetical order.
			if ( 'html-sitemap' === $a || 'html-sitemap' === $b ) {
				return 'html-sitemap' === $a ? 1 : -1;
			}
			return strnatcmp( $baza_helper_name( $a ), $baza_helper_name( $b ) );
		}
	);
	return array( $baza_helper_inner_tabs, $baza_helper_groups );
}

function baza_helper_settings_render_page(): void {
	if ( ! \BazaHelper\Access::can() ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'baza-helper' ) );
	}

	[ $baza_helper_inner_tabs, $baza_helper_groups ] = baza_helper_settings_tabs();

	$baza_helper_url_section  = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$baza_helper_inner_active = ( $baza_helper_url_section && isset( $baza_helper_inner_tabs[ $baza_helper_url_section ] ) )
		? $baza_helper_url_section
		: array_key_first( $baza_helper_inner_tabs );
	$baza_helper_views_dir    = BAZA_HELPER_DIR . 'includes/admin/tabs/';

	$baza_helper_inner_tabs_partial = BAZA_HELPER_DIR . 'includes/admin/tabs/inner-tabs.php';
	?>
	<div class="wrap baza-helper-wrap baza-helper-ui"<?php echo wp_kses( baza_helper_admin_scheme_attr(), baza_helper_allowed_html() ); ?>>
		<div class="baza-helper-header">
			<?php do_action( baza_helper_plugin_hook( 'before_header' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The booking plugin's own hook, named by its own prefix. ?>
			<div class="baza-helper-header-logo">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=baza-helper&section=dashboard' ) ); ?>" aria-label="<?php esc_attr_e( 'Dashboard', 'baza-helper' ); ?>">
					<?php echo wp_kses( baza_helper_admin_logo_svg(), baza_helper_allowed_html() ); ?>
				</a>
			</div>
			<div class="baza-helper-header-content">
				<div class="baza-helper-header-name">
					<?php esc_html_e( 'Baza Helper', 'baza-helper' ); ?>
				</div>
				<div class="baza-helper-header-meta">
					<span class="bbc-header-version"><?php echo esc_html( BAZA_HELPER_VERSION ); ?></span>
				</div>
			</div>
			<div class="baza-helper-header-actions">
				<div class="baza-helper-header-buttons">
					<?php if ( ! class_exists( '\BazaHelper\ContentReview\Proposals' ) ) : ?>
					<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'baza-helper', 'section' => 'content-review' ), admin_url( 'admin.php' ) ) ); ?>" class="bbc-action baza-helper-inbox-link" title="<?php esc_attr_e( 'Content Review: proposals from your AI assistant. Available only in Baza Helper Pro.', 'baza-helper' ); ?>">
						<?php echo wp_kses( baza_helper_ui_icon( 'inbox', 18 ), baza_helper_allowed_html() ); ?>
						<span class="screen-reader-text"><?php esc_html_e( 'Content Review (Pro)', 'baza-helper' ); ?></span>
					</a>
					<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'baza-helper', 'section' => 'search-insights' ), admin_url( 'admin.php' ) ) ); ?>" class="bbc-action baza-helper-si-link" title="<?php esc_attr_e( 'Search Insights: Google Search Console figures. Available only in Baza Helper Pro.', 'baza-helper' ); ?>">
						<?php echo wp_kses( baza_helper_ui_icon( 'chart', 18 ), baza_helper_allowed_html() ); ?>
						<span class="screen-reader-text"><?php esc_html_e( 'Search Insights (Pro)', 'baza-helper' ); ?></span>
					</a>
					<?php endif; ?>
					<?php \BazaHelper\TipsPanel::button(); ?>
					<?php $baza_helper_notices = \BazaHelper\Notices::all(); ?>
					<?php if ( $baza_helper_notices ) : ?>
					<button type="button" class="bbc-action baza-helper-notices-toggle" aria-expanded="false" aria-controls="baza-helper-notices-panel" title="<?php esc_attr_e( 'Notices from WordPress and other plugins', 'baza-helper' ); ?>">
						<?php echo wp_kses( baza_helper_ui_icon( 'bell', 18 ), baza_helper_allowed_html() ); ?>
						<span class="baza-helper-notices-count"><?php echo esc_html( (string) \BazaHelper\Notices::count() ); ?></span>
						<span class="screen-reader-text"><?php esc_html_e( 'Notices', 'baza-helper' ); ?></span>
					</button>
					<?php endif; ?>
					<?php if ( defined( 'BAZA_HELPER_DOCS_URL' ) ) : ?>
					<a href="<?php echo esc_url( BAZA_HELPER_DOCS_URL ); ?>" target="_blank" rel="noopener noreferrer" class="bbc-action" title="<?php esc_attr_e( 'Documentation', 'baza-helper' ); ?>">
						<?php echo wp_kses( baza_helper_ui_icon( 'book', 18 ), baza_helper_allowed_html() ); ?>
					</a>
					<?php endif; ?>
					<?php if ( baza_helper_plugin_defined( 'ACCOUNT_URL' ) && '' !== baza_helper_plugin_function( 'get_account_lang' ) ) : ?>
					<a href="<?php echo esc_url( baza_helper_plugin_const( 'ACCOUNT_URL' ) . '/login?lang=' . baza_helper_plugin_call( 'get_account_lang' ) ); ?>" target="_blank" rel="noopener noreferrer" class="bbc-action" title="<?php esc_attr_e( 'Account', 'baza-helper' ); ?>">
						<?php echo wp_kses( baza_helper_ui_icon( 'user', 18 ), baza_helper_allowed_html() ); ?>
					</a>
					<?php endif; ?>
					<?php echo wp_kses( baza_helper_scheme_button(), baza_helper_allowed_html() ); ?>
				</div>
			</div>
		</div>

		<?php if ( $baza_helper_notices ) : ?>
		<div id="baza-helper-notices-panel" class="baza-helper-notices-panel" hidden>
			<?php foreach ( $baza_helper_notices as $baza_helper_notice ) : ?>
				<div class="baza-helper-notices-item"><?php echo wp_kses_post( $baza_helper_notice ); ?></div>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>

		<?php
		// Saves itself over AJAX (baza_helper_save_settings below) - the same reasoning as
		// the logo field's own instant save, just on the page's own Save button rather than on
		// every file drop: a settings screen with sixty other fields nearby has no business
		// sending the visitor to options.php and back for one of them.
		?>
		<form method="post" id="baza-helper-settings-form" novalidate>
			<?php if ( $baza_helper_inner_tabs_partial ) : ?>
				<?php include $baza_helper_inner_tabs_partial; ?>
			<?php else : ?>
				<?php
				foreach ( $baza_helper_inner_tabs as $baza_helper_tab ) :
					foreach ( $baza_helper_tab['includes'] as $baza_helper_include ) {
						$baza_helper_file = $baza_helper_views_dir . $baza_helper_include;
						if ( file_exists( $baza_helper_file ) ) {
							include $baza_helper_file;
						}
					} endforeach;
				?>
			<?php endif; ?>

			<div class="baza-helper-savebar">
				<span class="baza-helper-dirty" aria-hidden="true"><?php esc_html_e( 'Unsaved changes', 'baza-helper' ); ?></span>
				<p id="baza-helper-save-status" class="baza-helper-save-status" role="status" aria-live="polite"></p>
				<kbd class="baza-helper-shortcut" aria-hidden="true">Ctrl&nbsp;S</kbd>
				<?php submit_button( __( 'Save changes', 'baza-helper' ), 'bbc-button bbc-button-primary', 'submit', false, array( 'form' => 'baza-helper-settings-form' ) ); ?>
			</div>
		</form>

	</div>
	<?php
}

/** The same mark as the menu icon, full size, for the page's own header. */
function baza_helper_admin_logo_svg(): string {
	return '<svg width="150" height="150" viewBox="0 0 150 150" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M15 0H135C143.3 0 150 6.7 150 15V135C150 143.3 143.3 150 135 150H15C6.7 150 0 143.3 0 135V15C0 6.7 6.7 0 15 0Z" fill="#111111"/><path d="M28 23C39.1999 23 48.5853 30.7685 51.0645 41.2119C57.9624 37.171 65.9931 34.8545 74.5645 34.8545C100.281 34.8546 121.129 55.7065 121.129 81.4277C121.129 107.149 100.281 128 74.5645 128C48.9482 128 28.163 107.311 28.001 81.7285L28 81.4277V23ZM74.5 59C71.111 59 68.3633 61.7477 68.3633 65.1367V75.3633H58.1367C54.7477 75.3633 52 78.111 52 81.5C52 84.889 54.7477 87.6367 58.1367 87.6367H68.3633V97.8633C68.3633 101.252 71.111 104 74.5 104C77.889 104 80.6367 101.252 80.6367 97.8633V87.6367H90.8633C94.2523 87.6367 97 84.889 97 81.5C97 78.111 94.2523 75.3633 90.8633 75.3633H80.6367V65.1367C80.6367 61.7477 77.889 59 74.5 59Z" fill="#FFE050"/></svg>';
}

// WordPress dims image menu icons to 60% opacity; the BBC mark is a brand colour, so keep it solid. The text of the submenu items turns yellow on hover and focus (no background: WordPress styles that itself), and the bubble with a number is yellow.
add_action(
	'admin_enqueue_scripts',
	static function (): void {
		wp_register_style( 'baza-helper-menu-icon', false, array(), BAZA_HELPER_VERSION );
		wp_enqueue_style( 'baza-helper-menu-icon' );
		wp_add_inline_style( 'baza-helper-menu-icon', '#adminmenu .toplevel_page_baza-helper .wp-menu-image{display:flex;align-items:center;justify-content:center}#adminmenu .toplevel_page_baza-helper .wp-menu-image img{opacity:1!important;width:18px;height:18px;padding:0;object-fit:contain}#adminmenu .toplevel_page_baza-helper .wp-submenu a:hover,#adminmenu .toplevel_page_baza-helper .wp-submenu a:focus,#adminmenu .toplevel_page_baza-helper .wp-submenu li.current a,#adminmenu .toplevel_page_baza-helper .wp-submenu a.current{color:#ffe050}#adminmenu .toplevel_page_baza-helper .wp-submenu .awaiting-mod{background:#ffe050;color:#111;line-height:18px}' );
	}
);

/**
 * The dashboard is its own screen: no "thanks for creating with WordPress" line, and no footer
 * another plugin would sign for us. It is signed the way the Baza Booking Calendar signs its own.
 */
add_filter(
	'admin_footer_text',
	static function ( $text ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'toplevel_page_baza-helper' !== $screen->id ) {
			return $text;
		}
		return 'Baza Helper - &copy; ' . gmdate( 'Y' ) . ' <a href="https://bazadevelopers.com" target="_blank" rel="noopener">Baza Developers</a>';
	},
	200
);
add_filter(
	'update_footer',
	static function ( $text ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return ( $screen && 'toplevel_page_baza-helper' === $screen->id ) ? 'v' . BAZA_HELPER_VERSION : $text;
	},
	200
);

// The items under "Baza Helper" in the WordPress menu in alphabetical order, the first one (the settings, which the menu opens) stays first and the Get Pro button stays last.
add_action(
	'admin_menu',
	static function (): void {
		global $submenu;
		if ( empty( $submenu['baza-helper'] ) || ! is_array( $submenu['baza-helper'] ) || count( $submenu['baza-helper'] ) < 3 ) {
			return;
		}
		$items = array_values( $submenu['baza-helper'] );
		$first = array_shift( $items );
		// The Get Pro button is not an item to sort: it stays the last line.
		$pro   = array_values( array_filter( $items, static fn( $item ) => isset( $item[4] ) && 'baza-helper-menu-getpro-item' === $item[4] ) );
		$items = array_values( array_filter( $items, static fn( $item ) => ! isset( $item[4] ) || 'baza-helper-menu-getpro-item' !== $item[4] ) );
		usort( $items, static fn( $a, $b ) => strnatcmp( mb_strtolower( remove_accents( wp_strip_all_tags( (string) $a[0] ) ) ), mb_strtolower( remove_accents( wp_strip_all_tags( (string) $b[0] ) ) ) ) );
		$submenu['baza-helper'] = array_merge( array( $first ), $items, $pro ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reordering the plugin's own submenu.
	},
	9999
);
