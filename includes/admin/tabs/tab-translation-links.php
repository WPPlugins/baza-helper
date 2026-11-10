<?php
/**
 * Translation links tab: the posts of a type with the translations they are linked to, those without links first.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\TranslationLinks;

$baza_helper_tl_types  = TranslationLinks::active() ? TranslationLinks::types() : array();
$baza_helper_tl_labels = array();
foreach ( $baza_helper_tl_types as $baza_helper_tl_type ) {
	$baza_helper_tl_object                          = get_post_type_object( $baza_helper_tl_type );
	$baza_helper_tl_labels[ $baza_helper_tl_type ] = $baza_helper_tl_object ? $baza_helper_tl_object->labels->name : $baza_helper_tl_type;
}
?>
<div class="baza-helper-landing-admin baza-helper-tl-tab">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Translation links', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Which post is the translation of which. Every language is a chip: filled when the translation exists, dashed when it is missing. Open the sliders next to a post to unlink a wrong translation, link an existing post of another language, or start a missing one. The same panel is in the list of posts and in the editor sidebar.', 'baza-helper' ); ?></p>
		<?php if ( ! $baza_helper_tl_types ) : ?>
			<p class="baza-helper-tl-empty"><?php esc_html_e( 'This needs a multilingual plugin that keeps a post per language (Polylang, WPML) with at least two languages. Plugins that keep all languages inside one post (TranslatePress, Weglot, GTranslate) have nothing to link.', 'baza-helper' ); ?></p>
		<?php else : ?>
			<?php if ( in_array( \BazaHelper\Translate\Content::linker(), array( 'polylang', 'wpml' ), true ) ) : ?>
				<p class="baza-helper-tl-repair">
					<button type="button" class="bbc-button" data-tl-repair><?php esc_html_e( 'Repair broken groups', 'baza-helper' ); ?></button>
					<span class="description"><?php echo 'wpml' === \BazaHelper\Translate\Content::linker() ? esc_html__( 'Clears what WPML left behind: links of posts that were deleted and links with a wrong post type.', 'baza-helper' ) : esc_html__( 'Use it when unlinking one translation unlinked the others too: the groups are put back together from what Polylang still holds.', 'baza-helper' ); ?></span>
					<span class="baza-helper-tl-repair-result" role="status" aria-live="polite" hidden></span>
				</p>
			<?php endif; ?>
			<div
				id="baza-helper-tl-overview"
				class="baza-helper-tl-overview"
				data-types="<?php echo esc_attr( (string) wp_json_encode( $baza_helper_tl_types ) ); ?>"
				data-labels="<?php echo esc_attr( (string) wp_json_encode( $baza_helper_tl_labels ) ); ?>"
				data-type="<?php echo esc_attr( in_array( 'page', $baza_helper_tl_types, true ) ? 'page' : $baza_helper_tl_types[0] ); ?>"
				data-l-problems="<?php esc_attr_e( 'Need attention', 'baza-helper' ); ?>"
				data-l-none="<?php esc_attr_e( 'Not linked', 'baza-helper' ); ?>"
				data-l-partial="<?php esc_attr_e( 'Some languages missing', 'baza-helper' ); ?>"
				data-l-nodefault="<?php echo esc_attr( sprintf( /* translators: %s: language code of the default language. */ __( 'Not linked to %s', 'baza-helper' ), strtoupper( \BazaHelper\Translate\Content::default_language() ) ) ); ?>"
				data-l-full="<?php esc_attr_e( 'All languages linked', 'baza-helper' ); ?>"
				data-l-all="<?php esc_attr_e( 'All', 'baza-helper' ); ?>"
				data-l-empty="<?php esc_attr_e( 'Nothing here: every post is linked.', 'baza-helper' ); ?>"
				data-l-limit="<?php esc_attr_e( 'Only the 2000 latest posts are checked.', 'baza-helper' ); ?>"
			><?php baza_helper_pager( 'tl-overview' ); ?></div>
		<?php endif; ?>
	</div>
</div>
