<?php
/**
 * Export and import tab: every setting of the plugin in one file.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$baza_helper_porter_count = count( \BazaHelper\SettingsPorter::names() );
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-porter">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Export settings', 'baza-helper' ); ?></h3>
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of settings groups. */
					_n( 'One file with %d group of settings: modules, menus, security, tracking, cookie banner, optimization and the rest. Passwords, secrets and tokens are not included.', 'One file with all %d groups of settings: modules, menus, security, tracking, cookie banner, optimization and the rest. Passwords, secrets and tokens are not included.', $baza_helper_porter_count, 'baza-helper' ),
					$baza_helper_porter_count
				)
			);
			?>
		</p>
		<p><button type="button" class="bbc-button bbc-button-primary" id="baza-helper-porter-export"><?php esc_html_e( 'Download settings file', 'baza-helper' ); ?></button></p>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Import settings', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Choose a file exported from Baza Helper. You see what it would change before anything is written, and can leave some out. Passwords and tokens already on this site are kept.', 'baza-helper' ); ?></p>
		<div class="baza-helper-drop" id="baza-helper-porter-drop" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Choose or drop a settings file', 'baza-helper' ); ?>">
			<strong id="baza-helper-porter-drop-title" data-title="<?php esc_attr_e( 'Drop a settings file here', 'baza-helper' ); ?>"><?php esc_html_e( 'Drop a settings file here', 'baza-helper' ); ?></strong>
			<span><?php esc_html_e( 'or click to choose a .json file exported from Baza Helper.', 'baza-helper' ); ?></span>
			<input type="file" id="baza-helper-porter-file" accept=".json,application/json" hidden>
		</div>
		<div id="baza-helper-porter-preview" hidden>
			<ul class="baza-helper-porter-list" id="baza-helper-porter-list"></ul>
			<p><button type="button" class="bbc-button bbc-button-primary" id="baza-helper-porter-import"><?php esc_html_e( 'Import the ticked settings', 'baza-helper' ); ?></button></p>
		</div>
	</div>
</div>
