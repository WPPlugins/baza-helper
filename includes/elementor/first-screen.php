<?php
/**
 * Elementor, first screen: the first block of a page is shown at once, without waiting for Elementor's scripts.
 *
 * Elementor hides every element that has an entrance animation (`.elementor-invisible`) until its script has run, so the main heading can
 * be painted seconds late. That is what PageSpeed reports as a long "element render delay" of the LCP. With the switch on, the elements of the
 * first block of the page content are visible from the first paint and their entrance animation is skipped. Later blocks keep theirs.
 *
 * @package BazaHelper
 */

namespace BazaHelper\ElementorKit;

defined( 'ABSPATH' ) || exit;

final class FirstScreen {

	public static function boot(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'style' ), 5 );
	}

	/** The rule: only the first block of the page's own content (the header and footer are other documents), never in the editor. */
	public static function css(): string {
		$first = "[data-elementor-type='wp-page']>.elementor-element:first-child";
		return $first . ' :is(.elementor-invisible,.animated){visibility:visible!important;opacity:1!important;animation:none!important;transform:none!important}';
	}

	public static function style(): void {
		if ( is_admin() || ! Settings::flag( 'first_screen' ) ) {
			return;
		}
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			return;
		}
		wp_register_style( 'baza-helper-elementor-first-screen', false, array(), BAZA_HELPER_VERSION );
		wp_enqueue_style( 'baza-helper-elementor-first-screen' );
		wp_add_inline_style( 'baza-helper-elementor-first-screen', self::css() );
	}
}
