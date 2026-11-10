<?php
/**
 * Order tab: which post types and taxonomies can be dragged into order.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\Order;

$baza_helper_order = Order::settings();
$baza_helper_check = static function ( string $name, string $value, string $label, bool $on, string $reset_kind ): void {
	echo '<div class="baza-helper-choice"><label class="baza-helper-choice__label"><input type="checkbox" name="baza_helper_order[' . esc_attr( $name ) . '][]" value="' . esc_attr( $value ) . '"' . checked( $on, true, false ) . '><span>' . esc_html( $label ) . '</span><code>' . esc_html( $value ) . '</code></label>';
	if ( $on ) {
		echo '<button type="button" class="baza-helper-link baza-helper-order-reset" data-kind="' . esc_attr( $reset_kind ) . '" data-key="' . esc_attr( $value ) . '">' . esc_html__( 'Reset order', 'baza-helper' ) . '</button>';
	}
	echo '</div>';
};
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-order" data-site-tools-section="order" data-site-tools-action="baza_helper_order_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Content order', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Drag posts, pages, products, categories, tags and other terms into the order you want, right in their lists in the admin. The order is used on the site wherever a list does not ask for an order of its own (the blog, archives, category widgets, menus, blocks). Switch the whole tool off on the Dashboard.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_order', 'admin', __( 'Let me drag rows in the admin lists', 'baza-helper' ), $baza_helper_order['admin'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_order', 'front', __( 'Use the order on the site', 'baza-helper' ), $baza_helper_order['front'], 'checkbox' );
			?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Post types', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Pick the types whose list can be dragged. Posts are shown by the dragged order first, then by date.', 'baza-helper' ); ?></p>
		<div class="baza-helper-order-list">
			<?php
			foreach ( Order::post_types() as $baza_helper_slug => $baza_helper_object ) {
				$baza_helper_check( 'post_types', (string) $baza_helper_slug, $baza_helper_object->labels->name, in_array( $baza_helper_slug, $baza_helper_order['post_types'], true ), 'post' );
			}
			?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Categories, tags and other taxonomies', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Pick the taxonomies whose terms can be dragged. Terms you add later go to the end.', 'baza-helper' ); ?></p>
		<div class="baza-helper-order-list">
			<?php
			foreach ( Order::taxonomies() as $baza_helper_slug => $baza_helper_object ) {
				$baza_helper_check( 'taxonomies', (string) $baza_helper_slug, $baza_helper_object->labels->name, in_array( $baza_helper_slug, $baza_helper_order['taxonomies'], true ), 'term' );
			}
			?>
		</div>
	</div>
</div>
