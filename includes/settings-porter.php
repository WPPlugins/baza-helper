<?php
/**
 * Export and import of every Baza Helper setting.
 *
 * What goes in is found, not listed: every option whose name starts with `baza_helper_`, plus `baza_helper_landing_settings`, except the
 * working data named in EXCLUDE (queues, caches, counters, generated files). A new setting therefore travels by itself as
 * long as it is stored in an option named `baza_helper_<something>`. Passwords, secrets and tokens are never exported and an
 * import keeps the ones already on the site.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class SettingsPorter {

	private const FORMAT  = 'baza-helper-settings';
	private const VERSION = 1;

	/** Option names that are working data, not settings. */
	private const EXCLUDE = '/^baza_helper_(img_|image_(job|seen|upload_queue)|cache_|data_version|installed_at|review_state|optimization_build|rewriter_version|static_server_check|site_icon_assets|translate_queue|redirects_db|security_(rules|locks)|environment_log|lcp|html_sitemap_version|usage_version|media_sync_runs|sr_undo|unused_job|content_review_report|license_)/';

	/** Keys inside a setting that hold secrets. */
	private const SECRET = '/(pass|secret|token|api_?key|license)/i';

	/**
	 * Options that a file must never write, because they hold what protects the site or what the plugin itself decides (an exported file may come from
	 * anywhere): the security and access settings, everything of the antivirus (the list of ignored files and the quarantine records decide where a file
	 * is put back), the copies of Update Guard, the Content Review connectors, and anything whose name says it is a key, a hash or a salt.
	 */
	private const NO_IMPORT = '/^baza_helper_(security|access|av_|antivirus_|guard_|cr_|content_review_|search_insights_|backup|gitupdate|git_update|messengers$)|(hash|_key|keys|salt|nonce)$/i';

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_settings_export', array( self::class, 'ajax_export' ) );
		add_action( 'wp_ajax_baza_helper_settings_preview', array( self::class, 'ajax_preview' ) );
		add_action( 'wp_ajax_baza_helper_settings_import', array( self::class, 'ajax_import' ) );
	}

	/** @return string[] Names of the options that are settings. */
	public static function names(): array {
		global $wpdb;
		$like = $wpdb->esc_like( 'baza_helper_' ) . '%';
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name = %s ORDER BY option_name', $wpdb->options, $like, 'baza_helper_landing_settings' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A one-off listing of option names.
		// A setting whose own name says it is a secret (a licence key, a token) never travels, whatever its value looks like.
		return array_values( array_filter( (array) $rows, static fn( string $n ): bool => ! preg_match( self::EXCLUDE, $n ) && ! preg_match( self::SECRET, $n ) ) );
	}

	/** Whether an option name may be written by an import. */
	private static function allowed( string $name ): bool {
		return ( 0 === strpos( $name, 'baza_helper_' ) || 'baza_helper_landing_settings' === $name ) && ! preg_match( self::EXCLUDE, $name ) && ! preg_match( self::SECRET, $name ) && ! preg_match( self::NO_IMPORT, $name ) && 1 === preg_match( '/^[a-z0-9_]{1,120}$/', $name );
	}

	/**
	 * A value without its secrets.
	 *
	 * @param mixed $value Option value.
	 * @return mixed
	 */
	private static function scrub( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$out = array();
		foreach ( $value as $key => $item ) {
			if ( is_string( $key ) && preg_match( self::SECRET, $key ) ) {
				continue;
			}
			$out[ $key ] = self::scrub( $item );
		}
		return $out;
	}

	/**
	 * An imported value, with the secrets of the current one put back.
	 *
	 * @param mixed $new     Imported value.
	 * @param mixed $current Value on this site.
	 * @return mixed
	 */
	private static function merge_secrets( $new, $current ) {
		if ( ! is_array( $new ) || ! is_array( $current ) ) {
			return $new;
		}
		foreach ( $current as $key => $item ) {
			if ( is_string( $key ) && preg_match( self::SECRET, $key ) ) {
				$new[ $key ] = $item;
			} elseif ( isset( $new[ $key ] ) ) {
				$new[ $key ] = self::merge_secrets( $new[ $key ], $item );
			}
		}
		return $new;
	}

	/** @return array<string,mixed> */
	public static function export(): array {
		$options = array();
		foreach ( self::names() as $name ) {
			$options[ $name ] = self::scrub( get_option( $name ) );
		}
		return array(
			'format'   => self::FORMAT,
			'version'  => self::VERSION,
			'plugin'   => BAZA_HELPER_VERSION,
			'site'     => home_url(),
			'exported' => gmdate( 'c' ),
			'options'  => $options,
		);
	}

	private static function authorize(): void {
		if ( ! \BazaHelper\Access::can() || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	/** The posted file as options, or an error answer. */
	private static function posted(): array {
		$data = \BazaHelper\Request::posted_json( 'payload', 5000000 );
		if ( ! is_array( $data ) || self::FORMAT !== ( $data['format'] ?? '' ) || ! is_array( $data['options'] ?? null ) ) {
			wp_send_json_error( array( 'message' => __( 'This is not a Baza Helper settings file.', 'baza-helper' ) ) );
		}
		// A file made by an earlier release names the Analytics and Cookie banner settings `ulp_settings`.
		if ( isset( $data['options']['ulp_settings'] ) && ! isset( $data['options']['baza_helper_landing_settings'] ) ) {
			$data['options']['baza_helper_landing_settings'] = $data['options']['ulp_settings'];
		}
		return array_filter( $data['options'], static fn( $v, $k ): bool => is_string( $k ) && self::allowed( $k ), ARRAY_FILTER_USE_BOTH );
	}

	public static function ajax_export(): void {
		self::authorize();
		wp_send_json_success( array( 'file' => self::export() ) );
	}

	/** Lists what the file would change, without changing anything. */
	public static function ajax_preview(): void {
		self::authorize();
		$rows = array();
		foreach ( self::posted() as $name => $value ) {
			$current = get_option( $name, null );
			$same    = wp_json_encode( self::scrub( $current ) ) === wp_json_encode( $value );
			$rows[]  = array(
				'name'   => $name,
				'status' => null === $current ? 'new' : ( $same ? 'same' : 'changed' ),
			);
		}
		wp_send_json_success( array( 'rows' => $rows ) );
	}

	public static function ajax_import(): void {
		self::authorize();
		$chosen = isset( $_POST['names'] ) ? array_map( 'sanitize_key', \BazaHelper\Request::post_array( 'names' ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Cleaned here; nonce verified in authorize().
		$done   = 0;
		foreach ( self::posted() as $name => $value ) {
			if ( ! in_array( $name, $chosen, true ) ) {
				continue;
			}
			update_option( $name, self::merge_secrets( $value, get_option( $name, null ) ) );
			++$done;
		}
		do_action( 'baza_helper_settings_imported', $chosen );
		wp_send_json_success(
			array(
				/* translators: %d: number of settings imported. */
				'message' => sprintf( _n( '%d setting imported.', '%d settings imported.', $done, 'baza-helper' ), $done ),
			)
		);
	}
}

if ( Modules::enabled( 'settings-porter' ) ) {
	SettingsPorter::boot();
}
