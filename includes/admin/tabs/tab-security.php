<?php
/**
 * Security tab: login protection, hardening, headers and post-incident actions.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\Security;

$baza_helper_sec    = Security::settings();
$baza_helper_checks = Security::checks();
$baza_helper_locks  = Security::locks();
$baza_helper_warn   = count( array_filter( $baza_helper_checks, static fn( $c ) => 'warn' === $c['level'] ) );
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-security" data-site-tools-section="security" data-site-tools-action="baza_helper_security_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Checks', 'baza-helper' ); ?></h3>
		<p class="description">
			<?php
			echo $baza_helper_warn
				? esc_html( sprintf( /* translators: %d: number of things to look at. */ _n( '%d thing to look at.', '%d things to look at.', $baza_helper_warn, 'baza-helper' ), $baza_helper_warn ) )
				: esc_html__( 'Nothing to worry about.', 'baza-helper' );
			?>
		</p>
		<ul class="baza-helper-sec-checks">
			<?php foreach ( $baza_helper_checks as $baza_helper_check ) : ?>
				<li data-level="<?php echo esc_attr( $baza_helper_check['level'] ); ?>"><?php echo esc_html( $baza_helper_check['text'] ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Login protection', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_security', 'login_limit', __( 'Lock an address after too many failed logins', 'baza-helper' ), $baza_helper_sec['login_limit'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'login_max', __( 'Failed attempts allowed', 'baza-helper' ), $baza_helper_sec['login_max'], 'number' );
			baza_helper_site_tool_field( 'baza_helper_security', 'login_lock_min', __( 'Lock for (minutes)', 'baza-helper' ), $baza_helper_sec['login_lock_min'], 'number' );
			baza_helper_site_tool_field( 'baza_helper_security', 'login_generic', __( 'Say only "username or password is incorrect"', 'baza-helper' ), $baza_helper_sec['login_generic'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'common_names', __( 'Refuse new accounts named admin, root, test and the like', 'baza-helper' ), $baza_helper_sec['common_names'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'trust_proxy', __( 'The site is behind a proxy or CDN (read the visitor address from its header)', 'baza-helper' ), $baza_helper_sec['trust_proxy'], 'checkbox' );
			?>
		</div>
		<p class="description"><?php esc_html_e( 'Only turn the last option on if the site really is behind a proxy such as Cloudflare; otherwise visitors could pretend to be someone else.', 'baza-helper' ); ?></p>
		<h4><?php esc_html_e( 'Locked addresses', 'baza-helper' ); ?></h4>
		<?php if ( $baza_helper_locks ) : ?>
			<ul class="baza-helper-sec-locks" id="baza-helper-sec-locks">
				<?php foreach ( $baza_helper_locks as $baza_helper_lock ) : ?>
					<li><code><?php echo esc_html( $baza_helper_lock['ip'] ); ?></code><span><?php echo esc_html( $baza_helper_lock['user'] ); ?></span><time><?php echo esc_html( sprintf( /* translators: %s: time left. */ __( 'for another %s', 'baza-helper' ), human_time_diff( time(), (int) $baza_helper_lock['until'] ) ) ); ?></time></li>
				<?php endforeach; ?>
			</ul>
			<button type="button" class="bbc-button" id="baza-helper-sec-unlock"><?php esc_html_e( 'Unlock all', 'baza-helper' ); ?></button>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'No address is locked right now.', 'baza-helper' ); ?></p>
		<?php endif; ?>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Two-step login', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php baza_helper_site_tool_field( 'baza_helper_security', 'twofa', __( 'Ask for a verification code at login (accounts that have set it up)', 'baza-helper' ), $baza_helper_sec['twofa'], 'checkbox' ); ?>
		</div>
		<p class="description"><?php esc_html_e( 'Works with any authenticator app (Google Authenticator, Microsoft Authenticator, 1Password, Authy). Turn the switch on and save, then set it up for your own account below. Each person sets up their own account; accounts that have not are not asked.', 'baza-helper' ); ?></p>
		<div class="baza-helper-twofa" id="baza-helper-twofa" data-enabled="<?php echo \BazaHelper\TwoFactor::enabled( get_current_user_id() ) ? '1' : '0'; ?>">
			<p class="baza-helper-twofa-state"><strong><?php echo \BazaHelper\TwoFactor::enabled( get_current_user_id() ) ? esc_html__( 'On for your account.', 'baza-helper' ) : esc_html__( 'Off for your account.', 'baza-helper' ); ?></strong></p>
			<button type="button" class="bbc-button" id="baza-helper-twofa-start"<?php echo \BazaHelper\TwoFactor::enabled( get_current_user_id() ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Set up for my account', 'baza-helper' ); ?></button>
			<div class="baza-helper-twofa-setup" id="baza-helper-twofa-setup" hidden>
				<p><?php esc_html_e( 'Add the account to your app: open the link on your phone, or type the key in by hand (time based).', 'baza-helper' ); ?></p>
				<p><a href="#" id="baza-helper-twofa-uri" class="bbc-button"><?php esc_html_e( 'Open in authenticator app', 'baza-helper' ); ?></a> <code id="baza-helper-twofa-secret"></code></p>
				<div class="baza-helper-bk-row">
					<input type="text" id="baza-helper-twofa-code" inputmode="numeric" autocomplete="one-time-code" maxlength="8" placeholder="<?php esc_attr_e( '6-digit code', 'baza-helper' ); ?>">
					<button type="button" class="bbc-button bbc-button-primary" id="baza-helper-twofa-confirm"><?php esc_html_e( 'Confirm and turn on', 'baza-helper' ); ?></button>
				</div>
			</div>
			<div class="baza-helper-twofa-backup" id="baza-helper-twofa-backup" hidden>
				<p><strong><?php esc_html_e( 'Backup codes - save them now, they are shown once. Each works one time if you lose your phone.', 'baza-helper' ); ?></strong></p>
				<ul id="baza-helper-twofa-codes"></ul>
			</div>
			<div class="baza-helper-bk-row" id="baza-helper-twofa-off"<?php echo \BazaHelper\TwoFactor::enabled( get_current_user_id() ) ? '' : ' hidden'; ?>>
				<input type="text" id="baza-helper-twofa-off-code" inputmode="numeric" autocomplete="one-time-code" maxlength="12" placeholder="<?php esc_attr_e( 'Code or backup code', 'baza-helper' ); ?>">
				<button type="button" class="bbc-button" id="baza-helper-twofa-disable"><?php esc_html_e( 'Turn off for my account', 'baza-helper' ); ?></button>
			</div>
		</div>
		<p class="description"><?php esc_html_e( 'Lost your phone and your backup codes? Add define( \'BAZA_HELPER_TWOFA_OFF\', true ); to wp-config.php to stop asking for codes, log in, and remove it afterwards.', 'baza-helper' ); ?></p>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Login address', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php baza_helper_site_tool_field( 'baza_helper_security', 'login_slug', __( 'A private word for the login address (empty = the normal one)', 'baza-helper' ), $baza_helper_sec['login_slug'], 'text', array(), sprintf( /* translators: %s: current login address. */ __( 'Now: <code>%s</code>. With a word set, wp-login.php and wp-admin show a 404 to people who are not logged in. Save the new address before you leave this page.', 'baza-helper' ), esc_html( \BazaHelper\LoginUrl::address() ) ) ); ?>
		</div>
		<p class="description"><?php esc_html_e( 'Locked out? Add define( \'BAZA_HELPER_LOGIN_URL_OFF\', true ); to wp-config.php and the normal address works again.', 'baza-helper' ); ?></p>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Hardening', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_security', 'hide_version', __( 'Hide the WordPress version', 'baza-helper' ), $baza_helper_sec['hide_version'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'disable_xmlrpc', __( 'Turn off XML-RPC', 'baza-helper' ), $baza_helper_sec['disable_xmlrpc'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'disable_editor', __( 'Turn off the theme and plugin file editor', 'baza-helper' ), $baza_helper_sec['disable_editor'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'block_enum', __( 'Stop user name scans (?author=, the REST users list, the users sitemap)', 'baza-helper' ), $baza_helper_sec['block_enum'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'hide_readme', __( 'Remove readme.html and license.txt from the site root (they show the WordPress version; removed again after each core update)', 'baza-helper' ), $baza_helper_sec['hide_readme'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'disable_feeds', __( 'Turn off RSS and Atom feeds (visitors go to the home page)', 'baza-helper' ), $baza_helper_sec['disable_feeds'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'uploads_harden', __( 'Do not run scripts from the uploads folder and hide its file list', 'baza-helper' ), $baza_helper_sec['uploads_harden'], 'checkbox' );
			?>
		</div>
		<p class="description"><?php esc_html_e( 'The uploads rule is written to a marked block in uploads/.htaccess and works on Apache and LiteSpeed. On Nginx add the equivalent rule to the server configuration.', 'baza-helper' ); ?></p>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Comments', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_security', 'disable_comments', __( 'Turn off comments and pingbacks on the whole site', 'baza-helper' ), $baza_helper_sec['disable_comments'], 'checkbox' );
			?>
		</div>
		<p class="description"><?php esc_html_e( 'Removes the comment form and list from every page and post type, the Comments menu and Discussion settings from the admin, the comments in the admin bar, the recent-comments widget and the comment feeds. Comments already saved are kept and come back if you turn this off. Product reviews are comments too, so they stop as well.', 'baza-helper' ); ?></p>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Security headers', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_security', 'head_nosniff', __( 'X-Content-Type-Options: nosniff', 'baza-helper' ), $baza_helper_sec['head_nosniff'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'head_referrer', __( 'Referrer-Policy: strict-origin-when-cross-origin', 'baza-helper' ), $baza_helper_sec['head_referrer'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'head_frame', __( 'X-Frame-Options: SAMEORIGIN (other sites cannot put yours in a frame)', 'baza-helper' ), $baza_helper_sec['head_frame'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'head_permissions', __( 'Permissions-Policy: no camera, microphone or payment request', 'baza-helper' ), $baza_helper_sec['head_permissions'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'head_hsts', __( 'Strict-Transport-Security for one year (browsers keep using HTTPS for this site)', 'baza-helper' ), $baza_helper_sec['head_hsts'], 'checkbox', array(), __( 'Turn it on only when the whole site works over HTTPS: for a year a browser will refuse the plain HTTP address. Sent over HTTPS only.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_security', 'head_hsts_sub', __( '... and for every subdomain of this site', 'baza-helper' ), $baza_helper_sec['head_hsts_sub'], 'checkbox', array(), __( 'Every subdomain (mail, shop, a test copy) must have HTTPS too.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_security', 'head_coop', __( 'Cross-Origin-Opener-Policy: same-origin-allow-popups', 'baza-helper' ), $baza_helper_sec['head_coop'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_security', 'head_csp', __( 'Content-Security-Policy: no plugins, no foreign base address, framing by this site only', 'baza-helper' ), $baza_helper_sec['head_csp'], 'checkbox', array(), __( 'The safe part of a policy. It does not limit scripts: that needs a policy written for your theme.', 'baza-helper' ) );
			?>
		</div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'After an incident', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Sign everyone else out at once: their sessions end and they must log in again. Your own session stays.', 'baza-helper' ); ?></p>
		<button type="button" class="bbc-button" id="baza-helper-sec-logout-all"><?php esc_html_e( 'Sign out all other users', 'baza-helper' ); ?></button>
	</div>
</div>
