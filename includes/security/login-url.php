<?php
/**
 * A private login address: the login form answers on `/your-word/`, and wp-login.php and wp-admin show a 404 to anyone who is not logged in.
 *
 * Nothing is moved or rewritten on disk: the address is recognised while the request starts, and every link WordPress builds
 * to wp-login.php points at the new one. Locked out? `define( 'BAZA_HELPER_LOGIN_URL_OFF', true );` in wp-config.php
 * brings the normal address back at once (the saved word is kept). Not used on multisite.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class LoginUrl {

	/** Words that already mean something to WordPress or the web server. */
	private const RESERVED = array( 'wp-admin', 'wp-login', 'wp-login.php', 'login', 'admin', 'dashboard', 'wp-json', 'wp-content', 'wp-includes', 'feed', 'xmlrpc', 'xmlrpc.php', 'robots', 'sitemap', 'index', 'wp-cron', 'wp-signup', 'wp-activate', 'wp-register', 'wp-comments-post', 'wp-trackback', 'wp-mail', 'wp-links-opml', 'wp-load', 'wp-blog-header', 'wp-config', 'readme', 'license' );

	public static function slug(): string {
		if ( ( defined( 'BAZA_HELPER_LOGIN_URL_OFF' ) && BAZA_HELPER_LOGIN_URL_OFF ) || is_multisite() ) {
			return '';
		}
		return (string) ( Security::settings()['login_slug'] ?? '' );
	}

	/** The full address of the login form, or the normal one while the word is not set. */
	public static function address(): string {
		$slug = self::slug();
		return '' === $slug ? wp_login_url() : home_url( '/' . $slug . '/' );
	}

	/** An error text when the word cannot be used, or '' when it is fine. */
	public static function problem( string $slug ): string {
		if ( '' === $slug ) {
			return '';
		}
		if ( strlen( $slug ) < 3 || in_array( $slug, self::RESERVED, true ) ) {
			return __( 'Choose another word for the login address: it is too short or WordPress already uses it.', 'baza-helper' );
		}
		if ( get_page_by_path( $slug, OBJECT, get_post_types( array( 'public' => true ) ) ) ) {
			return __( 'A page with this address already exists. Choose another word for the login address.', 'baza-helper' );
		}
		return '';
	}

	public static function boot(): void {
		if ( '' === self::slug() ) {
			return;
		}
		add_action( 'wp_loaded', array( self::class, 'route' ), 9 );
		add_filter( 'site_url', array( self::class, 'rewrite' ), 100 );
		add_filter( 'network_site_url', array( self::class, 'rewrite' ), 100 );
		add_filter( 'wp_redirect', array( self::class, 'rewrite' ), 100 );
		add_filter( 'login_url', array( self::class, 'rewrite' ), 100 );
	}

	/** The path of this request below the site's own folder, without slashes at the ends. */
	private static function path(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		$base = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		if ( '' !== $base && 0 === strpos( $uri, $base ) ) {
			$uri = substr( $uri, strlen( $base ) );
		}
		return trim( rawurldecode( $uri ), '/' );
	}

	/** Shows the login form on the new address; hides the old ones from visitors. */
	public static function route(): void {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$path = self::path();
		if ( self::slug() === $path ) {
			// Core's login screen expects these variables in global scope.
			global $pagenow, $user_login, $error, $action, $interim_login;
			$pagenow = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Core's own variable, as wp-login.php itself would have it.
			require_once ABSPATH . 'wp-login.php';
			exit;
		}
		$old_login = in_array( $path, array( 'wp-login.php', 'wp-login' ), true );
		$old_admin = 0 === strpos( $path, 'wp-admin' ) && ! in_array( basename( $path ), array( 'admin-ajax.php', 'admin-post.php' ), true );
		if ( ( $old_login || $old_admin ) && ! is_user_logged_in() ) {
			// Password-protected posts post to wp-login.php?action=postpass, which is rewritten to the new address above.
			global $wp_query;
			// This runs before the main query, including on direct login/admin requests.
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			if ( 'HEAD' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
				exit;
			}
			$template = get_404_template();
			if ( $template ) {
				// A request for wp-admin counts as an admin request (is_admin()), so plugins ask for the current screen while the theme prints its head.
				// Core defines get_current_screen() only on admin screens; without it such a plugin ends the 404 page in a fatal error.
				if ( is_admin() && ! function_exists( 'get_current_screen' ) ) {
					require_once ABSPATH . 'wp-admin/includes/screen.php';
				}
				// Use Core's loader so theme templates receive the normal global variables.
				load_template( $template );
				exit;
			}
			wp_die( esc_html__( 'Page not found.', 'baza-helper' ), '', array( 'response' => 404 ) );
		}
	}

	/**
	 * Points a link to wp-login.php at the new address.
	 *
	 * @param mixed $url Address WordPress built.
	 * @return mixed
	 */
	public static function rewrite( $url ) {
		if ( ! is_string( $url ) || false === strpos( $url, 'wp-login.php' ) ) {
			return $url;
		}
		return preg_replace( '#/wp-login\.php#', '/' . self::slug() . '/', $url, 1 );
	}
}

LoginUrl::boot();
