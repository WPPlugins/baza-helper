<?php
/**
 * Dev / staging mode: makes a non-production copy of the site safe to click around in.
 *
 * When active it blocks outgoing email and requests to payment services, keeps the site out of
 * search engines and says so on every screen. "Active" is decided from WordPress's environment
 * type and the host name, or forced on / off in the dashboard.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Environment {

	public const OPTION     = 'baza_helper_environment';
	public const LOG_OPTION = 'baza_helper_environment_log';
	private const LOG_MAX   = 50;

	/** Payment and booking services whose requests are stopped by default. */
	private const DEFAULT_HOSTS = array( 'stripe.com', 'paypal.com', 'api.mollie.com', 'api.paddle.com', 'liqpay.ua', 'monobank.ua', 'przelewy24.pl', 'secure.payu.com', 'api.twilio.com' );

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'mode'       => 'auto',
			'badge'      => 1,
			'block_mail' => 1,
			'noindex'    => 1,
			'block_http' => 1,
			'hosts'      => implode( "\n", self::DEFAULT_HOSTS ),
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * @param mixed $input Posted values.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$hosts = array();
		foreach ( preg_split( '/[\s,]+/', (string) ( $input['hosts'] ?? '' ) ) as $host ) {
			$host = strtolower( trim( preg_replace( '#^https?://#i', '', $host ), " \t/." ) );
			if ( '' !== $host && preg_match( '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host ) ) {
				$hosts[ $host ] = $host;
			}
		}
		return array(
			'mode'       => in_array( $input['mode'] ?? '', array( 'auto', 'on', 'off' ), true ) ? $input['mode'] : 'auto',
			'badge'      => empty( $input['badge'] ) ? 0 : 1,
			'block_mail' => empty( $input['block_mail'] ) ? 0 : 1,
			'noindex'    => empty( $input['noindex'] ) ? 0 : 1,
			'block_http' => empty( $input['block_http'] ) ? 0 : 1,
			'hosts'      => implode( "\n", array_slice( array_values( $hosts ), 0, 100 ) ),
		);
	}

	/**
	 * Detection only - no translated text, so it is safe to call before init.
	 *
	 * @return array{active:bool,detected:bool,why:string,value:string}
	 */
	private static function detect(): array {
		$mode  = self::settings()['mode'];
		$type  = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';
		$host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$why   = 'production';
		$value = '';

		if ( 'production' !== $type ) {
			$why   = 'type';
			$value = $type;
		} elseif ( preg_match( '/(^|\.)(localhost|local|test|invalid|example|dev|staging|stage|stg|preview)$/', $host ) || preg_match( '/^(dev|staging|stage|stg|test|preview|demo)[.-]/', $host ) || filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$why   = 'host';
			$value = $host;
		}

		$detected = 'production' !== $why;
		return array(
			'active'   => 'on' === $mode || ( 'auto' === $mode && $detected ),
			'detected' => $detected,
			'why'      => $why,
			'value'    => $value,
		);
	}

	/**
	 * What the site looks like to the detector, with the reason in words (call after init).
	 *
	 * @return array{active:bool,reason:string,detected:bool}
	 */
	public static function status(): array {
		$mode = self::settings()['mode'];
		$d    = self::detect();

		if ( 'on' === $mode ) {
			$reason = __( 'Switched on manually.', 'baza-helper' );
		} elseif ( 'off' === $mode ) {
			$reason = __( 'Switched off manually.', 'baza-helper' );
		} elseif ( 'type' === $d['why'] ) {
			/* translators: %s: WordPress environment type (local, development, staging). */
			$reason = sprintf( __( 'WordPress environment type is “%s”.', 'baza-helper' ), $d['value'] );
		} elseif ( 'host' === $d['why'] ) {
			/* translators: %s: host name. */
			$reason = sprintf( __( 'The address “%s” looks like a non-production site.', 'baza-helper' ), $d['value'] );
		} else {
			$reason = __( 'The site looks like production.', 'baza-helper' );
		}

		return array(
			'active'   => $d['active'],
			'reason'   => $reason,
			'detected' => $d['detected'],
		);
	}

	/** A live site that asks search engines to stay away (Settings > Reading > "Discourage search engines"): every page is sent with noindex. */
	public static function discouraged(): bool {
		return ! self::active() && '0' === (string) get_option( 'blog_public' );
	}

	/** The warning for that case, as HTML (empty when all is well). */
	public static function discouraged_notice(): string {
		if ( ! self::discouraged() || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		return '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Search engines are asked not to index this site.', 'baza-helper' ) . '</strong> '
			. esc_html__( '“Discourage search engines from indexing this site” is ticked, so every page is sent with noindex and the site will not appear in search results.', 'baza-helper' )
			. ' <a href="' . esc_url( admin_url( 'options-reading.php' ) ) . '">' . esc_html__( 'Open Settings > Reading', 'baza-helper' ) . '</a></p></div>';
	}

	public static function active(): bool {
		// A tool that is switched off does nothing: no badge, no blocked mail or requests, no noindex.
		if ( ! Modules::enabled( 'environment' ) ) {
			return false;
		}
		static $active = null;
		if ( null === $active ) {
			$active = self::detect()['active'];
		}
		return $active;
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_environment_save', array( self::class, 'ajax_save' ) );
		add_action( 'wp_ajax_baza_helper_environment_clear', array( self::class, 'ajax_clear' ) );

		if ( ! self::active() ) {
			return;
		}

		$s = self::settings();

		if ( $s['block_mail'] ) {
			add_filter( 'pre_wp_mail', array( self::class, 'block_mail' ), 1, 2 );
		}
		if ( $s['block_http'] ) {
			add_filter( 'pre_http_request', array( self::class, 'block_http' ), 1, 3 );
		}
		if ( $s['noindex'] ) {
			add_filter( 'pre_option_blog_public', '__return_zero' );
			add_filter(
				'wp_robots',
				static function ( array $robots ): array {
					$robots['noindex']  = true;
					$robots['nofollow'] = true;
					unset( $robots['follow'], $robots['index'] );
					return $robots;
				},
				99
			);
			add_action(
				'send_headers',
				static function (): void {
					header( 'X-Robots-Tag: noindex, nofollow', true );
				}
			);
			add_filter(
				'robots_txt',
				static function ( string $output ): string {
					return "User-agent: *\nDisallow: /\n";
				},
				999
			);
		}
		if ( $s['badge'] ) {
			add_action( 'admin_bar_menu', array( self::class, 'admin_bar' ), 9 );
			add_action( 'admin_enqueue_scripts', array( self::class, 'badge_css' ) );
			add_action( 'wp_enqueue_scripts', array( self::class, 'badge_css' ) );
		}
	}

	/**
	 * @param mixed $pre  Short-circuit value.
	 * @param array $atts wp_mail() arguments.
	 * @return bool
	 */
	public static function block_mail( $pre, $atts ) {
		$to = isset( $atts['to'] ) ? ( is_array( $atts['to'] ) ? implode( ', ', $atts['to'] ) : (string) $atts['to'] ) : '';
		self::log( 'mail', trim( $to . ' - ' . ( $atts['subject'] ?? '' ) ) );
		return true;
	}

	/**
	 * @param mixed  $pre  Short-circuit value.
	 * @param array  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return mixed
	 */
	public static function block_http( $pre, $args, $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		foreach ( preg_split( '/\s+/', (string) self::settings()['hosts'], -1, PREG_SPLIT_NO_EMPTY ) as $blocked ) {
			if ( $host === $blocked || substr( $host, -strlen( $blocked ) - 1 ) === '.' . $blocked ) {
				self::log( 'http', strtoupper( (string) ( $args['method'] ?? 'GET' ) ) . ' ' . $host . ( wp_parse_url( $url, PHP_URL_PATH ) ?: '' ) );
				return new \WP_Error( 'baza_helper_environment_blocked', __( 'Blocked by Baza Helper: this is a dev/staging site.', 'baza-helper' ) );
			}
		}
		return $pre;
	}

	public static function log( string $type, string $summary ): void {
		$log   = get_option( self::LOG_OPTION, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			't'       => time(),
			'type'    => $type,
			'summary' => mb_substr( wp_strip_all_tags( $summary ), 0, 200 ),
		);
		update_option( self::LOG_OPTION, array_slice( $log, -self::LOG_MAX ), false );
	}

	/** @return array<int,array{t:int,type:string,summary:string}> */
	public static function entries(): array {
		$log = get_option( self::LOG_OPTION, array() );
		return is_array( $log ) ? array_reverse( $log ) : array();
	}

	/** @param \WP_Admin_Bar $bar Admin bar. */
	public static function admin_bar( $bar ): void {
		$bar->add_node(
			array(
				'id'    => 'baza-helper-env',
				'title' => esc_html__( 'Dev / staging - not the live site', 'baza-helper' ),
				'href'  => admin_url( 'admin.php?page=baza-helper&section=environment' ),
				'meta'  => array( 'class' => 'baza-helper-env' ),
			)
		);
	}

	public static function badge_css(): void {
		wp_register_style( 'baza-helper-environment', false, array(), BAZA_HELPER_VERSION );
		wp_enqueue_style( 'baza-helper-environment' );
		wp_add_inline_style(
			'baza-helper-environment',
			'#wpadminbar .baza-helper-env>.ab-item{background:#ffe050!important;color:#111!important;font-weight:600}#wpadminbar .baza-helper-env:hover>.ab-item{background:#fff0a0!important;color:#111!important}'
		);
	}

	public static function ajax_save(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_environment' ) ), false );
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	public static function ajax_clear(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		delete_option( self::LOG_OPTION );
		wp_send_json_success( array( 'message' => __( 'Log cleared.', 'baza-helper' ) ) );
	}
}

add_action( 'plugins_loaded', array( Environment::class, 'boot' ), 5 );
