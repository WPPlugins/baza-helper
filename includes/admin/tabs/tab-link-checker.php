<?php
/**
 * Dashboard tab: link checker. The script in assets/js/admin/link-checker.js fills it.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="baza-helper-ui-card baza-helper-links" id="baza-helper-link-checker">
	<h3><?php esc_html_e( 'Wrong internal links', 'baza-helper' ); ?></h3>
	<p class="description">
		<?php
		echo esc_html(
			\BazaHelper\LinkChecker::engine()
				? __( 'Finds links in your content that point to the wrong language version of a page, or to an address that has since changed, and fixes them in one click.', 'baza-helper' )
				: __( 'Finds links whose address is out of date but still names exactly one page, and fixes them in one click. With Polylang or WPML it also catches links to the wrong language.', 'baza-helper' )
		);
		?>
	</p>
	<div class="baza-helper-links-actions">
		<button type="button" class="bbc-button bbc-button-primary" data-links-scan><?php esc_html_e( 'Scan content', 'baza-helper' ); ?></button>
		<button type="button" class="bbc-button" data-links-fixall hidden></button>
	</div>
	<div class="baza-helper-links-progress" hidden><span></span></div>
	<div class="baza-helper-links-results" hidden></div>
</div>
