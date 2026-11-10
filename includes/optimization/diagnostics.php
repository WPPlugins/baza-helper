<?php
namespace BazaHelper\Optimization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Actual response/asset checks. Browser metrics must come from a real Lighthouse report. */
final class Diagnostics {
	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_performance_probe', array( self::class, 'probe' ) );
		add_action( 'wp_ajax_baza_helper_performance_import', array( self::class, 'import' ) );
	}
	private static function authorize(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}check_ajax_referer( 'baza_helper_settings_save', 'nonce' );}
	private static function own_url( string $url ): bool {
		$base   = wp_parse_url( home_url( '/' ) );
		$parsed = wp_parse_url( $url );
		return is_array( $parsed ) && in_array( $parsed['scheme'] ?? '', array( 'http', 'https' ), true ) && strtolower( $parsed['host'] ?? '' ) === strtolower( $base['host'] ?? '' ) && ( $parsed['port'] ?? null ) === ( $base['port'] ?? null ) && ! isset( $parsed['user'] ) && ! isset( $parsed['pass'] );
	}
	public static function inspect( string $html ): array {
		$processor   = new \WP_HTML_Tag_Processor( $html );
		$images      = 0;
		$unsized     = 0;
		$description = false;
		$canonical   = 0;
		$blocking    = 0;
		$assets      = array();
		$count       = 0;
		while ( $count++ < 10000 && $processor->next_tag() ) {
			$tag = $processor->get_tag();
			if ( $tag === 'IMG' ) {
				++$images;
				if ( ! $processor->get_attribute( 'width' ) || ! $processor->get_attribute( 'height' ) ) {
					++$unsized;}
			}
			if ( $tag === 'META' && strtolower( (string) $processor->get_attribute( 'name' ) ) === 'description' && trim( (string) $processor->get_attribute( 'content' ) ) !== '' ) {
				$description = true;}
			if ( $tag === 'LINK' ) {
				$rel = $processor->get_attribute( 'rel' );
				if ( $rel === 'canonical' ) {
					++$canonical;}
				// A stylesheet that is not for print and has no onload swap holds the first paint back until it arrives.
				if ( $rel === 'stylesheet' && ! in_array( strtolower( (string) $processor->get_attribute( 'media' ) ), array( 'print', 'none' ), true ) && null === $processor->get_attribute( 'onload' ) ) {
					++$blocking;}
				if ( $rel === 'stylesheet' && count( $assets ) < 24 ) {
					$assets[] = array(
						'type'   => 'css',
						'handle' => preg_replace( '/-css$/', '', (string) $processor->get_attribute( 'id' ) ),
						'url'    => (string) $processor->get_attribute( 'href' ),
					);}
			}
			if ( $tag === 'SCRIPT' && $processor->get_attribute( 'src' ) && count( $assets ) < 24 ) {
				$assets[] = array(
					'type'   => 'js',
					'handle' => preg_replace( '/-js$/', '', (string) $processor->get_attribute( 'id' ) ),
					'url'    => (string) $processor->get_attribute( 'src' ),
				);}
		}
		return array(
			'checks' => array(
				array(
					'status' => $description ? 'PASS' : 'WARNING',
					'title'  => __( 'Meta description', 'baza-helper' ),
					'detail' => $description ? __( 'A description is present.', 'baza-helper' ) : __( 'Enter the description in the page SEO metabox. Marketing copy is never generated automatically.', 'baza-helper' ),
				),
				array(
					'status' => $canonical === 1 ? 'PASS' : 'WARNING',
					'title'  => __( 'Canonical ownership', 'baza-helper' ),
					/* translators: placeholder values (names, counts, URLs). */
					'detail' => sprintf( __( 'Canonical tags detected: %d. Use one SEO owner.', 'baza-helper' ), $canonical ),
				),
				array(
					'status' => $blocking > 6 ? 'WARNING' : 'PASS',
					'title'  => __( 'Render-blocking stylesheets', 'baza-helper' ),
					/* translators: %d: number of stylesheets. */
					'detail' => sprintf( _n( '%d stylesheet holds the first paint back.', '%d stylesheets hold the first paint back.', $blocking, 'baza-helper' ), $blocking )
						. ( $blocking > 6 ? ' ' . ( Config::get()['combine_css'] ? __( 'Combine local CSS is on: generate Critical CSS and defer the rest.', 'baza-helper' ) : __( 'Turn on Combine local CSS in Cache & Optimization to load them as one file, then generate Critical CSS and defer the rest.', 'baza-helper' ) ) : '' ),
				),
				array(
					'status' => $unsized ? 'WARNING' : 'PASS',
					'title'  => __( 'Image dimensions', 'baza-helper' ),
					/* translators: placeholder values (names, counts, URLs). */
					'detail' => sprintf( __( 'Images: %1$d. Without both dimensions: %2$d. Local raster dimensions can be filled automatically; SVG and external media need explicit dimensions.', 'baza-helper' ), $images, $unsized ),
				),
				array(
					'status' => $count > 1500 ? 'WARNING' : 'INFO',
					'title'  => __( 'Server HTML size', 'baza-helper' ),
					/* translators: placeholder values (names, counts, URLs). */
					'detail' => sprintf( __( 'HTML elements scanned: %d. Dynamic widgets may change the rendered DOM; verify with a browser audit.', 'baza-helper' ), min( $count, 10000 ) ),
				),
			),
			'assets' => $assets,
		);
	}
	public static function probe(): void {
		self::authorize();
		$url  = esc_url_raw( wp_unslash( $_POST['url'] ?? home_url( '/' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller, or read-only navigation state.
		$path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		if ( ! self::own_url( $url ) || wp_parse_url( $url, PHP_URL_QUERY ) || preg_match( '~/(?:wp-admin|wp-json|account|my-account|checkout|cart)(?:/|$)~i', $path ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose a public URL on this site without query parameters.', 'baza-helper' ) ), 400 );}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => 12,
				'redirection'         => 0,
				'limit_response_size' => 1048576,
			)
		);
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
			wp_send_json_error( array( 'message' => is_wp_error( $response ) ? $response->get_error_message() : __( 'The diagnostic URL must return HTTP 200 without a redirect.', 'baza-helper' ) ), 400 );}
		$result  = self::inspect( wp_remote_retrieve_body( $response ) );
		$checked = 0;
		foreach ( $result['assets']as&$asset ) {
			if ( $checked >= 6 || ! self::own_url( $asset['url'] ) || ! preg_match( '/\.(css|js)$/i', (string) wp_parse_url( $asset['url'], PHP_URL_PATH ) ) ) {
				continue;}
			++$checked;
			$headers = wp_remote_head(
				$asset['url'],
				array(
					'timeout'     => 3,
					'redirection' => 0,
				)
			);
			if ( is_wp_error( $headers ) ) {
				$asset['cache'] = 'unverified';
				continue;}
			$control            = (string) wp_remote_retrieve_header( $headers, 'cache-control' );
			$age                = preg_match( '/max-age\s*=\s*(\d+)/i', $control, $match ) ? (int) $match[1] : 0;
			$asset['cache']     = $age >= 86400 ? 'PASS' : 'WARNING';
			$asset['cache_age'] = $age;
		}unset( $asset );
		$result['url'] = $url;
		wp_send_json_success( $result );
	}
	public static function import(): void {
		self::authorize();
		$file = \BazaHelper\Request::file( 'report' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller, or read-only navigation state.
		if ( empty( $file['tmp_name'] ) || ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK || ( $file['size'] ?? 0 ) > 10485760 ) {
			wp_send_json_error( array( 'message' => __( 'Choose a Lighthouse JSON report up to 10 MB.', 'baza-helper' ) ), 400 );}
		$json   = json_decode( (string) baza_helper_read_file( $file['tmp_name'] ), true, 40 );
		$report = $json['lighthouseResult'] ?? $json;
		if ( ! is_array( $report ) || ! is_array( $report['audits'] ?? null ) || ! is_array( $report['categories'] ?? null ) || ! is_string( $report['finalDisplayedUrl'] ?? $report['finalUrl'] ?? null ) || ! self::own_url( $report['finalDisplayedUrl'] ?? $report['finalUrl'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => __( 'The report must belong to this site and contain Lighthouse audits.', 'baza-helper' ) ), 400 );}
		$out = array(
			'url'     => esc_url_raw( $report['finalDisplayedUrl'] ?? $report['finalUrl'] ),
			'date'    => sanitize_text_field( $report['fetchTime'] ?? '' ),
			'mode'    => sanitize_key( $report['configSettings']['formFactor'] ?? '' ),
			'checks'  => array(),
			'metrics' => array(),
			'unused'  => array(),
			'unused_js' => array(),
		);
		// The stylesheets the page does not use (for the advisor): the address and how much of the file is unused.
		foreach ( array_slice( (array) ( $report['audits']['unused-css-rules']['details']['items'] ?? array() ), 0, 20 ) as $row ) {
			if ( is_array( $row ) && ! empty( $row['url'] ) ) {
				$out['unused'][] = array(
					'url'     => esc_url_raw( (string) $row['url'] ),
					'percent' => round( (float) ( $row['wastedPercent'] ?? 0 ) ),
					'bytes'   => (int) ( $row['wastedBytes'] ?? 0 ),
				);
			}
		}
		// The scripts the page hardly uses (for the advisor): the address, how much of the file is unused and how many bytes.
		foreach ( array_slice( (array) ( $report['audits']['unused-javascript']['details']['items'] ?? array() ), 0, 20 ) as $row ) {
			if ( is_array( $row ) && ! empty( $row['url'] ) ) {
				$out['unused_js'][] = array(
					'url'     => esc_url_raw( (string) $row['url'] ),
					'percent' => round( (float) ( $row['wastedPercent'] ?? 0 ) ),
					'bytes'   => (int) ( $row['wastedBytes'] ?? 0 ),
				);
			}
		}
		foreach ( array( 'first-contentful-paint', 'largest-contentful-paint', 'total-blocking-time', 'cumulative-layout-shift', 'speed-index' )as$key ) {
			if ( isset( $report['audits'][ $key ]['displayValue'] ) ) {
				$out['metrics'][ $key ] = sanitize_text_field( $report['audits'][ $key ]['displayValue'] );}
		}
		foreach ( array_slice( $report['audits'], 0, 300, true )as$id => $audit ) {
			if ( ! is_array( $audit ) ) {
				continue;}
			if ( ( $audit['score'] ?? null ) === null || ( $audit['score'] ?? 1 ) >= 1 || ( $audit['scoreDisplayMode'] ?? '' ) === 'notApplicable' ) {
				continue;}
			$out['checks'][] = array(
				'id'     => sanitize_key( $id ),
				'status' => 'WARNING',
				'title'  => sanitize_text_field( $audit['title'] ?? $id ),
				'detail' => trim( sanitize_text_field( $audit['displayValue'] ?? '' ) . ' ' . self::facts( (string) $id, $audit ) ),
				'guide'  => self::guidance( $id ),
			);
		}
		update_option( 'baza_helper_lighthouse_report', $out, false );
		wp_send_json_success( $out );
	}
	/** The facts of an audit in a line: the phases, the heaviest files, the elements. */
	private static function facts( string $id, array $audit ): string {
		$details = is_array( $audit['details'] ?? null ) ? $audit['details'] : array();
		$items   = is_array( $details['items'] ?? null ) ? $details['items'] : array();
		$name    = static function ( $url ): string {
			$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
			return '' !== $path ? basename( $path ) : (string) $url;
		};
		$out = array();
		if ( strpos( $id, 'lcp-breakdown' ) !== false ) {
			foreach ( $items as $table ) {
				foreach ( is_array( $table['items'] ?? null ) ? $table['items'] : array() as $row ) {
					if ( isset( $row['label'], $row['duration'] ) ) {
						$out[] = sanitize_text_field( (string) $row['label'] ) . ' ' . baza_helper_number( (float) $row['duration'] ) . ' ms';
					}
				}
			}
			return implode( ', ', array_slice( $out, 0, 4 ) );
		}
		if ( strpos( $id, 'document-latency' ) !== false ) {
			foreach ( $items as $check ) {
				if ( is_array( $check ) && isset( $check['label'] ) && empty( $check['value'] ) ) {
					$out[] = sanitize_text_field( (string) $check['label'] );
				}
			}
			return implode( ', ', array_slice( $out, 0, 3 ) );
		}
		if ( strpos( $id, 'forced-reflow' ) !== false ) {
			foreach ( $items as $table ) {
				foreach ( is_array( $table['items'] ?? null ) ? $table['items'] : array() as $row ) {
					$url = (string) ( $row['source']['url'] ?? '' );
					if ( '' !== $url ) {
						$out[] = $name( $url ) . ( isset( $row['reflowTime'] ) ? ' (' . round( (float) $row['reflowTime'] ) . ' ms)' : '' );
					}
				}
			}
			return implode( ', ', array_slice( array_unique( $out ), 0, 3 ) );
		}
		foreach ( $items as $row ) {
			if ( ! is_array( $row ) ) {
				continue; }
			$url = (string) ( $row['url'] ?? ( $row['node']['nodeLabel'] ?? '' ) );
			if ( '' === $url && isset( $row['node']['snippet'] ) ) {
				$url = (string) $row['node']['snippet']; }
			if ( '' === $url ) {
				continue; }
			$size = (float) ( $row['wastedBytes'] ?? $row['totalBytes'] ?? 0 );
			if ( isset( $row['responseTime'] ) ) {
				$out[] = baza_helper_number( round( (float) $row['responseTime'] ) ) . ' ms';
				break; }
			$ms   = (float) ( $row['wastedMs'] ?? 0 );
			$out[] = sanitize_text_field( 0 === strpos( $url, 'http' ) ? $name( $url ) : $url ) . ( $size ? ' (' . size_format( $size ) . ')' : ( $ms ? ' (' . round( $ms ) . ' ms)' : '' ) );
			if ( count( $out ) >= 4 ) {
				break; }
		}
		return implode( ', ', $out );
	}
	public static function guidance( string $id ): string {
		if ( strpos( $id, 'server-response' ) !== false || strpos( $id, 'document-latency' ) !== false ) {
			return __( 'The page itself arrives late. Turn on the page cache and the static file delivery in Cache & Optimization and run the check again; if the saved file is already served, the delay is the host (PHP, database, CDN miss).', 'baza-helper' );}
		if ( strpos( $id, 'lcp-breakdown' ) !== false || strpos( $id, 'largest-contentful-paint' ) !== false ) {
			return __( 'Read the phases: a long time to first byte is the server (page cache), a long render delay is what blocks the first paint (scripts and styles in the head, fonts), a long load delay is the picture (preload the largest picture).', 'baza-helper' );}
		if ( strpos( $id, 'unused-css' ) !== false ) {
			return __( 'Unload the stylesheet of a plugin or builder module on the pages that do not use it (Scripts and styles), or let Critical CSS carry the first screen and defer the rest.', 'baza-helper' );}
		if ( strpos( $id, 'forced-reflow' ) !== false ) {
			return __( 'A script reads sizes right after changing the page, which makes the browser lay it out twice. It comes from the script named above (theme or plugin); report it to its author, or defer that script.', 'baza-helper' );}
		if ( strpos( $id, 'mainthread' ) !== false || strpos( $id, 'bootup' ) !== false || strpos( $id, 'dom-size' ) !== false || strpos( $id, 'third-party' ) !== false ) {
			return __( 'Too much work for the phone: defer builder scripts, unload what a page does not use, and keep the page lighter. Style and layout work is mostly the size of the page and its styles.', 'baza-helper' );}
		if ( strpos( $id, 'network-dependency' ) !== false ) {
			return __( 'Long chains of requests delay the first paint: combine local CSS, preload the key font and the largest picture, and keep third-party scripts out of the chain.', 'baza-helper' );}
		if ( strpos( $id, 'color-contrast' ) !== false || strpos( $id, 'aria' ) !== false || strpos( $id, 'label' ) !== false || strpos( $id, 'heading' ) !== false || strpos( $id, 'link-name' ) !== false || strpos( $id, 'button-name' ) !== false ) {
			return __( 'Accessibility comes from the markup and colours of the theme or the builder: the elements are listed in the report. Change the colours or attributes there; the plugin only fixes ARIA mistakes (the aria fix option).', 'baza-helper' );}
		if ( strpos( $id, 'cache' ) !== false ) {
			return __( 'Check static-file Cache-Control on the web server or CDN. Page caching and browser asset caching are separate.', 'baza-helper' );}
		if ( strpos( $id, 'image' ) !== false ) {
			return __( 'Use the image generator, responsive sources and explicit dimensions. Preserve intentional hero loading priority.', 'baza-helper' );}
		if ( strpos( $id, 'font' ) !== false ) {
			return __( 'Use font-display and preload only the fonts needed above the fold.', 'baza-helper' );}
		if ( strpos( $id, 'render-blocking' ) !== false ) {
			return __( 'Scripts: turn on Defer builder scripts (Elementor and its add-ons) in Cache & Optimization. Styles: Combine local CSS, then Critical CSS and deferring the rest. Test the page after each switch.', 'baza-helper' );}
		if ( strpos( $id, 'css' ) !== false ) {
			return __( 'Review stylesheet handles. Defer only selected styles after supplying and testing critical CSS.', 'baza-helper' );}
		if ( strpos( $id, 'javascript' ) !== false ) {
			return __( 'Review script ownership and dependencies before deferring or removing code. Do not remove booking dependencies automatically.', 'baza-helper' );}
		if ( strpos( $id, 'meta-description' ) !== false ) {
			return __( 'Enter the description in the page SEO metabox. Marketing copy is never generated automatically.', 'baza-helper' );}
		if ( strpos( $id, 'paste' ) !== false ) {
			return __( 'Enable native paste compatibility and test form masks without submitting real bookings.', 'baza-helper' );}
		return __( 'This finding requires a rendered-page review. Technical optimization must not silently change labels, colors or website content.', 'baza-helper' );
	}
	public static function render(): void {
		// The site-icon tool may be switched off: its class is then not there, and the plain home address is used.
		$url = class_exists( '\BazaHelper\SiteIdentity\Manager' ) ? \BazaHelper\SiteIdentity\Manager::public_url( home_url( '/' ) ) : home_url( '/' );
		echo '<div class="baza-helper-ui-card" id="baza-helper-performance-diagnostics"><h3>' . esc_html__( 'Performance diagnostics', 'baza-helper' ) . '</h3><p class="description">' . esc_html__( 'Run lightweight server HTML and asset-header checks, or import a real Lighthouse JSON report. No synthetic performance or SEO score is calculated.', 'baza-helper' ) . '</p><div class="baza-helper-fields"><div class="baza-helper-field"><label for="baza-helper-performance-url">' . esc_html__( 'Public page URL', 'baza-helper' ) . '</label><div class="baza-helper-field-input"><input type="url" id="baza-helper-performance-url" value="' . esc_url( $url ) . '"></div></div><div class="baza-helper-field"><label id="baza-helper-performance-report-label">' . esc_html__( 'Lighthouse report', 'baza-helper' ) . '</label><div class="baza-helper-field-input"><div class="baza-helper-drop" id="baza-helper-performance-drop" tabindex="0" role="button" aria-labelledby="baza-helper-performance-report-label"><strong>' . esc_html__( 'Drop a Lighthouse report here', 'baza-helper' ) . '</strong><span>' . esc_html__( 'or click to choose the JSON file. Optional: it shows the real results of Lighthouse here.', 'baza-helper' ) . '</span><input type="file" class="baza-helper-file-input" id="baza-helper-performance-report" accept="application/json,.json" hidden></div></div></div></div><div class="baza-helper-image-actions"><button type="button" class="bbc-button" id="baza-helper-performance-probe">' . esc_html__( 'Check page and asset headers', 'baza-helper' ) . '</button><a class="bbc-button" href="' . esc_url( 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( $url ) ) . '" target="_blank" rel="noopener noreferrer">PageSpeed Insights</a><span id="baza-helper-performance-status" class="baza-helper-action-note" role="status"></span></div><div id="baza-helper-performance-results" hidden></div>';
		echo '</div>';
	}
}
