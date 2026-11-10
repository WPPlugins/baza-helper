<?php
/**
 * Shortcode blocker: stops chosen shortcodes (or all of them) from running in chosen posts, post types or everywhere.
 *
 * A rule says where it applies (every post, some post types, some posts by ID) and what it stops (all shortcodes, or a list of tags).
 * The shortcode is stopped before its code runs, so a plugin's shortcode does not load its scripts or query its data either. What the
 * visitor sees in its place is nothing, or the shortcode text as it was typed.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class ShortcodeGuard {

	public const OPTION = 'baza_helper_shortcodes';

	/** @var array<int,\WP_Post> The posts whose content is being printed now (a shortcode may print another post inside). */
	private static array $stack = array();

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'rules'      => array(),
			'leave_text' => 0,
			'everywhere' => 0,
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/** Shortcode tags from free text: "gallery, [contact-form-7]" -> array( 'gallery', 'contact-form-7' ). */
	public static function tags( string $text ): array {
		preg_match_all( '/[A-Za-z0-9_\-]+/', $text, $found );
		return array_values( array_unique( array_slice( $found[0], 0, 100 ) ) );
	}

	/**
	 * @param mixed $input Posted settings.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$rules = array();
		foreach ( array_slice( (array) ( $input['rules'] ?? array() ), 0, 50 ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$scope = in_array( $row['scope'] ?? '', array( 'all', 'type', 'post' ), true ) ? $row['scope'] : 'all';
			$rule  = array(
				'scope' => $scope,
				'types' => array(),
				'ids'   => array(),
				'mode'  => 'list' === ( $row['mode'] ?? '' ) ? 'list' : 'all',
				'tags'  => array(),
			);
			if ( 'type' === $scope ) {
				$rule['types'] = array_values( array_filter( array_map( 'sanitize_key', (array) ( $row['types'] ?? array() ) ), 'post_type_exists' ) );
				if ( ! $rule['types'] ) {
					continue;
				}
			}
			if ( 'post' === $scope ) {
				$rule['ids'] = array_values( array_unique( array_filter( array_map( 'absint', preg_split( '/[\s,;]+/', (string) ( $row['ids'] ?? '' ) ) ?: array() ) ) ) );
				if ( ! $rule['ids'] ) {
					continue;
				}
			}
			if ( 'list' === $rule['mode'] ) {
				$rule['tags'] = self::tags( (string) ( $row['tags'] ?? '' ) );
				if ( ! $rule['tags'] ) {
					continue;
				}
			}
			$rules[] = $rule;
		}
		return array(
			'rules'      => $rules,
			'leave_text' => empty( $input['leave_text'] ) ? 0 : 1,
			'everywhere' => empty( $input['everywhere'] ) ? 0 : 1,
		);
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_shortcodes_save', array( self::class, 'ajax_save' ) );
		if ( ! self::settings()['rules'] ) {
			return;
		}
		add_filter( 'the_content', array( self::class, 'enter' ), 1 );
		add_filter( 'the_content', array( self::class, 'leave' ), 99999 );
		add_filter( 'pre_do_shortcode_tag', array( self::class, 'check' ), 1, 4 );
	}

	/** @param string $content Content about to be filtered. */
	public static function enter( $content ) {
		$post = get_post();
		self::$stack[] = $post instanceof \WP_Post ? $post : null;
		return $content;
	}

	/** @param string $content Content filtered. */
	public static function leave( $content ) {
		array_pop( self::$stack );
		return $content;
	}

	/** The post a shortcode is being run for, if any. */
	private static function current(): ?\WP_Post {
		$post = self::$stack ? end( self::$stack ) : null;
		if ( ! $post && self::settings()['everywhere'] && ! is_admin() && is_singular() ) {
			$queried = get_queried_object();
			$post    = $queried instanceof \WP_Post ? $queried : null;
		}
		return $post ?: null;
	}

	/** Whether a rule of the list stops this tag for this post. */
	public static function blocked( string $tag, \WP_Post $post ): bool {
		foreach ( (array) self::settings()['rules'] as $rule ) {
			$here = 'all' === $rule['scope']
				|| ( 'type' === $rule['scope'] && in_array( $post->post_type, (array) $rule['types'], true ) )
				|| ( 'post' === $rule['scope'] && in_array( (int) $post->ID, array_map( 'intval', (array) $rule['ids'] ), true ) );
			if ( $here && ( 'all' === $rule['mode'] || in_array( self::key( $tag ), array_map( array( self::class, 'key' ), (array) $rule['tags'] ), true ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** A tag as compared: case and "-" against "_" do not tell shortcodes apart in practice (plugin slugs are written with "-", tags with "_"). */
	private static function key( string $tag ): string {
		return str_replace( '-', '_', strtolower( $tag ) );
	}

	/**
	 * Runs before a shortcode's code: a string answered here replaces the shortcode and the code never runs.
	 *
	 * @param false|string $output Output so far.
	 * @param string       $tag    Shortcode tag.
	 * @param array|string $attr   Attributes.
	 * @param array        $m      The regex match: [0] is the shortcode as typed.
	 * @return false|string
	 */
	public static function check( $output, $tag, $attr, $m ) {
		if ( false !== $output ) {
			return $output;
		}
		$post = self::current();
		if ( ! $post || ! self::blocked( (string) $tag, $post ) ) {
			return $output;
		}
		return self::settings()['leave_text'] ? (string) ( $m[0] ?? '' ) : '';
	}

	public static function ajax_save(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_shortcodes' ) ), false ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Sanitized by self::sanitize(); nonce verified above.
		// Pages saved by a cache plugin still hold the old output of the shortcodes: a changed rule has to reach them.
		\BazaHelper\AdminBar::clear_caches();
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}
}

add_action( 'plugins_loaded', array( ShortcodeGuard::class, 'boot' ), 5 );
