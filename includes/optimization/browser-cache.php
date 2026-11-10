<?php
/**
 * Browser cache rules for static files (images, fonts, CSS, JS) written to .htaccess.
 *
 * PHP cannot set headers for files the web server sends itself, so on Apache and LiteSpeed the
 * rules live in a marked block of the site's .htaccess (WordPress's own insert_with_markers());
 * removing them takes the block out again. Nginx has no .htaccess: the card shows the lines to copy.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Optimization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

final class BrowserCache {
	private const MARKER = 'Baza Helper browser cache';

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_browser_cache', array( self::class, 'ajax' ) );
	}

	/** @return string[] The lines of the block. */
	public static function rules(): array {
		return array(
			'<IfModule mod_expires.c>',
			'ExpiresActive On',
			'ExpiresByType image/avif "access plus 1 year"',
			'ExpiresByType image/webp "access plus 1 year"',
			'ExpiresByType image/jpeg "access plus 1 year"',
			'ExpiresByType image/png "access plus 1 year"',
			'ExpiresByType image/gif "access plus 1 year"',
			'ExpiresByType image/svg+xml "access plus 1 year"',
			'ExpiresByType image/x-icon "access plus 1 year"',
			'ExpiresByType font/woff2 "access plus 1 year"',
			'ExpiresByType font/woff "access plus 1 year"',
			'ExpiresByType font/ttf "access plus 1 year"',
			'ExpiresByType video/mp4 "access plus 1 year"',
			'ExpiresByType video/webm "access plus 1 year"',
			'ExpiresByType text/css "access plus 1 month"',
			'ExpiresByType application/javascript "access plus 1 month"',
			'ExpiresByType text/javascript "access plus 1 month"',
			'</IfModule>',
			'<IfModule mod_headers.c>',
			'<FilesMatch "\.(avif|webp|jpe?g|png|gif|svg|ico|woff2?|ttf|otf|mp4|webm)$">',
			'Header set Cache-Control "public, max-age=31536000"',
			'</FilesMatch>',
			'<FilesMatch "\.(css|js)$">',
			'Header set Cache-Control "public, max-age=2592000"',
			'</FilesMatch>',
			'</IfModule>',
		);
	}

	private static function file(): string {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php'; }
		return trailingslashit( get_home_path() ) . '.htaccess';
	}

	private static function server(): string {
		$software = strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ?? '' ) ) );
		if ( false !== strpos( $software, 'litespeed' ) ) {
			return 'litespeed'; }
		if ( false !== strpos( $software, 'apache' ) ) {
			return 'apache'; }
		if ( false !== strpos( $software, 'nginx' ) ) {
			return 'nginx'; }
		return 'other';
	}

	/** @return array{server:string,file:string,writable:bool,rules:bool,active:bool,supported:bool,lines:string[]} */
	public static function status(): array {
		if ( ! function_exists( 'extract_from_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php'; }
		$file     = self::file();
		$server   = self::server();
		$exists   = file_exists( $file );
		$writable = $exists ? wp_is_writable( $file ) : wp_is_writable( dirname( $file ) );
		return array(
			'server'    => $server,
			'file'      => $file,
			'writable'  => $writable,
			// The marker is only a statement about the file. It counts as "active" where the server reads .htaccess; on Nginx the file is ignored.
			'rules'     => $exists && (bool) extract_from_markers( $file, self::MARKER ),
			'active'    => $exists && (bool) extract_from_markers( $file, self::MARKER ) && in_array( $server, array( 'apache', 'litespeed' ), true ),
			'supported' => in_array( $server, array( 'apache', 'litespeed' ), true ),
			'lines'     => self::rules(),
		);
	}

	/** Seconds a response says it may be kept: max-age, else Expires minus now; 0 when it says nothing. */
	public static function lifetime( string $control, string $expires, ?int $now = null ): int {
		if ( preg_match( '/(?:^|[\s,])max-age\s*=\s*(\d+)/i', $control, $match ) ) {
			return (int) $match[1];
		}
		$time = '' !== $expires ? strtotime( $expires ) : false;
		return false === $time ? 0 : max( 0, $time - ( $now ?? time() ) );
	}

	/** Files whose headers are read: a stylesheet and a script of this plugin, WordPress's own jQuery, and a merged file when there is one. */
	private static function targets(): array {
		$targets = array(
			array( 'CSS', BAZA_HELPER_URL . 'assets/css/front.min.css' ),
			array( 'JS', includes_url( 'js/jquery/jquery.min.js' ) ),
		);
		$merged = glob( Combine::root() . '/*.css' );
		if ( $merged ) {
			$targets[] = array( 'CSS (merged)', trailingslashit( Combine::url() ) . basename( (string) end( $merged ) ) );
		}
		return $targets;
	}

	/**
	 * What the web server REALLY sends for those files (a HEAD request for each). This is the only proof the browser cache works:
	 * the rules in .htaccess say what was asked for, not what the server does (Nginx ignores them; a CDN or a proxy can overwrite them).
	 *
	 * @return array{verdict:string,files:array<int,array{label:string,url:string,control:string,expires:string,seconds:int,ok:bool,error:string}>}
	 */
	public static function check(): array {
		$files = array();
		foreach ( self::targets() as $target ) {
			$response = wp_remote_head(
				$target[1],
				array(
					'timeout'     => 5,
					'redirection' => 2,
				)
			);
			if ( is_wp_error( $response ) ) {
				$files[] = array(
					'label'   => $target[0],
					'url'     => $target[1],
					'control' => '',
					'expires' => '',
					'seconds' => 0,
					'ok'      => false,
					'error'   => $response->get_error_message(),
				);
				continue;
			}
			$control = (string) wp_remote_retrieve_header( $response, 'cache-control' );
			$expires = (string) wp_remote_retrieve_header( $response, 'expires' );
			$seconds = self::lifetime( $control, $expires );
			$files[] = array(
				'label'   => $target[0],
				'url'     => $target[1],
				'control' => $control,
				'expires' => $expires,
				'seconds' => $seconds,
				'ok'      => $seconds >= DAY_IN_SECONDS,
				'error'   => '',
			);
		}
		$good = count( array_filter( $files, static fn( $f ) => $f['ok'] ) );
		$bad  = count( array_filter( $files, static fn( $f ) => '' !== $f['error'] ) );
		return array(
			'verdict' => $bad === count( $files ) ? 'unchecked' : ( $good === count( $files ) ? 'sent' : ( $good ? 'partly' : 'missing' ) ),
			'files'   => $files,
		);
	}

	private static function verdict_text( string $verdict ): string {
		$texts = array(
			'sent'      => __( 'The server sends a long cache lifetime for every file checked.', 'baza-helper' ),
			'partly'    => __( 'The server sends a long cache lifetime for some of the files checked, not all.', 'baza-helper' ),
			'missing'   => __( 'The server does NOT send a long cache lifetime (Cache-Control / Expires) for the files checked.', 'baza-helper' ),
			'unchecked' => __( 'The files could not be requested from here, so the headers could not be checked.', 'baza-helper' ),
		);
		return $texts[ $verdict ] ?? '';
	}

	public static function ajax(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 ); }
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php'; }
		$do     = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		$status = self::status();
		if ( 'apply' === $do || 'remove' === $do ) {
			if ( ! $status['supported'] && 'apply' === $do ) {
				wp_send_json_error( array( 'message' => __( 'This server does not read .htaccess. Copy the Nginx lines below into your server configuration instead.', 'baza-helper' ) ), 400 ); }
			if ( ! $status['writable'] ) {
				wp_send_json_error( array( 'message' => __( 'The .htaccess file is not writable. Make it writable, or paste the lines below into it yourself.', 'baza-helper' ) ), 400 ); }
			$written = insert_with_markers( $status['file'], self::MARKER, 'apply' === $do ? self::rules() : array() );
			if ( ! $written ) {
				wp_send_json_error( array( 'message' => __( 'Could not write the .htaccess file.', 'baza-helper' ) ), 500 ); }
			$status = self::status();
		}
		$check = self::check();
		$note  = '';
		if ( 'apply' === $do ) {
			$note = 'sent' === $check['verdict']
				? __( 'Done: the server now tells browsers to keep static files.', 'baza-helper' )
				: __( 'The rules are written, but the server does not send the headers yet. A CDN or a server cache in front may need purging, or the host ignores .htaccess.', 'baza-helper' );
		} elseif ( 'remove' === $do ) {
			$note = __( 'The rules were removed.', 'baza-helper' ); }
		wp_send_json_success(
			array(
				'status'  => $status,
				'check'   => $check,
				'verdict' => self::verdict_text( $check['verdict'] ),
				'rules'   => self::rules_text( $status ),
				'rules_note' => self::rules_note( $status ),
				'note'    => $note,
			)
		);
	}

	/** The state of the .htaccess block only, short (never a claim about what the server does). */
	private static function rules_text( array $status ): string {
		if ( ! $status['supported'] ) {
			return __( 'Not used on this server', 'baza-helper' ); }
		return $status['active'] ? __( 'Present', 'baza-helper' ) : __( 'Not present', 'baza-helper' );
	}

	/** What to do when the server does not read .htaccess; '' when there is nothing to add. */
	private static function rules_note( array $status ): string {
		if ( $status['supported'] ) {
			return ''; }
		return $status['rules']
			? __( 'A block is in .htaccess, but this server (Nginx or another) does not read .htaccess: it has no effect. Use the lines below in the server configuration.', 'baza-helper' )
			: __( 'Not used: this server does not read .htaccess. Use the lines below in the server configuration.', 'baza-helper' );
	}

	public static function render(): void {
		$status = self::status();
		echo '<div class="baza-helper-ui-card" id="baza-helper-browser-cache" data-active="' . ( $status['active'] ? '1' : '0' ) . '"><h3>' . esc_html__( 'Browser cache for static files', 'baza-helper' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Images, fonts, CSS and JS get a long lifetime, so a returning visitor does not download them again. PageSpeed reports this as "Use efficient cache lifetimes". The rules go into a marked block of the .htaccess file and can be removed here at any time.', 'baza-helper' ) . '</p>';
		echo '<div class="baza-helper-queue-head"><p class="baza-helper-bc-pill" id="baza-helper-browser-cache-headers" role="status">' . esc_html__( 'Checking…', 'baza-helper' ) . '</p></div>';
		echo '<dl class="baza-helper-image-metrics"><div><dt>' . esc_html__( 'Rules in .htaccess', 'baza-helper' ) . '</dt><dd id="baza-helper-browser-cache-state">' . esc_html( self::rules_text( $status ) ) . '</dd></div>';
		echo '<div><dt>' . esc_html__( 'Files with a long cache lifetime', 'baza-helper' ) . '</dt><dd id="baza-helper-browser-cache-count">-</dd></div></dl>';
		echo '<ul class="baza-helper-bc-files" id="baza-helper-browser-cache-files"></ul>';
		$note = self::rules_note( $status );
		echo '<p class="description" id="baza-helper-browser-cache-rules-note"' . ( '' === $note ? ' hidden' : '' ) . '>' . esc_html( $note ) . '</p>';
		echo '<div class="baza-helper-image-actions"><button type="button" class="bbc-button bbc-button-primary" data-bc="apply"' . ( $status['supported'] ? '' : ' disabled' ) . '>' . esc_html__( 'Apply the rules', 'baza-helper' ) . '</button><button type="button" class="bbc-button" data-bc="check">' . esc_html__( 'Check what the server sends', 'baza-helper' ) . '</button><button type="button" class="bbc-button" data-bc="remove"' . ( $status['rules'] ? '' : ' hidden' ) . '>' . esc_html__( 'Remove the rules', 'baza-helper' ) . '</button><span class="baza-helper-action-note" id="baza-helper-browser-cache-note" role="status"></span></div>';
		baza_helper_accordion_start( __( 'The lines (for Nginx or a manual setup)', 'baza-helper' ) );
		echo '<pre class="baza-helper-performance-server-example">' . esc_html( implode( "\n", $status['lines'] ) . "\n\n# Nginx:\nlocation ~* \\.(avif|webp|jpe?g|png|gif|svg|ico|woff2?|ttf|otf|mp4|webm)\$ { expires 1y; add_header Cache-Control \"public\"; }\nlocation ~* \\.(css|js)\$ { expires 30d; add_header Cache-Control \"public\"; }" ) . '</pre>';
		baza_helper_accordion_end();
		echo '</div>';
	}
}
