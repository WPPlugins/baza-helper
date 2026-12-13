<?php
/**
 * The page as a whole: every tool that rewrites the finished HTML of a page (links, pictures, minify, fonts, performance) or stores it (the page cache)
 * goes through the template enhancement output buffer that WordPress 6.9 and later provides. The plugin opens no output buffer of its own: the
 * steps are filters on `wp_template_enhancement_output_buffer` (run in order of their priority) and the cache listens to the action
 * `wp_finalized_template_enhancement_output_buffer`. A step must not open an output buffer itself (PHP forbids it inside the buffer's handler).
 *
 * Order of the steps (the same as the order of the buffers they replace): 10 link names and description, 20 pictures, 30 minify, 40 Google Fonts,
 * 50 performance.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Output {

	public const LINKS       = 10;
	public const PICTURES    = 20;
	public const MINIFY      = 30;
	public const FONTS       = 40;
	public const PERFORMANCE = 50;

	/**
	 * A step that turns the HTML of the page into the HTML to send. Call it before the template is included (on `template_redirect`).
	 *
	 * @param callable $step     function ( string $html ): string.
	 * @param int      $priority One of the constants above.
	 */
	public static function rewrite( callable $step, int $priority ): void {
		add_filter(
			'wp_template_enhancement_output_buffer',
			static function ( $html ) use ( $step ) {
				if ( ! is_string( $html ) ) {
					return $html;
				}
				// WordPress drops every step of the page when one of them throws; a step that fails leaves the page as it came to it and the rest go on.
				try {
					$out = $step( $html );
					// A step that comes back with nothing (a regular expression that failed returns null) must not blank the page: the page stays as it came.
					if ( ! is_string( $out ) || ( '' === $out && '' !== $html ) ) {
						$pcre = preg_last_error();
						throw new \RuntimeException( 'the step returned an empty page' . ( $pcre && function_exists( 'preg_last_error_msg' ) ? ' (regular expression: ' . preg_last_error_msg() . ')' : '' ) );
					}
					return $out;
				} catch ( \Throwable $error ) {
					self::failed( $step, $error );
					return $html;
				}
			},
			$priority
		);
	}

	/**
	 * Elementor (4.x) answers `__return_false` to `wp_should_output_buffer_template_for_enhancement` on WordPress 6.9+, so on an Elementor site WordPress
	 * never opens the buffer: no step of the plugin runs and the page cache never gets a finished page to store. The plugin overrides that for the
	 * public pages of visitors; the editor, its preview, the admin and the customizer keep Elementor's choice. Filter `baza_helper_output_buffer`
	 * (false) gives the decision back to Elementor.
	 */
	public static function allow_buffer( $allowed ): bool {
		if ( $allowed || ! has_filter( 'wp_template_enhancement_output_buffer' ) && false === has_action( 'wp_finalized_template_enhancement_output_buffer' ) ) {
			return (bool) $allowed;
		}
		if ( is_admin() || is_customize_preview() || isset( $_GET['elementor-preview'] ) || isset( $_GET['preview'] ) || isset( $_GET['elementor_library'] ) || ! apply_filters( 'baza_helper_output_buffer', true ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tells an editor preview apart; nothing is read or stored.
			return (bool) $allowed;
		}
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			return (bool) $allowed;
		}
		return true;
	}

	/** @var string[] Steps of this page that threw, as "step: message". */
	private static $failures = array();

	/** Remembers a failed step (the last one is kept in an option, and sent as a header by the next page) and writes it to the PHP error log. */
	private static function failed( $step, \Throwable $error ): void {
		$name = is_array( $step ) ? ( is_object( $step[0] ) ? get_class( $step[0] ) : (string) $step[0] ) . '::' . $step[1] : ( is_string( $step ) ? $step : 'closure' );
		$text = $name . ': ' . get_class( $error ) . ' ' . wp_strip_all_tags( $error->getMessage() ) . ' (' . basename( $error->getFile() ) . ':' . $error->getLine() . ')';
		self::$failures[] = $text;
		error_log( 'Baza Helper output step failed: ' . $text ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The only place the host owner can read why a step was skipped.
		if ( get_option( 'baza_helper_output_failure' ) !== $text ) {
			update_option( 'baza_helper_output_failure', $text, false );
		}
	}

	/**
	 * Says in a response header whether WordPress buffers this page for the steps (they do not run without it, and the page cache has nothing to
	 * store), and what the last failed step was. Called before the template is included.
	 */
	public static function announce(): void {
		if ( headers_sent() ) {
			return;
		}
		$started = did_action( 'wp_template_enhancement_output_buffer_started' );
		// When it did not start: whether the steps are registered, whether WordPress's own start is still hooked, whether something said no.
		$detail = $started || ! function_exists( 'wp_should_output_buffer_template_for_enhancement' ) ? '' : sprintf(
			' (wp %s, steps %s, start-hooked %s, allowed %s, ob-level %d)',
			get_bloginfo( 'version' ),
			has_filter( 'wp_template_enhancement_output_buffer' ) ? 'yes' : 'no',
			false !== has_action( 'wp_before_include_template', 'wp_start_template_enhancement_output_buffer' ) ? 'yes' : 'no',
			wp_should_output_buffer_template_for_enhancement() ? 'yes' : 'no',
			ob_get_level()
		);
		header( 'X-Baza-Output: ' . ( $started ? 'buffered' : 'not-buffered' ) . $detail );
		$last = (string) get_option( 'baza_helper_output_failure', '' );
		if ( '' !== $last ) {
			header( 'X-Baza-Output-Failure: ' . substr( preg_replace( '/[^\x20-\x7E]/', '?', $last ), 0, 300 ) );
		}
	}

	/**
	 * What to do with the finished page (it is already sent through every step): the page cache stores it.
	 *
	 * @param callable $step function ( string $html ): void.
	 */
	public static function finished( callable $step ): void {
		add_action(
			'wp_finalized_template_enhancement_output_buffer',
			static function ( $html ) use ( $step ): void {
				if ( is_string( $html ) ) {
					$step( $html );
				}
			}
		);
	}

	/**
	 * A style element for the finished page. The rewriting steps put it into the HTML string after WordPress has printed the head, where the
	 * enqueue functions cannot reach (and no output buffer may be opened inside the page's buffer). One place makes it: the id is kept as given
	 * and the CSS cannot close the element early.
	 */
	public static function style_tag( string $id, string $css ): string {
		return sprintf( '<style id="%1$s">%2$s</style>', esc_attr( $id ), str_ireplace( '</style', '<\\/style', $css ) );
	}

	/** An inline script for markup built as a string, made by core (`wp_get_inline_script_tag()`), with the given id. */
	public static function script_tag( string $id, string $js ): string {
		return wp_get_inline_script_tag( $js, array( 'id' => $id ) );
	}

	/** A JSON-LD block for markup built as a string: the JSON is encoded with the tag and ampersand escapes by the caller or here. */
	public static function json_ld( string $id, $data ): string {
		return wp_get_inline_script_tag(
			is_string( $data ) ? $data : (string) wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ),
			array(
				'type' => 'application/ld+json',
				'id'   => $id,
			)
		);
	}
}
