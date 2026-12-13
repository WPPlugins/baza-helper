<?php
/**
 * Breadcrumbs: the way from the home page to the page being read, for every kind of page - a page and its parents, a post and its category (with the
 * category's parents), a product and its shop, a custom post type and its archive, categories, tags, authors, dates, search and 404.
 *
 * Put it into a layout with the shortcode `[baza_helper_breadcrumbs]` (the older `[baza_breadcrumbs]` still works) (any page builder, a text widget), the function `baza_helper_breadcrumbs()` (a template), the
 * block "Baza breadcrumbs" (block themes and the editor), or let it print itself above the content (setting). It carries the markup search engines read
 * (BreadcrumbList as JSON-LD) unless an SEO plugin already prints it. Off with the tool's own switch (dashboard). Filters: `baza_helper_breadcrumbs_trail`
 * (the list of [label, address] before it is printed), `baza_helper_breadcrumbs_html`.
 *
 * @package BazaHelper
 */

namespace BazaHelper {

defined( 'ABSPATH' ) || exit;

final class Breadcrumbs {

	public const OPTION = 'baza_helper_breadcrumbs';

	/** @var bool Whether the schema was printed in this request (one per page). */
	private static bool $schema_done = false;

	/** @var bool Whether the small stylesheet was printed in this request. */
	private static bool $styled = false;

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'home_label'   => '',
			'separator'    => '›',
			'show_current' => 1,
			'link_current' => 0,
			'on_front'     => 0,
			'schema'       => 1,
			'auto'         => 'off',
		);
	}

	/** @return string[] Ready separators offered as quick links under the field. */
	public static function separators(): array {
		return array( '›', '/', '»', '|', '-', baza_helper_ui_icon( 'chevron-right', 12 ) );
	}

	/** @return array<string,array<string,bool>> The markup a separator may carry (text, a span, an icon, a small image). */
	public static function separator_tags(): array {
		$attrs = array(
			'class' => true,
			'style' => true,
		);
		$svg   = $attrs + array(
			'viewbox'         => true,
			'width'           => true,
			'height'          => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'd'               => true,
			'cx'              => true,
			'cy'              => true,
			'r'               => true,
			'x1'              => true,
			'x2'              => true,
			'y1'              => true,
			'y2'              => true,
			'points'          => true,
		);
		return array(
			'span'     => $attrs,
			'i'        => $attrs,
			'b'        => $attrs,
			'em'       => $attrs,
			'strong'   => $attrs,
			'img'      => $attrs + array(
				'src'    => true,
				'alt'    => true,
				'width'  => true,
				'height' => true,
			),
			'svg'      => $svg,
			'path'     => $svg,
			'circle'   => $svg,
			'line'     => $svg,
			'polyline' => $svg,
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::defaults() ) : array() );
	}

	/**
	 * @param mixed $input Posted settings.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$sep   = trim( wp_kses( (string) ( $input['separator'] ?? '›' ), self::separator_tags() ) );
		return array(
			'home_label'   => mb_substr( sanitize_text_field( (string) ( $input['home_label'] ?? '' ) ), 0, 60 ),
			'separator'    => '' !== $sep && strlen( $sep ) <= 500 ? $sep : '›',
			'show_current' => empty( $input['show_current'] ) ? 0 : 1,
			'link_current' => empty( $input['link_current'] ) ? 0 : 1,
			'on_front'     => empty( $input['on_front'] ) ? 0 : 1,
			'schema'       => empty( $input['schema'] ) ? 0 : 1,
			'auto'         => 'above_content' === ( $input['auto'] ?? '' ) ? 'above_content' : 'off',
		);
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_breadcrumbs_save', array( self::class, 'ajax_save' ) );
		add_shortcode( 'baza_helper_breadcrumbs', array( self::class, 'shortcode' ) );
		add_shortcode( 'baza_breadcrumbs', array( self::class, 'shortcode' ) ); // The first name, kept so pages that use it keep working.
		add_action( 'init', array( self::class, 'register_block' ) );
		if ( 'above_content' === self::settings()['auto'] ) {
			add_filter( 'the_content', array( self::class, 'above_content' ), 5 );
		}
	}

	public static function ajax_save(): void {
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_breadcrumbs' ) ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Sanitized by self::sanitize(); nonce verified above.
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	// ── The way ───────────────────────────────────────────────────────

	/** @return array{0:string,1:string} The home page: label, address. */
	private static function home(): array {
		$label = (string) self::settings()['home_label'];
		$url   = function_exists( 'pll_home_url' ) ? (string) pll_home_url() : home_url( '/' );
		return array( '' !== $label ? $label : __( 'Home', 'baza-helper' ), $url );
	}

	/** The ancestors of a term, nearest to the top first, then the term itself. @return array<int,array{0:string,1:string}> */
	private static function term_chain( \WP_Term $term ): array {
		$chain = array();
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $id ) {
			$parent = get_term( (int) $id, $term->taxonomy );
			if ( $parent instanceof \WP_Term ) {
				$chain[] = array( $parent->name, (string) get_term_link( $parent ) );
			}
		}
		$chain[] = array( $term->name, (string) get_term_link( $term ) );
		return $chain;
	}

	/**
	 * The category-like term a post is shown under: the one an SEO plugin marked as main, else the deepest one. The main term counts only
	 * while the post still has it: the mark stays in the post's meta after the category is unticked or deleted, and used to show a category
	 * the post is not in (the default "Empty").
	 */
	private static function main_term( int $post_id, string $taxonomy ): ?\WP_Term {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! is_array( $terms ) || ! $terms ) {
			return null;
		}
		$terms = array_values( array_filter( $terms, static fn( $term ): bool => $term instanceof \WP_Term ) );
		if ( ! $terms ) {
			return null;
		}
		foreach ( array( '_yoast_wpseo_primary_' . $taxonomy, 'rank_math_primary_' . $taxonomy ) as $key ) {
			$id = (int) get_post_meta( $post_id, $key, true );
			if ( $id ) {
				foreach ( $terms as $term ) {
					if ( (int) $term->term_id === $id ) {
						return $term;
					}
				}
			}
		}
		usort(
			$terms,
			static fn( \WP_Term $a, \WP_Term $b ): int => count( get_ancestors( $b->term_id, $taxonomy, 'taxonomy' ) ) <=> count( get_ancestors( $a->term_id, $taxonomy, 'taxonomy' ) ) ?: $a->term_id <=> $b->term_id
		);
		return $terms[0];
	}

	/** @return array<int,array{0:string,1:string}> What lies between the home page and a single post, page or product. */
	/**
	 * The blog's own page (Settings, Reading, "Posts page") as the one crumb that leads to the posts: empty when the posts are the front
	 * page. Posts, their categories and tags, and the date and author archives all hang under it.
	 *
	 * @return array<int,array{0:string,1:string}>
	 */
	private static function blog_root(): array {
		$blog = (int) get_option( 'page_for_posts' );
		if ( ! $blog || 'page' !== get_option( 'show_on_front' ) || 'publish' !== get_post_status( $blog ) ) {
			return array();
		}
		return array( array( wp_strip_all_tags( get_the_title( $blog ) ), (string) get_permalink( $blog ) ) );
	}

	private static function singular_path( \WP_Post $post ): array {
		$path = array();
		$type = get_post_type_object( $post->post_type );
		if ( 'attachment' === $post->post_type && $post->post_parent ) {
			$parent = get_post( $post->post_parent );
			return $parent ? array_merge( self::singular_path( $parent ), array( array( wp_strip_all_tags( get_the_title( $parent ) ), (string) get_permalink( $parent ) ) ) ) : array();
		}
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $id ) {
				$path[] = array( wp_strip_all_tags( get_the_title( (int) $id ) ), (string) get_permalink( (int) $id ) );
			}
			return $path;
		}
		if ( 'post' === $post->post_type ) {
			$path = array_merge( $path, self::blog_root() );
		} elseif ( $type && get_post_type_archive_link( $post->post_type ) ) {
			$path[] = array( (string) ( $type->labels->name ?? $post->post_type ), (string) get_post_type_archive_link( $post->post_type ) );
		}
		$taxonomy = 'post' === $post->post_type ? 'category' : ( 'product' === $post->post_type ? 'product_cat' : '' );
		if ( '' === $taxonomy ) {
			foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $name => $object ) {
				if ( $object->public && $object->hierarchical && get_the_terms( $post->ID, $name ) ) {
					$taxonomy = $name;
					break;
				}
			}
		}
		if ( '' !== $taxonomy && taxonomy_exists( $taxonomy ) ) {
			$term = self::main_term( $post->ID, $taxonomy );
			if ( $term ) {
				$path = array_merge( $path, self::term_chain( $term ) );
			}
		}
		return $path;
	}

	/**
	 * The way to the page being read: a list of [ label, address ]; the last one is the page itself (address '' when it is not to be a link).
	 *
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function trail(): array {
		$s     = self::settings();
		$trail = array( self::home() );
		$here  = null;

		if ( is_front_page() && ! is_paged() ) {
			if ( ! $s['on_front'] ) {
				return array();
			}
			$here = null;
		} elseif ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$trail = array_merge( $trail, self::singular_path( $post ) );
				$here  = array( wp_strip_all_tags( get_the_title( $post ) ), (string) get_permalink( $post ) );
			}
		} elseif ( is_home() ) {
			$blog = (int) get_option( 'page_for_posts' );
			$here = array( $blog ? wp_strip_all_tags( get_the_title( $blog ) ) : __( 'Blog', 'baza-helper' ), $blog ? (string) get_permalink( $blog ) : '' );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$object = get_taxonomy( $term->taxonomy );
				$types  = $object ? (array) $object->object_type : array();
				$type   = $types ? get_post_type_object( (string) $types[0] ) : null;
				if ( $type && 'post' !== $type->name && get_post_type_archive_link( $type->name ) ) {
					$trail[] = array( (string) $type->labels->name, (string) get_post_type_archive_link( $type->name ) );
				} elseif ( $type && 'post' === $type->name ) {
					$trail = array_merge( $trail, self::blog_root() );
				}
				$chain = self::term_chain( $term );
				$here  = array_pop( $chain );
				$trail = array_merge( $trail, $chain );
			}
		} elseif ( is_post_type_archive() ) {
			$object = get_queried_object();
			$here   = array( $object instanceof \WP_Post_Type ? (string) $object->labels->name : post_type_archive_title( '', false ), (string) get_post_type_archive_link( (string) get_query_var( 'post_type' ) ) );
		} elseif ( is_author() ) {
			$trail  = array_merge( $trail, self::blog_root() );
			$author = get_queried_object();
			$here   = array( $author instanceof \WP_User ? sprintf( /* translators: %s: author name. */ __( 'Author: %s', 'baza-helper' ), $author->display_name ) : __( 'Author', 'baza-helper' ), '' );
		} elseif ( is_date() ) {
			$trail = array_merge( $trail, self::blog_root() );
			if ( is_day() ) {
				$trail[] = array( get_the_date( 'Y' ), get_year_link( (int) get_the_date( 'Y' ) ) );
				$trail[] = array( get_the_date( 'F' ), get_month_link( (int) get_the_date( 'Y' ), (int) get_the_date( 'n' ) ) );
				$here    = array( get_the_date( 'j' ), '' );
			} elseif ( is_month() ) {
				$trail[] = array( get_the_date( 'Y' ), get_year_link( (int) get_the_date( 'Y' ) ) );
				$here    = array( get_the_date( 'F' ), '' );
			} else {
				$here = array( get_the_date( 'Y' ), '' );
			}
		} elseif ( is_search() ) {
			$here = array( sprintf( /* translators: %s: the search text. */ __( 'Search: %s', 'baza-helper' ), get_search_query() ), '' );
		} elseif ( is_404() ) {
			$here = array( __( 'Page not found', 'baza-helper' ), '' );
		}

		if ( $here ) {
			if ( ! $s['link_current'] ) {
				$here[1] = '';
			}
			$trail[] = $here;
		}
		$trail = (array) apply_filters( 'baza_helper_breadcrumbs_trail', $trail );
		if ( ! $s['show_current'] && count( $trail ) > 1 ) {
			array_pop( $trail );
		}
		return array_values( array_filter( $trail, static fn( $crumb ): bool => is_array( $crumb ) && '' !== (string) ( $crumb[0] ?? '' ) ) );
	}

	// ── Output ────────────────────────────────────────────────────────

	/** The few lines of CSS of the trail, added once through the style system (a trail printed late is styled from the footer). */
	private static function style(): string {
		if ( self::$styled ) {
			return '';
		}
		self::$styled = true;
		wp_register_style( 'baza-helper-breadcrumbs', false, array(), BAZA_HELPER_VERSION );
		wp_enqueue_style( 'baza-helper-breadcrumbs' );
		wp_add_inline_style( 'baza-helper-breadcrumbs', '.baza-helper-breadcrumbs ol{display:flex;flex-wrap:wrap;gap:.25em .5em;margin:0;padding:0;list-style:none}.baza-helper-breadcrumbs li{display:inline-flex;align-items:center;gap:.5em;margin:0}.baza-helper-breadcrumbs__sep{opacity:.55}.baza-helper-breadcrumbs__sep svg,.baza-helper-breadcrumbs__sep img{display:block}.baza-helper-breadcrumbs a{color:inherit;text-decoration:none}.baza-helper-breadcrumbs a:hover,.baza-helper-breadcrumbs a:focus-visible{text-decoration:underline}.baza-helper-breadcrumbs [aria-current]{opacity:.75}' );
		return '';
	}

	/**
	 * The breadcrumbs as HTML.
	 *
	 * @param array{class?:string,home?:string} $args Extra class, and a home label for this one place.
	 */
	public static function html( array $args = array() ): string {
		$trail = defined( 'REST_REQUEST' ) && REST_REQUEST
			? array( self::home(), array( __( 'Section', 'baza-helper' ), '' ), array( __( 'This page', 'baza-helper' ), '' ) ) // The block editor has no page to look at: a sample.
			: self::trail();
		if ( ! $trail ) {
			return '';
		}
		if ( ! empty( $args['home'] ) ) {
			$trail[0][0] = (string) $args['home'];
		}
		$s     = self::settings();
		$last  = count( $trail ) - 1;
		$items = '';
		$sep   = '<li class="baza-helper-breadcrumbs__sep" aria-hidden="true">' . wp_kses( (string) $s['separator'], self::separator_tags() ) . '</li>';
		foreach ( $trail as $i => $crumb ) {
			if ( $i > 0 ) {
				$items .= $sep;
			}
			if ( $i === $last ) {
				$items .= '<li><span aria-current="page">' . esc_html( $crumb[0] ) . '</span></li>';
			} elseif ( '' !== (string) $crumb[1] ) {
				$items .= '<li><a href="' . esc_url( $crumb[1] ) . '">' . esc_html( $crumb[0] ) . '</a></li>';
			} else {
				$items .= '<li><span>' . esc_html( $crumb[0] ) . '</span></li>';
			}
		}
		$class = 'baza-helper-breadcrumbs' . ( ! empty( $args['class'] ) ? ' ' . preg_replace( '/[^A-Za-z0-9_\- ]/', '', (string) $args['class'] ) : '' );
		$html  = self::style() . '<nav class="' . esc_attr( $class ) . '" aria-label="' . esc_attr__( 'Breadcrumb', 'baza-helper' ) . '"><ol>' . $items . '</ol></nav>';
		if ( $s['schema'] && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			$html .= self::schema( $trail );
		}
		// What a filter makes of it is cleaned to the HTML a post may hold (the list above is escaped as it is built; our own style and schema blocks only survive an unchanged result).
		$filtered = (string) apply_filters( 'baza_helper_breadcrumbs_html', $html, $trail );
		return $filtered === $html ? $html : wp_kses_post( $filtered );
	}

	/** The BreadcrumbList that search engines read (once per page, and not when an SEO plugin already prints it). @param array<int,array{0:string,1:string}> $trail Trail. */
	private static function schema( array $trail ): string {
		if ( self::$schema_done || ( class_exists( '\BazaHelper\Landing\SEO' ) && '' !== \BazaHelper\Landing\SEO::external_owner() ) ) {
			return '';
		}
		self::$schema_done = true;
		$list = array();
		foreach ( $trail as $i => $crumb ) {
			$item = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => $crumb[0],
			);
			if ( '' !== (string) $crumb[1] ) {
				$item['item'] = $crumb[1];
			}
			$list[] = $item;
		}
		return \BazaHelper\Output::json_ld(
			'baza-helper-breadcrumbs-schema',
			wp_json_encode(
			array(
				'@context'        => 'https://schema.org',
				'@type'           => 'BreadcrumbList',
				'itemListElement' => $list,
			),
			JSON_HEX_TAG | JSON_HEX_AMP
			)
		);
	}

	/** @param array<string,string>|string $atts Shortcode attributes: class, home. */
	public static function shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'class' => '',
				'home'  => '',
			),
			(array) $atts,
			'baza_helper_breadcrumbs'
		);
		return self::html( $atts );
	}

	/** Above the content of the single post being shown, when the setting says so. @param string $content Content. */
	public static function above_content( $content ) {
		if ( is_singular() && in_the_loop() && is_main_query() && ! is_front_page() && ! self::$schema_done && false === strpos( (string) $content, 'baza-helper-breadcrumbs' ) ) {
			return self::html() . $content;
		}
		return $content;
	}

	public static function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		\BazaHelper\Assets::register();
		register_block_type(
			'baza-helper/breadcrumbs',
			array(
				'api_version'     => 3,
				'title'           => __( 'Baza breadcrumbs', 'baza-helper' ),
				'description'     => __( 'The way from the home page to this page.', 'baza-helper' ),
				'category'        => 'design',
				'icon'            => 'arrow-right-alt',
				'editor_script'   => 'baza-helper-breadcrumbs-block',
				'render_callback' => static fn(): string => self::html(),
			)
		);
	}
}

Breadcrumbs::boot();
}

namespace {

if ( ! function_exists( 'baza_helper_breadcrumbs' ) ) {
	/**
	 * Prints (or returns) the breadcrumbs: for a theme template.
	 *
	 * @param array{class?:string,home?:string} $args Extra class, and a home label.
	 * @param bool                              $echo Print it (default) or return it.
	 */
	function baza_helper_breadcrumbs( array $args = array(), bool $echo = true ): string { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.echoFound -- Same shape as WordPress's own template functions.
		$html = \BazaHelper\Breadcrumbs::html( $args );
		if ( $echo ) {
			// The trail is escaped markup; the schema block is the script tag of Output::json_ld() and must reach the page as it is (wp_kses() would
			// cut the tag and leave the JSON as visible text).
			$schema = '';
			$trail  = (string) preg_replace_callback(
				'~<script\b[^>]*\bid="baza-helper-breadcrumbs-schema"[^>]*>.*?</script>~s',
				static function ( array $m ) use ( &$schema ): string {
					$schema = $m[0];
					return '';
				},
				$html
			);
			echo wp_kses( $trail, baza_helper_allowed_html() );
			echo $schema; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The script tag made by wp_get_inline_script_tag() in Output::json_ld(); the data is JSON encoded with the tag and ampersand escapes.
		}
		return $html;
	}
}

}
