<?php
/**
 * Image sync tab: what is compared, the scan with its preview, and the runs that can be undone.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\MediaSync;

$baza_helper_ms    = MediaSync::settings();
$baza_helper_langs = MediaSync::languages();
$baza_helper_runs  = MediaSync::runs();
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-ms" data-site-tools-section="media-sync" data-site-tools-action="baza_helper_media_sync_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Image sync for translations', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Compares the pictures of an original page with its translations and proposes the ones a translation is missing: in blocks, classic text and Elementor, with the featured image. A picture is the same one when its attachment or its file (without the size suffix) matches, and a picture the translator replaced with their own counts as present. Each missing picture is put at the place that matches the original (the same gap between the same text blocks, the same Elementor element); when the place cannot be told reliably it is only listed. Nothing is written until you tick it and press Apply; before a page is changed a revision and a snapshot are saved, and every run can be undone below. Switch the whole tool off on the Dashboard.', 'baza-helper' ); ?></p>
		<?php if ( ! MediaSync::available() ) : ?>
			<p class="notice notice-warning inline"><span><?php esc_html_e( 'No multilingual plugin that links translations is active. This tool works with Polylang, WPML and any other plugin connected through the baza_helper_translation_driver filter.', 'baza-helper' ); ?></span></p>
		<?php endif; ?>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field(
				'baza_helper_media_sync',
				'source',
				__( 'Take pictures from', 'baza-helper' ),
				$baza_helper_ms['source'],
				'select',
				array( '' => __( 'The default language', 'baza-helper' ) ) + $baza_helper_langs
			);
			baza_helper_site_tool_field( 'baza_helper_media_sync', 'thumbnail', __( 'Also compare the featured image', 'baza-helper' ), $baza_helper_ms['thumbnail'], 'checkbox' );
			?>
			<div class="baza-helper-field">
				<label><?php esc_html_e( 'Post types', 'baza-helper' ); ?></label>
				<div class="baza-helper-field-input">
					<div class="baza-helper-choice-list">
						<?php foreach ( MediaSync::post_types() as $baza_helper_slug => $baza_helper_object ) : ?>
							<div class="baza-helper-choice">
								<label class="baza-helper-choice__label"><input type="checkbox" name="baza_helper_media_sync[post_types][]" value="<?php echo esc_attr( $baza_helper_slug ); ?>"<?php checked( in_array( $baza_helper_slug, $baza_helper_ms['post_types'], true ) ); ?>> <span><?php echo esc_html( $baza_helper_object->labels->name ); ?></span> <code><?php echo esc_html( $baza_helper_slug ); ?></code></label>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</div>
	</div>

	<div class="baza-helper-ui-card baza-helper-ms__scan">
		<h3><?php esc_html_e( 'Proposal', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Scanning only reads. Save the settings above first if you changed them.', 'baza-helper' ); ?></p>
		<p>
			<button type="button" class="bbc-button bbc-button-primary" id="baza-helper-ms-scan" <?php disabled( ! MediaSync::available() ); ?>><?php esc_html_e( 'Scan translations', 'baza-helper' ); ?></button>
			<span id="baza-helper-ms-progress" class="baza-helper-ms__progress" role="status" aria-live="polite"></span>
		</p>
		<div id="baza-helper-ms-results" class="baza-helper-ms__results" hidden></div>
		<div class="baza-helper-ms__bar" id="baza-helper-ms-bar" hidden>
			<button type="button" class="bbc-button bbc-button-primary" id="baza-helper-ms-apply" disabled><?php esc_html_e( 'Apply selected', 'baza-helper' ); ?></button>
		</div>
		<div id="baza-helper-ms-report" class="baza-helper-ms__report" role="status" aria-live="polite" hidden></div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Recent runs', 'baza-helper' ); ?></h3>
		<?php if ( ! $baza_helper_runs ) : ?>
			<p class="description"><?php esc_html_e( 'Nothing applied yet.', 'baza-helper' ); ?></p>
		<?php endif; ?>
		<?php foreach ( $baza_helper_runs as $baza_helper_run ) : ?>
			<?php
			$baza_helper_open = array_filter( (array) $baza_helper_run['posts'], static fn( $p ) => empty( $p['undone'] ) );
			$baza_helper_user = get_userdata( (int) ( $baza_helper_run['user'] ?? 0 ) );
			?>
			<div class="baza-helper-ms__run" data-run="<?php echo esc_attr( $baza_helper_run['id'] ); ?>">
				<div class="baza-helper-ms__runhead">
					<strong><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $baza_helper_run['time'] ) ); ?></strong>
					<?php echo $baza_helper_user ? '<span class="baza-helper-ms__by">' . esc_html( $baza_helper_user->display_name ) . '</span>' : ''; ?>
					<?php if ( $baza_helper_open ) : ?>
						<button type="button" class="bbc-button baza-helper-ms-undo"><?php esc_html_e( 'Undo this run', 'baza-helper' ); ?></button>
					<?php else : ?>
						<em class="baza-helper-ms__by"><?php esc_html_e( 'Undone', 'baza-helper' ); ?></em>
					<?php endif; ?>
				</div>
				<div class="baza-helper-ms__posts">
					<?php foreach ( (array) $baza_helper_run['posts'] as $baza_helper_entry ) : ?>
						<div class="baza-helper-ms__post<?php echo ! empty( $baza_helper_entry['undone'] ) ? ' is-undone' : ''; ?>">
							<div class="baza-helper-ms__posthead">
								<a href="<?php echo esc_url( (string) $baza_helper_entry['edit'] ); ?>"><?php echo esc_html( (string) $baza_helper_entry['title'] ); ?></a>
								<?php if ( ! empty( $baza_helper_entry['lang'] ) ) : ?>
									<code><?php echo esc_html( (string) $baza_helper_entry['lang'] ); ?></code>
								<?php endif; ?>
							</div>
							<ul class="baza-helper-ms__changes">
								<?php foreach ( (array) $baza_helper_entry['changes'] as $baza_helper_change ) : ?>
									<li><span><?php echo esc_html( (string) $baza_helper_change['image'] ); ?></span> <span class="description"><?php echo esc_html( (string) $baza_helper_change['where'] ); ?></span></li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
</div>
