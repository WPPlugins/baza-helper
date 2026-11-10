<?php
/**
 * Find and replace tab: search an exact text, see every place, leave out what should stay, replace.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\SearchReplace;

$baza_helper_sr_last = SearchReplace::last();
$baza_helper_sr_text = array(
	'scanning'  => __( 'Loading…', 'baza-helper' ),
	/* translators: 1: places found, 2: items. */
	'found'     => __( '%1$d places in %2$d items.', 'baza-helper' ),
	'none'      => __( 'Nothing found.', 'baza-helper' ),
	'capped'    => __( 'Showing the first results only: narrow the search to see the rest.', 'baza-helper' ),
	/* translators: %d: number of places. */
	'replace'   => __( 'Replace selected (%d)', 'baza-helper' ),
	/* translators: %d: number of items. */
	'confirm'   => __( 'Replace in %d selected items? You can undo the last replacement here, and posts keep a revision.', 'baza-helper' ),
	'undoAsk'   => __( 'Put back what the last replacement changed?', 'baza-helper' ),
	'failed'    => __( 'The request failed.', 'baza-helper' ),
	'times'     => __( '×', 'baza-helper' ),
);
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-sr" data-i18n="<?php echo esc_attr( (string) wp_json_encode( $baza_helper_sr_text ) ); ?>">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Find and replace', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Looks for an exact text in your content and shows every place it is found, with the words around it. Nothing changes until you press Replace; any place can be left out first. Serialized values and JSON (Elementor) are rewritten safely. Make a backup before a large replacement.', 'baza-helper' ); ?></p>
		<div class="baza-helper-sr-form">
			<label><span><?php esc_html_e( 'Find', 'baza-helper' ); ?></span><input type="text" id="baza-helper-sr-search" autocomplete="off"></label>
			<label><span><?php esc_html_e( 'Replace with', 'baza-helper' ); ?></span><input type="text" id="baza-helper-sr-replace" autocomplete="off"></label>
			<div class="baza-helper-sr-options">
				<label><input type="checkbox" id="baza-helper-sr-posts" checked> <?php esc_html_e( 'Posts and pages (text, titles, excerpts)', 'baza-helper' ); ?></label>
				<label><input type="checkbox" id="baza-helper-sr-meta" checked> <?php esc_html_e( 'Custom fields (Elementor, Carbon Fields, ACF)', 'baza-helper' ); ?></label>
				<label><input type="checkbox" id="baza-helper-sr-options"> <?php esc_html_e( 'Settings of the site and plugins (options)', 'baza-helper' ); ?></label>
				<label><input type="checkbox" id="baza-helper-sr-case"> <?php esc_html_e( 'Match the case', 'baza-helper' ); ?></label>
			</div>
			<div class="baza-helper-sr-actions">
				<button type="button" class="bbc-button bbc-button-primary" id="baza-helper-sr-scan"><?php esc_html_e( 'Look for it', 'baza-helper' ); ?></button>
				<button type="button" class="bbc-button" id="baza-helper-sr-undo"<?php echo $baza_helper_sr_last ? '' : ' hidden'; ?>><?php esc_html_e( 'Undo the last replacement', 'baza-helper' ); ?></button>
			</div>
		</div>
	</div>

	<div class="baza-helper-ui-card" id="baza-helper-sr-results" hidden>
		<div class="baza-helper-sr-summary">
			<p class="baza-helper-sr-status" id="baza-helper-sr-status" role="status"></p>
			<div class="baza-helper-sr-tools">
				<button type="button" class="bbc-button" id="baza-helper-sr-all"><?php esc_html_e( 'Select all', 'baza-helper' ); ?></button>
				<button type="button" class="bbc-button" id="baza-helper-sr-nothing"><?php esc_html_e( 'Select none', 'baza-helper' ); ?></button>
				<button type="button" class="bbc-button bbc-button-primary" id="baza-helper-sr-apply" disabled></button>
			</div>
		</div>
		<ul class="baza-helper-sr-list" id="baza-helper-sr-list"></ul>
	</div>
</div>
