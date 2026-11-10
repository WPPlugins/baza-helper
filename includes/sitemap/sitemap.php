<?php
/**
 * The site's own XML sitemap: `/sitemap.xml` (the index) and `/sitemap-posts-{type}-{n}.xml`, `sitemap-terms-{taxonomy}-{n}.xml`, `sitemap-users-{n}.xml`.
 *
 * Why not WordPress's own: its pages come without a modification date for terms and authors, without pictures and without the links between the
 * languages of a page. This one gives every post its real modification date, its pictures (the featured one and the first few in the text)
 * and, on a multilingual site, `hreflang` links to the translations. Pages set to noindex, with another canonical address or under a password stay out.
 *
 * Off by default: the switch is "Use the Baza Helper sitemap" on the Technical SEO tab (`baza_helper_seo_technical[sitemap_own]`). While it is on, WordPress's
 * `wp-sitemap.xml` is switched off and redirects here, and robots.txt names this one. It steps aside, as the rest of Technical SEO does,
 * when another SEO plugin owns the sitemap. The files are kept for twelve hours and made again when a post, a term or the settings change.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

use BazaHelper\Landing\TechnicalSEO;

defined( 'ABSPATH' ) || exit;

final class Sitemap {

	/** Most addresses in one file (the limit of the protocol is 50000; smaller files are made quickly). */
	public const PER_FILE = 1000;

	private const VERSION = 'baza_helper_sitemap_version';
	private const IMAGES  = 5;

	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'serve' ), -30 );
		foreach ( array( 'deleted_post', 'trashed_post', 'untrashed_post', 'created_term', 'edited_term', 'delete_term', 'profile_update', 'user_register', 'deleted_user', 'update_option_baza_helper_seo_technical' ) as $hook ) {
			add_action( $hook, array( self::class, 'forget' ) );
		}
		add_action(
			'save_post',
			static function ( $post_id ): void {
				if ( ! wp_is_post_revision( (int) $post_id ) && ! wp_is_post_autosave( (int) $post_id ) ) {
					self::forget();
				}
			}
		);
	}

	/** Whether this sitemap is the one the site serves. */
	public static function active(): bool {
		if ( ! class_exists( '\BazaHelper\Landing\TechnicalSEO' ) || ! TechnicalSEO::owns() ) {
			return false;
		}
		$settings = TechnicalSEO::settings();
		return ! empty( $settings['sitemap'] ) && ! empty( $settings['sitemap_own'] );
	}

	public static function url(): string {
		return home_url( '/sitemap.xml' );
	}

	/** The address of the style sheet that makes the XML readable in a browser (search engines ignore it). */
	/**
	 * No style sheet is attached to the files any more: browsers are dropping XSLT (Chrome shows a warning on such a page), and search engines
	 * ignore it anyway. A browser that opens a sitemap gets a table made on the server instead (see view()).
	 */
	private static function pi(): string {
		return '';
	}

	public static function forget(): void {
		update_option( self::VERSION, (string) microtime( true ), false );
	}

	/**
	 * Which file an address asks for, from the part after the site's own path.
	 *
	 * @return array{kind:string,name:string,page:int}|null kind: index | posts | terms | users | legacy.
	 */
	public static function route( string $relative ): ?array {
		$relative = ltrim( $relative, '/' );
		if ( 'sitemap.xml' === $relative ) {
			return array( 'kind' => 'index', 'name' => '', 'page' => 1 );
		}
		if ( 'wp-sitemap.xml' === $relative ) {
			return array( 'kind' => 'legacy', 'name' => '', 'page' => 1 );
		}
		if ( preg_match( '/^sitemap-(posts|terms)-([a-z0-9_-]{1,40})-(\d{1,4})\.xml$/', $relative, $m ) ) {
			return array( 'kind' => $m[1], 'name' => $m[2], 'page' => max( 1, (int) $m[3] ) );
		}
		if ( preg_match( '/^sitemap-users-(\d{1,4})\.xml$/', $relative, $m ) ) {
			return array( 'kind' => 'users', 'name' => '', 'page' => max( 1, (int) $m[1] ) );
		}
		return null;
	}

	public static function serve(): void {
		if ( ! self::active() ) {
			return;
		}
		$path = (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH );
		$home = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( 0 !== strpos( $path, $home ) ) {
			return;
		}
		$route = self::route( substr( $path, strlen( $home ) ) );
		if ( ! $route ) {
			return;
		}
		if ( 'legacy' === $route['kind'] ) {
			wp_safe_redirect( self::url(), 301, 'Baza Helper' );
			exit;
		}
		$xml = '0' === (string) get_option( 'blog_public' ) ? '' : self::file( $route );
		if ( '' === $xml ) {
			status_header( 404 );
			nocache_headers();
			return; // The theme's 404 page.
		}
		status_header( 200 );
		header( 'Vary: Sec-Fetch-Dest' );
		header( 'X-Robots-Tag: noindex, follow' );
		// A person opening the address in a browser (the browser says "document"; crawlers and tools never do) sees a table; everything else gets the file.
		if ( self::is_browser_view() ) {
			header( 'Content-Type: text/html; charset=UTF-8' );
			header( 'Cache-Control: private, no-store' );
			echo self::view( $xml ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A whole HTML page made by view() from escaped values; wp_kses() would cut the document tags.
			exit;
		}
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'Cache-Control: public, max-age=3600' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by index() and urlset(), which escape every value.
		exit;
	}

	/** One file, from the cache or made now; '' when there is nothing at that address. @param array{kind:string,name:string,page:int} $route */
	private static function file( array $route ): string {
		$key  = 'baza_helper_sm_' . md5( get_option( self::VERSION, '0' ) . '|' . home_url() . '|' . wp_json_encode( $route ) );
		$hit  = get_transient( $key );
		if ( is_string( $hit ) ) {
			return $hit;
		}
		switch ( $route['kind'] ) {
			case 'index':
				$xml = self::index( self::index_rows() );
				break;
			case 'posts':
				$rows = self::post_rows( $route['name'], $route['page'] );
				$xml  = null === $rows ? '' : self::urlset( $rows );
				break;
			case 'terms':
				$rows = self::term_rows( $route['name'], $route['page'] );
				$xml  = null === $rows ? '' : self::urlset( $rows );
				break;
			default:
				$rows = self::user_rows( $route['page'] );
				$xml  = null === $rows ? '' : self::urlset( $rows );
		}
		set_transient( $key, $xml, 12 * HOUR_IN_SECONDS );
		return $xml;
	}

	/** The post types the settings list that exist and are public. @return string[] */
	private static function post_types(): array {
		$wanted = (array) TechnicalSEO::settings()['post_types'];
		return array_values( array_filter( $wanted, static fn( $type ) => post_type_exists( $type ) && 'attachment' !== $type && is_post_type_viewable( $type ) ) );
	}

	/** @return string[] */
	private static function taxonomies(): array {
		if ( empty( TechnicalSEO::settings()['taxonomies'] ) ) {
			return array();
		}
		$names = array_keys( get_taxonomies( array( 'public' => true ) ) );
		return array_values( array_diff( $names, array( 'post_format' ) ) );
	}

	/** @return array<int,array{loc:string,lastmod:string}> The files of the index. */
	private static function index_rows(): array {
		$rows = array();
		foreach ( self::post_types() as $type ) {
			$query = new \WP_Query( self::post_args( $type, 1, 1, 'modified', 'DESC' ) );
			if ( ! $query->found_posts ) {
				continue;
			}
			$last = $query->posts ? (string) $query->posts[0]->post_modified_gmt : '';
			for ( $page = 1, $pages = (int) ceil( $query->found_posts / self::PER_FILE ); $page <= $pages; $page++ ) {
				$rows[] = array( 'loc' => home_url( '/sitemap-posts-' . $type . '-' . $page . '.xml' ), 'lastmod' => self::date( $last ) );
			}
		}
		foreach ( self::taxonomies() as $taxonomy ) {
			$count = (int) wp_count_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true ) );
			for ( $page = 1, $pages = (int) ceil( $count / self::PER_FILE ); $page <= $pages; $page++ ) {
				$rows[] = array( 'loc' => home_url( '/sitemap-terms-' . $taxonomy . '-' . $page . '.xml' ), 'lastmod' => '' );
			}
		}
		if ( ! empty( TechnicalSEO::settings()['users'] ) ) {
			$users = new \WP_User_Query( array( 'has_published_posts' => true, 'number' => 1, 'fields' => 'ID', 'count_total' => true ) );
			for ( $page = 1, $pages = (int) ceil( $users->get_total() / self::PER_FILE ); $page <= $pages; $page++ ) {
				$rows[] = array( 'loc' => home_url( '/sitemap-users-' . $page . '.xml' ), 'lastmod' => '' );
			}
		}
		return $rows;
	}

	/** The arguments of the posts query for a file (and, with one per page, for the count and the newest date of the index). */
	private static function post_args( string $type, int $page, int $per_page, string $orderby = 'ID', string $order = 'ASC' ): array {
		return array(
			'post_type'              => $type,
			'post_status'            => 'publish',
			'posts_per_page'         => $per_page > 1 ? $per_page : 1,
			'paged'                  => $page,
			'orderby'                => $orderby,
			'order'                  => $order,
			'has_password'           => false,
			'lang'                   => '', // Polylang: every language, not the one of the request.
			'post__not_in'           => TechnicalSEO::noindex_ids(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- A short list of ids.
			'no_found_rows'          => 1 !== $per_page,
			'update_post_term_cache' => false,
			'ignore_sticky_posts'    => true,
		);
	}

	/** @return array<int,array<string,mixed>>|null The addresses of a file, null when the type or the page does not exist. */
	private static function post_rows( string $type, int $page ): ?array {
		if ( ! in_array( $type, self::post_types(), true ) ) {
			return null;
		}
		$args           = self::post_args( $type, $page, self::PER_FILE );
		$args['fields'] = 'ids';
		$query          = new \WP_Query( $args );
		if ( ! $query->posts ) {
			return 1 === $page ? array() : null;
		}
		$settings = TechnicalSEO::settings();
		$front    = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$langs    = ! empty( $settings['sitemap_hreflang'] ) && class_exists( '\BazaHelper\Translate\Content' ) && \BazaHelper\Translate\Content::is_multilingual();
		$rows     = array();
		// The posts are read in small groups and let go of after each, so a file of a thousand long articles never sits in memory at once.
		foreach ( array_chunk( array_map( 'intval', $query->posts ), 100 ) as $group ) {
			_prime_post_caches( $group, false, true );
			foreach ( $group as $post_id ) {
				$post = get_post( $post_id );
				if ( ! $post ) {
					continue;
				}
				if ( empty( $rows ) && 1 === $page && 'post' === $type && 'posts' === get_option( 'show_on_front' ) && ! TechnicalSEO::home_excluded() ) {
					$rows[] = array( 'loc' => home_url( '/' ), 'lastmod' => self::date( (string) $post->post_modified_gmt ) );
				}
				$row = array(
					'loc'     => $front && (int) $post->ID === $front ? home_url( '/' ) : (string) get_permalink( $post ),
					'lastmod' => self::date( (string) $post->post_modified_gmt ),
				);
				if ( ! empty( $settings['sitemap_images'] ) ) {
					$row['images'] = self::images( $post );
				}
				if ( $langs ) {
					$row['alternates'] = self::alternates( (int) $post->ID );
				}
				/**
				 * One address of the sitemap; false leaves it out.
				 *
				 * @param array    $row  loc, lastmod, images, alternates.
				 * @param \WP_Post $post The post.
				 */
				$row = apply_filters( 'baza_helper_sitemap_post', $row, $post );
				if ( $row ) {
					$rows[] = $row;
				}
				clean_post_cache( $post_id );
			}
		}
		return $rows;
	}

	/** The featured picture and the first few of the text, as absolute addresses. @return string[] */
	private static function images( \WP_Post $post ): array {
		$out   = array();
		$thumb = get_the_post_thumbnail_url( $post, 'full' );
		if ( $thumb ) {
			$out[] = $thumb;
		}
		if ( preg_match_all( '/<img\b[^>]*\bsrc\s*=\s*["\']([^"\']+)["\']/i', (string) $post->post_content, $found ) ) {
			foreach ( $found[1] as $src ) {
				$src = html_entity_decode( $src );
				if ( 0 === strpos( $src, '//' ) ) {
					$src = set_url_scheme( $src );
				} elseif ( 0 === strpos( $src, '/' ) ) {
					$src = home_url( $src );
				}
				if ( 0 === strpos( $src, 'http' ) && ! preg_match( '#/(?:emoji|smilies)/#', $src ) ) {
					$out[] = $src;
				}
			}
		}
		return self::pictures( $out );
	}

	/**
	 * One address per picture: the same file in several sizes (name-1024x640.png, name-scaled.png, name.png) is one picture, given as its
	 * scaled or full-size file, not as a thumbnail.
	 *
	 * @param string[] $urls In the order of the page.
	 * @return string[]
	 */
	public static function pictures( array $urls ): array {
		$best = array();
		foreach ( $urls as $url ) {
			$full = (string) preg_replace( '/-\d{2,5}x\d{2,5}(?=\.[A-Za-z0-9]+(?:\?.*)?$)/', '', $url );
			$key  = (string) preg_replace( '/-scaled(?=\.[A-Za-z0-9]+(?:\?.*)?$)/', '', $full );
			if ( ! isset( $best[ $key ] ) || ( $full !== $key && $best[ $key ] === $key ) ) {
				$best[ $key ] = $full;
			}
		}
		return array_slice( array_values( $best ), 0, self::IMAGES );
	}

	/** Country codes that sites use as the slug of a language, and the language code a search engine wants. */
	private const SLUGS = array( 'ua' => 'uk', 'jp' => 'ja', 'cz' => 'cs', 'se' => 'sv', 'dk' => 'da', 'gr' => 'el', 'kz' => 'kk', 'by' => 'be', 'si' => 'sl', 'ee' => 'et', 'rs' => 'sr' );

	/**
	 * The hreflang value of a language slug. Polylang (and others) name a language by whatever slug the site chose ("ua" for Ukrainian), but
	 * hreflang wants the language code ("uk"), plus the region only where two languages of the site share the code (en-us, en-gb).
	 *
	 * @param string               $slug    The slug.
	 * @param array<string,string> $locales Slug => locale of the site's languages ("uk" => "uk_UA"); read from Polylang when empty.
	 */
	public static function hreflang( string $slug, array $locales = array() ): string {
		if ( 'x-default' === $slug ) {
			return $slug;
		}
		if ( ! $locales && function_exists( 'pll_languages_list' ) ) {
			$slugs   = (array) pll_languages_list( array( 'fields' => 'slug' ) );
			$by_slug = (array) pll_languages_list( array( 'fields' => 'locale' ) );
			foreach ( $slugs as $i => $one ) {
				$locales[ (string) $one ] = (string) ( $by_slug[ $i ] ?? '' );
			}
		}
		$locale = strtolower( str_replace( '_', '-', (string) ( $locales[ $slug ] ?? '' ) ) );
		if ( '' === $locale ) {
			return self::SLUGS[ strtolower( $slug ) ] ?? strtolower( $slug );
		}
		list( $language ) = explode( '-', $locale );
		$same             = 0;
		foreach ( $locales as $other ) {
			$same += 0 === strpos( strtolower( str_replace( '_', '-', (string) $other ) ), $language . '-' ) || strtolower( (string) $other ) === $language ? 1 : 0;
		}
		return $same > 1 ? $locale : $language;
	}

	/** The translations of a post as [ language => address ] (the post itself among them); empty when it has none. @return array<string,string> */
	private static function alternates( int $post_id ): array {
		$map = \BazaHelper\Translate\Content::translations( $post_id );
		if ( count( $map ) < 2 ) {
			return array();
		}
		$hidden = TechnicalSEO::noindex_ids();
		$out    = array();
		foreach ( $map as $lang => $id ) {
			if ( 'publish' === get_post_status( $id ) && ! in_array( (int) $id, $hidden, true ) && ! post_password_required( $id ) ) {
				$out[ self::hreflang( (string) $lang ) ] = (string) get_permalink( $id );
			}
		}
		$default = self::hreflang( (string) \BazaHelper\Translate\Content::default_language() );
		if ( $default && isset( $out[ $default ] ) ) {
			$out['x-default'] = $out[ $default ];
		}
		return count( $out ) > 1 ? $out : array();
	}

	/** @return array<int,array<string,string>>|null */
	private static function term_rows( string $taxonomy, int $page ): ?array {
		if ( ! in_array( $taxonomy, self::taxonomies(), true ) ) {
			return null;
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'number'     => self::PER_FILE,
				'offset'     => ( $page - 1 ) * self::PER_FILE,
				'orderby'    => 'id',
				'lang'       => '',
			)
		);
		if ( is_wp_error( $terms ) || ( ! $terms && $page > 1 ) ) {
			return null;
		}
		$rows = array();
		foreach ( $terms as $term ) {
			$link = get_term_link( $term );
			if ( is_string( $link ) ) {
				$rows[] = array( 'loc' => $link, 'lastmod' => '' );
			}
		}
		return $rows;
	}

	/** @return array<int,array<string,string>>|null */
	private static function user_rows( int $page ): ?array {
		if ( empty( TechnicalSEO::settings()['users'] ) ) {
			return null;
		}
		$users = get_users( array( 'has_published_posts' => true, 'number' => self::PER_FILE, 'paged' => $page, 'orderby' => 'ID', 'fields' => array( 'ID' ) ) );
		if ( ! $users ) {
			return 1 === $page ? array() : null;
		}
		$rows = array();
		foreach ( $users as $user ) {
			$rows[] = array( 'loc' => get_author_posts_url( (int) $user->ID ), 'lastmod' => '' );
		}
		return $rows;
	}

	/** True for a browser that is showing the address as a page (the header Sec-Fetch-Dest: document). */
	public static function is_browser_view(): bool {
		return 'document' === strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '' ) ) );
	}

	/** The file as a readable page: the same table the style sheet used to make, built here. */
	public static function view( string $xml ): string {
		$doc = @simplexml_load_string( $xml ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		// A stand-alone page: the style system prints its stylesheet.
		wp_register_style( 'baza-helper-sitemap-view', BAZA_HELPER_URL . 'assets/css/sitemap-view.css', array(), BAZA_HELPER_VERSION );
		ob_start();
		wp_print_styles( 'baza-helper-sitemap-view' );
		$style_tag = (string) ob_get_clean();
		$out  = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,follow"><title>XML Sitemap</title>' . $style_tag . '</head><body><main><h1>XML Sitemap</h1>';
		if ( ! $doc ) {
			return $out . '</main></body></html>';
		}
		$ns = $doc->getNamespaces( true );
		$doc->registerXPathNamespace( 'sm', 'http://www.sitemaps.org/schemas/sitemap/0.9' );
		$doc->registerXPathNamespace( 'image', 'http://www.google.com/schemas/sitemap-image/1.1' );
		$doc->registerXPathNamespace( 'xhtml', 'http://www.w3.org/1999/xhtml' );
		$row = static function ( $loc, $lastmod ): string {
			return '<td><a href="' . esc_url( $loc ) . '">' . esc_html( $loc ) . '</a></td><td class="n">' . esc_html( substr( (string) $lastmod, 0, 10 ) ) . '</td>';
		};
		if ( 'sitemapindex' === $doc->getName() ) {
			$items = $doc->xpath( '/sm:sitemapindex/sm:sitemap' ) ?: array();
			$out  .= '<p class="lead">' . count( $items ) . ' sitemaps. Made for search engines; this table is only a view of the file.</p><table><thead><tr><th>Sitemap</th><th>Last modified</th></tr></thead><tbody>';
			foreach ( $items as $item ) {
				$out .= '<tr>' . $row( (string) $item->children( $ns[''] ?? '' )->loc, (string) $item->children( $ns[''] ?? '' )->lastmod ) . '</tr>';
			}
			return $out . '</tbody></table></main></body></html>';
		}
		$items = $doc->xpath( '/sm:urlset/sm:url' ) ?: array();
		$out  .= '<p class="lead">' . count( $items ) . ' addresses. Made for search engines; this table is only a view of the file.</p><table><thead><tr><th>Address</th><th>Last modified</th><th>Languages</th><th>Pictures</th></tr></thead><tbody>';
		foreach ( $items as $item ) {
			$item->registerXPathNamespace( 'xhtml', 'http://www.w3.org/1999/xhtml' );
			$item->registerXPathNamespace( 'image', 'http://www.google.com/schemas/sitemap-image/1.1' );
			$langs = $item->xpath( 'xhtml:link[@hreflang!="x-default"]' ) ?: array();
			$pics  = $item->xpath( 'image:image' ) ?: array();
			$kids  = $item->children( $ns[''] ?? '' );
			$out  .= '<tr>' . $row( (string) $kids->loc, (string) $kids->lastmod ) . '<td class="n"><span class="pill">' . count( $langs ) . '</span></td><td class="n"><span class="pill">' . count( $pics ) . '</span></td></tr>';
		}
		return $out . '</tbody></table></main></body></html>';
	}

	/** A date of the database (GMT) as the protocol wants it. */
	public static function date( string $gmt ): string {
		$time = '' !== $gmt && '0000-00-00 00:00:00' !== $gmt ? strtotime( $gmt . ' UTC' ) : false;
		return $time ? gmdate( 'c', $time ) : '';
	}

	/** @param array<int,array{loc:string,lastmod?:string}> $rows */
	public static function index( array $rows ): string {
		$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . self::pi() . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $rows as $row ) {
			$out .= "\t<sitemap><loc>" . esc_url( $row['loc'] ) . '</loc>' . ( ! empty( $row['lastmod'] ) ? '<lastmod>' . esc_html( $row['lastmod'] ) . '</lastmod>' : '' ) . "</sitemap>\n";
		}
		return $out . "</sitemapindex>\n";
	}

	/** @param array<int,array<string,mixed>> $rows loc, lastmod, images (addresses), alternates (language => address). */
	public static function urlset( array $rows ): string {
		$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . self::pi() . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
		foreach ( $rows as $row ) {
			$out .= "\t<url><loc>" . esc_url( (string) $row['loc'] ) . '</loc>';
			if ( ! empty( $row['lastmod'] ) ) {
				$out .= '<lastmod>' . esc_html( (string) $row['lastmod'] ) . '</lastmod>';
			}
			foreach ( (array) ( $row['alternates'] ?? array() ) as $lang => $href ) {
				$out .= '<xhtml:link rel="alternate" hreflang="' . esc_attr( (string) $lang ) . '" href="' . esc_url( (string) $href ) . '"/>';
			}
			foreach ( (array) ( $row['images'] ?? array() ) as $image ) {
				$out .= '<image:image><image:loc>' . esc_url( (string) $image ) . '</image:loc></image:image>';
			}
			$out .= "</url>\n";
		}
		return $out . "</urlset>\n";
	}
}

Sitemap::boot();
