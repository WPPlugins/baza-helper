<?php
/**
 * Two-step login: a time-based one-time code (TOTP, RFC 6238) from any authenticator app, with one-time backup codes.
 *
 * The site switch (`twofa` in the Security settings) makes the login form ask for a code; only accounts that have set it
 * up are asked to enter one. If a device is lost, a backup code works, or `define( 'BAZA_HELPER_TWOFA_OFF', true );` in
 * wp-config.php turns the check off until the account is reset.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class TwoFactor {

	private const META   = 'baza_helper_twofa';
	private const PERIOD = 30;
	private const DIGITS = 6;

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_twofa_start', array( self::class, 'ajax_start' ) );
		add_action( 'wp_ajax_baza_helper_twofa_confirm', array( self::class, 'ajax_confirm' ) );
		add_action( 'wp_ajax_baza_helper_twofa_disable', array( self::class, 'ajax_disable' ) );
		if ( self::active() ) {
			add_action( 'login_form', array( self::class, 'field' ) );
			add_filter( 'authenticate', array( self::class, 'check' ), 40, 3 );
		}
	}

	/** Whether the login form asks for a code. */
	public static function active(): bool {
		return ! empty( Security::settings()['twofa'] ) && ! ( defined( 'BAZA_HELPER_TWOFA_OFF' ) && BAZA_HELPER_TWOFA_OFF );
	}

	/** @return array<string,mixed> */
	public static function data( int $user_id ): array {
		$data = get_user_meta( $user_id, self::META, true );
		return is_array( $data ) ? $data : array();
	}

	public static function enabled( int $user_id ): bool {
		return ! empty( self::data( $user_id )['enabled'] );
	}

	// ── Login ────────────────────────────────────────────────────────────────

	/** The code box under the password. */
	public static function field(): void {
		echo '<p><label for="baza_helper_code">' . esc_html__( 'Verification code', 'baza-helper' ) . '<br><input type="text" name="baza_helper_code" id="baza_helper_code" class="input" value="" size="20" maxlength="20" inputmode="numeric" autocomplete="one-time-code"></label><span class="description">' . esc_html__( 'Only if you set up two-step login. A backup code works too.', 'baza-helper' ) . '</span></p>';
	}

	/**
	 * Asks the account that has two-step login for its code, whatever form or call the password came through (the login form, a shop's login form,
	 * wp_signon, XML-RPC): a password alone never opens such an account. Not asked: a cookie that is already good, and an Application Password (the
	 * way for apps and the REST API, which has no screen to type a code on; it can be revoked in the profile).
	 *
	 * @param mixed  $user     WP_User or error from the earlier checks.
	 * @param string $username Unused.
	 * @param string $password What was typed; empty for a cookie.
	 * @return mixed
	 */
	public static function check( $user, $username = '', $password = '' ) {
		if ( ! ( $user instanceof \WP_User ) || '' === (string) $password || ! self::enabled( $user->ID ) || did_action( 'application_password_did_authenticate' ) ) {
			return $user;
		}
		$code = isset( $_POST['baza_helper_code'] ) ? preg_replace( '/[\s-]+/', '', sanitize_text_field( wp_unslash( $_POST['baza_helper_code'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' !== $code && self::accept( $user->ID, $code ) ) {
			return $user;
		}
		return new \WP_Error( 'baza_helper_twofa', __( '<strong>Error:</strong> the verification code is missing or wrong.', 'baza-helper' ) );
	}

	/** A current code (each time step only once) or an unused backup code. */
	private static function accept( int $user_id, string $code ): bool {
		$data = self::data( $user_id );
		if ( empty( $data['secret'] ) ) {
			return false;
		}
		$secret = self::open( (string) $data['secret'] );
		$step   = self::match_step( $secret, $code );
		if ( $step && $step > (int) ( $data['last'] ?? 0 ) ) {
			$data['last'] = $step;
			update_user_meta( $user_id, self::META, $data );
			return true;
		}
		$hash = self::hash_backup( $code );
		$pos  = array_search( $hash, (array) ( $data['backup'] ?? array() ), true );
		if ( false !== $pos ) {
			unset( $data['backup'][ $pos ] );
			$data['backup'] = array_values( $data['backup'] );
			update_user_meta( $user_id, self::META, $data );
			return true;
		}
		return false;
	}

	// ── TOTP ─────────────────────────────────────────────────────────────────

	/** The time step a code belongs to (one step either side allowed for clock drift), or 0. */
	private static function match_step( string $secret, string $code ): int {
		if ( ! preg_match( '/^\d{' . self::DIGITS . '}$/', $code ) ) {
			return 0;
		}
		$now = (int) floor( time() / self::PERIOD );
		for ( $step = $now - 1; $step <= $now + 1; $step++ ) {
			if ( hash_equals( self::code( $secret, $step ), $code ) ) {
				return $step;
			}
		}
		return 0;
	}

	private static function code( string $secret, int $step ): string {
		$key    = self::base32_decode( $secret );
		$hmac   = hash_hmac( 'sha1', pack( 'N2', 0, $step ), $key, true );
		$offset = ord( $hmac[19] ) & 0x0f;
		$value  = ( ( ord( $hmac[ $offset ] ) & 0x7f ) << 24 ) | ( ord( $hmac[ $offset + 1 ] ) << 16 ) | ( ord( $hmac[ $offset + 2 ] ) << 8 ) | ord( $hmac[ $offset + 3 ] );
		return str_pad( (string) ( $value % ( 10 ** self::DIGITS ) ), self::DIGITS, '0', STR_PAD_LEFT );
	}

	private static function base32_encode( string $binary ): string {
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$bits     = '';
		foreach ( str_split( $binary ) as $char ) {
			$bits .= str_pad( decbin( ord( $char ) ), 8, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 5 ) as $chunk ) {
			$out .= $alphabet[ bindec( str_pad( $chunk, 5, '0' ) ) ];
		}
		return $out;
	}

	private static function base32_decode( string $text ): string {
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$bits     = '';
		foreach ( str_split( strtoupper( $text ) ) as $char ) {
			$pos = strpos( $alphabet, $char );
			if ( false !== $pos ) {
				$bits .= str_pad( decbin( $pos ), 5, '0', STR_PAD_LEFT );
			}
		}
		$out = '';
		foreach ( str_split( $bits, 8 ) as $byte ) {
			if ( 8 === strlen( $byte ) ) {
				$out .= chr( bindec( $byte ) );
			}
		}
		return $out;
	}

	// ── Storage ──────────────────────────────────────────────────────────────

	/** The secret is kept sealed with a key made from the site's salts, so a copy of the database alone does not give it away. */
	private static function seal( string $secret ): string {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return 'p:' . $secret;
		}
		$iv    = random_bytes( 12 );
		$tag   = '';
		$plain = openssl_encrypt( $secret, 'aes-256-gcm', hash( 'sha256', wp_salt( 'auth' ), true ), OPENSSL_RAW_DATA, $iv, $tag );
		return false === $plain ? 'p:' . $secret : 'g:' . base64_encode( $iv . $tag . $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary to text for storage.
	}

	private static function open( string $stored ): string {
		if ( 0 === strpos( $stored, 'p:' ) ) {
			return substr( $stored, 2 );
		}
		$raw = base64_decode( substr( $stored, 2 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary from storage.
		if ( false === $raw || strlen( $raw ) < 29 || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', hash( 'sha256', wp_salt( 'auth' ), true ), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $plain ? '' : $plain;
	}

	private static function hash_backup( string $code ): string {
		return hash_hmac( 'sha256', strtolower( preg_replace( '/[\s-]+/', '', $code ) ), wp_salt( 'auth' ) );
	}

	// ── Ajax (the account of whoever is logged in) ───────────────────────────

	private static function authorize(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	private static function posted_code(): string {
		return isset( $_POST['code'] ) ? preg_replace( '/[\s-]+/', '', sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
	}

	/** Makes a new secret (not active yet) and returns what the app needs. */
	public static function ajax_start(): void {
		self::authorize();
		$user   = wp_get_current_user();
		$secret = self::base32_encode( random_bytes( 20 ) );
		update_user_meta( $user->ID, self::META, array( 'pending' => self::seal( $secret ) ) );
		$issuer = rawurlencode( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		wp_send_json_success(
			array(
				'secret' => trim( chunk_split( $secret, 4, ' ' ) ),
				'uri'    => 'otpauth://totp/' . $issuer . ':' . rawurlencode( $user->user_login ) . '?secret=' . $secret . '&issuer=' . $issuer . '&period=' . self::PERIOD . '&digits=' . self::DIGITS,
			)
		);
	}

	/** Checks the first code from the app, switches two-step login on for this account and returns its backup codes once. */
	public static function ajax_confirm(): void {
		self::authorize();
		$user_id = get_current_user_id();
		$data    = self::data( $user_id );
		$secret  = ! empty( $data['pending'] ) ? self::open( (string) $data['pending'] ) : '';
		$step    = '' !== $secret ? self::match_step( $secret, self::posted_code() ) : 0;
		if ( ! $step ) {
			wp_send_json_error( array( 'message' => __( 'The code does not match. Check the time on your phone and try again.', 'baza-helper' ) ) );
		}
		$codes  = array();
		$hashes = array();
		for ( $i = 0; $i < 8; $i++ ) {
			$code     = strtolower( wp_generate_password( 10, false, false ) );
			$codes[]  = substr( $code, 0, 5 ) . '-' . substr( $code, 5 );
			$hashes[] = self::hash_backup( $code );
		}
		update_user_meta(
			$user_id,
			self::META,
			array(
				'enabled' => true,
				'secret'  => $data['pending'],
				'last'    => $step,
				'backup'  => $hashes,
			)
		);
		wp_send_json_success(
			array(
				'message' => __( 'Two-step login is on for your account.', 'baza-helper' ),
				'codes'   => $codes,
			)
		);
	}

	/** Turns it off for this account, after a code (or a backup code). */
	public static function ajax_disable(): void {
		self::authorize();
		$user_id = get_current_user_id();
		if ( ! self::enabled( $user_id ) || ! self::accept( $user_id, self::posted_code() ) ) {
			wp_send_json_error( array( 'message' => __( 'The code does not match.', 'baza-helper' ) ) );
		}
		delete_user_meta( $user_id, self::META );
		wp_send_json_success( array( 'message' => __( 'Two-step login is off for your account.', 'baza-helper' ) ) );
	}
}

TwoFactor::boot();
