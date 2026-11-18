<?php
/**
 * A Site Health test: can the crawlers of AI search and AI assistants (and the ordinary search crawlers) read the home page? Each is asked with its own
 * User-Agent, from the site to itself, and an answer like 403 (forbidden), 401, 406 or 429 is reported, because a block by User-Agent (a firewall, a hosting
 * "bad bots" rule, a security plugin) hides the site from AI search while robots.txt says nothing against it. A plain browser-like request is asked first:
 * if even that is refused, the site is not reachable from itself and nothing is judged. Only the site's own address is asked.
 *
 * Limit: the request starts on the server itself, and a firewall may let its own server through. A page that answers well here can still be refused to
 * the real crawlers; one that is refused here is certainly refused.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class AiAccess {

	public const TEST = 'bazahelperaiaccess';

	/** @return array<string,array{0:string,1:string}> Name shown => array( kind, user agent ); the kind is `ai`, `search` or `training`. */
	public static function bots(): array {
		return array(
			'GPTBot'          => array( 'training', 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.1; +https://openai.com/gptbot' ),
			'OAI-SearchBot'   => array( 'ai', 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot' ),
			'ChatGPT-User'    => array( 'ai', 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot' ),
			'ClaudeBot'       => array( 'training', 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)' ),
			'Claude-SearchBot' => array( 'ai', 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-SearchBot/1.0; +Claude-SearchBot@anthropic.com)' ),
			'Claude-User'     => array( 'ai', 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-User/1.0; +Claude-User@anthropic.com)' ),
			'PerplexityBot'   => array( 'ai', 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)' ),
			'Applebot'        => array( 'ai', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/13.1.1 Safari/605.1.15 (Applebot/0.1; +http://www.apple.com/go/applebot)' ),
			'Googlebot'       => array( 'search', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' ),
			'bingbot'         => array( 'search', 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm) Chrome/116.0.1938.76 Safari/537.36' ),
		);
	}

	public static function boot(): void {
		add_filter( 'site_status_tests', array( self::class, 'register' ) );
		add_action( 'wp_ajax_health-check-' . self::TEST, array( self::class, 'ajax' ) );
	}

	/** @param array<string,mixed> $tests Site Health tests. @return array<string,mixed> */
	public static function register( $tests ) {
		$tests['async'][ self::TEST ] = array(
			'label' => __( 'AI search and assistants can read the site', 'baza-helper' ),
			'test'  => self::TEST,
		);

		return $tests;
	}

	/** One request with a User-Agent: the HTTP status, or 0 with the reason. @return array{code:int,note:string} */
	private static function ask( string $url, string $agent ): array {
		$resp = wp_remote_get(
			add_query_arg( 'baza_ai_check', (string) time(), $url ),
			array(
				'timeout'     => 8,
				'redirection' => 3,
				'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ),
				'user-agent'  => $agent,
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return array( 'code' => 0, 'note' => $resp->get_error_message() );
		}

		return array( 'code' => (int) wp_remote_retrieve_response_code( $resp ), 'note' => '' );
	}

	/** What robots.txt of the site says about each crawler: names that have their own "Disallow: /" group. @return array<int,string> */
	private static function robots_blocked(): array {
		$resp = wp_remote_get( home_url( '/robots.txt' ), array( 'timeout' => 8, 'sslverify' => (bool) apply_filters( 'https_local_ssl_verify', false ) ) );

		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			return array();
		}

		$names   = array();
		$current = array();
		$rules   = false;

		foreach ( preg_split( '/\r\n|\r|\n/', (string) wp_remote_retrieve_body( $resp ) ) as $line ) {
			$line = trim( (string) preg_replace( '/#.*/', '', $line ) );

			if ( '' === $line ) {
				continue;
			}

			if ( preg_match( '/^user-agent\s*:\s*(.+)$/i', $line, $m ) ) {
				if ( $rules ) {
					$current = array();
					$rules   = false;
				}

				$current[] = trim( $m[1] );
			} elseif ( preg_match( '/^disallow\s*:\s*\/\s*$/i', $line ) ) {
				$names = array_merge( $names, $current );
				$rules = true;
			} else {
				$rules = true;
			}
		}

		return array_values( array_unique( $names ) );
	}

	/** @return array<string,mixed> The result in the shape Site Health wants. */
	public static function result(): array {
		$url     = home_url( '/' );
		$control = self::ask( $url, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36' );
		$result  = array(
			'label'       => __( 'AI search and assistants can read the site', 'baza-helper' ),
			'status'      => 'good',
			'badge'       => array( 'label' => __( 'Visibility', 'baza-helper' ), 'color' => 'blue' ),
			'description' => '',
			'actions'     => '',
			'test'        => self::TEST,
		);

		if ( $control['code'] < 200 || $control['code'] >= 400 ) {
			$result['status']      = 'recommended';
			$result['label']       = __( 'The crawlers of AI search could not be tried', 'baza-helper' );
			$result['description'] = '<p>' . esc_html__( 'The site did not answer its own home page to an ordinary request, so nothing can be said about the crawlers. This is a problem of its own: the home page is not reachable from the server itself.', 'baza-helper' ) . '</p>';

			return $result;
		}

		$refused = array();
		$robots  = array_map( 'strtolower', self::robots_blocked() );

		foreach ( self::bots() as $name => $bot ) {
			$got = self::ask( $url, $bot[1] );

			if ( in_array( $got['code'], array( 401, 403, 406, 429, 451 ), true ) ) {
				$refused[ $name ] = array( 'kind' => $bot[0], 'code' => $got['code'] );
			}
		}

		$told = array();

		foreach ( self::bots() as $name => $bot ) {
			if ( in_array( strtolower( $name ), $robots, true ) ) {
				$told[] = $name;
			}
		}

		if ( ! $refused ) {
			$result['description'] = '<p>' . esc_html__( 'Each crawler of AI search and of the search engines was asked for the home page with its own User-Agent and none was refused.', 'baza-helper' ) . '</p>';
			$result['description'] .= '<p>' . esc_html__( 'The request starts on the server itself: a firewall may still refuse the real crawlers. If AI answers never mention the site, ask the host.', 'baza-helper' ) . '</p>';

			return $result;
		}

		$lines = array();

		foreach ( $refused as $name => $info ) {
			$lines[] = '<li><code>' . esc_html( $name ) . '</code>: HTTP ' . (int) $info['code'] . '</li>';
		}

		$result['status']      = 'recommended';
		$result['label']       = __( 'Some crawlers of AI search and assistants are refused by the server', 'baza-helper' );
		$result['badge']['color'] = 'orange';
		$result['description'] = '<p>' . esc_html__( 'An ordinary request is answered, but these crawlers get an error when they come with their own User-Agent. A block like this hides the site from the answers of AI search, and robots.txt does not show it:', 'baza-helper' ) . '</p><ul>' . implode( '', $lines ) . '</ul>';

		if ( $told ) {
			$result['description'] .= '<p>' . esc_html( sprintf( /* translators: %s: crawler names. */ __( 'robots.txt asks these not to come: %s. That is your choice and is not the error above.', 'baza-helper' ), implode( ', ', $told ) ) ) . '</p>';
		}

		$result['actions'] = '<p>' . esc_html__( 'Look at what refuses them, in this order: a firewall or "bad bots" rule of the host, the nginx or Apache configuration of the site, a security plugin. Ask the host for the rule that matches the User-Agent and for it to let the crawlers you want through. Training crawlers (GPTBot, CCBot, Bytespider, ClaudeBot) you may keep out on purpose; the ones of AI search (OAI-SearchBot, ChatGPT-User, Claude-SearchBot, Claude-User, PerplexityBot, Applebot) are the ones that send readers.', 'baza-helper' ) . '</p>';

		return $result;
	}

	public static function ajax(): void {
		check_ajax_referer( 'health-check-site-status' );

		if ( ! current_user_can( 'view_site_health_checks' ) ) {
			wp_send_json_error();
		}

		wp_send_json_success( self::result() );
	}
}

AiAccess::boot();
