<?php
/**
 * Updates must stay on. Baza Helper is updated all the time (new antivirus signatures, vulnerability fixes, speed work), and a copy that is
 * never updated protects less every week. Two notices for administrators, on every admin screen:
 *
 *  1. A reminder every three days to keep updates on (first one three days after the plugin was first used).
 *  2. A warning, at once and on every screen, when updates are switched off somewhere: a constant in wp-config.php (DISALLOW_FILE_MODS,
 *     AUTOMATIC_UPDATER_DISABLED), blocked requests to the update servers (WP_HTTP_BLOCK_EXTERNAL), code in a theme, plugin or mu-plugin
 *     (found by trying the filters WordPress uses, not by looking at files), or a known plugin that turns updates off. The warning says what
 *     was found. While it shows, the reminder waits.
 *
 * Both have "Do not remind me again", which is final. Filter `baza_helper_updates_guard` (false) turns both off.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class UpdatesGuard {

	private const STATE = 'baza_helper_updates_guard';
	private const NONCE = 'baza_helper_updates_guard';
	private const EVERY = 3 * DAY_IN_SECONDS;

	/** Plugins whose job is to switch updates off: folder name => name. */
	private const BLOCKERS = array(
		'easy-updates-manager'                  => 'Easy Updates Manager',
		'stops-core-theme-and-plugin-updates'   => 'Easy Updates Manager',
		'disable-updates-manager'               => 'Disable Updates Manager',
		'disable-wordpress-updates'             => 'Disable WordPress Updates',
		'disable-all-wordpress-updates'         => 'Disable All WordPress Updates',
		'disable-updates'                       => 'Disable Updates',
		'wp-updates-disabler'                   => 'WP Updates Disabler',
		'updates-manager'                       => 'Updates Manager',
		'disable-plugin-updates'                => 'Disable Plugin Updates',
		'block-wp-update'                       => 'Block WP Update',
	);

	public static function boot(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
		add_action( 'network_admin_notices', array( self::class, 'render' ) );
		add_action( 'wp_ajax_baza_helper_updates_guard', array( self::class, 'ajax' ) );
	}

	/** @return array{off:int,warn_off:int,next:int} */
	private static function state(): array {
		$saved = get_option( self::STATE, array() );
		$saved = is_array( $saved ) ? $saved : array();
		return array(
			'off'      => empty( $saved['off'] ) ? 0 : 1,
			'warn_off' => empty( $saved['warn_off'] ) ? 0 : 1,
			'next'     => (int) ( $saved['next'] ?? 0 ),
		);
	}

	/**
	 * What switches updates off here. Empty when updates are on.
	 *
	 * @return string[] Plain-language findings.
	 */
	public static function problems(): array {
		$found    = array();
		$basename = plugin_basename( BAZA_HELPER_FILE );

		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			$found[] = __( 'DISALLOW_FILE_MODS is set in wp-config.php: WordPress cannot install or update any plugin.', 'baza-helper' );
		}
		if ( defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED ) {
			$found[] = __( 'AUTOMATIC_UPDATER_DISABLED is set in wp-config.php: nothing is updated automatically.', 'baza-helper' );
		}

		// Requests to the update servers: the directory, and the Baza server for a self-hosted build.
		$hosts = array( 'https://api.wordpress.org/' );
		if ( class_exists( Updater::class ) && defined( 'BAZA_HELPER_UPDATE_SERVER_URL' ) ) {
			$hosts[] = (string) BAZA_HELPER_UPDATE_SERVER_URL;
		}
		if ( function_exists( '_wp_http_get_object' ) ) {
			foreach ( $hosts as $host ) {
				if ( _wp_http_get_object()->block_request( $host ) ) {
					/* translators: %s: server address */
					$found[] = sprintf( __( 'Requests to %s are blocked (WP_HTTP_BLOCK_EXTERNAL without this host in WP_ACCESSIBLE_HOSTS, or a filter): updates cannot be found.', 'baza-helper' ), (string) wp_parse_url( $host, PHP_URL_HOST ) );
				}
			}
		}

		// Code in a theme, a plugin or an mu-plugin: try the filters WordPress uses with an update that should come through.
		if ( false !== apply_filters( 'pre_site_transient_update_plugins', false ) ) {
			$found[] = __( 'Code on this site replaces the list of plugin updates (the filter pre_site_transient_update_plugins).', 'baza-helper' );
		}
		$probe = (object) array(
			'last_checked' => time(),
			'checked'      => array( $basename => '0.0.0' ),
			'response'     => array(
				$basename => (object) array(
					'slug'        => 'baza-helper',
					'plugin'      => $basename,
					'new_version' => '99.0.0',
				),
			),
		);
		$after = apply_filters( 'site_transient_update_plugins', $probe );
		if ( ! is_object( $after ) || ! isset( $after->response[ $basename ] ) ) {
			$found[] = __( 'Code on this site hides plugin updates from the list (the filter site_transient_update_plugins).', 'baza-helper' );
		}
		if ( true === apply_filters( 'automatic_updater_disabled', false ) ) {
			$found[] = __( 'Code on this site turns the automatic updater off (the filter automatic_updater_disabled).', 'baza-helper' );
		}
		if ( ! apply_filters( 'auto_update_plugin', true, (object) array( 'plugin' => $basename, 'slug' => 'baza-helper' ) ) ) {
			$found[] = __( 'Code on this site forbids automatic plugin updates (the filter auto_update_plugin).', 'baza-helper' );
		}
		if ( ! wp_next_scheduled( 'wp_update_plugins' ) && ! wp_installing() ) {
			$found[] = __( 'The WordPress task that looks for plugin updates is not scheduled.', 'baza-helper' );
		}

		// Plugins made to switch updates off.
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$names = array();
		foreach ( $active as $file ) {
			$folder = (string) strtok( (string) $file, '/' );
			if ( isset( self::BLOCKERS[ $folder ] ) ) {
				$names[ self::BLOCKERS[ $folder ] ] = true;
			}
		}
		if ( $names ) {
			/* translators: %s: plugin names */
			$found[] = sprintf( __( 'A plugin that turns updates off is active: %s.', 'baza-helper' ), implode( ', ', array_keys( $names ) ) );
		}

		return array_values( array_unique( $found ) );
	}

	/** Which notice is due now: 'warn', 'remind' or ''. */
	public static function due( array $problems ): string {
		if ( ! apply_filters( 'baza_helper_updates_guard', true ) || ! current_user_can( 'update_plugins' ) ) {
			return '';
		}
		$state = self::state();
		if ( $problems && ! $state['warn_off'] ) {
			return 'warn';
		}
		if ( $state['off'] ) {
			return '';
		}
		$next = $state['next'] ? $state['next'] : (int) get_option( 'baza_helper_installed_at', 0 ) + self::EVERY;
		return time() >= $next && $next > self::EVERY ? 'remind' : '';
	}

	public static function render(): void {
		$problems = self::problems();
		$kind     = self::due( $problems );
		if ( '' === $kind ) {
			return;
		}
		$warn = 'warn' === $kind;
		?>
		<div class="notice <?php echo $warn ? 'notice-error' : 'notice-warning'; ?> baza-helper-review" id="baza-helper-updates-guard" data-nonce="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>">
			<?php echo wp_kses( ReviewNotice::logo(), baza_helper_allowed_html() ); ?>
			<div class="baza-helper-review-body">
				<p class="baza-helper-review-title"><strong><?php echo esc_html( $warn ? __( 'Important: updates are switched off on this site', 'baza-helper' ) : __( 'Important: keep plugin updates on', 'baza-helper' ) ); ?></strong></p>
				<p><?php esc_html_e( 'Baza Helper is updated all the time: new antivirus signatures and vulnerability fixes, speed and optimization improvements, new tools. A copy that is not updated protects the site less every week and may stop working with new WordPress versions.', 'baza-helper' ); ?></p>
				<?php if ( $warn ) : ?>
					<p><?php esc_html_e( 'What was found:', 'baza-helper' ); ?></p>
					<ul style="margin:0 0 4px 18px;list-style:disc">
						<?php foreach ( $problems as $line ) : ?>
							<li><?php echo esc_html( $line ); ?></li>
						<?php endforeach; ?>
					</ul>
					<p><?php esc_html_e( 'Ask the developer of this site to remove it, or to leave updates on at least for Baza Helper.', 'baza-helper' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Please do not switch updates off, in the code, in the theme or with a plugin. Turn on automatic updates for Baza Helper on the Plugins screen so it always has the latest protection.', 'baza-helper' ); ?></p>
				<?php endif; ?>
				<p class="baza-helper-review-actions">
					<?php if ( ! $warn ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>" data-guard="later"><?php esc_html_e( 'Open the Plugins screen', 'baza-helper' ); ?></a>
						<a class="button" href="#" role="button" data-guard="later"><?php esc_html_e( 'Remind me in 3 days', 'baza-helper' ); ?></a>
					<?php endif; ?>
					<a class="button-link" href="#" role="button" data-guard="off"><?php esc_html_e( 'Do not remind me again', 'baza-helper' ); ?></a>
				</p>
			</div>
		</div>
		<?php
		wp_register_style( 'baza-helper-review', false, array(), BAZA_HELPER_VERSION );
		wp_enqueue_style( 'baza-helper-review' );
		wp_add_inline_style( 'baza-helper-review', ReviewNotice::css() );
		// The script goes to the footer, not into the notice: the Baza Helper screens catch the notices and print them through wp_kses_post,
		// which drops the <script> tag and leaves its text on the page.
		add_action(
			'admin_print_footer_scripts',
			static function() use ( $kind ): void {
				wp_print_inline_script_tag(
					"(function(){var box=document.getElementById('baza-helper-updates-guard');if(!box)return;box.addEventListener('click',function(e){var a=e.target.closest('[data-guard]');if(!a)return;if(a.getAttribute('href')==='#')e.preventDefault();var body=new URLSearchParams({action:'baza_helper_updates_guard',answer:a.getAttribute('data-guard'),kind:" . wp_json_encode( $kind ) . ",nonce:box.getAttribute('data-nonce')});fetch(" . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ",{method:'POST',credentials:'same-origin',body:body});if(a.getAttribute('href')==='#')box.style.display='none';});})();"
				);
			}
		);
	}

	public static function ajax(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_send_json_error( null, 403 );
		}
		$answer = isset( $_POST['answer'] ) ? sanitize_key( wp_unslash( $_POST['answer'] ) ) : '';
		$kind   = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$state  = self::state();
		if ( 'off' === $answer ) {
			// Final, for the notice that was on the screen: the warning and the reminder are separate answers, but the one who says
			// "no more" to either does not want the other one either.
			$state['off']      = 1;
			$state['warn_off'] = 1;
		} elseif ( 'later' === $answer && 'remind' === $kind ) {
			$state['next'] = time() + self::EVERY;
		}
		update_option( self::STATE, $state, false );
		wp_send_json_success();
	}
}

UpdatesGuard::boot();
