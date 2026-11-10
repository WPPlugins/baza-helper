<?php
/**
 * Duplicate tab: where the action appears and what a copy keeps.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\Duplicate;

$baza_helper_dup     = Duplicate::settings();
$baza_helper_dup_set = 'baza_helper_duplicate';
$baza_helper_dup_on  = static function ( string $key ): bool {
	return ! empty( Duplicate::settings()[ $key ] );
};
$baza_helper_dup_pick = static function ( string $name, string $value, string $label, bool $on ): void {
	echo '<div class="baza-helper-choice"><label class="baza-helper-choice__label"><input type="checkbox" name="baza_helper_duplicate[' . esc_attr( $name ) . '][]" value="' . esc_attr( $value ) . '"' . checked( $on, true, false ) . '><span>' . esc_html( $label ) . '</span><code>' . esc_html( $value ) . '</code></label></div>';
};
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-duplicate" data-site-tools-section="duplicate" data-site-tools-action="baza_helper_duplicate_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Duplicate', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Adds Duplicate to the lists of posts, pages, products, templates and terms (under the title and as a bulk action), to the editor and to the admin bar. A copy keeps the content, the terms, the picture and the custom fields. Switch the whole tool off on the Dashboard.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( $baza_helper_dup_set, 'suffix', __( 'Added to the title of the copy', 'baza-helper' ), Duplicate::suffix(), 'text', array(), __( 'Leave it empty to keep the title as it is. The address of the copy always gets "-copy" when this is not empty.', 'baza-helper' ) );
			baza_helper_site_tool_field(
				$baza_helper_dup_set,
				'status',
				__( 'Status of the copy', 'baza-helper' ),
				$baza_helper_dup['status'],
				'select',
				array(
					'draft'   => __( 'Draft', 'baza-helper' ),
					'pending' => __( 'Pending review', 'baza-helper' ),
					'same'    => __( 'Same as the original', 'baza-helper' ),
				),
				__( 'A user who may not publish always gets a pending copy.', 'baza-helper' )
			);
			baza_helper_site_tool_field(
				$baza_helper_dup_set,
				'author',
				__( 'Author of the copy', 'baza-helper' ),
				$baza_helper_dup['author'],
				'select',
				array(
					'current' => __( 'The user who duplicates', 'baza-helper' ),
					'same'    => __( 'Same as the original', 'baza-helper' ),
				)
			);
			baza_helper_site_tool_field(
				$baza_helper_dup_set,
				'date',
				__( 'Date of the copy', 'baza-helper' ),
				$baza_helper_dup['date'],
				'select',
				array(
					'now'  => __( 'Now', 'baza-helper' ),
					'same' => __( 'Same as the original', 'baza-helper' ),
				)
			);
			baza_helper_site_tool_field(
				$baza_helper_dup_set,
				'open',
				__( 'After one copy', 'baza-helper' ),
				$baza_helper_dup['open'],
				'select',
				array(
					'editor' => __( 'Open the copy in the editor', 'baza-helper' ),
					'list'   => __( 'Stay in the list', 'baza-helper' ),
				)
			);
			baza_helper_site_tool_field(
				$baza_helper_dup_set,
				'capability',
				__( 'Who may duplicate', 'baza-helper' ),
				$baza_helper_dup['capability'],
				'select',
				array(
					''                  => __( 'Everyone who can create and edit this kind of item', 'baza-helper' ),
					'publish_posts'     => __( 'Users who can publish', 'baza-helper' ),
					'edit_others_posts' => __( 'Editors and above', 'baza-helper' ),
					'manage_options'    => __( 'Administrators only', 'baza-helper' ),
				),
				__( 'On top of the rights of the item: to copy a post the user must be able to create posts of its type and edit the original; to copy a term, to edit the terms of its taxonomy.', 'baza-helper' )
			);
			?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'What a copy keeps', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Always copied: title, content, excerpt, parent, order, template, format, password, comment settings, featured image and every term. Never copied: the editing lock, old addresses, view counters and the comments of the original.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( $baza_helper_dup_set, 'copy_meta', __( 'Copy custom fields', 'baza-helper' ), $baza_helper_dup_on( 'copy_meta' ), 'checkbox', array(), __( 'Page builder data (Elementor), ACF fields, SEO fields and WooCommerce product data. Serialized and JSON values are copied as they are.', 'baza-helper' ) );
			baza_helper_site_tool_field( $baza_helper_dup_set, 'skip_meta', __( 'Custom fields to leave out', 'baza-helper' ), $baza_helper_dup['skip_meta'], 'textarea', array(), __( 'One key per line; a key may end in * (for example <code>_my_counter_*</code>). These come on top of the built-in list.', 'baza-helper' ) );
			baza_helper_site_tool_field( $baza_helper_dup_set, 'children', __( 'Copy child pages and child terms too', 'baza-helper' ), $baza_helper_dup_on( 'children' ), 'checkbox', array(), __( 'The whole branch is copied with its structure.', 'baza-helper' ) );
			baza_helper_site_tool_field(
				$baza_helper_dup_set,
				'attachments',
				__( 'Files uploaded to the post', 'baza-helper' ),
				$baza_helper_dup['attachments'],
				'select',
				array(
					'link'    => __( 'The copy uses the same files (nothing is added to the media library)', 'baza-helper' ),
					'records' => __( 'Add library entries for the copy, still pointing at the same files', 'baza-helper' ),
				),
				__( 'No file is ever copied on the disk.', 'baza-helper' )
			);
			baza_helper_site_tool_field( $baza_helper_dup_set, 'translations', __( 'Copy the translations too', 'baza-helper' ), $baza_helper_dup_on( 'translations' ), 'checkbox', array(), __( 'Polylang: the copy keeps the language of the original and, with this on, the translations are copied and tied together in a new group. Without it the copy is in no translation group.', 'baza-helper' ) );
			baza_helper_site_tool_field(
				$baza_helper_dup_set,
				'sku',
				__( 'SKU of a copied product', 'baza-helper' ),
				$baza_helper_dup['sku'],
				'select',
				array(
					'clear'  => __( 'Empty (variations are always emptied)', 'baza-helper' ),
					'suffix' => __( 'The SKU with "-copy" added', 'baza-helper' ),
				),
				__( 'WooCommerce needs a SKU to be unique.', 'baza-helper' )
			);
			baza_helper_site_tool_field( $baza_helper_dup_set, 'stock', __( 'Copy the stock of a product', 'baza-helper' ), $baza_helper_dup_on( 'stock' ), 'checkbox', array(), __( 'Off: a product that manages stock starts with 0 in stock.', 'baza-helper' ) );
			?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Post types', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Where Duplicate is offered.', 'baza-helper' ); ?></p>
		<div class="baza-helper-choice-list">
			<?php
			$baza_helper_dup_types = Duplicate::enabled_post_types();
			foreach ( Duplicate::post_types() as $baza_helper_slug => $baza_helper_object ) {
				$baza_helper_dup_pick( 'post_types', (string) $baza_helper_slug, $baza_helper_object->labels->name, in_array( $baza_helper_slug, $baza_helper_dup_types, true ) );
			}
			?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Categories, tags and other taxonomies', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'A copy of a term keeps its description, parent and term fields (for example the category picture of WooCommerce) and goes to the end of the Content order list.', 'baza-helper' ); ?></p>
		<div class="baza-helper-choice-list">
			<?php
			$baza_helper_dup_taxes = Duplicate::enabled_taxonomies();
			foreach ( Duplicate::taxonomies() as $baza_helper_slug => $baza_helper_object ) {
				$baza_helper_dup_pick( 'taxonomies', (string) $baza_helper_slug, $baza_helper_object->labels->name, in_array( $baza_helper_slug, $baza_helper_dup_taxes, true ) );
			}
			?>
		</div>
	</div>
</div>
