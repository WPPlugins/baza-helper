<?php
/**
 * The dashboard as HTML, so the page and the ajax answer of a switch print the same thing.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The inside of the dashboard: pause banner, summary tiles and one card per tool. */
function baza_helper_dashboard_body(): string {
	$baza_helper_tools  = \BazaHelper\Modules::all();
	$baza_helper_env    = \BazaHelper\Environment::status();
	$baza_helper_total  = count( $baza_helper_tools );
	$baza_helper_active = count( array_filter( $baza_helper_tools, static fn( $t ) => $t['enabled'] && $t['available'] ) );
	$baza_helper_cron   = \BazaHelper\SiteDiagnostics::cron();
	ob_start();
	$baza_helper_paused = \BazaHelper\Modules::paused();
	?>
	<?php echo wp_kses( \BazaHelper\Environment::discouraged_notice(), baza_helper_allowed_html() ); ?>
	<div class="baza-helper-dash-summary">
		<div class="baza-helper-dash-tile"><span><?php esc_html_e( 'Tools active', 'baza-helper' ); ?></span><strong><?php echo esc_html( $baza_helper_active . ' / ' . $baza_helper_total ); ?></strong></div>
		<div class="baza-helper-dash-tile<?php echo $baza_helper_env['active'] ? ' is-notice' : ''; ?>"><span><?php esc_html_e( 'This site', 'baza-helper' ); ?></span><strong><?php echo $baza_helper_env['active'] ? esc_html__( 'Dev / staging', 'baza-helper' ) : esc_html__( 'Live', 'baza-helper' ); ?></strong></div>
		<div class="baza-helper-dash-tile<?php echo $baza_helper_cron['overdue'] ? ' is-alert' : ''; ?>"><span><?php esc_html_e( 'Overdue tasks', 'baza-helper' ); ?></span><strong><?php echo esc_html( baza_helper_number( $baza_helper_cron['overdue'] ) ); ?></strong></div>
	</div>


	<div class="baza-helper-dash-grid">
		<?php
		foreach ( $baza_helper_tools as $baza_helper_key => $baza_helper_tool ) :
			$baza_helper_on   = $baza_helper_tool['enabled'] && $baza_helper_tool['available'];
			$baza_helper_link = 'media-replace' === $baza_helper_key ? admin_url( 'upload.php' ) : ( 'entries' === $baza_helper_key ? admin_url( 'admin.php?page=baza-helper-entries' ) : add_query_arg( 'section', $baza_helper_key, admin_url( 'admin.php?page=baza-helper' ) ) );
			$baza_helper_pro_tool = false;
			$baza_helper_label    = __( 'Open', 'baza-helper' );
			$baza_helper_pro_tool = ! empty( $baza_helper_tool['pro'] );
			if ( $baza_helper_pro_tool ) {
				$baza_helper_label = __( 'Get Pro', 'baza-helper' );
				$baza_helper_link  = BAZA_HELPER_PRICING_URL;
			}
			?>
			<article class="baza-helper-mod<?php echo $baza_helper_on || $baza_helper_pro_tool ? '' : ' is-off'; ?>" data-module="<?php echo esc_attr( $baza_helper_key ); ?>">
				<div class="baza-helper-mod-head">
					<span class="baza-helper-mod-icon"><?php echo wp_kses( baza_helper_tab_icon( $baza_helper_key ), baza_helper_allowed_html() ); ?></span>
					<div class="baza-helper-mod-title">
						<h3><?php echo esc_html( $baza_helper_tool['title'] ); ?></h3>
					</div>
					<?php if ( ! empty( $baza_helper_tool['ai'] ) ) : ?>
						<span class="baza-helper-badge is-ai"><?php esc_html_e( 'AI', 'baza-helper' ); ?></span>
					<?php endif; ?>
					<?php if ( $baza_helper_pro_tool ) : ?>
						<span class="baza-helper-badge is-pro"><?php esc_html_e( 'Pro', 'baza-helper' ); ?></span>
					<?php elseif ( $baza_helper_tool['toggle'] ) : ?>
						<input type="checkbox" class="baza-helper-toggle baza-helper-mod-toggle" data-module-toggle="<?php echo esc_attr( $baza_helper_key ); ?>"<?php disabled( $baza_helper_paused ); ?> aria-label="<?php /* translators: %s: tool name. */ echo esc_attr( sprintf( __( 'Turn %s on or off', 'baza-helper' ), $baza_helper_tool['title'] ) ); ?>"<?php checked( $baza_helper_tool['enabled'] ); ?><?php disabled( ! $baza_helper_tool['available'] ); ?>>
					<?php else : ?>
						<span class="baza-helper-mod-always"><?php esc_html_e( 'Always on', 'baza-helper' ); ?></span>
					<?php endif; ?>
				</div>
				<p class="baza-helper-mod-text"><?php echo esc_html( $baza_helper_tool['text'] ); ?></p>
				<?php if ( $baza_helper_tool['status'] ) : ?>
					<ul class="baza-helper-mod-meta">
						<?php foreach ( $baza_helper_tool['status'] as $baza_helper_line ) : ?>
							<?php
							// "Name: On" is a switch that is on (yellow badge); "Name: Off" is one that is off.
							$baza_helper_line_state = '';
							if ( substr( $baza_helper_line, -strlen( ': ' . __( 'On', 'baza-helper' ) ) ) === ': ' . __( 'On', 'baza-helper' ) ) {
								$baza_helper_line_state = 'on';
							} elseif ( substr( $baza_helper_line, -strlen( ': ' . __( 'Off', 'baza-helper' ) ) ) === ': ' . __( 'Off', 'baza-helper' ) ) {
								$baza_helper_line_state = 'off';
							}
							?>
							<li<?php echo '' !== $baza_helper_line_state ? ' data-state="' . esc_attr( $baza_helper_line_state ) . '"' : ''; ?>><?php echo esc_html( $baza_helper_line ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php elseif ( ! $baza_helper_tool['available'] ) : ?>
					<ul class="baza-helper-mod-meta"><li><?php esc_html_e( 'Needs Baza Theme', 'baza-helper' ); ?></li></ul>
				<?php elseif ( ! empty( $baza_helper_tool['pro'] ) ) : ?>
					<ul class="baza-helper-mod-meta"><li><?php esc_html_e( 'Part of Pro', 'baza-helper' ); ?></li></ul>
				<?php elseif ( ! $baza_helper_tool['enabled'] ) : ?>
					<ul class="baza-helper-mod-meta"><li><?php esc_html_e( 'Turned off', 'baza-helper' ); ?></li></ul>
				<?php endif; ?>
				<?php if ( $baza_helper_on || ! empty( $baza_helper_tool['pro'] ) ) : ?>
					<a class="baza-helper-mod-link" href="<?php echo esc_url( $baza_helper_link ); ?>"<?php echo $baza_helper_pro_tool ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $baza_helper_label ); ?></a>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
		<?php
		foreach ( \BazaHelper\Modules::pro_options() as $baza_helper_key => $baza_helper_option ) :
			$baza_helper_link  = BAZA_HELPER_PRICING_URL;
			$baza_helper_label = __( 'Get Pro', 'baza-helper' );
			?>
			<article class="baza-helper-mod" data-module="<?php echo esc_attr( $baza_helper_key ); ?>">
				<div class="baza-helper-mod-head">
					<span class="baza-helper-mod-icon"><?php echo wp_kses( baza_helper_tab_icon( $baza_helper_option['icon'] ), baza_helper_allowed_html() ); ?></span>
					<div class="baza-helper-mod-title">
						<h3><?php echo esc_html( $baza_helper_option['title'] ); ?></h3>
					</div>
					<span class="baza-helper-badge is-pro"><?php esc_html_e( 'Pro', 'baza-helper' ); ?></span>
				</div>
				<p class="baza-helper-mod-text"><?php echo esc_html( $baza_helper_option['text'] ); ?></p>
				<ul class="baza-helper-mod-meta"><li><?php esc_html_e( 'Part of Pro', 'baza-helper' ); ?></li></ul>
				<a class="baza-helper-mod-link" href="<?php echo esc_url( $baza_helper_link ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $baza_helper_label ); ?></a>
			</article>
		<?php endforeach; ?>
	</div>


	<div class="baza-helper-dash-pause<?php echo $baza_helper_paused ? ' is-paused' : ''; ?>">
		<div>
			<h3><?php echo $baza_helper_paused ? esc_html__( 'Baza Helper is paused', 'baza-helper' ) : esc_html__( 'Pause everything', 'baza-helper' ); ?></h3>
			<p>
				<?php
				echo $baza_helper_paused
					? esc_html__( 'Every tool is off, so Baza Helper cannot clash with another plugin or the theme. Each tool keeps its own switch: turn this off and everything comes back as it was.', 'baza-helper' )
					: esc_html__( 'Turns every tool off at once, to find out whether Baza Helper is behind a problem. Nothing is deleted, and turning it back on restores each tool as it was.', 'baza-helper' );
				?>
			</p>
			<?php if ( defined( 'BAZA_HELPER_PAUSED' ) && BAZA_HELPER_PAUSED ) : ?>
				<p class="description"><?php esc_html_e( 'Paused by BAZA_HELPER_PAUSED in wp-config.php: remove that line to resume.', 'baza-helper' ); ?></p>
			<?php endif; ?>
		</div>
		<input type="checkbox" class="baza-helper-toggle" data-pause-toggle aria-label="<?php esc_attr_e( 'Pause everything', 'baza-helper' ); ?>"<?php checked( $baza_helper_paused ); ?><?php disabled( defined( 'BAZA_HELPER_PAUSED' ) && BAZA_HELPER_PAUSED ); ?>>
	</div>
	<?php
	return (string) ob_get_clean();
}
