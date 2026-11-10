<?php
/**
 * Contact Form 7 tools: what a site with Contact Form 7 keeps needing, in one tool.
 *
 *  - Translated forms without a plugin: the texts of a form (labels, placeholders, buttons, choices, the consent text), its messages and the mail to
 *    the visitor are found by themselves; a text written as {Message} anywhere in a form is translated too. Each is replaced by the translation for the
 *    language of the page (Polylang, WPML, any driver the Translate tool knows); the translations are kept here, can be made with the Translate tool
 *    in one click or imported from Polylang's strings. A text without a translation shows as plain text, never with its braces.
 *  - Scripts only where a form is: the scripts of Contact Form 7 and of its spam services are left out of a page that shows no form.
 *  - Spam without a service: a hidden field a visitor never fills and a minimum time between showing and sending a form.
 *  - The mail tags [_language] and [_language_name].
 *  - A list of the mails that could not be sent (the forms are in the entries as well).
 *  - A check of every form: recipient, sender on the site's domain, reply address, consent, spam protection, missing translations, the pages that show it.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

use BazaHelper\Translate\Content;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\\BazaHelper\\Translate\\Content' ) ) {
	require_once __DIR__ . '/../translate/providers.php';
	require_once __DIR__ . '/../translate/settings.php';
	require_once __DIR__ . '/../translate/engine.php';
	require_once __DIR__ . '/../translate/content.php';
}

final class Cf7 {

	public const OPTION   = 'baza_helper_cf7';
	public const STRINGS  = 'baza_helper_cf7_strings';
	public const FAILURES = 'baza_helper_cf7_failures';
	private const PAGES   = 'baza_helper_cf7_pages';

	/** The properties of a form that carry texts: the form, the two mails and the messages. */
	private const PROPS = array( 'form', 'mail', 'mail_2', 'messages' );

	/** @var bool Whether a form was printed on this request. */
	private static $rendered = false;

	/** @var string The last error of wp_mail() on this request. */
	private static $mail_error = '';

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'translate' => 1,
			'auto'      => 1,
			'scripts'   => 0,
			'no_css'    => 0,
			'no_autop'  => 0,
			'spam'      => 0,
			'spam_wait' => 3,
			'tags'      => 1,
			'mail_log'  => 1,
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::defaults() ) : array() );
	}

	/** @param mixed $input Posted settings. @return array<string,mixed> */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();
		foreach ( array( 'translate', 'auto', 'scripts', 'no_css', 'no_autop', 'spam', 'tags', 'mail_log' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}
		$out['spam_wait'] = max( 1, min( 30, (int) ( $input['spam_wait'] ?? 3 ) ) );
		return $out;
	}

	/** Whether Contact Form 7 is there. */
	public static function available(): bool {
		return defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7_ContactForm' );
	}

	public static function boot(): void {
		$s = self::settings();
		if ( $s['translate'] ) {
			add_filter( 'wpcf7_contact_form_properties', array( self::class, 'translate_properties' ), 20 );
		}
		if ( $s['no_css'] ) {
			add_filter( 'wpcf7_load_css', '__return_false' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Contact Form 7's own filter.
		}
		if ( $s['no_autop'] ) {
			add_filter( 'wpcf7_autop_or_not', '__return_false' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Contact Form 7's own filter.
		}
		add_filter( 'wpcf7_form_elements', array( self::class, 'rendered' ), 5 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Contact Form 7's own filter.
		if ( $s['scripts'] ) {
			add_action( 'wp_print_footer_scripts', array( self::class, 'drop_scripts' ), 1 );
		}
		if ( $s['spam'] ) {
			add_filter( 'wpcf7_form_elements', array( self::class, 'add_trap' ), 50 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Contact Form 7's own filter.
			add_filter( 'wpcf7_posted_data', array( self::class, 'stash_trap' ), 5 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Contact Form 7's own filter.
			add_filter( 'wpcf7_spam', array( self::class, 'check_trap' ), 10, 2 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Contact Form 7's own filter.
		}
		if ( $s['tags'] ) {
			add_filter( 'wpcf7_special_mail_tags', array( self::class, 'special_tags' ), 10, 3 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Contact Form 7's own filter.
		}
		if ( $s['mail_log'] ) {
			add_action( 'wp_mail_failed', array( self::class, 'remember_error' ) );
			add_action( 'wpcf7_mail_failed', array( self::class, 'record_failure' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Contact Form 7's own action.
		}
		foreach ( array( 'save', 'translate', 'import', 'clear_failures' ) as $action ) {
			add_action( 'wp_ajax_baza_helper_cf7_' . $action, array( self::class, 'ajax_' . $action ) );
		}
	}

	// ── Languages ───────────────────────────────────────────────────────────

	/** The code of the site language for a locale (uk, de_DE, pt-BR ...), '' when the site has none like it. */
	public static function code_for_locale( string $locale ): string {
		$locale    = strtolower( str_replace( '-', '_', trim( $locale ) ) );
		$languages = Content::languages();
		if ( '' === $locale ) {
			return '';
		}
		if ( function_exists( 'PLL' ) && is_object( PLL() ) && isset( PLL()->model ) ) {
			foreach ( (array) PLL()->model->get_languages_list() as $lang ) {
				if ( strtolower( str_replace( '-', '_', (string) $lang->locale ) ) === $locale ) {
					return (string) $lang->slug;
				}
			}
		}
		if ( isset( $languages[ $locale ] ) ) {
			return $locale;
		}
		$prefix = explode( '_', $locale )[0];
		return isset( $languages[ $prefix ] ) ? $prefix : '';
	}

	/** The language a form is being shown or sent in: the locale the form was printed with when it is sent, else the language of the page. */
	public static function language(): string {
		$posted = isset( $_POST['_wpcf7_locale'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpcf7_locale'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Contact Form 7 checks its own request; this only reads which language it was printed in.
		if ( '' !== $posted ) {
			$code = self::code_for_locale( $posted );
			if ( '' !== $code ) {
				return $code;
			}
		}
		$current = Content::current_language();
		if ( '' !== $current ) {
			return $current;
		}
		$code = self::code_for_locale( determine_locale() );
		return '' !== $code ? $code : Content::default_language();
	}

	// ── {Texts} ─────────────────────────────────────────────────────────────

	/** Whether the text between braces is a text to translate: it has letters, and is not the body of a style rule or a script (those have a semicolon). */
	public static function is_text( string $token ): bool {
		return '' !== $token && false === strpos( $token, ';' ) && (bool) preg_match( '/\p{L}/u', $token );
	}

	/** The texts of the braces in a string. @return string[] */
	public static function tokens_in( string $text ): array {
		if ( false === strpos( $text, '{' ) || ! preg_match_all( '/\{([^{}\r\n]{1,300})\}/u', $text, $found ) ) {
			return array();
		}
		$out = array();
		foreach ( $found[1] as $token ) {
			$token = trim( $token );
			if ( self::is_text( $token ) ) {
				$out[ $token ] = $token;
			}
		}
		return array_values( $out );
	}

	/** The saved translations: text => language => translation. @return array<string,array<string,string>> */
	public static function strings(): array {
		$saved = get_option( self::STRINGS, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/** @param string|array<mixed> $value */
	private static function replace( $value, string $lang, array $strings ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::replace( $item, $lang, $strings );
			}
			return $value;
		}
		if ( ! is_string( $value ) || false === strpos( $value, '{' ) ) {
			return $value;
		}
		return (string) preg_replace_callback(
			'/\{([^{}\r\n]{1,300})\}/u',
			static function ( array $m ) use ( $lang, $strings, $value ): string {
				$text = trim( $m[1][0] );
				if ( ! self::is_text( $text ) ) {
					return $m[0][0];
				}
				$done = (string) ( $strings[ $text ][ $lang ] ?? '' );
				if ( '' === $done ) {
					return $text;
				}
				// Inside the opening tag of a field ([text* name placeholder "{Text}"]) a straight quote would end the attribute; between tags (the label of an acceptance, with a link) it is kept.
				$before = substr( $value, 0, $m[0][1] );
				return strrpos( $before, '[' ) > strrpos( $before, ']' ) ? str_replace( '"', '”', $done ) : $done;
			},
			$value,
			-1,
			$count,
			PREG_OFFSET_CAPTURE
		);
	}

	/**
	 * Puts the translation of the language of the page in the place of every {text} of a form. The editor of the form (the admin) shows it as written.
	 *
	 * @param array<string,mixed> $properties Form properties.
	 * @return array<string,mixed>
	 */
	public static function translate_properties( $properties ) {
		if ( ! is_array( $properties ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $properties;
		}
		$lang    = self::language();
		$strings = self::strings();
		$auto    = (bool) self::settings()['auto'] && $lang !== Content::default_language();
		foreach ( self::PROPS as $key ) {
			if ( isset( $properties[ $key ] ) ) {
				$properties[ $key ] = self::replace( $properties[ $key ], $lang, $strings );
				if ( $auto ) {
					$properties[ $key ] = self::translate_auto( $key, $properties[ $key ], $lang, $strings );
				}
			}
		}
		return $properties;
	}

	// ── Texts without braces ────────────────────────────────────────────────

	/** Tags that stay inside a line of text (a link in a consent label), the other tags end it. */
	private const INLINE = array( 'a', 'b', 'strong', 'em', 'i', 'u', 'span', 'small', 'sup', 'sub', 'mark', 'abbr', 'code', 'label', 's', 'del', 'ins' );

	/** Form tags whose quoted words are texts of the visitor's screen (choices, button); in a text field they are default values and stay. */
	private const CHOICE_TAGS = array( 'select', 'checkbox', 'radio', 'quiz', 'submit', 'button' );

	/** Whether a text is worth translating: it has letters outside mail tags, braces and tags. */
	private static function has_words( string $text ): bool {
		$plain = (string) preg_replace( '/\[[^\]]*\]|\{[^{}]*\}|<[^>]*>|&[a-z]+;|&#\d+;/i', '', $text );
		return (bool) preg_match( '/\p{L}{2}/u', $plain );
	}

	/**
	 * The texts of a form template by position: lines of text between the tags (a consent label keeps its link), placeholders, the words of a button
	 * and of the choices of a list. Returns [ offset, length, text, quoted ] where quoted tells the text sits between straight quotes of a form tag.
	 *
	 * @return array<int,array{0:int,1:int,2:string,3:bool}>
	 */
	private static function form_spans( string $form ): array {
		$out = array();
		if ( ! preg_match_all( '/\[(\/?)([A-Za-z_][\w-]*\*?)((?:"[^"]*"|\'[^\']*\'|[^\]"\'])*)\]|<!--.*?-->|<(script|style)\b.*?<\/\4>|<(\/?)([A-Za-z][A-Za-z0-9]*)\b[^>]*>/is', $form, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			$found = array();
		}
		$from  = null;
		$to    = 0;
		$flush = static function () use ( &$from, &$to, &$out, $form ): void {
			if ( null !== $from ) {
				$raw = substr( $form, $from, $to - $from );
				$lead = strlen( $raw ) - strlen( ltrim( $raw ) );
				$text = trim( $raw );
				if ( '' !== $text && self::has_words( $text ) ) {
					$out[] = array( $from + $lead, strlen( $text ), $text, false );
				}
			}
			$from = null;
		};
		$text_to = static function ( int $start, int $end ) use ( &$from, &$to, $form ): void {
			$chunk = substr( $form, $start, $end - $start );
			if ( preg_match( '/\p{L}/u', $chunk ) ) {
				if ( null === $from ) {
					$from = $start + ( strlen( $chunk ) - strlen( ltrim( $chunk ) ) );
				}
				$to = $end;
			}
		};
		$pos = 0;
		foreach ( $found as $hit ) {
			$start = (int) $hit[0][1];
			$text_to( $pos, $start );
			$pos = $start + strlen( $hit[0][0] );
			if ( '' !== ( $hit[2][0] ?? '' ) ) { // A form tag.
				$flush();
				$name = strtolower( rtrim( $hit[2][0], '*' ) );
				if ( '/' === $hit[1][0] ) {
					continue;
				}
				$args = (string) $hit[3][0];
				$base = (int) $hit[3][1];
				if ( preg_match_all( '/\b(placeholder|watermark)\s+"([^"]*)"|"([^"]*)"/', $args, $quoted, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
					foreach ( $quoted as $q ) {
						$is_hint = '' !== ( $q[1][0] ?? '' );
						if ( ! $is_hint && ! in_array( $name, self::CHOICE_TAGS, true ) ) {
							continue;
						}
						$value  = $is_hint ? $q[2] : $q[3];
						$label  = explode( '|', (string) $value[0], 2 )[0];
						if ( '' !== $label && self::has_words( $label ) ) {
							$out[] = array( $base + (int) $value[1], strlen( $label ), $label, true );
						}
					}
				}
			} elseif ( '' !== ( $hit[6][0] ?? '' ) ) { // A tag of HTML.
				if ( ! in_array( strtolower( $hit[6][0] ), self::INLINE, true ) ) {
					$flush();
				}
			} else { // A comment, a script or a style.
				$flush();
			}
		}
		$text_to( $pos, strlen( $form ) );
		$flush();
		return $out;
	}

	/**
	 * The texts of one property found without braces: the whole form template, the messages, and the subject and the lines of the body of the mail
	 * to the visitor (the mail to the site is written in the language of the site).
	 *
	 * @param string $prop  form, mail_2 or messages.
	 * @param string $key   Key inside the property ('' for the form).
	 * @param string $value Text.
	 * @return array<int,array{0:int,1:int,2:string,3:bool}>
	 */
	private static function spans( string $prop, string $key, string $value ): array {
		if ( 'form' === $prop ) {
			return self::form_spans( $value );
		}
		if ( 'messages' === $prop || ( 'mail_2' === $prop && 'subject' === $key ) ) {
			$text = trim( $value );
			return '' !== $text && self::has_words( $text ) ? array( array( strlen( $value ) - strlen( ltrim( $value ) ), strlen( $text ), $text, false ) ) : array();
		}
		if ( 'mail_2' === $prop && 'body' === $key && preg_match_all( '/[^\r\n]+/', $value, $lines, PREG_OFFSET_CAPTURE ) ) {
			$out = array();
			foreach ( $lines[0] as $line ) {
				$text = trim( $line[0] );
				if ( '' !== $text && self::has_words( $text ) ) {
					$out[] = array( (int) $line[1] + strlen( $line[0] ) - strlen( ltrim( $line[0] ) ), strlen( $text ), $text, false );
				}
			}
			return $out;
		}
		return array();
	}

	/** Which keys of a property carry texts: '' for the form (a string), the listed keys of a list. */
	private static function auto_keys( string $prop, $value ): array {
		if ( 'form' === $prop ) {
			return array( '' );
		}
		if ( 'messages' === $prop ) {
			return is_array( $value ) ? array_keys( $value ) : array();
		}
		return 'mail_2' === $prop ? array( 'subject', 'body' ) : array();
	}

	/** Every text of a property found without braces. @return string[] */
	private static function auto_texts( string $prop, $value ): array {
		$out = array();
		foreach ( self::auto_keys( $prop, $value ) as $key ) {
			$item = '' === $key ? $value : ( is_array( $value ) ? ( $value[ $key ] ?? '' ) : '' );
			if ( ! is_string( $item ) ) {
				continue;
			}
			foreach ( self::spans( $prop, (string) $key, $item ) as $span ) {
				if ( ! preg_match( '/\{[^{}\r\n]{1,300}\}/u', $span[2] ) ) { // A text with braces is the other way and is listed by tokens_in().
					$out[ $span[2] ] = $span[2];
				}
			}
		}
		return array_values( $out );
	}

	/** Puts the translations in the texts of a string by position. @param array<int,array{0:int,1:int,2:string,3:bool}> $spans */
	private static function put( string $value, array $spans, string $lang, array $strings ): string {
		foreach ( array_reverse( $spans ) as $span ) {
			$done = (string) ( $strings[ $span[2] ][ $lang ] ?? '' );
			if ( '' !== $done ) {
				$value = substr_replace( $value, $span[3] ? str_replace( '"', '”', $done ) : $done, $span[0], $span[1] );
			}
		}
		return $value;
	}

	/** The property with the texts found without braces translated. @param mixed $value */
	private static function translate_auto( string $prop, $value, string $lang, array $strings ) {
		foreach ( self::auto_keys( $prop, $value ) as $key ) {
			if ( '' === $key ) {
				$value = is_string( $value ) ? self::put( $value, self::spans( $prop, '', $value ), $lang, $strings ) : $value;
			} elseif ( is_array( $value ) && is_string( $value[ $key ] ?? null ) ) {
				$value[ $key ] = self::put( $value[ $key ], self::spans( $prop, (string) $key, $value[ $key ] ), $lang, $strings );
			}
		}
		return $value;
	}

	// ── Forms ───────────────────────────────────────────────────────────────

	/** The forms as saved: id, title and the properties as written (never translated). @return array<int,array<string,mixed>> */
	public static function forms(): array {
		$out = array();
		foreach ( (array) get_posts(
			array(
				'post_type'        => 'wpcf7_contact_form',
				'post_status'      => 'publish',
				'posts_per_page'   => 100,
				'orderby'          => 'title',
				'order'            => 'ASC',
			)
		) as $post ) {
			$out[ (int) $post->ID ] = array(
				'id'       => (int) $post->ID,
				'title'    => (string) $post->post_title,
				'form'     => (string) get_post_meta( $post->ID, '_form', true ),
				'mail'     => (array) get_post_meta( $post->ID, '_mail', true ),
				'mail_2'   => (array) get_post_meta( $post->ID, '_mail_2', true ),
				'messages' => (array) get_post_meta( $post->ID, '_messages', true ),
			);
		}
		return $out;
	}

	/** Every {text} of the forms and where it is used: text => [ 'forms' => [ id => title ], 'where' => [ form, mail, messages ] ]. @return array<string,array<string,mixed>> */
	public static function scan(): array {
		$found = array();
		foreach ( self::forms() as $form ) {
			foreach ( array( 'form' => $form['form'], 'mail' => $form['mail'], 'mail_2' => $form['mail_2'], 'messages' => $form['messages'] ) as $where => $value ) {
				$text = is_array( $value ) ? implode( "\n", array_filter( array_map( 'strval', $value ), 'is_string' ) ) : (string) $value;
				$tokens = self::tokens_in( $text );
				if ( self::settings()['auto'] ) {
					$tokens = array_merge( $tokens, self::auto_texts( $where, $value ) );
				}
				foreach ( $tokens as $token ) {
					$found[ $token ]['forms'][ $form['id'] ] = $form['title'];
					$found[ $token ]['where'][ $where ]      = $where;
				}
			}
		}
		return $found;
	}

	/** Where each form is shown (published posts with its shortcode or block), kept for ten minutes: form id => [ post id => title ]. @return array<int,array<int,string>> */
	public static function pages(): array {
		$cached = get_transient( self::PAGES );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$out  = array();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_content FROM %i WHERE post_status = 'publish' AND post_type NOT IN ('revision','nav_menu_item','wpcf7_contact_form') AND (post_content LIKE %s OR post_content LIKE %s) LIMIT 500", $wpdb->posts, '%[contact-form-7%', '%contact-form-7/contact-form-selector%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A short scan, kept in a transient.
		foreach ( (array) $rows as $row ) {
			if ( preg_match_all( '/\[contact-form-7[^\]]*\bid=["\']?(\d+)|contact-form-7\/contact-form-selector\s*\{[^}]*"id"\s*:\s*"?(\d+)/', (string) $row->post_content, $m, PREG_SET_ORDER ) ) {
				foreach ( $m as $hit ) {
					$id                                  = (int) ( '' !== ( $hit[1] ?? '' ) ? $hit[1] : ( $hit[2] ?? 0 ) );
					$out[ $id ][ (int) $row->ID ] = (string) $row->post_title;
				}
			}
		}
		set_transient( self::PAGES, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * What is worth knowing about a form, as lines [ level (error, warn, info), text ].
	 *
	 * @param array<string,mixed> $form A form of forms().
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function health( array $form ): array {
		$out  = array();
		$mail = $form['mail'];
		if ( '' === trim( (string) ( $mail['recipient'] ?? '' ) ) ) {
			$out[] = array( 'error', __( 'The mail has no recipient: nobody gets what is sent.', 'baza-helper' ) );
		}
		$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$host   = (string) preg_replace( '/^www\./', '', $host );
		$sender = (string) ( $mail['sender'] ?? '' );
		if ( preg_match( '/<?([^<>\s]+@[^<>\s]+)>?\s*$/', $sender, $address ) ) {
			$domain = strtolower( substr( strrchr( $address[1], '@' ), 1 ) );
			if ( '' !== $host && $domain !== $host && substr( $domain, -strlen( $host ) - 1 ) !== '.' . $host ) {
				$out[] = array( 'warn', __( 'The mail is sent "from" an address on another domain: mail servers often put such mail in spam. Use an address of this site as the sender and the visitor\'s address as Reply-To.', 'baza-helper' ) );
			}
		} elseif ( false !== strpos( $sender, '[' ) && false === strpos( $sender, '_site_admin_email' ) ) {
			$out[] = array( 'warn', __( 'The sender of the mail is the visitor\'s address: mail servers reject or hide such mail. Use an address of this site as the sender and the visitor\'s address as Reply-To.', 'baza-helper' ) );
		}
		if ( ! preg_match( '/^\s*reply-to\s*:/im', (string) ( $mail['additional_headers'] ?? '' ) ) ) {
			$out[] = array( 'info', __( 'No Reply-To in the mail: a reply goes to the sender address, not to the visitor.', 'baza-helper' ) );
		}
		if ( false === strpos( (string) $form['form'], '[acceptance' ) ) {
			$out[] = array( 'info', __( 'No consent checkbox. Add one if you collect personal data (privacy law).', 'baza-helper' ) );
		}
		$settings = self::settings();
		$guarded  = $settings['spam'] || false !== strpos( (string) $form['form'], '[recaptcha' ) || false !== strpos( (string) $form['form'], '[turnstile' ) || false !== strpos( (string) $form['form'], '[quiz' ) || ( class_exists( 'WPCF7_RECAPTCHA' ) && \WPCF7_RECAPTCHA::get_instance()->is_active() ) || ( class_exists( 'WPCF7_Turnstile' ) && \WPCF7_Turnstile::get_instance()->is_active() );
		if ( ! $guarded ) {
			$out[] = array( 'info', __( 'No spam protection. Turn on "Block spam without a service" below or add a reCAPTCHA / Turnstile key.', 'baza-helper' ) );
		}
		$tokens = self::tokens_in( implode( "\n", array_merge( array( (string) $form['form'] ), array_map( 'strval', array_filter( array_merge( (array) $mail, (array) $form['mail_2'], (array) $form['messages'] ), 'is_scalar' ) ) ) ) );
		if ( self::settings()['auto'] ) {
			$tokens = array_values( array_unique( array_merge( $tokens, self::auto_texts( 'form', (string) $form['form'] ), self::auto_texts( 'mail_2', (array) $form['mail_2'] ), self::auto_texts( 'messages', (array) $form['messages'] ) ) ) );
		}
		if ( $tokens && Content::is_multilingual() ) {
			$strings = self::strings();
			$default = Content::default_language();
			$lacking = array();
			foreach ( array_keys( Content::languages() ) as $code ) {
				if ( (string) $code === $default ) {
					continue;
				}
				foreach ( $tokens as $token ) {
					if ( '' === (string) ( $strings[ $token ][ $code ] ?? '' ) ) {
						$lacking[ (string) $code ] = (string) $code;
					}
				}
			}
			if ( $lacking ) {
				/* translators: %s: language codes. */
				$out[] = array( 'warn', sprintf( __( 'Some texts are not translated into: %s. There they show in the original language.', 'baza-helper' ), strtoupper( implode( ', ', $lacking ) ) ) );
			}
		}
		return $out;
	}

	// ── Scripts only where there is a form ──────────────────────────────────

	public static function rendered( $elements ) {
		self::$rendered = true;
		return $elements;
	}

	/** Takes the scripts of Contact Form 7 and of its spam services off a page that printed no form. */
	public static function drop_scripts(): void {
		if ( self::$rendered || is_admin() ) {
			return;
		}
		foreach ( (array) apply_filters( 'baza_helper_cf7_script_handles', array( 'contact-form-7', 'swv', 'wpcf7-recaptcha', 'google-recaptcha', 'wpcf7-turnstile', 'cloudflare-turnstile' ) ) as $handle ) {
			wp_dequeue_script( (string) $handle );
		}
	}

	// ── Spam without a service ──────────────────────────────────────────────

	private static function sign( int $time ): string {
		return $time . '.' . substr( hash_hmac( 'sha256', 'baza-cf7|' . $time, wp_salt( 'auth' ) ), 0, 20 );
	}

	/** The hidden field and the signed time of showing, put at the end of the form. */
	public static function add_trap( $elements ) {
		return (string) $elements
			. '<span class="baza-helper-hp" aria-hidden="true" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden"><label>' . esc_html__( 'Leave this field empty', 'baza-helper' ) . '<input type="text" name="baza_hp_web" value="" tabindex="-1" autocomplete="off"></label></span>'
			. '<input type="hidden" name="baza_hp_t" value="' . esc_attr( self::sign( time() ) ) . '">';
	}

	/** @var array<string,string>|null The two fields of the trap as they were sent; they are taken out of the data of the form (the mail and the entries never see them). */
	private static $trap = null;

	/** @param array<string,mixed> $data Posted data of the form. */
	public static function stash_trap( $data ) {
		if ( is_array( $data ) && ( array_key_exists( 'baza_hp_t', $data ) || array_key_exists( 'baza_hp_web', $data ) ) ) {
			self::$trap = array(
				'baza_hp_web' => (string) ( $data['baza_hp_web'] ?? '' ),
				'baza_hp_t'   => (string) ( $data['baza_hp_t'] ?? '' ),
			);
			unset( $data['baza_hp_web'], $data['baza_hp_t'] );
		}
		return $data;
	}

	/** @param bool $spam Whether Contact Form 7 already thinks so. */
	public static function check_trap( $spam, $submission = null ) {
		if ( $spam ) {
			return $spam;
		}
		$posted = (array) self::$trap;
		if ( ! $posted ) {
			return $spam; // A form that was printed before the trap was turned on.
		}
		$reason = '';
		if ( '' !== trim( (string) ( $posted['baza_hp_web'] ?? '' ) ) ) {
			$reason = __( 'The hidden field was filled.', 'baza-helper' );
		} else {
			$token = (string) ( $posted['baza_hp_t'] ?? '' );
			$parts = explode( '.', $token );
			if ( 2 !== count( $parts ) || ! hash_equals( self::sign( (int) $parts[0] ), $token ) ) {
				$reason = __( 'The form time is missing or wrong.', 'baza-helper' );
			} elseif ( time() - (int) $parts[0] < (int) self::settings()['spam_wait'] ) {
				$reason = __( 'The form was sent too fast.', 'baza-helper' );
			}
		}
		if ( '' === $reason ) {
			return $spam;
		}
		if ( $submission && method_exists( $submission, 'add_spam_log' ) ) {
			$submission->add_spam_log( array( 'agent' => 'baza-helper', 'reason' => $reason ) );
		}
		return true;
	}

	// ── Mail tags ───────────────────────────────────────────────────────────

	/** [_language] (the code) and [_language_name] (the name) of the language the form was sent in. */
	public static function special_tags( $output, $name, $html = false ) {
		if ( '_language' !== $name && '_language_name' !== $name ) {
			return $output;
		}
		$code = self::language();
		if ( '_language' === $name ) {
			return $code;
		}
		$languages = Content::languages();
		return (string) ( $languages[ $code ] ?? $code );
	}

	// ── Mails that could not be sent ────────────────────────────────────────

	public static function remember_error( $error ): void {
		if ( is_wp_error( $error ) ) {
			self::$mail_error = $error->get_error_message();
		}
	}

	public static function record_failure( $form ): void {
		$list = get_option( self::FAILURES, array() );
		$list = is_array( $list ) ? $list : array();
		array_unshift(
			$list,
			array(
				'time'  => time(),
				'form'  => is_object( $form ) && method_exists( $form, 'title' ) ? (string) $form->title() : '',
				'id'    => is_object( $form ) && method_exists( $form, 'id' ) ? (int) $form->id() : 0,
				'error' => '' !== self::$mail_error ? self::$mail_error : __( 'The server did not accept the mail.', 'baza-helper' ),
			)
		);
		update_option( self::FAILURES, array_slice( $list, 0, 30 ), false );
	}

	/** @return array<int,array<string,mixed>> */
	public static function failures(): array {
		$list = get_option( self::FAILURES, array() );
		return is_array( $list ) ? $list : array();
	}

	// ── Ajax ────────────────────────────────────────────────────────────────

	private static function authorize(): void {
		if ( ! Access::can() || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	/** Settings and translations, from the one form of the tab. */
	public static function ajax_save(): void {
		self::authorize();
		$post = isset( $_POST['baza_helper_cf7'] ) ? \BazaHelper\Request::post_array( 'baza_helper_cf7' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in authorize(); every value is sanitized below.
		update_option( self::OPTION, self::sanitize( $post ), true );
		$sources = isset( $post['src'] ) && is_array( $post['src'] ) ? $post['src'] : array();
		$typed   = isset( $post['str'] ) && is_array( $post['str'] ) ? $post['str'] : array();
		$known   = self::scan();
		$out     = array();
		$allowed = array_map( 'strval', array_keys( Content::languages() ) );
		foreach ( $sources as $hash => $source ) {
			$source = trim( (string) $source );
			if ( ! isset( $known[ $source ] ) || ! is_array( $typed[ $hash ] ?? null ) ) {
				continue;
			}
			foreach ( $typed[ $hash ] as $code => $text ) {
				$code = sanitize_key( (string) $code );
				$text = trim( wp_kses_post( (string) $text ) );
				if ( '' !== $text && in_array( $code, $allowed, true ) ) {
					$out[ $source ][ $code ] = $text;
				}
			}
		}
		update_option( self::STRINGS, $out, false );
		delete_transient( self::PAGES );
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	/** Translations for the cells that were left empty, made by the Translate tool. */
	public static function ajax_translate(): void {
		self::authorize();
		$to     = isset( $_POST['to'] ) ? sanitize_key( wp_unslash( $_POST['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in authorize().
		$texts  = isset( $_POST['texts'] ) ? \BazaHelper\Request::post_array( 'texts' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in authorize(); each text is matched against the forms below.
		$known  = self::scan();
		$list   = array();
		foreach ( $texts as $key => $text ) {
			$text = trim( (string) $text );
			if ( isset( $known[ $text ] ) ) {
				$list[ (string) $key ] = $text;
			}
		}
		if ( ! isset( Content::languages()[ $to ] ) || ! $list ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to translate.', 'baza-helper' ) ) );
		}
		if ( ! Translate\Engine::ready_ids() ) {
			wp_send_json_error( array( 'message' => __( 'Set up a translation service in the Translate tool first.', 'baza-helper' ) ) );
		}
		$done = Content::translate_strings( $list, Content::default_language(), $to );
		if ( is_wp_error( $done ) ) {
			wp_send_json_error( array( 'message' => $done->get_error_message() ) );
		}
		wp_send_json_success( array( 'strings' => $done ) );
	}

	/** The translations the "Multilingual Contact Form 7 with Polylang" plugin kept in Polylang's strings. */
	public static function ajax_import(): void {
		self::authorize();
		if ( ! function_exists( 'PLL' ) || ! is_object( PLL() ) || ! class_exists( 'PLL_MO' ) || ! isset( PLL()->model ) ) {
			wp_send_json_error( array( 'message' => __( 'Polylang is not active, so there is nothing to import.', 'baza-helper' ) ) );
		}
		$tokens = array_keys( self::scan() );
		$out    = array();
		foreach ( (array) PLL()->model->get_languages_list() as $lang ) {
			$mo = new \PLL_MO();
			$mo->import_from_db( $lang );
			foreach ( $tokens as $token ) {
				$text = (string) $mo->translate( $token );
				if ( '' !== $text && $text !== $token ) {
					$out[ $token ][ (string) $lang->slug ] = $text;
				}
			}
		}
		wp_send_json_success( array( 'strings' => $out ) );
	}

	public static function ajax_clear_failures(): void {
		self::authorize();
		delete_option( self::FAILURES );
		wp_send_json_success( array( 'message' => __( 'Cleared.', 'baza-helper' ) ) );
	}
}

Cf7::boot();
