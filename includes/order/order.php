<?php
/**
 * Order: drag-and-drop order of posts (any post type) and of terms (categories, tags, any taxonomy).
 *
 * Posts keep their order in `menu_order`, terms in the term meta `_baza_helper_order`. In the admin list of a chosen post type or
 * taxonomy the rows can be dragged; the new order is saved at once. On the site, queries and term lists that do not ask for
 * an order of their own (and widgets, menus and blocks that list terms) follow it. Nothing is rewritten for a type or a
 * taxonomy that is not chosen.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Order {

	public const OPTION = 'baza_helper_order';
	public const META   = '_baza_helper_order';
	public const NONCE  = 'baza_helper_order';

	/** @return array{post_types:array<int,string>,taxonomies:array<int,string>,admin:int,front:int} */
	public static function defaults(): array {
		return array(
			'post_types' => array(),
			'taxonomies' => array(),
			'admin'      => 1,
			'front'      => 1,
		);
	}

	/** @return array{post_types:array<int,string>,taxonomies:array<int,string>,admin:int,front:int} */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::defaults() ) : array() );
	}

	/** Post types that can be ordered: shown in the admin, not attachments. @return array<string,\WP_Post_Type> */
	public static function post_types(): array {
		$types = get_post_types( array( 'show_ui' => true ), 'objects' );
		unset( $types['attachment'], $types['wp_block'], $types['wp_template'], $types['wp_template_part'], $types['wp_navigation'], $types['wp_global_styles'] );
		return $types;
	}

	/** Taxonomies that can be ordered. @return array<string,\WP_Taxonomy> */
	public static function taxonomies(): array {
		$taxonomies = get_taxonomies( array( 'show_ui' => true ), 'objects' );
		unset( $taxonomies['post_format'], $taxonomies['link_category'], $taxonomies['nav_menu'] );
		return $taxonomies;
	}

	/** @param mixed $input Posted settings. */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$types = array_keys( self::post_types() );
		$taxes = array_keys( self::taxonomies() );
		return array(
			'post_types' => array_values( array_intersect( $types, array_map( 'sanitize_key', (array) ( $input['post_types'] ?? array() ) ) ) ),
			'taxonomies' => array_values( array_intersect( $taxes, array_map( 'sanitize_key', (array) ( $input['taxonomies'] ?? array() ) ) ) ),
			'admin'      => empty( $input['admin'] ) ? 0 : 1,
			'front'      => empty( $input['front'] ) ? 0 : 1,
		);
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_order_save', array( self::class, 'ajax_save' ) );
		add_action( 'wp_ajax_baza_helper_order_posts', array( self::class, 'ajax_posts' ) );
		add_action( 'wp_ajax_baza_helper_order_terms', array( self::class, 'ajax_terms' ) );
		add_action( 'wp_ajax_baza_helper_order_reset', array( self::class, 'ajax_reset' ) );
		add_action( 'pre_get_posts', array( self::class, 'posts_query' ) );
		add_filter( 'get_terms_defaults', array( self::class, 'terms_defaults' ), 10, 2 );
		add_filter( 'terms_clauses', array( self::class, 'terms_clauses' ), 10, 3 );
		add_filter( 'get_object_terms', array( self::class, 'object_terms' ), 10, 4 );
		add_action( 'created_term', array( self::class, 'new_term' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		// A new order shows on the site at once: the page cache is cleared.
		add_action(
			'baza_helper_order_changed',
			static function (): void {
				if ( class_exists( '\BazaHelper\Optimization\Storage' ) ) {
					\BazaHelper\Optimization\Storage::purge();
				}
			}
		);
	}

	/** Whether the order applies where the code is running: the admin lists or the site. */
	private static function applies(): bool {
		$s = self::settings();
		return is_admin() ? (bool) $s['admin'] : (bool) $s['front'];
	}

	// ── Posts ────────────────────────────────────────────────────────────────

	/** A query for chosen post types that does not name an order gets the dragged one. */
	public static function posts_query( \WP_Query $query ): void {
		if ( ! self::applies() || $query->get( 'orderby' ) || $query->is_search() ) {
			return;
		}
		$chosen = self::settings()['post_types'];
		if ( ! $chosen ) {
			return;
		}
		$types = $query->get( 'post_type' );
		if ( '' === $types || null === $types ) {
			$types = $query->is_home() || $query->is_category() || $query->is_tag() || $query->is_date() || $query->is_author() ? 'post' : '';
		}
		if ( 'any' === $types || '' === $types ) {
			return;
		}
		$types = (array) $types;
		if ( array_diff( $types, $chosen ) ) {
			return;
		}
		$query->set(
			'orderby',
			array(
				'menu_order' => 'ASC',
				'date'       => 'DESC',
			)
		);
	}

	/** All posts of a type in the order they are shown. @return array<int,int> */
	private static function post_list( string $type ): array {
		global $wpdb;
		$stati = array_values( get_post_stati( array( 'show_in_admin_all_list' => true ) ) );
		$marks = implode( ',', array_fill( 0, count( $stati ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- A read of the posts table; the placeholders are built above.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( $marks ) ORDER BY menu_order ASC, post_date DESC, ID DESC", array_merge( array( $type ), $stati ) ) ) );
	}

	/**
	 * Saves a new order of some rows of a list: the rows swap the numbers they already had, so rows on other pages and the
	 * rows between them keep theirs. Numbers that are not distinct yet (every post starts at 0) are first made distinct,
	 * in the order the posts are shown.
	 *
	 * @param array<int,int> $ids New order of the rows of one page.
	 */
	public static function save_posts( string $type, array $ids ): bool {
		global $wpdb;
		$all = self::post_list( $type );
		$ids = array_values( array_intersect( $ids, $all ) );
		if ( count( $ids ) < 2 ) {
			return false;
		}
		$orders = array();
		foreach ( $all as $position => $id ) {
			$orders[ $id ] = $position;
		}
		$values = array();
		foreach ( $ids as $id ) {
			$values[] = $orders[ $id ];
		}
		sort( $values );
		foreach ( array_values( $ids ) as $i => $id ) {
			$orders[ $id ] = $values[ $i ];
		}
		foreach ( $orders as $id => $position ) {
			if ( (int) get_post_field( 'menu_order', $id ) !== $position ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- menu_order is a column of the posts table; the post cache is cleaned below.
				$wpdb->update( $wpdb->posts, array( 'menu_order' => $position ), array( 'ID' => $id ) );
				clean_post_cache( $id );
			}
		}
		do_action( 'baza_helper_order_changed', 'post', $type );
		return true;
	}

	public static function ajax_posts(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		$ids  = isset( $_POST['ids'] ) ? array_values( array_filter( array_map( 'absint', \BazaHelper\Request::post_array( 'ids' ) ) ) ) : array();
		if ( ! in_array( $type, self::settings()['post_types'], true ) || ! post_type_exists( $type ) || count( $ids ) > 500 ) {
			wp_send_json_error( array( 'message' => __( 'This post type is not set up for ordering.', 'baza-helper' ) ), 400 );
		}
		foreach ( $ids as $id ) {
			if ( ! current_user_can( 'edit_post', $id ) ) {
				wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
			}
		}
		self::save_posts( $type, $ids );
		wp_send_json_success( array( 'message' => __( 'Order saved.', 'baza-helper' ) ) );
	}

	// ── Terms ────────────────────────────────────────────────────────────────

	/** A taxonomy list that names no order gets the dragged one. */
	public static function terms_defaults( array $defaults, $taxonomies ): array {
		$chosen = self::settings()['taxonomies'];
		if ( $chosen && self::applies() && $taxonomies && ! array_diff( (array) $taxonomies, $chosen ) ) {
			$defaults['orderby'] = 'baza_helper_order';
		}
		return $defaults;
	}

	/** Sorts chosen taxonomies on the term meta: terms without a number first, then by number, then by name. */
	public static function terms_clauses( array $pieces, $taxonomies, $args ): array {
		global $wpdb;
		$orderby = $args['orderby'] ?? '';
		if ( false !== strpos( $pieces['join'], 'baza_helper_o' ) || ! in_array( $orderby, array( 'baza_helper_order', 'name' ), true ) ) {
			return $pieces;
		}
		// WordPress's own lists (categories widget, wp_list_categories, dropdowns) ask for "name, ascending" by default: that counts as no
		// order of their own, as in every ordering plugin. Any other order a caller names is kept.
		$chosen = self::settings()['taxonomies'];
		if ( 'name' === $orderby && ( ! self::applies() || ! $chosen || ! $taxonomies || array_diff( (array) $taxonomies, $chosen ) || 'ASC' !== strtoupper( (string) ( $args['order'] ?? 'ASC' ) ) ) ) {
			return $pieces;
		}
		$pieces['join']   .= $wpdb->prepare( ' LEFT JOIN %i AS baza_helper_o ON ( t.term_id = baza_helper_o.term_id AND baza_helper_o.meta_key = %s )', $wpdb->termmeta, self::META );
		$pieces['orderby'] = 'ORDER BY CAST( IFNULL( baza_helper_o.meta_value, -1 ) AS SIGNED ) ASC, t.name';
		return $pieces;
	}

	/** The terms of one post (the categories of an article) follow the order too. */
	public static function object_terms( $terms, $object_ids, $taxonomies, $args ) {
		$chosen = self::settings()['taxonomies'];
		if ( ! is_array( $terms ) || count( $terms ) < 2 || ! self::applies() || ! $chosen || 'name' !== ( $args['orderby'] ?? 'name' ) ) {
			return $terms;
		}
		$taxonomies = array_map( static fn( $t ) => trim( (string) $t, "'" ), (array) ( is_string( $taxonomies ) ? explode( ',', $taxonomies ) : $taxonomies ) );
		if ( array_diff( $taxonomies, $chosen ) || ! is_object( reset( $terms ) ) ) {
			return $terms;
		}
		$ranked = array();
		foreach ( $terms as $i => $term ) {
			$rank       = get_term_meta( (int) $term->term_id, self::META, true );
			$ranked[$i] = '' === $rank ? -1 : (int) $rank;
		}
		uksort( $terms, static fn( $a, $b ) => $ranked[ $a ] <=> $ranked[ $b ] ?: $a <=> $b );
		return array_values( $terms );
	}

	/** A new term goes to the end of its taxonomy. */
	public static function new_term( $term_id, $tt_id, $taxonomy ): void {
		if ( in_array( $taxonomy, self::settings()['taxonomies'], true ) && '' === get_term_meta( (int) $term_id, self::META, true ) ) {
			update_term_meta( (int) $term_id, self::META, self::next( (string) $taxonomy ) );
		}
	}

	private static function next( string $taxonomy ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A read of the term tables.
		$max = $wpdb->get_var( $wpdb->prepare( "SELECT MAX( CAST( m.meta_value AS UNSIGNED ) ) FROM {$wpdb->termmeta} m INNER JOIN {$wpdb->term_taxonomy} t ON t.term_id = m.term_id WHERE m.meta_key = %s AND t.taxonomy = %s", self::META, $taxonomy ) );
		return null === $max ? 0 : (int) $max + 1;
	}

	/** Every term of a taxonomy with its number: term_id => number (terms without one are numbered after the others, by name). @return array<int,int> */
	private static function term_numbers( string $taxonomy ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
				'number'     => 0,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$rows = array();
		foreach ( $terms as $i => $term ) {
			$rank   = get_term_meta( $term->term_id, self::META, true );
			$rows[] = array( $term->term_id, '' === $rank ? PHP_INT_MAX : (int) $rank, $i );
		}
		usort( $rows, static fn( $a, $b ) => array( $a[1], $a[2] ) <=> array( $b[1], $b[2] ) );
		$out = array();
		foreach ( $rows as $position => $row ) {
			$out[ (int) $row[0] ] = $position;
		}
		return $out;
	}

	/** Gives every term of a taxonomy its own number, keeping the order it has. */
	public static function normalize_terms( string $taxonomy ): void {
		foreach ( self::term_numbers( $taxonomy ) as $term_id => $position ) {
			if ( (string) $position !== (string) get_term_meta( $term_id, self::META, true ) ) {
				update_term_meta( $term_id, self::META, $position );
			}
		}
	}

	/** @param array<int,int> $ids New order of the rows of one page. */
	public static function save_terms( string $taxonomy, array $ids ): bool {
		$numbers = self::term_numbers( $taxonomy );
		$ids     = array_values( array_intersect( $ids, array_keys( $numbers ) ) );
		if ( count( $ids ) < 2 ) {
			return false;
		}
		$values = array();
		foreach ( $ids as $id ) {
			$values[] = $numbers[ $id ];
		}
		sort( $values );
		foreach ( $ids as $i => $id ) {
			$numbers[ $id ] = $values[ $i ];
		}
		foreach ( $numbers as $id => $position ) {
			if ( (string) $position !== (string) get_term_meta( $id, self::META, true ) ) {
				update_term_meta( $id, self::META, $position );
			}
		}
		do_action( 'baza_helper_order_changed', 'term', $taxonomy );
		return true;
	}

	public static function ajax_terms(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		$ids      = isset( $_POST['ids'] ) ? array_values( array_filter( array_map( 'absint', \BazaHelper\Request::post_array( 'ids' ) ) ) ) : array();
		$object   = get_taxonomy( $taxonomy );
		if ( ! $object || ! in_array( $taxonomy, self::settings()['taxonomies'], true ) || count( $ids ) > 500 ) {
			wp_send_json_error( array( 'message' => __( 'This taxonomy is not set up for ordering.', 'baza-helper' ) ), 400 );
		}
		if ( ! current_user_can( $object->cap->edit_terms ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		self::save_terms( $taxonomy, $ids );
		wp_send_json_success( array( 'message' => __( 'Order saved.', 'baza-helper' ) ) );
	}

	// ── Settings, reset and the list scripts ─────────────────────────────────

	private static function authorize(): void {
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	public static function ajax_save(): void {
		self::authorize();
		$clean = self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_order' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Sanitized by self::sanitize(); nonce verified in authorize().
		update_option( self::OPTION, $clean, true );
		foreach ( $clean['taxonomies'] as $taxonomy ) {
			self::normalize_terms( $taxonomy );
		}
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	/** Back to the default order: post numbers to 0, term numbers removed. */
	public static function ajax_reset(): void {
		self::authorize();
		global $wpdb;
		$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		$key  = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		if ( 'post' === $kind && post_type_exists( $key ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- menu_order is a column of the posts table.
			$wpdb->update( $wpdb->posts, array( 'menu_order' => 0 ), array( 'post_type' => $key ) );
			wp_cache_flush();
		} elseif ( 'term' === $kind && taxonomy_exists( $key ) ) {
			foreach ( array_keys( self::term_numbers( $key ) ) as $term_id ) {
				delete_term_meta( $term_id, self::META );
			}
		} else {
			wp_send_json_error( array( 'message' => __( 'Nothing to reset.', 'baza-helper' ) ), 400 );
		}
		do_action( 'baza_helper_order_changed', $kind, $key );
		wp_send_json_success( array( 'message' => __( 'The order is back to the default.', 'baza-helper' ) ) );
	}

	/** Query parameters of a list that are not filters (messages after a bulk action, paging, the language of Polylang and WPML: `lang`). */
	private const QUIET = array( 'post_type', 'taxonomy', 'mode', 'lang', 'paged', 'post_status', 'orderby', 'order', 'updated', 'trashed', 'untrashed', 'deleted', 'ids', 'locked', 'message', 'page', 'post_mime_type', 'filter_action', 'action', 'action2', 'wp_http_referer', '_wpnonce', '_wp_http_referer' );

	/** The list can be reordered by hand: no search, no filter, no other sort. */
	private static function plain_list(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only looks at which filters the list has.
		// A taxonomy filter (the drop-downs above the list) does not stop the dragging: the rows swap the numbers they already have, so the others keep theirs.
		$quiet = self::QUIET;
		foreach ( get_taxonomies( array(), 'objects' ) as $tax ) {
			$quiet[] = $tax->name;
			if ( is_string( $tax->query_var ) && '' !== $tax->query_var ) {
				$quiet[] = $tax->query_var;
			}
		}
		foreach ( $_GET as $param => $value ) {
			if ( is_scalar( $value ) && in_array( (string) $value, array( '', '0', '-1' ), true ) ) {
				continue; } // An empty drop-down ("All") or a month "all dates" is no filter.
			if ( 'baza_helper_tl' === $param || ( ! in_array( $param, $quiet, true ) && 0 !== strpos( (string) $param, 'baza_' ) ) ) {
				return false;
			}
		}
		$status  = isset( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : 'all';
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		// phpcs:enable
		return in_array( $status, array( '', 'all' ), true ) && in_array( $orderby, array( '', 'menu_order' ), true );
	}

	public static function assets( string $hook ): void {
		if ( ! self::settings()['admin'] || ! in_array( $hook, array( 'edit.php', 'edit-tags.php' ), true ) || ! self::plain_list() ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$s = self::settings();
		if ( 'edit.php' === $hook && in_array( $screen->post_type, $s['post_types'], true ) ) {
			$cfg = array(
				'action' => 'baza_helper_order_posts',
				'field'  => 'type',
				'key'    => $screen->post_type,
				'row'    => 'tr.iedit',
				'prefix' => 'post-',
			);
		} elseif ( 'edit-tags.php' === $hook && in_array( $screen->taxonomy, $s['taxonomies'], true ) ) {
			$cfg = array(
				'action' => 'baza_helper_order_terms',
				'field'  => 'taxonomy',
				'key'    => $screen->taxonomy,
				'row'    => 'tr',
				'prefix' => 'tag-',
			);
		} else {
			return;
		}
		Tooltip::enqueue();
		\BazaHelper\Assets::script( 'order', false );
		wp_localize_script(
			'baza-helper-order',
			'bazaHelperOrder',
			array_merge(
				$cfg,
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( self::NONCE ),
					'i18n'    => array(
						'label'  => __( 'Drag to change the order', 'baza-helper' ),
						'failed' => __( 'The order could not be saved.', 'baza-helper' ),
					),
				)
			)
		);
	}
}

Order::boot();
