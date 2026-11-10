<?php
/**
 * HTML sitemap tab: what is listed, and how to put the list into a page.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\HtmlSitemap;

$baza_helper_hs    = HtmlSitemap::settings();
$baza_helper_check = static function ( string $name, string $value, string $label, bool $on ): void {
	echo '<div class="baza-helper-choice"><label class="baza-helper-choice__label"><input type="checkbox" name="baza_helper_html_sitemap[' . esc_attr( $name ) . '][]" value="' . esc_attr( $value ) . '"' . checked( $on, true, false ) . '><span>' . esc_html( $label ) . '</span><code>' . esc_html( $value ) . '</code></label></div>';
};
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-hs" data-site-tools-section="html-sitemap" data-site-tools-action="baza_helper_html_sitemap_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'HTML sitemap', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'One page for visitors that lists the pages, posts, products and categories of the site, grouped by type, with the page tree kept. It helps people find a page, and gives search engines one more way in. Only published, public content without a password is listed. Switch the whole tool off on the Dashboard.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_html_sitemap', 'home', __( 'List the home page first', 'baza-helper' ), $baza_helper_hs['home'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_html_sitemap', 'headings', __( 'A heading above each group', 'baza-helper' ), $baza_helper_hs['headings'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_html_sitemap', 'dates', __( 'Show the date of posts', 'baza-helper' ), $baza_helper_hs['dates'], 'checkbox' );
			baza_helper_site_tool_field(
				'baza_helper_html_sitemap',
				'orderby',
				__( 'Order', 'baza-helper' ),
				$baza_helper_hs['orderby'],
				'select',
				array(
					'title'      => __( 'By title', 'baza-helper' ),
					'date'       => __( 'Newest first', 'baza-helper' ),
					'menu_order' => __( 'By the dragged order (Content order)', 'baza-helper' ),
				)
			);
			baza_helper_site_tool_field( 'baza_helper_html_sitemap', 'exclude', __( 'Leave out these IDs', 'baza-helper' ), $baza_helper_hs['exclude'], 'text', array(), __( 'Post, page or product IDs separated by commas.', 'baza-helper' ) );
			?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Post types', 'baza-helper' ); ?></h3>
		<div class="baza-helper-order-list">
			<?php
			foreach ( HtmlSitemap::post_types() as $baza_helper_slug => $baza_helper_object ) {
				$baza_helper_check( 'post_types', (string) $baza_helper_slug, $baza_helper_object->labels->name, in_array( $baza_helper_slug, $baza_helper_hs['post_types'], true ) );
			}
			?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Categories and other taxonomies', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Only terms that have content are listed.', 'baza-helper' ); ?></p>
		<div class="baza-helper-order-list">
			<?php
			foreach ( HtmlSitemap::taxonomies() as $baza_helper_slug => $baza_helper_object ) {
				$baza_helper_check( 'taxonomies', (string) $baza_helper_slug, $baza_helper_object->labels->name, in_array( $baza_helper_slug, $baza_helper_hs['taxonomies'], true ) );
			}
			?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Put it into a page', 'baza-helper' ); ?></h3>
		<ul class="baza-helper-hs__how">
			<li><?php esc_html_e( 'Shortcode: in a page, a text widget, or the Shortcode widget of a builder', 'baza-helper' ); ?> <code>[baza_helper_html_sitemap]</code></li>
			<li><?php esc_html_e( 'Theme template', 'baza-helper' ); ?> <code>&lt;?php baza_helper_html_sitemap(); ?&gt;</code></li>
		</ul>
		<p><button type="button" class="button" id="baza-helper-hs-create"><?php esc_html_e( 'Create a sitemap page (draft)', 'baza-helper' ); ?></button> <a id="baza-helper-hs-edit" href="#" hidden><?php esc_html_e( 'Open the page', 'baza-helper' ); ?></a></p>
	</div>
</div>
