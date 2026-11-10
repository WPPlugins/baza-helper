<?php
/**
 * External links: what a link that leaves the site gets when the page is built, by rules the owner sets once.
 *
 *  - open in a new tab, and then always with rel="noopener" (and "noreferrer" when asked);
 *  - rel="nofollow" for every external link, or for every one except the trusted domains;
 *  - rel="sponsored" for the paid and affiliate domains and, when asked, for the links that look like affiliate links by their address;
 *  - a CSS class on external links, for styling;
 *  - domains that are "ours" (other addresses of this site, a second domain) count as internal, and domains left alone are not touched.
 *
 * Nothing is saved into the posts: the links are changed in the content on its way to the page (`the_content`, text and block widgets, menus), so
 * changing a rule changes every page at once and turning the tool off brings the old links back. A link can opt out with the attribute
 * `data-baza-links="keep"` or the class `no-external-links`. The tab scans the latest content for the domains the site links to and offers to put each
 * one in a list with one click.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class ExternalLinks {

	public const OPTION = 'baza_helper_external_links';
	private const SCAN  = 'baza_helper_external_links_scan';

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'new_tab'     => 0,
			'noreferrer'  => 0,
			'rel_mode'    => 'none',
			'detect_aff'  => 0,
			'mark'        => 0,
			'in_content'  => 1,
			'in_widgets'  => 1,
			'in_menus'    => 0,
			'own'         => '',
			'trusted'     => '',
			'sponsored'   => '',
			'skip'        => '',
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::defaults() ) : array() );
	}

	/** A list of domains as the text of a field: one per line, lowercase, no scheme, no path, no leading www, a leading dot kept (".gov.ua" is a whole zone). */
	public static function domains( $text ): string {
		$out = array();
		foreach ( preg_split( '/[\s,]+/', is_string( $text ) ? $text : '' ) as $entry ) {
			$entry = strtolower( trim( $entry ) );
			$entry = (string) preg_replace( '~^[a-z][a-z0-9+.-]*://~', '', $entry );
			$entry = (string) preg_replace( '~[/?#].*$~', '', $entry );
			$entry = (string) preg_replace( '~^www\.~', '', $entry );
			if ( '' !== $entry && preg_match( '/^\.?[a-z0-9]([a-z0-9.-]{0,120}[a-z0-9])?$/', $entry ) ) {
				$out[ $entry ] = $entry;
			}
		}
		return implode( "\n", array_slice( array_values( $out ), 0, 200 ) );
	}

	/**
	 * @param mixed $input Posted settings.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();
		foreach ( array( 'new_tab', 'noreferrer', 'detect_aff', 'mark', 'in_content', 'in_widgets', 'in_menus' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}
		$out['rel_mode'] = in_array( $input['rel_mode'] ?? '', array( 'none', 'all', 'unlisted' ), true ) ? (string) $input['rel_mode'] : 'none';
		foreach ( array( 'own', 'trusted', 'sponsored', 'skip' ) as $key ) {
			$out[ $key ] = self::domains( $input[ $key ] ?? '' );
		}
		return $out;
	}

	/** Whether a host is on a list (an exact domain, a subdomain of it, or a whole zone written with a leading dot). */
	public static function listed( string $host, string $list ): bool {
		$host = (string) preg_replace( '~^www\.~', '', strtolower( $host ) );
		foreach ( preg_split( '/\R/', $list ) as $entry ) {
			if ( '' === $entry ) {
				continue;
			}
			if ( '.' === $entry[0] ) {
				if ( substr( $host, -strlen( $entry ) ) === $entry ) {
					return true;
				}
			} elseif ( $host === $entry || substr( $host, -strlen( $entry ) - 1 ) === '.' . $entry ) {
				return true;
			}
		}
		return false;
	}

	/** The host of this site, without www. */
	private static function home_host(): string {
		return (string) preg_replace( '~^www\.~', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	}

	/** The host of an address when it leads away from this site, else ''. @param array<string,mixed> $s Settings. */
	public static function external_host( string $href, array $s ): string {
		$href = trim( $href );
		if ( '' === $href || '#' === $href[0] || preg_match( '~^(?:mailto|tel|sms|javascript|data|whatsapp|viber|tg):~i', $href ) ) {
			return '';
		}
		if ( 0 === strpos( $href, '//' ) ) {
			$href = 'https:' . $href;
		}
		if ( ! preg_match( '~^https?://~i', $href ) ) {
			return '';
		}
		$host = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
		$host = (string) preg_replace( '~^www\.~', '', $host );
		if ( '' === $host || $host === self::home_host() || self::listed( $host, (string) $s['own'] ) ) {
			return '';
		}
		return $host;
	}

	/** Whether an address looks like an affiliate link: an affiliate or referral parameter, a redirect path, a known short link. */
	public static function looks_affiliate( string $href, string $host ): bool {
		if ( preg_match( '/^(?:amzn\.to|amzn\.eu|a\.co|shareasale\.com|go\.skimresources\.com|click\.linksynergy\.com|awin1\.com|tidd\.ly|bit\.ly\/a-|ad\.admitad\.com|ad\.doubleclick\.net|track\.adtraction\.com)$/', $host ) ) {
			return true;
		}
		$query = (string) wp_parse_url( $href, PHP_URL_QUERY );
		if ( preg_match( '/(?:^|&)(?:tag|aff|aff_id|affid|affiliate|affiliate_id|ref_id|partner|partner_id|utm_medium=affiliate|utm_source=affiliate|subid|clickid|irclickid)=/i', $query ) ) {
			return true;
		}
		$path = (string) wp_parse_url( $href, PHP_URL_PATH );
		return 1 === preg_match( '~^/(?:go|out|goto|recommends|refer|visit|link)/~i', $path );
	}

	/**
	 * What one link becomes: the rel tokens to add, whether it opens in a new tab and whether it gets the class.
	 *
	 * @param array<string,mixed> $s Settings.
	 * @return array{rel:array<int,string>,blank:bool,mark:bool}|null null when the link is left as it is.
	 */
	public static function decide( string $href, array $s ): ?array {
		$host = self::external_host( $href, $s );
		if ( '' === $host || self::listed( $host, (string) $s['skip'] ) ) {
			return null;
		}
		$rel = array();
		if ( self::listed( $host, (string) $s['sponsored'] ) || ( $s['detect_aff'] && self::looks_affiliate( $href, $host ) ) ) {
			$rel[] = 'sponsored';
			$rel[] = 'nofollow';
		} elseif ( 'all' === $s['rel_mode'] || ( 'unlisted' === $s['rel_mode'] && ! self::listed( $host, (string) $s['trusted'] ) ) ) {
			$rel[] = 'nofollow';
		}
		$blank = (bool) $s['new_tab'];
		if ( $blank ) {
			$rel[] = 'noopener';
			if ( $s['noreferrer'] ) {
				$rel[] = 'noreferrer';
			}
		}
		return array(
			'rel'   => array_values( array_unique( $rel ) ),
			'blank' => $blank,
			'mark'  => (bool) $s['mark'],
		);
	}

	/** The links of a piece of HTML changed by the rules. @param string $html Markup. */
	public static function process( string $html ): string {
		if ( false === stripos( $html, '<a' ) || false === stripos( $html, 'href' ) ) {
			return $html;
		}
		$s    = self::settings();
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( 'a' ) ) {
			$href = $tags->get_attribute( 'href' );
			if ( ! is_string( $href ) || 'keep' === $tags->get_attribute( 'data-baza-links' ) || $tags->has_class( 'no-external-links' ) ) {
				continue;
			}
			$do = self::decide( $href, $s );
			if ( null === $do ) {
				continue;
			}
			$rel = preg_split( '/\s+/', trim( (string) $tags->get_attribute( 'rel' ) ), -1, PREG_SPLIT_NO_EMPTY );
			$rel = array_values( array_unique( array_merge( (array) $rel, $do['rel'] ) ) );
			if ( $rel ) {
				$tags->set_attribute( 'rel', implode( ' ', $rel ) );
			}
			if ( $do['blank'] && null === $tags->get_attribute( 'target' ) ) {
				$tags->set_attribute( 'target', '_blank' );
			}
			if ( $do['mark'] ) {
				$tags->add_class( 'external-link' );
			}
		}
		return $tags->get_updated_html();
	}

	// ── Where it is applied ───────────────────────────────────────────

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_extlinks_save', array( self::class, 'ajax_save' ) );
		add_action( 'wp_ajax_baza_helper_extlinks_scan', array( self::class, 'ajax_scan' ) );
		add_action( 'wp_ajax_baza_helper_extlinks_assign', array( self::class, 'ajax_assign' ) );
		if ( is_admin() ) {
			return;
		}
		$s = self::settings();
		if ( $s['in_content'] ) {
			add_filter( 'the_content', array( self::class, 'process' ), 40 );
			add_filter( 'the_excerpt', array( self::class, 'process' ), 40 );
		}
		if ( $s['in_widgets'] ) {
			add_filter( 'widget_text_content', array( self::class, 'process' ), 40 );
			add_filter( 'widget_block_content', array( self::class, 'process' ), 40 );
		}
		if ( $s['in_menus'] ) {
			add_filter( 'nav_menu_link_attributes', array( self::class, 'menu_link' ), 40 );
		}
	}

	/**
	 * A menu link (its attributes as WordPress builds them).
	 *
	 * @param array<string,string> $atts Attributes.
	 * @return array<string,string>
	 */
	public static function menu_link( $atts ): array {
		$atts = (array) $atts;
		$do   = isset( $atts['href'] ) ? self::decide( (string) $atts['href'], self::settings() ) : null;
		if ( null === $do ) {
			return $atts;
		}
		$rel = preg_split( '/\s+/', trim( (string) ( $atts['rel'] ?? '' ) ), -1, PREG_SPLIT_NO_EMPTY );
		$rel = array_values( array_unique( array_merge( (array) $rel, $do['rel'] ) ) );
		if ( $rel ) {
			$atts['rel'] = implode( ' ', $rel );
		}
		if ( $do['blank'] && empty( $atts['target'] ) ) {
			$atts['target'] = '_blank';
		}
		return $atts;
	}

	// ── Ajax ──────────────────────────────────────────────────────────

	private static function authorize(): void {
		if ( ! Access::can() || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	public static function ajax_save(): void {
		self::authorize();
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_external_links' ) ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize(); sanitize() makes every value safe.
		delete_transient( self::SCAN );
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	/**
	 * The domains the latest content links to: [domain, links, pages, state] sorted by links. The scan reads the content of up to 400 of the latest
	 * published posts and pages (the text as saved, not rendered) and is kept for ten minutes.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function scan(): array {
		$cached = get_transient( self::SCAN );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$s      = self::settings();
		$ids    = get_posts(
			array(
				'post_type'        => array( 'post', 'page' ),
				'post_status'      => 'publish',
				'posts_per_page'   => 400,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'no_found_rows'    => true,
			)
		);
		$counts = array();
		foreach ( $ids as $id ) {
			$content = (string) get_post_field( 'post_content', $id );
			if ( false === stripos( $content, 'href' ) ) {
				continue;
			}
			$tags = new \WP_HTML_Tag_Processor( $content );
			$seen = array();
			while ( $tags->next_tag( 'a' ) ) {
				$href = $tags->get_attribute( 'href' );
				$host = is_string( $href ) ? self::external_host( $href, $s ) : '';
				if ( '' === $host ) {
					continue;
				}
				$counts[ $host ]['links'] = ( $counts[ $host ]['links'] ?? 0 ) + 1;
				$seen[ $host ]            = true;
			}
			foreach ( array_keys( $seen ) as $host ) {
				$counts[ $host ]['pages'] = ( $counts[ $host ]['pages'] ?? 0 ) + 1;
			}
		}
		uasort( $counts, static fn( $a, $b ) => $b['links'] <=> $a['links'] );
		$out = array();
		foreach ( array_slice( $counts, 0, 60, true ) as $host => $row ) {
			$state = 'none';
			if ( self::listed( $host, (string) $s['skip'] ) ) {
				$state = 'skip';
			} elseif ( self::listed( $host, (string) $s['sponsored'] ) ) {
				$state = 'sponsored';
			} elseif ( self::listed( $host, (string) $s['trusted'] ) ) {
				$state = 'trusted';
			}
			$out[] = array( 'domain' => (string) $host, 'links' => (int) $row['links'], 'pages' => (int) ( $row['pages'] ?? 0 ), 'state' => $state );
		}
		set_transient( self::SCAN, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	public static function ajax_scan(): void {
		self::authorize();
		if ( ! empty( $_POST['fresh'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
			delete_transient( self::SCAN );
		}
		wp_send_json_success( array( 'domains' => self::scan() ) );
	}

	/** One click in the scan: a domain goes to a list (own site, trusted, paid or affiliate, left alone) and leaves the others. */
	public static function ajax_assign(): void {
		self::authorize();
		$domain = self::domains( isset( $_POST['domain'] ) ? sanitize_text_field( wp_unslash( $_POST['domain'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		$to     = isset( $_POST['to'] ) ? sanitize_key( wp_unslash( $_POST['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		$lists  = array( 'own', 'trusted', 'sponsored', 'skip' );
		if ( '' === $domain || ! in_array( $to, array_merge( $lists, array( 'none' ) ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose a domain and a list.', 'baza-helper' ) ), 400 );
		}
		$s = self::settings();
		foreach ( $lists as $list ) {
			$items = array_diff( preg_split( '/\R/', (string) $s[ $list ] ), array( $domain, '' ) );
			if ( $list === $to ) {
				$items[] = $domain;
			}
			$s[ $list ] = implode( "\n", $items );
		}
		update_option( self::OPTION, self::sanitize( $s ), true );
		delete_transient( self::SCAN );
		wp_send_json_success( array( 'message' => __( 'Saved.', 'baza-helper' ), 'domains' => self::scan() ) );
	}
}

ExternalLinks::boot();
