<?php
/**
 * Duplicate, the screens: the link under a row, the bulk action (copied in batches over ajax), the button in the editor, the admin bar item,
 * the settings handler. The copying itself is in duplicate.php.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class DuplicateAdmin {

	public const ACTION = 'baza_helper_duplicate';

	/** Query arguments that carry the result of a copy back to a list. */
	private const RESULT_ARGS = array( 'baza_helper_duplicated', 'baza_helper_dup_kind', 'baza_helper_dup_id', 'baza_helper_dup_failed', '_wpnonce' );

	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_single' ) );
		add_action( 'wp_ajax_baza_helper_duplicate_batch', array( self::class, 'ajax_batch' ) );
		add_action( 'wp_ajax_baza_helper_duplicate_save', array( self::class, 'ajax_save' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_assets' ) );
		add_action( 'post_submitbox_misc_actions', array( self::class, 'submitbox' ) );
		add_action( 'admin_bar_menu', array( self::class, 'admin_bar' ), 81 );
	}

	/** The address that makes one copy (with its own nonce). */
	public static function url( string $kind, int $id ): string {
		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'kind'     => $kind,
				'id'       => $id,
				'_wpnonce' => wp_create_nonce( self::ACTION . '_' . $kind . '_' . $id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	// ── Lists ────────────────────────────────────────────────────────────────

	public static function register(): void {
		add_filter( 'post_row_actions', array( self::class, 'post_row' ), 20, 2 );
		add_filter( 'page_row_actions', array( self::class, 'post_row' ), 20, 2 );
		foreach ( Duplicate::enabled_post_types() as $type ) {
			add_filter( "bulk_actions-edit-{$type}", array( self::class, 'bulk_option' ) );
			add_filter( "handle_bulk_actions-edit-{$type}", array( self::class, 'bulk_fallback' ), 10, 3 );
		}
		foreach ( Duplicate::enabled_taxonomies() as $taxonomy ) {
			add_filter( "{$taxonomy}_row_actions", array( self::class, 'term_row' ), 20, 2 );
			add_filter( "bulk_actions-edit-{$taxonomy}", array( self::class, 'bulk_option' ) );
		}
	}

	/** Puts a link into a row's actions, after Edit / Quick Edit. @param array<string,string> $actions @return array<string,string> */
	private static function add_action_link( array $actions, string $link ): array {
		$out   = array();
		$added = false;
		foreach ( $actions as $key => $html ) {
			$out[ $key ] = $html;
			if ( ! $added && ( 'inline hide-if-no-js' === $key || ( 'edit' === $key && ! isset( $actions['inline hide-if-no-js'] ) ) ) ) {
				$out['baza_helper_duplicate'] = $link;
				$added                        = true;
			}
		}
		if ( ! $added ) {
			$out['baza_helper_duplicate'] = $link;
		}
		return $out;
	}

	/** @param array<string,string> $actions @param \WP_Post $post @return array<string,string> */
	public static function post_row( $actions, $post ) {
		if ( ! is_array( $actions ) || ! $post instanceof \WP_Post || ! Duplicate::can_post( $post->ID ) ) {
			return $actions;
		}
		/* translators: %s: title of the post. */
		$label = sprintf( __( 'Duplicate &#8220;%s&#8221;', 'baza-helper' ), _draft_or_post_title( $post ) );
		return self::add_action_link( $actions, '<a href="' . esc_url( self::url( 'post', $post->ID ) ) . '" class="baza-helper-duplicate-row" aria-label="' . esc_attr( $label ) . '">' . esc_html__( 'Duplicate', 'baza-helper' ) . '</a>' );
	}

	/** @param array<string,string> $actions @param \WP_Term $term @return array<string,string> */
	public static function term_row( $actions, $term ) {
		if ( ! is_array( $actions ) || ! $term instanceof \WP_Term || ! Duplicate::can_term( $term->term_id ) ) {
			return $actions;
		}
		/* translators: %s: name of the term. */
		$label = sprintf( __( 'Duplicate &#8220;%s&#8221;', 'baza-helper' ), $term->name );
		return self::add_action_link( $actions, '<a href="' . esc_url( self::url( 'term', $term->term_id ) ) . '" class="baza-helper-duplicate-row" aria-label="' . esc_attr( $label ) . '">' . esc_html__( 'Duplicate', 'baza-helper' ) . '</a>' );
	}

	/** @param array<string,string> $actions @return array<string,string> */
	public static function bulk_option( $actions ) {
		if ( is_array( $actions ) ) {
			$actions[ self::ACTION ] = __( 'Duplicate', 'baza-helper' );
		}
		return $actions;
	}

	/** Without JavaScript the list form posts the action as it is: copy the first 50 here and say so. @param string $redirect @param mixed $ids */
	public static function bulk_fallback( $redirect, $action, $ids ) {
		if ( self::ACTION !== $action ) {
			return $redirect;
		}
		$done   = 0;
		$failed = 0;
		foreach ( array_slice( array_map( 'absint', (array) $ids ), 0, 50 ) as $id ) {
			if ( Duplicate::can_post( $id ) && ! is_wp_error( Duplicate::post( $id ) ) ) {
				++$done;
			} else {
				++$failed;
			}
		}
		return add_query_arg(
			array(
				'baza_helper_duplicated' => $done,
				'baza_helper_dup_kind'   => 'bulk',
				'baza_helper_dup_failed' => $failed,
			),
			remove_query_arg( self::RESULT_ARGS, $redirect )
		);
	}

	// ── One copy ─────────────────────────────────────────────────────────────

	public static function handle_single(): void {
		$kind = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is named after these two values and checked on the next line.
		$id   = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above.
		check_admin_referer( self::ACTION . '_' . $kind . '_' . $id );
		if ( 'term' === $kind ) {
			$allowed = Duplicate::can_term( $id );
		} elseif ( 'post' === $kind ) {
			$allowed = Duplicate::can_post( $id );
		} else {
			wp_die( esc_html__( 'Nothing to duplicate.', 'baza-helper' ), '', array( 'response' => 400 ) );
		}
		if ( ! $allowed ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to duplicate this item.', 'baza-helper' ), '', array( 'response' => 403 ) );
		}
		$new = 'term' === $kind ? Duplicate::term( $id ) : Duplicate::post( $id );
		if ( is_wp_error( $new ) ) {
			wp_die( esc_html( $new->get_error_message() ), '', array( 'response' => 500, 'back_link' => true ) );
		}
		$args = array(
			'baza_helper_duplicated' => 1,
			'baza_helper_dup_kind'   => $kind,
			'baza_helper_dup_id'     => $new,
		);
		$go   = 'editor' === Duplicate::settings()['open'] ? self::edit_url( $kind, (int) $new ) : '';
		if ( '' === $go ) {
			$back = wp_get_referer();
			$go   = $back ? remove_query_arg( self::RESULT_ARGS, $back ) : self::list_url( $kind, $id );
		}
		wp_safe_redirect( add_query_arg( $args, $go ) );
		exit;
	}

	/** The edit screen of a copy ('' when the user has none for it). */
	private static function edit_url( string $kind, int $id ): string {
		if ( 'term' === $kind ) {
			$term = get_term( $id );
			return $term && ! is_wp_error( $term ) && current_user_can( 'edit_term', $id ) ? (string) get_edit_term_link( $id, $term->taxonomy ) : '';
		}
		return current_user_can( 'edit_post', $id ) ? (string) get_edit_post_link( $id, 'raw' ) : '';
	}

	/** The list the original is in, when the browser sent no referer. */
	private static function list_url( string $kind, int $id ): string {
		if ( 'term' === $kind ) {
			$term = get_term( $id );
			return admin_url( 'edit-tags.php?taxonomy=' . ( $term && ! is_wp_error( $term ) ? $term->taxonomy : 'category' ) );
		}
		$post = get_post( $id );
		return admin_url( 'edit.php' . ( $post && 'post' !== $post->post_type ? '?post_type=' . $post->post_type : '' ) );
	}

	// ── Batches ──────────────────────────────────────────────────────────────

	/** How many items go in one request of the bulk action. */
	public static function batch_size(): int {
		/** Items copied per request by the bulk action (1 to 25). @param int $size Default 10. */
		return max( 1, min( 25, (int) apply_filters( 'baza_helper_duplicate_batch_size', 10 ) ) );
	}

	public static function ajax_batch(): void {
		check_ajax_referer( Duplicate::NONCE, 'nonce' );
		$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$ids  = isset( $_POST['ids'] ) ? array_values( array_filter( array_map( 'absint', \BazaHelper\Request::post_array( 'ids' ) ) ) ) : array();
		if ( ! in_array( $kind, array( 'post', 'term' ), true ) || ! $ids || count( $ids ) > 25 ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to duplicate.', 'baza-helper' ) ), 400 );
		}
		/** Seconds one batch may take before the rest is handed back to the browser (at least one item is always copied). @param int $seconds Default 20. */
		$deadline = microtime( true ) + max( 0, (int) apply_filters( 'baza_helper_duplicate_batch_seconds', 20 ) );
		$created  = array();
		$failed   = array();
		$rest     = array();
		foreach ( $ids as $position => $id ) {
			if ( $position > 0 && microtime( true ) > $deadline ) {
				$rest = array_slice( $ids, $position );
				break;
			}
			$allowed = 'term' === $kind ? Duplicate::can_term( $id ) : Duplicate::can_post( $id );
			if ( ! $allowed ) {
				$failed[] = array( 'from' => $id, 'message' => __( 'Access denied.', 'baza-helper' ) );
				continue;
			}
			$new = 'term' === $kind ? Duplicate::term( $id ) : Duplicate::post( $id );
			if ( is_wp_error( $new ) ) {
				$failed[] = array( 'from' => $id, 'message' => $new->get_error_message() );
				continue;
			}
			$created[] = array(
				'from' => $id,
				'id'   => (int) $new,
				'url'  => self::edit_url( $kind, (int) $new ),
			);
		}
		wp_send_json_success(
			array(
				'created' => $created,
				'failed'  => $failed,
				'rest'    => $rest,
			)
		);
	}

	// ── Settings ─────────────────────────────────────────────────────────────

	public static function ajax_save(): void {
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		$clean = Duplicate::sanitize( \BazaHelper\Request::post_array( 'baza_helper_duplicate' ) );
		update_option( Duplicate::OPTION, $clean, true );
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	// ── Scripts ──────────────────────────────────────────────────────────────

	public static function assets( string $hook ): void {
		if ( ! in_array( $hook, array( 'edit.php', 'edit-tags.php', 'post.php', 'post-new.php', 'term.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$kind = '';
		if ( 'edit.php' === $hook && in_array( $screen->post_type, Duplicate::enabled_post_types(), true ) ) {
			$kind = 'post';
		} elseif ( 'edit-tags.php' === $hook && in_array( $screen->taxonomy, Duplicate::enabled_taxonomies(), true ) ) {
			$kind = 'term';
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads which copy was just made, to say so.
		$result = null;
		if ( isset( $_GET['baza_helper_duplicated'] ) ) {
			$result_kind = isset( $_GET['baza_helper_dup_kind'] ) ? sanitize_key( wp_unslash( $_GET['baza_helper_dup_kind'] ) ) : '';
			$result_id   = isset( $_GET['baza_helper_dup_id'] ) ? absint( wp_unslash( $_GET['baza_helper_dup_id'] ) ) : 0;
			$result      = array(
				'kind'  => $result_kind,
				'count' => absint( wp_unslash( $_GET['baza_helper_duplicated'] ) ),
				'url'   => $result_id && in_array( $result_kind, array( 'post', 'term' ), true ) ? self::edit_url( $result_kind, $result_id ) : '',
			);
		}
		// phpcs:enable
		if ( '' === $kind && ! $result ) {
			return;
		}
		Tooltip::enqueue();
		Assets::script( 'duplicate', false );
		Assets::data(
			'duplicate',
			'bazaHelperDuplicate',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Duplicate::NONCE ),
				'action'  => self::ACTION,
				'kind'    => $kind,
				'batch'   => self::batch_size(),
				'result'  => $result,
				'i18n'    => array(
					'confirm'    => __( 'Duplicate the selected items? Each gets a copy with the settings of the Duplicate tool.', 'baza-helper' ),
					'confirmGo'  => __( 'Duplicate', 'baza-helper' ),
					'cancel'     => __( 'Cancel', 'baza-helper' ),
					'none'       => __( 'Select at least one item first.', 'baza-helper' ),
					'working'    => __( 'Duplicating...', 'baza-helper' ),
					/* translators: 1: items done, 2: items in total. */
					'progress'   => __( 'Duplicated %1$d of %2$d', 'baza-helper' ),
					'doneOne'    => __( 'Copy created.', 'baza-helper' ),
					/* translators: %d: number of copies made. */
					'doneMany'   => __( '%d copies created.', 'baza-helper' ),
					/* translators: 1: copies made, 2: copies that failed. */
					'partial'    => __( '%1$d copies created, %2$d could not be copied.', 'baza-helper' ),
					'failed'     => __( 'The copy could not be made.', 'baza-helper' ),
					'edit'       => __( 'Edit the copy', 'baza-helper' ),
					'reload'     => __( 'Show the list', 'baza-helper' ),
				),
			)
		);
		if ( 'post.php' === $hook && ! use_block_editor_for_post( get_post() ) ) {
			Assets::style();
		}
	}

	/** The block editor: a button in the Summary panel. */
	public static function editor_assets(): void {
		$post = get_post();
		if ( ! $post instanceof \WP_Post || ! Duplicate::can_post( $post->ID ) ) {
			return;
		}
		if ( Assets::script( 'duplicate-editor', false ) ) {
			Assets::data(
				'duplicate-editor',
				'bazaHelperDuplicateEditor',
				array(
					'url'   => self::url( 'post', $post->ID ),
					'label' => __( 'Duplicate', 'baza-helper' ),
				)
			);
		}
	}

	/** The classic editor's Publish box. */
	public static function submitbox( $post ): void {
		if ( ! $post instanceof \WP_Post || ! Duplicate::can_post( $post->ID ) ) {
			return;
		}
		echo wp_kses( '<div class="misc-pub-section baza-helper-duplicate-misc"><a class="baza-helper-duplicate-link" href="' . esc_url( self::url( 'post', $post->ID ) ) . '"><span class="baza-helper-duplicate-icon" aria-hidden="true">' . baza_helper_ui_icon( 'copy', 16 ) . '</span>' . esc_html__( 'Duplicate', 'baza-helper' ) . '</a></div>', baza_helper_allowed_html() );
	}

	/** An item in the admin bar while a post is edited or viewed. */
	public static function admin_bar( $bar ): void {
		if ( ! $bar instanceof \WP_Admin_Bar ) {
			return;
		}
		$post = null;
		if ( is_admin() ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $screen && 'post' === $screen->base && 'add' !== $screen->action ) {
				$post = get_post();
			}
		} elseif ( is_singular() ) {
			$post = get_queried_object();
		}
		if ( ! $post instanceof \WP_Post || ! Duplicate::can_post( $post->ID ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'baza-helper-duplicate',
				'title' => esc_html__( 'Duplicate', 'baza-helper' ),
				'href'  => self::url( 'post', $post->ID ),
			)
		);
	}
}

DuplicateAdmin::boot();
