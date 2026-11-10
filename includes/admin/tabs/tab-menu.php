<?php
/**
 * Dashboard - Menu tab.
 *
 * Included from baza_helper_settings_render_page() via inner-tabs.php.
 *
 * Just a mount point: assets/js/admin/theme-menu.js draws the whole tree editor into it, seeded
 * from bazaHelperMenu (wp_localize_script in includes/admin/settings-page.php - items/languages/halls/i18n)
 * rather than a second inline JSON blob here.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="baza-helper-menu-builder" class="baza-helper-menu-builder">
	<noscript>
		<p class="description"><?php esc_html_e( 'This tab needs JavaScript to draw the menu editor.', 'baza-helper' ); ?></p>
	</noscript>
</div>
