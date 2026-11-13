<?php
/**
 * Site helpers: small tools that appear on the site itself for the signed-in administrator (a button on a picture that replaces its file ...).
 * Each one has a checkbox on the Helpers tab; the whole group has its switch on the dashboard. A helper that is off prints nothing.
 *
 * Add a helper: one row in `Helpers::all()` (id, title, text, a callable that says whether its code is here) and, where the helper prints, a check
 * of `Helpers::enabled( '<id>' )`. Helpers are on by default unless a row says `default` => 0.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Helpers {

	public const OPTION = 'baza_helper_helpers';

	/**
	 * The helpers there are.
	 *
	 * @return array<string,array{title:string,text:string,available:bool,default?:int}>
	 */
	public static function all(): array {
		$replace_text = __( 'A pencil in the corner of a picture of the media library while the pointer is over it. It picks a new file, replaces the picture at once, makes the WebP copies and updates the page without a reload.', 'baza-helper' );
		$list = array(
			'replace-image' => array(
				'title'     => __( 'Replace image button', 'baza-helper' ),
				'text'      => $replace_text,
				'available' => class_exists( '\\BazaHelper\\FrontReplace' ),
			),
			'list-filters'  => array(
				'title'     => __( 'Filters above the post lists', 'baza-helper' ),
				'text'      => __( 'A drop-down for every taxonomy (categories, tags, your own) above the list of posts, pages and other content, in the plain WordPress style. It needs no settings: the taxonomies are found on their own, and the one WordPress already shows is not repeated. A taxonomy with more than 300 terms is left out.', 'baza-helper' ),
				'available' => class_exists( '\\BazaHelper\\ListFilters' ),
				'default'   => 0,
			),
			'hide-mobile-bar' => array(
				'title'     => __( 'Hide the admin bar on phones', 'baza-helper' ),
				'text'      => __( 'On the site, on a phone-sized screen (up to 782 px wide, also when a desktop window is narrowed to test it) the WordPress toolbar is not shown and the page keeps no gap for it. Wider screens and the admin are not changed. For testing the site as a visitor sees it.', 'baza-helper' ),
				'available' => class_exists( '\\BazaHelper\\HideMobileBar' ),
				'default'   => 0,
			),
			'sidebar-width' => array(
				'title'     => __( 'Adjustable editor sidebar', 'baza-helper' ),
				'text'      => __( 'In the block editor the settings sidebar (Page and Block) gets a handle on its left edge, and the panel on the left (List View, Outline, the block inserter) one on its right edge: drag a handle to make the panel wider or narrower, double click to put the usual width back. Each width is saved for each user, so it is the same in every browser.', 'baza-helper' ),
				'available' => class_exists( '\\BazaHelper\\SidebarWidth' ),
				'default'   => 0,
			),
			'term-editor'   => array(
				'title'     => __( 'Visual editor for term descriptions', 'baza-helper' ),
				'text'      => __( 'The description of a category, a tag or any other term is written in the visual editor of posts (with the media button) instead of a plain text box. It is saved as the usual description, so themes show it as before.', 'baza-helper' ),
				'available' => class_exists( '\\BazaHelper\\TermEditor' ),
				'default'   => 0,
			),
		);

		if ( class_exists( '\\BazaHelper\\Tidy' ) ) {
			$list += Tidy::rows();
		}
		if ( class_exists( '\\BazaHelper\\ProtectHelpers' ) ) {
			$list += ProtectHelpers::rows();
		}
		if ( class_exists( '\\BazaHelper\\DraftNotice' ) ) {
			$list += DraftNotice::rows();
		}
		if ( class_exists( '\\BazaHelper\\WooHelpers' ) && class_exists( 'WooCommerce' ) ) {
			$list += WooHelpers::rows();
		}

		/**
		 * More helpers: id => array( title, text, available ).
		 *
		 * @param array<string,array{title:string,text:string,available:bool,default?:int}> $list The helpers.
		 */
		return (array) apply_filters( 'baza_helper_helpers', $list );
	}

	/** @return array<string,int> id => 1 or 0, every helper there is (a helper never saved is on). */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array();

		foreach ( array_keys( self::all() ) as $id ) {
			$out[ $id ] = array_key_exists( $id, $saved ) ? ( empty( $saved[ $id ] ) ? 0 : 1 ) : (int) ( self::all()[ $id ]['default'] ?? 1 );
		}

		return $out;
	}

	/** Whether a helper is on: the tool is on, the helper has its box ticked, and its code is here. */
	public static function enabled( string $id ): bool {
		// Before the theme is set up the texts of the helpers cannot be built (loading the translations that early is a mistake and takes the wrong
		// language): a helper is on if its box was ticked and saved, and a helper that was never saved waits for the first answer after that.
		if ( ! did_action( 'after_setup_theme' ) ) {
			$saved = get_option( self::OPTION, array() );
			return is_array( $saved ) && ! empty( $saved[ $id ] ) && Modules::enabled( 'helpers' );
		}

		$all = self::all();

		return isset( $all[ $id ] ) && ! empty( $all[ $id ]['available'] ) && Modules::enabled( 'helpers' ) && ! empty( self::settings()[ $id ] );
	}

	/**
	 * @param mixed $input Posted checkboxes (id => 1).
	 * @return array<string,int>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = array();

		foreach ( array_keys( self::all() ) as $id ) {
			$out[ $id ] = empty( $input[ $id ] ) ? 0 : 1;
		}
		// Not a helper: the post types the draft warning looks at.
		$out['draft_types'] = array_values( array_filter( array_map( 'sanitize_key', isset( $input['draft_types'] ) && is_array( $input['draft_types'] ) ? $input['draft_types'] : array() ), 'post_type_exists' ) );

		return $out;
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_helpers_save', array( self::class, 'ajax_save' ) );
	}

	public static function ajax_save(): void {
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}

		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_helpers' ) ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Cleaned by self::sanitize(); the nonce is checked above.
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}
}

Helpers::boot();
