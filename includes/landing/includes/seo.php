<?php
namespace BazaHelper\Landing;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class SEO {
	private static $printed        = false;
	private static $schema_printed = false;
	/** @var array<string,bool> The meta tags this class printed on the page (the social meta of the page completes the rest). */
	private static $sent           = array();
	public static function sent( string $key ): bool {
		return ! empty( self::$sent[ $key ] );
	}
	public static function boot(): void {
		add_action( 'wp_head', array( self::class, 'verification' ), 9 );
		add_action(
			'wp',
			static function (): void {
				if ( ! self::owns() ) {
					return; }
				remove_action( 'wp_head', 'rel_canonical' );
				add_filter( 'pre_get_document_title', array( self::class, 'title' ), 30 );
				add_filter( 'wp_robots', array( self::class, 'robots' ), 30 );
				add_action( 'wp_head', array( self::class, 'head' ), 10 );
				add_action( 'wp_footer', array( self::class, 'schema' ), 30 );
			}
		);
	}
	public static function external_owner(): string {
		$known = array(
			'WPSEO_VERSION'             => 'Yoast',
			'RANK_MATH_VERSION'         => 'Rank Math',
			'AIOSEO_VERSION'            => 'All in One SEO',
			'SEOPRESS_VERSION'          => 'SEOPress',
			'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework',
		);
		foreach ( $known as $constant => $name ) {
			if ( defined( $constant ) ) {
				return $name; }
		}
		return (string) apply_filters( 'baza_helper_seo_external_owner', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party or core hook.
	}
	public static function active(): bool {
		if ( is_admin() || is_feed() || is_404() ) {
			return false; }
		if ( is_singular() && is_array( get_post_meta( get_queried_object_id(), '_baza_helper_seo', true ) ) ) {
			return true; }
		if ( ( is_category() || is_tag() || is_tax() ) && is_array( get_term_meta( get_queried_object_id(), '_baza_helper_seo', true ) ) ) {
			return true; }
		$id = settings()['page_id'];
		return $id ? is_page( $id ) : is_front_page();
	}
	public static function owns(): bool {
		$owner = settings()['seo']['ownership'];
		// Force-own never silently overrides a known plugin; disable its output explicitly first.
		return self::active() && $owner !== 'external' && self::external_owner() === '' && (bool) apply_filters( 'baza_helper_seo_can_own', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party or core hook.
	}
	public static function expand( string $value ): string {
		return str_replace( array( '{{site_name}}', '{{year}}' ), array( get_bloginfo( 'name' ), gmdate( 'Y' ) ), $value ); }
	public static function canonical(): string {
		$configured = settings()['seo']['canonical'];
		if ( ! $configured && ( is_category() || is_tag() || is_tax() ) && get_queried_object() instanceof \WP_Term ) {
			$link = get_term_link( get_queried_object() );
			return is_wp_error( $link ) ? home_url( '/' ) : (string) $link; }
		return $configured ?: ( get_queried_object_id() ? (string) wp_get_canonical_url( get_queried_object_id() ) : home_url( '/' ) );
	}
	public static function title( string $original ): string {
		$value = settings()['seo']['title'];
		return $value !== '' ? self::expand( $value ) : $original; }
	public static function robots( array $robots ): array {
		$s = settings()['seo'];
		if ( $s['noindex'] ) {
			unset( $robots['index'] );
			$robots['noindex'] = true; } elseif ( empty( $robots['noindex'] ) ) {
			$robots['index'] = true; }
			if ( $s['nofollow'] ) {
				unset( $robots['follow'] );
				$robots['nofollow'] = true; } elseif ( empty( $robots['nofollow'] ) ) {
						$robots['follow'] = true; }
				foreach ( array( 'noarchive', 'nosnippet', 'noimageindex' ) as $key ) {
					if ( $s[ $key ] ) {
						$robots[ $key ] = true; }
				}
				foreach ( array( 'max_snippet', 'max_image_preview', 'max_video_preview' ) as $key ) {
					if ( $s[ $key ] !== '' ) {
						$robots[ str_replace( '_', '-', $key ) ] = $s[ $key ]; }
				}
				return $robots;
	}
	private static function meta( string $key, string $value, bool $property = false ): void {
		if ( $value !== '' ) {
			self::$sent[ $key ] = true;
			echo '<meta ' . ( $property ? 'property' : 'name' ) . '="' . esc_attr( $key ) . '" content="' . esc_attr( $value ) . '">' . "\n"; } }
	public static function head(): void {
		if ( self::$printed || ! self::owns() ) {
			return;
		} self::$printed = true;
		$s               = settings()['seo'];
		$title           = self::expand( $s['title'] );
		$description     = self::expand( $s['description'] );
		self::meta( 'description', $description );
		echo '<link rel="canonical" href="' . esc_url( self::canonical() ) . '">' . "\n";
		$og = array(
			'title'       => $s['og_title'] ?: $title,
			'description' => $s['og_description'] ?: $description,
			'url'         => self::canonical(),
			'type'        => $s['og_type'],
		);
		foreach ( $og as $key => $value ) {
			self::meta( 'og:' . $key, self::expand( (string) $value ), true ); }
		$image = wp_get_attachment_image_src( $s['og_image'], 'full' );
		if ( $image ) {
			self::meta( 'og:image', $image[0], true );
			self::meta( 'og:image:width', (string) $image[1], true );
			self::meta( 'og:image:height', (string) $image[2], true );
			self::meta( 'og:image:alt', $s['og_alt'], true ); }
		self::meta( 'twitter:card', $s['twitter_card'] );
		self::meta( 'twitter:title', self::expand( $s['twitter_title'] ?: $og['title'] ) );
		self::meta( 'twitter:description', self::expand( $s['twitter_description'] ?: $og['description'] ) );
		$twitter = wp_get_attachment_image_url( $s['twitter_image'] ?: $s['og_image'], 'full' );
		if ( $twitter ) {
			self::meta( 'twitter:image', $twitter );
			self::meta( 'twitter:image:alt', $s['og_alt'] ); }
	}
	public static function verification(): void {
		static $printed = false;
		if ( $printed ) {
			return;
		} $printed = true;
		$s         = array_replace( Settings::defaults()['seo'], (array) ( get_option( OPTION, array() )['seo'] ?? array() ) );
		foreach ( array(
			'google_verify'    => 'google-site-verification',
			'bing_verify'      => 'msvalidate.01',
			'pinterest_verify' => 'p:domain_verify',
		) as $key => $name ) {
			self::meta( $name, $s[ $key ] ); }
		if ( $s['custom_verify_name'] ) {
			self::meta( $s['custom_verify_name'], $s['custom_verify_value'] ); }
	}
	public static function schema(): void {
		if ( self::$schema_printed || ! self::owns() ) {
			return; }
		self::$schema_printed = true;
		$graph                = Schema::graph( self::canonical() );
		if ( $graph ) {
			wp_print_inline_script_tag(
				json(
					array(
						'@context' => 'https://schema.org',
						'@graph'   => $graph,
					)
				),
				array(
					'type' => 'application/ld+json',
					'id'   => 'baza-helper-landing-schema',
				)
			); }
	}
}
