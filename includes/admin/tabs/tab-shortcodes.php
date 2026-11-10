<?php
/**
 * Shortcode blocker tab: where which shortcodes must not run.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\ShortcodeGuard;

global $shortcode_tags;
$baza_helper_sc          = ShortcodeGuard::settings();
$baza_helper_sc_types    = get_post_types( array( 'public' => true ), 'objects' );
$baza_helper_sc_known    = array_keys( (array) $shortcode_tags );
sort( $baza_helper_sc_known );

/**
 * One rule: a head with the two choices (where, what) and the remove button, and under it the detail of each choice - the post types (a searchable
 * grid, for a site with twenty of them), the post IDs, the shortcodes (chips in the script, a plain comma list without it).
 */
$baza_helper_sc_row = static function ( string $i, array $rule ) use ( $baza_helper_sc_types ): void {
	$scope = $rule['scope'] ?? 'all';
	$mode  = $rule['mode'] ?? 'all';
	$name  = 'baza_helper_shortcodes[rules][' . $i . ']';
	?>
	<div class="baza-helper-sc-rule" data-sc-rule>
		<div class="baza-helper-sc-head">
			<label class="baza-helper-sc-field"><span><?php esc_html_e( 'Where', 'baza-helper' ); ?></span>
				<select name="<?php echo esc_attr( $name ); ?>[scope]" data-sc-scope>
					<option value="all"<?php selected( $scope, 'all' ); ?>><?php esc_html_e( 'Every post and page', 'baza-helper' ); ?></option>
					<option value="type"<?php selected( $scope, 'type' ); ?>><?php esc_html_e( 'Some post types', 'baza-helper' ); ?></option>
					<option value="post"<?php selected( $scope, 'post' ); ?>><?php esc_html_e( 'Some posts, by ID', 'baza-helper' ); ?></option>
				</select>
			</label>
			<label class="baza-helper-sc-field"><span><?php esc_html_e( 'Stop', 'baza-helper' ); ?></span>
				<select name="<?php echo esc_attr( $name ); ?>[mode]" data-sc-mode>
					<option value="all"<?php selected( $mode, 'all' ); ?>><?php esc_html_e( 'All shortcodes', 'baza-helper' ); ?></option>
					<option value="list"<?php selected( $mode, 'list' ); ?>><?php esc_html_e( 'Only these shortcodes', 'baza-helper' ); ?></option>
				</select>
			</label>
			<button type="button" class="bbc-button baza-helper-sc-remove" data-sc-remove aria-label="<?php esc_attr_e( 'Remove this rule', 'baza-helper' ); ?>"><?php esc_html_e( 'Remove', 'baza-helper' ); ?></button>
		</div>

		<div class="baza-helper-sc-types" data-sc-types<?php echo 'type' === $scope ? '' : ' hidden'; ?>>
			<div class="baza-helper-sc-bar">
				<input type="search" class="baza-helper-sc-find" autocomplete="off" placeholder="<?php esc_attr_e( 'Find a post type…', 'baza-helper' ); ?>" aria-label="<?php esc_attr_e( 'Find a post type…', 'baza-helper' ); ?>" data-sc-type-find<?php echo count( $baza_helper_sc_types ) > 8 ? '' : ' hidden'; ?>>
				<?php /* translators: 1: number of post types selected, 2: number of post types. */ ?>
				<span class="baza-helper-sc-count" data-sc-count data-format="<?php echo esc_attr__( '%1$d of %2$d selected', 'baza-helper' ); ?>" aria-live="polite"></span>
				<button type="button" class="baza-helper-sc-link" data-sc-all><?php esc_html_e( 'Select all', 'baza-helper' ); ?></button>
				<button type="button" class="baza-helper-sc-link" data-sc-none><?php esc_html_e( 'Clear', 'baza-helper' ); ?></button>
			</div>
			<div class="baza-helper-sc-grid">
				<?php foreach ( $baza_helper_sc_types as $baza_helper_sc_slug => $baza_helper_sc_type ) : ?>
					<label class="baza-helper-sc-type" data-sc-type-name="<?php echo esc_attr( strtolower( $baza_helper_sc_type->labels->name . ' ' . $baza_helper_sc_slug ) ); ?>">
						<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[types][]" value="<?php echo esc_attr( $baza_helper_sc_slug ); ?>"<?php checked( in_array( $baza_helper_sc_slug, (array) ( $rule['types'] ?? array() ), true ) ); ?>>
						<span class="baza-helper-sc-type-name"><?php echo esc_html( $baza_helper_sc_type->labels->name ); ?></span>
						<code><?php echo esc_html( $baza_helper_sc_slug ); ?></code>
					</label>
				<?php endforeach; ?>
			</div>
		</div>

		<input type="text" class="baza-helper-sc-ids" name="<?php echo esc_attr( $name ); ?>[ids]" value="<?php echo esc_attr( implode( ', ', (array) ( $rule['ids'] ?? array() ) ) ); ?>" placeholder="<?php esc_attr_e( 'Post IDs: 12, 34, 56', 'baza-helper' ); ?>" data-sc-ids<?php echo 'post' === $scope ? '' : ' hidden'; ?>>

		<input type="text" class="baza-helper-sc-tags" name="<?php echo esc_attr( $name ); ?>[tags]" value="<?php echo esc_attr( implode( ', ', (array) ( $rule['tags'] ?? array() ) ) ); ?>" placeholder="<?php esc_attr_e( 'gallery, contact-form-7', 'baza-helper' ); ?>" list="baza-helper-sc-list" autocomplete="off" data-sc-tags<?php echo 'list' === $mode ? '' : ' hidden'; ?>>
	</div>
	<?php
};
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-sc" data-site-tools-section="shortcodes" data-site-tools-action="baza_helper_shortcodes_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Rules', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'A shortcode that is stopped does not run at all: its plugin loads no script and asks the database for nothing. Use it to keep a shortcode out of one page, of a whole post type, or to switch every shortcode off where it causes trouble.', 'baza-helper' ); ?></p>
		<div class="baza-helper-sc-rules" id="baza-helper-sc-rules">
			<?php foreach ( array_values( (array) $baza_helper_sc['rules'] ) as $baza_helper_sc_i => $baza_helper_sc_rule ) { $baza_helper_sc_row( (string) $baza_helper_sc_i, (array) $baza_helper_sc_rule ); } ?>
		</div>
		<p class="baza-helper-sc-empty" id="baza-helper-sc-empty"<?php echo $baza_helper_sc['rules'] ? ' hidden' : ''; ?>><?php esc_html_e( 'No rules yet: every shortcode runs everywhere.', 'baza-helper' ); ?></p>
		<p><button type="button" class="bbc-button" id="baza-helper-sc-add"><?php esc_html_e( 'Add a rule', 'baza-helper' ); ?></button></p>
		<datalist id="baza-helper-sc-list"><?php foreach ( $baza_helper_sc_known as $baza_helper_sc_tag ) { echo '<option value="' . esc_attr( $baza_helper_sc_tag ) . '"></option>'; } ?></datalist>
		<template id="baza-helper-sc-template"><?php $baza_helper_sc_row( '__i__', array() ); ?></template>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'What is shown instead', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_shortcodes', 'leave_text', __( 'Leave the shortcode text on the page, as typed (otherwise nothing is shown)', 'baza-helper' ), $baza_helper_sc['leave_text'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_shortcodes', 'everywhere', __( 'Also stop shortcodes outside the content (widgets, builder elements) on those pages', 'baza-helper' ), $baza_helper_sc['everywhere'], 'checkbox', array(), __( 'By default a rule covers what is printed through the post\'s own content. With this on it covers the whole page of a rule\'s post.', 'baza-helper' ) );
			?>
		</div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Shortcodes on this site', 'baza-helper' ); ?></h3>
		<p class="description"><?php echo esc_html( sprintf( /* translators: %d: number of shortcodes. */ _n( '%d shortcode is registered right now.', '%d shortcodes are registered right now.', count( $baza_helper_sc_known ), 'baza-helper' ), count( $baza_helper_sc_known ) ) ); ?></p>
		<div class="baza-helper-fields">
			<div class="baza-helper-field">
				<label for="baza-helper-sc-search"><?php esc_html_e( 'Search', 'baza-helper' ); ?></label>
				<div class="baza-helper-field-input"><input type="search" id="baza-helper-sc-search" autocomplete="off" placeholder="<?php esc_attr_e( 'Part of a shortcode name…', 'baza-helper' ); ?>" data-sc-search></div>
			</div>
		</div>
		<p class="description" id="baza-helper-sc-found" role="status" data-none="<?php echo esc_attr__( 'No shortcode matches.', 'baza-helper' ); ?>" hidden></p>
		<p class="baza-helper-sc-known" id="baza-helper-sc-known"><?php foreach ( $baza_helper_sc_known as $baza_helper_sc_tag ) { echo '<button type="button" class="baza-helper-sc-code" data-sc-code="' . esc_attr( $baza_helper_sc_tag ) . '"><code>' . esc_html( $baza_helper_sc_tag ) . '</code></button> '; } ?></p>
	</div>
</div>
