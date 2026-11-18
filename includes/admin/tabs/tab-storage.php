<?php
/**
 * Data and storage tab: what the plugin keeps in the database, how much, for how long, and a way to clear it. One card for every store that can grow
 * (includes/storage/storage.php: the stores register themselves), the numbers come when the tab is shown.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$baza_helper_sources  = \BazaHelper\Storage::sources();
$baza_helper_settings = \BazaHelper\Storage::settings();
$baza_helper_own      = array_filter( $baza_helper_sources, static fn( $baza_helper_source ) => empty( $baza_helper_source['readonly'] ) );
$baza_helper_other    = array_filter( $baza_helper_sources, static fn( $baza_helper_source ) => ! empty( $baza_helper_source['readonly'] ) );
?>
<div class="baza-helper-landing-admin baza-helper-site-tools" data-site-tools-section="storage" data-site-tools-action="baza_helper_storage_save" data-baza-storage>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'What the plugin keeps', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Everything here grows while the site is visited. Each store has a period or a limit, and the oldest data goes every day; set them to fit the site, or clear a store by hand. The numbers are counted when this tab opens.', 'baza-helper' ); ?></p>
		<p class="baza-helper-storage-total" data-storage-total aria-live="polite"></p>
	</div>

	<?php foreach ( $baza_helper_own as $baza_helper_key => $baza_helper_source ) : ?>
		<div class="baza-helper-ui-card" data-storage-card="<?php echo esc_attr( (string) $baza_helper_key ); ?>">
			<h3><?php echo esc_html( (string) $baza_helper_source['title'] ); ?></h3>
			<p class="description"><?php echo esc_html( (string) ( $baza_helper_source['text'] ?? '' ) ); ?></p>
			<p class="baza-helper-storage-stat" data-storage-stat="<?php echo esc_attr( (string) $baza_helper_key ); ?>" aria-live="polite"></p>
			<?php if ( ! empty( $baza_helper_source['fields'] ) ) : ?>
				<div class="baza-helper-fields">
					<?php
					foreach ( (array) $baza_helper_source['fields'] as $baza_helper_field_key => $baza_helper_field ) {
						baza_helper_site_tool_field( 'baza_helper_storage', (string) $baza_helper_field_key, (string) $baza_helper_field['label'], (int) ( $baza_helper_settings[ $baza_helper_field_key ] ?? $baza_helper_field['default'] ), 'number', array(), (string) ( $baza_helper_field['help'] ?? '' ) );
					}
					?>
				</div>
			<?php endif; ?>
			<?php if ( ! empty( $baza_helper_source['clear_label'] ) ) : ?>
				<div class="baza-helper-storage-actions">
					<button type="button" class="bbc-button" data-storage-clear="<?php echo esc_attr( (string) $baza_helper_key ); ?>" data-storage-confirm="<?php echo esc_attr( (string) ( $baza_helper_source['confirm'] ?? '' ) ); ?>" disabled><?php echo esc_html( (string) $baza_helper_source['clear_label'] ); ?></button>
				</div>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>

	<?php if ( $baza_helper_other ) : ?>
		<div class="baza-helper-ui-card">
			<h3><?php esc_html_e( 'Kept elsewhere', 'baza-helper' ); ?></h3>
			<p class="description"><?php esc_html_e( 'These stores have their own screen and their own period; they are shown here so that nothing is missing from the total.', 'baza-helper' ); ?></p>
			<ul class="baza-helper-storage-list">
				<?php foreach ( $baza_helper_other as $baza_helper_key => $baza_helper_source ) : ?>
					<li>
						<div class="baza-helper-storage-what">
							<strong><?php echo esc_html( (string) $baza_helper_source['title'] ); ?></strong>
							<span><?php echo esc_html( (string) ( $baza_helper_source['note'] ?? '' ) ); ?></span>
						</div>
						<span class="baza-helper-storage-stat" data-storage-stat="<?php echo esc_attr( (string) $baza_helper_key ); ?>"></span>
						<?php if ( ! empty( $baza_helper_source['link'] ) ) : ?>
							<a href="<?php echo esc_url( (string) $baza_helper_source['link'] ); ?>"><?php esc_html_e( 'Open', 'baza-helper' ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>
</div>
