<?php
/**
 * Third-party report: the other servers a page talks to (scripts, stylesheets, frames, pictures), counted by host and named by what they are.
 *
 * Every other host is a new connection (DNS, TLS) before it can serve one byte, and a script from it can take over the main thread. The speed advisor
 * lists the hosts with a count and a kind, so the owner sees at a glance what a page really loads.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Optimization;

defined( 'ABSPATH' ) || exit;

final class ThirdParty {

	/** @return array<string,string> kind => pattern of hosts */
	private static function kinds(): array {
		return array(
			'analytics' => '/(?:^|\.)(?:google-analytics\.com|googletagmanager\.com|analytics\.google\.com|clarity\.ms|hotjar\.com|hotjar\.io|plausible\.io|mc\.yandex\.ru|matomo\.cloud|segment\.com|mixpanel\.com|fullstory\.com|heapanalytics\.com)$/',
			'ads'       => '/(?:^|\.)(?:doubleclick\.net|googlesyndication\.com|googleadservices\.com|adservice\.google\.com|taboola\.com|outbrain\.com|criteo\.com|adnxs\.com)$/',
			'social'    => '/(?:^|\.)(?:connect\.facebook\.net|facebook\.net|platform\.twitter\.com|twitter\.com|instagram\.com|tiktok\.com|linkedin\.com|pinterest\.com|snap\.licdn\.com)$/',
			'chat'      => '/(?:^|\.)(?:tawk\.to|intercom\.io|intercomcdn\.com|crisp\.chat|tidio\.co|livechatinc\.com|jivosite\.com|drift\.com|hs-scripts\.com|hubspot\.com|zdassets\.com|freshchat\.com|usercentrics\.eu)$/',
			'video'     => '/(?:^|\.)(?:youtube\.com|youtube-nocookie\.com|ytimg\.com|vimeo\.com|vimeocdn\.com|wistia\.com|wistia\.net)$/',
			'maps'      => '/(?:^|\.)(?:maps\.googleapis\.com|maps\.google\.com|maps\.gstatic\.com|mapbox\.com|openstreetmap\.org)$/',
			'fonts'     => '/(?:^|\.)(?:fonts\.googleapis\.com|fonts\.gstatic\.com|use\.typekit\.net|fast\.fonts\.net|use\.fontawesome\.com|kit\.fontawesome\.com)$/',
			'payments'  => '/(?:^|\.)(?:js\.stripe\.com|stripe\.com|paypal\.com|paypalobjects\.com|paddle\.com|klarna\.com|liqpay\.ua|wayforpay\.com)$/',
			'library'   => '/(?:^|\.)cdn[a-z0-9-]*\./',
			'consent'   => '/(?:^|\.)(?:cookiebot\.com|cookielaw\.org|onetrust\.com|osano\.com|iubenda\.com|termly\.io)$/',
		);
	}

	/**
	 * The hosts a page loads from other servers, the most used first.
	 *
	 * @param string $html The page.
	 * @return array<int,array{host:string,count:int,kind:string}>
	 */
	public static function scan( string $html ): array {
		$home  = (string) preg_replace( '~^www\.~', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$count = array();
		if ( preg_match_all( '/<(?:script|link|iframe|img|source|video|audio)\b[^>]*\s(?:src|href|data-src)\s*=\s*["\']((?:https?:)?\/\/[^"\']+)["\']/i', $html, $found ) ) {
			foreach ( $found[1] as $url ) {
				$host = strtolower( (string) wp_parse_url( 0 === strpos( $url, '//' ) ? 'https:' . $url : $url, PHP_URL_HOST ) );
				$host = (string) preg_replace( '~^www\.~', '', $host );
				if ( '' === $host || $host === $home || '.' . $home === substr( $host, -strlen( $home ) - 1 ) ) {
					continue;
				}
				$count[ $host ] = ( $count[ $host ] ?? 0 ) + 1;
			}
		}
		arsort( $count );
		$out = array();
		foreach ( array_slice( $count, 0, 12, true ) as $host => $n ) {
			$out[] = array( 'host' => (string) $host, 'count' => (int) $n, 'kind' => self::kind( (string) $host ) );
		}
		return $out;
	}

	/** What a host is: a key of kinds(), or 'other'. */
	public static function kind( string $host ): string {
		foreach ( self::kinds() as $kind => $pattern ) {
			if ( preg_match( $pattern, $host ) ) {
				return $kind;
			}
		}
		return 'other';
	}

	/** The kinds as words, for the report. @return array<string,string> */
	public static function names(): array {
		return array(
			'analytics' => __( 'analytics', 'baza-helper' ),
			'ads'       => __( 'ads', 'baza-helper' ),
			'social'    => __( 'social', 'baza-helper' ),
			'chat'      => __( 'chat or marketing', 'baza-helper' ),
			'video'     => __( 'video', 'baza-helper' ),
			'maps'      => __( 'maps', 'baza-helper' ),
			'fonts'     => __( 'fonts', 'baza-helper' ),
			'payments'  => __( 'payments', 'baza-helper' ),
			'library'   => __( 'script library', 'baza-helper' ),
			'consent'   => __( 'consent banner', 'baza-helper' ),
			'other'     => __( 'other', 'baza-helper' ),
		);
	}
}
