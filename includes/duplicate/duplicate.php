<?php
/**
 * Duplicate: a copy of any post (posts, pages, products, Elementor templates, custom types) and of any term (categories, tags, any taxonomy).
 *
 * `Duplicate::post( $post_id, $args )` and `Duplicate::term( $term_id, $args )` return the ID of the copy or a WP_Error. They do not check
 * the user's rights (so code, WP-CLI and cron can use them); the screens call `can_post()` / `can_term()` first. The screens are in admin.php.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

use BazaHelper\Translate\Content;

defined( 'ABSPATH' ) || exit;

// The language helpers serve this tool whether or not the Translate tool is on.
if ( ! class_exists( '\\BazaHelper\\Translate\\Content' ) ) {
	require_once __DIR__ . '/../translate/providers.php';
	require_once __DIR__ . '/../translate/settings.php';
	require_once __DIR__ . '/../translate/engine.php';
	require_once __DIR__ . '/../translate/content.php';
}

final class Duplicate {

	public const OPTION = 'baza_helper_duplicate';
	public const NONCE  = 'baza_helper_duplicate';

	/** Custom fields that are never copied: the editing lock, trash marks, old addresses, counters. Patterns may end in `*`. */
	public const SKIP_META = array(
		'_edit_lock',
		'_edit_last',
		'_wp_old_slug',
		'_wp_old_date',
		'_wp_trash_meta_status',
		'_wp_trash_meta_time',
		'_wp_desired_post_slug',
		'_pingme',
		'_encloseme',
		'_post_views_count',
		'post_views_count',
		'_views',
		'views',
		'_pvc_views',
		'wpb_post_views_count',
		'total_sales',
		'_wc_average_rating',
		'_wc_review_count',
		'_wc_rating_count',
		'_icl_lang_duplicate_of',
		'_elementor_css',
		'_elementor_element_cache',
		'_elementor_screenshot*',
		'_baza_helper_translated_*',
	);

	/** Taxonomies that tie a post to its language or translation group: the copy gets its own. */
	public const SKIP_TAXONOMIES = array( 'language', 'term_language', 'post_translations', 'term_translations' );

	/** Term meta that is never copied (the position is set again at the end of the list). */
	public const SKIP_TERM_META = array( '_baza_helper_order' );

	/** How deep the copy follows children, so a loop in the data cannot run forever. */
	private const MAX_DEPTH = 12;

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'post_types'   => null,
			'taxonomies'   => null,
			'suffix'       => null,
			'status'       => 'draft',
			'author'       => 'current',
			'date'         => 'now',
			'copy_meta'    => 1,
			'skip_meta'    => '',
			'children'     => 0,
			'attachments'  => 'link',
			'translations' => 0,
			'open'         => 'editor',
			'stock'        => 1,
			'sku'          => 'clear',
			'capability'   => '',
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::defaults() ) : array() );
	}

	/** The text added to a title: the saved one, else "(copy)" in the language of the site. */
	public static function suffix(): string {
		$saved = self::settings()['suffix'];
		return null === $saved ? __( '(copy)', 'baza-helper' ) : trim( (string) $saved );
	}

	/** Post types that can be copied: shown in the admin, not media, not the block theme's internal types. @return array<string,\WP_Post_Type> */
	public static function post_types(): array {
		$types = get_post_types( array( 'show_ui' => true ), 'objects' );
		unset( $types['attachment'], $types['wp_template'], $types['wp_template_part'], $types['wp_navigation'], $types['wp_global_styles'], $types['wp_font_family'], $types['wp_font_face'] );
		return $types;
	}

	/** Taxonomies that can be copied. @return array<string,\WP_Taxonomy> */
	public static function taxonomies(): array {
		$taxonomies = get_taxonomies( array( 'show_ui' => true ), 'objects' );
		unset( $taxonomies['post_format'], $taxonomies['link_category'], $taxonomies['nav_menu'] );
		return $taxonomies;
	}

	/** @return array<int,string> Post types the user turned the action on for (all of them until the tab is saved). */
	public static function enabled_post_types(): array {
		$all   = array_keys( self::post_types() );
		$saved = self::settings()['post_types'];
		return is_array( $saved ) ? array_values( array_intersect( $all, $saved ) ) : $all;
	}

	/** @return array<int,string> */
	public static function enabled_taxonomies(): array {
		$all   = array_keys( self::taxonomies() );
		$saved = self::settings()['taxonomies'];
		return is_array( $saved ) ? array_values( array_intersect( $all, $saved ) ) : $all;
	}

	/** @param mixed $input Posted settings. @return array<string,mixed> */
	public static function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$pick     = static function ( $value, array $allowed, string $fallback ): string {
			$value = sanitize_key( (string) $value );
			return in_array( $value, $allowed, true ) ? $value : $fallback;
		};
		$list     = static function ( $value, array $allowed ): array {
			return array_values( array_intersect( $allowed, array_map( 'sanitize_key', (array) $value ) ) );
		};
		$lines    = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) ( $input['skip_meta'] ?? '' ) ) as $key ) {
			$key = trim( wp_strip_all_tags( $key ) );
			if ( '' !== $key && strlen( $key ) <= 191 ) {
				$lines[] = $key;
			}
		}
		return array(
			'post_types'   => $list( $input['post_types'] ?? array(), array_keys( self::post_types() ) ),
			'taxonomies'   => $list( $input['taxonomies'] ?? array(), array_keys( self::taxonomies() ) ),
			'suffix'       => isset( $input['suffix'] ) ? mb_substr( trim( sanitize_text_field( (string) $input['suffix'] ) ), 0, 60 ) : $defaults['suffix'],
			'status'       => $pick( $input['status'] ?? '', array( 'draft', 'same', 'pending' ), 'draft' ),
			'author'       => $pick( $input['author'] ?? '', array( 'current', 'same' ), 'current' ),
			'date'         => $pick( $input['date'] ?? '', array( 'now', 'same' ), 'now' ),
			'copy_meta'    => empty( $input['copy_meta'] ) ? 0 : 1,
			'skip_meta'    => implode( "\n", array_unique( $lines ) ),
			'children'     => empty( $input['children'] ) ? 0 : 1,
			'attachments'  => $pick( $input['attachments'] ?? '', array( 'link', 'records' ), 'link' ),
			'translations' => empty( $input['translations'] ) ? 0 : 1,
			'open'         => $pick( $input['open'] ?? '', array( 'editor', 'list' ), 'editor' ),
			'stock'        => empty( $input['stock'] ) ? 0 : 1,
			'sku'          => $pick( $input['sku'] ?? '', array( 'clear', 'suffix' ), 'clear' ),
			'capability'   => $pick( $input['capability'] ?? '', array( '', 'edit_others_posts', 'publish_posts', 'manage_options' ), '' ),
		);
	}

	/** The options of one copy: the saved settings, then what the caller passes. @param array<string,mixed> $args @return array<string,mixed> */
	private static function args( array $args ): array {
		$s = self::settings();
		return array_merge(
			array(
				'suffix'       => self::suffix(),
				'status'       => $s['status'],
				'author'       => $s['author'],
				'date'         => $s['date'],
				'copy_meta'    => (bool) $s['copy_meta'],
				'skip_meta'    => array(),
				'children'     => (bool) $s['children'],
				'attachments'  => $s['attachments'],
				'translations' => (bool) $s['translations'],
				'stock'        => (bool) $s['stock'],
				'sku'          => $s['sku'],
				'parent'       => null,
				'user'         => get_current_user_id(),
			),
			$args
		);
	}

	// ── Rights ───────────────────────────────────────────────────────────────

	/** Whether the user may copy this post: the type is switched on, the user can create posts of the type and edit this one. */
	public static function can_post( int $post_id, ?int $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();
		$post    = get_post( $post_id );
		if ( ! $user_id || ! $post || ! in_array( $post->post_type, self::enabled_post_types(), true ) || in_array( $post->post_status, array( 'auto-draft', 'trash' ), true ) ) {
			return false;
		}
		$object = get_post_type_object( $post->post_type );
		$min    = (string) self::settings()['capability'];
		if ( ! $object || ! user_can( $user_id, $object->cap->create_posts ) || ! user_can( $user_id, 'edit_post', $post->ID ) ) {
			return false;
		}
		return '' === $min || user_can( $user_id, $min );
	}

	/** Whether the user may copy this term: the taxonomy is switched on and the user can edit its terms. */
	public static function can_term( int $term_id, ?int $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();
		$term    = get_term( $term_id );
		if ( ! $user_id || ! $term || is_wp_error( $term ) || ! in_array( $term->taxonomy, self::enabled_taxonomies(), true ) ) {
			return false;
		}
		$object = get_taxonomy( $term->taxonomy );
		$min    = (string) self::settings()['capability'];
		if ( ! $object || ! user_can( $user_id, $object->cap->edit_terms ) ) {
			return false;
		}
		return '' === $min || user_can( $user_id, $min );
	}

	// ── Posts ────────────────────────────────────────────────────────────────

	/**
	 * Copies a post with its custom fields, terms, picture, language and (by the options) children, attachments and translations.
	 *
	 * @param array<string,mixed> $args suffix, status (draft|same|pending), author (current|same), date (now|same), copy_meta, skip_meta (extra key patterns),
	 *                                  children, attachments (link|records), translations, stock, sku (clear|suffix), parent (ID of the new parent), user.
	 * @return int|\WP_Error ID of the copy.
	 */
	public static function post( int $post_id, array $args = array() ) {
		return self::copy_post( $post_id, self::args( $args ), 0 );
	}

	/** @return array<int,string> The custom field patterns that are left out. */
	private static function skip_patterns( \WP_Post $original, array $args ): array {
		$extra = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) self::settings()['skip_meta'] ) ) );
		$all   = array_merge( self::SKIP_META, $extra, array_map( 'strval', (array) $args['skip_meta'] ) );
		/**
		 * Custom field keys (or patterns ending in `*`) that are not copied.
		 *
		 * @param array<int,string> $all      Keys and patterns.
		 * @param \WP_Post          $original The post being copied.
		 */
		return array_values( array_unique( array_map( 'strval', (array) apply_filters( 'baza_helper_duplicate_skip_meta', $all, $original ) ) ) );
	}

	private static function matches( string $key, array $patterns ): bool {
		foreach ( $patterns as $pattern ) {
			if ( $pattern === $key ) {
				return true;
			}
			if ( false !== strpos( $pattern, '*' ) && preg_match( '/^' . str_replace( '\*', '.*', preg_quote( $pattern, '/' ) ) . '$/', $key ) ) {
				return true;
			}
		}
		return false;
	}

	/** The status of the copy; a user who may not publish gets a pending copy instead of a published one. */
	private static function status_of( \WP_Post $original, array $args ): string {
		if ( 'attachment' === $original->post_type ) {
			return 'inherit';
		}
		$status = 'same' === $args['status'] ? $original->post_status : ( 'pending' === $args['status'] ? 'pending' : 'draft' );
		if ( in_array( $status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
			$status = 'draft';
		}
		$object = get_post_type_object( $original->post_type );
		if ( in_array( $status, array( 'publish', 'future' ), true ) && $args['user'] && $object && ! user_can( (int) $args['user'], $object->cap->publish_posts ) ) {
			$status = 'pending';
		}
		return $status;
	}

	/** @return int|\WP_Error */
	private static function copy_post( int $post_id, array $args, int $depth ) {
		$original = get_post( $post_id );
		if ( ! $original instanceof \WP_Post || in_array( $original->post_type, array( 'revision', 'nav_menu_item', 'auto-draft' ), true ) || 'auto-draft' === $original->post_status ) {
			return new \WP_Error( 'baza_helper_duplicate_missing', __( 'This item cannot be duplicated.', 'baza-helper' ) );
		}
		$status = self::status_of( $original, $args );
		$title  = trim( $original->post_title . ( '' !== (string) $args['suffix'] ? ' ' . $args['suffix'] : '' ) );
		$parent = null === $args['parent'] ? (int) $original->post_parent : (int) $args['parent'];
		$base   = '' !== $original->post_name ? $original->post_name : sanitize_title( $original->post_title );
		$slug   = 'product_variation' === $original->post_type ? 'product-' . $parent . '-variation' : $base . ( '' !== (string) $args['suffix'] ? '-copy' : '' );
		$author = ( 'same' === $args['author'] || ! $args['user'] ) ? (int) $original->post_author : (int) $args['user'];

		$data = array(
			'post_author'           => $author,
			'post_content'          => $original->post_content,
			'post_content_filtered' => $original->post_content_filtered,
			'post_title'            => $title,
			'post_excerpt'          => $original->post_excerpt,
			'post_status'           => $status,
			'post_type'             => $original->post_type,
			'comment_status'        => $original->comment_status,
			'ping_status'           => $original->ping_status,
			'post_password'         => $original->post_password,
			// WordPress leaves the address of a draft as it is; the copy gets one that is free for a published post, so publishing it never changes it.
			'post_name'             => wp_unique_post_slug( $slug, 0, 'publish', $original->post_type, $parent ),
			'post_parent'           => $parent,
			'menu_order'            => (int) $original->menu_order,
			'post_mime_type'        => $original->post_mime_type,
		);
		if ( 'same' === $args['date'] ) {
			$data['post_date']     = $original->post_date;
			$data['post_date_gmt'] = $original->post_date_gmt;
		}
		/**
		 * The data of the copy before it is written (post fields as for wp_insert_post(), not slashed). Return a WP_Error to stop.
		 *
		 * @param array|\WP_Error $data     Fields.
		 * @param \WP_Post        $original The post being copied.
		 * @param array           $args     Options of this copy.
		 */
		$data = apply_filters( 'baza_helper_duplicate_post_data', $data, $original, $args );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$new_id = wp_insert_post( wp_slash( (array) $data ), true );
		if ( is_wp_error( $new_id ) || ! $new_id ) {
			return is_wp_error( $new_id ) ? $new_id : new \WP_Error( 'baza_helper_duplicate_failed', __( 'The copy could not be saved.', 'baza-helper' ) );
		}
		$new_id = (int) $new_id;
		update_post_meta( $new_id, '_edit_last', (int) ( $args['user'] ? $args['user'] : $original->post_author ) );

		$map = array();
		if ( 'records' === $args['attachments'] && 'attachment' !== $original->post_type ) {
			$map = self::copy_attachments( $original, $new_id, $args );
		}
		self::copy_meta( $original, $new_id, $args, $map );
		self::copy_terms( $original, $new_id );
		self::copy_language( $original, $new_id );

		if ( 'product' === $original->post_type ) {
			self::copy_variations( $original, $new_id, $args );
		}
		self::finish( $original, $new_id );

		if ( $args['children'] && $depth < self::MAX_DEPTH && 'product_variation' !== $original->post_type ) {
			$kids = get_posts(
				array(
					'post_type'      => $original->post_type,
					'post_parent'    => $original->ID,
					'post_status'    => 'any',
					'numberposts'    => -1,
					'orderby'        => 'menu_order title',
					'order'          => 'ASC',
					'fields'         => 'ids',
					'lang'           => '',
				)
			);
			foreach ( $kids as $kid ) {
				self::copy_post( (int) $kid, array_merge( $args, array( 'suffix' => '', 'parent' => $new_id, 'translations' => false ) ), $depth + 1 );
			}
		}
		if ( $args['translations'] && 0 === $depth ) {
			self::copy_translations( $original, $new_id, $args );
		}

		/**
		 * A post was copied.
		 *
		 * @param int   $new_id      ID of the copy.
		 * @param int   $original_id ID of the original.
		 * @param array $args        Options of this copy.
		 */
		do_action( 'baza_helper_duplicate_post_created', $new_id, $original->ID, $args );
		return $new_id;
	}

	/** Custom fields, read from the table so serialized and JSON values arrive exactly as they were stored. */
	private static function copy_meta( \WP_Post $original, int $new_id, array $args, array $map ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A raw read keeps the stored form of every value.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT meta_key, meta_value FROM %i WHERE post_id = %d ORDER BY meta_id ASC', $wpdb->postmeta, $original->ID ), ARRAY_A );
		if ( ! $rows ) {
			return;
		}
		$skip       = self::skip_patterns( $original, $args );
		$always     = array( '_thumbnail_id', '_wp_page_template' );
		$is_product = in_array( $original->post_type, array( 'product', 'product_variation' ), true );
		foreach ( $rows as $row ) {
			$key = (string) $row['meta_key'];
			if ( self::matches( $key, $skip ) || ( ! $args['copy_meta'] && ! in_array( $key, $always, true ) ) ) {
				continue;
			}
			$value = maybe_unserialize( $row['meta_value'] );
			if ( '_thumbnail_id' === $key && is_scalar( $value ) && isset( $map[ (int) $value ] ) ) {
				$value = $map[ (int) $value ];
			}
			if ( $is_product ) {
				$value = self::product_meta( $key, $value, $original, $args );
			}
			/**
			 * The value of one custom field of the copy. Return null to leave the field out.
			 *
			 * @param mixed    $value       The value as stored (unserialized).
			 * @param string   $key         Field key.
			 * @param \WP_Post $original    The post being copied.
			 * @param int      $new_id      The copy.
			 */
			$value = apply_filters( 'baza_helper_duplicate_meta_value', $value, $key, $original, $new_id );
			if ( null === $value ) {
				continue;
			}
			add_post_meta( $new_id, wp_slash( $key ), wp_slash( $value ) );
		}
	}

	/** WooCommerce fields that must not be copied as they are: the SKU is unique, stock can be left out. @return mixed */
	private static function product_meta( string $key, $value, \WP_Post $original, array $args ) {
		if ( '_sku' === $key ) {
			if ( '' === (string) $value || 'product_variation' === $original->post_type || 'suffix' !== $args['sku'] ) {
				return null;
			}
			$base = $value . '-copy';
			$try  = $base;
			$i    = 2;
			while ( function_exists( 'wc_get_product_id_by_sku' ) && wc_get_product_id_by_sku( $try ) ) {
				$try = $base . '-' . $i++;
			}
			return $try;
		}
		if ( ! $args['stock'] ) {
			if ( '_stock' === $key ) {
				return 0;
			}
			if ( '_stock_status' === $key && 'yes' === get_post_meta( $original->ID, '_manage_stock', true ) ) {
				return 'outofstock';
			}
		}
		return $value;
	}

	/** Every term of the original, the same ones (so parents stay as they are), except language and translation links. */
	private static function copy_terms( \WP_Post $original, int $new_id ): void {
		foreach ( get_object_taxonomies( $original->post_type ) as $taxonomy ) {
			if ( in_array( $taxonomy, self::SKIP_TAXONOMIES, true ) ) {
				continue;
			}
			$ids = wp_get_object_terms( $original->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $ids ) && $ids ) {
				wp_set_object_terms( $new_id, array_map( 'intval', $ids ), $taxonomy );
			}
		}
	}

	/** The copy is in the language of the original but in no translation group (Polylang, WPML, any plugin told to the Helper). */
	private static function copy_language( \WP_Post $original, int $new_id ): void {
		if ( ! in_array( Content::linker(), array( 'polylang', 'wpml', 'custom' ), true ) || ! Content::is_translated_type( $original->post_type ) ) {
			return;
		}
		$lang = Content::post_language( $original->ID );
		if ( '' !== $lang ) {
			Content::set_language( $new_id, $lang );
		}
	}

	/** The translations of the original are copied too and tied together in a new group. */
	private static function copy_translations( \WP_Post $original, int $new_id, array $args ): void {
		if ( ! in_array( Content::linker(), array( 'polylang', 'wpml', 'custom' ), true ) ) {
			return;
		}
		$lang  = Content::post_language( $original->ID );
		$group = array();
		if ( '' !== $lang ) {
			$group[ $lang ] = $new_id;
		}
		foreach ( Content::translations( $original->ID ) as $code => $translation ) {
			// The original itself, the new copy and anything in the original's language are not translations to copy.
			if ( (int) $translation === $original->ID || (int) $translation === $new_id || (string) $code === $lang ) {
				continue;
			}
			$copy = self::copy_post( (int) $translation, array_merge( $args, array( 'translations' => false, 'parent' => null ) ), 1 );
			if ( ! is_wp_error( $copy ) ) {
				$group[ (string) $code ] = $copy;
			}
		}
		if ( count( $group ) > 1 ) {
			Content::link_group( $group );
		}
	}

	/** Pictures uploaded to the post get records of their own that point at the same files (no file is copied). @return array<int,int> old ID => new ID */
	private static function copy_attachments( \WP_Post $original, int $new_id, array $args ): array {
		$map = array();
		$ids = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_parent' => $original->ID,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$copy = self::copy_post( (int) $id, array_merge( $args, array( 'suffix' => '', 'parent' => $new_id, 'children' => false, 'translations' => false, 'attachments' => 'link', 'status' => 'same', 'date' => 'same' ) ), 1 );
			if ( ! is_wp_error( $copy ) ) {
				$map[ (int) $id ] = (int) $copy;
			}
		}
		return $map;
	}

	/** The variations of a variable product follow it as children of the copy, without SKUs. */
	private static function copy_variations( \WP_Post $original, int $new_id, array $args ): void {
		if ( ! post_type_exists( 'product_variation' ) ) {
			return;
		}
		$ids = get_posts(
			array(
				'post_type'   => 'product_variation',
				'post_parent' => $original->ID,
				'post_status' => 'any',
				'numberposts' => -1,
				'orderby'     => 'menu_order',
				'order'       => 'ASC',
				'fields'      => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			self::copy_post( (int) $id, array_merge( $args, array( 'suffix' => '', 'parent' => $new_id, 'children' => false, 'translations' => false, 'attachments' => 'link', 'status' => 'same', 'date' => 'same', 'sku' => 'clear' ) ), 1 );
		}
	}

	/** Work that has to follow a copy: the builder's styles, the shop's tables and caches. */
	private static function finish( \WP_Post $original, int $new_id ): void {
		if ( '' !== (string) get_post_meta( $new_id, '_elementor_data', true ) && class_exists( '\\Elementor\\Core\\Files\\CSS\\Post' ) ) {
			try {
				( new \Elementor\Core\Files\CSS\Post( $new_id ) )->delete();
			} catch ( \Throwable $e ) {
				unset( $e ); // The styles are made again on the first view.
			}
		}
		if ( in_array( $original->post_type, array( 'product', 'product_variation' ), true ) && function_exists( 'wc_get_product' ) ) {
			try {
				// Saving through the shop's own object fills its lookup table and syncs the price and stock of a variable product.
				$product = wc_get_product( $new_id );
				if ( $product ) {
					$product->save();
				}
				if ( 'product' === $original->post_type && function_exists( 'wc_delete_product_transients' ) ) {
					wc_delete_product_transients( $new_id );
				}
			} catch ( \Throwable $e ) {
				unset( $e ); // The shop rebuilds its tables on the next save.
			}
		}
	}

	// ── Terms ────────────────────────────────────────────────────────────────

	/**
	 * Copies a term with its description, parent and term meta (and, by the option, its child terms).
	 *
	 * @param array<string,mixed> $args suffix, children (copy the child terms too), parent (ID of the new parent).
	 * @return int|\WP_Error ID of the copy.
	 */
	public static function term( int $term_id, array $args = array() ) {
		$args = array_merge(
			array(
				'suffix'   => self::suffix(),
				'children' => (bool) self::settings()['children'],
				'parent'   => null,
			),
			$args
		);
		return self::copy_term( $term_id, $args, 0 );
	}

	/** @return int|\WP_Error */
	private static function copy_term( int $term_id, array $args, int $depth ) {
		$term = get_term( $term_id );
		if ( ! $term || is_wp_error( $term ) || 'nav_menu' === $term->taxonomy ) {
			return new \WP_Error( 'baza_helper_duplicate_missing', __( 'This item cannot be duplicated.', 'baza-helper' ) );
		}
		$taxonomy = $term->taxonomy;
		$hier     = is_taxonomy_hierarchical( $taxonomy );
		$parent   = $hier ? ( null === $args['parent'] ? (int) $term->parent : (int) $args['parent'] ) : 0;
		$name     = trim( $term->name . ( '' !== (string) $args['suffix'] ? ' ' . $args['suffix'] : '' ) );
		$try      = $name;
		$i        = 2;
		while ( term_exists( $try, $taxonomy, $hier && $parent ? $parent : null ) ) {
			$try = $name . ' ' . $i++;
		}
		$base = $term->slug . ( '' !== (string) $args['suffix'] ? '-copy' : '' );
		$slug = $base;
		$n    = 2;
		while ( get_term_by( 'slug', $slug, $taxonomy ) ) {
			$slug = $base . '-' . $n++;
		}
		$data = array(
			'name'        => $try,
			'slug'        => $slug,
			'description' => $term->description,
			'parent'      => $parent,
		);
		/**
		 * The data of the copied term before it is written. Return a WP_Error to stop.
		 *
		 * @param array|\WP_Error $data Fields: name, slug, description, parent.
		 * @param \WP_Term        $term The term being copied.
		 * @param array           $args Options of this copy.
		 */
		$data = apply_filters( 'baza_helper_duplicate_term_data', $data, $term, $args );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$inserted = wp_insert_term( (string) $data['name'], $taxonomy, array_diff_key( (array) $data, array( 'name' => 1 ) ) );
		if ( is_wp_error( $inserted ) ) {
			return $inserted;
		}
		$new_id = (int) $inserted['term_id'];

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A raw read keeps the stored form of every value.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT meta_key, meta_value FROM %i WHERE term_id = %d ORDER BY meta_id ASC', $wpdb->termmeta, $term->term_id ), ARRAY_A );
		/** Term meta keys that are not copied. @param array<int,string> $skip Keys. @param \WP_Term $term The term being copied. */
		$skip = (array) apply_filters( 'baza_helper_duplicate_skip_term_meta', self::SKIP_TERM_META, $term );
		foreach ( (array) $rows as $row ) {
			$key = (string) $row['meta_key'];
			if ( self::matches( $key, array_map( 'strval', $skip ) ) ) {
				continue;
			}
			add_term_meta( $new_id, wp_slash( $key ), wp_slash( maybe_unserialize( $row['meta_value'] ) ) );
		}
		self::place_term( $term, $new_id );
		Content::set_term_language( $new_id, Content::term_language( $term->term_id ) );


		if ( $args['children'] && $hier && $depth < self::MAX_DEPTH ) {
			$kids = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'parent'     => $term->term_id,
					'hide_empty' => false,
					'fields'     => 'ids',
					'lang'       => '',
				)
			);
			foreach ( is_array( $kids ) ? $kids : array() as $kid ) {
				self::copy_term( (int) $kid, array_merge( $args, array( 'suffix' => '', 'parent' => $new_id ) ), $depth + 1 );
			}
		}

		/**
		 * A term was copied.
		 *
		 * @param int   $new_id      ID of the copy.
		 * @param int   $original_id ID of the original.
		 * @param array $args        Options of this copy.
		 */
		do_action( 'baza_helper_duplicate_term_created', $new_id, $term->term_id, $args );
		return $new_id;
	}

	/** A copy of a term that has a place in the Content order list goes to the end of it. */
	private static function place_term( \WP_Term $original, int $new_id ): void {
		$key = self::SKIP_TERM_META[0];
		if ( '' === get_term_meta( $original->term_id, $key, true ) || '' !== get_term_meta( $new_id, $key, true ) ) {
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A read of the term tables.
		$max = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX( CAST( m.meta_value AS UNSIGNED ) ) FROM %i m INNER JOIN %i t ON t.term_id = m.term_id WHERE m.meta_key = %s AND t.taxonomy = %s', $wpdb->termmeta, $wpdb->term_taxonomy, $key, $original->taxonomy ) );
		update_term_meta( $new_id, $key, null === $max ? 0 : (int) $max + 1 );
	}
}

require_once __DIR__ . '/admin.php';
