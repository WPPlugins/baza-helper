<?php
/**
 * Content Review Setup: the connector address for ChatGPT's own connectors (MCP, no Custom GPT). Included by tab-content-review.php.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\ContentReview\Assistants;
use BazaHelper\ContentReview\Connector;

$baza_helper_conn_users = array_values( array_filter( Assistants::all(), static fn( $u ) => empty( $u['blocked'] ) ) );
$baza_helper_conn_tools = Connector::offered();
\BazaHelper\Assets::script( 'cr-connector' );
wp_localize_script(
	'baza-helper-cr-connector',
	'bazaHelperCrConnector',
	array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'baza_helper_content_review' ),
		'links'   => Connector::links(),
		'i18n'    => array(
			'revoke'      => __( 'Revoke', 'baza-helper' ),
			'revokeAsk'   => __( 'Revoke this connector? ChatGPT can no longer use it.', 'baza-helper' ),
			'none'        => __( 'No connectors yet.', 'baza-helper' ),
			'copied'      => __( 'The address is copied.', 'baza-helper' ),
			'error'       => __( 'The connector could not be made.', 'baza-helper' ),
			'lastUsed'    => __( 'last used', 'baza-helper' ),
			'neverUsed'   => __( 'never used', 'baza-helper' ),
			'tools'       => __( 'Tools', 'baza-helper' ),
			'user'        => __( 'User', 'baza-helper' ),
		),
	)
);
?>
<div class="baza-helper-cr-demo" id="baza-helper-cr-connector">
	<?php baza_helper_accordion_start( __( 'ChatGPT connector (without a Custom GPT)', 'baza-helper' ) ); ?>
	<p class="description"><?php esc_html_e( 'ChatGPT can connect to a server of tools (MCP) that asks for no sign-in. This makes such a server for this site: a long secret address that belongs to one assistant user and to the tools you choose. Whoever has the address can do what that user may do with these tools, never more. It is shown once, kept only as a hash, and can be revoked at once. It needs a site with https that ChatGPT can reach.', 'baza-helper' ); ?></p>
	<?php if ( ! $baza_helper_conn_users ) : ?>
		<p class="description"><?php esc_html_e( 'Add an assistant user on the Assistants tab first.', 'baza-helper' ); ?></p>
	<?php else : ?>
		<div class="baza-helper-fields" data-conn-form>
			<div class="baza-helper-field"><label for="baza-helper-conn-label"><?php esc_html_e( 'Name', 'baza-helper' ); ?></label><div class="baza-helper-field-input"><input type="text" id="baza-helper-conn-label" maxlength="60" placeholder="ChatGPT"></div></div>
			<div class="baza-helper-field"><label for="baza-helper-conn-user"><?php esc_html_e( 'Assistant user', 'baza-helper' ); ?></label><div class="baza-helper-field-input"><select id="baza-helper-conn-user">
				<?php foreach ( $baza_helper_conn_users as $baza_helper_conn_user ) : ?>
					<option value="<?php echo esc_attr( (string) $baza_helper_conn_user['id'] ); ?>"><?php echo esc_html( (string) $baza_helper_conn_user['login'] ); ?></option>
				<?php endforeach; ?>
			</select></div></div>
			<div class="baza-helper-field"><span><?php esc_html_e( 'Tools', 'baza-helper' ); ?></span><div class="baza-helper-field-input">
				<?php foreach ( $baza_helper_conn_tools as $baza_helper_conn_id => $baza_helper_conn_label ) : ?>
					<div class="baza-helper-choice"><label class="baza-helper-choice__label"><input type="checkbox" data-conn-api value="<?php echo esc_attr( (string) $baza_helper_conn_id ); ?>" checked><span><?php echo esc_html( $baza_helper_conn_label ); ?></span></label></div>
				<?php endforeach; ?>
			</div></div>
		</div>
		<p><button type="button" class="bbc-button bbc-button-primary" data-conn-make><?php esc_html_e( 'Make the connector address', 'baza-helper' ); ?></button></p>
		<div data-conn-result hidden>
			<p><strong><?php esc_html_e( 'Copy the address now: it is not shown again.', 'baza-helper' ); ?></strong></p>
			<div class="baza-helper-codebox"><input type="text" readonly data-conn-url class="large-text code" autocomplete="off" spellcheck="false"> <button type="button" class="bbc-button" data-conn-copy><?php esc_html_e( 'Copy the address', 'baza-helper' ); ?></button></div>
			<ol class="baza-helper-cr-steps">
				<li><strong><?php esc_html_e( 'In ChatGPT open Settings, Connectors, and turn on Developer mode (Advanced).', 'baza-helper' ); ?></strong> <span><?php esc_html_e( 'Which plans have it, and the names of the settings, change: look for a way to add a custom connector (an MCP server).', 'baza-helper' ); ?></span></li>
				<li><strong><?php esc_html_e( 'Create a connector: give it a name, paste the address as the server URL, and choose "No authentication".', 'baza-helper' ); ?></strong> <span><?php esc_html_e( 'The secret is already in the address. Never paste it into a chat.', 'baza-helper' ); ?></span></li>
				<li><strong><?php esc_html_e( 'Start a chat, turn the connector on, and ask: "List my funnels" or "Show the latest 3 posts".', 'baza-helper' ); ?></strong></li>
				<li><strong><?php esc_html_e( 'When you are done, revoke the connector here (or block the user on the Assistants tab).', 'baza-helper' ); ?></strong></li>
			</ol>
		</div>
		<h4><?php esc_html_e( 'Connectors', 'baza-helper' ); ?></h4>
		<ul class="baza-helper-cr-stored-list" data-conn-list></ul>
	<?php endif; ?>
	<?php baza_helper_accordion_end(); ?>
</div>
