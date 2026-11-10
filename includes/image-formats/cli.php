<?php
/**
 * WP-CLI: generate WebP / AVIF copies of the media library from the command line.
 *
 * The same job as the dashboard's WebP / AVIF tab (same settings, same worker, same results), but run
 * in the shell with no browser, no cron and no time limit of a web request.
 *
 * @package BazaHelper
 */

namespace BazaHelper\ImageFormats;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Generates WebP / AVIF copies of the images in the media library.
 */
final class Cli {

	/**
	 * Generates WebP / AVIF copies of every image in the media library.
	 *
	 * Starts a job (or resumes a paused one) and works through it in this process until it is
	 * finished. Which formats are made, the quality, the batch size and the pixel limit come from the
	 * WebP / AVIF tab of Baza Helper; the image manager must be enabled there first. Files that already
	 * have a current copy are skipped, so it is safe to run again after adding images.
	 *
	 * ## OPTIONS
	 *
	 * [--retry]
	 * : Run only the files that failed last time.
	 *
	 * [--force]
	 * : Encode every copy again, even those that already exist (the default only makes the missing ones).
	 *
	 * [--enable]
	 * : Turn the image manager on first (the same switch as on the WebP / AVIF tab).
	 *
	 * ## EXAMPLES
	 *
	 *     # Turn the manager on and convert the whole library.
	 *     $ wp baza-helper images generate --enable
	 *
	 *     # Convert the whole library.
	 *     $ wp baza-helper images generate
	 *
	 *     # Encode everything again.
	 *     $ wp baza-helper images generate --force
	 *
	 *     # Try again for the files that failed.
	 *     $ wp baza-helper images generate --retry
	 *
	 * @param array<int,string>   $args       Positional arguments (none).
	 * @param array<string,mixed> $assoc_args Named arguments.
	 */
	public function generate( $args, $assoc_args ): void {
		unset( $args );
		if ( ! empty( $assoc_args['enable'] ) ) {
			$settings            = Config::get();
			$settings['enabled'] = true;
			update_option( OPTION, Config::sanitize( $settings ) );
			\WP_CLI::log( __( 'Image manager turned on.', 'baza-helper' ) );
		}
		$job   = Manager::job();
		$state = (string) ( $job['state'] ?? '' );

		if ( ! empty( $assoc_args['force'] ) ) {
			if ( ! empty( $assoc_args['retry'] ) ) {
				\WP_CLI::error( __( '--force and --retry cannot be used together.', 'baza-helper' ) ); }
			// A job that is still running or paused keeps the choice it was started with: it has to be cancelled first.
			if ( in_array( $state, array( 'running', 'paused' ), true ) ) {
				\WP_CLI::error( __( 'A generation job already exists. Cancel it first (wp baza-helper images cancel), then run this again with --force.', 'baza-helper' ) ); }
			\WP_CLI::log( __( 'Regenerating every image, also those that already have copies.', 'baza-helper' ) );
		}

		if ( ! empty( $assoc_args['retry'] ) ) {
			$result = Manager::control( 'retry', (string) ( $job['id'] ?? '' ) );
		} elseif ( 'paused' === $state ) {
			\WP_CLI::log( __( 'Resuming the paused job.', 'baza-helper' ) );
			$result = Manager::control( 'resume', (string) $job['id'] );
		} elseif ( 'running' === $state ) {
			\WP_CLI::log( __( 'Continuing the running job.', 'baza-helper' ) );
			$result = $job;
		} else {
			$result = Manager::start( ! empty( $assoc_args['force'] ) );
		}
		if ( is_wp_error( $result ) ) {
			$message = $result->get_error_message();
			if ( 'baza_helper_images_disabled' === $result->get_error_code() ) {
				$message .= ' ' . __( 'Run the command with --enable, or switch it on in Baza Helper, WebP / AVIF.', 'baza-helper' );
			}
			\WP_CLI::error( $message );
		}
		$this->work( (string) $result['id'], (int) ( $result['total'] ?? 0 ) );
	}

	/**
	 * Shows the state of the current (or last) job and what this server can encode.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Render the output as text or JSON.
	 * ---
	 * default: text
	 * options:
	 *   - text
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp baza-helper images status
	 *     $ wp baza-helper images status --format=json
	 *
	 * @param array<int,string>   $args       Positional arguments (none).
	 * @param array<string,mixed> $assoc_args Named arguments.
	 */
	public function status( $args, $assoc_args ): void {
		unset( $args );
		$status = Manager::status();
		if ( 'json' === ( $assoc_args['format'] ?? 'text' ) ) {
			\WP_CLI::line( (string) wp_json_encode( $status ) );
			return;
		}
		$caps = $status['capabilities'];
		\WP_CLI::line( 'WebP encoder: ' . ( $caps['webp'] ? 'yes' : 'no' ) );
		\WP_CLI::line( 'AVIF encoder: ' . ( $caps['avif'] ? 'yes' : 'no' ) );
		\WP_CLI::line( 'State: ' . $status['state'] );
		if ( 'idle' === $status['state'] ) {
			return;
		}
		\WP_CLI::line( sprintf( 'Images: %d of %d', (int) $status['processed'], (int) $status['total'] ) );
		\WP_CLI::line( sprintf( 'Files: %d (made %d, skipped %d, failed %d)', (int) $status['files'], (int) $status['generated'], (int) $status['skipped'], (int) $status['failed'] ) );
		if ( ! empty( $status['bytes_original'] ) ) {
			\WP_CLI::line( sprintf( 'Size: %s to %s', size_format( (int) $status['bytes_original'] ), size_format( (int) $status['bytes_generated'] ) ) );
		}
		foreach ( array_slice( (array) ( $status['errors'] ?? array() ), -5 ) as $error ) {
			\WP_CLI::warning( trim( ( $error['file'] ?? '' ) . ' ' . ( $error['message'] ?? '' ) ) );
		}
	}

	/**
	 * Pauses the running job. Continue it with `generate`.
	 */
	public function pause(): void {
		$this->control( 'pause', __( 'Paused.', 'baza-helper' ) );
	}

	/**
	 * Cancels the current job. Copies already made are kept.
	 */
	public function cancel(): void {
		$this->control( 'cancel', __( 'Cancelled.', 'baza-helper' ) );
	}

	private function control( string $command, string $message ): void {
		$job    = Manager::job();
		$result = Manager::control( $command, (string) ( $job['id'] ?? '' ) );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}
		\WP_CLI::success( $message );
	}

	/** Runs the worker in this process until the job leaves the running state. */
	private function work( string $id, int $total ): void {
		$bar   = \WP_CLI\Utils\make_progress_bar( __( 'Converting images', 'baza-helper' ), max( 1, $total ) );
		$done  = 0;
		$stuck = 0;
		while ( true ) {
			$job = Manager::job();
			if ( ( $job['id'] ?? '' ) !== $id ) {
				$bar->finish();
				\WP_CLI::error( __( 'The job was replaced from the dashboard.', 'baza-helper' ) );
			}
			if ( 'running' !== ( $job['state'] ?? '' ) ) {
				break;
			}
			$files = (int) $job['files'];
			Manager::tick( $id );
			$job = Manager::job();
			$now = min( (int) $job['processed'], max( 1, $total ) );
			if ( $now > $done ) {
				$bar->tick( $now - $done );
				$done = $now;
			}
			// Another worker (the dashboard, cron) may hold the lock; wait for it instead of spinning.
			if ( (int) $job['files'] === $files && 'running' === ( $job['state'] ?? '' ) ) {
				if ( ++$stuck > 120 ) {
					$bar->finish();
					\WP_CLI::error( __( 'No progress for two minutes; another worker may be holding the job.', 'baza-helper' ) );
				}
				sleep( 1 );
			} else {
				$stuck = 0;
			}
		}
		$bar->finish();
		wp_clear_scheduled_hook( CRON_HOOK, array( $id ) );

		$job   = Manager::job();
		$state = (string) ( $job['state'] ?? '' );
		$sum   = sprintf(
			/* translators: 1: images, 2: files made, 3: files skipped, 4: files failed. */
			__( '%1$d images, %2$d copies made, %3$d skipped, %4$d failed.', 'baza-helper' ),
			(int) $job['processed'],
			(int) $job['generated'],
			(int) $job['skipped'],
			(int) $job['failed']
		);
		if ( 'complete' === $state ) {
			if ( ! empty( $job['failed'] ) ) {
				\WP_CLI::warning( $sum . ' ' . __( 'Run with --retry to try the failed files again.', 'baza-helper' ) );
			} else {
				\WP_CLI::success( $sum );
			}
			return;
		}
		foreach ( array_slice( Manager::describe_errors( (array) ( $job['errors'] ?? array() ) ), -3 ) as $error ) {
			\WP_CLI::warning( trim( ( $error['file'] ?? '' ) . ' ' . ( $error['message'] ?? '' ) . ( ! empty( $error['detail'] ) ? ' (' . $error['detail'] . ')' : '' ) ) );
		}
		\WP_CLI::error( sprintf( /* translators: %s: job state. */ __( 'The job stopped (%s).', 'baza-helper' ), $state ), false );
		\WP_CLI::halt( 1 );
	}
}

\WP_CLI::add_command( 'baza-helper images', Cli::class );
