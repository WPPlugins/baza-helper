<?php
namespace BazaHelper\Optimization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
// The font and CSS rewriting here writes through the image-format tool's path and style helpers: plain classes, so they are
// loaded even when that tool is switched off (they hook into nothing).
foreach ( array( 'config', 'styles' ) as $baza_helper_shared ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable in an included template.
	require_once dirname( __DIR__ ) . '/image-formats/' . $baza_helper_shared . '.php'; }
foreach ( array( 'config', 'storage', 'frontend', 'combine', 'performance', 'lcp', 'link-names', 'icon-fonts', 'inline-css', 'delay-js', 'captcha', 'rucss', 'diagnostics', 'font-audit', 'stale-build', 'third-party', 'server-hints', 'advisor', 'static-cache', 'server-rules', 'htaccess-rules', 'server-check', 'browser-cache', 'warm', 'rebuild', 'critical-css/interface-generator', 'critical-css/class-url-guard', 'critical-css/class-anonymous-view', 'critical-css/class-api-generator', 'critical-css/class-cli-generator', 'critical-css/class-service', 'critical-css/class-controller', 'admin' ) as $part ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable in an included template.
	if ( is_file( __DIR__ . '/' . $part . '.php' ) ) {
		require_once __DIR__ . '/' . $part . '.php';
	} }
Frontend::boot();
Combine::boot();
Performance::boot();
Lcp::boot();
LinkNames::boot();
IconFonts::boot();
DelayJs::boot();
Captcha::boot();
InlineCss::boot();
Diagnostics::boot();
Advisor::boot();
BrowserCache::boot();
Rebuild::boot();
Admin::boot();
add_action( WARM_HOOK, array( Warm::class, 'tick' ) );
add_action( CLEAN_HOOK, array( Storage::class, 'cleanup' ) );
add_action( CLEAN_HOOK, array( StaticCache::class, 'cleanup' ) );
add_action(
	'send_headers',
	static function (): void {
		$path = \BazaHelper\Request::path();
		if ( strpos( $path, '/_baza-static-clock/' ) !== false || strpos( $path, '/baza-static-check-' ) !== false ) {
			header( 'X-Baza-WP-Boot: 1' ); }
	}
);
/**
 * Whether this request is a public page view (a visitor, a warm-up, a bot): not the admin, an ajax call, a cron run, the REST API or a command.
 * What a builder saves about a page while it draws it (Elementor's CSS and asset lists) is bookkeeping, not a change of the content; if it purged
 * the cache, the page being built could never be saved (its version would be out of date at once) and the cache would stay empty.
 */
function is_page_view(): bool {
	return ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) && 'GET' === \BazaHelper\Request::server( 'REQUEST_METHOD' ); }
function invalidate(): void {
	if ( Config::get()['auto_purge'] ) {
		Storage::purge(); } }
function affects_public_content( int $id ): bool {
	$post = get_post( $id );
	if ( ! $post || $post->post_status !== 'publish' ) {
		return false; }
	if ( is_post_publicly_viewable( $post ) ) {
		return true; }
	// Service prices and schedules are rendered publicly despite the plugin's private CPT.
	foreach ( array( 'SERVICE_POST_TYPE', 'ADD_SERVICE_POST_TYPE' ) as $constant ) {
		if ( function_exists( 'baza_helper_plugin_defined' ) && baza_helper_plugin_defined( $constant ) && $post->post_type === baza_helper_plugin_const( $constant ) ) {
			return true; }
	}
	return false;
}
add_action(
	'save_post',
	static function ( $id ): void {
		if ( ! wp_is_post_revision( $id ) && ! wp_is_post_autosave( $id ) && affects_public_content( (int) $id ) ) {
			invalidate();
		} }
);
add_action(
	'transition_post_status',
	static function ( $new, $old ): void {
		if ( $old === 'publish' && $new !== 'publish' ) {
			invalidate();
		} },
	10,
	2
);
foreach ( array( 'deleted_post', 'wp_update_nav_menu', 'created_term', 'edited_term', 'delete_term', 'switch_theme', 'baza_helper_image_formats_updated' ) as $hook ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable in an included template.
	add_action( $hook, __NAMESPACE__ . '\\invalidate' ); }
foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable in an included template.
	add_action(
		$hook,
		static function ( $meta_id, $post_id, $key ): void {
			if ( ! in_array( $key, array( '_edit_lock', '_edit_last' ), true ) && ! is_page_view() && affects_public_content( (int) $post_id ) ) {
				invalidate(); }
		},
		10,
		3
	);
}
add_action(
	'updated_option',
	static function ( $key ): void {
		if ( 0 === strpos( (string) $key, 'baza_helper_menu' ) || in_array( $key, array( baza_helper_theme_contract( 'option', 'settings' ), baza_helper_theme_contract( 'option', 'widgets' ), 'baza_helper_landing_settings', 'baza_helper_optimization', 'baza_helper_image_formats', 'baza_helper_site_identity', 'site_icon', 'baza_helper_seo_technical', 'blogname', 'blogdescription', 'page_on_front', 'show_on_front', 'permalink_structure' ), true ) ) {
			invalidate(); }
	}
);

add_action(
	'wp',
	static function (): void {
		if ( Config::get()['enabled'] && ! Config::conflicts() && ! wp_next_scheduled( CLEAN_HOOK ) ) {
			wp_schedule_event( time() + Config::get()['ttl'], 'hourly', CLEAN_HOOK ); }
	}
);
