<?php
namespace BazaHelper\Landing;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class TechnicalSEO {
	const OPTION = 'baza_helper_seo_technical';
	public static function settings(): array {
		return array_replace(
			array(
				'ownership'  => 'auto',
				'robots'     => true,
				'sitemap'    => true,
				'sitemap_own'      => false,
				'sitemap_images'   => true,
				'sitemap_hreflang' => true,
				'article_schema' => true,
				'social_meta'    => true,
				'post_types' => array( 'page', 'post' ),
				'users'      => false,
				'taxonomies' => false,
				'disallow'   => '',
				'allow'      => '',
			),
			(array) get_option( self::OPTION, array() )
		); }
	public static function owner(): string {
		return SEO::external_owner(); }
	public static function physical_robots(): bool {
		return is_file( baza_helper_root_dir() . 'robots.txt' ) || ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) && is_file( rtrim( sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ), '/' ) . '/robots.txt' ) ); }
	public static function owns(): bool {
		return self::settings()['ownership'] !== 'external' && self::owner() === '' && (bool) apply_filters( 'baza_helper_technical_seo_can_own', true ); }
	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_technical_seo_save', array( self::class, 'save' ) );
		add_filter( 'robots_txt', array( self::class, 'robots' ), 50, 2 );
		add_filter(
			'wp_sitemaps_enabled',
			static function ( $enabled ) {
				return self::owns() ? $enabled && self::settings()['sitemap'] && ! self::own_sitemap() : $enabled;
			}
		);
		add_filter(
			'wp_sitemaps_post_types',
			static function ( $types ) {
				if ( ! self::owns() ) {
					return $types;
				}return array_intersect_key( $types, array_fill_keys( self::settings()['post_types'], true ) );
			}
		);
		add_filter(
			'wp_sitemaps_add_provider',
			static function ( $provider, $name ) {
				if ( ! self::owns() ) {
					return $provider;
				}if ( in_array( $name, array( 'users', 'taxonomies' ), true ) && ! self::settings()[ $name ] ) {
					return false;
				}return $name === 'posts' ? new TechnicalSitemapPosts() : $provider;
			},
			10,
			2
		);
		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'query' ), 20, 2 );
		add_action( 'template_redirect', array( self::class, 'alias' ), -25 );
	}
	/** The Baza Helper sitemap is the one the site serves (WordPress's own is off then). */
	public static function own_sitemap(): bool {
		return class_exists( '\\BazaHelper\\Sitemap' ) && \BazaHelper\Sitemap::active(); }
	public static function sitemap_url(): string {
		if ( self::own_sitemap() ) {
			return \BazaHelper\Sitemap::url(); }
		$server = wp_sitemaps_get_server();
		return $server ? $server->index->get_index_url() : home_url( '/wp-sitemap.xml' ); }
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = array( 'ownership' => ( $input['ownership'] ?? 'auto' ) === 'external' ? 'external' : 'auto' );
		foreach ( array( 'robots', 'sitemap', 'sitemap_own', 'sitemap_images', 'sitemap_hreflang', 'article_schema', 'social_meta', 'users', 'taxonomies' )as$key ) {
			$out[ $key ] = ! empty( $input[ $key ] );}
		$public = get_post_types( array( 'public' => true ) );
		unset( $public['attachment'] );
		$out['post_types'] = array_values( array_intersect( (array) ( $input['post_types'] ?? array() ), array_keys( $public ) ) );
		foreach ( array( 'allow', 'disallow' )as$key ) {
			$paths = array();
			foreach ( array_slice( preg_split( '/\R/', (string) ( $input[ $key ] ?? '' ) ), 0, 50 )as$path ) {
				$path = trim( $path );
				// "test/" is meant as "/test/": the slash is added, not the whole line dropped.
				if ( $path !== '' && '/' !== $path[0] && '*' !== $path[0] ) {
					$path = '/' . $path; }
				if ( $path !== '' && ! preg_match( '/[\x00-\x20<>]/', $path ) && strlen( $path ) <= 1024 ) {
					$paths[] = $path;
				}
			}$out[ $key ] = implode( "\n", array_unique( $paths ) );}
		return $out;
	}
	public static function robots( string $output, bool $public ): string {
		if ( ! self::owns() || ! self::settings()['robots'] || self::physical_robots() ) {
			return $output;}
		// Preserve other modules' groups and directives; remove only the core duplicate URL.
		$core  = self::sitemap_url();
		$lines = preg_split( '/\R/', $output );
		$out   = array();
		foreach ( $lines as$line ) {
			if ( preg_match( '/^Sitemap:\s*(\S+)\s*$/i', $line, $m ) && $m[1] === $core ) {
				continue;
			}$out[] = $line;}
		$settings = self::settings();
		$added    = array();
		foreach ( array(
			'disallow' => 'Disallow',
			'allow'    => 'Allow',
		)as$key => $label ) {
			foreach ( preg_split( '/\R/', $settings[ $key ] )as$path ) {
				if ( $path !== '' ) {
					$added[] = $label . ': ' . $path;}
			}
		}
		if ( $added ) {
			// Into the existing "User-agent: *" group when there is one, otherwise a group of its own.
			$at = null;
			foreach ( $out as $i => $line ) {
				if ( null === $at && preg_match( '/^User-agent:\s*\*\s*$/i', $line ) ) {
					$at = $i; }
				if ( null !== $at && $i >= $at && '' === trim( $line ) ) {
					$at = $i;
					break; }
				if ( null !== $at && $i === count( $out ) - 1 ) {
					$at = $i + 1; }
			}
			if ( null !== $at ) {
				array_splice( $out, $at, 0, $added );
			} else {
				$out[] = '';
				$out[] = 'User-agent: *';
				$out   = array_merge( $out, $added ); }
		}
		// Site privacy remains owned by Settings > Reading; never silently enable indexing.
		if ( $public && $settings['sitemap'] && ( self::own_sitemap() || wp_sitemaps_get_server()->sitemaps_enabled() ) ) {
			$out[] = '';
			$out[] = 'Sitemap: ' . $core;}
		return rtrim( implode( "\n", $out ) ) . "\n";
	}
	public static function noindex_ids(): array {
		global $wpdb;
		$ids  = array();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id,meta_value FROM {$wpdb->postmeta} WHERE meta_key=%s", '_baza_helper_seo' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
		foreach ( $rows as$row ) {
			$seo = maybe_unserialize( $row->meta_value );
			if ( is_array( $seo ) && ( $seo['ownership'] ?? 'auto' ) !== 'external' && ( ! empty( $seo['noindex'] ) || ( ! empty( $seo['canonical'] ) && untrailingslashit( $seo['canonical'] ) !== untrailingslashit( get_permalink( $row->post_id ) ) ) ) ) {
				$ids[] = (int) $row->post_id;}
		}
		$global = (array) get_option( OPTION, array() );
		$seo    = $global['seo'] ?? array();
		$page   = (int) ( $global['page_id'] ?? get_option( 'page_on_front' ) );
		if ( ! $page ) {
			$page = (int) get_option( 'page_on_front' );}
		if ( $page && ( ! empty( $seo['noindex'] ) || ( ! empty( $seo['canonical'] ) && untrailingslashit( $seo['canonical'] ) !== untrailingslashit( get_permalink( $page ) ) ) ) && ( $seo['ownership'] ?? 'auto' ) !== 'external' && ! is_array( get_post_meta( $page, '_baza_helper_seo', true ) ) ) {
			$ids[] = $page;}
		return array_values( array_unique( $ids ) );
	}
	public static function home_excluded(): bool {
		$global = (array) get_option( OPTION, array() );
		$seo    = $global['seo'] ?? array();
		return get_option( 'show_on_front' ) === 'posts' && ( $seo['ownership'] ?? 'auto' ) !== 'external' && ( ! empty( $seo['noindex'] ) || ( ! empty( $seo['canonical'] ) && untrailingslashit( $seo['canonical'] ) !== untrailingslashit( home_url( '/' ) ) ) );
	}
	public static function query( array $args, string $type ): array {
		if ( ! self::owns() ) {
			return $args;}
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- A short list of ids, not a query on the whole table.
		$args['post__not_in'] = array_values( array_unique( array_merge( (array) ( $args['post__not_in'] ?? array() ), self::noindex_ids() ) ) );
		$args['has_password'] = false;
		return $args;
	}
	public static function alias(): void {
		if ( ! self::owns() || ! self::settings()['sitemap'] || self::own_sitemap() ) {
			return;}
		$path = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH );
		if ( $path !== wp_parse_url( home_url( '/sitemap.xml' ), PHP_URL_PATH ) ) {
			return;}
		$server = wp_sitemaps_get_server();
		if ( ! $server || ! $server->sitemaps_enabled() ) {
			return;}
		wp_safe_redirect( self::sitemap_url(), 301, 'Baza Helper' );
		exit;
	}
	public static function save(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		$clean = self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_technical_seo' ) );
		update_option( self::OPTION, $clean, false );
		if ( class_exists( '\BazaHelper\Optimization\Storage' ) ) {
			\BazaHelper\Optimization\Storage::purge();
		}
		wp_send_json_success(
			array(
				'message' => __( 'Settings saved.', 'baza-helper' ),
				// What was really stored, so the fields show it (a path typed without its slash, a line dropped).
				'fields'  => array(
					'baza_helper_technical_seo[disallow]' => $clean['disallow'],
					'baza_helper_technical_seo[allow]'    => $clean['allow'],
				),
			)
		);
	}
}

/** Core rendering/pagination retained; only its synthetic nonindexable homepage is removed. */
class TechnicalSitemapPosts extends \WP_Sitemaps_Posts {
	public function get_url_list( $page_num, $post_type = '' ) {
		$list = parent::get_url_list( $page_num, $post_type );
		if ( TechnicalSEO::home_excluded() ) {
			$list = array_values(
				array_filter(
					$list,
					static function ( $row ) {
						return untrailingslashit( $row['loc'] ?? '' ) !== untrailingslashit( home_url( '/' ) );
					}
				)
			);}
		return $list;
	}
	public function get_max_num_pages( $post_type = '' ) {
		if ( $post_type === 'page' && TechnicalSEO::home_excluded() ) {
			$args                  = $this->get_posts_query_args( $post_type );
			$args['no_found_rows'] = false;
			$args['fields']        = 'ids';
			$query                 = new \WP_Query( $args );
			return (int) $query->max_num_pages;}
		return parent::get_max_num_pages( $post_type );
	}
}
