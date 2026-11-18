<?php
/**
 * Form entries: what visitors send through the site's forms, kept in one place and read on a page of its own (like Flamingo).
 *
 * Contact Form 7, Elementor Forms, WPForms, Gravity Forms and Fluent Forms are heard through their own hooks; any other plugin can
 * add an entry with `do_action( 'baza_helper_record_entry', 'My plugin', 'Form name', array( 'Label' => 'value' ) )`.
 * Passwords, card numbers and tokens are never stored. The visitor's address is kept only when the setting is on.
 * Filters: `baza_helper_entry_fields` (the fields about to be stored).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/journey.php';

final class Entries {

	public const POST_TYPE = 'baza_helper_entry';
	public const OPTION    = 'baza_helper_entries';
	public const PAGE      = 'baza-helper-entries';
	public const JOURNEY_FIELD = 'baza_helper_journey';
	private const PER_PAGE = 25;

	/** @return array{keep_days:int,store_ip:int,journey:int} */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		return array(
			'keep_days' => max( 0, min( 3650, (int) ( $saved['keep_days'] ?? 0 ) ) ),
			'store_ip'  => empty( $saved['store_ip'] ) ? 0 : 1,
		);
	}


	public static function boot(): void {
		add_action( 'init', array( self::class, 'register_type' ) );
		add_action( 'baza_helper_record_entry', array( self::class, 'record' ), 10, 3 );
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
		add_action( 'admin_post_baza_helper_entries_delete', array( self::class, 'handle_delete' ) );
		add_action( 'wp_ajax_baza_helper_entries_delete', array( self::class, 'handle_delete' ) );
		add_action( 'admin_post_baza_helper_entries_file', array( self::class, 'handle_file' ) );
		add_action( 'before_delete_post', array( self::class, 'drop_files' ) );
		add_action( 'admin_post_baza_helper_entries_csv', array( self::class, 'handle_csv' ) );
		add_action( 'admin_post_baza_helper_entries_settings', array( self::class, 'handle_settings' ) );
		add_action( 'wp_ajax_baza_helper_entries_settings', array( self::class, 'handle_settings' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'admin_body_class', array( self::class, 'body_class' ) );
		add_filter( 'baza_helper_admin_bar_items', array( self::class, 'bar_item' ) );
		add_action( 'baza_helper_entries_cleanup', array( self::class, 'cleanup' ) );
		if ( ! wp_next_scheduled( 'baza_helper_entries_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'baza_helper_entries_cleanup' );
		}
		self::listen();
	}

	public static function register_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
			)
		);
	}

	// ── Hearing the forms ─────────────────────────────────────────────

	/** The form plugins whose own hooks are heard. Each answers with the same three things: plugin, form name, fields. */
	private static function listen(): void {
		add_action(
			'wpcf7_mail_sent',
			static function ( $form ): void {
				$submission = class_exists( '\WPCF7_Submission' ) ? \WPCF7_Submission::get_instance() : null;
				if ( ! $submission ) {
					return;
				}
				$posted   = (array) $submission->get_posted_data();
				$uploaded = (array) $submission->uploaded_files();
				// An acceptance box says 1 when it was ticked: it is kept as Yes (and No when it was left empty).
				if ( method_exists( $form, 'scan_form_tags' ) ) {
					foreach ( (array) $form->scan_form_tags( array( 'basetype' => 'acceptance' ) ) as $tag ) {
						if ( ! empty( $tag->name ) ) {
							$posted[ $tag->name ] = self::switch_value( $posted[ $tag->name ] ?? '' );
						}
					}
				}
				// A file field says which file was sent (its name), not the code CF7 keeps for it.
				foreach ( $uploaded as $field => $paths ) {
					$names = array_map( 'basename', array_filter( (array) $paths, 'is_string' ) );
					if ( $names ) {
						$posted[ $field ] = implode( ', ', $names );
					}
				}
				$id = self::record( 'Contact Form 7', (string) $form->title(), $posted );
				if ( $id && $uploaded ) {
					self::keep_files( $id, $uploaded );
				}
			}
		);
		add_action(
			'elementor_pro/forms/new_record',
			static function ( $record ): void {
				$fields = array();
				foreach ( (array) $record->get( 'fields' ) as $id => $field ) {
					$value = 'acceptance' === (string) ( $field['type'] ?? '' ) ? self::switch_value( $field['value'] ?? '' ) : ( $field['value'] ?? '' );
					$fields[ '' !== (string) ( $field['title'] ?? '' ) ? $field['title'] : $id ] = $value;
				}
				self::record( 'Elementor', (string) $record->get_form_settings( 'form_name' ), $fields );
			}
		);
		add_action(
			'wpforms_process_complete',
			static function ( $fields, $entry, $form_data ): void {
				$out = array();
				foreach ( (array) $fields as $field ) {
					$out[ (string) ( $field['name'] ?? '' ) ] = $field['value'] ?? '';
				}
				self::record( 'WPForms', (string) ( $form_data['settings']['form_title'] ?? '' ), $out );
			},
			10,
			3
		);
		add_action(
			'gform_after_submission',
			static function ( $entry, $form ): void {
				$out = array();
				foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
					if ( in_array( (string) $field->type, array( 'html', 'section', 'page', 'captcha' ), true ) ) {
						continue;
					}
					$value = class_exists( '\RGFormsModel' ) ? \RGFormsModel::get_lead_field_value( $entry, $field ) : ( $entry[ (string) $field->id ] ?? '' );
					$out[ (string) $field->label ] = 'consent' === (string) $field->type ? self::switch_value( $value ) : $value;
				}
				self::record( 'Gravity Forms', (string) ( $form['title'] ?? '' ), $out );
			},
			10,
			2
		);
		// A WooCommerce order is a form the shop sends: classic checkout, and the block checkout (Store API).
		add_action(
			'woocommerce_checkout_order_processed',
			static function ( $order_id ): void {
				self::record_order( $order_id );
			},
			20
		);
		add_action(
			'woocommerce_store_api_checkout_order_processed',
			static function ( $order ): void {
				self::record_order( $order );
			},
			20
		);
		foreach ( array( 'fluentform/submission_inserted', 'fluentform_submission_inserted' ) as $hook ) {
			add_action(
				$hook,
				static function ( $id, $data, $form ): void {
					self::record( 'Fluent Forms', is_object( $form ) ? (string) $form->title : '', (array) $data );
				},
				10,
				3
			);
		}
	}

	/**
	 * Keeps a WooCommerce order as an entry (once per order). The visitor's path comes with the checkout form like with any other form.
	 *
	 * @param int|\WC_Order $order Order or its id.
	 */
	public static function record_order( $order ): int {
		$order = function_exists( 'wc_get_order' ) && ! is_object( $order ) ? wc_get_order( (int) $order ) : $order;
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_billing_email' ) || (int) $order->get_meta( '_baza_helper_entry' ) ) {
			return 0;
		}
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = $item->get_name() . ' x ' . $item->get_quantity();
		}
		$id = self::record(
			'WooCommerce',
			__( 'Checkout', 'baza-helper' ),
			array(
				__( 'Name', 'baza-helper' )    => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
				__( 'Email', 'baza-helper' )   => $order->get_billing_email(),
				__( 'Phone', 'baza-helper' )   => $order->get_billing_phone(),
				__( 'Order', 'baza-helper' )   => '#' . $order->get_order_number(),
				__( 'Total', 'baza-helper' )   => $order->get_total() . ' ' . $order->get_currency(),
				__( 'Payment', 'baza-helper' ) => $order->get_payment_method_title(),
				__( 'Items', 'baza-helper' )   => implode( "\n", $items ),
				__( 'Note', 'baza-helper' )    => $order->get_customer_note(),
			)
		);
		if ( $id ) {
			$order->update_meta_data( '_baza_helper_entry', $id );
			$order->save();
		}
		return $id;
	}

	// ── Files that came with an entry ─────────────────────────────────

	/** The folder the files of entries are kept in: closed to the web, opened only through the admin download. */
	private static function files_dir(): string {
		return trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'baza-helper-entries';
	}

	/**
	 * Copies the files a form sent into the entry's own folder and remembers them (Contact Form 7 deletes its copies after the mail).
	 *
	 * @param int   $id       Entry id.
	 * @param array $uploaded Field => path or paths.
	 */
	private static function keep_files( int $id, array $uploaded ): void {
		$root = self::files_dir();
		wp_mkdir_p( $root );
		if ( ! is_file( $root . '/.htaccess' ) ) {
			file_put_contents( $root . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A small guard file in the plugin's own folder.
			file_put_contents( $root . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Same.
		}
		$dir   = $root . '/' . $id;
		$kept  = array();
		$count = 0;
		wp_mkdir_p( $dir );
		foreach ( $uploaded as $field => $paths ) {
			foreach ( (array) $paths as $path ) {
				if ( ! is_string( $path ) || ! is_file( $path ) || $count >= 10 || filesize( $path ) > 25 * MB_IN_BYTES ) {
					continue;
				}
				// Only what WordPress itself accepts as an upload (no PHP or other executable files), and only a file the form plugin left inside uploads.
				$real = (string) realpath( $path );
				$base = (string) realpath( wp_upload_dir( null, false )['basedir'] );
				$type = wp_check_filetype_and_ext( $path, sanitize_file_name( basename( $path ) ) );
				if ( '' === $real || '' === $base || 0 !== strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $base ) ) ) || empty( $type['ext'] ) || empty( $type['type'] ) ) {
					continue;
				}
				$name = wp_unique_filename( $dir, sanitize_file_name( basename( $path ) ) );
				if ( copy( $path, $dir . '/' . $name ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- A file the form plugin left in uploads, checked above, into the entry's closed folder.
					$kept[] = array(
						'field' => sanitize_text_field( (string) $field ),
						'name'  => $name,
						'size'  => (int) filesize( $dir . '/' . $name ),
					);
					++$count;
				}
			}
		}
		if ( $kept ) {
			update_post_meta( $id, '_baza_helper_files', $kept );
		}
	}

	/** @return array<int,array{field:string,name:string,size:int}> The files kept for an entry. */
	public static function files_of( int $id ): array {
		$list = get_post_meta( $id, '_baza_helper_files', true );
		return is_array( $list ) ? $list : array();
	}

	/** Sends one kept file to an administrator. */
	public static function handle_file(): void {
		self::authorize();
		$id    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in authorize().
		$n     = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in authorize().
		$files = $id ? self::files_of( $id ) : array();
		$path  = isset( $files[ $n ] ) ? self::files_dir() . '/' . $id . '/' . $files[ $n ]['name'] : '';
		if ( '' === $path || ! is_file( $path ) || 0 !== strpos( (string) realpath( $path ), (string) realpath( self::files_dir() ) ) ) {
			wp_die( esc_html__( 'The file was not found.', 'baza-helper' ), 404 );
		}
		nocache_headers();
		$type   = wp_check_filetype( $files[ $n ]['name'] );
		$inline = isset( $_GET['inline'] ) && in_array( $type['type'], array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in authorize(). Only raster images are ever shown in the page (never SVG or HTML).
		header( 'Content-Type: ' . ( $inline ? $type['type'] : 'application/octet-stream' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self' data:; sandbox" );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . sanitize_file_name( $files[ $n ]['name'] ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams one kept file to the browser.
		exit;
	}

	/** The files of an entry go with it. @param int $post_id Post being deleted. */
	public static function drop_files( $post_id ): void {
		if ( self::POST_TYPE !== get_post_type( (int) $post_id ) ) {
			return;
		}
		$dir = self::files_dir() . '/' . (int) $post_id;
		if ( is_dir( $dir ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
			global $wp_filesystem;
			if ( $wp_filesystem ) {
				$wp_filesystem->delete( $dir, true );
			}
		}
	}

	/** A value as one line of text. @param mixed $value Field value. */
	/** Field names that are a consent or an agreement box: a value `1` or `on` in one of them means Yes. */
	private const SWITCH_LABEL = '/accept|agree|consent|gdpr|privacy|policy|terms|subscribe|opt[ _-]?in|соглас|погодж|політик|умов/iu';

	/**
	 * The answer of a switch (a consent box, an acceptance field) as the words Yes or No. English in the entry; fields_of() shows them in the language of
	 * the person who reads. Used where the form plugin says what the field is (a type), so a real `1` (a quantity) is never touched.
	 *
	 * @param mixed $value What the form plugin sent.
	 */
	private static function switch_value( $value ): string {
		$text = strtolower( trim( is_array( $value ) ? (string) reset( $value ) : (string) $value ) );

		return in_array( $text, array( '', '0', 'off', 'no', 'false', 'unchecked' ), true ) ? 'No' : 'Yes';
	}

	/**
	 * What a field's text looks like on screen. The words Yes and No (kept by switch_value()) are shown in the language of the reader; an older entry
	 * that kept the raw `1` or `on` of a consent box is read as Yes by the name of its field (accept, agree, consent, privacy, terms ...), never by the
	 * value alone.
	 */
	public static function shown( string $label, string $text ): string {
		if ( 'Yes' === $text ) {
			return __( 'Yes', 'baza-helper' );
		}

		if ( 'No' === $text ) {
			return __( 'No', 'baza-helper' );
		}

		if ( 1 === preg_match( self::SWITCH_LABEL, $label ) ) {
			$lower = strtolower( trim( $text ) );

			if ( in_array( $lower, array( '1', 'on', 'true', 'yes', 'checked' ), true ) ) {
				return __( 'Yes', 'baza-helper' );
			}

			if ( in_array( $lower, array( '0', 'off', 'false', 'no' ), true ) ) {
				return __( 'No', 'baza-helper' );
			}
		}

		return $text;
	}

	private static function text( $value ): string {
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_map( array( self::class, 'text' ), $value ) );
		}
		$value = (string) $value;
		// A visitor's journey is a long log: it keeps its length (the usual cut would drop the end of the visit, the part before the send).
		return mb_substr( sanitize_textarea_field( $value ), 0, EntryJourney::looks_like( $value ) ? EntryJourney::MAX_CHARS : 3000 );
	}

	/**
	 * Keeps one entry. Returns its id, 0 when there was nothing worth keeping.
	 *
	 * @param string $plugin The form plugin.
	 * @param string $form   The form's name.
	 * @param array  $fields Label => value.
	 * @param bool   $silent A goal: kept as read, no alert to the messengers.
	 */
	public static function record( $plugin, $form = '', $fields = array(), $silent = false ): int {
		$clean = array();
		foreach ( (array) $fields as $label => $value ) {
			$label = sanitize_text_field( (string) $label );
			if ( '' === $label || '_' === $label[0] || preg_match( '/pass(word)?|pwd|card|cvv|cvc|token|nonce|captcha|^g-recaptcha/i', $label ) ) {
				continue;
			}
			$text = self::text( $value );
			if ( '' !== $text ) {
				$clean[ $label ] = $text;
			}
		}
		$clean = (array) apply_filters( 'baza_helper_entry_fields', $clean, (string) $plugin, (string) $form );
		if ( ! $clean ) {
			return 0;
		}
		$title = '';
		foreach ( $clean as $label => $text ) {
			if ( preg_match( '/name|email|e-mail|phone|tel/i', $label ) ) {
				$title = $text;
				break;
			}
		}
		$id = wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'private',
				'post_title'   => mb_substr( '' !== $title ? $title : (string) reset( $clean ), 0, 120 ),
				'post_content' => wp_slash( (string) wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) ),
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		$referer = wp_get_referer();
		update_post_meta( $id, '_baza_helper_form', sanitize_text_field( (string) $form ) );
		update_post_meta( $id, '_baza_helper_plugin', sanitize_text_field( (string) $plugin ) );
		update_post_meta( $id, '_baza_helper_url', $referer ? esc_url_raw( $referer ) : '' );
		// A goal (a click on a buy link) is kept as already read and tells nobody: it is a count, not a message to answer.
		update_post_meta( $id, '_baza_helper_read', $silent ? 1 : 0 );
		if ( self::settings()['store_ip'] ) {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			update_post_meta( $id, '_baza_helper_ip', $ip );
		}
		wp_cache_delete( 'baza_helper_entries_unread', 'baza_helper' );
		if ( ! $silent ) {
			do_action( 'baza_helper_entry_saved', (int) $id, (string) $plugin, (string) $form, $clean );
		}
		return (int) $id;
	}

	// ── Reading ───────────────────────────────────────────────────────

	public static function unread(): int {
		$cached = wp_cache_get( 'baza_helper_entries_unread', 'baza_helper' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		global $wpdb;
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p INNER JOIN %i m ON m.post_id = p.ID AND m.meta_key = '_baza_helper_read' AND m.meta_value = '0' WHERE p.post_type = %s", $wpdb->posts, $wpdb->postmeta, self::POST_TYPE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A count; cached above.
		wp_cache_set( 'baza_helper_entries_unread', $count, 'baza_helper', MINUTE_IN_SECONDS );
		return $count;
	}

	/** @return string[] Names of the forms that have entries. */
	public static function forms(): array {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.meta_value FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = '_baza_helper_form' AND p.post_type = %s ORDER BY m.meta_value", $wpdb->postmeta, $wpdb->posts, self::POST_TYPE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A short list on one screen.
		return array_values( array_filter( array_map( 'strval', (array) $rows ) ) );
	}

	/** @return array<string,string> */
	public static function fields_of( \WP_Post $post ): array {
		$data = json_decode( (string) $post->post_content, true );
		if ( ! is_array( $data ) ) {
			return array();
		}
		$out = array();
		foreach ( $data as $label => $value ) {
			$out[ $label ] = self::shown( (string) $label, (string) $value );
		}
		return $out;
	}

	public static function url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	// ── Admin ─────────────────────────────────────────────────────────

	public static function menu(): void {
		if ( ! Access::can() ) {
			return;
		}
		$unread = self::unread();
		add_submenu_page(
			'baza-helper',
			__( 'Form entries', 'baza-helper' ),
			__( 'Form entries', 'baza-helper' ) . ( $unread ? ' <span class="awaiting-mod">' . (int) $unread . '</span>' : '' ),
			'manage_options',
			self::PAGE,
			array( self::class, 'render' )
		);
	}

	public static function bar_item( array $items ): array {
		if ( ! Access::can() ) {
			return $items;
		}
		$unread = self::unread();
		$items['entries'] = array(
			'title' => $unread ? sprintf( /* translators: %d: number of unread form entries. */ __( 'Form entries (%d new)', 'baza-helper' ), $unread ) : __( 'Form entries', 'baza-helper' ),
			'href'  => self::url(),
		);
		return $items;
	}

	/** The admin pages of this tool: the entries, and Journey analytics where that page exists (it is not in the WordPress.org build). */
	public static function pages(): array {
		return class_exists( '\\BazaHelper\\JourneyPage' ) ? array( self::PAGE, \BazaHelper\JourneyPage::PAGE ) : array( self::PAGE );
	}

	/** The classes the plugin's own admin styles hang on, so this page wears the same header and look as its settings screen. */
	public static function body_class( string $classes ): string {
		return isset( $_GET['page'] ) && in_array( sanitize_key( wp_unslash( $_GET['page'] ) ), self::pages(), true ) ? $classes . ' baza-helper-body baza-helper-admin-page baza-helper-settings-page' . ( 'dark' === baza_helper_admin_scheme() ? ' bbc-theme-dark' : '' ) : $classes; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation state.
	}


	public static function assets( string $hook ): void {
		if ( ! in_array( $hook, array_map( static fn( $page ) => 'baza-helper_page_' . $page, self::pages() ), true ) ) {
			return;
		}
		// The colour scheme button of the header.
		\BazaHelper\Assets::admin();
		wp_localize_script(
			\BazaHelper\Assets::ADMIN,
			'bazaHelperShell',
			array(
				'scheme' => array(
					'auto'  => __( 'Appearance: automatic', 'baza-helper' ),
					'light' => __( 'Appearance: light', 'baza-helper' ),
					'dark'  => __( 'Appearance: dark', 'baza-helper' ),
				),
			)
		);
		\BazaHelper\Assets::script( 'entries' );
		wp_localize_script(
			'baza-helper-entries',
			'bazaHelperEntries',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'saving' => __( 'Saving…', 'baza-helper' ),
				'error' => __( 'Could not save. Try again.', 'baza-helper' ),
				'deleteAsk' => __( 'Delete this entry?', 'baza-helper' ),
				'deleteFail' => __( 'Could not delete the entry. Try again.', 'baza-helper' ),
			)
		);
	}

	/** The form filter of a page's header: a small pill with the filter icon and the forms' names, sending its own GET form. */
	public static function header_filter( string $page, string $form, array $keep = array() ): string {
		$html  = '<form class="baza-helper-header-filter" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
		$html .= '<input type="hidden" name="page" value="' . esc_attr( $page ) . '">';
		foreach ( $keep as $name => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		$html .= baza_helper_ui_icon( 'filter', 16 );
		$html .= '<select name="form" aria-label="' . esc_attr__( 'Form', 'baza-helper' ) . '" title="' . esc_attr__( 'Show the entries of one form', 'baza-helper' ) . '" data-baza-helper-autosubmit' . ( '' !== $form ? ' class="is-set"' : '' ) . '>';
		$html .= '<option value="">' . esc_html__( 'All forms', 'baza-helper' ) . '</option>';
		foreach ( self::forms() as $name ) {
			$html .= '<option value="' . esc_attr( $name ) . '"' . selected( $form, $name, false ) . '>' . esc_html( $name ) . '</option>';
		}
		return $html . '</select>' . baza_helper_ui_icon( 'chevron-down', 14 ) . '</form>';
	}

	/** The CSV export as an icon button of the header. */
	public static function header_export( string $form ): string {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=baza_helper_entries_csv&form=' . rawurlencode( $form ) ), 'baza_helper_entries' );
		return '<a class="bbc-action" href="' . esc_url( $url ) . '" title="' . esc_attr__( 'Export CSV', 'baza-helper' ) . '">' . baza_helper_ui_icon( 'download', 18 ) . '<span class="screen-reader-text">' . esc_html__( 'Export CSV', 'baza-helper' ) . '</span></a>';
	}

	/**
	 * The plugin's header (logo, name, version) under the notices line, shared by the pages of this tool. $tools is the page's own controls,
	 * already escaped (the filter, the export); the same icon buttons as the settings screen follow them (documentation, account).
	 */
	public static function page_header( string $tools = '' ): void {
		?>
		<?php // Other plugins' notices are put after this line by WordPress, above the page's own header. ?>
		<hr class="wp-header-end">
		<div class="baza-helper-header">
			<div class="baza-helper-header-logo"><a href="<?php echo esc_url( admin_url( 'admin.php?page=baza-helper&section=dashboard' ) ); ?>" aria-label="<?php esc_attr_e( 'Dashboard', 'baza-helper' ); ?>"><?php echo wp_kses( function_exists( 'baza_helper_admin_logo_svg' ) ? baza_helper_admin_logo_svg() : '', baza_helper_allowed_html() ); ?></a></div>
			<div class="baza-helper-header-content">
				<div class="baza-helper-header-name"><?php esc_html_e( 'Baza Helper', 'baza-helper' ); ?></div>
				<div class="baza-helper-header-meta"><span class="bbc-header-version"><?php echo esc_html( BAZA_HELPER_VERSION ); ?></span></div>
			</div>
			<div class="baza-helper-header-actions">
				<div class="baza-helper-header-buttons">
					<?php echo wp_kses( $tools, baza_helper_allowed_html() ); ?>
					<?php \BazaHelper\TipsPanel::button(); ?>
					<?php if ( Notices::all() ) : ?>
						<button type="button" class="bbc-action baza-helper-notices-toggle" aria-expanded="false" aria-controls="baza-helper-notices-panel" title="<?php esc_attr_e( 'Notices from WordPress and other plugins', 'baza-helper' ); ?>">
							<?php echo wp_kses( baza_helper_ui_icon( 'bell', 18 ), baza_helper_allowed_html() ); ?>
							<span class="baza-helper-notices-count"><?php echo esc_html( (string) Notices::count() ); ?></span>
							<span class="screen-reader-text"><?php esc_html_e( 'Notices', 'baza-helper' ); ?></span>
						</button>
					<?php endif; ?>
					<?php if ( defined( 'BAZA_HELPER_DOCS_URL' ) ) : ?>
						<a href="<?php echo esc_url( BAZA_HELPER_DOCS_URL ); ?>" target="_blank" rel="noopener noreferrer" class="bbc-action" title="<?php esc_attr_e( 'Documentation', 'baza-helper' ); ?>"><?php echo wp_kses( baza_helper_ui_icon( 'book', 18 ), baza_helper_allowed_html() ); ?></a>
					<?php endif; ?>
					<?php if ( function_exists( 'baza_helper_plugin_defined' ) && baza_helper_plugin_defined( 'ACCOUNT_URL' ) && '' !== baza_helper_plugin_function( 'get_account_lang' ) ) : ?>
						<a href="<?php echo esc_url( baza_helper_plugin_const( 'ACCOUNT_URL' ) . '/login?lang=' . baza_helper_plugin_call( 'get_account_lang' ) ); ?>" target="_blank" rel="noopener noreferrer" class="bbc-action" title="<?php esc_attr_e( 'Account', 'baza-helper' ); ?>"><?php echo wp_kses( baza_helper_ui_icon( 'user', 18 ), baza_helper_allowed_html() ); ?></a>
					<?php endif; ?>
					<?php echo wp_kses( baza_helper_scheme_button(), baza_helper_allowed_html() ); ?>
				</div>
			</div>
		</div>
		<?php if ( Notices::all() ) : ?>
			<div id="baza-helper-notices-panel" class="baza-helper-notices-panel" hidden>
				<?php foreach ( Notices::all() as $baza_helper_notice ) : ?>
					<div class="baza-helper-notices-item"><?php echo wp_kses_post( $baza_helper_notice ); ?></div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php
	}

	/** A short line of the fields, for the list. */
	private static function summary( array $fields ): string {
		$parts = array();
		foreach ( array_slice( $fields, 0, 3, true ) as $label => $text ) {
			$parts[] = $label . ': ' . mb_strimwidth( $text, 0, 60, '…' );
		}
		return implode( ', ', $parts );
	}

	public static function render(): void {
		if ( ! Access::can() ) {
			wp_die( esc_html__( 'Access denied.', 'baza-helper' ), 403 );
		}
		$form  = isset( $_GET['form'] ) ? sanitize_text_field( wp_unslash( $_GET['form'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A filter, not an action.
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$view  = isset( $_GET['view'] ) ? absint( $_GET['view'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$args  = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'private',
			'posts_per_page' => self::PER_PAGE,
			'paged'          => $paged,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( '' !== $form ) {
			$args['meta_query'] = array( array( 'key' => '_baza_helper_form', 'value' => $form ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One filter on a small private list.
		}
		$query = new \WP_Query( $args );
		$open  = $view ? get_post( $view ) : null;
		if ( $open && self::POST_TYPE === $open->post_type ) {
			update_post_meta( $open->ID, '_baza_helper_read', 1 );
			wp_cache_delete( 'baza_helper_entries_unread', 'baza_helper' );
		} else {
			$open = null;
		}
		$s = self::settings();
		?>
		<div class="wrap baza-helper-wrap baza-helper-ui baza-helper-entries"<?php echo wp_kses( baza_helper_admin_scheme_attr(), baza_helper_allowed_html() ); ?>>
			<?php self::page_header( self::header_filter( self::PAGE, $form ) . self::header_export( $form ) ); ?>
			<header class="baza-helper-entries-head">
				<h1><?php esc_html_e( 'Form entries', 'baza-helper' ); ?></h1>
			</header>

			<?php // Two tabs: the entries, and the settings of the list. Switched by entries.js. ?>
			<div class="baza-helper-journey-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Form entries', 'baza-helper' ); ?>">
				<button type="button" role="tab" class="baza-helper-journey-tab is-active" id="baza-helper-entries-tab-entries" aria-controls="baza-helper-entries-panel-entries" aria-selected="true" data-entries-tab="entries"><?php esc_html_e( 'Entries', 'baza-helper' ); ?></button>
				<button type="button" role="tab" class="baza-helper-journey-tab" id="baza-helper-entries-tab-settings" aria-controls="baza-helper-entries-panel-settings" aria-selected="false" tabindex="-1" data-entries-tab="settings"><?php esc_html_e( 'Settings', 'baza-helper' ); ?></button>
			</div>
			<div class="baza-helper-journey-panel" role="tabpanel" id="baza-helper-entries-panel-entries" aria-labelledby="baza-helper-entries-tab-entries" data-entries-panel="entries">
			<?php if ( $open ) : ?>
				<section class="baza-helper-entries-card baza-helper-entries-open">
					<div class="baza-helper-entries-card-head">
						<h2><?php echo esc_html( $open->post_title ); ?></h2>
						<a class="baza-helper-entries-close" href="<?php echo esc_url( self::url( array_filter( array( 'form' => $form, 'paged' => $paged > 1 ? $paged : '' ) ) ) ); ?>"><?php esc_html_e( 'Close', 'baza-helper' ); ?></a>
					</div>
					<p class="baza-helper-entries-meta">
						<?php echo esc_html( Time::full( (int) get_post_timestamp( $open ) ) ); ?>,
						<?php echo esc_html( (string) get_post_meta( $open->ID, '_baza_helper_plugin', true ) ); ?>
						<?php
						$name = (string) get_post_meta( $open->ID, '_baza_helper_form', true );
						echo '' !== $name ? ', ' . esc_html( $name ) : '';
						$url = (string) get_post_meta( $open->ID, '_baza_helper_url', true );
						if ( '' !== $url ) {
							echo ', <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( wp_parse_url( $url, PHP_URL_PATH ) ?: $url ) . '</a>';
						}
						$ip = (string) get_post_meta( $open->ID, '_baza_helper_ip', true );
						echo '' !== $ip ? ', ' . esc_html( $ip ) : '';
						?>
					</p>
					<dl class="baza-helper-entries-fields">
						<?php
						foreach ( self::fields_of( $open ) as $label => $text ) :
							// A field name that is a code (issue-choice) is shown as words; a long log (a visitor's journey) folds away.
							$baza_helper_label = preg_match( '/^[a-z0-9_-]+$/', (string) $label ) ? ucfirst( str_replace( array( '-', '_' ), ' ', (string) $label ) ) : (string) $label;
							$baza_helper_lines = substr_count( (string) $text, "\n" ) + 1;
							?>
							<?php $baza_helper_journey = strlen( (string) $text ) > 40 && EntryJourney::looks_like( (string) $text ) ? EntryJourney::parse( (string) $text ) : null; ?>
							<div<?php echo $baza_helper_journey ? ' class="is-journey"' : ''; ?>>
								<dt><?php echo esc_html( $baza_helper_label ); ?></dt>
								<dd>
									<?php if ( $baza_helper_journey ) : ?>
										<?php echo wp_kses( EntryJourney::timeline( $baza_helper_journey, (string) $label ), baza_helper_allowed_html() ); ?>
									<?php elseif ( $baza_helper_lines > 8 ) : ?>
										<?php $baza_helper_first = strtok( (string) $text, "\n" ); ?>
										<?php
										$baza_helper_fold_title = esc_html( (string) $baza_helper_first ) . ' <span>' . esc_html( sprintf( /* translators: %d: number of lines. */ _n( '%d line', '%d lines', $baza_helper_lines, 'baza-helper' ), $baza_helper_lines ) ) . '</span>';
										echo wp_kses( baza_helper_accordion_html( $baza_helper_fold_title, '<pre>' . esc_html( (string) $text ) . '</pre>', false, 'baza-helper-entries-fold' ), baza_helper_allowed_html() );
										?>
									<?php else : ?>
										<?php echo wp_kses( nl2br( esc_html( $text ) ), array( 'br' => array() ) ); ?>
									<?php endif; ?>
								</dd>
							</div>
						<?php endforeach; ?>
					</dl>
					<?php $baza_helper_kept = self::files_of( (int) $open->ID ); ?>
					<?php if ( $baza_helper_kept ) : ?>
						<h3 class="baza-helper-entries-files-title"><?php esc_html_e( 'Files', 'baza-helper' ); ?></h3>
						<ul class="baza-helper-entries-files">
							<?php
							foreach ( $baza_helper_kept as $baza_helper_n => $baza_helper_file ) :
								$baza_helper_url = wp_nonce_url( add_query_arg( array( 'action' => 'baza_helper_entries_file', 'id' => (int) $open->ID, 'n' => (int) $baza_helper_n ), admin_url( 'admin-post.php' ) ), 'baza_helper_entries' );
								$baza_helper_img = in_array( strtolower( pathinfo( (string) $baza_helper_file['name'], PATHINFO_EXTENSION ) ), array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif' ), true );
								?>
								<?php if ( $baza_helper_img ) : ?>
									<li class="has-thumb"><a class="baza-helper-entries-thumb" href="<?php echo esc_url( add_query_arg( 'inline', 1, $baza_helper_url ) ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( add_query_arg( 'inline', 1, $baza_helper_url ) ); ?>" alt="<?php echo esc_attr( $baza_helper_file['name'] ); ?>" loading="lazy"></a> <a href="<?php echo esc_url( $baza_helper_url ); ?>"><?php echo esc_html( $baza_helper_file['name'] ); ?></a> <span><?php echo esc_html( size_format( (int) $baza_helper_file['size'] ) ); ?></span></li>
									<?php continue; ?>
								<?php endif; ?>
								<li><a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'baza_helper_entries_file', 'id' => (int) $open->ID, 'n' => (int) $baza_helper_n ), admin_url( 'admin-post.php' ) ), 'baza_helper_entries' ) ); ?>"><?php echo esc_html( $baza_helper_file['name'] ); ?></a> <span><?php echo esc_html( size_format( (int) $baza_helper_file['size'] ) ); ?></span></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<section class="baza-helper-entries-card">
				<?php if ( ! $query->have_posts() ) : ?>
					<p class="baza-helper-entries-empty"><?php esc_html_e( 'No entries yet. They appear here when a visitor sends a form made with Contact Form 7, Elementor, WPForms, Gravity Forms or Fluent Forms, or when a customer places a WooCommerce order.', 'baza-helper' ); ?></p>
				<?php else : ?>
					<table class="baza-helper-entries-table" data-nonce="<?php echo esc_attr( wp_create_nonce( 'baza_helper_entries' ) ); ?>">
						<thead><tr><th><?php esc_html_e( 'Date', 'baza-helper' ); ?></th><th><?php esc_html_e( 'From', 'baza-helper' ); ?></th><th><?php esc_html_e( 'Form', 'baza-helper' ); ?></th><th><?php esc_html_e( 'Message', 'baza-helper' ); ?></th><th></th></tr></thead>
						<tbody>
						<?php
						foreach ( $query->posts as $post ) :
							$unread = '0' === (string) get_post_meta( $post->ID, '_baza_helper_read', true );
							?>
							<tr class="<?php echo $unread ? 'is-unread' : ''; ?>">
								<td><?php echo esc_html( Time::smart( (int) get_post_timestamp( $post ) ) ); ?></td>
								<td><a href="<?php echo esc_url( self::url( array_filter( array( 'view' => $post->ID, 'form' => $form, 'paged' => $paged > 1 ? $paged : '' ) ) ) ); ?>"><?php echo esc_html( $post->post_title ); ?></a></td>
								<td><?php echo esc_html( (string) get_post_meta( $post->ID, '_baza_helper_form', true ) ); ?><span class="baza-helper-entries-plugin"><?php echo esc_html( (string) get_post_meta( $post->ID, '_baza_helper_plugin', true ) ); ?></span></td>
								<td class="baza-helper-entries-summary"><?php echo esc_html( self::summary( self::fields_of( $post ) ) ); ?></td>
								<td class="baza-helper-entries-actions">
									<button type="button" class="baza-helper-entries-button" data-entry-delete="<?php echo esc_attr( (string) $post->ID ); ?>"><?php esc_html_e( 'Delete', 'baza-helper' ); ?></button>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php
					$links = paginate_links(
						array(
							'base'      => add_query_arg( 'paged', '%#%', self::url( array_filter( array( 'form' => $form ) ) ) ),
							'format'    => '',
							'current'   => $paged,
							'total'     => (int) $query->max_num_pages,
							'prev_text' => __( 'Previous', 'baza-helper' ),
							'next_text' => __( 'Next', 'baza-helper' ),
						)
					);
					if ( $links ) {
						echo '<nav class="baza-helper-entries-pages">' . wp_kses_post( $links ) . '</nav>';
					}
					?>
				<?php endif; ?>
			</section>

			</div>

			<div class="baza-helper-journey-panel" role="tabpanel" id="baza-helper-entries-panel-settings" aria-labelledby="baza-helper-entries-tab-settings" data-entries-panel="settings" hidden>
			<section class="baza-helper-entries-card">
				<h2><?php esc_html_e( 'Storage', 'baza-helper' ); ?></h2>
				<form class="baza-helper-entries-settings" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-entries-save>
					<input type="hidden" name="action" value="baza_helper_entries_settings">
					<input type="hidden" name="scope" value="storage">
					<?php wp_nonce_field( 'baza_helper_entries' ); ?>
					<?php // The same fields as the plugin's settings screens, so a switch and a number look like they do there. ?>
					<div class="baza-helper-landing-admin baza-helper-site-tools">
						<div class="baza-helper-fields">
							<div class="baza-helper-field">
								<label for="baza-helper-entries-days"><?php esc_html_e( 'Delete entries older than (days, 0 keeps them)', 'baza-helper' ); ?></label>
								<div class="baza-helper-field-input"><input id="baza-helper-entries-days" type="number" min="0" max="3650" name="keep_days" value="<?php echo esc_attr( (string) $s['keep_days'] ); ?>"></div>
							</div>
							<div class="baza-helper-field">
								<label for="baza-helper-entries-ip"><?php esc_html_e( 'Keep the visitor\'s IP address (personal data: say so in your privacy policy)', 'baza-helper' ); ?></label>
								<div class="baza-helper-field-input"><input id="baza-helper-entries-ip" type="checkbox" name="store_ip" value="1"<?php checked( $s['store_ip'], 1 ); ?>></div>
							</div>
						</div>
					</div>
					<button type="submit" class="baza-helper-entries-button is-primary"><?php esc_html_e( 'Save', 'baza-helper' ); ?></button>
				</form>
			</section>
			</div>
		</div>
		<?php
	}

	// ── Actions ───────────────────────────────────────────────────────

	private static function authorize(): void {
		if ( ! Access::can() ) {
			wp_die( esc_html__( 'Access denied.', 'baza-helper' ), 403 );
		}
		check_admin_referer( 'baza_helper_entries' );
	}

	/** Deletes one entry. Answers JSON when it is called by admin-ajax (the Delete button of the list), else goes back to the page. */
	public static function handle_delete(): void {
		$ajax = wp_doing_ajax();
		if ( $ajax ) {
			if ( ! Access::can() ) {
				wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
			}
			check_ajax_referer( 'baza_helper_entries' );
		} else {
			self::authorize();
		}
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		$post = $id ? get_post( $id ) : null;
		if ( $post && self::POST_TYPE === $post->post_type ) {
			wp_delete_post( $id, true );
			wp_cache_delete( 'baza_helper_entries_unread', 'baza_helper' );
		}
		if ( $ajax ) {
			wp_send_json_success( array( 'id' => $id ) );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Saves the settings of a card. The form says which one it is (`scope`): `storage` (Form entries, Settings) or `collecting`
	 * (Journey analytics, Collecting). Answers JSON when it is called by admin-ajax, else goes back to the page.
	 */
	public static function handle_settings(): void {
		$ajax = wp_doing_ajax();
		if ( ! Access::can() ) {
			$ajax ? wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 ) : wp_die( esc_html__( 'Access denied.', 'baza-helper' ), 403 );
		}
		$ajax ? check_ajax_referer( 'baza_helper_entries' ) : check_admin_referer( 'baza_helper_entries' );
		$scope = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : 'storage'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		if ( 'storage' === $scope ) {
			$saved['keep_days'] = isset( $_POST['keep_days'] ) ? max( 0, min( 3650, absint( $_POST['keep_days'] ) ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
			$saved['store_ip']  = empty( $_POST['store_ip'] ) ? 0 : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		}
		update_option( self::OPTION, $saved, false );
		if ( $ajax ) {
			wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
		}
		wp_safe_redirect( 'collecting' === $scope && class_exists( '\\BazaHelper\\JourneyPage' ) ? admin_url( 'admin.php?page=' . \BazaHelper\JourneyPage::PAGE . '#collecting' ) : self::url() );
		exit;
	}

	public static function handle_csv(): void {
		if ( ! Access::can() ) {
			wp_die( esc_html__( 'Access denied.', 'baza-helper' ), 403 );
		}
		check_admin_referer( 'baza_helper_entries' );
		$form  = isset( $_GET['form'] ) ? sanitize_text_field( wp_unslash( $_GET['form'] ) ) : '';
		$args  = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'private',
			'posts_per_page' => 5000,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( '' !== $form ) {
			$args['meta_query'] = array( array( 'key' => '_baza_helper_form', 'value' => $form ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One filter, an export.
		}
		$posts  = get_posts( $args );
		$labels = array();
		foreach ( $posts as $post ) {
			foreach ( array_keys( self::fields_of( $post ) ) as $label ) {
				$labels[ $label ] = true;
			}
		}
		$labels = array_keys( $labels );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="form-entries-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A stream to the browser.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- So a spreadsheet reads it as UTF-8.
		fputcsv( $out, array_merge( array( 'Date', 'Form', 'Plugin', 'Page' ), $labels ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
		foreach ( $posts as $post ) {
			$fields = self::fields_of( $post );
			$row    = array( $post->post_date, get_post_meta( $post->ID, '_baza_helper_form', true ), get_post_meta( $post->ID, '_baza_helper_plugin', true ), get_post_meta( $post->ID, '_baza_helper_url', true ) );
			foreach ( $labels as $label ) {
				$value = $fields[ $label ] ?? '';
				// A cell that starts with = + - @ would run as a formula in a spreadsheet.
				$row[] = preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
			}
			fputcsv( $out, $row ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
		}
		exit;
	}

	/** Deletes what is older than the days set (daily). */
	public static function cleanup(): void {
		$days = self::settings()['keep_days'];
		if ( $days < 1 ) {
			return;
		}
		$old = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'date_query'     => array( array( 'before' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ),
			)
		);
		foreach ( $old as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}
}

Entries::boot();
