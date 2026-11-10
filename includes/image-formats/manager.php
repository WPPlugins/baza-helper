<?php
namespace BazaHelper\ImageFormats;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class Manager {
	private static ?array $catalog_parents = null;
	public static function boot(): void {
		add_action( CRON_HOOK, array( self::class, 'cron_tick' ), 10, 1 );
		// The queue keeps itself going: every batch ends by asking the site (a request that does not wait) for the next one,
		// so it runs on after the admin tab is closed, with no visitor needed. WP-Cron stays as the fallback.
		add_action( 'wp_ajax_nopriv_baza_helper_images_tick', array( self::class, 'ajax_tick' ) );
		add_action( 'wp_ajax_baza_helper_images_tick', array( self::class, 'ajax_tick' ) );
		add_filter(
			'wp_update_attachment_metadata',
			static function ( $data, $id ) {
				$settings = Config::get();
				if ( $settings['enabled'] && $settings['auto_upload'] && self::public_attachment( (int) $id ) ) {
					self::queue_attachment( (int) $id ); }
				return $data;
			},
			20,
			2
		);
		add_filter(
			'wp_generate_attachment_metadata',
			static function ( $data, $id ) {
				$settings = Config::get();
				if ( $settings['enabled'] && $settings['auto_upload'] && self::public_attachment( (int) $id ) ) {
					self::queue_attachment( (int) $id, true ); }
				return $data;
			},
			20,
			2
		);
		add_action( 'baza_helper_images_parent_ready', array( self::class, 'queue_parent' ), 10, 2 );
		add_action(
			'transition_post_status',
			static function ( $new, $old, $post ): void {
				self::$catalog_parents = null;
				$settings              = Config::get();
				if ( $new !== 'publish' || $old === 'publish' || ! $settings['enabled'] || ! $settings['auto_upload'] || ! self::public_parent( $post ) ) {
					return; }
				$args = array( (int) $post->ID, 0 );
				if ( ! wp_next_scheduled( 'baza_helper_images_parent_ready', $args ) ) {
					wp_schedule_single_event( time() + 3, 'baza_helper_images_parent_ready', $args ); }
			},
			20,
			3
		);
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action(
				$hook,
				static function ( $meta_id, $post_id, $key, $value ) use ( $hook ): void {
					self::$catalog_parents = null;
					$settings              = Config::get();
					if ( $hook !== 'deleted_post_meta' && $key === '_thumbnail_id' && $settings['enabled'] && $settings['auto_upload'] && self::public_attachment( absint( $value ) ) ) {
						self::queue_attachment( absint( $value ) ); }
				},
				20,
				4
			);
		}
		add_action(
			'delete_attachment',
			static function ( $id ): void {
				( new Results() )->remove_attachment( (int) $id );
			}
		);
	}
	/**
	 * Whether the pictures attached to this post may be converted. An image is as public as its file: the address is
	 * already in the uploads folder and a converted copy only replaces it on a page that prints it. So only a trashed
	 * or password-protected parent keeps its pictures out (the booking calendar's services, extras and packages are
	 * private post types whose pictures appear on public pages).
	 */
	private static function public_parent( \WP_Post $parent ): bool {
		return 'trash' !== $parent->post_status && '' === $parent->post_password;
	}
	public static function public_attachment( int $id ): bool {
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== 'attachment' || ! in_array( $post->post_mime_type, array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif' ), true ) || ! in_array( $post->post_status, array( 'inherit', 'publish' ), true ) ) {
			return false; }
		$parent = $post->post_parent ? get_post( $post->post_parent ) : null;
		return ( ! $post->post_parent || ( $parent && self::public_parent( $parent ) ) ) && (bool) apply_filters( 'baza_helper_image_source_allowed', true, $id );
	}
	public static function queue_parent( int $post_id, int $cursor = 0 ): void {
		$settings = Config::get();
		$parent   = get_post( $post_id );
		if ( ! $settings['enabled'] || ! $settings['auto_upload'] || ! $parent || ! self::public_parent( $parent ) ) {
			return; }
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent=%d AND ID>%d AND post_type='attachment' AND post_status IN ('inherit','publish') AND post_mime_type IN ('image/jpeg','image/png','image/webp','image/avif') ORDER BY ID LIMIT 32", $post_id, $cursor ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
		foreach ( $ids as $id ) {
			if ( self::public_attachment( (int) $id ) ) {
				self::queue_attachment( (int) $id ); }
		}
		if ( count( $ids ) === 32 ) {
			wp_schedule_single_event( time() + 3, 'baza_helper_images_parent_ready', array( $post_id, (int) end( $ids ) ) ); }
	}
	public static function job(): array {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", JOB_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
		return is_string( $value ) ? (array) maybe_unserialize( $value ) : array();
	}
	private static function save_job( array $job ): bool {
		global $wpdb;
		for ( $attempt = 0; $attempt < 4; $attempt++ ) {
			$raw     = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", JOB_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
			$current = is_string( $raw ) ? (array) maybe_unserialize( $raw ) : array();
			if ( ( $current['id'] ?? '' ) !== $job['id'] ) {
				return false; }
			if ( in_array( $current['state'] ?? '', array( 'paused', 'cancelled' ), true ) ) {
				$job['state'] = $current['state']; }
			$job['updated'] = time();
			$new            = maybe_serialize( $job );
			if ( $new === $raw ) {
				return true; }
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s", $new, JOB_OPTION, $raw ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
			wp_cache_delete( JOB_OPTION, 'options' );
			if ( $changed === 1 ) {
				return true; }
		}
		return false;
	}
	/**
	 * Starts a job over the whole library.
	 *
	 * @param bool $force false: files that already have a current copy are reused, only the missing ones are made. true: every copy is
	 *                    encoded again, whether it exists or not.
	 */
	public static function start( bool $force = false ) {
		$settings = Config::get();
		$caps     = Config::capabilities();
		if ( ! $settings['enabled'] ) {
			return new \WP_Error( 'baza_helper_images_disabled', __( 'Enable the image manager before starting generation.', 'baza-helper' ) ); }
		if ( ! ( $settings['webp'] && $caps['webp'] ) && ! ( $settings['avif'] && $caps['avif'] ) ) {
			return new \WP_Error( 'baza_helper_images_codec', __( 'No selected image format is supported by this server.', 'baza-helper' ) ); }
		if ( ! Paths::mkdir() ) {
			return new \WP_Error( 'baza_helper_images_storage', __( 'The generated-image directory is not writable.', 'baza-helper' ) ); }
		$current = self::job();
		if ( in_array( $current['state'] ?? '', array( 'running', 'paused' ), true ) ) {
			return new \WP_Error( 'baza_helper_images_busy', __( 'A generation job already exists. Resume or cancel it first.', 'baza-helper' ) ); }
		global $wpdb;
		$total   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment' AND post_status NOT IN ('trash','private') AND post_mime_type IN ('image/jpeg','image/png','image/webp','image/avif')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
		$maximum = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts} WHERE post_type='attachment'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
		$job     = array(
			'id'              => wp_generate_uuid4(),
			'state'           => 'running',
			'phase'           => 'media',
			'cursor'          => 0,
			'maximum'         => $maximum,
			'total'           => $total,
			'processed'       => 0,
			'files'           => 0,
			'generated'       => 0,
			'skipped'         => 0,
			'failed'          => 0,
			'bytes_original'  => 0,
			'bytes_generated' => 0,
			'pending'         => array(),
			'failed_tasks'    => array(),
			'uploads'         => array(),
			'assets'          => array(),
			'asset_cursor'    => 0,
			'errors'          => array(),
			'settings'        => array_merge( $settings, array( 'force' => $force ) ),
			'started'         => time(),
			'updated'         => time(),
		);
		update_option( JOB_OPTION, $job, false );
		self::schedule( $job['id'] );
		self::kick();
		self::chain( (string) $job['id'] );
		return $job;
	}
	/** @param string[] $keys Keys (`Paths::key()` of the picture's address) of the failed pictures to retry; none means all of them. */
	public static function control( string $command, string $expected = '', array $keys = array() ) {
		$job = self::job();
		if ( empty( $job['id'] ) ) {
			return new \WP_Error( 'baza_helper_images_job', __( 'No generation job exists.', 'baza-helper' ) ); }
		if ( $expected !== '' && $expected !== $job['id'] ) {
			return new \WP_Error( 'baza_helper_images_changed', __( 'The job has changed. Refresh its status before taking action.', 'baza-helper' ) ); }
		if ( 'clear_errors' === $command ) {
			$job['errors']       = array();
			$job['failed_tasks'] = array();
			$job['failed']       = 0;
			$job['updated']      = time();
			update_option( JOB_OPTION, $job, false );
			return $job; }
		if ( $command === 'retry' && ! empty( $job['failed_tasks'] ) && ! in_array( $job['state'], array( 'running' ), true ) ) {
			// All failed pictures, or only the ones whose keys were ticked in the list.
			$tasks = $keys ? array_intersect_key( $job['failed_tasks'], array_flip( $keys ) ) : $job['failed_tasks'];
			if ( ! $tasks ) {
				return new \WP_Error( 'baza_helper_images_state', __( 'This action is unavailable in the current job state.', 'baza-helper' ) ); }
			$job['pending']      = array_values( $tasks );
			$job['failed_tasks'] = array_diff_key( $job['failed_tasks'], $tasks );
			$job['failed']       = count( $job['failed_tasks'] );
			$job['errors']       = array_values( array_filter( (array) $job['errors'], static function ( $error ) use ( $tasks ): bool {
				return ! isset( $tasks[ $error['key'] ?? '' ] ); } ) );
			unset( $job['working'] );
			$job['retry_total']  = count( $tasks );
			$job['retry_done']   = 0;
			$job['state']        = 'running';
			$job['phase']        = 'retry';
		} elseif ( $command === 'pause' && $job['state'] === 'running' ) {
			$job['state'] = 'paused'; } elseif ( $command === 'resume' && $job['state'] === 'paused' ) {
			$job['state'] = 'running';
			foreach ( array( 'batch_size', 'budget_seconds', 'max_megapixels' ) as $key ) {
				$job['settings'][ $key ] = Config::get()[ $key ]; }
			} elseif ( $command === 'cancel' && in_array( $job['state'], array( 'running', 'paused' ), true ) ) {
				$job['state'] = 'cancelled'; } else {
				return new \WP_Error( 'baza_helper_images_state', __( 'This action is unavailable in the current job state.', 'baza-helper' ) ); }
				$job['updated'] = time();
				update_option( JOB_OPTION, $job, false );
				wp_clear_scheduled_hook( CRON_HOOK, array( $job['id'] ) );
				if ( $job['state'] === 'running' ) {
					self::schedule( $job['id'] );
					self::kick();
					self::chain( (string) $job['id'] ); }
				return $job;
	}
	public static function schedule( string $id ): void {
		if ( ! wp_next_scheduled( CRON_HOOK, array( $id ) ) ) {
			wp_schedule_single_event( time() + 3, CRON_HOOK, array( $id ) ); }
	}
	/**
	 * Restarts a queue that stopped without finishing (worker killed, WP-Cron blocked).
	 * Called while the admin tab polls: a running job untouched for 25 seconds is ticked here. A worker that is still alive (its lock
	 * has not run out) is left alone. When the lock is gone and the job still names the picture the worker was encoding, that
	 * picture killed the worker (PHP time or memory limit, or the host killed the process): it is retried in a gentler way once,
	 * then skipped, so it never blames the pictures queued behind it.
	 */
	public static function heal(): void {
		$job = self::job();
		if ( ( $job['state'] ?? '' ) !== 'running' || time() - (int) ( $job['updated'] ?? 0 ) < 25 || self::lock_active() ) {
			return; }
		if ( ! empty( $job['working'] ) && ! empty( $job['pending'] ) ) {
			self::register_crash( $job, 'crash', '', '' ); }
		unset( $job['working'], $job['stall_file'], $job['stall_count'] );
		self::save_job( $job );
		self::tick( (string) $job['id'] );
	}

	/**
	 * The picture at the head of the queue took the worker down. First time: try again without what failed (another image library if there
	 * is one, else without that format; the format is guessed to be AVIF when unknown, it is by far the heaviest). Second time: skipped, and
	 * kept in the retry list in its original form, so "Retry" after more memory or time was given to PHP starts it fresh.
	 *
	 * @param array  $job    The job (changed).
	 * @param string $code   Cause: `time`, `memory` or `crash`.
	 * @param string $format The format being written, if known.
	 * @param string $editor The image library class in use, if known.
	 */
	private static function register_crash( array &$job, string $code, string $format, string $editor ): void {
		if ( empty( $job['pending'] ) ) {
			unset( $job['working'] );
			return; }
		if ( '' === $format && ! empty( $job['working']['format'] ) ) {
			$format = (string) $job['working']['format']; }
		if ( '' === $editor && ! empty( $job['working']['editor'] ) ) {
			$editor = (string) $job['working']['editor']; }
		unset( $job['working'] );
		$task   = reset( $job['pending'] );
		$crash  = (int) ( $task['crashes'] ?? 0 ) + 1;
		$formats = array_values( array_filter( array( 'webp', 'avif' ), static function ( string $name ) use ( $job ): bool {
			return ! empty( $job['settings'][ $name ] ); } ) );
		if ( '' === $format && in_array( 'avif', $formats, true ) && ! in_array( 'avif', (array) ( $task['avoid_formats'] ?? array() ), true ) ) {
			$format = 'avif'; }
		self::add_error( $job, $task, $code, $format, (string) ( $task['file'] ?? '' ) !== '' ? sprintf( /* translators: %d: the attempt number. */ __( 'attempt %d', 'baza-helper' ), $crash ) : '' );
		$mime    = (string) wp_get_image_mime( (string) ( $task['file'] ?? '' ) );
		$avoided = (array) ( $task['avoid_formats'] ?? array() );
		$gentler = false;
		if ( 1 === $crash && '' !== $editor && '' !== $mime && Generator::has_alternative( $mime, '' !== $format ? $format : 'webp', $editor ) ) {
			$task['avoid_editors'] = array_values( array_unique( array_merge( (array) ( $task['avoid_editors'] ?? array() ), array( $editor ) ) ) );
			$gentler               = true; } elseif ( $crash <= 2 && '' !== $format && ! in_array( $format, $avoided, true ) ) {
			$task['avoid_formats'] = array_values( array_unique( array_merge( $avoided, array( $format ) ) ) );
			$gentler               = true; }
		if ( ! $gentler ) {
			$original = $task;
			unset( $original['crashes'], $original['avoid_formats'], $original['avoid_editors'] );
			$job['failed_tasks'][ Paths::key( (string) $task['url'] ) ] = $original;
			array_shift( $job['pending'] );
			++$job['files'];
			if ( ! $job['pending'] && in_array( $job['phase'], array( 'media', 'uploads' ), true ) ) {
				++$job['processed']; }
			if ( 'retry' === $job['phase'] ) {
				$job['retry_done'] = (int) ( $job['retry_done'] ?? 0 ) + 1; }
			return; }
		$task['crashes']    = $crash;
		$job['pending'][0]  = $task;
		$job['pending']     = array_values( $job['pending'] );
	}

	/** Adds one entry to the job's error list (the last 200; the same picture, cause and format is listed once) and counts it. */
	private static function add_error( array &$job, array $task, string $code, string $format = '', string $detail = '' ): void {
		$key = Paths::key( (string) ( $task['url'] ?? '' ) );
		foreach ( (array) $job['errors'] as $existing ) {
			if ( ( $existing['key'] ?? '' ) === $key && ( $existing['code'] ?? '' ) === $code && ( $existing['format'] ?? '' ) === $format ) {
				return; }
		}
		++$job['failed'];
		$job['errors'][]   = array(
			'file'   => basename( (string) ( $task['file'] ?? '' ) ),
			'key'    => $key,
			'code'   => $code,
			'format' => $format,
			'detail' => $detail,
		);
		$job['errors']     = array_slice( $job['errors'], -200 );
	}

	/** Gives each stored error its text (shared cause and what to do), so the screen and WP-CLI never keep sentences in the job. */
	public static function describe_errors( array $errors ): array {
		foreach ( $errors as $index => $error ) {
			if ( ! empty( $error['code'] ) ) {
				$errors[ $index ]['message'] = Generator::problem_for( (string) $error['code'], (string) ( $error['format'] ?? '' ), (string) ( $error['detail'] ?? '' ) )['message']; }
		}
		return $errors;
	}

	/** A task as it was queued, without the notes of earlier crashes: this is what "Retry" runs. */
	private static function clean_task( array $task ): array {
		unset( $task['crashes'], $task['avoid_formats'], $task['avoid_editors'] );
		return $task; }

	private static function lock_active(): bool {
		$data = json_decode( (string) get_option( LOCK_OPTION, '' ), true );
		return is_array( $data ) && (int) ( $data['expires'] ?? 0 ) >= time();
	}
	/** The WP-Cron fallback: a queue that has been silent for a while is healed, otherwise it simply goes on. @param string $id Job id. */
	public static function cron_tick( string $id ): void {
		$job = self::job();
		if ( ( $job['id'] ?? '' ) === $id && 'running' === ( $job['state'] ?? '' ) && time() - (int) ( $job['updated'] ?? 0 ) >= 25 ) {
			self::heal();
			return;
		}
		self::tick( $id );
	}
	private static function chain_key( string $id ): string {
		return wp_hash( 'baza_helper_images_tick|' . $id );
	}
	/** Asks the site for the next batch without waiting for the answer. @param string $id Job id. */
	private static function chain( string $id ): void {
		wp_remote_post(
			admin_url( 'admin-ajax.php' ),
			array(
				'timeout'   => 0.01,
				'blocking'  => false,
				'sslverify' => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A WordPress core filter.
				'body'      => array(
					'action' => 'baza_helper_images_tick',
					'job'    => $id,
					'key'    => self::chain_key( $id ),
				),
			)
		);
	}
	/** The request a finished batch sends to itself (no login: it carries a key only the site can make). */
	public static function ajax_tick(): void {
		$id  = isset( $_POST['job'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['job'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked with the hashed key below.
		$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked with the hashed key below.
		if ( '' === $id || ! hash_equals( self::chain_key( $id ), $key ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		ignore_user_abort( true );
		self::cron_tick( $id );
		wp_die();
	}
	public static function kick(): void {
		if ( ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON ) && ! wp_doing_cron() ) {
			spawn_cron(); }
	}
	private static function lock(): string {
		global $wpdb;
		$token = wp_generate_uuid4();
		$value = wp_json_encode(
			array(
				'token'   => $token,
				'expires' => time() + 180,
			)
		);
		if ( add_option( LOCK_OPTION, $value, '', false ) ) {
			return $token; }
		$old  = (string) get_option( LOCK_OPTION, '' );
		$data = json_decode( $old, true );
		if ( ! is_array( $data ) || (int) ( $data['expires'] ?? 0 ) >= time() ) {
			return ''; }
		$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s", $value, LOCK_OPTION, $old ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
		wp_cache_delete( LOCK_OPTION, 'options' );
		return $changed === 1 ? $token : '';
	}
	private static function unlock( string $token ): void {
		global $wpdb;
		$value = (string) get_option( LOCK_OPTION, '' );
		$data  = json_decode( $value, true );
		if ( ( $data['token'] ?? '' ) === $token ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", LOCK_OPTION, $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
			wp_cache_delete( LOCK_OPTION, 'options' ); }
	}
	private static function uploads_queue( ?int $add = null ): array {
		global $wpdb;
		$name = 'baza_helper_image_upload_queue';
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$raw   = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
			$queue = is_string( $raw ) ? (array) maybe_unserialize( $raw ) : array();
			if ( $add !== null ) {
				$queue[ $add ] = $add;
				$next          = $queue;
			} else {
				$next = array(); }
			if ( $raw === null ) {
				if ( add_option( $name, $next, '', false ) ) {
					return $queue;
				} continue; }
			$encoded = maybe_serialize( $next );
			if ( $encoded === $raw ) {
				return $queue; }
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s", $encoded, $name, $raw ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
			wp_cache_delete( $name, 'options' );
			if ( $changed === 1 ) {
				return $queue; }
		}
		return array();
	}
	public static function queue_attachment( int $id, bool $refresh_sizes = false ): void {
		$job = self::job();
		if ( in_array( $job['state'] ?? '', array( 'running', 'paused' ), true ) ) {
			if ( in_array( $id, (array) ( $job['uploads'] ?? array() ), true ) ) {
				return; }
			foreach ( (array) ( $job['pending'] ?? array() ) as $task ) {
				if ( (int) ( $task['id'] ?? 0 ) !== $id ) {
					continue; }
				// Final metadata may arrive after a concurrent worker captured early sizes.
				if ( $refresh_sizes ) {
					self::uploads_queue( $id );
					self::schedule( $job['id'] ); }
				return;
			}
			if ( $job['phase'] === 'media' && $id > $job['cursor'] && $id <= ( $job['maximum'] ?? 0 ) ) {
				return; }
			self::uploads_queue( $id );
			self::schedule( $job['id'] );
			return;
		}
		$job = array(
			'id'              => wp_generate_uuid4(),
			'state'           => 'running',
			'phase'           => 'uploads',
			'cursor'          => 0,
			'total'           => 1,
			'processed'       => 0,
			'files'           => 0,
			'generated'       => 0,
			'skipped'         => 0,
			'failed'          => 0,
			'bytes_original'  => 0,
			'bytes_generated' => 0,
			'pending'         => array(),
			'failed_tasks'    => array(),
			'uploads'         => array( $id ),
			'assets'          => array(),
			'asset_cursor'    => 0,
			'errors'          => array(),
			'settings'        => Config::get(),
			'started'         => time(),
			'updated'         => time(),
		);
		update_option( JOB_OPTION, $job, false );
		self::schedule( $job['id'] );
	}
	/**
	 * Makes the WebP/AVIF copies of one image now (all its sizes), without a background job.
	 *
	 * @return array|\WP_Error generated, skipped, failed, saved (bytes), errors.
	 */
	public static function convert_attachment( int $id, bool $force = false ) {
		$settings = Config::get();
		$caps     = Config::capabilities();
		if ( ! $settings['enabled'] ) {
			return new \WP_Error( 'baza_helper_images_disabled', __( 'Enable the image manager before starting generation.', 'baza-helper' ) ); }
		if ( ! ( $settings['webp'] && $caps['webp'] ) && ! ( $settings['avif'] && $caps['avif'] ) ) {
			return new \WP_Error( 'baza_helper_images_codec', __( 'No selected image format is supported by this server.', 'baza-helper' ) ); }
		if ( ! Paths::mkdir() ) {
			return new \WP_Error( 'baza_helper_images_storage', __( 'The generated-image directory is not writable.', 'baza-helper' ) ); }
		$tasks = self::attachment_files( $id, $settings );
		if ( ! $tasks ) {
			return new \WP_Error( 'baza_helper_images_source', __( 'This image cannot be converted (not a public JPEG, PNG, WebP or AVIF in the uploads folder).', 'baza-helper' ) ); }
		$settings['force'] = $force;
		$out               = array(
			'files'     => 0,
			'generated' => 0,
			'skipped'   => 0,
			'failed'    => 0,
			'saved'     => 0,
			'errors'    => array(),
		);
		$store             = new Results();
		foreach ( $tasks as $task ) {
			$record = Generator::convert( $task['file'], $task['url'], $settings, $id );
			++$out['files'];
			if ( is_wp_error( $record ) ) {
				++$out['failed'];
				$out['errors'][] = basename( $task['file'] ) . ': ' . $record->get_error_message();
				continue; }
			$store->put( $task['url'], $record );
			$alias = Paths::path_url( $task['file'] );
			if ( $alias && $alias !== $task['url'] ) {
				$store->put( $alias, $record ); }
			$out['generated'] += count( $record['formats'] );
			$out['skipped']   += count( $record['skipped'] );
			if ( $record['formats'] ) {
				$out['saved'] += max( 0, $record['bytes'] - min( array_column( $record['formats'], 'bytes' ) ) ); }
			foreach ( $record['errors'] as $message ) {
				++$out['failed'];
				$out['errors'][] = basename( $task['file'] ) . ': ' . $message; }
		}
		$out['errors'] = array_slice( $out['errors'], 0, 5 );
		if ( $out['generated'] && $settings['purge_cache'] ) {
			self::purge_page_caches(); }
		return $out;
	}
	private static function attachment_files( int $id, array $settings ): array {
		if ( ! self::public_attachment( $id ) ) {
			return array(); }
		$full = get_attached_file( $id );
		$url  = wp_get_attachment_url( $id );
		if ( ! is_string( $full ) || ! is_string( $url ) || ! Paths::source_allowed( $full ) ) {
			return array(); }
		$meta  = wp_get_attachment_metadata( $id );
		$files = array();
		if ( $settings['include_sizes'] ) {
			foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
				$name = basename( (string) ( $size['file'] ?? '' ) );
				$file = dirname( $full ) . '/' . $name;
				if ( Paths::source_allowed( $file ) ) {
					$files[ $file ] = array(
						'file' => $file,
						'url'  => trailingslashit( dirname( $url ) ) . rawurlencode( $name ),
						'id'   => $id,
					); }
			}
		}
		$files[ $full ] = array(
			'file' => $full,
			'url'  => $url,
			'id'   => $id,
		);
		if ( $settings['include_original'] && ! empty( $meta['original_image'] ) ) {
			$name = basename( $meta['original_image'] );
			$file = dirname( $full ) . '/' . $name;
			if ( Paths::source_allowed( $file ) ) {
				$files[ $file ] = array(
					'file' => $file,
					'url'  => trailingslashit( dirname( $url ) ) . rawurlencode( $name ),
					'id'   => $id,
				); }
		}
		return array_values( $files );
	}
	public static function tick( string $id ): void {
		$job = self::job();
		if ( ( $job['id'] ?? '' ) !== $id || ( $job['state'] ?? '' ) !== 'running' ) {
			return; }
		$token = self::lock();
		if ( $token === '' ) {
			self::schedule( $id );
			return; }
		// Read again under the lock: a worker that finished a moment ago has already moved the queue on.
		$job = self::job();
		if ( ( $job['id'] ?? '' ) !== $id || ( $job['state'] ?? '' ) !== 'running' ) {
			self::unlock( $token );
			return; }
		// The lock was free but the job still names a picture in progress: the worker before this one died on it.
		if ( ! empty( $job['working'] ) && ! empty( $job['pending'] ) ) {
			self::register_crash( $job, 'crash', '', '' );
			self::save_job( $job ); }
		// Speed settings apply to a running job at once, not only to jobs started afterwards.
		$live = Config::get();
		foreach ( array( 'batch_size', 'budget_seconds', 'max_megapixels' ) as $key ) {
			$job['settings'][ $key ] = $live[ $key ]; }
		$reserve = str_repeat( 'x', 524288 );
		$active  = true;
		register_shutdown_function(
			static function () use ( &$reserve, &$active, $id, $token ): void {
				$reserve = '';
				if ( ! $active ) {
					return; }
				$error = error_get_last();
				if ( $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
					$job = self::job();
					if ( ( $job['id'] ?? '' ) === $id ) {
						$cause = false !== stripos( (string) $error['message'], 'Maximum execution time' ) ? 'time' : ( false !== stripos( (string) $error['message'], 'memory size' ) ? 'memory' : 'crash' );
						if ( ! empty( $job['working'] ) && ! empty( $job['pending'] ) ) {
							// The picture being encoded is to blame, nothing else: it is retried gently or skipped, and the queue goes on.
							$now = Generator::current();
							self::register_crash( $job, 'memory' === $cause ? 'oom' : $cause, (string) ( $now['format'] ?? '' ), (string) ( $now['editor'] ?? '' ) );
							update_option( JOB_OPTION, $job, false );
							wp_clear_scheduled_hook( CRON_HOOK, array( $id ) );
							self::unlock( $token );
							$active = false;
							self::schedule( $id );
							self::chain( $id );
							return; }
						$job['state'] = 'paused';
						self::add_error( $job, array(), 'crash', '', (string) $error['message'] );
						update_option( JOB_OPTION, $job, false ); }
				}
				self::unlock( $token );
			}
		);
		// The format and library the encoder is about to use go into the job's `working` note, so a worker the host kills without a PHP error can still be blamed exactly.
		Generator::watch(
			static function ( array $context ) use ( &$job ): void {
				if ( ! empty( $job['working'] ) ) {
					$job['working']['format'] = (string) $context['format'];
					$job['working']['editor'] = (string) $context['editor'];
					self::save_job( $job ); }
			}
		);
		$started   = microtime( true );
		$completed = 0;
		try {
			while ( $completed < $job['settings']['batch_size'] && microtime( true ) - $started < $job['settings']['budget_seconds'] ) {
				$current = self::job();
				if ( ( $current['id'] ?? '' ) !== $id || ( $current['state'] ?? '' ) !== 'running' ) {
					break; }
				if ( ! $job['pending'] ) {
					if ( ! self::next_files( $job ) ) {
						break; }
					self::save_job( $job );
					if ( ! $job['pending'] ) {
						continue; }
				}
				$task = reset( $job['pending'] );
				// Written before the encode: if PHP is killed in the middle, this names the picture to blame.
				$job['working'] = array(
					'file'  => (string) $task['file'],
					'since' => time(),
				);
				self::save_job( $job );
				$settings = $job['settings'];
				foreach ( array( 'avoid_formats', 'avoid_editors' ) as $avoid ) {
					if ( ! empty( $task[ $avoid ] ) ) {
						$settings[ $avoid ] = (array) $task[ $avoid ]; }
				}
				$record = Generator::convert( $task['file'], $task['url'], $settings, $task['id'] );
				unset( $job['working'] );
				if ( is_wp_error( $record ) ) {
					$job['failed_tasks'][ Paths::key( $task['url'] ) ] = self::clean_task( $task );
					$data = (array) $record->get_error_data();
					self::add_error( $job, $task, (string) ( $data['code'] ?? 'encode' ), '', (string) ( $data['detail'] ?? '' ) ); } else {
					$store = new Results();
					$store->put( $task['url'], $record );
					$alias = Paths::path_url( $task['file'] );
					if ( $alias && $alias !== $task['url'] ) {
						$store->put( $alias, $record ); }
					$job['generated']       += count( $record['formats'] );
					$job['skipped']         += count( $record['skipped'] );
					$job['bytes_original']  += $record['bytes'];
					$job['bytes_generated'] += $record['formats'] ? min( array_column( $record['formats'], 'bytes' ) ) : $record['bytes'];
					foreach ( $record['problems'] as $problem ) {
						$job['failed_tasks'][ Paths::key( $task['url'] ) ] = self::clean_task( $task );
						self::add_error( $job, $task, (string) $problem['code'], (string) $problem['format'], (string) $problem['detail'] ); }
					}
					array_shift( $job['pending'] );
					++$job['files'];
					++$completed;
					if ( ! $job['pending'] && in_array( $job['phase'], array( 'media', 'uploads' ), true ) ) {
						++$job['processed']; }
					if ( 'retry' === $job['phase'] ) {
						$job['retry_done'] = (int) ( $job['retry_done'] ?? 0 ) + 1; }
					$job['failed_tasks'] = array_slice( $job['failed_tasks'], -1000, null, true );
					self::save_job( $job );
			}
		} catch ( \Throwable $error ) {
			unset( $job['working'] );
			$job['state'] = 'paused';
			self::add_error( $job, array(), 'encode', '', sanitize_text_field( $error->getMessage() ) );
			self::save_job( $job ); } finally {
			$active = false;
			self::unlock( $token ); }
			$current = self::job();
			if ( ( $current['id'] ?? '' ) === $id && ( $current['state'] ?? '' ) === 'running' ) {
				self::schedule( $id );
				self::chain( $id ); }
	}
	private static function next_files( array &$job ): bool {
		global $wpdb;
		if ( $job['phase'] === 'media' ) {
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID>%d AND ID<=%d AND post_type='attachment' AND post_status NOT IN ('trash','private') AND post_mime_type IN ('image/jpeg','image/png','image/webp','image/avif') ORDER BY ID LIMIT 1", $job['cursor'], $job['maximum'] ?? PHP_INT_MAX ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
			if ( $id ) {
				$job['cursor']  = $id;
				$job['pending'] = self::attachment_files( $id, $job['settings'] );
				if ( ! $job['pending'] ) {
					++$job['processed'];
					++$job['skipped'];
				} return true; }
			$job['phase'] = 'assets';
			if ( $job['settings']['include_theme_assets'] ) {
				// The whole theme folder (a theme keeps pictures in assets/, img/, images/ or a folder of its own), except tooling and vendor code.
				$skip  = array( 'node_modules', 'vendor', '.git', 'tests', 'test', 'languages', 'src' );
				$count = 0;
				foreach ( array_unique( array( get_template_directory(), get_stylesheet_directory() ) ) as $directory ) {
					if ( ! is_dir( $directory ) ) {
						continue; }
					$filter   = new \RecursiveCallbackFilterIterator(
						new \RecursiveDirectoryIterator( $directory, \FilesystemIterator::SKIP_DOTS ),
						static function ( $current ) use ( $skip ): bool {
							return ! ( $current->isDir() && in_array( $current->getFilename(), $skip, true ) );
						}
					);
					$iterator = new \RecursiveIteratorIterator( $filter );
					foreach ( $iterator as $file ) {
						if ( $count < 3000 && $file->isFile() && preg_match( '/\.(jpe?g|png|webp|avif)$/i', $file->getFilename() ) && 'screenshot' !== pathinfo( $file->getFilename(), PATHINFO_FILENAME ) && Paths::source_allowed( $file->getPathname() ) ) {
							++$count;
							$job['assets'][] = array(
								'file' => $file->getPathname(),
								'url'  => Paths::path_url( $file->getPathname() ),
								'id'   => 0,
							); }
					}
				}
			}
		}
		if ( $job['phase'] === 'assets' && ! empty( $job['settings']['include_plugin_assets'] ) && empty( $job['plugin_assets_done'] ) ) {
			$job['plugin_assets_done'] = true;
			foreach ( self::plugin_images() as $file ) {
				$job['assets'][] = array(
					'file' => $file,
					'url'  => Paths::path_url( $file ),
					'id'   => 0,
				); }
		}
		if ( $job['phase'] === 'assets' ) {
			if ( isset( $job['assets'][ $job['asset_cursor'] ] ) ) {
				$job['pending'] = array( $job['assets'][ $job['asset_cursor']++ ] );
				return true; }
			$job['phase'] = 'uploads';
		}
		if ( $job['phase'] === 'uploads' ) {
			$queue = self::uploads_queue();
			if ( $queue ) {
				$job['uploads'] = array_values( array_unique( array_merge( $job['uploads'], $queue ) ) );
				$job['total']  += count( $queue ); }
			if ( $job['uploads'] ) {
				$id             = array_shift( $job['uploads'] );
				$job['pending'] = self::attachment_files( (int) $id, $job['settings'] );
				if ( ! $job['pending'] ) {
					++$job['processed'];
					++$job['skipped'];
				} return true; }
			$job['phase'] = 'seen';
		}
		if ( $job['phase'] === 'seen' ) {
			// Pictures that pages, stylesheets and scripts asked for but that were never converted.
			$queue = (array) get_option( SEEN_OPTION, array() );
			while ( $queue ) {
				$key  = array_key_first( $queue );
				$item = $queue[ $key ];
				unset( $queue[ $key ] );
				update_option( SEEN_OPTION, $queue, false );
				if ( is_array( $item ) && ! empty( $item['file'] ) && ! empty( $item['url'] ) && Paths::source_allowed( (string) $item['file'] ) ) {
					++$job['total'];
					$job['pending'] = array(
						array(
							'file' => (string) $item['file'],
							'url'  => (string) $item['url'],
							'id'   => 0,
						),
					);
					return true;
				}
			}
			$job['phase']        = 'styles';
			$job['styles']       = $job['settings']['rewrite_css'] ? Styles::registered() : array();
			$job['style_cursor'] = 0;
		}
		if ( $job['phase'] === 'retry' ) {
			$job['phase']        = 'styles';
			$job['styles']       = $job['settings']['rewrite_css'] ? Styles::registered() : array();
			$job['style_cursor'] = 0; }
		if ( $job['phase'] === 'styles' ) {
			if ( isset( $job['styles'][ $job['style_cursor'] ] ) ) {
				Styles::generate( $job['styles'][ $job['style_cursor']++ ] );
				self::save_job( $job );
				return true; }
			if ( get_option( SEEN_OPTION ) ) {
				$job['phase'] = 'seen';
				return true; }
			$uploads = self::uploads_queue();
			if ( $uploads ) {
				$job['phase']   = 'uploads';
				$job['uploads'] = array_values( $uploads );
				$job['total']  += count( $uploads );
				return true; }
			$job['state'] = 'complete';
			self::save_job( $job );
			do_action( 'baza_helper_image_formats_updated', $job['id'] );
			if ( $job['settings']['purge_cache'] ) {
				self::purge_page_caches(); }
		}
		return false;
	}
	/** Clears the plugin's own page cache and the supported page-cache plugins: saved HTML must not outlive a change in how pages are rewritten. */
	public static function purge_page_caches(): void {
		if ( class_exists( '\BazaHelper\Optimization\Storage' ) ) {
			\BazaHelper\Optimization\Storage::purge(); }
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain(); }
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache(); }
		if ( defined( 'LSCWP_V' ) ) {
			do_action( 'litespeed_purge_all' ); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party or core hook.
	}
	/** JPEG and PNG pictures shipped by the active plugins (not their libraries or tests). @return string[] */
	private static function plugin_images(): array {
		$out = array();
		foreach ( wp_get_active_and_valid_plugins() as $plugin_file ) {
			$directory = dirname( $plugin_file );
			if ( trailingslashit( $directory ) === trailingslashit( baza_helper_plugins_dir() ) || ! is_dir( $directory ) ) {
				continue; }
			$filter   = new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( $directory, \FilesystemIterator::SKIP_DOTS ),
				static function ( $current ): bool {
					return ! $current->isDir() || ! in_array( $current->getFilename(), array( 'node_modules', 'vendor', 'tests', 'test', 'docs', 'languages', '.git' ), true );
				}
			);
			foreach ( new \RecursiveIteratorIterator( $filter ) as $file ) {
				if ( $file->isFile() && ! $file->isLink() && $file->getSize() >= 6144 && preg_match( '/\.(jpe?g|png)$/i', $file->getFilename() ) && Paths::source_allowed( $file->getPathname() ) ) {
					$out[] = $file->getPathname(); }
				if ( count( $out ) >= 1500 ) {
					break 2; }
			}
		}
		return $out;
	}
	/**
	 * Pictures a page, a stylesheet or a script asked for that have no converted copy yet: remember them, and convert
	 * them in the background. So every picture that is really shown, wherever it comes from, ends up converted.
	 *
	 * @param string[] $urls Addresses seen.
	 */
	public static function queue_seen( array $urls ): void {
		$settings = Config::get();
		if ( ! $settings['enabled'] || ! $settings['discover'] || ! $urls ) {
			return; }
		$caps = Config::capabilities();
		if ( ! ( $settings['webp'] && $caps['webp'] ) && ! ( $settings['avif'] && $caps['avif'] ) ) {
			return; }
		$have  = ( new Results() )->many( $urls );
		$queue = (array) get_option( SEEN_OPTION, array() );
		$added = 0;
		foreach ( array_unique( $urls ) as $url ) {
			$key = Paths::key( (string) $url );
			if ( '' === $key || isset( $have[ $key ] ) || isset( $queue[ $key ] ) || count( $queue ) >= 400 || get_transient( 'baza_helper_img_try_' . $key ) ) {
				continue; }
			$file = Paths::url_file( (string) $url );
			if ( '' === $file || ! preg_match( '/\.(jpe?g|png)$/i', $file ) ) {
				continue; }
			// Each picture is tried once a week: one that cannot be made smaller is not retried on every page view.
			set_transient( 'baza_helper_img_try_' . $key, 1, WEEK_IN_SECONDS );
			$queue[ $key ] = array(
				'url'  => (string) $url,
				'file' => $file,
			);
			++$added;
		}
		if ( ! $added ) {
			return; }
		update_option( SEEN_OPTION, $queue, false );
		self::ensure_job();
	}
	/** Make sure a worker will go through what was queued. */
	private static function ensure_job(): void {
		$job = self::job();
		if ( in_array( $job['state'] ?? '', array( 'running', 'paused' ), true ) ) {
			if ( 'running' === $job['state'] ) {
				self::schedule( $job['id'] ); }
			return; }
		if ( ! Paths::mkdir() ) {
			return; }
		$job = array(
			'id'              => wp_generate_uuid4(),
			'state'           => 'running',
			'phase'           => 'seen',
			'cursor'          => 0,
			'total'           => 0,
			'processed'       => 0,
			'files'           => 0,
			'generated'       => 0,
			'skipped'         => 0,
			'failed'          => 0,
			'bytes_original'  => 0,
			'bytes_generated' => 0,
			'pending'         => array(),
			'failed_tasks'    => array(),
			'uploads'         => array(),
			'assets'          => array(),
			'asset_cursor'    => 0,
			'errors'          => array(),
			'settings'        => Config::get(),
			'started'         => time(),
			'updated'         => time(),
		);
		update_option( JOB_OPTION, $job, false );
		self::schedule( $job['id'] );
	}
	public static function status(): array {
		$job  = self::job();
		$caps = Config::capabilities();
		if ( empty( $job['id'] ) ) {
			return array(
				'state'        => 'idle',
				'capabilities' => $caps,
			); }
		$public                 = array_intersect_key( $job, array_fill_keys( array( 'id', 'state', 'phase', 'total', 'processed', 'files', 'generated', 'skipped', 'failed', 'bytes_original', 'bytes_generated', 'errors', 'started', 'updated', 'asset_cursor', 'style_cursor', 'retry_total', 'retry_done' ), true ) );
		$public['errors']       = self::describe_errors( (array) ( $public['errors'] ?? array() ) );
		$public['retryable']    = array_keys( (array) ( $job['failed_tasks'] ?? array() ) );
		$public['capabilities'] = $caps;
		$public['next_run']     = wp_next_scheduled( CRON_HOOK, array( $job['id'] ) );
		return $public;
	}
}
