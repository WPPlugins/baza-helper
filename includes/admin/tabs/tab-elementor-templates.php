<?php
/**
 * Elementor tab, second part (included by tab-elementor.php, inside its section so one Save button saves it all): a header and a footer
 * made of Elementor templates, and the import of templates from JSON.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\ElementorKit\Templates;

if ( ! class_exists( Templates::class ) ) {
	return; // The Elementor tools are switched off: nothing to show.
}

$baza_helper_hf      = Templates::settings();
$baza_helper_hf_lib  = array( 0 => __( '— none —', 'baza-helper' ) ) + Templates::library();
?>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Header and footer', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Show a template of Elementor\'s library at the top and at the bottom of every page: for a theme that has no header or footer of its own, or to replace the theme\'s. Make a template with the button (it opens in the Elementor editor) or pick one you already have. Switch it on when it is ready.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_elhf', 'header_on', __( 'Show the header', 'baza-helper' ), $baza_helper_hf['header_on'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_elhf', 'header_id', __( 'Header template', 'baza-helper' ), $baza_helper_hf['header_id'], 'select', $baza_helper_hf_lib );
			baza_helper_site_tool_field( 'baza_helper_elhf', 'header_hide', __( 'Hide the theme\'s header (CSS selector)', 'baza-helper' ), $baza_helper_hf['header_hide'], 'text', array(), __( 'Where the theme prints its own header, so it does not appear twice. Leave empty to keep it.', 'baza-helper' ) );
			?>
		</div>
		<div class="baza-helper-button-row"><button type="button" class="bbc-button" data-elhf-create="header"><?php esc_html_e( 'Make a header template', 'baza-helper' ); ?></button><a class="bbc-button" id="baza-helper-elhf-edit-header" target="_blank" rel="noopener noreferrer" hidden><?php esc_html_e( 'Edit in Elementor', 'baza-helper' ); ?></a></div>
	</div>

	<div class="baza-helper-ui-card">
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_elhf', 'footer_on', __( 'Show the footer', 'baza-helper' ), $baza_helper_hf['footer_on'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_elhf', 'footer_id', __( 'Footer template', 'baza-helper' ), $baza_helper_hf['footer_id'], 'select', $baza_helper_hf_lib );
			baza_helper_site_tool_field( 'baza_helper_elhf', 'footer_hide', __( 'Hide the theme\'s footer (CSS selector)', 'baza-helper' ), $baza_helper_hf['footer_hide'], 'text', array(), __( 'Where the theme prints its own footer.', 'baza-helper' ) );
			baza_helper_site_tool_field(
				'baza_helper_elhf',
				'width',
				__( 'Width of the header and the footer', 'baza-helper' ),
				$baza_helper_hf['width'],
				'select',
				array(
					'full'  => __( 'Across the whole width', 'baza-helper' ),
					'boxed' => __( 'In the middle, at a set width', 'baza-helper' ),
				)
			);
			baza_helper_site_tool_field( 'baza_helper_elhf', 'max', __( 'Width in the middle (px)', 'baza-helper' ), $baza_helper_hf['max'], 'number', array(), __( 'Used when the header and the footer are in the middle.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_elhf', 'exclude', __( 'Not on these pages (ids)', 'baza-helper' ), $baza_helper_hf['exclude'], 'text', array(), __( 'Post or page ids separated by commas: on those pages neither the header nor the footer is added and the theme\'s own stay.', 'baza-helper' ) );
			?>
		</div>
		<div class="baza-helper-button-row"><button type="button" class="bbc-button" data-elhf-create="footer"><?php esc_html_e( 'Make a footer template', 'baza-helper' ); ?></button><a class="bbc-button" id="baza-helper-elhf-edit-footer" target="_blank" rel="noopener noreferrer" hidden><?php esc_html_e( 'Edit in Elementor', 'baza-helper' ); ?></a></div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Import templates', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Choose a template exported from Elementor (.json, or a .zip of several): it is added to the library, where it can be used on any page or as the header or footer above.', 'baza-helper' ); ?></p>
		<div class="baza-helper-drop" id="baza-helper-elhf-drop" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Choose or drop a template file', 'baza-helper' ); ?>">
			<strong><?php esc_html_e( 'Drop a template here', 'baza-helper' ); ?></strong>
			<span><?php esc_html_e( 'or click to choose a .json file exported from Elementor, or a .zip of several.', 'baza-helper' ); ?></span>
			<input type="file" id="baza-helper-elhf-file" accept=".json,.zip,application/json,application/zip" hidden>
		</div>
		<ul class="baza-helper-sr-list" id="baza-helper-elhf-imported"></ul>
	</div>
