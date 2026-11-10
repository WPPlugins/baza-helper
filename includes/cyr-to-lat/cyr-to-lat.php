<?php
/**
 * Cyrillic to Latin: new addresses (post, page and term slugs) and uploaded file names written in Russian, Ukrainian, Belarusian, Bulgarian, Serbian
 * or Kazakh letters are turned into Latin ones ("Про нас" -> "pro-nas"), so links stay short and readable everywhere they are pasted.
 *
 * On by default, off with the tool's own switch (dashboard); the tab turns slugs and file names off one by one and tries a text. Only what is saved
 * from now on changes: existing addresses are never rewritten (that would break links). Ukrainian rules apply on a Ukrainian site (г = h), the others
 * otherwise (г = g); the filter `baza_helper_cyr2lat_table` can change the table.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class CyrToLat {

	public const OPTION = 'baza_helper_cyr2lat';

	/** @return array{slugs:int,files:int} */
	public static function defaults(): array {
		return array(
			'slugs' => 1,
			'files' => 1,
		);
	}

	/** @return array{slugs:int,files:int} */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::defaults() ) : array() );
	}

	/**
	 * @param mixed $input Posted settings.
	 * @return array{slugs:int,files:int}
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		return array(
			'slugs' => empty( $input['slugs'] ) ? 0 : 1,
			'files' => empty( $input['files'] ) ? 0 : 1,
		);
	}

	/** The letters and how they are written, for a language ('uk' gets its own). @return array<string,string> */
	public static function table( string $lang = '' ): array {
		$table = array(
			'А' => 'A', 'Б' => 'B', 'В' => 'V', 'Г' => 'G', 'Д' => 'D', 'Е' => 'E', 'Ё' => 'Yo', 'Ж' => 'Zh', 'З' => 'Z', 'И' => 'I', 'Й' => 'Y',
			'К' => 'K', 'Л' => 'L', 'М' => 'M', 'Н' => 'N', 'О' => 'O', 'П' => 'P', 'Р' => 'R', 'С' => 'S', 'Т' => 'T', 'У' => 'U', 'Ф' => 'F',
			'Х' => 'Kh', 'Ц' => 'Ts', 'Ч' => 'Ch', 'Ш' => 'Sh', 'Щ' => 'Shch', 'Ъ' => '', 'Ы' => 'Y', 'Ь' => '', 'Э' => 'E', 'Ю' => 'Yu', 'Я' => 'Ya',
			'Ґ' => 'G', 'Є' => 'Ye', 'І' => 'I', 'Ї' => 'Yi', 'Ў' => 'U', 'Ђ' => 'Dj', 'Ј' => 'J', 'Љ' => 'Lj', 'Њ' => 'Nj', 'Ћ' => 'C', 'Џ' => 'Dz',
			'Қ' => 'Q', 'Ғ' => 'Gh', 'Ң' => 'Ng', 'Ө' => 'O', 'Ү' => 'U', 'Ұ' => 'U', 'Һ' => 'H', 'Ә' => 'A', 'Ӊ' => 'N',
		);
		if ( 'uk' === $lang ) {
			$table['Г'] = 'H';
			$table['И'] = 'Y';
			$table['Й'] = 'Y';
			$table['І'] = 'I';
		} elseif ( 'bg' === $lang ) {
			$table['Ъ'] = 'A';
			$table['Щ'] = 'Sht';
		}
		$out = array( '№' => 'N' );
		foreach ( $table as $upper => $latin ) {
			$out[ $upper ]                = $latin;
			$out[ mb_strtolower( $upper ) ] = strtolower( $latin );
		}
		return (array) apply_filters( 'baza_helper_cyr2lat_table', $out, $lang );
	}

	/** The language code of the site (or of a given locale): 'uk', 'bg', 'ru'... */
	private static function lang( string $locale = '' ): string {
		$locale = '' !== $locale ? $locale : (string) determine_locale();
		return strtolower( substr( $locale, 0, 2 ) );
	}

	/** Whether a text has a Cyrillic letter in it. */
	public static function has_cyrillic( string $text ): bool {
		return 1 === preg_match( '/[\x{0400}-\x{052F}]/u', $text );
	}

	/** A text with its Cyrillic letters written in Latin. */
	public static function convert( string $text, string $locale = '' ): string {
		if ( ! self::has_cyrillic( $text ) ) {
			return $text;
		}
		return strtr( $text, self::table( self::lang( $locale ) ) );
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_cyr2lat_save', array( self::class, 'ajax_save' ) );
		add_action( 'wp_ajax_baza_helper_cyr2lat_preview', array( self::class, 'ajax_preview' ) );
		$s = self::settings();
		if ( $s['slugs'] ) {
			add_filter( 'sanitize_title', array( self::class, 'slug' ), 9, 3 );
		}
		if ( $s['files'] ) {
			add_filter( 'sanitize_file_name', array( self::class, 'file' ), 9 );
		}
	}

	/**
	 * A title on its way to become a slug (only when it is being saved: a lookup of an address that exists must keep matching it).
	 *
	 * @param string $title     Title.
	 * @param string $raw_title Title before filters.
	 * @param string $context   'save' or 'query'.
	 */
	public static function slug( $title, $raw_title = '', $context = 'save' ): string {
		return 'save' === $context ? self::convert( (string) $title ) : (string) $title;
	}

	/** An uploaded file's name. @param string $name File name. */
	public static function file( $name ): string {
		return self::convert( (string) $name );
	}

	// ── Ajax ──────────────────────────────────────────────────────────

	private static function authorize(): void {
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	public static function ajax_save(): void {
		self::authorize();
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_cyr2lat' ) ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Sanitized by self::sanitize(); nonce verified in authorize().
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	/** What a typed text becomes, as a slug would and as a file name would. */
	public static function ajax_preview(): void {
		self::authorize();
		$text = isset( $_POST['text'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['text'] ) ), 0, 200 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		wp_send_json_success(
			array(
				'slug' => sanitize_title_with_dashes( self::convert( $text ), '', 'save' ),
				'file' => sanitize_file_name( self::convert( $text ) . '.jpg' ),
			)
		);
	}
}

CyrToLat::boot();
