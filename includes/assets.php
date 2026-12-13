<?php
/**
 * The one door for the plugin's styles and scripts. Nothing else calls wp_enqueue_style() / wp_enqueue_script() for a file of the plugin.
 *
 * Styles (built from assets/scss by gulp): `admin` (every plugin page and the plugin's parts of WordPress screens: tokens, components, pages),
 * `front` (the picture wrapper and the cookie banner, on every page), `widgets` (menu, call to action, HTML sitemap, toast, on the pages that print one),
 * `editor` (the block editor sidebar).
 * Scripts: `admin-core` (one bundle: notice, tooltip, confirm dialog, accordion, shell, media picker) and one file per tab or screen, listed in
 * modules() below; a module file that a build does not have (the Pro tools in the free build) is skipped. Front scripts are listed in front_scripts().
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Assets {

	public const ADMIN   = 'baza-helper-admin';
	public const FRONT   = 'baza-helper-front';
	public const WIDGETS = 'baza-helper-widgets';
	public const EDITOR  = 'baza-helper-editor';

	/** @var bool */
	private static $registered = false;

	/** @var array<string,bool> Handles that already carry the icon set. */
	private static $icons = array();

	/**
	 * Admin modules: key => file, dependencies (keys of this list, or handles of WordPress). The handle is `baza-helper-<key>`.
	 *
	 * @return array<string,array{0:string,1:array<int,string>}>
	 */
	private static function modules(): array {
		$tool = array( 'site-tools' );
		return array(
			'coloris'                => array( 'assets/vendor/coloris/coloris.min.js', array() ),
			'settings'               => array( 'assets/js/admin/theme-settings.js', array( 'core', 'coloris', 'wp-color-picker', 'media-field' ) ),
			'menu'                   => array( 'assets/js/admin/theme-menu.js', array( 'settings' ) ),
			'site-tools'             => array( 'assets/js/admin/site-tools.js', array( 'settings' ) ),
			'dashboard'              => array( 'assets/js/admin/dashboard.js', $tool ),
			'db-cleanup'             => array( 'assets/js/admin/db-cleanup.js', $tool ),
			'storage'                => array( 'assets/js/admin/storage.js', $tool ),
			'antivirus'              => array( 'assets/js/admin/antivirus.js', $tool ),
			'unused-images'          => array( 'assets/js/admin/unused-images.js', $tool ),
			'backup'                 => array( 'assets/js/admin/backup.js', $tool ),
			'diagnostics'            => array( 'assets/js/admin/diagnostics.js', $tool ),
			'git-update'             => array( 'assets/js/admin/git-update.js', $tool ),
			'translate'              => array( 'assets/js/admin/translate.js', $tool ),
			'redirects'              => array( 'assets/js/admin/redirects.js', $tool ),
			'security'               => array( 'assets/js/admin/security.js', $tool ),
			'unload'                 => array( 'assets/js/admin/unload-tab.js', $tool ),
			'google-fonts'           => array( 'assets/js/admin/google-fonts.js', $tool ),
			'cta-admin'              => array( 'assets/js/admin/cta.js', $tool ),
			'shortcodes'             => array( 'assets/js/admin/shortcodes.js', $tool ),
			'settings-porter'        => array( 'assets/js/admin/settings-porter.js', $tool ),
			'elementor-templates'    => array( 'assets/js/admin/elementor-templates.js', $tool ),
			'breadcrumbs'            => array( 'assets/js/admin/breadcrumbs.js', $tool ),
			'html-sitemap'           => array( 'assets/js/admin/html-sitemap.js', $tool ),
			'llms'                   => array( 'assets/js/admin/llms.js', $tool ),
			'media-sync'             => array( 'assets/js/admin/media-sync.js', $tool ),
			'confirm'                => array( 'assets/js/admin/baza-helper-confirm.js', array( 'jquery' ) ),
			'duplicate'              => array( 'assets/js/admin/duplicate.js', array( 'toast' ) ),
			'translation-links'      => array( 'assets/js/admin/translation-links.js', array() ),
			'translation-links-editor' => array( 'assets/js/translation-links-editor.js', array( 'translation-links', 'wp-plugins', 'wp-element', 'wp-data', 'wp-editor', 'wp-edit-post' ) ),
			'cf7'                    => array( 'assets/js/admin/cf7.js', $tool ),
			'family'                 => array( 'assets/js/admin/family.js', array( 'toast' ) ),
			'media-field'            => array( 'assets/js/admin/media-field.js', array( 'toast' ) ),
			'duplicate-editor'       => array( 'assets/js/duplicate-editor.js', array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-element', 'wp-components' ) ),
			'order-settings'         => array( 'assets/js/admin/order-settings.js', $tool ),
			'cyr-to-lat'             => array( 'assets/js/admin/cyr-to-lat.js', $tool ),
			'external-links'         => array( 'assets/js/admin/external-links.js', $tool ),
			'seo-import'             => array( 'assets/js/admin/seo-import.js', $tool ),
			'search-replace'         => array( 'assets/js/admin/search-replace.js', $tool ),
			'license'                => array( 'assets/js/admin/license.js', $tool ),
			'messengers'             => array( 'assets/js/admin/messengers.js', $tool ),
			'smtp'                   => array( 'assets/js/admin/smtp.js', $tool ),
			'child-theme'            => array( 'assets/js/admin/child-theme.js', $tool ),
			'environment'            => array( 'assets/js/admin/environment.js', $tool ),
			'media-lock'             => array( 'assets/js/admin/media-lock.js', array( 'jquery' ) ),
			'image-formats-admin'    => array( 'assets/js/admin/image-formats.js', array( 'settings' ) ),
			'optimization-admin'     => array( 'assets/js/admin/optimization.js', array( 'settings' ) ),
			'browser-cache-admin'    => array( 'assets/js/admin/browser-cache.js', array( 'optimization-admin' ) ),
			'advisor-admin'          => array( 'assets/js/admin/advisor.js', array( 'optimization-admin' ) ),
			'performance-admin'      => array( 'assets/js/admin/performance.js', array( 'optimization-admin' ) ),
			'rucss-admin'            => array( 'assets/js/admin/rucss.js', array( 'optimization-admin' ) ),
			'critical-collector'     => array( 'tools/critical-css/collector.js', array() ),
			'critical-assemble'      => array( 'tools/critical-css/assemble.js', array() ),
			'critical-css'           => array( 'assets/js/admin/critical-css.js', array( 'critical-collector', 'critical-assemble' ) ),
			'content-review'         => array( 'assets/js/admin/content-review.js', array( 'jquery', 'core', 'media-editor', 'media-field' ) ),
			'internal-links'         => array( 'assets/js/admin/internal-links.js', array( 'jquery', 'core' ) ),
			'search-insights'        => array( 'assets/js/admin/search-insights.js', array( 'jquery', 'core', 'apexcharts' ) ),
			'tooltip'                => array( 'assets/js/admin/tooltip.js', array() ),
			'cookie-banner'          => array( 'assets/js/admin/cookie-banner.js', array() ),
			'entries'                => array( 'assets/js/admin/entries.js', array( 'jquery', 'core' ) ),
			'apexcharts'             => array( 'assets/vendor/apexcharts/apexcharts.min.js', array() ),
			'journey-goals'          => array( 'assets/js/admin/journey-goals.js', array( 'jquery', 'jquery-ui-sortable', 'core', 'apexcharts' ) ),
			'entries-journey'        => array( 'assets/js/admin/entries-journey.js', array( 'apexcharts' ) ),
			'cr-connector'           => array( 'assets/js/admin/cr-connector.js', array( 'core' ) ),
			'journey-mouse'          => array( 'assets/js/admin/journey-mouse.js', array( 'core' ) ),
			'order'                  => array( 'assets/js/admin/order.js', array( 'jquery', 'jquery-ui-sortable' ) ),
			'list-columns'           => array( 'assets/js/admin/list-columns.js', array( 'jquery', 'jquery-ui-sortable', 'toast' ) ),
			'list-columns-settings'  => array( 'assets/js/admin/list-columns-settings.js', array( 'jquery', 'jquery-ui-sortable', 'site-tools' ) ),
			'media-usage'            => array( 'assets/js/admin/media-usage.js', array( 'jquery' ) ),
			'media-replace'          => array( 'assets/js/admin/media-replace.js', array( 'jquery' ) ),
			'media-compress'         => array( 'assets/js/admin/media-compress.js', array( 'jquery' ) ),
			'link-checker'           => array( 'assets/js/admin/link-checker.js', array( 'jquery', 'core' ) ),
			'landing-admin'          => array( 'includes/landing/assets/admin.js', array() ),
			'landing-page-seo'       => array( 'includes/landing/assets/page-seo.js', array( 'landing-admin' ) ),
			'editor-language'        => array( 'assets/js/editor-language.js', array( 'wp-data', 'wp-i18n' ) ),
			'editor-sidebar-width'   => array( 'assets/js/editor-sidebar-width.js', array() ),
			'editor-helper'          => array( 'assets/js/editor-helper.js', array( 'wp-plugins', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n', 'wp-block-editor' ) ),
		);
	}

	/**
	 * Scripts of the front end: key => file, dependencies. They load deferred, only where a feature prints something that needs one.
	 *
	 * @return array<string,array{0:string,1:array<int,string>}>
	 */
	private static function front_scripts(): array {
		return array(
			'landing-tracking' => array( 'includes/landing/assets/tracking.js', array() ),
			'cookie-consent'   => array( 'assets/js/cookie-consent.js', array( 'landing-tracking' ) ),
			'cta'              => array( 'assets/js/cta.js', array() ),
			'front-replace'    => array( 'assets/js/front-replace.js', array() ),
			'journey'          => array( 'assets/js/journey.js', array() ),
			'bar-live'         => array( 'assets/js/admin-bar-live.js', array() ),
			'menu'             => array( 'assets/js/menu.js', array() ),
			'image-formats'    => array( 'assets/js/image-formats.js', array() ),
			'rucss-collect'    => array( 'assets/js/rucss-collect.js', array() ),
			'bar-fit'          => array( 'assets/js/admin-bar-fit.js', array() ),
			'lazy-video'       => array( 'assets/js/lazy-video.js', array() ),
			'facade'           => array( 'assets/js/facade.js', array() ),
			'performance'      => array( 'assets/js/optimization.js', array() ),
			'a11y'             => array( 'assets/js/a11y.js', array() ),
			'toast'            => array( 'assets/js/toast.js', array() ),
			'menu-block'       => array( 'assets/js/block-menu.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ) ),
			'breadcrumbs-block' => array( 'assets/js/block-breadcrumbs.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ) ),
		);
	}

	/** The handle of a module or front script. */
	public static function handle( string $key ): string {
		return 'core' === $key ? self::ADMIN : 'baza-helper-' . $key;
	}

	/** A file of the plugin, preferring its `.min` copy when it exists and SCRIPT_DEBUG is off. @return array{0:string,1:string,2:string}|null url, path, version */
	private static function file( string $relative ): ?array {
		$candidates = array( $relative );
		if ( ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) && ! preg_match( '/\.min\.(js|css)$/', $relative ) ) {
			array_unshift( $candidates, preg_replace( '/\.(js|css)$/', '.min.$1', $relative ) );
		}
		foreach ( $candidates as $candidate ) {
			$path = BAZA_HELPER_DIR . $candidate;
			if ( is_file( $path ) ) {
				$source = BAZA_HELPER_DIR . $relative;
				return array( BAZA_HELPER_URL . $candidate, $path, BAZA_HELPER_VERSION . '.' . (string) filemtime( is_file( $source ) ? $source : $path ) ); // The file's own date too: an update that keeps the version number (a copy over the old files, a hotfix) must not be served from the browser's cache.
			}
		}
		return null;
	}

	/** @param array<int,string> $deps @return array<int,string> */
	private static function handles( array $deps ): array {
		$out = array();
		foreach ( $deps as $dep ) {
			$out[] = ( 'core' === $dep || isset( self::modules()[ $dep ] ) || isset( self::front_scripts()[ $dep ] ) ) ? self::handle( $dep ) : $dep;
		}
		return $out;
	}

	/** Registers every style and script once (cheap: no file is read until it is used). */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;

		foreach ( array( self::ADMIN => 'admin', self::FRONT => 'front', self::WIDGETS => 'widgets', self::EDITOR => 'editor' ) as $handle => $name ) {
			$file = self::file( 'assets/css/' . $name . '.css' );
			if ( $file ) {
				wp_register_style( $handle, $file[0], self::EDITOR === $handle ? array( 'wp-components' ) : array(), $file[2] );
			}
		}
		$coloris = self::file( 'assets/vendor/coloris/coloris.css' );
		if ( $coloris ) {
			wp_register_style( 'baza-helper-coloris', $coloris[0], array(), $coloris[2] );
		}

		$core = self::file( 'assets/js/admin-core.js' );
		if ( $core ) {
			wp_register_script( self::ADMIN, $core[0], array( 'jquery' ), $core[2], true );
		}
		foreach ( self::modules() as $key => $module ) {
			$file = self::file( $module[0] );
			if ( $file ) {
				wp_register_script( self::handle( $key ), $file[0], self::handles( $module[1] ), 'apexcharts' === $key ? '3.54.1' : $file[2], true );
			}
		}
		// The words of the picture picker go with its script wherever it is loaded (also as a dependency of another script).
		if ( function_exists( 'baza_helper_media_field_i18n' ) && wp_script_is( self::handle( 'media-field' ), 'registered' ) ) {
			wp_localize_script( self::handle( 'media-field' ), 'bazaHelperMedia', array( 'i18n' => baza_helper_media_field_i18n() ) );
		}
		foreach ( self::front_scripts() as $key => $module ) {
			$file = self::file( $module[0] );
			if ( $file ) {
				// The toast is shown by an inline script right after it, so it cannot be deferred.
				wp_register_script( self::handle( $key ), $file[0], self::handles( $module[1] ), $file[2], 'toast' === $key ? true : array( 'in_footer' => true, 'strategy' => 'defer' ) );
			}
		}
	}

	/**
	 * The stylesheet and the core script of the plugin's pages, with the icon set the scripts draw from. Safe to call again.
	 *
	 * @param string[] $with Extras: `coloris` (colour picker with its skin), `media` (the WordPress media library).
	 */
	public static function admin( array $with = array() ): void {
		self::register();
		wp_enqueue_style( self::ADMIN );
		if ( ! wp_script_is( self::ADMIN, 'registered' ) ) {
			return;
		}
		wp_enqueue_script( self::ADMIN );
		self::icons( self::ADMIN );
		if ( ! isset( self::$icons['loading-text'] ) ) {
			self::$icons['loading-text'] = true;
			// The word a loading list says (BazaHelperLoading in toast.js), translated once for every screen.
			wp_add_inline_script( self::ADMIN, 'window.bazaHelperI18n=Object.assign(window.bazaHelperI18n||{},' . wp_json_encode( array( 'confirmTitle' => __( 'Are you sure?', 'baza-helper' ), 'alertTitle' => __( 'Attention', 'baza-helper' ), 'yes' => __( 'Yes', 'baza-helper' ), 'no' => __( 'No', 'baza-helper' ), 'ok' => __( 'OK', 'baza-helper' ), 'close' => __( 'Close', 'baza-helper' ), 'clear' => __( 'Clear', 'baza-helper' ) ) ) . ');window.BazaHelperLoadingText=' . wp_json_encode( __( 'Loading…', 'baza-helper' ) ) . ';window.BazaHelperLightboxText=' . wp_json_encode( array( 'close' => __( 'Close', 'baza-helper' ) ) ) . ';', 'before' );
		}
		if ( in_array( 'coloris', $with, true ) ) {
			wp_enqueue_style( 'baza-helper-coloris' );
			wp_enqueue_style( 'wp-color-picker' );
		}
		if ( in_array( 'media', $with, true ) ) {
			wp_enqueue_media();
		}
	}

	/** The icon set the scripts draw from (`window.BazaHelperIcons`), printed once before the given script. */
	private static function icons( string $handle ): void {
		if ( isset( self::$icons[ $handle ] ) ) {
			return;
		}
		self::$icons[ $handle ] = true;
		$icons = array();
		foreach ( array_keys( baza_helper_ui_icon_set() ) as $name ) {
			$icons[ $name ] = baza_helper_ui_icon( $name );
		}
		$icons['chevron'] = $icons['chevron-down'];
		wp_add_inline_script( $handle, 'window.BazaHelperIcons=window.BazaHelperIcons||Object.freeze(' . wp_json_encode( $icons, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ');', 'before' );
	}

	/** Only the stylesheet: the plugin's own parts of a WordPress screen (the media library, a list table, a metabox) that need no script of the core. */
	public static function style(): void {
		self::register();
		wp_enqueue_style( self::ADMIN );
	}

	/**
	 * The plugin's own question dialog on a screen of WordPress (a list of posts or terms), for the links marked `data-baza-confirm` there
	 * (the core bundle has it on the plugin's pages). Without it the browser's native question would open. Safe to call again.
	 */
	public static function confirm(): void {
		self::register();
		$handle = self::handle( 'confirm' );
		if ( wp_script_is( self::ADMIN, 'enqueued' ) || ! wp_script_is( $handle, 'registered' ) ) {
			return;
		}
		self::style();
		self::icons( $handle );
		// The dialog's rules are written for the plugin's own pages; this class lets a list of WordPress use them too.
		add_filter(
			'admin_body_class',
			static function ( string $classes ): string {
				return $classes . ' baza-helper-confirm-lite';
			}
		);
		wp_add_inline_script( $handle, 'window.bazaHelperI18n=Object.assign(window.bazaHelperI18n||{},' . wp_json_encode( array( 'confirmTitle' => __( 'Are you sure?', 'baza-helper' ), 'alertTitle' => __( 'Attention', 'baza-helper' ), 'yes' => __( 'Yes', 'baza-helper' ), 'no' => __( 'No', 'baza-helper' ), 'ok' => __( 'OK', 'baza-helper' ), 'close' => __( 'Close', 'baza-helper' ) ) ) . ');', 'before' );
		wp_enqueue_script( $handle );
	}

	/**
	 * One admin module (a tab or a screen script) with everything it needs. False when this build does not have it.
	 *
	 * @param string $key Key from modules().
	 */
	public static function script( string $key, bool $core = true ): bool {
		self::register();
		$handle = self::handle( $key );
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			return false;
		}
		if ( $core ) {
			self::admin( in_array( $key, array( 'settings', 'menu' ), true ) ? array( 'coloris', 'media' ) : array() );
		} else {
			self::style();
			self::icons( $handle );
		}
		wp_enqueue_script( $handle );
		return true;
	}

	/** Data for a module's script (`window.<name>`), printed before it. */
	public static function data( string $key, string $name, array $data ): void {
		self::register();
		if ( wp_script_is( self::handle( $key ), 'registered' ) ) {
			wp_localize_script( self::handle( $key ), $name, $data );
		}
	}

	/** The block editor sidebar: its stylesheet, and optionally one of its scripts (`editor-language`, `editor-helper`). */
	public static function editor( string $key = '' ): bool {
		self::register();
		wp_enqueue_style( self::EDITOR );
		return '' === $key || self::script( $key, false );
	}

	/** Front end: `front` is already on every page; `widgets` is the menu, call to action, sitemap and toast stylesheet; a key is a script of front_scripts(). */
	public static function front( string $part = 'widgets' ): void {
		self::register();
		if ( 'front' === $part || 'widgets' === $part ) {
			wp_enqueue_style( 'front' === $part ? self::FRONT : self::WIDGETS );
			return;
		}
		if ( wp_script_is( self::handle( $part ), 'registered' ) ) {
			wp_enqueue_script( self::handle( $part ) );
		}
	}

	/** The handle that carries the toast script on this request: the core bundle in the admin, the small toast file on the front end. */
	public static function toast(): string {
		if ( is_admin() ) {
			self::admin();
			return self::ADMIN;
		}
		self::front( 'widgets' );
		self::front( 'toast' );
		self::icons( self::handle( 'toast' ) );
		return self::handle( 'toast' );
	}
}
