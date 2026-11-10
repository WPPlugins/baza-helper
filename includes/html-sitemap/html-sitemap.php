<?php
/**
 * HTML sitemap: one page for visitors that lists the pages, posts, products and categories of the site, grouped by type, with
 * the page tree kept for hierarchical types.
 *
 * Put it into a page with the shortcode `[baza_helper_html_sitemap]` (any builder, a text widget) or the template function
 * `baza_helper_html_sitemap()`. A button on the tool's tab creates a draft page that holds the shortcode. Only published,
 * public, password-free content is listed; single entries can be left out by ID. The list is cached and forgotten when a
 * post or a term changes. Filters: `baza_helper_html_sitemap_items` (the entries of a type before they are printed).
 *
 * @package BazaHelper
 */

namespace BazaHelper {

	use BazaHelper\Translate\Content;

defined( 'ABSPATH' ) || exit;

// The language helpers serve this tool whether or not the Translate tool is on.
if ( ! class_exists( '\\BazaHelper\\Translate\\Content' ) ) {
	require_once __DIR__ . '/../translate/providers.php';
	require_once __DIR__ . '/../translate/settings.php';
	require_once __DIR__ . '/../translate/engine.php';
	require_once __DIR__ . '/../translate/content.php';
}

final class HtmlSitemap {

	public const OPTION = 'baza_helper_html_sitemap';
	private const CACHE   = 'baza_helper_html_sitemap_cache';
	private const VERSION = 'baza_helper_html_sitemap_version';
	private const MAX   = 2000;

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'post_types' => array( 'page', 'post' ),
			'taxonomies' => array(),
			'exclude'    => '', // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- The name of a setting, not a query argument.
			'orderby'    => 'title',
			'dates'      => 0,
			'home'       => 1,
			'headings'   => 1,
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::defaults() ) : array() );
	}

	/** Public post types a visitor can read. @return array<string,\WP_Post_Type> */
	public static function post_types(): array {
		$types = get_post_types(
			array(
				'public' => true,
			),
			'objects'
		);
		unset( $types['attachment'] );
		return $types;
	}

	/** Public taxonomies. @return array<string,\WP_Taxonomy> */
	public static function taxonomies(): array {
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		unset( $taxonomies['post_format'] );
		return $taxonomies;
	}

	/** @param mixed $input Posted settings. @return array<string,mixed> */
	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$orderby = isset( $input['orderby'] ) ? sanitize_key( $input['orderby'] ) : 'title';
		$ids     = array_filter( array_map( 'absint', preg_split( '/[\s,]+/', is_string( $input['exclude'] ?? null ) ? $input['exclude'] : '' ) ) );
		return array(
			'post_types' => array_values( array_intersect( array_keys( self::post_types() ), array_map( 'sanitize_key', (array) ( $input['post_types'] ?? array() ) ) ) ),
			'taxonomies' => array_values( array_intersect( array_keys( self::taxonomies() ), array_map( 'sanitize_key', (array) ( $input['taxonomies'] ?? array() ) ) ) ),
			'exclude'    => implode( ', ', array_slice( array_unique( $ids ), 0, 500 ) ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- The name of a setting, not a query argument.
			'orderby'    => in_array( $orderby, array( 'title', 'date', 'menu_order' ), true ) ? $orderby : 'title',
			'dates'      => empty( $input['dates'] ) ? 0 : 1,
			'home'       => empty( $input['home'] ) ? 0 : 1,
			'headings'   => empty( $input['headings'] ) ? 0 : 1,
		);
	}

	public const STYLE = 'baza-helper-html-sitemap';

	public static function boot(): void {
		add_shortcode( 'baza_helper_html_sitemap', array( self::class, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'register_style' ) );
		add_action( 'wp_ajax_baza_helper_html_sitemap_save', array( self::class, 'ajax_save' ) );
		add_action( 'wp_ajax_baza_helper_html_sitemap_create', array( self::class, 'ajax_create' ) );
		add_action( 'save_post', array( self::class, 'forget' ) );
		add_action( 'deleted_post', array( self::class, 'forget' ) );
		add_action( 'trashed_post', array( self::class, 'forget' ) );
		add_action( 'created_term', array( self::class, 'forget' ) );
		add_action( 'edited_term', array( self::class, 'forget' ) );
		add_action( 'delete_term', array( self::class, 'forget' ) );
		add_action( 'baza_helper_order_changed', array( self::class, 'forget' ) );
	}

	/** The plain defaults of the sitemap on the site: registered everywhere, loaded only where the sitemap is printed. */
	public static function register_style(): void {
		// A page that holds the shortcode gets the stylesheet in the head; a sitemap printed by a template, a builder or a widget asks for it
		// when it is printed (render() below), which WordPress then puts in the footer.
		$post = is_singular() ? get_post() : null;
		if ( $post instanceof \WP_Post && has_shortcode( $post->post_content, 'baza_helper_html_sitemap' ) ) {
			Assets::front( 'widgets' );
		}
	}

	public static function forget(): void {
		update_option( self::VERSION, (string) microtime( true ), false );
	}

	// ── Building the list ────────────────────────────────────────────────────

	/** @return array<int,int> */
	private static function excluded(): array {
		$ids = array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) self::settings()['exclude'] ) ) );
		// A page left out is left out in every language: its translations go with it.
		foreach ( $ids as $id ) {
			$ids = array_merge( $ids, array_map( 'absint', array_values( Content::translations( (int) $id ) ) ) );
		}
		return array_values( array_unique( $ids ) );
	}

	/** The address of the home page in the language being served. */
	private static function home(): string {
		return Content::home_url();
	}

	/**
	 * The entries of a post type: id, title, url, date and the tree depth (hierarchical types keep their parents).
	 *
	 * @return array<int,array{id:int,title:string,url:string,date:string,depth:int}>
	 */
	private static function posts_of( string $type, array $s ): array {
		$posts = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'publish',
				'has_password'     => false,
				'posts_per_page'   => self::MAX,
				'orderby'          => 'menu_order' === $s['orderby'] ? array( 'menu_order' => 'ASC', 'title' => 'ASC' ) : $s['orderby'],
				'order'            => 'date' === $s['orderby'] ? 'DESC' : 'ASC',
				'post__not_in'     => self::excluded(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- The pages an administrator hid (at most 500 ids).
				'no_found_rows'    => true,
			)
		);
		$front = (int) get_option( 'page_on_front' );
		$front = $front ? Content::in_current_language( $front ) : $front;
		$posts = array_values( array_filter( $posts, static fn( $p ) => (int) $p->ID !== $front ) );
		$byid  = array();
		foreach ( $posts as $p ) {
			$byid[ $p->ID ] = $p;
		}
		$items = array();
		if ( is_post_type_hierarchical( $type ) ) {
			$children = array();
			foreach ( $posts as $p ) {
				$parent                = isset( $byid[ $p->post_parent ] ) ? (int) $p->post_parent : 0;
				$children[ $parent ][] = $p;
			}
			$walk = static function ( int $parent, int $depth ) use ( &$walk, &$children, &$items ): void {
				foreach ( $children[ $parent ] ?? array() as $p ) {
					$items[] = array(
						'id'    => (int) $p->ID,
						'title' => get_the_title( $p ),
						'url'   => (string) get_permalink( $p ),
						'date'  => get_the_date( '', $p ),
						'depth' => $depth,
					);
					$walk( (int) $p->ID, $depth + 1 );
				}
			};
			$walk( 0, 0 );
		} else {
			foreach ( $posts as $p ) {
				$items[] = array(
					'id'    => (int) $p->ID,
					'title' => get_the_title( $p ),
					'url'   => (string) get_permalink( $p ),
					'date'  => get_the_date( '', $p ),
					'depth' => 0,
				);
			}
		}
		return (array) apply_filters( 'baza_helper_html_sitemap_items', $items, $type );
	}

	/** @return array<int,array{id:int,title:string,url:string,date:string,depth:int}> */
	private static function terms_of( string $taxonomy ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'number'     => self::MAX,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$byid     = array();
		$children = array();
		foreach ( $terms as $term ) {
			$byid[ $term->term_id ] = $term;
		}
		foreach ( $terms as $term ) {
			$parent                = isset( $byid[ $term->parent ] ) ? (int) $term->parent : 0;
			$children[ $parent ][] = $term;
		}
		$items = array();
		$walk  = static function ( int $parent, int $depth ) use ( &$walk, &$children, &$items ): void {
			foreach ( $children[ $parent ] ?? array() as $term ) {
				$link = get_term_link( $term );
				if ( ! is_wp_error( $link ) ) {
					$items[] = array(
						'id'    => (int) $term->term_id,
						'title' => $term->name,
						'url'   => (string) $link,
						'date'  => '',
						'depth' => $depth,
					);
				}
				$walk( (int) $term->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return (array) apply_filters( 'baza_helper_html_sitemap_items', $items, $taxonomy );
	}

	/** One <ul> from entries with depths (a deeper entry opens a list inside the one before it). */
	private static function list_html( array $items, bool $dates ): string {
		$html  = '';
		$depth = -1;
		foreach ( $items as $item ) {
			if ( $item['depth'] > $depth ) {
				for ( $d = $depth; $d < $item['depth']; $d++ ) {
					$html .= '<ul>';
				}
			} else {
				$html .= '</li>';
				for ( $d = $depth; $d > $item['depth']; $d-- ) {
					$html .= '</ul></li>';
				}
			}
			$html .= '<li><a href="' . esc_url( $item['url'] ) . '">' . esc_html( '' !== trim( $item['title'] ) ? $item['title'] : __( '(no title)', 'baza-helper' ) ) . '</a>' . ( $dates && '' !== $item['date'] ? ' <span class="baza-helper-sitemap__date">' . esc_html( $item['date'] ) . '</span>' : '' );
			$depth = $item['depth'];
		}
		if ( $depth >= 0 ) {
			$html .= '</li>';
			for ( $d = $depth; $d > 0; $d-- ) {
				$html .= '</ul></li>';
			}
			$html .= '</ul>';
		}
		return $html;
	}

	/** The whole sitemap. */
	public static function render(): string {
		$s     = self::settings();
		$key   = self::CACHE . '_' . md5( wp_json_encode( $s ) . '|' . get_option( self::VERSION, '' ) . '|' . get_locale() . '|' . Content::current_language() );
		$saved = get_transient( $key );
		if ( is_string( $saved ) ) {
			return $saved;
		}
		$html = '';
		if ( $s['home'] ) {
			$html .= '<section class="baza-helper-sitemap__group">' . ( $s['headings'] ? '<h2>' . esc_html__( 'Home', 'baza-helper' ) . '</h2>' : '' ) . '<ul><li><a href="' . esc_url( self::home() ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a></li></ul></section>';
		}
		foreach ( (array) $s['post_types'] as $type ) {
			$object = get_post_type_object( $type );
			if ( ! $object || ! $object->public ) {
				continue;
			}
			$list = self::list_html( self::posts_of( $type, $s ), (bool) $s['dates'] && ! is_post_type_hierarchical( $type ) );
			if ( '' !== $list ) {
				$html .= '<section class="baza-helper-sitemap__group" data-type="' . esc_attr( $type ) . '">' . ( $s['headings'] ? '<h2>' . esc_html( $object->labels->name ) . '</h2>' : '' ) . $list . '</section>';
			}
		}
		foreach ( (array) $s['taxonomies'] as $taxonomy ) {
			$object = get_taxonomy( $taxonomy );
			if ( ! $object || ! $object->public ) {
				continue;
			}
			$list = self::list_html( self::terms_of( $taxonomy ), false );
			if ( '' !== $list ) {
				$html .= '<section class="baza-helper-sitemap__group" data-taxonomy="' . esc_attr( $taxonomy ) . '">' . ( $s['headings'] ? '<h2>' . esc_html( $object->labels->name ) . '</h2>' : '' ) . $list . '</section>';
			}
		}
		$html = '' === $html ? '' : '<nav class="baza-helper-sitemap" aria-label="' . esc_attr__( 'Sitemap', 'baza-helper' ) . '">' . $html . '</nav>';
		set_transient( $key, $html, DAY_IN_SECONDS );
		return $html;
	}

	/** The sitemap for the page being served, with its stylesheet. */
	private static function printed(): string {
		$html = self::render();
		if ( '' !== $html ) {
			Assets::front( 'widgets' );
		}
		return $html;
	}

	public static function shortcode(): string {
		// The list is built with escaping; what a filter changes it into is cleaned to the HTML a post may hold.
		return wp_kses_post( (string) apply_filters( 'baza_helper_html_sitemap_html', self::printed() ) );
	}

	// ── Settings tab ─────────────────────────────────────────────────────────

	private static function authorize(): void {
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	public static function ajax_save(): void {
		self::authorize();
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_html_sitemap' ) ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Sanitized by self::sanitize(); nonce verified in authorize().
		self::forget();
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	/** Makes a draft page that holds the shortcode (a page that already has it is offered instead). */
	public static function ajax_create(): void {
		self::authorize();
		if ( ! current_user_can( 'publish_pages' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		$existing = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				's'              => '[baza_helper_html_sitemap]',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $existing ) {
			wp_send_json_success(
				array(
					'message' => __( 'A page with the sitemap already exists.', 'baza-helper' ),
					'edit'    => (string) get_edit_post_link( (int) $existing[0], 'raw' ),
				)
			);
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => __( 'Sitemap', 'baza-helper' ),
				'post_content' => '[baza_helper_html_sitemap]',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			wp_send_json_error( array( 'message' => $id->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'message' => __( 'The page is created as a draft. Open it, check it and publish.', 'baza-helper' ),
				'edit'    => (string) get_edit_post_link( $id, 'raw' ),
			)
		);
	}
}

HtmlSitemap::boot();

}

namespace {
	if ( ! function_exists( 'baza_helper_html_sitemap' ) ) {
		/** Prints (or returns) the HTML sitemap in a theme template. */
		function baza_helper_html_sitemap( bool $echo = true ): string { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.echoFound -- Same shape as WordPress's own template functions.
			$html = \BazaHelper\HtmlSitemap::shortcode();
			if ( $echo ) {
				echo wp_kses( $html, baza_helper_allowed_html() );
			}
			return $html;
		}
	}
}
