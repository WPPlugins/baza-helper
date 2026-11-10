<?php
/**
 * Who may use Baza Helper.
 *
 * By default every administrator can. The owner of the site can narrow it to chosen administrators:
 * everybody else loses the menu, the screens and every action of the plugin. Nobody can lock
 * themselves out - the person saving is always kept - and defining BAZA_HELPER_ACCESS_ALL as true
 * in wp-config.php restores access for every administrator.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Access {

	public const OPTION = 'baza_helper_access';

	/** @return array{mode:string,users:int[],modules:array<string,int[]>,delete_data:int} */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$modules = array();
		foreach ( (array) ( $saved['modules'] ?? array() ) as $key => $users ) {
			$users = array_values( array_unique( array_filter( array_map( 'absint', (array) $users ) ) ) );
			if ( $users && is_string( $key ) ) {
				$modules[ sanitize_key( $key ) ] = $users;
			}
		}
		return array(
			'mode'        => 'selected' === ( $saved['mode'] ?? '' ) ? 'selected' : 'all',
			'users'       => array_values( array_unique( array_filter( array_map( 'absint', (array) ( $saved['users'] ?? array() ) ) ) ) ),
			// A tool with a list here may be used only by the administrators on it (a tool without one: everybody the plugin is open to).
			'modules'     => $modules,
			// Whether deleting the plugin from the Plugins screen also deletes everything it stored. On unless switched off.
			'delete_data' => array_key_exists( 'delete_data', $saved ) ? (int) ! empty( $saved['delete_data'] ) : 1,
		);
	}

	/** Whether this user may use the plugin: an administrator, and allowed by the list. */
	public static function can( ?int $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}
		$is_admin = user_can( $user_id, 'manage_options' );
		if ( ! $is_admin ) {
			return false;
		}
		if ( defined( 'BAZA_HELPER_ACCESS_ALL' ) && BAZA_HELPER_ACCESS_ALL ) {
			return true;
		}
		$settings = self::settings();
		return 'all' === $settings['mode'] || in_array( $user_id, $settings['users'], true );
	}

	/**
	 * Whether this user may use one tool: the plugin is open to them, and the tool is not narrowed to a list they are not on.
	 *
	 * @param string $key Tool key (the key of its tab, like `search-insights`).
	 */
	public static function can_module( string $key, ?int $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();
		if ( ! self::can( $user_id ) ) {
			return false;
		}
		if ( defined( 'BAZA_HELPER_ACCESS_ALL' ) && BAZA_HELPER_ACCESS_ALL ) {
			return true;
		}
		$list = self::settings()['modules'][ $key ] ?? array();
		return ! $list || in_array( $user_id, $list, true );
	}

	/** The tools a person can be kept out of, with the starts of the names of their ajax actions. @return array<string,string[]> */
	public static function prefixes(): array {
		return array(
			'search-insights' => array( 'baza_helper_si_' ),
			'content-review'  => array( 'baza_helper_content_review_' ),
			'internal-links'  => array( 'baza_helper_il_' ),
			'external-links'  => array( 'baza_helper_extlinks_' ),
			'translation-links' => array( 'baza_helper_tl_' ),
			'cf7'             => array( 'baza_helper_cf7_' ),
			'link-checker'    => array( 'baza_helper_links_' ),
			'translate'       => array( 'baza_helper_translate_' ),
			'backup'          => array( 'baza_helper_backup_' ),
			'redirects'       => array( 'baza_helper_redirects_' ),
			'security'        => array( 'baza_helper_security_', 'baza_helper_twofa_' ),
			'smtp'            => array( 'baza_helper_smtp_' ),
			'messengers'      => array( 'baza_helper_messengers_', 'baza_helper_telegram_' ),
			'media-sync'      => array( 'baza_helper_media_sync_' ),
			'unused-images'   => array( 'baza_helper_unused_' ),
			'unload'          => array( 'baza_helper_unload_' ),
			'search-replace'  => array( 'baza_helper_sr_' ),
			'seo-import'      => array( 'baza_helper_seoimport_' ),
			'db-cleanup'      => array( 'baza_helper_db_' ),
			'antivirus'       => array( 'baza_helper_av_' ),
			'cyr-to-lat'      => array( 'baza_helper_cyr2lat_' ),
			'duplicate'       => array( 'baza_helper_duplicate_' ),
			'order'           => array( 'baza_helper_order_' ),
			'html-sitemap'    => array( 'baza_helper_html_sitemap_' ),
			'list-columns'    => array( 'baza_helper_list_columns_' ),
			'cta'             => array( 'baza_helper_cta_' ),
			'elementor'       => array( 'baza_helper_elementor_', 'baza_helper_elhf_' ),
			'fonts'           => array( 'baza_helper_fonts_' ),
			'image-formats'   => array( 'baza_helper_compress_', 'baza_helper_image_', 'baza_helper_images_', 'baza_helper_media_formats' ),
			'optimization'    => array( 'baza_helper_advisor_', 'baza_helper_performance_', 'baza_helper_browser_cache', 'baza_helper_cache_', 'baza_helper_ccss_' ),
			'git-update'      => array( 'baza_helper_gitupdate_', 'baza_helper_check_update' ),
			'child-theme'     => array( 'baza_helper_child_theme_' ),
			'environment'     => array( 'baza_helper_environment_' ),
			'helpers'         => array( 'baza_helper_helpers_' ),
			'site-identity'   => array( 'baza_helper_site_identity_', 'baza_helper_favicon_' ),
			'seo-technical'   => array( 'baza_helper_technical_seo_' ),
			'breadcrumbs'     => array( 'baza_helper_breadcrumbs_' ),
			'shortcodes'      => array( 'baza_helper_shortcodes_' ),
			'settings-porter' => array( 'baza_helper_settings_export', 'baza_helper_settings_import', 'baza_helper_settings_preview' ),
			'entries'         => array( 'baza_helper_entries_', 'baza_helper_journey_', 'baza_helper_goal' ),
		);
	}

	/**
	 * The tool an ajax action belongs to, by the start of its name (an action of no tool: '').
	 *
	 * The actions of the tools are all named `baza_helper_...`; one check before any of them runs keeps a tool shut to the administrators who are
	 * not on its list, without every tool having to ask.
	 */
	public static function module_of_action( string $action ): string {
		foreach ( self::prefixes() as $key => $prefixes ) {
			foreach ( $prefixes as $prefix ) {
				if ( 0 === strpos( $action, $prefix ) ) {
					return $key;
				}
			}
		}
		return '';
	}

	/** One check before the ajax action of a tool: a tool narrowed to a list does not answer an administrator who is not on it. */
	public static function guard_ajax(): void {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only names the tool; every action checks its own nonce.
		if ( 0 !== strpos( $action, 'baza_helper_' ) ) {
			return;
		}
		$key = self::module_of_action( $action );
		if ( '' !== $key && is_user_logged_in() && ! self::can_module( $key ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
	}

	/** Administrators the owner can pick from. @return array<int,string> id => label */
	public static function administrators(): array {
		$out = array();
		foreach ( get_users( array( 'capability' => 'manage_options', 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name', 'user_email' ) ) ) as $user ) {
			$out[ (int) $user->ID ] = $user->display_name . ' (' . $user->user_email . ')';
		}
		return $out;
	}

	/**
	 * @param mixed $input Posted values.
	 * @return array{mode:string,users:int[],modules:array<string,int[]>,delete_data:int}
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$mode  = 'selected' === ( $input['mode'] ?? '' ) ? 'selected' : 'all';
		$known = array_keys( self::administrators() );
		$users = array_values( array_intersect( array_map( 'absint', (array) ( $input['users'] ?? array() ) ), $known ) );
		// The person saving always keeps access, so the site cannot be left with nobody.
		$users[] = get_current_user_id();
		// The tools narrowed to a list: the list is kept to the administrators who exist, and always holds the person saving.
		$modules = array();
		foreach ( (array) ( $input['modules'] ?? array() ) as $key => $row ) {
			$row = is_array( $row ) ? $row : array();
			if ( 'selected' !== ( $row['mode'] ?? '' ) || ! is_string( $key ) ) {
				continue;
			}
			$list              = array_values( array_intersect( array_map( 'absint', (array) ( $row['users'] ?? array() ) ), $known ) );
			$list[]            = get_current_user_id();
			$modules[ sanitize_key( $key ) ] = array_values( array_unique( $list ) );
		}
		return array(
			'mode'        => $mode,
			'users'       => array_values( array_unique( $users ) ),
			'modules'     => $modules,
			// An unchecked box is not posted, so the form sends a hidden 0 first and the box overrides it.
			'delete_data' => empty( $input['delete_data'] ) ? 0 : 1,
		);
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_access_save', array( self::class, 'ajax_save' ) );
		add_action( 'admin_init', array( self::class, 'guard_ajax' ), 1 );
	}

	public static function ajax_save(): void {
		if ( ! self::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_access' ) ), true );
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}
}

add_action( 'plugins_loaded', array( Access::class, 'boot' ), 5 );
