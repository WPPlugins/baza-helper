<?php
namespace BazaHelper\ImageFormats;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class Admin {
	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_image_save', array( self::class, 'save' ) );
		add_action( 'wp_ajax_baza_helper_image_job', array( self::class, 'action' ) );
		add_action( 'wp_ajax_baza_helper_image_status', array( self::class, 'status' ) );
		add_action(
			'admin_enqueue_scripts',
			static function ( string $hook ): void {
				if ( $hook !== 'toplevel_page_baza-helper' ) {
					return; }
				\BazaHelper\Assets::script( 'image-formats-admin' );
				$confirm_regen = __( 'Encode every image again, even those that already have WebP copies? This can take a long time on a large library.', 'baza-helper' );
				wp_localize_script(
					'baza-helper-image-formats-admin',
					'bazaHelperImageFormats',
					array(
						'ajaxUrl' => admin_url( 'admin-ajax.php' ),
						'nonce'   => wp_create_nonce( 'baza_helper_settings_save' ),
						'saved'   => __( 'Settings saved.', 'baza-helper' ),
						'saving'  => __( 'Saving…', 'baza-helper' ),
						'error'   => __( 'Failed to save settings.', 'baza-helper' ),
						'states'  => array(
							'idle'      => __( 'Ready', 'baza-helper' ),
							'running'   => __( 'Running', 'baza-helper' ),
							'paused'    => __( 'Paused', 'baza-helper' ),
							'complete'  => __( 'Complete', 'baza-helper' ),
							'cancelled' => __( 'Cancelled', 'baza-helper' ),
						),
						'completeErrors' => __( 'Done with errors', 'baza-helper' ),
						'confirmRegenerate' => $confirm_regen,
						'errorsUi' => array(
							'title'     => __( 'Errors', 'baza-helper' ),
							'files'     => __( 'pictures', 'baza-helper' ),
							'retryAll'  => __( 'Retry all', 'baza-helper' ),
							'retrySel'  => __( 'Retry selected', 'baza-helper' ),
							'clear'     => __( 'Clear list', 'baza-helper' ),
							'hide'      => __( 'Hide', 'baza-helper' ),
							'show'      => __( 'Show errors', 'baza-helper' ),
							'selectAll' => __( 'Select all pictures of this cause', 'baza-helper' ),
							'general'   => __( 'Whole job', 'baza-helper' ),
						),
						'phases'  => array(
							'media'   => __( 'Media library', 'baza-helper' ),
							'assets'  => __( 'Theme and plugin images', 'baza-helper' ),
							'seen'    => __( 'Images found on pages', 'baza-helper' ),
							'uploads' => __( 'New uploads', 'baza-helper' ),
							'retry'   => __( 'Retrying errors', 'baza-helper' ),
							'styles'  => __( 'Stylesheets', 'baza-helper' ),
						),
					)
				);
			}
		);
	}
	private static function permission(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'baza-helper' ) ), 403 );
		} check_ajax_referer( 'baza_helper_settings_save', 'nonce' ); }
	public static function save(): void {
		self::permission();
		$input    = isset( $_POST['baza_helper_image_settings'] ) ? \BazaHelper\Request::post_array( 'baza_helper_image_settings' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller, or read-only navigation state.
		$settings = Config::sanitize( $input );
		update_option( OPTION, $settings, false );
		if ( ! $settings['enabled'] && ( Manager::job()['state'] ?? '' ) === 'running' ) {
			Manager::control( 'pause' ); }
		wp_send_json_success(
			array(
				'message' => __( 'Settings saved.', 'baza-helper' ),
				'status'  => Manager::status(),
			)
		);
	}
	public static function action(): void {
		self::permission();
		$command = sanitize_key( is_string( $_POST['command'] ?? null ) ? \BazaHelper\Request::post_text( 'command' ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller, or read-only navigation state.
		// Errors recorded by an older version have no saved task: "Retry errors" then runs the missing-images pass, which meets those files again.
		$old_job = 'retry' === $command ? Manager::job() : array();
		if ( 'retry' === $command && ! empty( $old_job['id'] ) && empty( $old_job['failed_tasks'] ) && ! empty( $old_job['failed'] ) && 'running' !== ( $old_job['state'] ?? '' ) ) {
			$command = 'start'; }
		// Keys of the pictures ticked in the error list (none: every failed one).
		$keys    = isset( $_POST['keys'] ) && is_array( $_POST['keys'] ) ? array_filter( array_map( 'sanitize_key', \BazaHelper\Request::post_array( 'keys' ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller; every key is sanitized.
		$result  = in_array( $command, array( 'start', 'regenerate' ), true ) ? Manager::start( 'regenerate' === $command ) : Manager::control( $command, sanitize_text_field( wp_unslash( $_POST['job_id'] ?? '' ) ), $keys ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller, or read-only navigation state.
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'status'  => Manager::status(),
				),
				400
			); }
		wp_send_json_success( array( 'status' => Manager::status() ) );
	}
	public static function status(): void {
		self::permission();
		Manager::heal();
		Manager::kick();
		wp_send_json_success( array( 'status' => Manager::status() ) ); }
	private static function field( string $key, string $label, string $type = 'checkbox', int $min = 1, int $max = 100, string $help = '' ): void {
		$settings = Config::get();
		$id       = 'baza-helper-image-' . $key;
		echo '<div class="baza-helper-field baza-helper-landing-admin-field' . ( $type === 'checkbox' ? ' baza-helper-switch-field' : '' ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>' . ( '' !== $help ? '<div class="baza-helper-field-input">' : '' ) . '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="baza_helper_image_settings[' . esc_attr( $key ) . ']"';
		if ( $type === 'checkbox' ) {
			echo ' value="1" ' . checked( $settings[ $key ], true, false ); } else {
			echo ' min="' . esc_attr( (string) $min ) . '" max="' . esc_attr( (string) $max ) . '" step="1" value="' . esc_attr( (string) absint( $settings[ $key ] ) ) . '"'; }
		echo '>';
		// Guidance belongs inside the field it explains, under its control.
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p></div>'; }
		echo '</div>';
	}

	/** The generation queue: first on the screen, because it is what the tab is for. */
	private static function queue(): void {
		echo '<div class="baza-helper-ui-card" id="baza-helper-image-progress"><h3>' . esc_html__( 'Generation queue', 'baza-helper' ) . '</h3><div class="baza-helper-queue-head"><p id="baza-helper-image-state" role="status" aria-live="polite"></p><span id="baza-helper-image-percent" aria-hidden="true">0%</span></div><progress id="baza-helper-image-progress-bar" max="100" value="0" aria-labelledby="baza-helper-image-state"></progress><dl class="baza-helper-image-metrics">';
		foreach ( array(
			'processed' => __( 'Media processed', 'baza-helper' ),
			'files'     => __( 'Image variants processed', 'baza-helper' ),
			'generated' => __( 'Formats generated', 'baza-helper' ),
			'skipped'   => __( 'Skipped', 'baza-helper' ),
			'failed'    => __( 'Errors', 'baza-helper' ),
			'saved'     => __( 'Bytes saved', 'baza-helper' ),
		) as $key => $label ) {
			echo '<div><dt>' . esc_html( $label ) . '</dt><dd data-image-metric="' . esc_attr( $key ) . '">0</dd></div>'; }
		echo '</dl><div class="baza-helper-image-actions">';
		foreach ( array(
			'start'      => __( 'Generate missing images', 'baza-helper' ),
			'regenerate' => __( 'Regenerate all images', 'baza-helper' ),
			'pause'  => __( 'Pause', 'baza-helper' ),
			'resume' => __( 'Resume', 'baza-helper' ),
			'retry'  => __( 'Retry errors', 'baza-helper' ),
			'cancel' => __( 'Cancel job', 'baza-helper' ),
		) as $key => $label ) {
			echo '<button type="button" class="bbc-button' . ( 'start' === $key ? ' bbc-button-primary' : '' ) . '" data-image-command="' . esc_attr( $key ) . '"' . ( in_array( $key, array( 'start', 'regenerate' ), true ) ? '' : ' hidden' ) . '>' . esc_html( $label ) . '</button>'; }
		echo '</div><div id="baza-helper-image-error-groups" class="baza-helper-image-errors" hidden></div><p class="description">' . esc_html__( 'WP-Cron runs asynchronously. Leave this tab open for live progress; generation continues when the tab is closed. No image encoding runs inside an AJAX save request.', 'baza-helper' ) . '</p></div>';
	}
	public static function render(): void {
		$caps = Config::capabilities();
		echo '<div class="baza-helper-landing-admin baza-helper-image-manager"><p class="description">' . esc_html__( 'Create optimized copies in the background. Original files, attachment IDs, alt text and image dimensions stay intact.', 'baza-helper' ) . '</p>';
		self::queue();
		echo '<div class="baza-helper-ui-card"><h3>' . esc_html__( 'Server support', 'baza-helper' ) . '</h3><div class="baza-helper-image-capabilities">';
		foreach ( array(
			'webp' => 'WebP',
		) as $key => $label ) {
			echo '<span class="baza-helper-image-capability" data-supported="' . ( $caps[ $key ] ? 'true' : 'false' ) . '">' . esc_html( $label . ': ' . ( $caps[ $key ] ? __( 'Available', 'baza-helper' ) : __( 'Unavailable', 'baza-helper' ) ) ) . '</span>'; }
		if ( ! in_array( 'avif', Config::delivery_formats(), true ) ) {
			echo '<a class="baza-helper-image-capability baza-helper-image-capability-pro" data-supported="false" href="' . esc_url( 'https://bazadevelopers.com/docs/baza-helper/webp-and-avif-images-automatic-conversion-and-delivery/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( 'AVIF: ' . __( 'Available in Pro', 'baza-helper' ) ) . '</a>';
		}
		echo '</div><p class="description">' . esc_html__( 'Formats require support in the server GD/Imagick library. Unsupported formats are skipped; originals continue to work.', 'baza-helper' ) . '</p>';
		if ( $caps['cron_disabled'] ) {
			echo '<p class="baza-helper-alert">' . esc_html__( 'WP-Cron is disabled. An external scheduler must run the due WordPress cron events.', 'baza-helper' ) . '</p>'; }
		echo '</div><div class="baza-helper-ui-card"><h3>' . esc_html__( 'Formats and quality', 'baza-helper' ) . '</h3><div class="baza-helper-fields">';
		self::field( 'enabled', __( 'Enable image manager', 'baza-helper' ) );
		self::field( 'auto_upload', __( 'Automatically compress new images', 'baza-helper' ), 'checkbox', 1, 100, __( 'New uploads are converted in the background using the selected formats and quality. Responsive sizes are included when enabled. Original files are preserved.', 'baza-helper' ) );
		self::field( 'webp', __( 'Generate WebP', 'baza-helper' ) );
		self::field( 'webp_quality', __( 'WebP quality', 'baza-helper' ), 'number' );
		// A build without AVIF (the directory and the free build): the way to the plans, nothing that works.
		if ( ! in_array( 'avif', Config::delivery_formats(), true ) ) {
			echo wp_kses_post( \BazaHelper\Modules::pro_stub( __( 'AVIF images', 'baza-helper' ), __( 'Even lighter copies of your pictures, next to the free WebP ones: AVIF files are usually 20 to 30 percent smaller than WebP. Available in Baza Helper Pro.', 'baza-helper' ), 'https://bazadevelopers.com/docs/baza-helper/webp-and-avif-images-automatic-conversion-and-delivery/' ) );
		}
		self::field( 'only_smaller', __( 'Keep only files smaller than the original', 'baza-helper' ) );
		echo '</div></div><div class="baza-helper-ui-card"><h3>' . esc_html__( 'Sources and workload', 'baza-helper' ) . '</h3><div class="baza-helper-fields">';
		self::field( 'include_sizes', __( 'Include responsive image sizes', 'baza-helper' ) );
		self::field( 'include_original', __( 'Include full-resolution originals', 'baza-helper' ) );
		self::field( 'include_theme_assets', __( 'Include theme image assets', 'baza-helper' ) );
		self::field( 'include_plugin_assets', __( 'Include plugin images (booking calendar and others)', 'baza-helper' ) );
		$discover_text = __( 'Any local picture a page, a stylesheet or a script asks for and that has no WebP yet is converted in the background, so images from builders, plugins and scripts are covered too, not only the media library.', 'baza-helper' );
		self::field( 'discover', __( 'Convert images found on pages automatically', 'baza-helper' ), 'checkbox', 1, 100, $discover_text );
		self::field( 'batch_size', __( 'Files per cron batch', 'baza-helper' ), 'number', 1, 10 );
		self::field( 'budget_seconds', __( 'Batch time budget (seconds)', 'baza-helper' ), 'number', 5, 25 );
		self::field( 'max_megapixels', __( 'Maximum source size (megapixels)', 'baza-helper' ), 'number', 1, 100 );
		echo '</div></div><div class="baza-helper-ui-card"><h3>' . esc_html__( 'Frontend delivery', 'baza-helper' ) . '</h3><div class="baza-helper-fields">';
		self::field( 'rewrite_html', __( 'Automatically switch images', 'baza-helper' ) );
		self::field( 'rewrite_css', __( 'Automatically switch backgrounds and CSS', 'baza-helper' ) );
		self::field( 'dynamic_content', __( 'Support dynamically inserted images', 'baza-helper' ) );
		self::field( 'purge_cache', __( 'Clear supported page caches when the job completes', 'baza-helper' ) );
		$format_note = __( 'WebP is preferred, with the original as fallback. Existing picture elements and external images are preserved.', 'baza-helper' );
		echo '</div><p class="description">' . esc_html( $format_note ) . '</p></div>';
		echo '</div>';
	}
}
