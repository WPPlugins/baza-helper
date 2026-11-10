<?php
namespace BazaHelper\ImageFormats;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
foreach ( array( 'config', 'results', 'generator', 'rewriter', 'styles', 'manager', 'admin' ) as $part ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable in an included template.
	require_once __DIR__ . '/' . $part . '.php'; }
Manager::boot();
Admin::boot();
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/cli.php';
}
// Pages saved by an older build of the rewriter are cleared once: a cached page without today's slideshow style would show the original files.
add_action(
	'init',
	static function (): void {
		if ( (int) get_option( 'baza_helper_rewriter_version', 0 ) === Rewriter::VERSION ) {
			return; }
		update_option( 'baza_helper_rewriter_version', Rewriter::VERSION, true );
		if ( Config::get()['enabled'] ) {
			Manager::purge_page_caches(); }
	},
	20
);
add_action( 'baza_helper_image_css', array( Styles::class, 'generate' ) );
// The stylesheet copies are tidied once a day, also on a site where no new copy is made (see Styles::prune()).
add_action( 'baza_helper_image_css_prune', static function (): void { Styles::prune( true ); } );
add_action(
	'init',
	static function (): void {
		if ( ! wp_next_scheduled( 'baza_helper_image_css_prune' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'baza_helper_image_css_prune' ); }
	},
	30
);
add_filter( 'style_loader_src', array( Styles::class, 'source' ), 50 );
add_action(
	'template_redirect',
	static function (): void {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_trackback() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! Config::get()['enabled'] ) {
			return; }
		if ( is_singular() && ! is_post_publicly_viewable( get_queried_object() ) ) {
			return; }
		$rewriter = new Rewriter();
		\BazaHelper\Output::rewrite(
			static function ( string $html ) use ( $rewriter ): string {
				return strpos( $html, '<' ) !== false ? baza_helper_guard_html( array( $rewriter, 'html' ), $html ) : $html;
			},
			\BazaHelper\Output::PICTURES
		);
	},
	99
);
add_action(
	'wp_enqueue_scripts',
	static function (): void {
		$settings = Config::get();
		if ( ! $settings['enabled'] || ! $settings['dynamic_content'] ) {
			return; }
		\BazaHelper\Assets::front( 'image-formats' );
		wp_add_inline_script(
			'baza-helper-image-formats',
			'window.bazaHelperImageDelivery=' . wp_json_encode(
				array(
					'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
					'backgrounds' => $settings['rewrite_css'],
					'images'      => $settings['rewrite_html'],
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}
);
function public_lookup(): void {
	$urls = isset( $_POST['urls'] ) && is_array( $_POST['urls'] ) ? array_slice( \BazaHelper\Request::post_array( 'urls' ), 0, 50 ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller, or read-only navigation state.
	$urls = array_values(
		array_filter(
			array_map(
				static function ( $url ): string {
					return is_string( $url ) && strlen( $url ) <= 4096 ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';
				},
				$urls
			)
		)
	);
	if ( ! Config::get()['enabled'] ) {
		wp_send_json_success( array( 'images' => array() ) ); }
	$records = ( new Results() )->many( $urls );
	// Pictures that scripts insert (the booking calendar builds its own) and that were never converted join the queue.
	Manager::queue_seen( array_values( array_filter( $urls, static fn( $u ) => ! isset( $records[ Paths::key( $u ) ] ) ) ) );
	$out = array();
	foreach ( $urls as $url ) {
		$record = $records[ Paths::key( $url ) ] ?? array();
		if ( ! $record ) {
			continue; }
		$formats = array();
		foreach ( $record['formats'] as $name => $data ) {
			$formats[ $name ] = $data['url']; }
		$out[ $url ] = $formats;
	}
	wp_send_json_success( array( 'images' => $out ) );
}
add_action( 'wp_ajax_baza_helper_image_lookup', __NAMESPACE__ . '\\public_lookup' );
add_action( 'wp_ajax_nopriv_baza_helper_image_lookup', __NAMESPACE__ . '\\public_lookup' );
