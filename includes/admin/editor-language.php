<?php
/**
 * The language being edited, shown in the block editor's top bar.
 *
 * On a multilingual site it is easy to forget which language a page is in while typing. A round flag sits at
 * the start of the editor's top-right controls and says it at a glance (its tooltip names the language). It
 * follows the page's language live and needs no setting. Polylang and WPML are read; with neither there is
 * nothing to show and nothing is loaded.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class EditorLanguage {

	public static function boot(): void {
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue' ) );
	}

	/**
	 * Every active language: slug, name, flag address.
	 *
	 * @return array<string,array{slug:string,name:string,flag:string}>
	 */
	private static function languages(): array {
		$out = array();
		if ( function_exists( 'PLL' ) && is_object( PLL() ) && isset( PLL()->model ) ) {
			foreach ( (array) PLL()->model->get_languages_list() as $lang ) {
				$out[ (string) $lang->slug ] = array(
					'slug' => (string) $lang->slug,
					'name' => (string) $lang->name,
					'flag' => (string) ( $lang->flag_url ?? '' ),
				);
			}
		} elseif ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			foreach ( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) as $code => $lang ) {
				$out[ (string) $code ] = array(
					'slug' => (string) $code,
					'name' => (string) ( $lang['native_name'] ?? $lang['translated_name'] ?? $code ),
					'flag' => (string) ( $lang['country_flag_url'] ?? '' ),
				);
			}
		}
		return $out;
	}

	/** The language of the page being edited (a new page: the one it is being made in). */
	private static function current( int $post_id ): string {
		if ( function_exists( 'pll_get_post_language' ) ) {
			$slug = $post_id ? (string) pll_get_post_language( $post_id, 'slug' ) : '';
			if ( '' === $slug && function_exists( 'pll_current_language' ) ) {
				$slug = (string) pll_current_language( 'slug' );
			}
			return $slug;
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filters.
			$details = $post_id ? apply_filters( 'wpml_post_language_details', null, $post_id ) : null;
			$slug    = is_array( $details ) ? (string) ( $details['language_code'] ?? '' ) : '';
			return '' !== $slug ? $slug : (string) apply_filters( 'wpml_current_language', null );
			// phpcs:enable
		}
		return '';
	}

	public static function enqueue(): void {
		$languages = self::languages();
		if ( count( $languages ) < 2 ) {
			return;
		}
		$post_id = (int) get_the_ID();
		\BazaHelper\Assets::editor( 'editor-language' );
		wp_localize_script(
			'baza-helper-editor-language',
			'bazaHelperEditorLanguage',
			array(
				'languages' => $languages,
				'current'   => self::current( $post_id ),
				/* translators: %s: language name. */
				'label'     => __( 'You are editing in %s', 'baza-helper' ),
			)
		);
	}
}

add_action( 'plugins_loaded', array( EditorLanguage::class, 'boot' ), 5 );
