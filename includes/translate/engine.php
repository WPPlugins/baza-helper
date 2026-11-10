<?php
/**
 * The translation engine: picks the service, batches the texts, asks, checks what came back.
 *
 * "Smart choice": short texts (titles, descriptions) go to a translation engine, long texts go to an AI model
 * (it keeps the voice and the markup) - or the other way round when the owner prefers the lower cost. A
 * language an engine cannot write is skipped, and a service that fails hands over to the next one.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Translate;

defined( 'ABSPATH' ) || exit;

final class Engine {

	/** The standard prompts. They can be changed on the settings screen; a changed prompt is saved as written. */
	public static function default_prompt( string $which ): string {
		if ( 'spell' === $which ) {
			return "You are a careful proofreader of {language}.\nFind spelling, grammar, punctuation and typography mistakes in the texts.\nRules:\n- Report only real mistakes; do not rewrite the style or the meaning.\n- Keep brand names, product names, code and URLs as they are.\n- Texts may contain HTML tags; ignore the tags.";
		}
		return "You are a professional translator and localisation editor. Translate the texts from {source_language} to {target_language}.\nRules:\n- Keep every HTML tag, attribute, entity, shortcode and placeholder exactly as it is; translate only the visible text.\n- Do not translate brand names, product names, code, URLs or e-mail addresses.\n- Write in a {tone} tone, as a native speaker of {target_language} would; the result must not read like a translation.\n- Keep the length close to the original: it has to fit a layout.\n- Never explain and never add notes.";
	}

	public static function prompt( string $which ): string {
		$settings = Settings::get();
		$custom   = (string) ( 'spell' === $which ? $settings['prompt_spell'] : $settings['prompt_translate'] );
		return '' !== trim( $custom ) ? $custom : self::default_prompt( $which );
	}

	public static function language_name( string $code ): string {
		$short = Providers::short_code( $code );
		if ( class_exists( 'Locale' ) ) {
			$name = \Locale::getDisplayLanguage( $short, 'en' );
			if ( is_string( $name ) && '' !== $name && $name !== $short ) {
				return $name;
			}
		}
		return $code;
	}

	/** @return string[] Ids of the connected services, in the owner's order. */
	public static function ready_ids(): array {
		$settings = Settings::get();
		$ids      = array();
		foreach ( array_keys( $settings['providers'] ) as $id ) {
			if ( Providers::ready( $id, Settings::provider( $id ) ) ) {
				$ids[] = $id;
			}
		}
		usort(
			$ids,
			static function ( $a, $b ) use ( $settings ) {
				return (int) ( $settings['providers'][ $a ]['order'] ?? 0 ) <=> (int) ( $settings['providers'][ $b ]['order'] ?? 0 );
			}
		);
		return $ids;
	}

	/**
	 * Which services to try, in order, for this kind of text.
	 *
	 * @param string $kind short (titles), long (page text) or spell (proofreading, AI only).
	 * @return string[]
	 */
	public static function chain( string $kind, string $to ): array {
		$settings = Settings::get();
		$ready    = self::ready_ids();
		if ( 'spell' === $kind ) {
			return array_values( array_filter( $ready, static fn( $id ) => 'ai' === Providers::all()[ $id ]['kind'] ) );
		}
		$ready = array_values( array_filter( $ready, static fn( $id ) => Providers::supports( $id, $to ) ) );
		if ( 'fixed' === $settings['strategy'] && in_array( $settings['fixed'], $ready, true ) ) {
			return array( $settings['fixed'] );
		}
		$ai          = array_values( array_filter( $ready, static fn( $id ) => 'ai' === Providers::all()[ $id ]['kind'] ) );
		$mt          = array_values( array_filter( $ready, static fn( $id ) => 'mt' === Providers::all()[ $id ]['kind'] ) );
		$engines_first = 'short' === $kind || 'cost' === $settings['prefer'];
		return $engines_first ? array_merge( $mt, $ai ) : array_merge( $ai, $mt );
	}

	/**
	 * Translate HTML strings.
	 *
	 * @param string[] $strings Texts (may contain markup).
	 * @return array{strings:string[],provider:string}|\WP_Error
	 */
	public static function translate( array $strings, string $from, string $to, string $kind = 'long' ) {
		$strings = array_values( $strings );
		if ( ! $strings ) {
			return array(
				'strings'  => array(),
				'provider' => '',
			);
		}
		$chain = self::chain( $kind, $to );
		if ( ! $chain ) {
			return new \WP_Error( 'baza_helper_translate_none', __( 'No translation service is set up for this language. Connect one in Baza Helper, Translation.', 'baza-helper' ) );
		}
		$last = null;
		foreach ( $chain as $id ) {
			$result = self::run( $id, $strings, $from, $to );
			if ( ! is_wp_error( $result ) ) {
				return array(
					'strings'  => $result,
					'provider' => $id,
				);
			}
			$last = $result;
		}
		return $last;
	}

	/** One service, the texts cut into requests that fit. @return string[]|\WP_Error */
	private static function run( string $id, array $strings, string $from, string $to ) {
		$cfg = Settings::provider( $id );
		$out = array();
		foreach ( self::batches( $strings ) as $batch ) {
			$part = 'ai' === Providers::all()[ $id ]['kind'] ? self::ai( $id, $cfg, $batch, $from, $to ) : Providers::machine( $id, $cfg, $batch, $from, $to );
			if ( is_wp_error( $part ) ) {
				return $part;
			}
			$out = array_merge( $out, $part );
		}
		return $out;
	}

	/** Requests of at most about 6000 characters and 30 texts. @return array<int,string[]> */
	private static function batches( array $strings ): array {
		$out   = array();
		$batch = array();
		$size  = 0;
		foreach ( $strings as $text ) {
			$len = strlen( $text );
			if ( $batch && ( $size + $len > 6000 || count( $batch ) >= 30 ) ) {
				$out[] = $batch;
				$batch = array();
				$size  = 0;
			}
			$batch[] = $text;
			$size   += $len;
		}
		if ( $batch ) {
			$out[] = $batch;
		}
		return $out;
	}

	private static function system( string $which, array $vars ): string {
		$settings = Settings::get();
		$text     = self::prompt( $which );
		$vars     = array_merge(
			array(
				'{tone}'     => $settings['tone'],
			),
			$vars
		);
		$text     = strtr( $text, $vars );
		$glossary = trim( (string) $settings['glossary'] );
		if ( '' !== $glossary && 'translate' === $which ) {
			$text .= "\nNever translate these words and phrases, keep them exactly:\n" . $glossary;
		}
		return $text;
	}

	/** @return string[]|\WP_Error */
	private static function ai( string $id, array $cfg, array $strings, string $from, string $to ) {
		$system = self::system(
			'translate',
			array(
				'{source_language}' => '' !== $from ? self::language_name( $from ) : 'the source language (detect it)',
				'{target_language}' => self::language_name( $to ),
			)
		) . "\n\nYou receive a JSON array of strings. Answer with ONLY a JSON array of the same length: the translation of each string, in the same order. No code fences, no comments.";
		$reply  = Providers::chat( $id, $cfg, $system, (string) wp_json_encode( $strings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		$list = self::json_list( $reply );
		if ( null === $list || count( $list ) !== count( $strings ) ) {
			return new \WP_Error( 'baza_helper_translate_format', __( 'The AI did not answer in the expected format.', 'baza-helper' ) );
		}
		return array_map( 'strval', $list );
	}

	/** The first JSON array in a reply, tolerant of code fences and chatter. @return array<int,mixed>|null */
	public static function json_list( string $reply ): ?array {
		$start = strpos( $reply, '[' );
		$end   = strrpos( $reply, ']' );
		if ( false === $start || false === $end || $end < $start ) {
			return null;
		}
		$data = json_decode( substr( $reply, $start, $end - $start + 1 ), true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Proofread texts.
	 *
	 * @param array<int,string> $texts Texts by index.
	 * @return array<int,array{i:int,original:string,fix:string,reason:string}>|\WP_Error
	 */
	public static function spellcheck( array $texts, string $lang ) {
		$chain = self::chain( 'spell', $lang );
		if ( ! $chain ) {
			return new \WP_Error( 'baza_helper_translate_none', __( 'Spelling needs an AI model. Connect one in Baza Helper, Translation.', 'baza-helper' ) );
		}
		$system = self::system( 'spell', array( '{language}' => self::language_name( $lang ) ) ) . "\n\nYou receive a JSON array of texts. Answer with ONLY a JSON array of mistakes: objects {\"i\": index of the text, \"original\": the exact wrong words as written, \"fix\": the corrected words, \"reason\": a few words}. An empty array when there is nothing to fix. No code fences.";
		$last   = null;
		foreach ( $chain as $id ) {
			$reply = Providers::chat( $id, Settings::provider( $id ), $system, (string) wp_json_encode( array_values( $texts ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
			if ( is_wp_error( $reply ) ) {
				$last = $reply;
				continue;
			}
			$list = self::json_list( $reply );
			if ( null === $list ) {
				$last = new \WP_Error( 'baza_helper_translate_format', __( 'The AI did not answer in the expected format.', 'baza-helper' ) );
				continue;
			}
			$keys = array_keys( $texts );
			$out  = array();
			foreach ( $list as $row ) {
				if ( ! is_array( $row ) || empty( $row['original'] ) || ! isset( $row['fix'] ) || (string) $row['original'] === (string) $row['fix'] ) {
					continue;
				}
				$index = $keys[ (int) ( $row['i'] ?? -1 ) ] ?? null;
				if ( null === $index || false === strpos( (string) $texts[ $index ], (string) $row['original'] ) ) {
					continue;
				}
				$out[] = array(
					'i'        => (int) $index,
					'original' => (string) $row['original'],
					'fix'      => (string) $row['fix'],
					'reason'   => sanitize_text_field( (string) ( $row['reason'] ?? '' ) ),
				);
			}
			return $out;
		}
		return $last;
	}
}
