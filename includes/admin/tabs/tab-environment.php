<?php
/**
 * Dev / staging tab.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$baza_helper_env      = \BazaHelper\Environment::settings();
$baza_helper_env_now  = \BazaHelper\Environment::status();
$baza_helper_env_log  = \BazaHelper\Environment::entries();
$baza_helper_env_mode = array(
	'auto' => __( 'Automatic: detect the environment', 'baza-helper' ),
	'on'   => __( 'Always on (this is not the live site)', 'baza-helper' ),
	'off'  => __( 'Always off', 'baza-helper' ),
);
?>
<div class="baza-helper-landing-admin baza-helper-site-tools" data-site-tools-section="environment" data-site-tools-action="baza_helper_environment_save">
	<div class="baza-helper-ui-card baza-helper-env-status" data-active="<?php echo $baza_helper_env_now['active'] ? 'true' : 'false'; ?>">
		<h3><?php esc_html_e( 'Status', 'baza-helper' ); ?></h3>
		<p class="baza-helper-env-pill" role="status"><?php echo $baza_helper_env_now['active'] ? esc_html__( 'Dev / staging mode is on', 'baza-helper' ) : esc_html__( 'Dev / staging mode is off', 'baza-helper' ); ?></p>
		<p class="description"><?php echo esc_html( $baza_helper_env_now['reason'] ); ?></p>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Mode', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php baza_helper_site_tool_field( 'baza_helper_environment', 'mode', __( 'When to apply', 'baza-helper' ), $baza_helper_env['mode'], 'select', $baza_helper_env_mode ); ?>
		</div>
		<p class="description"><?php esc_html_e( 'Automatic uses the WordPress environment type (WP_ENVIRONMENT_TYPE) and the address of the site: localhost, .local, .test, staging., dev. and IP addresses count as non-production.', 'baza-helper' ); ?></p>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'What it does', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_environment', 'badge', __( 'Show a “not the live site” badge', 'baza-helper' ), $baza_helper_env['badge'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_environment', 'noindex', __( 'Keep the site out of search engines', 'baza-helper' ), $baza_helper_env['noindex'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_environment', 'block_mail', __( 'Block outgoing email', 'baza-helper' ), $baza_helper_env['block_mail'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_environment', 'block_http', __( 'Block requests to payment services', 'baza-helper' ), $baza_helper_env['block_http'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_environment', 'hosts', __( 'Blocked hosts', 'baza-helper' ), $baza_helper_env['hosts'], 'textarea' );
			?>
		</div>
		<p class="description"><?php esc_html_e( 'One host per line; subdomains are included. Email is reported as sent to the site but never leaves it. Blocked requests return an error to the plugin that made them.', 'baza-helper' ); ?></p>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Blocked so far', 'baza-helper' ); ?></h3>
		<?php if ( $baza_helper_env_log ) : ?>
			<ul class="baza-helper-env-log" id="baza-helper-env-log">
				<?php foreach ( array_slice( $baza_helper_env_log, 0, 20 ) as $baza_helper_row ) : ?>
					<li><span class="baza-helper-env-log-type"><?php echo 'mail' === $baza_helper_row['type'] ? esc_html__( 'Email', 'baza-helper' ) : esc_html__( 'Request', 'baza-helper' ); ?></span><span class="baza-helper-env-log-text"><?php echo esc_html( $baza_helper_row['summary'] ); ?></span><?php echo wp_kses( \BazaHelper\Time::html( (int) $baza_helper_row['t'] ), baza_helper_allowed_html() ); ?></li>
				<?php endforeach; ?>
			</ul>
			<button type="button" class="bbc-button" id="baza-helper-env-clear"><?php esc_html_e( 'Clear log', 'baza-helper' ); ?></button>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Nothing has been blocked yet.', 'baza-helper' ); ?></p>
		<?php endif; ?>
	</div>
</div>
