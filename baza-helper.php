<?php
/**
 * Plugin Name:       Baza Helper
 * Plugin URI:        https://bazadevelopers.com/products/baza-helper/
 * Description:       Site tools that work with any theme: WebP images, speed, technical SEO, redirects, translation, forms, backup and security, on one dashboard.
 * Version:           1.1.5
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            Baza Developers
 * Author URI:        https://bazadevelopers.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       baza-helper
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BAZA_HELPER_VERSION', '1.1.5' );
define( 'BAZA_HELPER_FILE', __FILE__ );
define( 'BAZA_HELPER_DOCS_URL', 'https://bazadevelopers.com/docs/baza-helper/' );
define( 'BAZA_HELPER_DIR', plugin_dir_path( __FILE__ ) );
define( 'BAZA_HELPER_URL', plugin_dir_url( __FILE__ ) );

/** Deactivation: the plugin's scheduled events go (they are scheduled again when it is switched on). */
function baza_helper_deactivate(): void {
	foreach ( (array) _get_cron_array() as $baza_helper_events ) {
		foreach ( array_keys( (array) $baza_helper_events ) as $baza_helper_hook ) {
			if ( 0 === strpos( (string) $baza_helper_hook, 'baza_helper_' ) ) {
				wp_unschedule_hook( (string) $baza_helper_hook );
			}
		}
	}
}
register_deactivation_hook( __FILE__, 'baza_helper_deactivate' );

require_once BAZA_HELPER_DIR . 'includes/compat-bridge.php';
require_once BAZA_HELPER_DIR . 'includes/compat-services.php';
require_once BAZA_HELPER_DIR . 'includes/compat.php';
require_once BAZA_HELPER_DIR . 'includes/request.php';
require_once BAZA_HELPER_DIR . 'includes/svg-kses.php';
require_once BAZA_HELPER_DIR . 'includes/output.php';
require_once BAZA_HELPER_DIR . 'includes/asset-urls.php';
require_once BAZA_HELPER_DIR . 'includes/assets.php';
require_once BAZA_HELPER_DIR . 'includes/frontend.php';

// Which tools are on (a tool that is off is not loaded at all).
require_once BAZA_HELPER_DIR . 'includes/access.php';
require_once BAZA_HELPER_DIR . 'includes/storage/storage.php';
require_once BAZA_HELPER_DIR . 'includes/paths.php';
require_once BAZA_HELPER_DIR . 'includes/filters.php';
require_once BAZA_HELPER_DIR . 'includes/secrets.php';
require_once BAZA_HELPER_DIR . 'includes/license/license.php';
require_once BAZA_HELPER_DIR . 'includes/time.php';
require_once BAZA_HELPER_DIR . 'includes/modules.php';
require_once BAZA_HELPER_DIR . 'includes/admin/notices.php';
require_once BAZA_HELPER_DIR . 'includes/admin/filterbox.php';
require_once BAZA_HELPER_DIR . 'includes/admin/pro-teaser.php';
require_once BAZA_HELPER_DIR . 'includes/admin/editor-language.php';
require_once BAZA_HELPER_DIR . 'includes/diagnostics/site-diagnostics.php';
require_once BAZA_HELPER_DIR . 'includes/environment/environment.php';
require_once BAZA_HELPER_DIR . 'includes/coming-soon/coming-soon.php';

// The menu studio and its front-end menu work with any theme.
if ( \BazaHelper\Modules::enabled( 'menu' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/menu/languages.php';
	require_once BAZA_HELPER_DIR . 'includes/menu/menu-data.php';
	require_once BAZA_HELPER_DIR . 'includes/menu/menu-render.php';
}
if ( \BazaHelper\Modules::enabled( 'redirects' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/redirects/redirects.php';
}
if ( \BazaHelper\Modules::enabled( 'translate' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/translate/translate.php';
}
if ( \BazaHelper\Modules::enabled( 'security' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/security/security.php';
}
if ( \BazaHelper\Modules::enabled( 'helpers' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/helpers/helpers.php';
	require_once BAZA_HELPER_DIR . 'includes/helpers/list-filters.php';
	require_once BAZA_HELPER_DIR . 'includes/helpers/hide-mobile-bar.php';
	require_once BAZA_HELPER_DIR . 'includes/helpers/term-editor.php';
	require_once BAZA_HELPER_DIR . 'includes/helpers/sidebar-width.php';
	require_once BAZA_HELPER_DIR . 'includes/helpers/tidy.php';
	require_once BAZA_HELPER_DIR . 'includes/helpers/woo.php';
	require_once BAZA_HELPER_DIR . 'includes/helpers/protect.php';
	require_once BAZA_HELPER_DIR . 'includes/helpers/ai-access.php';
	require_once BAZA_HELPER_DIR . 'includes/helpers/draft-notice.php';
}
if ( \BazaHelper\Modules::enabled( 'media-replace' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/media-replace/media-replace.php';
	require_once BAZA_HELPER_DIR . 'includes/media-replace/front-replace.php';
	require_once BAZA_HELPER_DIR . 'includes/media-usage/media-usage.php';
}
if ( \BazaHelper\Modules::enabled( 'cta' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/cta/cta.php';
}
if ( \BazaHelper\Modules::enabled( 'seo-technical' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/article-schema/article-schema.php';
	require_once BAZA_HELPER_DIR . 'includes/article-schema/social-meta.php';
	require_once BAZA_HELPER_DIR . 'includes/sitemap/sitemap.php';
}
if ( \BazaHelper\Modules::enabled( 'breadcrumbs' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/breadcrumbs/breadcrumbs.php';
}
if ( \BazaHelper\Modules::enabled( 'llms' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/llms/llms.php';
}
if ( \BazaHelper\Modules::enabled( 'html-sitemap' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/html-sitemap/html-sitemap.php';
}
if ( \BazaHelper\Modules::enabled( 'media-sync' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/media-sync/media-sync.php';
}
if ( \BazaHelper\Modules::enabled( 'order' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/order/order.php';
}
if ( \BazaHelper\Modules::enabled( 'duplicate' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/duplicate/duplicate.php';
}
if ( \BazaHelper\Modules::enabled( 'translation-links' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/translation-links/translation-links.php';
	require_once BAZA_HELPER_DIR . 'includes/translation-links/terms.php';
	require_once BAZA_HELPER_DIR . 'includes/translation-links/multi-edit.php';
}
if ( \BazaHelper\Modules::enabled( 'cf7' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/cf7/cf7.php';
}
if ( \BazaHelper\Modules::enabled( 'external-links' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/external-links/external-links.php';
}
if ( \BazaHelper\Modules::enabled( 'cyr-to-lat' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/cyr-to-lat/cyr-to-lat.php';
}
if ( \BazaHelper\Modules::enabled( 'seo-import' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/seo-import/seo-import.php';
}
if ( \BazaHelper\Modules::enabled( 'search-replace' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/search-replace/search-replace.php';
}
if ( \BazaHelper\Modules::enabled( 'messengers' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/messengers/messengers.php';
}
if ( \BazaHelper\Modules::enabled( 'entries' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/entries/entries.php';
}
if ( \BazaHelper\Modules::enabled( 'shortcodes' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/shortcodes/shortcodes.php';
}
if ( \BazaHelper\Modules::enabled( 'backup' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/backup/backup.php';
}
if ( \BazaHelper\Modules::enabled( 'link-checker' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/link-checker/admin.php';
}
if ( \BazaHelper\Modules::enabled( 'image-formats' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/image-formats/bootstrap.php';
}
if ( \BazaHelper\Modules::enabled( 'optimization' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/optimization/bootstrap.php';
}
if ( \BazaHelper\Modules::enabled( 'fonts' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/google-fonts/google-fonts.php';
}
if ( \BazaHelper\Modules::enabled( 'elementor' ) || \BazaHelper\Modules::enabled( 'unload' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/elementor/elementor.php';
}
if ( \BazaHelper\Modules::enabled( 'site-identity' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/site-identity/bootstrap.php';
} else {
	// The SVG upload check shares the sanitizer; the icon generator itself stays off.
	require_once BAZA_HELPER_DIR . 'includes/site-identity/svg.php';
}
require_once BAZA_HELPER_DIR . 'includes/cookie-consent.php';
if ( \BazaHelper\Modules::enabled( 'svg-media' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/svg-media.php';
}
require_once BAZA_HELPER_DIR . 'includes/admin/site-tools-admin.php';
require_once BAZA_HELPER_DIR . 'includes/admin/admin-media.php';
require_once BAZA_HELPER_DIR . 'includes/admin/admin-menu.php';
require_once BAZA_HELPER_DIR . 'includes/admin/toast.php';
require_once BAZA_HELPER_DIR . 'includes/admin/tooltip.php';
require_once BAZA_HELPER_DIR . 'includes/admin/pager.php';
require_once BAZA_HELPER_DIR . 'includes/settings-porter.php';
require_once BAZA_HELPER_DIR . 'includes/privacy.php';
require_once BAZA_HELPER_DIR . 'includes/admin/review-notice.php';
require_once BAZA_HELPER_DIR . 'includes/admin/updates-guard.php';
require_once BAZA_HELPER_DIR . 'includes/admin/tips-data.php';
require_once BAZA_HELPER_DIR . 'includes/admin/tips-notice.php';
require_once BAZA_HELPER_DIR . 'includes/admin/tips-panel.php';
require_once BAZA_HELPER_DIR . 'includes/admin/admin-bar.php';
require_once BAZA_HELPER_DIR . 'includes/admin/ui-language.php';
if ( \BazaHelper\Modules::enabled( 'admin-bar' ) ) {
	\BazaHelper\AdminBar::boot();
}
require_once BAZA_HELPER_DIR . 'includes/admin/ui-icons-admin.php';
require_once BAZA_HELPER_DIR . 'includes/admin/metabox-fields.php';
require_once BAZA_HELPER_DIR . 'includes/admin/accordion.php';
require_once BAZA_HELPER_DIR . 'includes/admin/tab-icons.php';
require_once BAZA_HELPER_DIR . 'includes/admin/menu-usage.php';
require_once BAZA_HELPER_DIR . 'includes/admin/settings-page.php';
require_once BAZA_HELPER_DIR . 'includes/admin/dashboard-view.php';
require_once BAZA_HELPER_DIR . 'includes/admin/activity.php';
if ( \BazaHelper\Modules::enabled( 'menu' ) ) {
	require_once BAZA_HELPER_DIR . 'includes/admin/menu-save.php';
}
require_once BAZA_HELPER_DIR . 'includes/landing/universal-landing.php';
