<?php
/**
 * Helpers that tidy WordPress: each is one checkbox on the Helpers tab (all off by default) and a few lines of hooks here. A helper that is off
 * changes nothing: the hooks are attached always, and every one asks `Helpers::enabled()` when it runs.
 *
 * Ids: `calm-heartbeat`, `clean-head`, `no-update-emails`, `no-big-image-scaling`, `clean-filenames`, `tidy-dashboard`, `admin-bar-admins-only`,
 * `last-login`.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Tidy {

	public const LOGIN_META = 'baza_helper_last_login';

	/** @var string[] Dashboard boxes that are only noise (WordPress news and events, Quick Draft). */
	private const DASHBOARD_BOXES = array( 'dashboard_primary', 'dashboard_secondary', 'dashboard_quick_press' );

	public static function boot(): void {
		add_filter( 'heartbeat_settings', array( self::class, 'heartbeat_settings' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'front_scripts' ), 100 );
		add_action( 'init', array( self::class, 'clean_head' ), 20 );
		add_filter( 'the_generator', array( self::class, 'generator' ), 20 );
		add_filter( 'auto_core_update_send_email', array( self::class, 'update_email' ) );
		add_filter( 'auto_plugin_update_send_email', array( self::class, 'update_email' ) );
		add_filter( 'auto_theme_update_send_email', array( self::class, 'update_email' ) );
		add_filter( 'send_core_update_notification_email', array( self::class, 'update_email' ) );
		add_filter( 'big_image_size_threshold', array( self::class, 'big_image' ) );
		add_filter( 'wp_handle_upload_prefilter', array( self::class, 'clean_upload_name' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( self::class, 'clean_upload_name' ) );
		add_action( 'wp_dashboard_setup', array( self::class, 'dashboard' ), 100 );
		add_filter( 'show_admin_bar', array( self::class, 'admin_bar' ), 100 );
		add_action( 'wp_login', array( self::class, 'record_login' ), 10, 2 );
		add_filter( 'manage_users_columns', array( self::class, 'login_column' ) );
		add_filter( 'manage_users_custom_column', array( self::class, 'login_cell' ), 10, 3 );
	}

	/** One row per helper for `Helpers::all()`. */
	public static function rows(): array {
		return array(
			'calm-heartbeat'        => array(
				'title'     => __( 'Calm the Heartbeat', 'baza-helper' ),
				'text'      => __( 'The WordPress Heartbeat (autosave, "someone is editing", login check) asks the server every 15 seconds. The editor and the admin now ask once a minute, and visitors of the site do not load it at all. Lighter on a cheap hosting; the post lock and autosave still work.', 'baza-helper' ),
				'available' => true,
				'default'   => 0,
			),
			'clean-head'            => array(
				'title'     => __( 'Clean the page head', 'baza-helper' ),
				'text'      => __( 'Removes the lines nobody uses from every page: the WordPress version (a hint for attackers), the Really Simple Discovery and Windows Live Writer links, the short link and the oEmbed discovery and embed script.', 'baza-helper' ),
				'available' => true,
				'default'   => 0,
			),
			'no-update-emails'      => array(
				'title'     => __( 'No automatic update e-mails', 'baza-helper' ),
				'text'      => __( 'WordPress stops e-mailing the administrator after every automatic update of the core, plugins and themes. The updates themselves are not changed, and the e-mails about a broken site (recovery mode) still come.', 'baza-helper' ),
				'available' => true,
				'default'   => 0,
			),
			'no-big-image-scaling'  => array(
				'title'     => __( 'Keep big pictures as uploaded', 'baza-helper' ),
				'text'      => __( 'Since WordPress 5.3 a picture wider than 2560 px is shrunk and saved as "name-scaled.jpg". With this on, the uploaded file is kept as it is (the smaller sizes are still made). Applies to new uploads.', 'baza-helper' ),
				'available' => true,
				'default'   => 0,
			),
			'clean-filenames'       => array(
				'title'     => __( 'Clean file names on upload', 'baza-helper' ),
				'text'      => __( 'A Russian or Ukrainian file name becomes Latin letters ("фото кухни.jpg" becomes "foto-kuhni.jpg"), accents are removed, spaces and symbols become dashes and the name is lower case. Broken addresses and odd links go away. Applies to new uploads.', 'baza-helper' ),
				'available' => true,
				'default'   => 0,
			),
			'tidy-dashboard'        => array(
				'title'     => __( 'Tidy the dashboard', 'baza-helper' ),
				'text'      => __( 'Hides the WordPress news and events, Quick Draft and the welcome panel on the admin home page.', 'baza-helper' ),
				'available' => true,
				'default'   => 0,
			),
			'admin-bar-admins-only' => array(
				'title'     => __( 'Toolbar for administrators only', 'baza-helper' ),
				'text'      => __( 'On the site the black WordPress toolbar is shown to users who can manage the site, and not to customers, authors and subscribers who are signed in.', 'baza-helper' ),
				'available' => true,
				'default'   => 0,
			),
			'last-login'            => array(
				'title'     => __( 'Last sign-in in the users list', 'baza-helper' ),
				'text'      => __( 'Remembers when each user signed in last and shows it in a column of Users. Helps to find accounts nobody uses. Starts counting from the moment it is turned on.', 'baza-helper' ),
				'available' => true,
				'default'   => 0,
			),
		);
	}

	private static function on( string $id ): bool {
		return class_exists( '\\BazaHelper\\Helpers' ) && Helpers::enabled( $id );
	}

	/**
	 * @param mixed $settings Heartbeat settings.
	 * @return mixed
	 */
	public static function heartbeat_settings( $settings ) {
		if ( self::on( 'calm-heartbeat' ) && is_array( $settings ) ) {
			$settings['interval'] = 60;
		}

		return $settings;
	}

	public static function front_scripts(): void {
		if ( ! is_admin() && self::on( 'calm-heartbeat' ) ) {
			wp_deregister_script( 'heartbeat' );
		}
	}

	public static function clean_head(): void {
		if ( ! self::on( 'clean-head' ) ) {
			return;
		}

		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head' );
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		add_action(
			'wp_footer',
			static function () {
				wp_dequeue_script( 'wp-embed' );
			},
			1
		);
	}

	/**
	 * @param mixed $generator The generator tag.
	 * @return mixed
	 */
	public static function generator( $generator ) {
		return self::on( 'clean-head' ) ? '' : $generator;
	}

	/**
	 * @param mixed $send Whether to send the e-mail.
	 * @return mixed
	 */
	public static function update_email( $send ) {
		return self::on( 'no-update-emails' ) ? false : $send;
	}

	/**
	 * @param mixed $threshold The width above which a picture is scaled down.
	 * @return mixed
	 */
	public static function big_image( $threshold ) {
		return self::on( 'no-big-image-scaling' ) ? false : $threshold;
	}

	/**
	 * Cleans the name of an upload before WordPress stores it. The name is changed in the upload itself, so no global filter on file names
	 * is added and no other file name on the site is touched, whatever happens to the upload.
	 *
	 * @param mixed $file The upload: name, tmp_name, error ...
	 * @return mixed
	 */
	public static function clean_upload_name( $file ) {
		if ( is_array( $file ) && isset( $file['name'] ) && is_string( $file['name'] ) && '' !== $file['name'] ) {
			$file['name'] = self::file_name( $file['name'] );
		}

		return $file;
	}

	/**
	 * @param mixed $name The file name WordPress is about to use.
	 * @return mixed
	 */
	public static function file_name( $name ) {
		if ( ! is_string( $name ) || ! self::on( 'clean-filenames' ) ) {
			return $name;
		}

		$dot  = strrpos( $name, '.' );
		$ext  = false === $dot ? '' : substr( $name, $dot );
		$base = false === $dot ? $name : substr( $name, 0, $dot );
		$base = strtr( remove_accents( strtr( $base, self::cyrillic() ) ), array( '_' => '-' ) );
		$base = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $base ) ), '-' );

		return ( '' === $base ? 'file' : $base ) . strtolower( $ext );
	}

	/** @return array<string,string> Cyrillic letters (Russian, Ukrainian, Belarusian) and their Latin spelling. */
	private static function cyrillic(): array {
		$pairs = array(
			'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'ґ' => 'g', 'д' => 'd', 'е' => 'e', 'є' => 'ye', 'ё' => 'yo', 'ж' => 'zh', 'з' => 'z', 'и' => 'i',
			'і' => 'i', 'ї' => 'yi', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't',
			'у' => 'u', 'ў' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'ъ' => '', 'ы' => 'y', 'ь' => '',
			'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
		);

		$all = array();
		foreach ( $pairs as $cyr => $lat ) {
			$all[ $cyr ]                                   = $lat;
			$all[ mb_strtoupper( $cyr, 'UTF-8' ) ]         = $lat;
		}

		return $all;
	}

	public static function dashboard(): void {
		if ( ! self::on( 'tidy-dashboard' ) ) {
			return;
		}

		foreach ( self::DASHBOARD_BOXES as $box ) {
			remove_meta_box( $box, 'dashboard', 'side' );
			remove_meta_box( $box, 'dashboard', 'normal' );
		}

		remove_action( 'welcome_panel', 'wp_welcome_panel' );
	}

	/**
	 * @param mixed $show Whether the toolbar is shown.
	 * @return mixed
	 */
	public static function admin_bar( $show ) {
		return ( $show && self::on( 'admin-bar-admins-only' ) && is_user_logged_in() && ! current_user_can( 'manage_options' ) ) ? false : $show;
	}

	/**
	 * @param string   $login The user name.
	 * @param \WP_User $user  The user.
	 */
	public static function record_login( $login, $user ): void {
		unset( $login );

		if ( $user instanceof \WP_User && self::on( 'last-login' ) ) {
			update_user_meta( $user->ID, self::LOGIN_META, time() );
		}
	}

	/**
	 * @param mixed $columns The columns of the users list.
	 * @return mixed
	 */
	public static function login_column( $columns ) {
		if ( is_array( $columns ) && self::on( 'last-login' ) ) {
			$columns[ self::LOGIN_META ] = __( 'Last sign-in', 'baza-helper' );
		}

		return $columns;
	}

	/**
	 * @param mixed  $value   The cell so far.
	 * @param string $column  The column.
	 * @param int    $user_id The user.
	 * @return mixed
	 */
	public static function login_cell( $value, $column, $user_id ) {
		if ( self::LOGIN_META !== $column ) {
			return $value;
		}

		$when = (int) get_user_meta( (int) $user_id, self::LOGIN_META, true );

		return $when > 0 ? esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $when ) ) : '&mdash;';
	}
}

Tidy::boot();
