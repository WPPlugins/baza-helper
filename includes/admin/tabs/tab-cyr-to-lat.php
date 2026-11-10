<?php
/**
 * Cyrillic to Latin tab: what is converted, and a place to try it.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\CyrToLat;

$baza_helper_c2l = CyrToLat::settings();
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-c2l" data-site-tools-section="cyr2lat" data-site-tools-action="baza_helper_cyr2lat_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Cyrillic to Latin', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Addresses and file names written with Cyrillic letters are turned into Latin ones when they are saved ("Про нас" becomes "pro-nas"), so links stay short and readable wherever they are pasted. Only what is saved from now on changes: existing addresses are left alone, so no link breaks. Switch the whole tool off on the Dashboard.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_cyr2lat', 'slugs', __( 'Addresses of pages, posts, categories and tags', 'baza-helper' ), $baza_helper_c2l['slugs'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_cyr2lat', 'files', __( 'Names of uploaded files', 'baza-helper' ), $baza_helper_c2l['files'], 'checkbox' );
			?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Try it', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<div class="baza-helper-field">
				<label for="baza-helper-c2l-text"><?php esc_html_e( 'Text', 'baza-helper' ); ?></label>
				<div class="baza-helper-field-input"><input type="text" id="baza-helper-c2l-text" autocomplete="off" placeholder="<?php echo esc_attr( 'Про нас: ціни та послуги' ); ?>"></div>
			</div>
			<div class="baza-helper-field">
				<label><?php esc_html_e( 'Address', 'baza-helper' ); ?></label>
				<div class="baza-helper-field-input"><code id="baza-helper-c2l-slug" data-empty="<?php esc_attr_e( 'The result appears here', 'baza-helper' ); ?>"></code></div>
			</div>
			<div class="baza-helper-field">
				<label><?php esc_html_e( 'File name', 'baza-helper' ); ?></label>
				<div class="baza-helper-field-input"><code id="baza-helper-c2l-file" data-empty="<?php esc_attr_e( 'The result appears here', 'baza-helper' ); ?>"></code></div>
			</div>
		</div>
	</div>
</div>
