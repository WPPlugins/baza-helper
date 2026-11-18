<?php
/**
 * Backup & migration tab: export the site, import an archive (upload, drop, paste, address or the
 * incoming folder) and change the address on the way.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\Backup\Controller;
use BazaHelper\Backup\Store;

$baza_helper_bk_parts = array(
	'uploads'    => __( 'Media library (uploads)', 'baza-helper' ),
	'themes'     => __( 'Themes', 'baza-helper' ),
	'plugins'    => __( 'Plugins', 'baza-helper' ),
	'mu-plugins' => __( 'Must-use plugins', 'baza-helper' ),
	'languages'  => __( 'Translations', 'baza-helper' ),
);
$baza_helper_bk_files = Store::archives();
$baza_helper_bk_in    = Store::incoming();
?>
<div class="baza-helper-landing-admin baza-helper-backup" id="baza-helper-backup">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Export the site', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Everything goes into one .zip archive that this plugin can restore on any WordPress site, with the address changed on the way. It is made in small steps, so large sites work too.', 'baza-helper' ); ?></p>
		<div class="baza-helper-bk-checks">
			<label><input type="checkbox" data-bk-db checked> <?php esc_html_e( 'Database', 'baza-helper' ); ?></label>
			<?php foreach ( $baza_helper_bk_parts as $baza_helper_key => $baza_helper_label ) : ?>
				<label><input type="checkbox" data-bk-part="<?php echo esc_attr( $baza_helper_key ); ?>"<?php checked( 'languages' !== $baza_helper_key ); ?>> <?php echo esc_html( $baza_helper_label ); ?></label>
			<?php endforeach; ?>
		</div>
		<div class="baza-helper-bk-row">
			<input type="text" class="regular-text" data-bk-label placeholder="<?php esc_attr_e( 'Name (optional)', 'baza-helper' ); ?>" aria-label="<?php esc_attr_e( 'Name (optional)', 'baza-helper' ); ?>" maxlength="60">
			<button type="button" class="bbc-button bbc-button-primary" data-bk-export><?php esc_html_e( 'Create backup', 'baza-helper' ); ?></button>
		</div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Import or restore', 'baza-helper' ); ?></h3>
		<div class="baza-helper-drop" data-bk-drop tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Choose, drop or paste an archive', 'baza-helper' ); ?>">
			<strong><?php esc_html_e( 'Drop an archive here', 'baza-helper' ); ?></strong>
			<span><?php esc_html_e( 'or click to choose a file, or paste it from the clipboard. .zip and .sql are accepted.', 'baza-helper' ); ?></span>
			<input type="file" data-bk-file accept=".zip,.sql" hidden>
		</div>
		<p class="description">
			<?php
			printf(
				/* translators: %s: server folder path. */
				esc_html__( 'Large file? Put it in this folder by FTP or your hosting file manager and it will be listed below: %s', 'baza-helper' ),
				'<code>' . esc_html( Store::dir( 'incoming' ) ) . '</code>'
			);
			?>
		</p>
		<div data-bk-incoming<?php echo $baza_helper_bk_in ? '' : ' hidden'; ?>>
			<h4><?php esc_html_e( 'Waiting to be imported', 'baza-helper' ); ?></h4>
			<ul class="baza-helper-bk-list">
				<?php foreach ( $baza_helper_bk_in as $baza_helper_row ) : ?>
					<li data-bk-source="incoming/<?php echo esc_attr( $baza_helper_row['file'] ); ?>">
						<span class="baza-helper-bk-name"><?php echo esc_html( $baza_helper_row['file'] ); ?></span>
						<span class="baza-helper-bk-meta"><?php echo esc_html( size_format( $baza_helper_row['size'] ) ); ?></span>
						<button type="button" class="bbc-button" data-bk-use><?php esc_html_e( 'Use', 'baza-helper' ); ?></button>
						<button type="button" class="bbc-button" data-bk-delete><?php esc_html_e( 'Delete', 'baza-helper' ); ?></button>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</div>

	<div class="baza-helper-ui-card" data-bk-plan hidden>
		<h3><?php esc_html_e( 'Ready to import', 'baza-helper' ); ?></h3>
		<div class="baza-helper-bk-hero">
			<?php echo wp_kses( baza_helper_tab_icon( 'content-review' ), baza_helper_allowed_html() ); ?>
			<p class="baza-helper-bk-source" data-bk-plan-name></p>
		</div>
		<dl class="baza-helper-bk-facts" data-bk-facts></dl>
		<ul class="baza-helper-bk-warnings" data-bk-warnings></ul>
		<div class="baza-helper-bk-checks">
			<label><input type="checkbox" data-bk-do-db checked> <?php esc_html_e( 'Replace the database', 'baza-helper' ); ?></label>
			<label><input type="checkbox" data-bk-do-files checked> <?php esc_html_e( 'Restore files', 'baza-helper' ); ?></label>
			<label><input type="checkbox" data-bk-safety checked> <?php esc_html_e( 'Save a copy of the current database first', 'baza-helper' ); ?></label>
		</div>
		<div class="baza-helper-bk-fields">
			<label><span><?php esc_html_e( 'Old address', 'baza-helper' ); ?></span><input type="url" data-bk-from></label>
			<span class="baza-helper-bk-arrow" aria-hidden="true"><?php echo wp_kses( baza_helper_ui_icon( 'arrow-right', 20 ), baza_helper_allowed_html() ); ?></span>
			<label><span><?php esc_html_e( 'New address', 'baza-helper' ); ?></span><input type="url" data-bk-to></label>
		</div>
		<p class="description"><?php esc_html_e( 'Every occurrence of the old address in posts, options and widgets is changed, including inside serialized data. Leave both the same to keep addresses as they are.', 'baza-helper' ); ?></p>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'The database, users and passwords of this site are replaced by the archive’s. After the import you sign in with the account from the archive.', 'baza-helper' ); ?></p></div>
		<div class="baza-helper-bk-actions">
			<button type="button" class="bbc-button bbc-button-primary" data-bk-import><?php esc_html_e( 'Import now', 'baza-helper' ); ?></button>
		</div>
	</div>

	<div class="baza-helper-ui-card" data-bk-run hidden>
		<div class="baza-helper-queue-head">
			<h3 data-bk-run-title></h3>
			<span class="baza-helper-queue-percent" data-bk-run-pct>0%</span>
		</div>
		<div class="baza-helper-bk-bar"><span data-bk-run-bar></span></div>
		<p class="description" data-bk-run-text role="status" aria-live="polite"></p>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Backups on this server', 'baza-helper' ); ?></h3>
		<p class="description" data-bk-none<?php echo $baza_helper_bk_files ? ' hidden' : ''; ?>><?php esc_html_e( 'No backups yet.', 'baza-helper' ); ?></p>
		<ul class="baza-helper-bk-list" data-bk-archives<?php echo $baza_helper_bk_files ? '' : ' hidden'; ?>>
			<?php foreach ( $baza_helper_bk_files as $baza_helper_row ) : ?>
				<li data-bk-source="archives/<?php echo esc_attr( $baza_helper_row['file'] ); ?>">
					<span class="baza-helper-bk-name"><?php echo esc_html( $baza_helper_row['name'] ); ?></span>
					<span class="baza-helper-bk-meta"><?php echo esc_html( size_format( $baza_helper_row['size'] ) . ', ' . \BazaHelper\Time::full( (int) $baza_helper_row['time'] ) ); ?></span>
					<a class="bbc-button" href="<?php echo esc_url( Controller::download_url( $baza_helper_row['file'] ) ); ?>"><?php esc_html_e( 'Download', 'baza-helper' ); ?></a>
					<button type="button" class="bbc-button" data-bk-use><?php esc_html_e( 'Restore', 'baza-helper' ); ?></button>
					<button type="button" class="bbc-button" data-bk-delete><?php esc_html_e( 'Delete', 'baza-helper' ); ?></button>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</div>
