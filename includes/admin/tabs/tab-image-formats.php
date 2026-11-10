<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
\BazaHelper\ImageFormats\Admin::render();
?>
<div class="baza-helper-landing-admin baza-helper-site-tools">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'From the command line', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'The generator has its own WP-CLI command: the same job as above, run in the terminal with a progress bar and no browser or cron needed. Useful for large libraries and deploy scripts.', 'baza-helper' ); ?></p>
		<p><code>wp baza-helper images generate</code> <?php esc_html_e( 'converts the whole library (safe to run again).', 'baza-helper' ); ?></p>
		<p><code>wp baza-helper images generate --enable</code> <?php esc_html_e( 'turns the image manager on first, then converts the library.', 'baza-helper' ); ?></p>
		<p><code>wp baza-helper images generate --retry</code> <?php esc_html_e( 'redoes only the files that failed.', 'baza-helper' ); ?></p>
		<p><code>wp baza-helper images status</code> <?php esc_html_e( 'shows the job, the savings and which formats this server can encode.', 'baza-helper' ); ?></p>
		<p><code>wp baza-helper images pause</code> / <code>cancel</code></p>
	</div>
</div>
<?php
