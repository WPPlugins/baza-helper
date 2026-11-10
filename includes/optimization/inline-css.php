<?php
/**
 * Small render-blocking stylesheets printed inline. Option `inline_small_css` (off by default).
 *
 * A stylesheet of a few KB blocks the first paint like a big one, and costs a request of its own. A local stylesheet of the finished page that is small
 * (6 KB at most, 24 KB for all of them) is replaced in place by a `<style>` element with the same CSS, so the order of the cascade does not change.
 * Left alone: stylesheets with another media type (a deferred one is `media="print"` until it has loaded), `@import`, relative `url()` (it would
 * point at the page instead of the file), links inside `<noscript>`, and anything that is not a file of this site.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Optimization;

defined( 'ABSPATH' ) || exit;

final class InlineCss {

	private const FILE_MAX  = 32768;
	private const TOTAL_MAX = 98304;

	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'start' ), 96 );
	}

	public static function start(): void {
		if ( empty( Config::get()['inline_small_css'] ) || is_admin() || wp_doing_ajax() || is_feed() || is_customize_preview() || isset( $_GET['elementor-preview'] ) || isset( $_GET['preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tells an editor preview apart; nothing is read or stored.
			return; }
		\BazaHelper\Output::rewrite( array( self::class, 'rewrite' ), \BazaHelper\Output::PERFORMANCE + 10 );
	}

	/** Whether a stylesheet may be moved into the page as it is. */
	public static function inlinable( string $css ): bool {
		if ( '' === trim( $css ) || false !== stripos( $css, '@import' ) ) {
			return false; }
		// A url() that is not absolute, a data address or a fragment would change its meaning inside the page.
		return ! preg_match( '~url\(\s*(?!["\']?(?:data:|https?:|//|/|#))~i', $css );
	}

	public static function rewrite( string $html ): string {
		if ( strlen( $html ) > 5242880 || false === stripos( $html, '</head>' ) ) {
			return $html; }
		$total = 0;
		$out   = preg_replace_callback(
			'~<noscript\b.*?</noscript>|<link\b[^>]*>~is',
			static function ( array $m ) use ( &$total ): string {
				if ( 0 === stripos( $m[0], '<noscript' ) || ! preg_match( '~\brel=["\']stylesheet["\']~i', $m[0] ) || ! preg_match( '~\bhref=(["\'])([^"\']+)\1~i', $m[0], $href ) ) {
					return $m[0]; }
				$media = preg_match( '~\bmedia=(["\'])([^"\']*)\1~i', $m[0], $mm ) ? strtolower( trim( $mm[2] ) ) : 'all';
				if ( ! in_array( $media, array( 'all', 'screen', '' ), true ) || preg_match( '~\b(?:disabled|integrity|data-baza-helper-style-media)\b~i', $m[0] ) ) {
					return $m[0]; }
				$file = IconFonts::local_file( html_entity_decode( $href[2] ) );
				if ( '' === $file ) {
					return $m[0]; }
				$path = substr( $file, 5 );
				$size = (int) filesize( $path );
				$cap  = apply_filters( 'baza_helper_inline_css_limits', array( self::FILE_MAX, self::TOTAL_MAX ) );
				if ( $size < 1 || $size > (int) $cap[0] || $total + $size > (int) $cap[1] ) {
					return $m[0]; }
				$css = (string) baza_helper_read_file( $path );
				$css = (string) preg_replace( '~^\xEF\xBB\xBF~', '', $css );
				if ( ! self::inlinable( $css ) ) {
					return $m[0]; }
				$total += $size;
				$id     = preg_match( '~\bid=(["\'])([^"\']+)\1~i', $m[0], $idm ) ? ' id="' . esc_attr( $idm[2] ) . '-inline"' : '';
				return '<style' . $id . ' data-baza-helper-inline="' . esc_attr( basename( (string) wp_parse_url( html_entity_decode( $href[2] ), PHP_URL_PATH ) ) ) . '"' . ( 'screen' === $media ? ' media="screen"' : '' ) . '>' . str_ireplace( '</style', '<\\/style', trim( $css ) ) . '</style>';
			},
			$html
		);
		return is_string( $out ) ? $out : $html;
	}
}
