<?php
/**
 * Privacy: the text Baza Helper adds to the suggested privacy policy (Settings > Privacy), and the personal data exporter and
 * eraser for the form entries the plugin keeps (Tools > Export / Erase Personal Data find an entry by the e-mail address in it).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Privacy {

	private const PER_PAGE = 20;

	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'policy' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'register_eraser' ) );
	}

	/** The suggested policy text: what the plugin keeps, what it sends and when. */
	public static function policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<h2>' . esc_html__( 'Form entries', 'baza-helper' ) . '</h2>';
		$text .= '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text. Check it against the tools you switched on.', 'baza-helper' ) . '</p>';
		$text .= '<p>' . esc_html__( 'When you send a form on this site, the plugin Baza Helper may keep what you wrote in the form, the address of the page it was sent from and the date in this site\'s database, so the site owner can read it. Uploaded files are kept in a folder that is closed to the web. If the site owner switched it on, your IP address is kept with the entry. Entries are deleted after the number of days the site owner chose, or when the site owner deletes them.', 'baza-helper' ) . '</p>';
		$text .= '<h2>' . esc_html__( 'Cookies and analytics', 'baza-helper' ) . '</h2>';
		$text .= '<p>' . esc_html__( 'The cookie banner stores your choice in a cookie. Google Analytics, Google Tag Manager, Meta Pixel and Microsoft Clarity are loaded only if the site owner enabled them and, by default, only after you accepted the matching category. These services receive your IP address and information about your visit; their privacy policies apply.', 'baza-helper' ) . '</p>';
		$text .= '<h2>' . esc_html__( 'Login security', 'baza-helper' ) . '</h2>';
		$text .= '<p>' . esc_html__( 'If the login protection is on, failed login attempts are counted by IP address for a short time to block guessing of passwords.', 'baza-helper' ) . '</p>';
		$text .= '<h2>' . esc_html__( 'Other services', 'baza-helper' ) . '</h2>';
		$text .= '<p>' . esc_html__( 'If the site owner connected them, new form entries can be sent to a messenger (Telegram, WhatsApp, Viber), and page text can be sent to a translation service chosen by the site owner. Fonts the site owner picked from Google Fonts are copied to this site, so your browser does not contact Google for them; where the "connect early" option is on, your browser may open a connection to Google Fonts.', 'baza-helper' ) . '</p>';
		wp_add_privacy_policy_content( 'Baza Helper', wp_kses_post( $text ) );
	}

	public static function register_exporter( array $exporters ): array {
		if ( class_exists( '\\BazaHelper\\Entries' ) ) {
			$exporters['baza-helper-entries'] = array(
				'exporter_friendly_name' => __( 'Baza Helper form entries', 'baza-helper' ),
				'callback'               => array( self::class, 'export' ),
			);
		}
		return $exporters;
	}

	public static function register_eraser( array $erasers ): array {
		if ( class_exists( '\\BazaHelper\\Entries' ) ) {
			$erasers['baza-helper-entries'] = array(
				'eraser_friendly_name' => __( 'Baza Helper form entries', 'baza-helper' ),
				'callback'             => array( self::class, 'erase' ),
			);
		}
		return $erasers;
	}

	/** @return int[] Entry ids that mention the address (a page of them). */
	private static function find( string $email, int $page ): array {
		if ( ! is_email( $email ) ) {
			return array();
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => Entries::POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => self::PER_PAGE,
					'paged'          => max( 1, $page ),
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'fields'         => 'ids',
					's'              => $email,
					'no_found_rows'  => true,
				)
			)
		);
	}

	/**
	 * Personal data exporter: the fields of every entry that carries the address.
	 *
	 * @return array{data:array<int,array<string,mixed>>,done:bool}
	 */
	public static function export( string $email, int $page = 1 ): array {
		$ids   = self::find( $email, $page );
		$items = array();
		foreach ( $ids as $id ) {
			$post   = get_post( $id );
			$fields = $post ? json_decode( (string) $post->post_content, true ) : null;
			$data   = array();
			foreach ( is_array( $fields ) ? $fields : array() as $label => $value ) {
				$data[] = array(
					'name'  => (string) $label,
					'value' => is_scalar( $value ) ? (string) $value : wp_json_encode( $value ),
				);
			}
			$data[] = array( 'name' => __( 'Form', 'baza-helper' ), 'value' => (string) get_post_meta( $id, '_baza_helper_form', true ) );
			$data[] = array( 'name' => __( 'Page', 'baza-helper' ), 'value' => (string) get_post_meta( $id, '_baza_helper_url', true ) );
			$data[] = array( 'name' => __( 'Date', 'baza-helper' ), 'value' => $post ? $post->post_date_gmt : '' );
			$ip     = (string) get_post_meta( $id, '_baza_helper_ip', true );
			if ( '' !== $ip ) {
				$data[] = array( 'name' => __( 'IP address', 'baza-helper' ), 'value' => $ip );
			}
			foreach ( Entries::files_of( $id ) as $file ) {
				$data[] = array( 'name' => __( 'File', 'baza-helper' ), 'value' => (string) $file['name'] );
			}
			$items[] = array(
				'group_id'          => 'baza-helper-entries',
				'group_label'       => __( 'Form entries', 'baza-helper' ),
				'group_description' => __( 'Entries of forms sent on this site, kept by Baza Helper.', 'baza-helper' ),
				'item_id'           => 'baza-helper-entry-' . $id,
				'data'              => $data,
			);
		}
		return array(
			'data' => $items,
			'done' => count( $ids ) < self::PER_PAGE,
		);
	}

	/**
	 * Personal data eraser: deletes the entries that carry the address (their files go with them).
	 *
	 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
	 */
	public static function erase( string $email, int $page = 1 ): array {
		// Deleted entries drop out of the list, so the next page is always the first one again.
		unset( $page );
		$ids     = self::find( $email, 1 );
		$removed = false;
		foreach ( $ids as $id ) {
			if ( wp_delete_post( $id, true ) ) {
				$removed = true;
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $ids ) < self::PER_PAGE,
		);
	}
}

Privacy::boot();
