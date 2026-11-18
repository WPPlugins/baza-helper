<?php
/**
 * What a Pro tool's tab shows without the licence: the note and the way to the Pro tab.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-pro-locked">
	<div class="baza-helper-ui-card">
		<h3><span class="baza-helper-badge is-pro"><?php esc_html_e( 'Pro', 'baza-helper' ); ?></span></h3>
		<p class="description"><?php esc_html_e( 'This tool is part of Baza Helper Pro.', 'baza-helper' ); ?></p>
		<div class="baza-helper-button-row">
			<a class="bbc-button bbc-button-primary" href="<?php echo esc_url( BAZA_HELPER_PRICING_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'baza-helper' ); ?></a>
		</div>
	</div>
</div>
