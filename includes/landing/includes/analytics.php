<?php
namespace BazaHelper\Landing;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class Analytics {
	public static function boot(): void {
		add_action(
			'template_redirect',
			static function (): void {
				$a = settings()['analytics'];
				if ( $a['enabled'] && $a['debug'] && current_user_can( 'manage_options' ) ) {
					if ( ! defined( 'DONOTCACHEPAGE' ) ) {
						define( 'DONOTCACHEPAGE', true ); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Namespaced constant.
					nocache_headers();
				}
			}
		);
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
		add_action( 'wp_body_open', array( self::class, 'noscript' ), 5 );
	}
	public static function enqueue(): void {
		$a = settings()['analytics'];
		if ( empty( $a['enabled'] ) ) {
			return; }
		\BazaHelper\Assets::front( 'landing-tracking' );
		$a['debug'] = $a['debug'] && current_user_can( 'manage_options' );
		wp_add_inline_script( 'baza-helper-landing-tracking', 'window.ulpTrackingConfig=' . json( $a ) . ';', 'before' );
	}
	public static function noscript(): void {
		$a = settings()['analytics'];
		// A noscript iframe cannot receive JS consent updates. Never bypass required consent.
		if ( $a['enabled'] && $a['gtm_enabled'] && $a['gtm_id'] && ! $a['consent_required'] ) {
			echo '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . esc_attr( $a['gtm_id'] ) . '" height="0" width="0" style="display:none;visibility:hidden" title="Google Tag Manager"></iframe></noscript>';
		}
	}
}
