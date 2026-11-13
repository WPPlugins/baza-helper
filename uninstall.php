<?php
/**
 * Removes Baza Helper's data when the plugin is deleted from the Plugins screen.
 *
 * Only the plugin's own options, scheduled
 * events and generated cache folders are removed. The theme's settings belong to the theme and
 * are left alone.
 *
 * @package BazaHelper
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}


$baza_helper_options = array(
	'baza_helper_optimization',
	'baza_helper_lcp',
	'baza_helper_static_server_check',
	'baza_helper_site_identity',
	'baza_helper_seo_technical',
	'baza_helper_image_formats',
	'baza_helper_image_job',
	'baza_helper_image_lock',
	'baza_helper_image_seen',
	'baza_helper_warm_lock',
	'baza_helper_lighthouse_report',
	'baza_helper_landing_settings',
	'ulp_settings',
	'baza_helper_modules',
	'baza_helper_access',
	'baza_helper_storage',
	'baza_helper_environment',
	'baza_helper_environment_log',
	'baza_helper_security',
	'baza_helper_security_locks',
	'baza_helper_security_rules',
	'baza_helper_redirects',
	'baza_helper_redirects_db',
	'baza_helper_translate',
	'baza_helper_gitupdate',
	'baza_helper_gitupdate_state',
	'baza_helper_translate_queue',
	'baza_helper_content_review_report',
	'baza_helper_critical_css_history',
	'baza_helper_rucss',
	'baza_helper_menus',
	'baza_helper_menu_locations',
	'baza_helper_data_version',
	'baza_helper_ccss_lock',
	'baza_helper_ccss_availability',
	'baza_helper_order',
	'baza_helper_duplicate',
	'baza_helper_list_columns',
	'baza_helper_html_sitemap',
	'baza_helper_html_sitemap_version',
	'baza_helper_usage_version',
	'baza_helper_media_sync',
	'baza_helper_media_sync_runs',
	'baza_helper_promo_off',
	'baza_helper_external_links',
	'baza_helper_cf7',
	'baza_helper_cf7_strings',
	'baza_helper_cf7_failures',
	'baza_helper_journey_bar',
);

$baza_helper_delete = static function ( $site_id = 0 ) use ( $baza_helper_options ) {
	if ( $site_id ) {
		switch_to_blog( $site_id );
	}

	// The owner can choose to keep the data (Access & data tab); it is deleted unless they said no.
	$baza_helper_access = get_option( 'baza_helper_access', array() );
	if ( is_array( $baza_helper_access ) && array_key_exists( 'delete_data', $baza_helper_access ) && empty( $baza_helper_access['delete_data'] ) ) {
		if ( $site_id ) {
			restore_current_blog();
		}
		return;
	}

	foreach ( $baza_helper_options as $baza_helper_option ) {
		delete_option( $baza_helper_option );
	}

	// Per-page SEO fields and the marks left on replaced images.
	delete_post_meta_by_key( '_baza_helper_seo' );
	delete_post_meta_by_key( '_baza_theme_seo' ); // The copy left behind by the 3.0 data move.
	foreach ( array( '_baza_helper_translated_from', '_baza_helper_translated_lang', '_baza_helper_translated_at', '_baza_helper_replaced', '_baza_helper_site_icon_source' ) as $baza_helper_old_meta ) {
		delete_post_meta_by_key( $baza_helper_old_meta ); // Names before the prefix was added to every key.
	}
	delete_metadata( 'term', 0, '_baza_helper_order', '', true );
	delete_metadata( 'term', 0, '_baza_helper_seo', '', true ); // The SEO title and description of terms.
	delete_post_meta_by_key( '_baza_helper_replaced' );
	delete_post_meta_by_key( '_baza_helper_media_sync_backup' );
	delete_metadata( 'user', 0, 'baza_helper_filters', '', true ); // What each person chose in the filters.
	delete_metadata( 'user', 0, 'baza_helper_si_filters', '', true );
	// The dragged order of terms (post order lives in the posts' own menu_order and stays).
	delete_metadata( 'term', 0, '_baza_helper_order', '', true );
	delete_metadata( 'term', 0, '_baza_helper_seo', '', true ); // The SEO title and description of terms.

	wp_clear_scheduled_hook( 'baza_helper_redirects_prune' );
	wp_clear_scheduled_hook( 'baza_helper_storage_cleanup' );
	wp_clear_scheduled_hook( 'baza_helper_image_css_prune' );
	wp_clear_scheduled_hook( 'baza_helper_woo_clean' );
	foreach ( array( 'baza_helper_av_sync', 'baza_helper_av_scheduled', 'baza_helper_av_continue', 'baza_helper_av_watch' ) as $baza_helper_av_hook ) {
		wp_clear_scheduled_hook( $baza_helper_av_hook );
	}
	wp_clear_scheduled_hook( 'baza_helper_translate_tick' );
	wp_clear_scheduled_hook( 'baza_helper_gitupdate_check' );
	delete_transient( 'baza_helper_translate_lock' );

	// The redirect rules and the 404 list have tables of their own.
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}baza_helper_redirects" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}baza_helper_404" );
	// The approved and rejected internal links.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}baza_helper_links" );
	// The copy of the Search Console data (Search Insights).
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}baza_helper_si_rows" );
	// The scan of the site, the choices of the filters and the leads counted for the Journey link (Search Insights).
	delete_option( 'baza_helper_si_scan' );
	delete_option( 'baza_helper_si_keywords' );
	delete_metadata( 'user', 0, 'baza_helper_si_filters', '', true );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_baza_helper_si_leads_' ) . '%', $wpdb->esc_like( '_transient_timeout_baza_helper_si_leads_' ) . '%' ) );
	// A key file the plugin put on the server (Search Insights).
	$baza_helper_si_settings = get_option( 'baza_helper_si_settings' );
	$baza_helper_si_file     = is_array( $baza_helper_si_settings ) ? (string) ( $baza_helper_si_settings['sa_file'] ?? '' ) : '';

	if ( '' !== $baza_helper_si_file && false !== strpos( $baza_helper_si_file, '/baza-helper-private/gsc-key-' ) && is_file( $baza_helper_si_file ) ) {
		wp_delete_file( $baza_helper_si_file );
	}
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}baza_helper_redirects" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}baza_helper_404" );
	// Short-lived counters and cached icons (login lockouts, generated site icons).
	foreach ( array( 'baza_helper_fail_', 'baza_helper_svg_icon_', 'baza_helper_img_try_', 'baza_helper_ccss_' ) as $baza_helper_prefix ) {
		foreach ( array( '_transient_', '_transient_timeout_' ) as $baza_helper_kind ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $baza_helper_kind . $baza_helper_prefix ) . '%' ) );
		}
	}
	// Settings copied from their old `baza_theme_` names, and the converted-image map those releases wrote.
	foreach ( array( 'optimization', 'static_server_check', 'site_identity', 'site_icon_assets', 'code_snippets', 'seo_technical', 'image_formats', 'image_job', 'image_seen', 'image_upload_queue', 'image_lock', 'lighthouse_report', 'cache_generation', 'cache_warm_job', 'warm_lock' ) as $baza_helper_legacy ) {
		delete_option( 'baza_theme_' . $baza_helper_legacy );
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'baza_theme_img_' ) . '%' ) );
	// The Content Review proposals and journal (private posts of their own type, with their meta).
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( %s, %s, %s )", 'baza_helper_proposal', 'baza_helper_proposal', 'baza_ds_proposal' ) ) as $baza_helper_proposal ) {
		wp_delete_post( (int) $baza_helper_proposal, true );
	}
	// Whatever else the plugin kept under its prefix, in any version: options, transients, user meta, post meta and term meta.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'baza_helper_' ) . '%', $wpdb->esc_like( '_transient_baza_helper_' ) . '%', $wpdb->esc_like( '_transient_timeout_baza_helper_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s OR meta_key LIKE %s", $wpdb->esc_like( 'baza_helper_' ) . '%', $wpdb->esc_like( '_baza_helper_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_baza_helper_' ) . '%' ) );
	// The form entries (private posts of their own type; their files go with them) and the meta of every post.
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'baza_helper_entry' ) ) as $baza_helper_entry ) {
		wp_delete_post( (int) $baza_helper_entry, true );
	}
	// The mouse recordings of Journey analytics (private posts of their own type).
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'baza_helper_mouse' ) ) as $baza_helper_mouse ) {
		wp_delete_post( (int) $baza_helper_mouse, true );
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_baza_helper_' ) . '%' ) );
	// Deleting posts can touch a version counter again: the options go once more.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'baza_helper_' ) . '%' ) );
	// Every event the plugin scheduled.
	foreach ( (array) _get_cron_array() as $baza_helper_events ) {
		foreach ( array_keys( (array) $baza_helper_events ) as $baza_helper_hook ) {
			if ( 0 === strpos( (string) $baza_helper_hook, 'baza_helper_' ) ) {
				wp_unschedule_hook( (string) $baza_helper_hook );
			}
		}
	}
	// Every menu's items (baza_helper_menu_items_<id>).
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'baza_helper_menu_items_' ) . '%' ) );
	// phpcs:enable

	wp_clear_scheduled_hook( 'baza_helper_cache_cleanup' );
	wp_clear_scheduled_hook( 'baza_helper_cache_warm_batch' );

	// Generated folders under uploads.
	require_once ABSPATH . 'wp-admin/includes/file.php';

	global $wp_filesystem;
	WP_Filesystem();

	$uploads = wp_get_upload_dir();

	// The marked block the security tool may have written to uploads/.htaccess.
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	$baza_helper_htaccess = trailingslashit( $uploads['basedir'] ) . '.htaccess';
	if ( file_exists( $baza_helper_htaccess ) ) {
		insert_with_markers( $baza_helper_htaccess, 'Baza Helper security', array() );
	}

	$baza_helper_folders = glob( trailingslashit( $uploads['basedir'] ) . 'baza-helper-*', GLOB_ONLYDIR ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Lists our own folders under uploads.
	foreach ( array_map( 'basename', is_array( $baza_helper_folders ) ? $baza_helper_folders : array() ) as $baza_helper_dir ) {
		$path = trailingslashit( $uploads['basedir'] ) . $baza_helper_dir;

		if ( $wp_filesystem && $wp_filesystem->is_dir( $path ) ) {
			$wp_filesystem->delete( $path, true );
		}
	}

	if ( $site_id ) {
		restore_current_blog();
	}
};

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $baza_helper_site ) {
		$baza_helper_delete( (int) $baza_helper_site );
	}
} else {
	$baza_helper_delete();
}
