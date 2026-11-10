<?php
/**
 * Elementor templates: a header and a footer built in Elementor and shown on the whole site (for a theme that has none of its own, or to replace
 * the theme's), and the import of templates from Elementor's JSON export.
 *
 * Only for a site that has Elementor: the tab that holds this exists only then. A header or footer is an ordinary template of Elementor's library
 * (made here with one click, or any section / container / page template already there); it is printed where the theme says the page begins
 * (`wp_body_open`) and ends (`wp_footer`). The theme's own header and footer can be hidden with a CSS selector.
 *
 * @package BazaHelper
 */

namespace BazaHelper\ElementorKit;

defined( 'ABSPATH' ) || exit;

final class Templates {

	public const OPTION = 'baza_helper_elementor_hf';

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'header_on'   => 0,
			'header_id'   => 0,
			'header_hide' => 'header.site-header, #masthead, header#header',
			'footer_on'   => 0,
			'footer_id'   => 0,
			'footer_hide' => 'footer.site-footer, #colophon, footer#footer',
			'width'       => 'full',
			'max'         => 1200,
			'exclude'     => '', // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- A setting of this plugin (post IDs to leave out), not a WP_Query argument.
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/** A CSS selector list reduced to what a selector can hold. */
	private static function selector( string $text ): string {
		return trim( (string) preg_replace( '/[^A-Za-z0-9\s,.#>_\-\[\]="\':*~+()]/', '', $text ) );
	}

	/**
	 * @param mixed $input Posted settings.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		return array(
			'header_on'   => empty( $input['header_on'] ) ? 0 : 1,
			'header_id'   => absint( $input['header_id'] ?? 0 ),
			'header_hide' => self::selector( (string) ( $input['header_hide'] ?? '' ) ),
			'footer_on'   => empty( $input['footer_on'] ) ? 0 : 1,
			'footer_id'   => absint( $input['footer_id'] ?? 0 ),
			'footer_hide' => self::selector( (string) ( $input['footer_hide'] ?? '' ) ),
			'width'       => 'boxed' === ( $input['width'] ?? '' ) ? 'boxed' : 'full',
			'max'         => max( 320, min( 3000, (int) ( $input['max'] ?? 1200 ) ) ),
			'exclude'     => implode( ', ', array_values( array_unique( array_filter( array_map( 'absint', preg_split( '/[\s,;]+/', (string) ( $input['exclude'] ?? '' ) ) ?: array() ) ) ) ) ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- A setting of this plugin, not a WP_Query argument.
		);
	}

	/** @return array<int,string> The templates of Elementor's library that can be a header or a footer: id => "Title (type)". */
	public static function library(): array {
		$out   = array();
		$posts = get_posts(
			array(
				'post_type'      => 'elementor_library',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$type = (string) get_post_meta( $post->ID, '_elementor_template_type', true );
			if ( in_array( $type, array( 'section', 'container', 'page', 'header', 'footer', 'wp-page' ), true ) ) {
				$out[ $post->ID ] = ( '' !== $post->post_title ? $post->post_title : '#' . $post->ID ) . ' (' . $type . ')';
			}
		}
		return $out;
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_elhf_save', array( self::class, 'ajax_save' ) );
		add_action( 'wp_ajax_baza_helper_elhf_create', array( self::class, 'ajax_create' ) );
		add_action( 'wp_ajax_baza_helper_elhf_import', array( self::class, 'ajax_import' ) );

		$s = self::settings();
		if ( ( empty( $s['header_on'] ) || ! $s['header_id'] ) && ( empty( $s['footer_on'] ) || ! $s['footer_id'] ) ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( self::class, 'hide_theme_parts' ), 99 );
		if ( ! empty( $s['header_on'] ) && $s['header_id'] ) {
			add_action( 'wp_body_open', array( self::class, 'print_header' ), 1 );
		}
		if ( ! empty( $s['footer_on'] ) && $s['footer_id'] ) {
			add_action( 'wp_footer', array( self::class, 'print_footer' ), 5 );
		}
	}

	/** Whether this page is one the header and footer are switched off for. */
	private static function excluded(): bool {
		$ids = array_filter( array_map( 'absint', preg_split( '/[\s,;]+/', (string) self::settings()['exclude'] ) ?: array() ) );
		return $ids && is_singular() && in_array( (int) get_queried_object_id(), $ids, true );
	}

	private static function live(): bool {
		return ! is_admin() && ! is_feed() && ! self::excluded() && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->frontend );
	}

	public static function hide_theme_parts(): void {
		if ( ! self::live() ) {
			return;
		}
		$s    = self::settings();
		$list = array();
		foreach ( array( 'header', 'footer' ) as $part ) {
			if ( ! empty( $s[ $part . '_on' ] ) && $s[ $part . '_id' ] && '' !== (string) $s[ $part . '_hide' ] ) {
				$list[] = (string) $s[ $part . '_hide' ];
			}
		}
		$css = $list ? esc_html( implode( ',', $list ) ) . '{display:none!important}' : '';
		// Across the whole width, or in the middle at a width (Elementor's own sections inside can still be full width or boxed).
		$css .= '.baza-helper-el-header,.baza-helper-el-footer{width:100%;' . ( 'boxed' === $s['width'] ? 'max-width:' . (int) $s['max'] . 'px;margin-inline:auto;' : '' ) . '}';
		wp_register_style( 'baza-helper-hide-theme', false, array(), BAZA_HELPER_VERSION );
		wp_enqueue_style( 'baza-helper-hide-theme' );
		wp_add_inline_style( 'baza-helper-hide-theme', $css );
	}

	private static function print_part( string $part ): void {
		if ( ! self::live() ) {
			return;
		}
		$id = (int) self::settings()[ $part . '_id' ];
		if ( ! $id || 'publish' !== get_post_status( $id ) ) {
			return;
		}
		$html = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $id, true );
		if ( '' !== $html ) {
			echo wp_kses( '<div class="baza-helper-el-' . esc_attr( $part ) . '">' . $html . '</div>', baza_helper_allowed_html() );
		}
	}

	public static function print_header(): void {
		self::print_part( 'header' );
	}

	public static function print_footer(): void {
		self::print_part( 'footer' );
	}

	// ── Ajax ──────────────────────────────────────────────────────────

	private static function authorize(): void {
		if ( ! \BazaHelper\Access::can() || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	public static function ajax_save(): void {
		self::authorize();
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_elhf' ) ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Sanitized by self::sanitize(); nonce verified in authorize().
		if ( class_exists( '\BazaHelper\ImageFormats\Manager' ) ) {
			\BazaHelper\ImageFormats\Manager::purge_page_caches();
		}
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	/** An empty template in Elementor's library, and the address to build it in the editor. */
	public static function ajax_create(): void {
		self::authorize();
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			wp_send_json_error( array( 'message' => __( 'Elementor is not active.', 'baza-helper' ) ) );
		}
		$part = isset( $_POST['part'] ) && 'footer' === $_POST['part'] ? 'footer' : 'header'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		$docs = \Elementor\Plugin::$instance->documents;
		$type = 'section';
		foreach ( array( 'container', 'section', 'page' ) as $candidate ) {
			if ( $docs->get_document_type( $candidate, false ) ) {
				$type = $candidate;
				break;
			}
		}
		$document = $docs->create(
			$type,
			array(
				'post_title'  => 'header' === $part ? __( 'Header (Baza Helper)', 'baza-helper' ) : __( 'Footer (Baza Helper)', 'baza-helper' ),
				'post_status' => 'publish',
			)
		);
		if ( is_wp_error( $document ) || ! $document ) {
			wp_send_json_error( array( 'message' => is_wp_error( $document ) ? $document->get_error_message() : __( 'The template could not be created.', 'baza-helper' ) ) );
		}
		wp_send_json_success(
			array(
				'id'      => (int) $document->get_main_id(),
				'label'   => get_the_title( $document->get_main_id() ) . ' (' . $type . ')',
				'edit'    => $document->get_edit_url(),
				'message' => __( 'The template was created. Build it in the editor, then come back and switch it on.', 'baza-helper' ),
			)
		);
	}

	/** A template (or several, in a zip) from Elementor's JSON export, into the library. */
	public static function ajax_import(): void {
		self::authorize();
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			wp_send_json_error( array( 'message' => __( 'Elementor is not active.', 'baza-helper' ) ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize(); the name and the temporary file are checked below.
		$file = \BazaHelper\Request::file( 'file' );
		$name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		$tmp  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) || ! in_array( $ext, array( 'json', 'zip' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose a .json file exported from Elementor (or a .zip of them).', 'baza-helper' ) ) );
		}
		if ( 'json' === $ext ) {
			$data = json_decode( (string) baza_helper_read_file( $tmp ), true );
			if ( ! is_array( $data ) || ! isset( $data['content'] ) ) {
				wp_send_json_error( array( 'message' => __( 'This is not an Elementor template: it has no "content".', 'baza-helper' ) ) );
			}
		}
		$result = \Elementor\Plugin::$instance->templates_manager->get_source( 'local' )->import_template( $name, $tmp );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		$items = array();
		foreach ( (array) $result as $item ) {
			$id = (int) ( $item['template_id'] ?? 0 );
			if ( ! $id ) {
				continue;
			}
			$document = \Elementor\Plugin::$instance->documents->get( $id );
			$items[]  = array(
				'id'    => $id,
				'title' => (string) ( $item['title'] ?? get_the_title( $id ) ),
				'type'  => (string) ( $item['type'] ?? '' ),
				'edit'  => $document ? $document->get_edit_url() : '',
			);
		}
		wp_send_json_success(
			array(
				'items'   => $items,
				/* translators: %d: number of templates. */
				'message' => sprintf( _n( 'Imported %d template.', 'Imported %d templates.', count( $items ), 'baza-helper' ), count( $items ) ),
			)
		);
	}
}
