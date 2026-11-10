<?php
/**
 * Ajax endpoints of the translation tool and the buttons it adds to the block editor.
 *
 * Every endpoint needs the Helper access right and the nonce. Keys never leave the server: the screen is
 * told only whether one is saved and its last four characters.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Translate;

defined( 'ABSPATH' ) || exit;

final class Admin {

	public static function boot(): void {
		foreach ( array( 'save', 'test', 'find', 'enqueue', 'next', 'status', 'queue', 'spell', 'reset_prompt', 'copy_data' ) as $action ) {
			add_action( 'wp_ajax_baza_helper_translate_' . $action, array( self::class, 'ajax_' . $action ) );
		}
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor' ) );
	}

	/** Only an administrator who is allowed to use Baza Helper; the nonce is checked in each endpoint. */
	private static function allow(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
	}

	private static function fail( $error ): void {
		wp_send_json_error( array( 'message' => is_wp_error( $error ) ? $error->get_error_message() : (string) $error ), 400 );
	}

	/** The settings screen's own Save button (the same nonce as every other Helper tab). */
	public static function ajax_save(): void {
		self::allow();
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by check_ajax_referer() above; every value is sanitised in Settings::save().
		$posted = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? \BazaHelper\Request::post_array( 'settings' ) : array();
		// A key never contains spaces: text pasted into the field by mistake (an error message, a sentence) is refused.
		foreach ( Providers::all() as $id => $def ) {
			foreach ( $def['fields'] as $field ) {
				$value = isset( $posted['providers'][ $id ][ $field['key'] ] ) ? trim( (string) $posted['providers'][ $id ][ $field['key'] ] ) : '';
				if ( 'secret' === $field['type'] && '' !== $value && preg_match( '/\s/', $value ) ) {
					/* translators: %s: service name. */
					self::fail( sprintf( __( 'The key for %s contains spaces, so it is not a key: something else was pasted into the field. Paste the key itself.', 'baza-helper' ), $def['name'] ) );
				}
			}
		}
		Settings::save( $posted );
		wp_send_json_success(
			array(
				'message'   => __( 'Settings saved.', 'baza-helper' ),
				'providers' => Settings::for_screen(),
			)
		);
	}

	/** Ask the saved service for a tiny translation to see that the key works. */
	public static function ajax_test(): void {
		self::allow();
		check_ajax_referer( 'baza_helper_translate', 'nonce' );
		$id = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		if ( ! isset( Providers::all()[ $id ] ) ) {
			self::fail( __( 'Unknown service.', 'baza-helper' ) );
		}
		$cfg = Settings::provider( $id );
		// What is typed in the card is tested as it is (never saved here); a field left empty uses the saved value.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by check_ajax_referer() above; each value is sanitised below.
		$typed = isset( $_POST['cfg'] ) && is_array( $_POST['cfg'] ) ? \BazaHelper\Request::post_array( 'cfg' ) : array();
		foreach ( Providers::all()[ $id ]['fields'] as $field ) {
			$k = $field['key'];
			if ( 'secret' === $field['type'] && isset( $typed[ $k ] ) && preg_match( '/\s/', trim( (string) $typed[ $k ] ) ) ) {
				self::fail( __( 'The key contains spaces, so it is not a key: something else was pasted into the field. Paste the key itself.', 'baza-helper' ) );
			}
			if ( isset( $typed[ $k ] ) && '' !== trim( (string) $typed[ $k ] ) ) {
				$cfg[ $k ] = 'endpoint' === $k ? esc_url_raw( trim( (string) $typed[ $k ] ) ) : sanitize_text_field( (string) $typed[ $k ] );
			}
		}
		// Trying a service does not need it to be switched on or saved yet.
		$cfg['enabled'] = 1;
		if ( ! Providers::ready( $id, $cfg ) ) {
			$def     = Providers::all()[ $id ];
			$missing = array();
			foreach ( $def['fields'] as $field ) {
				$k = $field['key'];
				if ( 'ollama' === $id && 'key' === $k || 'libretranslate' === $id && 'key' === $k ) {
					continue; }
				if ( '' === trim( (string) ( $cfg[ $k ] ?? Providers::default_of( $id, $k ) ) ) && ( 'endpoint' !== $k || 'custom' === $id ) && ( 'region' !== $k ) ) {
					$missing[] = $field['label']; }
			}
			self::fail(
				$missing
					/* translators: %s: names of the empty fields. */
					? sprintf( __( 'Fill in: %s.', 'baza-helper' ), implode( ', ', $missing ) )
					: __( 'This service is not fully set up yet.', 'baza-helper' )
			);
		}
		$def    = Providers::all()[ $id ];
		$result = 'ai' === $def['kind'] ? Providers::chat( $id, $cfg, 'Translate the text from English to German. Answer with the translation only.', 'Good morning' ) : Providers::machine( $id, $cfg, array( 'Good morning' ), 'en', 'de' );
		if ( is_wp_error( $result ) ) {
			self::fail( $result );
		}
		$text = is_array( $result ) ? (string) ( $result[0] ?? '' ) : (string) $result;
		wp_send_json_success(
			array(
				/* translators: 1: service, 2: its answer. */
				'message' => sprintf( __( '%1$s works. “Good morning” became “%2$s”.', 'baza-helper' ), $def['name'], trim( $text ) ),
			)
		);
	}

	/** Posts or terms to pick from. */
	public static function ajax_find(): void {
		self::allow();
		check_ajax_referer( 'baza_helper_translate', 'nonce' );
		$kind   = isset( $_POST['kind'] ) && 'term' === $_POST['kind'] ? 'term' : 'post';
		$type   = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		$search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$items  = array();
		if ( 'term' === $kind ) {
			if ( ! taxonomy_exists( $type ) ) {
				self::fail( __( 'Unknown type.', 'baza-helper' ) );
			}
			$terms = get_terms(
				array(
					'taxonomy'   => $type,
					'hide_empty' => false,
					'search'     => $search,
					'number'     => 100,
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$items[] = array(
					'id'    => (int) $term->term_id,
					'title' => (string) $term->name,
					'lang'  => function_exists( 'pll_get_term_language' ) ? (string) pll_get_term_language( $term->term_id, 'slug' ) : '',
				);
			}
		} else {
			if ( ! post_type_exists( $type ) ) {
				self::fail( __( 'Unknown type.', 'baza-helper' ) );
			}
			$posts = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					's'              => $search,
					'posts_per_page' => 100,
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);
			foreach ( $posts as $post ) {
				$items[] = array(
					'id'    => (int) $post->ID,
					'title' => '' !== $post->post_title ? $post->post_title : __( '(untitled)', 'baza-helper' ),
					'lang'  => Content::post_language( $post->ID ),
				);
			}
		}
		wp_send_json_success( array( 'items' => $items ) );
	}

	public static function ajax_enqueue(): void {
		self::allow();
		check_ajax_referer( 'baza_helper_translate', 'nonce' );
		if ( ! Settings::configured() ) {
			self::fail( __( 'Connect a translation service first.', 'baza-helper' ) );
		}
		$kind     = isset( $_POST['kind'] ) && 'term' === $_POST['kind'] ? 'term' : 'post';
		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		$ids      = isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', \BazaHelper\Request::post_array( 'ids' ) ) ) : array();
		$langs    = isset( $_POST['langs'] ) ? array_values( array_intersect( array_map( 'sanitize_text_field', \BazaHelper\Request::post_array( 'langs' ) ), array_keys( Content::languages() ) ) ) : array();
		if ( ! $ids || ! $langs ) {
			self::fail( __( 'Choose what to translate and into which languages.', 'baza-helper' ) );
		}
		$objects = array();
		foreach ( $ids as $id ) {
			if ( 'post' === $kind && ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$objects[] = array(
				'kind'     => $kind,
				'id'       => $id,
				'taxonomy' => $taxonomy,
			);
		}
		$added = Queue::add( $objects, $langs );
		wp_send_json_success(
			array(
				/* translators: %d: number of translations queued. */
				'message' => sprintf( _n( '%d translation queued.', '%d translations queued.', $added, 'baza-helper' ), $added ),
				'queue'   => self::queue_for_screen(),
			)
		);
	}

	/** Copy the data of the page's blocks (Carbon Fields and the like) into its translations. */
	public static function ajax_copy_data(): void {
		self::allow();
		check_ajax_referer( 'baza_helper_translate', 'nonce' );
		$id    = isset( $_POST['post'] ) ? absint( wp_unslash( $_POST['post'] ) ) : 0;
		$langs = isset( $_POST['langs'] ) ? array_values( array_intersect( array_map( 'sanitize_text_field', \BazaHelper\Request::post_array( 'langs' ) ), array_keys( Content::languages() ) ) ) : array();
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			self::fail( __( 'Access denied.', 'baza-helper' ) );
		}
		if ( ! $langs ) {
			self::fail( __( 'Choose at least one language.', 'baza-helper' ) );
		}
		$results = array();
		foreach ( $langs as $lang ) {
			$done      = DataCopy::copy( $id, $lang );
			$results[] = is_wp_error( $done )
				? array(
					'lang'    => $lang,
					'ok'      => false,
					'message' => $done->get_error_message(),
				)
				: array(
					'lang'    => $lang,
					'ok'      => true,
					'message' => $done['summary'],
					'edit'    => $done['edit'],
				);
		}
		wp_send_json_success( array( 'results' => $results ) );
	}

	/** Do the next waiting job now (the screen calls this in a loop while the owner watches). */
	public static function ajax_next(): void {
		self::allow();
		check_ajax_referer( 'baza_helper_translate', 'nonce' );
		$job = Queue::process_one();
		wp_send_json_success(
			array(
				'job'     => $job ? self::job_for_screen( $job ) : null,
				'waiting' => Queue::waiting(),
				'queue'   => self::queue_for_screen(),
			)
		);
	}

	public static function ajax_status(): void {
		self::allow();
		check_ajax_referer( 'baza_helper_translate', 'nonce' );
		wp_send_json_success(
			array(
				'waiting' => Queue::waiting(),
				'queue'   => self::queue_for_screen(),
			)
		);
	}

	public static function ajax_queue(): void {
		self::allow();
		check_ajax_referer( 'baza_helper_translate', 'nonce' );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'retry' === $do ) {
			Queue::retry();
		} elseif ( 'clear_all' === $do ) {
			Queue::clear( true );
		} else {
			Queue::clear( false );
		}
		wp_send_json_success(
			array(
				'waiting' => Queue::waiting(),
				'queue'   => self::queue_for_screen(),
			)
		);
	}

	public static function ajax_reset_prompt(): void {
		self::allow();
		check_ajax_referer( 'baza_helper_translate', 'nonce' );
		$which = isset( $_POST['which'] ) && 'spell' === $_POST['which'] ? 'spell' : 'translate';
		wp_send_json_success( array( 'prompt' => Engine::default_prompt( $which ) ) );
	}

	/** Proofread the texts the editor sends. */
	public static function ajax_spell(): void {
		self::allow();
		check_ajax_referer( 'baza_helper_translate', 'nonce' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by check_ajax_referer() above; only used as text to proofread, never stored or output.
		$texts = isset( $_POST['texts'] ) ? array_map( static fn( $text ): string => wp_kses_post( (string) $text ), \BazaHelper\Request::post_array( 'texts' ) ) : array();
		$lang  = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		$texts = array_slice( $texts, 0, 60, true );
		if ( ! $texts ) {
			wp_send_json_success( array( 'issues' => array() ) );
		}
		if ( '' === $lang ) {
			$lang = substr( determine_locale(), 0, 2 );
		}
		$issues = Engine::spellcheck( $texts, $lang );
		if ( is_wp_error( $issues ) ) {
			self::fail( $issues );
		}
		wp_send_json_success( array( 'issues' => $issues ) );
	}

	/** @param array<string,mixed> $job @return array<string,mixed> */
	private static function job_for_screen( array $job ): array {
		$edit = '';
		if ( 'done' === $job['status'] && $job['result'] ) {
			$edit = 'term' === $job['kind'] ? (string) get_edit_term_link( (int) $job['result'], (string) $job['taxonomy'] ) : (string) get_edit_post_link( (int) $job['result'], 'raw' );
		}
		return array(
			'id'      => $job['id'],
			'label'   => $job['label'],
			'to'      => $job['to'],
			'status'  => $job['status'],
			'message' => $job['message'],
			'edit'    => $edit,
		);
	}

	/** @return array<int,array<string,mixed>> Newest first. */
	private static function queue_for_screen(): array {
		return array_map( array( self::class, 'job_for_screen' ), array_reverse( Queue::all() ) );
	}

	/** The existing translations of a post: language code => post ID. @return array<string,int> */
	private static function twins( int $post_id ): array {
		$out = array();
		if ( ! $post_id ) {
			return $out;
		}
		foreach ( array_keys( Content::languages() ) as $code ) {
			$twin = Content::existing( $post_id, (string) $code );
			if ( $twin && $twin !== $post_id ) {
				$out[ (string) $code ] = $twin;
			}
		}
		return $out;
	}

	/** The Helper button and what it opens in the block editor's top bar. */
	public static function editor(): void {
		if ( ! \BazaHelper\Access::can() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'post' !== $screen->base ) {
			return;
		}
		$post_id = (int) get_the_ID();
		\BazaHelper\Assets::editor( 'editor-helper' );
		$ai = array_filter( Engine::ready_ids(), static fn( $id ) => 'ai' === Providers::all()[ $id ]['kind'] );
		wp_localize_script(
			'baza-helper-editor-helper',
			'bazaHelperEditorHelper',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'baza_helper_translate' ),
				'logo'       => BAZA_HELPER_URL . 'assets/images/logo-mark.svg',
				'settings'   => admin_url( 'admin.php?page=baza-helper&section=translate' ),
				'configured' => Settings::configured(),
				'spell'      => (bool) $ai,
				'post'       => $post_id,
				'current'    => $post_id ? Content::post_language( $post_id ) : '',
				'languages'  => Content::languages(),
				'targets'    => Settings::get()['targets'],
				'twins'      => self::twins( $post_id ),
				'canTranslate' => Settings::configured(),
				'i18n'       => array(
					'title'      => __( 'Baza Helper', 'baza-helper' ),
					'translate'  => __( 'Translate this page', 'baza-helper' ),
					'spell'      => __( 'Check spelling', 'baza-helper' ),
					'copyData'   => __( 'Copy block data to translations', 'baza-helper' ),
					'copyHint'   => __( 'Copies every field of the blocks that keep their data (Carbon Fields and similar) into the translations. Fields the translator already filled are not touched. Titles, names, labels and addresses of this site are filled in at once.', 'baza-helper' ),
					'copyHintApi' => __( 'A translation service is connected: the texts are translated as well.', 'baza-helper' ),
					'copyHintNoApi' => __( 'No translation service is connected: other texts stay empty for you to translate.', 'baza-helper' ),
					'copyStart'  => __( 'Copy', 'baza-helper' ),
					'copying'    => __( 'Copying…', 'baza-helper' ),
					'noTwins'    => __( 'This page has no translations yet. Translate it first.', 'baza-helper' ),
					'settings'   => __( 'Helper settings', 'baza-helper' ),
					'setup'      => __( 'Set up translation', 'baza-helper' ),
					'setupSpell' => __( 'Spelling needs an AI model: connect one', 'baza-helper' ),
					'saveFirst'  => __( 'Save the page first.', 'baza-helper' ),
					'into'       => __( 'Translate into', 'baza-helper' ),
					'start'      => __( 'Translate', 'baza-helper' ),
					'cancel'     => __( 'Close', 'baza-helper' ),
					'working'    => __( 'Translating…', 'baza-helper' ),
					'done'       => __( 'Done', 'baza-helper' ),
					'open'       => __( 'Open', 'baza-helper' ),
					'failed'     => __( 'Failed', 'baza-helper' ),
					'checking'   => __( 'Checking…', 'baza-helper' ),
					'clean'      => __( 'No mistakes found.', 'baza-helper' ),
					'fix'        => __( 'Fix', 'baza-helper' ),
					'fixAll'     => __( 'Fix all', 'baza-helper' ),
					'fixed'      => __( 'Fixed', 'baza-helper' ),
					'error'      => __( 'Request failed.', 'baza-helper' ),
					'none'       => __( 'Choose at least one language.', 'baza-helper' ),
					'unsaved'    => __( 'Unsaved changes are not translated. Save the page first.', 'baza-helper' ),
					'queued'     => __( 'Waiting', 'baza-helper' ),
				),
			)
		);
	}
}
