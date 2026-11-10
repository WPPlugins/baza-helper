<?php
namespace BazaHelper\SiteIdentity;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class Manager {
	public static function settings(): array {
		return array_replace(
			array(
				'manifest'              => true,
				'name'                  => '',
				'short_name'            => '',
				'theme_color'           => '#FFE050',
				'background_color'      => '#FFFFFF',
				'display'               => 'browser',
				'icon_background_light' => '#FFFFFF',
				'icon_background_dark'  => '#111111',
				'transparent_light'     => false,
				'transparent_dark'      => false,
				'svg_recolor'           => false,
				'svg_color_light'       => '#111111',
				'svg_color_dark'        => '#FFFFFF',
				'icon_padding'          => 0,
				'app_icon_theme'        => 'light',
			),
			(array) get_option( OPTION, array() )
		);
	}
	public static function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::settings();
		$result   = array();
		foreach ( array( 'manifest', 'transparent_light', 'transparent_dark', 'svg_recolor' ) as $key ) {
			$result[ $key ] = ! empty( $input[ $key ] ); }
		foreach ( array( 'name', 'short_name' ) as $key ) {
			$result[ $key ] = sanitize_text_field( is_scalar( $input[ $key ] ?? '' ) ? ( $input[ $key ] ?? '' ) : '' ); }
		foreach ( array( 'theme_color', 'background_color', 'icon_background_light', 'icon_background_dark', 'svg_color_light', 'svg_color_dark' ) as $key ) {
			$result[ $key ] = sanitize_hex_color( is_string( $input[ $key ] ?? null ) ? $input[ $key ] : '' ) ?: $defaults[ $key ]; }
		$result['display']        = in_array( $input['display'] ?? '', array( 'browser', 'standalone', 'minimal-ui' ), true ) ? $input['display'] : 'browser';
		$result['app_icon_theme'] = ( $input['app_icon_theme'] ?? 'light' ) === 'dark' ? 'dark' : 'light';
		$result['icon_padding']   = max( 0, min( 30, (int) ( $input['icon_padding'] ?? $defaults['icon_padding'] ) ) );
		return $result;
	}
	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_site_identity_save', array( self::class, 'save' ) );
		add_action( 'wp_ajax_baza_helper_favicon_upload', array( self::class, 'upload' ) );
		add_action( 'wp_ajax_baza_helper_favicon_remove', array( self::class, 'remove' ) );
		add_filter( 'site_icon_meta_tags', array( self::class, 'icon_tags' ) );
		add_filter( 'get_site_icon_url', array( self::class, 'site_icon_url' ), 99, 3 );
		add_action( 'wp_head', array( self::class, 'head' ), 12 );
		add_action( 'template_redirect', array( self::class, 'endpoint' ), -30 );
	}
	/**
	 * A notice or warning that PHP prints (another plugin, a server with display_errors on) lands in front of the JSON and the browser answers
	 * "Request failed" although the work was done. Whatever was printed so far is dropped, and what is printed while the handler works is held back.
	 */
	private static function guard_output(): void {
		while ( ob_get_level() > 0 ) {
			ob_end_clean(); }
		ob_start();
	}
	private static function clear_output(): void {
		while ( ob_get_level() > 0 ) {
			ob_end_clean(); }
	}
	/** The page caches are cleared after a change; a failure here must not undo the answer of a finished upload. */
	private static function purge_quietly(): void {
		try {
			\BazaHelper\Optimization\Storage::purge();
		} catch ( \Throwable $e ) {
			unset( $e ); }
	}
	private static function authorize(): void {
		self::guard_output();
		if ( ! \BazaHelper\Access::can() || ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}
	public static function assets(): array {
		$data = (array) get_option( ICONS, array() );
		if ( (int) ( $data['attachment_id'] ?? 0 ) !== (int) get_option( 'site_icon' ) ) {
			return array();}
		array_walk_recursive(
			$data,
			static function ( &$value, $key ) {
				if ( $key === 'url' && is_string( $value ) ) {
					$value = self::public_url( $value );
				}}
		);
		return $data;
	}
	public static function site_icon_url( string $url, $size = 512, $blog_id = 0 ): string {
		$size    = (int) $size;
		$blog_id = (int) $blog_id;
		if ( ! $blog_id || $blog_id === get_current_blog_id() ) {
			$assets = self::assets();
			$mode   = self::settings()['app_icon_theme'];
			if ( $size >= 180 && ! empty( $assets[ $mode ][ $size ]['url'] ) ) {
				$url = $assets[ $mode ][ $size ]['url'];}
		}
		return self::public_url( $url );
	}
	/** Upgrade only this site's HTTP assets; leave unrelated CDN origins untouched. */
	public static function public_url( string $url ): string {
		return baza_helper_asset_url( $url );
	}
	private static function style_hash( array $settings ): string {
		return hash( 'sha256', wp_json_encode( array_intersect_key( $settings, array_flip( array( 'icon_background_light', 'icon_background_dark', 'transparent_light', 'transparent_dark', 'svg_recolor', 'svg_color_light', 'svg_color_dark', 'icon_padding' ) ) ) ) );
	}
	private static function state_hash(): string {
		return hash( 'sha256', wp_json_encode( array( get_option( 'site_icon' ), get_option( ICONS, array() ), get_option( OPTION, array() ) ) ) );}
	private static function fail( $error, int $status = 400 ): void {
		self::clear_output();
		wp_send_json_error( array( 'message' => is_wp_error( $error ) ? $error->get_error_message() : $error ), $status );}
	private static function stage( string $xml, array $settings, int $source_id = 0, string $name = 'site-icon.svg' ): void {
		$clean = Svg::sanitize( $xml );
		if ( is_wp_error( $clean ) ) {
			self::fail( $clean );}
		$token = str_replace( '-', '', wp_generate_uuid4() );
		set_transient(
			'baza_helper_svg_icon_' . $token,
			array(
				'xml'       => $clean,
				'settings'  => $settings,
				'source_id' => $source_id,
				'name'      => sanitize_file_name( $name ),
				'user'      => get_current_user_id(),
				'state'     => self::state_hash(),
			),
			10 * MINUTE_IN_SECONDS
		);
		wp_send_json_success(
			array(
				'render_request' => array(
					'token' => $token,
					'light' => Svg::variant( $clean, $settings, 'light' ),
					'dark'  => Svg::variant( $clean, $settings, 'dark' ),
				),
			)
		);
	}
	private static function files(): void {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-site-icon.php';
	}
	private static function source( array $assets ): string {
		$id = (int) ( $assets['source_id'] ?? $assets['attachment_id'] ?? get_option( 'site_icon' ) );
		return $id ? (string) get_attached_file( $id ) : '';
	}
	public static function upload(): void {
		self::authorize();
		self::files();
		$token = sanitize_text_field( wp_unslash( $_POST['svg_token'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller, or read-only navigation state.
		if ( $token ) {
			if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
				self::fail( __( 'Icon generation session expired. Please try again.', 'baza-helper' ) );}
			$stage = get_transient( 'baza_helper_svg_icon_' . $token );
			if ( ! is_array( $stage ) || (int) $stage['user'] !== get_current_user_id() || ! hash_equals( $stage['state'], self::state_hash() ) ) {
				self::fail( __( 'Icon generation session expired or settings changed. Please try again.', 'baza-helper' ), 409 );}
			$pngs = array();
			foreach ( array( 'light', 'dark' )as$mode ) {
				$file = \BazaHelper\Request::file( 'svg_' . $mode . '_png' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller, or read-only navigation state.
				$info = ! empty( $file['tmp_name'] ) ? wp_getimagesize( $file['tmp_name'] ) : false;
				if ( ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK || ! is_uploaded_file( $file['tmp_name'] ) || ( $file['size'] ?? 0 ) > 5242880 || ! $info || $info[0] !== 512 || $info[1] !== 512 || wp_get_image_mime( $file['tmp_name'] ) !== 'image/png' ) {
					self::fail( __( 'SVG rasterization failed. Please try again.', 'baza-helper' ) );}
				$pngs[ $mode ] = $file['tmp_name'];
			}
			$source_id = (int) $stage['source_id'];
			if ( ! $source_id ) {
				$mime = static function ( $types ) {
					$types['svg'] = 'image/svg+xml';
					return $types;
				};
				add_filter( 'upload_mimes', $mime );
				try {
					$upload = wp_upload_bits( $stage['name'], null, $stage['xml'] );
				} finally {
					remove_filter( 'upload_mimes', $mime );}
				if ( ! empty( $upload['error'] ) ) {
					self::fail( $upload['error'] );}
				$source_id = wp_insert_attachment(
					array(
						'post_mime_type' => 'image/svg+xml',
						'post_title'     => sanitize_text_field( pathinfo( $stage['name'], PATHINFO_FILENAME ) ),
						'post_status'    => 'inherit',
					),
					$upload['file'],
					0,
					true
				);
				if ( is_wp_error( $source_id ) ) {
					wp_delete_file( $upload['file'] );
					self::fail( $source_id );}
				update_post_meta( $source_id, '_baza_helper_site_icon_source', 1 );
			}
			$result = self::generate( $source_id, $stage['settings'], $pngs, $stage['xml'] );
			if ( is_wp_error( $result ) ) {
				self::fail( $result );
			}delete_transient( 'baza_helper_svg_icon_' . $token );
			self::respond( __( 'Site icons generated.', 'baza-helper' ) );
		}
		$file = \BazaHelper\Request::file( 'favicon' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller, or read-only navigation state.
		if ( empty( $file['tmp_name'] ) || ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK || ! is_uploaded_file( $file['tmp_name'] ) ) {
			self::fail( __( 'Choose an image to upload.', 'baza-helper' ) );}
		$settings = self::sanitize( isset( $_POST['baza_helper_site_identity'] ) ? \BazaHelper\Request::post_array( 'baza_helper_site_identity' ) : self::settings() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller, or read-only navigation state.
		if ( strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) === 'svg' ) {
			if ( ( $file['size'] ?? 0 ) > 262144 ) {
				self::fail( __( 'SVG must be smaller than 256 KB.', 'baza-helper' ) );}
			self::stage( (string) baza_helper_read_file( $file['tmp_name'] ), $settings, 0, $file['name'] );
		}
		$mime = wp_get_image_mime( $file['tmp_name'] );
		$info = wp_getimagesize( $file['tmp_name'] );
		if ( ! in_array( $mime, array( 'image/png', 'image/jpeg', 'image/webp', 'image/avif' ), true ) || ! $info || min( $info[0], $info[1] ) < 512 || $info[0] * $info[1] > 24000000 ) {
			self::fail( __( 'Use a raster image at least 512 × 512 pixels, up to 24 megapixels, or a static SVG.', 'baza-helper' ) );}
		$source_id = media_handle_upload( 'favicon', 0 );
		if ( is_wp_error( $source_id ) ) {
			self::fail( $source_id );}
		update_post_meta( $source_id, '_baza_helper_site_icon_source', 1 );
		$result = self::generate( $source_id, $settings );
		if ( is_wp_error( $result ) ) {
			self::fail( $result );
		}self::respond( __( 'Site icons generated.', 'baza-helper' ) );
	}
	private static function generate( int $source_id, array $settings, array $pngs = array(), string $svg = '' ) {
		$uploads = wp_upload_dir();
		if ( $uploads['error'] ) {
			return new \WP_Error( 'icon_path', $uploads['error'] );}
		$previous  = (array) get_option( ICONS, array() );
		$directory = trailingslashit( $uploads['path'] ) . 'baza-helper-site-icons';
		$url       = self::public_url( trailingslashit( $uploads['url'] ) . 'baza-helper-site-icons' );
		$built     = Generator::build( get_attached_file( $source_id ), $directory, $url, $settings, $pngs, $svg );
		if ( is_wp_error( $built ) ) {
			return $built;}
		$icon   = new \WP_Site_Icon();
		$output = static function () {
			return array();
		};
		add_filter( 'image_editor_output_format', $output, PHP_INT_MAX );
		add_filter( 'intermediate_image_sizes_advanced', array( $icon, 'additional_sizes' ) );
		try {
			$attachment         = wp_copy_parent_attachment_properties( $built['light'][512]['file'], $source_id, 'site-icon' );
			$attachment['guid'] = $built['light'][512]['url'];
			$attachment_id      = $icon->insert_attachment( $attachment, $built['light'][512]['file'] );
		} finally {
			remove_filter( 'intermediate_image_sizes_advanced', array( $icon, 'additional_sizes' ) );
			remove_filter( 'image_editor_output_format', $output, PHP_INT_MAX );}
		if ( ! $attachment_id || is_wp_error( $attachment_id ) ) {
			return new \WP_Error( 'icon_attach', __( 'Could not register the Site Icon.', 'baza-helper' ) );}
		$records = array_merge(
			$built['light'],
			$built,
			array(
				'attachment_id' => $attachment_id,
				'source_id'     => $source_id,
				'source_is_svg' => $svg !== '',
				'style_hash'    => self::style_hash( $settings ),
			)
		);
		update_option( 'site_icon', $attachment_id );
		update_option( ICONS, $records, false );
		update_option( OPTION, $settings, false );
		try {
			self::discard( $previous, (int) $attachment_id, $source_id, $records );
		} catch ( \Throwable $e ) {
			unset( $e ); }
		self::purge_quietly();
		return true;
	}
	/**
	 * A new set of icons replaces the old one: the earlier site-icon pictures of this plugin (they all live in its own uploads folder), their loose
	 * files, and the earlier source picture when this plugin created it (marked when it was uploaded). A picture the user put into the library
	 * themselves is never touched.
	 *
	 * @param array $old       The records of the previous run.
	 * @param int   $keep_icon The new site icon attachment.
	 * @param int   $keep_src  The source attachment of the new run.
	 * @param array $new       The records of the new run.
	 */
	private static function discard( array $old, int $keep_icon, int $keep_src, array $new ): void {
		$folder = 'baza-helper-site-icons/';
		$ids    = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'lang'           => '',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few records, one folder name.
					array(
						'key'     => '_wp_attached_file',
						'value'   => $folder,
						'compare' => 'LIKE',
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			if ( (int) $id !== $keep_icon ) {
				wp_delete_attachment( (int) $id, true );
			}
		}
		$old_src = (int) ( $old['source_id'] ?? 0 );
		if ( $old_src && $old_src !== $keep_src && get_post_meta( $old_src, '_baza_helper_site_icon_source', true ) ) {
			wp_delete_attachment( $old_src, true );
		}
		$base      = wp_normalize_path( wp_get_upload_dir()['basedir'] );
		$collect   = static function ( $data ) use ( &$collect ): array {
			$files = array();
			foreach ( (array) $data as $key => $value ) {
				if ( is_array( $value ) ) {
					$files = array_merge( $files, $collect( $value ) );
				} elseif ( 'file' === $key && is_string( $value ) ) {
					$files[] = wp_normalize_path( $value );
				}
			}
			return $files;
		};
		$keep_files = $collect( $new );
		$meta       = wp_get_attachment_metadata( $keep_icon );
		$keep_dir   = dirname( (string) get_attached_file( $keep_icon ) );
		$keep_files[] = wp_normalize_path( (string) get_attached_file( $keep_icon ) );
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
			if ( ! empty( $size['file'] ) ) {
				$keep_files[] = wp_normalize_path( $keep_dir . '/' . $size['file'] );
			}
		}
		// Every other file in the plugin's own icon folders (this run's set is kept): earlier runs, whatever the records remember.
		$found = array_merge( (array) glob( $base . '/' . $folder . '*' ), (array) glob( $base . '/*/*/' . $folder . '*' ) );
		foreach ( $found as $file ) {
			$file = wp_normalize_path( $file );
			if ( is_file( $file ) && ! in_array( $file, $keep_files, true ) ) {
				wp_delete_file( $file );
			}
		}
	}
	public static function save(): void {
		self::authorize();
		self::files();
		$settings = self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_site_identity' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller, or read-only navigation state.
		$assets   = self::assets();
		if ( has_site_icon() && ( $assets['style_hash'] ?? '' ) !== self::style_hash( $settings ) ) {
			$source    = self::source( $assets );
			$source_id = (int) ( $assets['source_id'] ?? $assets['attachment_id'] ?? get_option( 'site_icon' ) );
			if ( ! is_readable( $source ) ) {
				self::fail( __( 'The original icon is missing. Upload it again to regenerate.', 'baza-helper' ) );}
			if ( ! empty( $assets['source_is_svg'] ) ) {
				self::stage( (string) baza_helper_read_file( $source ), $settings, $source_id );}
			$result = self::generate( $source_id, $settings );
			if ( is_wp_error( $result ) ) {
				self::fail( $result );}
		} else {
			update_option( OPTION, $settings, false );
			self::purge_quietly();}
		self::respond( __( 'Settings saved.', 'baza-helper' ) );
	}
	public static function remove(): void {
		self::authorize();
		update_option( 'site_icon', 0 );
		delete_option( ICONS );
		self::purge_quietly();
		self::respond( __( 'Site Icon removed. Original media files are preserved.', 'baza-helper' ), false );}
	public static function preview_data(): array {
		$assets   = self::assets();
		$rows     = array();
		$purposes = array(
			16         => __( 'Browser tab', 'baza-helper' ),
			32         => __( 'Browser tab, high density', 'baza-helper' ),
			48         => __( 'Windows shortcuts', 'baza-helper' ),
			64         => __( 'Desktop and browser UI', 'baza-helper' ),
			180        => __( 'Apple Touch Icon, iPhone / iPad', 'baza-helper' ),
			192        => __( 'Android / PWA launcher', 'baza-helper' ),
			270        => __( 'Windows tile', 'baza-helper' ),
			512        => __( 'PWA install icon', 'baza-helper' ),
			'ico'      => __( 'Legacy browsers, 16 / 32 / 48 px', 'baza-helper' ),
			'maskable' => __( 'Android adaptive icon, safe zone', 'baza-helper' ),
		);
		foreach ( array( 'light', 'dark' )as$mode ) {
			$records = $assets[ $mode ] ?? ( $mode === 'light' ? $assets : array() );
			foreach ( $purposes as$size => $purpose ) {
				if ( ! empty( $records[ $size ]['url'] ) ) {
					$rows[] = array(
						'theme' => $mode,
						'url'   => $records[ $size ]['url'],
						'label' => $purpose,
						'size'  => is_int( $size ) ? $size . ' × ' . $size : ( $size === 'ico' ? 'ICO' : '512 × 512' ),
						'kind'  => (string) $size,
					);}
			}
			if ( ! empty( $assets['svg'][ $mode ]['url'] ) ) {
				$rows[] = array(
					'theme' => $mode,
					'url'   => $assets['svg'][ $mode ]['url'],
					'label' => __( 'Vector favicon', 'baza-helper' ),
					'size'  => 'SVG',
					'kind'  => 'svg',
				);}
		}
		if ( ! empty( $assets['svg']['adaptive']['url'] ) ) {
			$rows[] = array(
				'theme' => 'adaptive',
				'url'   => $assets['svg']['adaptive']['url'],
				'label' => __( 'Automatic light / dark favicon', 'baza-helper' ),
				'size'  => 'SVG',
				'kind'  => 'adaptive',
			);}
		if ( ! $rows && has_site_icon() ) {
			foreach ( array( 32, 180, 192, 270, 512 )as$size ) {
				$rows[] = array(
					'theme' => 'light',
					'url'   => get_site_icon_url( $size ),
					'label' => $purposes[ $size ],
					'size'  => $size . ' × ' . $size,
					'kind'  => (string) $size,
				);}
		}
		return $rows;
	}
	private static function respond( string $message, bool $saved = true ): void {
		$data = array(
			'message'       => $message,
			'preview'       => '',
			'source_is_svg' => false,
			'icons'         => array(),
			'manifest'      => '',
		);
		// Each part of the answer is read on its own: the icons are made by now, and one part that cannot be read must not turn the answer into an error.
		try {
			$data['preview'] = (string) get_site_icon_url( 192 );
			$data['source_is_svg'] = ! empty( self::assets()['source_is_svg'] );
			$data['icons']    = self::preview_data();
			$data['manifest'] = self::manifest_url();
			if ( $saved ) {
				$data['settings'] = self::settings();
			}
		} catch ( \Throwable $e ) {
			unset( $e ); }
		self::clear_output();
		wp_send_json_success( $data ); }
	public static function manifest_url(): string {
		return add_query_arg( 'baza-helper-manifest', '1', self::public_url( home_url( '/' ) ) );}
	public static function external_manifest(): bool {
		return defined( 'SUPERPWA_VERSION' ) || defined( 'PWA_VERSION' ) || defined( 'PWAFORWP_VERSION' ) || (bool) apply_filters( 'baza_helper_manifest_external_owner', false );}
	public static function manifest(): array {
		$s      = self::settings();
		$assets = self::assets();
		$theme  = $assets[ $s['app_icon_theme'] ] ?? $assets;
		$icons  = array();
		foreach ( array( 192, 512 )as$size ) {
			$url = $theme[ $size ]['url'] ?? get_site_icon_url( $size );
			if ( $url ) {
				$icons[] = array(
					'src'     => $url,
					'sizes'   => $size . 'x' . $size,
					'type'    => 'image/png',
					'purpose' => 'any',
				);}
		}
		if ( ! empty( $theme['maskable']['url'] ) ) {
			$icons[] = array(
				'src'     => $theme['maskable']['url'],
				'sizes'   => '512x512',
				'type'    => 'image/png',
				'purpose' => 'maskable',
			);}
		return array(
			'id'               => self::public_url( home_url( '/' ) ),
			'name'             => $s['name'] ?: get_bloginfo( 'name' ),
			'short_name'       => $s['short_name'] ?: ( $s['name'] ?: get_bloginfo( 'name' ) ),
			'start_url'        => self::public_url( home_url( '/' ) ),
			'scope'            => wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/',
			'display'          => $s['display'],
			'theme_color'      => $s['theme_color'],
			'background_color' => $s['background_color'],
			'icons'            => $icons,
		);
	}
	public static function endpoint(): void {
		if ( ! isset( $_GET['baza-helper-manifest'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked by the caller, or read-only navigation state.
			return;
		}if ( ! self::settings()['manifest'] || ! has_site_icon() || self::external_manifest() ) {
			status_header( 404 );
			exit;
		}status_header( 200 );
		header( 'Content-Type: application/manifest+json; charset=UTF-8' );
		header( 'Cache-Control: public, max-age=300' );
		echo wp_json_encode( self::manifest(), JSON_HEX_TAG | JSON_HEX_AMP );
		exit;}
	public static function head(): void {
		if ( ! has_site_icon() || ! self::settings()['manifest'] || self::external_manifest() ) {
			return;
		}echo '<link rel="manifest" href="' . esc_url( self::manifest_url() ) . '">' . "\n";
		echo '<meta name="theme-color" content="' . esc_attr( self::settings()['theme_color'] ) . '">' . "\n";}
	public static function icon_tags( array $tags ): array {
		$assets = self::assets();
		if ( ! empty( $assets['ico']['url'] ) ) {
			$tags[] = '<link rel="icon" type="image/vnd.microsoft.icon" sizes="16x16 32x32 48x48" href="' . esc_url( $assets['ico']['url'] ) . '">';}
		// One vector file per colour scheme; the browser picks the one that matches its theme (the media attribute of the link). A file made by an
		// earlier release (one file with both) is still used when there is no pair.
		$pair = ! empty( $assets['svg']['light']['url'] ) && ! empty( $assets['svg']['dark']['url'] );
		if ( $pair || ! empty( $assets['svg']['adaptive']['url'] ) ) {
			$tags = array_values( array_filter( $tags, static fn( $tag )=> ! preg_match( '/rel=["\']icon["\'].*type=["\']image\/png["\']/', $tag ) ) );
		}
		if ( $pair ) {
			$tags[] = '<link rel="icon" type="image/svg+xml" sizes="any" href="' . esc_url( $assets['svg']['light']['url'] ) . '" media="(prefers-color-scheme: light)">';
			$tags[] = '<link rel="icon" type="image/svg+xml" sizes="any" href="' . esc_url( $assets['svg']['dark']['url'] ) . '" media="(prefers-color-scheme: dark)">';
		} elseif ( ! empty( $assets['svg']['adaptive']['url'] ) ) {
			$tags[] = '<link rel="icon" type="image/svg+xml" sizes="any" href="' . esc_url( $assets['svg']['adaptive']['url'] ) . '">';
		}
		return $tags;
	}
}
