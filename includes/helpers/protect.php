<?php
/**
 * Helpers that protect the site from scanners: hiding e-mail addresses from address harvesters, and telling AI crawlers what they may read.
 * Each is one checkbox on the Helpers tab (off by default) and a few hooks here that ask `Helpers::enabled()` when they run.
 *
 * Ids: `protect-email`, `ai-training-bots`, `ai-assistant-bots`.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class ProtectHelpers {

	/** @var string[] Crawlers that collect pages to train AI models (user-agent names, as their owners publish them). */
	public const TRAINING_BOTS = array( 'GPTBot', 'ClaudeBot', 'anthropic-ai', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Bytespider', 'meta-externalagent', 'cohere-ai', 'Diffbot', 'Amazonbot' );

	/** @var string[] Crawlers and fetchers of AI assistants and AI search (they read a page when a person asks or to answer a question). */
	public const ASSISTANT_BOTS = array( 'OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'DuckAssistBot', 'MistralAI-User' );

	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'start_page' ), 1 );
		add_filter( 'robots_txt', array( self::class, 'robots' ), 99, 2 );
	}

	/** One row per helper for `Helpers::all()`. @return array<string,array<string,mixed>> */
	public static function rows(): array {
		return array(
			'protect-email'     => array(
				'title'     => __( 'Protect e-mail addresses', 'baza-helper' ),
				'text'      => __( 'Every e-mail address in the pages of the site (in the text and in mailto: links) is written as character codes: visitors see and click it as usual, with no script, but a simple harvester that reads the page for the @ sign finds nothing. Feeds, the admin and the REST API are left as they are.', 'baza-helper' ),
				'available' => true,
				'default'   => 0,
			),
			'ai-training-bots'  => array(
				'title'     => __( 'Forbid AI training crawlers', 'baza-helper' ),
				'text'      => sprintf(
					/* translators: %s: names of crawlers. */
					__( 'Adds "Disallow: /" to the robots.txt of the site for the crawlers that collect pages to train AI models: %s. Off means they are allowed. Does nothing when a real robots.txt file exists (edit that file instead).', 'baza-helper' ),
					implode( ', ', self::TRAINING_BOTS )
				),
				'available' => true,
				'default'   => 0,
			),
			'ai-assistant-bots' => array(
				'title'     => __( 'Forbid AI assistants and AI search', 'baza-helper' ),
				'text'      => sprintf(
					/* translators: %s: names of crawlers. */
					__( 'Adds "Disallow: /" to the robots.txt of the site for the crawlers of AI assistants and AI search: %s. They cannot then quote the site or send visitors from their answers. Off means they are allowed. Does nothing when a real robots.txt file exists.', 'baza-helper' ),
					implode( ', ', self::ASSISTANT_BOTS )
				),
				'available' => true,
				'default'   => 0,
			),
		);
	}

	private static function on( string $id ): bool {
		return class_exists( '\\BazaHelper\\Helpers' ) && Helpers::enabled( $id );
	}

	// -- E-mail addresses -----------------------------------------------------------------------------------------------

	/** On the public pages only (not the admin, a feed, the REST API, an AJAX call): the finished page goes through the encoder. */
	public static function start_page(): void {
		if ( is_admin() || is_feed() || is_embed() || is_robots() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! self::on( 'protect-email' ) || ! apply_filters( 'baza_helper_protect_email', true ) ) {
			return;
		}
		Output::rewrite( array( self::class, 'encode' ), Output::PERFORMANCE + 10 );
	}

	/** Every address of the HTML as character codes: in a mailto: link and in the text. Scripts, styles, text areas and comments are left alone. */
	public static function encode( string $html ): string {
		if ( false === strpos( $html, '@' ) ) {
			return $html;
		}
		$parts = (array) preg_split( '~(<(?:script|style|textarea|title)\b.*?</(?:script|style|textarea|title)>|<!--.*?-->)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out   = '';
		// The parts alternate: text, a block to leave alone, text, ...
		foreach ( $parts as $i => $part ) {
			$out .= $i % 2 ? $part : self::text_part( (string) $part );
		}
		return $out;
	}

	private static function text_part( string $html ): string {
		if ( false === strpos( $html, '@' ) ) {
			return $html;
		}
		$bits = (array) preg_split( '~(<[^>]*>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $bits as $k => $bit ) {
			$bit = (string) $bit;
			if ( $k % 2 ) { // A tag: only the address of a mailto: link inside it.
				$bits[ $k ] = (string) preg_replace_callback(
					'~(\bhref\s*=\s*)(["\'])\s*mailto:([^"\']*)\2~i',
					static fn( $m ) => $m[1] . $m[2] . self::codes( 'mailto:' . html_entity_decode( $m[3], ENT_QUOTES ) ) . $m[2],
					$bit
				);
				continue;
			}
			$bits[ $k ] = (string) preg_replace_callback(
				'~[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}~',
				static fn( $m ) => self::codes( $m[0] ),
				$bit
			);
		}
		return implode( '', $bits );
	}

	/** A text as character codes, decimal and hexadecimal mixed so that no single pattern finds it. */
	public static function codes( string $text ): string {
		$out = '';
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
		for ( $i = 0; $i < $len; $i++ ) {
			$char = function_exists( 'mb_substr' ) ? mb_substr( $text, $i, 1, 'UTF-8' ) : $text[ $i ];
			$code = function_exists( 'mb_ord' ) ? (int) mb_ord( $char, 'UTF-8' ) : ord( $char );
			$out .= 0 === $i % 2 ? '&#' . $code . ';' : '&#x' . dechex( $code ) . ';';
		}
		return $out;
	}

	// -- AI crawlers ------------------------------------------------------------------------------------------------------

	/**
	 * The virtual robots.txt: a group "User-agent / Disallow: /" for each crawler the owner forbade.
	 *
	 * @param mixed $output The robots.txt so far.
	 * @param mixed $public Whether the site is visible to search engines.
	 * @return mixed
	 */
	public static function robots( $output, $public ) {
		if ( ! is_string( $output ) || ! $public ) {
			return $output;
		}
		$agents = array();
		if ( self::on( 'ai-training-bots' ) ) {
			$agents = array_merge( $agents, self::TRAINING_BOTS );
		}
		if ( self::on( 'ai-assistant-bots' ) ) {
			$agents = array_merge( $agents, self::ASSISTANT_BOTS );
		}
		$agents = array_values( array_unique( (array) apply_filters( 'baza_helper_forbidden_ai_bots', $agents ) ) );
		if ( ! $agents ) {
			return $output;
		}
		$lines = array();
		foreach ( $agents as $agent ) {
			$agent = preg_replace( '/[^A-Za-z0-9._\-]/', '', (string) $agent );
			if ( '' !== $agent && false === stripos( $output, 'User-agent: ' . $agent . "\n" ) ) {
				$lines[] = 'User-agent: ' . $agent;
				$lines[] = 'Disallow: /';
				$lines[] = '';
			}
		}
		return $lines ? rtrim( $output ) . "\n\n" . implode( "\n", $lines ) : $output;
	}
}

ProtectHelpers::boot();
