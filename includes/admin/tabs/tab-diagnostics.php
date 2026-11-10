<?php
/**
 * Diagnostics tab (read-only, plus the "Clear log" button).
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\SiteDiagnostics;

$baza_helper_cron  = SiteDiagnostics::cron();
$baza_helper_auto  = SiteDiagnostics::autoload();
$baza_helper_log   = SiteDiagnostics::log();
$baza_helper_env   = SiteDiagnostics::environment();
$baza_helper_heavy = $baza_helper_auto['total'] > SiteDiagnostics::AUTOLOAD_WARN_BYTES;

$baza_helper_repeats = array( '' => __( 'Any repeat', 'baza-helper' ) );
foreach ( $baza_helper_cron['events'] as $baza_helper_e ) {
	$baza_helper_repeats[ $baza_helper_e['repeat_key'] ] = $baza_helper_e['recurrence'];
}
$baza_helper_levels = array( '' => __( 'All levels', 'baza-helper' ) );
foreach ( $baza_helper_log['groups'] as $baza_helper_g ) {
	$baza_helper_levels[ sanitize_html_class( strtolower( str_replace( ' ', '-', $baza_helper_g['level'] ) ) ) ] = $baza_helper_g['level'];
}
?>
<div class="baza-helper-landing-admin baza-helper-diagnostics">
	<?php $baza_helper_errors = array_sum( array_map( static fn( $g ) => in_array( $g['level'], array( 'Fatal error', 'Parse error', 'Error' ), true ) ? $g['count'] : 0, $baza_helper_log['groups'] ) ); ?>
	<div class="baza-helper-dash-summary">
		<div class="baza-helper-dash-tile<?php echo $baza_helper_cron['overdue'] ? ' is-alert' : ''; ?>"><span><?php esc_html_e( 'Overdue cron events', 'baza-helper' ); ?></span><strong><?php echo esc_html( baza_helper_number( $baza_helper_cron['overdue'] ) ); ?></strong></div>
		<div class="baza-helper-dash-tile<?php echo $baza_helper_heavy ? ' is-alert' : ''; ?>"><span><?php esc_html_e( 'Autoloaded options', 'baza-helper' ); ?></span><strong><?php echo esc_html( size_format( $baza_helper_auto['total'] ) ); ?></strong></div>
		<div class="baza-helper-dash-tile<?php echo $baza_helper_errors ? ' is-alert' : ''; ?>"><span><?php esc_html_e( 'Fatal errors in the log', 'baza-helper' ); ?></span><strong><?php echo esc_html( baza_helper_number( $baza_helper_errors ) ); ?></strong></div>
	</div>

	<div class="baza-helper-ui-card" data-diag-card>
		<div class="baza-helper-diag-head">
			<h3><?php esc_html_e( 'Scheduled tasks (WP-Cron)', 'baza-helper' ); ?></h3>
			<?php if ( $baza_helper_cron['events'] ) : ?>
				<div class="baza-helper-diag-filters">
					<?php
					$baza_helper_cron_groups = array(
						'status' => array(
							__( 'Status', 'baza-helper' ),
							array(
								''         => __( 'Any status', 'baza-helper' ),
								'overdue'  => __( 'Overdue', 'baza-helper' ),
								'upcoming' => __( 'Upcoming', 'baza-helper' ),
							),
						),
					);
					if ( count( $baza_helper_repeats ) > 2 ) {
						$baza_helper_cron_groups['repeat'] = array( __( 'Repeats', 'baza-helper' ), $baza_helper_repeats );
					}
					echo wp_kses( baza_helper_filterbox( 'diagnostics', 'cron', $baza_helper_cron_groups ), baza_helper_allowed_html() );
					?>
				</div>
			<?php endif; ?>
		</div>
		<?php if ( $baza_helper_cron['disabled'] ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'WP-Cron is disabled in wp-config.php. Tasks only run if a server cron calls wp-cron.php.', 'baza-helper' ); ?></p></div>
		<?php endif; ?>
		<?php if ( $baza_helper_cron['overdue'] ) : ?>
			<div class="notice notice-warning inline baza-helper-diag-cronhelp">
				<p><strong><?php echo esc_html( sprintf( /* translators: 1: number of overdue tasks, 2: how long the oldest has been waiting. */ _n( '%1$d task is overdue, the oldest for %2$s.', '%1$d tasks are overdue, the oldest for %2$s.', (int) $baza_helper_cron['overdue'], 'baza-helper' ), (int) $baza_helper_cron['overdue'], human_time_diff( (int) $baza_helper_cron['oldest'] ) ) ); ?></strong></p>
				<p><?php esc_html_e( 'WordPress runs its scheduled tasks when someone visits the site, by a request to wp-cron.php. A task that waits for days means that request does not work: a very quiet site, a cache that answers before WordPress starts, a host or a password (basic auth) that blocks the site\'s calls to itself, or DISABLE_WP_CRON without a server cron.', 'baza-helper' ); ?></p>
				<p><?php esc_html_e( 'Fix: have the server call wp-cron.php every few minutes. In the host\'s cron panel add this line (or ask the host):', 'baza-helper' ); ?></p>
				<p><code>*/5 * * * * curl -s -o /dev/null <?php echo esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ); ?></code></p>
				<?php if ( ! $baza_helper_cron['disabled'] ) : ?>
					<p class="description"><?php esc_html_e( 'If you add a server cron, also put define( \'DISABLE_WP_CRON\', true ); in wp-config.php so the task is not started twice.', 'baza-helper' ); ?></p>
				<?php endif; ?>
				<p>
					<?php if ( $baza_helper_cron['own_overdue'] ) : ?>
						<button type="button" class="bbc-button bbc-button-primary" data-diag-cron="baza_helper_cron_run"><?php esc_html_e( 'Run overdue Baza Helper tasks now', 'baza-helper' ); ?></button>
						<button type="button" class="bbc-button" data-diag-cron="baza_helper_cron_clear" title="<?php echo esc_attr__( 'Drops the one-time tasks that are already due without running them. What they did is queued again when a visitor needs it.', 'baza-helper' ); ?>"><?php echo esc_html( sprintf( /* translators: %d: number of overdue tasks of the plugin. */ _n( 'Remove the %d overdue task', 'Remove the %d overdue tasks', (int) $baza_helper_cron['own_overdue'], 'baza-helper' ), (int) $baza_helper_cron['own_overdue'] ) ); ?></button>
					<?php endif; ?>
					<?php if ( $baza_helper_cron['duplicates'] ) : ?>
						<button type="button" class="bbc-button" data-diag-cron="baza_helper_cron_dedupe"><?php echo esc_html( sprintf( /* translators: %d: number of duplicate tasks. */ _n( 'Remove %d duplicate task', 'Remove %d duplicate tasks', (int) $baza_helper_cron['duplicates'], 'baza-helper' ), (int) $baza_helper_cron['duplicates'] ) ); ?></button>
					<?php endif; ?>
				</p>
			</div>
		<?php endif; ?>
		<?php if ( $baza_helper_cron['events'] ) : ?>
			<table class="baza-helper-diag-table baza-helper-sortable">
				<thead><tr><th><?php esc_html_e( 'Hook', 'baza-helper' ); ?></th><th><?php esc_html_e( 'Next run', 'baza-helper' ); ?></th><th><?php esc_html_e( 'Repeats', 'baza-helper' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $baza_helper_cron['events'] as $baza_helper_event ) : ?>
					<tr data-diag-row data-status="<?php echo $baza_helper_event['overdue'] ? 'overdue' : 'upcoming'; ?>" data-repeat="<?php echo esc_attr( $baza_helper_event['repeat_key'] ); ?>"<?php echo $baza_helper_event['overdue'] ? ' class="is-alert"' : ''; ?>>
						<td><code><?php echo esc_html( $baza_helper_event['hook'] ); ?></code></td>
						<td>
							<?php echo wp_kses( \BazaHelper\Time::html( (int) $baza_helper_event['time'] ), baza_helper_allowed_html() ); ?>
							<?php if ( $baza_helper_event['overdue'] ) : ?>
								<span class="baza-helper-diag-tag"><?php echo esc_html( sprintf( /* translators: %s: how long ago, e.g. "2 hours". */ __( 'overdue %s', 'baza-helper' ), human_time_diff( $baza_helper_event['time'] ) ) ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $baza_helper_event['recurrence'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description" data-diag-empty hidden><?php esc_html_e( 'Nothing matches these filters.', 'baza-helper' ); ?></p>
			<?php if ( $baza_helper_cron['total'] > count( $baza_helper_cron['events'] ) ) : ?>
				<p class="description"><?php echo esc_html( sprintf( /* translators: 1: shown, 2: total. */ __( 'Showing %1$d of %2$d events.', 'baza-helper' ), count( $baza_helper_cron['events'] ), $baza_helper_cron['total'] ) ); ?></p>
			<?php endif; ?>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Nothing is scheduled.', 'baza-helper' ); ?></p>
		<?php endif; ?>
	</div>

	<div class="baza-helper-ui-card" data-diag-card>
		<div class="baza-helper-diag-head">
			<h3><?php esc_html_e( 'Autoloaded options', 'baza-helper' ); ?></h3>
			<div class="baza-helper-diag-filters">
				<?php
				echo wp_kses( baza_helper_filterbox(
					'diagnostics',
					'autoload',
					array(
						'size' => array(
							__( 'Size', 'baza-helper' ),
							array(
								''       => __( 'Any size', 'baza-helper' ),
								'10240'  => __( 'Over 10 KB', 'baza-helper' ),
								'102400' => __( 'Over 100 KB', 'baza-helper' ),
							),
							'min',
						),
					)
				), baza_helper_allowed_html() );
				?>
			</div>
		</div>
		<p class="description">
			<?php echo esc_html( sprintf( /* translators: 1: number of options, 2: total size. */ __( '%1$s options are loaded on every request, %2$s in total.', 'baza-helper' ), baza_helper_number( $baza_helper_auto['count'] ), size_format( $baza_helper_auto['total'] ) ) ); ?>
			<?php if ( $baza_helper_heavy ) : ?>
				<strong><?php esc_html_e( 'That is a lot: more than 800 KB slows every page down.', 'baza-helper' ); ?></strong>
			<?php endif; ?>
		</p>
		<table class="baza-helper-diag-table baza-helper-sortable">
			<thead><tr><th><?php esc_html_e( 'Option', 'baza-helper' ); ?></th><th class="is-num"><?php esc_html_e( 'Size', 'baza-helper' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $baza_helper_auto['top'] as $baza_helper_option ) : ?>
				<tr data-diag-row data-size="<?php echo (int) $baza_helper_option['size']; ?>"<?php echo $baza_helper_option['size'] > 102400 ? ' class="is-alert"' : ''; ?>><td><code><?php echo esc_html( $baza_helper_option['name'] ); ?></code></td><td class="is-num"><?php echo esc_html( size_format( $baza_helper_option['size'] ) ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description" data-diag-empty hidden><?php esc_html_e( 'Nothing matches these filters.', 'baza-helper' ); ?></p>
	</div>

	<div class="baza-helper-ui-card" data-diag-card>
		<div class="baza-helper-diag-head">
			<h3><?php esc_html_e( 'PHP and WordPress log', 'baza-helper' ); ?></h3>
			<?php $baza_helper_can_clear = $baza_helper_log['exists'] && $baza_helper_log['size'] > 0; ?>
			<?php if ( $baza_helper_can_clear || ( $baza_helper_log['groups'] && count( $baza_helper_levels ) > 2 ) ) : ?>
				<div class="baza-helper-diag-filters">
					<?php if ( $baza_helper_can_clear ) : ?>
						<button type="button" class="baza-helper-diag-action" id="baza-helper-diag-clear-log"><?php esc_html_e( 'Clear log', 'baza-helper' ); ?></button>
					<?php endif; ?>
					<?php
					if ( $baza_helper_log['groups'] && count( $baza_helper_levels ) > 2 ) {
						echo wp_kses( baza_helper_filterbox( 'diagnostics', 'log', array( 'level' => array( __( 'Level', 'baza-helper' ), $baza_helper_levels ) ) ), baza_helper_allowed_html() );
					}
					?>
				</div>
			<?php endif; ?>
		</div>
		<?php if ( ! $baza_helper_log['exists'] ) : ?>
			<p class="description">
				<?php
				echo $baza_helper_log['logging']
					? esc_html__( 'Logging is on and the log is empty: nothing has gone wrong yet.', 'baza-helper' )
					: esc_html__( 'No log file. To record errors add define( \'WP_DEBUG\', true ); and define( \'WP_DEBUG_LOG\', true ); to wp-config.php, with WP_DEBUG_DISPLAY set to false.', 'baza-helper' );
				?>
			</p>
		<?php elseif ( ! $baza_helper_log['readable'] ) : ?>
			<p class="description"><?php esc_html_e( 'The log file exists but cannot be read by PHP.', 'baza-helper' ); ?></p>
		<?php elseif ( ! $baza_helper_log['groups'] ) : ?>
			<p class="description"><?php esc_html_e( 'The log has no recognisable entries.', 'baza-helper' ); ?></p>
		<?php else : ?>
			<p class="description"><?php echo esc_html( sprintf( /* translators: 1: file path, 2: size. */ __( 'Last entries of %1$s (%2$s), grouped by message.', 'baza-helper' ), basename( $baza_helper_log['path'] ), size_format( $baza_helper_log['size'] ) ) ); ?></p>
			<ul class="baza-helper-diag-log">
				<?php foreach ( $baza_helper_log['groups'] as $baza_helper_group ) : ?>
					<li data-diag-row data-level="<?php echo esc_attr( sanitize_html_class( strtolower( str_replace( ' ', '-', $baza_helper_group['level'] ) ) ) ); ?>">
						<span class="baza-helper-diag-level"><?php echo esc_html( $baza_helper_group['level'] ); ?></span>
						<span class="baza-helper-diag-msg"><?php echo esc_html( $baza_helper_group['message'] ); ?></span>
						<span class="baza-helper-diag-count">×<?php echo esc_html( baza_helper_number( $baza_helper_group['count'] ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="description" data-diag-empty hidden><?php esc_html_e( 'Nothing matches these filters.', 'baza-helper' ); ?></p>
		<?php endif; ?>
	</div>

	<div class="baza-helper-ui-card" id="baza-helper-diag-install">
		<h3><?php esc_html_e( 'Server and install', 'baza-helper' ); ?></h3>
		<table class="baza-helper-diag-table baza-helper-diag-facts">
			<tbody>
			<?php foreach ( $baza_helper_env as $baza_helper_label => $baza_helper_value ) : ?>
				<tr><th scope="row"><?php echo esc_html( $baza_helper_label ); ?></th><td><?php echo esc_html( $baza_helper_value ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>
