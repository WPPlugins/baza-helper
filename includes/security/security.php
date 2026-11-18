<?php
/**
 * Security: login protection, hardening switches, security headers and post-incident actions.
 *
 * Every switch is off by itself in code until it is set (defaults below), nothing here rewrites
 * WordPress core files, and the only file it writes is a marked block in the uploads folder's
 * .htaccess (removed again when the switch is turned off).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Security {

	public const OPTION       = 'baza_helper_security';
	public const LOCKS_OPTION = 'baza_helper_security_locks';
	private const RULES_STATE = 'baza_helper_security_rules';
	private const MARKER      = 'Baza Helper security';
	private const LOCKS_MAX   = 50;

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'login_limit'     => 1,
			'login_max'       => 5,
			'login_lock_min'  => 15,
			'login_generic'   => 1,
			'common_names'    => 1,
			'trust_proxy'     => 0,
			'hide_version'    => 1,
			'disable_xmlrpc'  => 1,
			'disable_editor'  => 1,
			'disable_feeds'   => 0,
			'disable_comments' => 0,
			'block_enum'      => 1,
			'hide_readme'     => 0,
			'twofa'           => 0,
			'login_slug'      => '',
			'head_nosniff'    => 1,
			'head_referrer'   => 1,
			'head_frame'      => 0,
			'head_permissions' => 0,
			'head_hsts'       => 0,
			'head_hsts_sub'   => 0,
			'head_coop'       => 0,
			'head_csp'        => 0,
			'uploads_harden'  => 1,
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
		$out   = array();
		foreach ( self::defaults() as $key => $default ) {
			if ( in_array( $key, array( 'login_max', 'login_lock_min', 'login_slug' ), true ) ) {
				continue;
			}
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}
		$out['login_slug']     = sanitize_title( (string) ( $input['login_slug'] ?? '' ) );
		$out['login_max']      = max( 2, min( 50, (int) ( $input['login_max'] ?? 5 ) ) );
		$out['login_lock_min'] = max( 1, min( 1440, (int) ( $input['login_lock_min'] ?? 15 ) ) );
		return $out;
	}

	public static function boot(): void {
		$s = self::settings();

		// The uploads rules follow the switch (also on first run, when the default is on and nothing was saved yet).
		add_action( 'admin_init', array( self::class, 'apply_rules_if_needed' ) );
		add_action( 'wp_ajax_baza_helper_security_save', array( self::class, 'ajax_save' ) );
		add_action( 'wp_ajax_baza_helper_security_unlock', array( self::class, 'ajax_unlock' ) );
		add_action( 'wp_ajax_baza_helper_security_logout_all', array( self::class, 'ajax_logout_all' ) );

		// Login protection.
		if ( $s['login_limit'] ) {
			add_filter( 'authenticate', array( self::class, 'check_lock' ), 30, 3 );
			add_action( 'wp_login_failed', array( self::class, 'failed' ), 10, 1 );
			add_action( 'wp_login', array( self::class, 'succeeded' ), 10, 1 );
		}
		if ( $s['login_generic'] ) {
			add_filter( 'login_errors', array( self::class, 'generic_error' ) );
		}
		if ( $s['common_names'] ) {
			add_filter(
				'illegal_user_logins',
				static fn( $names ) => array_merge( (array) $names, array( 'admin', 'administrator', 'root', 'test', 'user', 'demo', 'webmaster', 'wpadmin', 'superadmin' ) )
			);
		}

		// Hardening.
		if ( $s['hide_version'] ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
			add_filter( 'style_loader_src', array( self::class, 'strip_version' ), 20 );
			add_filter( 'script_loader_src', array( self::class, 'strip_version' ), 20 );
		}
		if ( $s['disable_xmlrpc'] ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', '__return_empty_array' );
			add_filter(
				'wp_headers',
				static function ( $headers ) {
					unset( $headers['X-Pingback'] );
					return $headers;
				}
			);
		}
		if ( $s['disable_editor'] ) {
			add_filter( 'map_meta_cap', array( self::class, 'no_file_editor' ), 10, 2 );
		}
		if ( $s['disable_feeds'] ) {
			foreach ( array( 'do_feed', 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom', 'do_feed_rss2_comments', 'do_feed_atom_comments' ) as $hook ) {
				add_action( $hook, array( self::class, 'no_feed' ), 1 );
			}
			// The feeds are gone, so the <link rel="alternate"> that advertises them goes too.
			remove_action( 'wp_head', 'feed_links', 2 );
			remove_action( 'wp_head', 'feed_links_extra', 3 );
		}
		if ( $s['disable_comments'] ) {
			self::disable_comments();
		}
		if ( $s['hide_readme'] ) {
			add_action( 'admin_init', array( self::class, 'remove_readme_files' ) );
			add_action( 'upgrader_process_complete', array( self::class, 'remove_readme_files' ), 20 );
		}
		if ( $s['block_enum'] ) {
			add_action( 'template_redirect', array( self::class, 'block_author_scan' ), 0 );
			add_filter( 'rest_endpoints', array( self::class, 'hide_users_endpoint' ) );
			add_filter(
				'wp_sitemaps_add_provider',
				static fn( $provider, $name ) => 'users' === $name ? false : $provider,
				10,
				2
			);
		}
		if ( $s['head_nosniff'] || $s['head_referrer'] || $s['head_frame'] || $s['head_permissions'] ) {
			add_action( 'send_headers', array( self::class, 'headers' ) );
		}
	}

	// ── Comments off for the whole site ──────────────────────────────────────

	/**
	 * Nobody can comment or ping on any post type, and every place that offers it goes away: the form and the list on the
	 * pages, the Comments menu and Discussion settings in the admin, the admin bar bubble, the recent-comments widget and
	 * dashboard box, the comments REST routes, the comment feeds. Comments already in the database are kept (turn this off
	 * and they are back) but are not shown. Post types that use comments for something else (product reviews) stop too.
	 */
	private static function disable_comments(): void {
		add_filter( 'comments_open', '__return_false', 20 );
		add_filter( 'pings_open', '__return_false', 20 );
		add_filter( 'comments_array', '__return_empty_array', 20 );
		add_filter( 'get_comments_number', '__return_zero', 20 );
		add_filter( 'feed_links_show_comments_feed', '__return_false' );
		add_filter(
			'wp_headers',
			static function ( $headers ) {
				unset( $headers['X-Pingback'] );
				return $headers;
			}
		);
		add_action(
			'init',
			static function (): void {
				foreach ( get_post_types() as $type ) {
					if ( post_type_supports( $type, 'comments' ) ) {
						remove_post_type_support( $type, 'comments' );
						remove_post_type_support( $type, 'trackbacks' );
					}
				}
			},
			100
		);
		// A comment posted straight to wp-comments-post.php is refused.
		add_action(
			'pre_comment_on_post',
			static function (): void {
				wp_die( esc_html__( 'Comments are turned off on this site.', 'baza-helper' ), '', array( 'response' => 403 ) );
			}
		);
		add_filter(
			'rest_endpoints',
			static function ( $endpoints ) {
				foreach ( array_keys( (array) $endpoints ) as $route ) {
					if ( 0 === strpos( $route, '/wp/v2/comments' ) ) {
						unset( $endpoints[ $route ] );
					}
				}
				return $endpoints;
			}
		);
		add_filter(
			'xmlrpc_methods',
			static function ( $methods ) {
				unset( $methods['wp.newComment'], $methods['wp.getCommentCount'], $methods['wp.getComment'], $methods['wp.getComments'], $methods['wp.deleteComment'], $methods['wp.editComment'], $methods['wp.getCommentStatusList'] );
				return $methods;
			}
		);
		add_action(
			'template_redirect',
			static function (): void {
				if ( is_comment_feed() ) {
					wp_safe_redirect( home_url( '/' ), 301 );
					exit;
				}
			},
			0
		);
		add_action(
			'widgets_init',
			static function (): void {
				unregister_widget( 'WP_Widget_Recent_Comments' );
			},
			20
		);
		if ( is_admin() ) {
			add_action(
				'admin_menu',
				static function (): void {
					remove_menu_page( 'edit-comments.php' );
					remove_submenu_page( 'options-general.php', 'options-discussion.php' );
				},
				999
			);
			add_action(
				'admin_init',
				static function (): void {
					global $pagenow;
					remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
					if ( in_array( $pagenow, array( 'edit-comments.php', 'comment.php', 'options-discussion.php' ), true ) ) {
						wp_safe_redirect( admin_url() );
						exit;
					}
				}
			);
		}
		add_action(
			'admin_bar_menu',
			static function ( $bar ): void {
				$bar->remove_node( 'comments' );
			},
			999
		);
	}

	// ── Login protection ─────────────────────────────────────────────────────

	/** The visitor's address. Only trusts proxy headers when the administrator says the site is behind one. */
	public static function ip(): string {
		$s = self::settings();
		if ( $s['trust_proxy'] ) {
			// Cloudflare sets its header itself. In X-Forwarded-For every proxy adds the address it saw to the END of the list, so what stands first is what the
			// visitor wrote himself: a different one on each request would never be counted. The address next to the server (the last public one) is the one
			// that can be trusted.
			if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
				$cf = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) );
				if ( filter_var( $cf, FILTER_VALIDATE_IP ) ) {
					return $cf;
				}
			}
			if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
				$list = array_reverse( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) ) );
				foreach ( $list as $candidate ) {
					if ( filter_var( $candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
						return $candidate;
					}
				}
			}
		}
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '0.0.0.0';
	}

	private static function key( string $ip ): string {
		return substr( hash( 'sha256', $ip . wp_salt( 'auth' ) ), 0, 20 );
	}

	/** @return array<string,array{ip:string,until:int,user:string}> */
	public static function locks(): array {
		$locks = get_option( self::LOCKS_OPTION, array() );
		$locks = is_array( $locks ) ? $locks : array();
		$now   = time();
		return array_filter( $locks, static fn( $l ) => is_array( $l ) && (int) ( $l['until'] ?? 0 ) > $now );
	}

	/** Refuse the attempt (before the password is even checked) while the address is locked out. */
	public static function check_lock( $user, $username = '', $password = '' ) {
		$locks = self::locks();
		$key   = self::key( self::ip() );
		if ( isset( $locks[ $key ] ) ) {
			$minutes = max( 1, (int) ceil( ( $locks[ $key ]['until'] - time() ) / 60 ) );
			return new \WP_Error(
				'baza_helper_locked',
				/* translators: %d: minutes. */
				sprintf( _n( 'Too many failed attempts. Try again in %d minute.', 'Too many failed attempts. Try again in %d minutes.', $minutes, 'baza-helper' ), $minutes )
			);
		}
		return $user;
	}

	public static function failed( $username ): void {
		$s     = self::settings();
		$ip    = self::ip();
		$key   = self::key( $ip );
		$name  = 'baza_helper_fail_' . $key;
		$count = (int) get_transient( $name ) + 1;
		set_transient( $name, $count, (int) $s['login_lock_min'] * MINUTE_IN_SECONDS );
		if ( $count < (int) $s['login_max'] ) {
			return;
		}
		delete_transient( $name );
		$locks         = self::locks();
		$locks[ $key ] = array(
			'ip'    => $ip,
			'until' => time() + (int) $s['login_lock_min'] * MINUTE_IN_SECONDS,
			'user'  => substr( sanitize_user( (string) $username, true ), 0, 60 ),
		);
		update_option( self::LOCKS_OPTION, array_slice( $locks, -self::LOCKS_MAX, null, true ), false );
		do_action( 'baza_helper_login_locked', $ip, (string) $locks[ $key ]['user'] );
	}

	public static function succeeded( $username ): void {
		delete_transient( 'baza_helper_fail_' . self::key( self::ip() ) );
	}

	/** One message for a wrong user and a wrong password, so the form does not reveal which accounts exist. */
	public static function generic_error( $error ) {
		global $errors;
		$codes = is_wp_error( $errors ) ? $errors->get_error_codes() : array();
		if ( array_intersect( $codes, array( 'invalid_username', 'incorrect_password', 'invalid_email' ) ) ) {
			return esc_html__( 'The username or password is incorrect.', 'baza-helper' );
		}
		return $error;
	}

	// ── Hardening ────────────────────────────────────────────────────────────

	/** Deletes the default readme.html and license.txt from the site root (core brings them back after an update, so it runs again then). */
	public static function remove_readme_files(): void {
		foreach ( array( 'readme.html', 'license.txt' ) as $file ) {
			if ( is_file( baza_helper_root_dir() . $file ) && wp_is_writable( baza_helper_root_dir() . $file ) ) {
				wp_delete_file( baza_helper_root_dir() . $file );
			}
		}
	}

	public static function strip_version( $src ) {
		global $wp_version;
		if ( is_string( $src ) && false !== strpos( $src, 'ver=' . $wp_version ) ) {
			return remove_query_arg( 'ver', $src );
		}
		return $src;
	}

	public static function no_file_editor( $caps, $cap ) {
		if ( in_array( $cap, array( 'edit_themes', 'edit_plugins', 'edit_files' ), true ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}

	public static function no_feed(): void {
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}

	public static function block_author_scan(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a public query variable to refuse a scan; nothing is changed.
		$author = isset( $_GET['author'] ) ? sanitize_text_field( wp_unslash( $_GET['author'] ) ) : '';
		if ( ! is_user_logged_in() && '' !== $author && is_numeric( $author ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	public static function hide_users_endpoint( $endpoints ) {
		if ( ! is_user_logged_in() ) {
			foreach ( array_keys( (array) $endpoints ) as $route ) {
				if ( 0 === strpos( (string) $route, '/wp/v2/users' ) ) {
					unset( $endpoints[ $route ] );
				}
			}
		}
		return $endpoints;
	}

	public static function headers(): void {
		if ( headers_sent() ) {
			return;
		}
		foreach ( self::header_lines( self::settings(), is_ssl() ) as $line ) {
			header( $line );
		}
	}

	/**
	 * The security headers the settings ask for.
	 *
	 * @param array<string,mixed> $s   Settings.
	 * @param bool                $ssl Whether the request came over HTTPS.
	 * @return string[]
	 */
	public static function header_lines( array $s, bool $ssl ): array {
		$out = array();
		if ( ! empty( $s['head_nosniff'] ) ) {
			$out[] = 'X-Content-Type-Options: nosniff';
		}
		if ( ! empty( $s['head_referrer'] ) ) {
			$out[] = 'Referrer-Policy: strict-origin-when-cross-origin';
		}
		if ( ! empty( $s['head_frame'] ) ) {
			$out[] = 'X-Frame-Options: SAMEORIGIN';
		}
		if ( ! empty( $s['head_permissions'] ) ) {
			$out[] = 'Permissions-Policy: camera=(), microphone=(), payment=()';
		}
		// Only over HTTPS (a browser ignores it on plain HTTP anyway): one year, as the browsers' own checks ask for; the subdomains only when asked.
		if ( ! empty( $s['head_hsts'] ) && $ssl ) {
			$out[] = 'Strict-Transport-Security: max-age=31536000' . ( ! empty( $s['head_hsts_sub'] ) ? '; includeSubDomains' : '' );
		}
		// Keeps the window that opened the page from reaching this one, and the other way round; popups to other sites (a payment, a sign-in) still work.
		if ( ! empty( $s['head_coop'] ) ) {
			$out[] = 'Cross-Origin-Opener-Policy: same-origin-allow-popups';
		}
		// The part of a Content Security Policy that cannot break a page: no plugins (object), no <base> from another site, framing only by this site.
		// A policy for scripts is not set here: every theme and builder prints its own inline scripts, which such a policy would stop.
		if ( ! empty( $s['head_csp'] ) ) {
			$out[] = "Content-Security-Policy: object-src 'none'; base-uri 'self'; frame-ancestors 'self'";
		}
		return $out;
	}

	/** Keep scripts from running out of uploads and folder listings off, as a marked block (Apache / LiteSpeed). */
	public static function sync_uploads_rules( bool $on ): bool {
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		$uploads = wp_get_upload_dir();
		$file    = trailingslashit( $uploads['basedir'] ) . '.htaccess';
		if ( ! is_dir( $uploads['basedir'] ) ) {
			return false;
		}
		$rules = $on ? array(
			'Options -Indexes',
			'<FilesMatch "\.(php|phtml|php[0-9]|phar|pl|py|cgi|sh)$">',
			'<IfModule mod_authz_core.c>',
			'Require all denied',
			'</IfModule>',
			'<IfModule !mod_authz_core.c>',
			'Order allow,deny',
			'Deny from all',
			'</IfModule>',
			'</FilesMatch>',
		) : array();
		if ( ! $on && ! file_exists( $file ) ) {
			return true;
		}
		return (bool) insert_with_markers( $file, self::MARKER, $rules );
	}

	public static function apply_rules_if_needed(): void {
		$want = self::settings()['uploads_harden'] ? '1' : '0';
		if ( get_option( self::RULES_STATE, '' ) !== $want ) {
			self::sync_uploads_rules( '1' === $want );
			update_option( self::RULES_STATE, $want, false );
		}
	}

	// ── The checklist the tab shows ──────────────────────────────────────────

	/**
	 * Things worth knowing about this site, each with a level: ok, warn.
	 *
	 * @return array<int,array{level:string,text:string}>
	 */
	public static function checks(): array {
		$out = array();
		$add = static function ( bool $ok, string $good, string $bad ) use ( &$out ): void {
			$out[] = array(
				'level' => $ok ? 'ok' : 'warn',
				'text'  => $ok ? $good : $bad,
			);
		};
		$add( is_ssl(), __( 'The site is served over HTTPS.', 'baza-helper' ), __( 'The site is not served over HTTPS.', 'baza-helper' ) );
		$add( ! username_exists( 'admin' ), __( 'There is no account named "admin".', 'baza-helper' ), __( 'An account named "admin" exists: attackers try that name first. Create another administrator and remove it.', 'baza-helper' ) );
		$add( ! file_exists( baza_helper_root_dir() . 'readme.html' ) && ! file_exists( baza_helper_root_dir() . 'license.txt' ), __( 'The default readme.html and license.txt are gone.', 'baza-helper' ), __( 'readme.html and license.txt still sit in the site root and show the WordPress version. Delete them (they come back after each core update).', 'baza-helper' ) );
		$add( ! ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ), __( 'Errors are not printed on the pages.', 'baza-helper' ), __( 'PHP errors are printed on the pages (WP_DEBUG and WP_DEBUG_DISPLAY). Turn display off on a live site.', 'baza-helper' ) );
		$add( version_compare( PHP_VERSION, '8.1', '>=' ), __( 'PHP is a supported version.', 'baza-helper' ), __( 'PHP is old; ask your host for 8.1 or newer.', 'baza-helper' ) );
		return $out;
	}

	// ── Ajax ─────────────────────────────────────────────────────────────────

	private static function authorize(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	public static function ajax_save(): void {
		self::authorize();
		$clean = self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_security' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Sanitized by self::sanitize(); nonce verified in self::authorize().
		$problem = LoginUrl::problem( $clean['login_slug'] );
		if ( '' !== $problem ) {
			wp_send_json_error( array( 'message' => $problem ) );
		}
		update_option( self::OPTION, $clean, true );
		$written = self::sync_uploads_rules( ! empty( $clean['uploads_harden'] ) );
		update_option( self::RULES_STATE, empty( $clean['uploads_harden'] ) ? '0' : '1', false );
		wp_send_json_success(
			array(
				'message' => ( $written ? __( 'Settings saved.', 'baza-helper' ) : __( 'Settings saved, but the uploads folder rules could not be written (the folder is not writable).', 'baza-helper' ) )
					. ( '' !== $clean['login_slug'] ? ' ' . sprintf( /* translators: %s: login address. */ __( 'Your login address: %s', 'baza-helper' ), home_url( '/' . $clean['login_slug'] . '/' ) ) : '' ),
			)
		);
	}

	public static function ajax_unlock(): void {
		self::authorize();
		delete_option( self::LOCKS_OPTION );
		wp_send_json_success( array( 'message' => __( 'All addresses are unlocked.', 'baza-helper' ) ) );
	}

	/** Sign out everyone except the person pressing the button. */
	public static function ajax_logout_all(): void {
		self::authorize();
		$me    = get_current_user_id();
		$count = 0;
		foreach ( get_users( array( 'fields' => 'ID' ) ) as $id ) {
			if ( (int) $id === $me ) {
				continue;
			}
			$tokens = \WP_Session_Tokens::get_instance( (int) $id );
			if ( $tokens->get_all() ) {
				$tokens->destroy_all();
				++$count;
			}
		}
		wp_send_json_success(
			array(
				/* translators: %d: number of people signed out. */
				'message' => sprintf( _n( '%d person was signed out.', '%d people were signed out.', $count, 'baza-helper' ), $count ),
			)
		);
	}
}

add_action( 'plugins_loaded', array( Security::class, 'boot' ), 5 );

require_once __DIR__ . '/two-factor.php';
require_once __DIR__ . '/login-url.php';
