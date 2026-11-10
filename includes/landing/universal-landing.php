<?php
/** Page SEO, technical SEO, structured data and analytics - independent of the active theme. */
namespace BazaHelper\Landing;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
if ( class_exists( __NAMESPACE__ . '\\Settings', false ) ) {
	return; }
const VERSION = '1.0.0';
const OPTION  = 'baza_helper_landing_settings';
define( __NAMESPACE__ . '\\DIR', __DIR__ . '/' );
define( __NAMESPACE__ . '\\URL', BAZA_HELPER_URL . 'includes/landing/' );
foreach ( array( 'helpers', 'settings', 'schema', 'seo', 'technical-seo', 'analytics', 'admin', 'page-seo', 'term-seo' ) as $module ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable in an included template.
	require_once DIR . 'includes/' . $module . '.php'; }
Settings::boot();
Admin::boot();
// Each part is a tool of its own on the dashboard: off means it prints and changes nothing.
if ( \BazaHelper\Modules::enabled( 'seo-technical' ) ) {
	SEO::boot();
	PageSEO::boot();
	TermSEO::boot();
	TechnicalSEO::boot();
}
if ( \BazaHelper\Modules::enabled( 'analytics' ) ) {
	Analytics::boot();
}

// Widgets in the active theme announce the FAQ they print, so it can join the page's structured data.
add_action(
	baza_helper_theme_contract( 'hook', 'faq_rendered' ),
	static function ( $rows ): void {
		Schema::record_faq( (array) $rows );
	}
);
