<?php
/**
 * Call to action: a floating contact button (a phone) that opens the ways to reach the business - a call, messengers, social networks.
 *
 * Look and place are settings like the cookie banner's (position, size, colours), the button can idle with an animation, react to the
 * pointer with another, and the list opens in four styles. With a pointer the list opens on hover or click; on a touch screen there is no
 * hover, so a tap either calls straight away or opens the list - a setting.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

use BazaHelper\Cta\Icons;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/icons.php';

final class Cta {

	public const OPTION = 'baza_helper_cta';

	public const IDLE   = array( 'none', 'pulse', 'ring', 'wave', 'bounce', 'glow', 'swing' );
	public const HOVER  = array( 'none', 'grow', 'rotate', 'shake', 'jelly' );
	public const OPENED = array( 'stack', 'fan', 'spread', 'pop' );
	public const GLYPHS = array( 'phone', 'phone-ring', 'chat', 'headset' );

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'phone'       => '',
			'on_click'    => 'open',
			'hover_open'  => 1,
			'position'    => 'right',
			'offset_x'    => 24,
			'offset_y'    => 24,
			'size'        => 60,
			'shape'       => 'circle',
			'glyph'       => 'phone',
			'idle'        => 'pulse',
			'hover'       => 'grow',
			'opened'      => 'stack',
			'show_labels' => 1,
			'brand'       => 1,
			'color_bg'    => '#ffe050',
			'color_icon'  => '#111111',
			'color_panel' => '#ffffff',
			'color_text'  => '#111111',
			'color_ring'  => '',
			'shadow'      => 1,
			'devices'     => 'all',
			'delay'       => 0,
			'hide_ids'    => '',
			'z_index'     => 99990,
			'tooltip'     => '',
			'channels'    => array(),
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/** The address a typed value stands for on a network ('' when there is nothing to open). */
	public static function address( string $network, string $value ): string {
		$net   = Icons::networks()[ $network ] ?? null;
		$value = trim( $value );
		if ( ! $net || '' === $value ) {
			return '';
		}
		// A full address (or any scheme) is used as typed.
		if ( preg_match( '#^([a-z][a-z0-9+.\-]*:)#i', $value ) ) {
			return $value;
		}
		$digits = preg_replace( '/\D+/', '', $value );
		// A YouTube handle keeps its @ (youtube.com/@name); on the other networks the @ is only decoration.
		$handle = 'youtube' === $network ? ltrim( $value, '/' ) : ltrim( $value, '@/' );
		if ( false !== strpos( (string) $net['template'], '{d}' ) && '' === $digits ) {
			return '';
		}
		$url = strtr( (string) $net['template'], array( '{v}' => $value, '{d}' => (string) $digits, '{h}' => str_replace( '%40', '@', rawurlencode( $handle ) ) ) );
		// "www.example.com/page" with no scheme.
		if ( '{v}' === $net['template'] && preg_match( '#^[\w\-]+(\.[\w\-]+)+(/.*)?$#', $value ) ) {
			return 'https://' . $value;
		}
		return $url;
	}

	/**
	 * @param mixed $input Posted settings.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$d     = self::defaults();
		$pick  = static fn( $v, array $allowed, string $fallback ) => in_array( $v, $allowed, true ) ? $v : $fallback;
		$int   = static fn( $v, int $min, int $max, int $fallback ): int => max( $min, min( $max, is_numeric( $v ) ? (int) $v : $fallback ) );
		$color = static fn( $v, string $fallback ): string => (string) ( sanitize_hex_color( (string) $v ) ?: $fallback );

		$networks = Icons::networks();
		$channels = array();
		foreach ( array_slice( (array) ( $input['channels'] ?? array() ), 0, 40 ) as $row ) {
			if ( ! is_array( $row ) || ! isset( $networks[ $row['network'] ?? '' ] ) ) {
				continue;
			}
			$value = trim( sanitize_text_field( (string) ( $row['value'] ?? '' ) ) );
			if ( '' === $value ) {
				continue;
			}
			$channels[] = array(
				'network' => (string) $row['network'],
				'value'   => $value,
				'label'   => sanitize_text_field( (string) ( $row['label'] ?? '' ) ),
			);
		}

		return array(
			'phone'       => preg_replace( '/[^0-9+\-\s()]/', '', (string) ( $input['phone'] ?? '' ) ),
			'on_click'    => $pick( $input['on_click'] ?? '', array( 'open', 'call' ), 'open' ),
			'hover_open'  => empty( $input['hover_open'] ) ? 0 : 1,
			'position'    => $pick( $input['position'] ?? '', array( 'left', 'right' ), 'right' ),
			'offset_x'    => $int( $input['offset_x'] ?? null, 0, 400, (int) $d['offset_x'] ),
			'offset_y'    => $int( $input['offset_y'] ?? null, 0, 400, (int) $d['offset_y'] ),
			'size'        => $int( $input['size'] ?? null, 40, 96, (int) $d['size'] ),
			'shape'       => $pick( $input['shape'] ?? '', array( 'circle', 'rounded' ), 'circle' ),
			'glyph'       => $pick( $input['glyph'] ?? '', self::GLYPHS, 'phone' ),
			'idle'        => $pick( $input['idle'] ?? '', self::IDLE, 'pulse' ),
			'hover'       => $pick( $input['hover'] ?? '', self::HOVER, 'grow' ),
			'opened'      => $pick( $input['opened'] ?? '', self::OPENED, 'stack' ),
			'show_labels' => empty( $input['show_labels'] ) ? 0 : 1,
			'brand'       => empty( $input['brand'] ) ? 0 : 1,
			'color_bg'    => $color( $input['color_bg'] ?? '', (string) $d['color_bg'] ),
			'color_icon'  => $color( $input['color_icon'] ?? '', (string) $d['color_icon'] ),
			'color_panel' => $color( $input['color_panel'] ?? '', (string) $d['color_panel'] ),
			'color_text'  => $color( $input['color_text'] ?? '', (string) $d['color_text'] ),
			'color_ring'  => $color( $input['color_ring'] ?? '', '' ),
			'shadow'      => empty( $input['shadow'] ) ? 0 : 1,
			'devices'     => $pick( $input['devices'] ?? '', array( 'all', 'mobile', 'desktop' ), 'all' ),
			'delay'       => $int( $input['delay'] ?? null, 0, 60, 0 ),
			'hide_ids'    => implode( ', ', array_unique( array_filter( array_map( 'absint', preg_split( '/[\s,;]+/', (string) ( $input['hide_ids'] ?? '' ) ) ?: array() ) ) ) ),
			'z_index'     => $int( $input['z_index'] ?? null, 1, 2147483000, (int) $d['z_index'] ),
			'tooltip'     => sanitize_text_field( (string) ( $input['tooltip'] ?? '' ) ),
			'channels'    => $channels,
		);
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_cta_save', array( self::class, 'ajax_save' ) );
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_footer', array( self::class, 'render' ), 20 );
	}

	/** Whether the button is printed on this page (what depends on the device is decided by the stylesheet). */
	private static function active(): bool {
		$s = self::settings();
		if ( '' === trim( (string) $s['phone'] ) && ! $s['channels'] ) {
			return false;
		}
		if ( is_singular() && in_array( get_queried_object_id(), array_map( 'intval', preg_split( '/[\s,;]+/', (string) $s['hide_ids'] ) ?: array() ), true ) ) {
			return false;
		}
		return (bool) apply_filters( 'baza_helper_cta_show', true );
	}

	public static function assets(): void {
		if ( ! self::active() ) {
			return;
		}
		\BazaHelper\Assets::front( 'widgets' );
		\BazaHelper\Assets::front( 'cta' );
	}

	/** The entries of the list: the call first, then the channels in the order they were set. @return array<int,array<string,string>> */
	public static function entries( array $s ): array {
		$networks = Icons::networks();
		$out      = array();
		$digits   = preg_replace( '/\D+/', '', (string) $s['phone'] );
		if ( '' !== $digits ) {
			$out[] = array(
				'network' => 'phone',
				'href'    => 'tel:+' . $digits,
				'label'   => (string) $s['phone'],
				'name'    => __( 'Call', 'baza-helper' ),
				'color'   => (string) $networks['phone']['color'],
				'ext'     => '',
			);
		}
		foreach ( (array) $s['channels'] as $row ) {
			$net  = $networks[ $row['network'] ] ?? null;
			$href = $net ? self::address( (string) $row['network'], (string) $row['value'] ) : '';
			if ( ! $net || '' === $href ) {
				continue;
			}
			$out[] = array(
				'network' => (string) $row['network'],
				'href'    => $href,
				'label'   => '' !== (string) $row['label'] ? (string) $row['label'] : (string) $net['label'],
				'name'    => (string) $net['label'],
				'color'   => (string) $net['color'],
				'ext'     => preg_match( '#^https?://#i', $href ) ? '1' : '',
			);
		}
		return $out;
	}

	/** Dark or light glyph for a background colour, whichever reads better. */
	private static function ink( string $hex ): string {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$lum = ( 0.299 * hexdec( substr( $hex, 0, 2 ) ) + 0.587 * hexdec( substr( $hex, 2, 2 ) ) + 0.114 * hexdec( substr( $hex, 4, 2 ) ) ) / 255;
		return $lum > 0.62 ? '#111111' : '#ffffff';
	}

	/** The button and its list. */
	public static function render( bool $preview = false ): void {
		if ( ! $preview && ! self::active() ) {
			return;
		}
		$s       = self::settings();
		$entries = self::entries( $s );
		if ( ! $entries ) {
			return;
		}
		$first = $entries[0]['network'] === 'phone' ? $entries[0]['href'] : '';
		$ring  = '' !== $s['color_ring'] ? $s['color_ring'] : $s['color_bg'];
		$vars  = array(
			'--baza-helper-cta-size'  => (int) $s['size'] . 'px',
			'--baza-helper-cta-x'     => (int) $s['offset_x'] . 'px',
			'--baza-helper-cta-y'     => (int) $s['offset_y'] . 'px',
			'--baza-helper-cta-bg'    => $s['color_bg'],
			'--baza-helper-cta-icon'  => $s['color_icon'],
			'--baza-helper-cta-panel' => $s['color_panel'],
			'--baza-helper-cta-text'  => $s['color_text'],
			'--baza-helper-cta-ring'  => $ring,
			'--baza-helper-cta-z'     => (int) $s['z_index'],
			'--baza-helper-cta-n'     => count( $entries ),
			'--baza-helper-cta-delay' => (int) $s['delay'] . 's',
		);
		$style = '';
		foreach ( $vars as $k => $v ) {
			$style .= $k . ':' . $v . ';';
		}
		$classes = array( 'baza-helper-cta', 'is-' . $s['position'], 'is-shape-' . $s['shape'], 'is-idle-' . $s['idle'], 'is-hover-' . $s['hover'], 'is-open-' . $s['opened'], 'is-devices-' . $s['devices'] );
		if ( $s['shadow'] ) {
			$classes[] = 'has-shadow';
		}
		if ( $s['show_labels'] ) {
			$classes[] = 'has-labels';
		}
		if ( $s['brand'] ) {
			$classes[] = 'has-brand';
		}
		if ( $preview ) {
			$classes[] = 'is-preview';
		}
		if ( ! $preview && (int) $s['delay'] > 0 ) {
			$classes[] = 'is-waiting';
		}
		?>
		<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" id="baza-helper-cta" data-click="<?php echo esc_attr( $s['on_click'] ); ?>" data-hover="<?php echo (int) $s['hover_open']; ?>" style="<?php echo esc_attr( $style ); ?>">
			<ul class="baza-helper-cta-list" id="baza-helper-cta-list">
				<?php foreach ( $entries as $i => $e ) : ?>
					<li class="baza-helper-cta-entry is-<?php echo esc_attr( $e['network'] ); ?>" style="--baza-helper-cta-i:<?php echo (int) $i; ?>;--baza-helper-cta-brand:<?php echo esc_attr( $e['color'] ); ?>;--baza-helper-cta-ink:<?php echo esc_attr( self::ink( $e['color'] ) ); ?>">
						<a class="baza-helper-cta-link" href="<?php echo esc_url( $e['href'], array( 'http', 'https', 'tel', 'sms', 'mailto', 'viber', 'skype', 'tg', 'whatsapp', 'geo', 'maps' ) ); ?>"<?php echo $e['ext'] ? ' target="_blank" rel="noopener noreferrer"' : ''; ?> aria-label="<?php echo esc_attr( $e['name'] . ( $e['label'] !== $e['name'] ? ': ' . $e['label'] : '' ) ); ?>">
							<span class="baza-helper-cta-icon"><?php echo wp_kses( Icons::svg( $e['network'] ), baza_helper_allowed_html() ); ?></span>
							<span class="baza-helper-cta-label"><?php echo esc_html( $e['label'] ); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
			<a class="baza-helper-cta-main" href="<?php echo '' !== $first ? esc_url( $first, array( 'tel' ) ) : '#'; ?>" role="button" aria-expanded="false" aria-controls="baza-helper-cta-list" aria-label="<?php echo esc_attr( '' !== $s['tooltip'] ? $s['tooltip'] : __( 'Contact us', 'baza-helper' ) ); ?>">
				<span class="baza-helper-cta-wave" aria-hidden="true"></span>
				<span class="baza-helper-cta-glyph is-closed"><?php echo wp_kses( Icons::svg( (string) $s['glyph'] ), baza_helper_allowed_html() ); ?></span>
				<span class="baza-helper-cta-glyph is-opened"><?php echo wp_kses( Icons::svg( 'close' ), baza_helper_allowed_html() ); ?></span>
			</a>
			<?php if ( '' !== $s['tooltip'] ) : ?>
				<span class="baza-helper-cta-tip"><?php echo esc_html( $s['tooltip'] ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function ajax_save(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_cta' ) ), false ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Sanitized by self::sanitize(); nonce verified above.
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}
}

add_action( 'plugins_loaded', array( Cta::class, 'boot' ), 5 );
