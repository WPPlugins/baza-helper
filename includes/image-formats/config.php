<?php
namespace BazaHelper\ImageFormats;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
const OPTION      = 'baza_helper_image_formats';
const JOB_OPTION  = 'baza_helper_image_job';
const LOCK_OPTION = 'baza_helper_image_lock';
const MAP_PREFIX  = 'baza_helper_img_';
const CSS_PREFIX  = 'baza_helper_img_css_';
const CRON_HOOK   = 'baza_helper_image_formats_batch';
const SEEN_OPTION = 'baza_helper_image_seen';

final class Config {
	public static function defaults(): array {
		return array(
			'enabled'              => false,
			'webp'                 => true,
			'avif'                 => true,
			'webp_quality'         => 82,
			'avif_quality'         => 55,
			'batch_size'           => 2,
			'budget_seconds'       => 15,
			'max_megapixels'       => 24,
			'include_sizes'        => true,
			'include_original'     => true,
			'include_theme_assets' => true,
			'include_plugin_assets' => true,
			'discover'             => true,
			'auto_upload'          => true,
			'only_smaller'         => true,
			'rewrite_html'         => true,
			'rewrite_css'          => true,
			'dynamic_content'      => true,
			'purge_cache'          => true,
		);
	}
	public static function get(): array {
		$settings = array_replace( self::defaults(), (array) get_option( OPTION, array() ) );
		return $settings; }
	/** The formats a page may be given, best first. */
	public static function delivery_formats(): array {
		$formats = array();
		$formats[] = 'webp';
		return $formats; }
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();
		foreach ( $out as $key => $value ) {
			$out[ $key ] = is_bool( $value ) ? ! empty( $input[ $key ] ) : absint( $input[ $key ] ?? $value ); }
		foreach ( array( 'webp_quality', 'avif_quality' ) as $key ) {
			$out[ $key ] = max( 1, min( 100, $out[ $key ] ) ); }
		$out['batch_size']     = max( 1, min( 10, $out['batch_size'] ) );
		$out['budget_seconds'] = max( 5, min( 25, $out['budget_seconds'] ) );
		$out['max_megapixels'] = max( 1, min( 100, $out['max_megapixels'] ) );
		return $out;
	}
	public static function capabilities(): array {
		$result = array( 'avif' => false );
		foreach ( self::delivery_formats() as $format ) {
			try {
				$result[ $format ] = wp_image_editor_supports( array( 'mime_type' => 'image/' . $format ) ); } catch ( \Throwable $error ) {
				$result[ $format ] = false; }
		}
		$result['cron_disabled'] = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		return $result;
	}
}

final class Paths {
	public static function uploads(): array {
		return wp_upload_dir( null, false ); }
	public static function root(): string {
		return trailingslashit( self::uploads()['basedir'] ) . 'baza-helper-image-formats'; }
	public static function url(): string {
		return baza_helper_asset_url( trailingslashit( self::uploads()['baseurl'] ) . 'baza-helper-image-formats' ); }
	public static function within( string $path, string $root ): bool {
		$path = realpath( $path );
		$root = realpath( $root );
		return $path !== false && $root !== false && strpos( wp_normalize_path( $path ), trailingslashit( wp_normalize_path( $root ) ) ) === 0;
	}
	public static function source_allowed( string $path ): bool {
		if ( is_dir( self::root() ) && self::within( $path, self::root() ) ) {
			return false; }
		// Anything under wp-content: uploads, themes and plugins (the booking calendar's own pictures live there).
		$roots = array( self::uploads()['basedir'], get_template_directory(), get_stylesheet_directory(), baza_helper_content_dir() );
		foreach ( $roots as $root ) {
			if ( self::within( $path, $root ) && is_file( $path ) && is_readable( $path ) ) {
				return true; }
		}
		return false;
	}
	public static function mkdir(): bool {
		$root = self::root();
		if ( ! wp_mkdir_p( $root . '/images' ) || ! self::within( $root, self::uploads()['basedir'] ) || ! is_writable( $root ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Local file inside the plugin or uploads directory.
			return false; }
		if ( ! file_exists( $root . '/index.html' ) ) {
			file_put_contents( $root . '/index.html', '' ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local file inside the plugin or uploads directory.
		return true;
	}
	public static function key( string $url ): string {
		$url = html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( strpos( $url, '//' ) === 0 ) {
			$url = 'https:' . $url; }
		if ( ! wp_parse_url( $url, PHP_URL_HOST ) ) {
			$url = \WP_Http::make_absolute_url( $url, home_url( '/' ) ); }
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return ''; }
		return hash( 'sha256', strtolower( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . rawurldecode( $parts['path'] ?? '/' ) );
	}
	public static function path_url( string $path ): string {
		$uploads = self::uploads();
		$roots   = array(
			$uploads['basedir']        => $uploads['baseurl'],
			get_template_directory()   => get_template_directory_uri(),
			get_stylesheet_directory() => get_stylesheet_directory_uri(),
			baza_helper_content_dir()             => content_url(),
		);
		foreach ( $roots as $root => $url ) {
			if ( ! self::within( $path, $root ) ) {
				continue; }
			$relative = substr( wp_normalize_path( realpath( $path ) ), strlen( trailingslashit( wp_normalize_path( realpath( $root ) ) ) ) );
			return trailingslashit( $url ) . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) );
		}
		return '';
	}
	/** The local file behind an address on this site (uploads, themes, plugins), or ''. */
	public static function url_file( string $url ): string {
		$parts = wp_parse_url( html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( ! is_array( $parts ) || empty( $parts['path'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return ''; }
		$content = wp_parse_url( content_url( '/' ) );
		$host    = strtolower( (string) ( $parts['host'] ?? $content['host'] ?? '' ) );
		if ( $host !== strtolower( (string) ( $content['host'] ?? '' ) ) ) {
			return ''; }
		$base = (string) ( $content['path'] ?? '/wp-content/' );
		$path = rawurldecode( $parts['path'] );
		if ( strpos( $path, $base ) !== 0 || strpos( $path, '..' ) !== false ) {
			return ''; }
		$file = trailingslashit( baza_helper_content_dir() ) . substr( $path, strlen( $base ) );
		return is_file( $file ) && self::source_allowed( $file ) ? (string) realpath( $file ) : '';
	}
	public static function css_path( string $url ): string {
		$parts   = wp_parse_url( $url );
		$content = wp_parse_url( content_url( '/' ) );
		if ( ! is_array( $parts ) || ! preg_match( '/\.css$/i', $parts['path'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return ''; }
		$path = rawurldecode( $parts['path'] );
		$base = $content['path'] ?? '/wp-content/';
		if ( strpos( $path, $base ) !== 0 ) {
			return ''; }
		$file = trailingslashit( baza_helper_content_dir() ) . substr( $path, strlen( $base ) );
		return self::within( $file, baza_helper_content_dir() ) && is_readable( $file ) ? (string) realpath( $file ) : '';
	}
}
