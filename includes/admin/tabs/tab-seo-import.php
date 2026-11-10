<?php
/**
 * SEO import tab: bring the SEO texts saved by Yoast SEO, Rank Math or SEOPress into Baza Helper.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$baza_helper_si_text = array(
	'none'      => __( 'No SEO data of other plugins was found in this site.', 'baza-helper' ),
	/* translators: %d: number of posts. */
	'posts'     => __( '%d posts with SEO data', 'baza-helper' ),
	/* translators: %d: number of posts (one). */
	'posts1'    => __( '%d post with SEO data', 'baza-helper' ),
	'active'    => __( 'active now', 'baza-helper' ),
	'preview'   => __( 'Preview', 'baza-helper' ),
	/* translators: %d: number of posts. */
	'import'    => __( 'Import %d posts', 'baza-helper' ),
	/* translators: %d: number of posts (one). */
	'import1'   => __( 'Import %d post', 'baza-helper' ),
	'working'   => __( 'Importing…', 'baza-helper' ),
	/* translators: 1: posts imported, 2: posts left as they were. */
	'finished'  => __( 'Imported %1$d posts; %2$d were left as they were.', 'baza-helper' ),
	'previewed' => __( 'The first posts as they would be saved (nothing was changed):', 'baza-helper' ),
	'noindex'   => __( 'noindex', 'baza-helper' ),
	'failed'    => __( 'The request failed.', 'baza-helper' ),
);
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-sr baza-helper-si" data-i18n="<?php echo esc_attr( (string) wp_json_encode( $baza_helper_si_text ) ); ?>">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Import from other SEO plugins', 'baza-helper' ); ?></h3>
		<p class="description"><?php /* translators: %%title%% and %sitename% are the variables of the other SEO plugins, not placeholders. */ esc_html_e( 'Copies the title, description, focus keyword, canonical address, robots flags and social texts that Yoast SEO, Rank Math or SEOPress saved for each post into Baza Helper, so that plugin can be switched off. Nothing is removed from the other plugin. Its variables (like %%title%% or %sitename%) are turned into real text.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php baza_helper_site_tool_field( 'baza_helper_seoimport', 'only_empty', __( 'Only fill empty fields (keep what is already written here)', 'baza-helper' ), 1, 'checkbox' ); ?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Found in this site', 'baza-helper' ); ?></h3>
		<p class="baza-helper-sr-status" id="baza-helper-si-status" role="status"><?php esc_html_e( 'Loading…', 'baza-helper' ); ?></p>
		<ul class="baza-helper-sr-list" id="baza-helper-si-sources"></ul>
	</div>
	<div class="baza-helper-ui-card" id="baza-helper-si-preview-card" hidden>
		<p class="baza-helper-sr-status" id="baza-helper-si-preview-title"></p>
		<ul class="baza-helper-sr-list" id="baza-helper-si-preview"></ul>
	</div>
</div>
