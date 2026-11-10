<?php
/**
 * Helpers for WooCommerce: each is one checkbox on the Helpers tab (all off by default, and only offered while WooCommerce is active) and a few
 * lines of hooks here. A helper that is off changes nothing: the hooks are attached always, and every one asks `Helpers::enabled()` when it runs.
 *
 * Ids: `woo-assets-only`, `woo-no-fragments`, `woo-sync-translations`, `woo-autocomplete-virtual`, `woo-stock-last`, `woo-empty-cart-shop`,
 * `woo-direct-checkout`, `woo-no-ads`, `woo-clean`, `woo-image-alt`.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class WooHelpers {

	public const CLEAN_HOOK = 'baza_helper_woo_clean';

	/** @var bool Set while the stock and price of a translation are being written, so that the write does not start another sync. */
	private static $syncing = false;

	public static function boot(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'assets_only' ), 99 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'no_fragments' ), 100 );
		add_action( 'woocommerce_product_set_stock', array( self::class, 'sync_stock' ) );
		add_action( 'woocommerce_variation_set_stock', array( self::class, 'sync_stock' ) );
		add_action( 'woocommerce_update_product', array( self::class, 'sync_prices' ), 20 );
		add_filter( 'woocommerce_payment_complete_order_status', array( self::class, 'complete_status' ), 20, 2 );
		add_filter( 'posts_clauses', array( self::class, 'stock_last' ), 20, 2 );
		add_action( 'template_redirect', array( self::class, 'empty_cart' ) );
		add_filter( 'woocommerce_add_to_cart_redirect', array( self::class, 'direct_checkout' ), 20 );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( self::class, 'direct_checkout_link' ), 20 );
		add_filter( 'woocommerce_allow_marketplace_suggestions', array( self::class, 'no_suggestions' ), 20 );
		add_filter( 'woocommerce_admin_features', array( self::class, 'admin_features' ), 20 );
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( self::CLEAN_HOOK, array( self::class, 'clean' ) );
		add_filter( 'wp_get_attachment_image_attributes', array( self::class, 'image_alt' ), 20, 2 );
	}

	/** One row per helper for `Helpers::all()`. */
	public static function rows(): array {
		$woo = class_exists( 'WooCommerce' );

		return array(
			'woo-assets-only'          => array(
				'title'     => __( 'WooCommerce files only where they are needed', 'baza-helper' ),
				'text'      => __( 'The styles and scripts of WooCommerce are loaded on the shop, product, cart, checkout and account pages, and on a page that holds a product shortcode or block. Everywhere else they are left out, so the other pages load faster. Check the pages that show products in a special way.', 'baza-helper' ),
				'available' => $woo,
				'default'   => 0,
			),
			'woo-no-fragments'         => array(
				'title'     => __( 'No cart fragments request', 'baza-helper' ),
				'text'      => __( 'WooCommerce asks the server for the contents of the mini cart on every page. With this on the request is made only on the cart and checkout pages. Leave it off if your site shows a mini cart in the header.', 'baza-helper' ),
				'available' => $woo,
				'default'   => 0,
			),
			'woo-sync-translations'    => array(
				'title'     => __( 'Stock and price in every language', 'baza-helper' ),
				'text'      => __( 'In a shop with translated products, a change of the stock, the price or the sale price of a product is copied to its translations (Polylang and WPML), so a sale in one language does not sell what is gone in another.', 'baza-helper' ),
				'available' => $woo,
				'default'   => 0,
			),
			'woo-autocomplete-virtual' => array(
				'title'     => __( 'Complete virtual orders at once', 'baza-helper' ),
				'text'      => __( 'An order whose products are all virtual and downloadable (a file, a course) is marked completed as soon as it is paid, so the customer gets the download without waiting for you. Orders with a physical product are not touched.', 'baza-helper' ),
				'available' => $woo,
				'default'   => 0,
			),
			'woo-stock-last'           => array(
				'title'     => __( 'Out of stock products last', 'baza-helper' ),
				'text'      => __( 'In the shop and in the categories the products that are out of stock go to the end of the list, in whatever order the list is sorted.', 'baza-helper' ),
				'available' => $woo,
				'default'   => 0,
			),
			'woo-empty-cart-shop'      => array(
				'title'     => __( 'Empty cart goes to the shop', 'baza-helper' ),
				'text'      => __( 'A visitor who opens an empty cart is taken to the shop page instead of seeing a dead end.', 'baza-helper' ),
				'available' => $woo,
				'default'   => 0,
			),
			'woo-direct-checkout'      => array(
				'title'     => __( 'Buy goes straight to the checkout', 'baza-helper' ),
				'text'      => __( 'After a product is added to the cart the visitor is taken to the checkout, without the cart page in between. Good for a shop that sells a few products.', 'baza-helper' ),
				'available' => $woo,
				'default'   => 0,
			),
			'woo-no-ads'               => array(
				'title'     => __( 'No WooCommerce promotions in the admin', 'baza-helper' ),
				'text'      => __( 'Switches off the marketplace suggestions, the marketing hub, the extension offers and the payment suggestions in the admin. Orders, products and the reports stay.', 'baza-helper' ),
				'available' => $woo,
				'default'   => 0,
			),
			'woo-clean'                => array(
				'title'     => __( 'Daily WooCommerce cleanup', 'baza-helper' ),
				'text'      => __( 'Once a day removes the expired customer sessions and the old WooCommerce log files (older than 30 days), which otherwise pile up on a busy shop.', 'baza-helper' ),
				'available' => $woo,
				'default'   => 0,
			),
			'woo-image-alt'            => array(
				'title'     => __( 'Product picture alt from the product name', 'baza-helper' ),
				'text'      => __( 'A picture of a product that has no alt text gets the name of the product as its alt text on the page. The picture in the media library is not changed.', 'baza-helper' ),
				'available' => $woo,
				'default'   => 0,
			),
		);
	}

	private static function on( string $id ): bool {
		return class_exists( '\\BazaHelper\\Helpers' ) && Helpers::enabled( $id );
	}

	// ── Files only where needed, no cart fragments ──────────────────────────

	public static function assets_only(): void {
		if ( ! self::on( 'woo-assets-only' ) || is_admin() || ! function_exists( 'is_woocommerce' ) ) {
			return;
		}
		if ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() ) {
			return;
		}
		$post = is_singular() ? get_post() : null;
		if ( $post && ( false !== strpos( $post->post_content, '[product' ) || false !== strpos( $post->post_content, '[woocommerce' ) || false !== strpos( $post->post_content, 'wp:woocommerce/' ) || false !== strpos( $post->post_content, '[add_to_cart' ) ) ) {
			return;
		}
		if ( (bool) apply_filters( 'baza_helper_woo_assets_keep', false ) ) {
			return;
		}
		foreach ( array( 'woocommerce-general', 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-inline', 'wc-blocks-style', 'wc-blocks-vendors-style', 'wc-blocks-packages-style' ) as $handle ) {
			wp_dequeue_style( $handle );
		}
		foreach ( array( 'wc-add-to-cart', 'woocommerce', 'wc-cart-fragments', 'sourcebuster-js', 'wc-order-attribution', 'jquery-blockui', 'js-cookie' ) as $handle ) {
			wp_dequeue_script( $handle );
		}
	}

	public static function no_fragments(): void {
		if ( self::on( 'woo-no-fragments' ) && ! is_admin() && function_exists( 'is_cart' ) && ! is_cart() && ! is_checkout() ) {
			wp_dequeue_script( 'wc-cart-fragments' );
			wp_deregister_script( 'wc-cart-fragments' );
		}
	}

	// ── Stock and price in every language ───────────────────────────────────

	/** @return int[] The translations of a product (not the product itself). */
	private static function translations( int $id ): array {
		if ( ! class_exists( '\\BazaHelper\\Translate\\Content' ) ) {
			return array();
		}
		$ids = array_map( 'intval', array_values( array_filter( Translate\Content::translations( $id ) ) ) );

		return array_values( array_diff( $ids, array( $id ) ) );
	}

	/** @param mixed $product A product or variation whose stock changed. */
	public static function sync_stock( $product ): void {
		if ( self::$syncing || ! self::on( 'woo-sync-translations' ) || ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return;
		}
		$id = (int) $product->get_id();
		self::$syncing = true;
		foreach ( self::translations( $id ) as $other ) {
			update_post_meta( $other, '_stock', $product->get_stock_quantity() );
			update_post_meta( $other, '_stock_status', $product->get_stock_status() );
			update_post_meta( $other, '_manage_stock', $product->get_manage_stock() ? 'yes' : 'no' );
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $other );
			}
		}
		self::$syncing = false;
	}

	public static function sync_prices( $id ): void {
		if ( self::$syncing || ! self::on( 'woo-sync-translations' ) ) {
			return;
		}
		$id = (int) $id;
		self::$syncing = true;
		foreach ( self::translations( $id ) as $other ) {
			foreach ( array( '_regular_price', '_sale_price', '_price', '_sale_price_dates_from', '_sale_price_dates_to' ) as $key ) {
				update_post_meta( $other, $key, get_post_meta( $id, $key, true ) );
			}
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $other );
			}
		}
		self::$syncing = false;
	}

	// ── Orders and the cart ─────────────────────────────────────────────────

	/**
	 * @param mixed $status The status a paid order gets.
	 * @param mixed $order_id The order.
	 * @return mixed
	 */
	public static function complete_status( $status, $order_id ) {
		if ( ! self::on( 'woo-autocomplete-virtual' ) || ! function_exists( 'wc_get_order' ) || 'processing' !== $status ) {
			return $status;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->get_items() ) {
			return $status;
		}
		foreach ( $order->get_items() as $item ) {
			$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
			if ( ! $product || ! $product->is_virtual() || ! $product->is_downloadable() ) {
				return $status;
			}
		}

		return 'completed';
	}

	public static function empty_cart(): void {
		if ( ! self::on( 'woo-empty-cart-shop' ) || ! function_exists( 'is_cart' ) || ! is_cart() || is_wc_endpoint_url() || ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->cart->is_empty() ) {
			return;
		}
		wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
		exit;
	}

	/** @param mixed $url Where the visitor goes after adding a product. @return mixed */
	public static function direct_checkout( $url ) {
		return self::on( 'woo-direct-checkout' ) && function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : $url;
	}

	/** @param mixed $html The add to cart link of the shop list. @return mixed */
	public static function direct_checkout_link( $html ) {
		// The shop list adds by Ajax and stays on the page; with this helper on the link behaves as a normal link to the checkout flow.
		if ( self::on( 'woo-direct-checkout' ) && is_string( $html ) ) {
			return str_replace( 'ajax_add_to_cart', '', $html );
		}

		return $html;
	}

	/** Out of stock products to the end of the shop and category lists. @param mixed $clauses The query parts. @param mixed $query The query. @return mixed */
	public static function stock_last( $clauses, $query ) {
		global $wpdb;
		if ( ! self::on( 'woo-stock-last' ) || is_admin() || ! $query instanceof \WP_Query || ! $query->is_main_query() || ! is_array( $clauses )
			|| ! ( $query->is_post_type_archive( 'product' ) || $query->is_tax( get_object_taxonomies( 'product' ) ) ) ) {
			return $clauses;
		}
		$clauses['join']   = ( $clauses['join'] ?? '' ) . " LEFT JOIN {$wpdb->postmeta} AS baza_stock ON ( baza_stock.post_id = {$wpdb->posts}.ID AND baza_stock.meta_key = '_stock_status' )";
		$clauses['orderby'] = "( baza_stock.meta_value = 'outofstock' ) ASC" . ( ! empty( $clauses['orderby'] ) ? ', ' . $clauses['orderby'] : '' );

		return $clauses;
	}

	// ── Admin promotions ────────────────────────────────────────────────────

	/** @param mixed $allowed Whether WooCommerce may show suggestions. @return mixed */
	public static function no_suggestions( $allowed ) {
		return self::on( 'woo-no-ads' ) ? false : $allowed;
	}

	/** @param mixed $features The features of the WooCommerce admin. @return mixed */
	public static function admin_features( $features ) {
		if ( ! self::on( 'woo-no-ads' ) || ! is_array( $features ) ) {
			return $features;
		}

		return array_values( array_diff( $features, array( 'marketing', 'remote-inbox-notifications', 'remote-free-extensions', 'payment-gateway-suggestions', 'shipping-smart-defaults', 'shipping-setting-tour', 'onboarding' ) ) );
	}

	// ── Daily cleanup ───────────────────────────────────────────────────────

	public static function schedule(): void {
		if ( self::on( 'woo-clean' ) ) {
			if ( ! wp_next_scheduled( self::CLEAN_HOOK ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEAN_HOOK );
			}
		} elseif ( wp_next_scheduled( self::CLEAN_HOOK ) ) {
			wp_clear_scheduled_hook( self::CLEAN_HOOK );
		}
	}

	/** Expired sessions and log files older than 30 days; the number of things removed. */
	public static function clean(): int {
		global $wpdb;
		if ( ! self::on( 'woo-clean' ) ) {
			return 0;
		}
		$removed = 0;
		$table   = $wpdb->prefix . 'woocommerce_sessions';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$removed += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE session_expiry < %d", time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$dir = defined( 'WC_LOG_DIR' ) ? (string) WC_LOG_DIR : '';
		if ( '' !== $dir && is_dir( $dir ) ) {
			foreach ( (array) glob( trailingslashit( $dir ) . '*.log' ) as $file ) {
				if ( is_file( $file ) && ! is_link( $file ) && filemtime( $file ) < time() - 30 * DAY_IN_SECONDS ) {
					wp_delete_file( $file );
					++$removed;
				}
			}
		}

		return $removed;
	}

	// ── Pictures ────────────────────────────────────────────────────────────

	/**
	 * @param mixed $attr The attributes of a picture.
	 * @param mixed $attachment The picture.
	 * @return mixed
	 */
	public static function image_alt( $attr, $attachment ) {
		if ( ! self::on( 'woo-image-alt' ) || ! is_array( $attr ) || ! empty( $attr['alt'] ) || ! $attachment instanceof \WP_Post ) {
			return $attr;
		}
		$product = (int) $attachment->post_parent && 'product' === get_post_type( (int) $attachment->post_parent ) ? (int) $attachment->post_parent : 0;
		if ( ! $product && function_exists( 'is_product' ) && is_product() ) {
			$product = (int) get_queried_object_id();
		}
		if ( $product ) {
			$attr['alt'] = wp_strip_all_tags( get_the_title( $product ) );
		}

		return $attr;
	}
}

WooHelpers::boot();
