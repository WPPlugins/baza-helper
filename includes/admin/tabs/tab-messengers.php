<?php
/**
 * Messenger alerts tab: Telegram, WhatsApp and Viber, each with its own switch, and the events they tell about.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\Messengers;
use BazaHelper\Telegram;
use BazaHelper\Viber;
use BazaHelper\WhatsApp;

$baza_helper_tg  = Telegram::settings();
$baza_helper_wa  = WhatsApp::settings();
$baza_helper_vb  = Viber::settings();
$baza_helper_ev  = Messengers::settings();
$baza_helper_ttl = Messengers::channels();
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-smtp baza-helper-messengers" data-site-tools-section="messengers" data-site-tools-action="baza_helper_messengers_save">
	<div class="baza-helper-ui-card">
		<h3><?php echo esc_html( $baza_helper_ttl['telegram'] ); ?></h3>
		<p class="description"><?php esc_html_e( 'Make a bot in Telegram with @BotFather and paste its token here. Then write any message to the bot (or add it to a group or channel) and press "Find my chats": the chat appears and one click adds it.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_telegram', 'enabled', __( 'Send notifications', 'baza-helper' ), $baza_helper_tg['enabled'], 'checkbox' );
			baza_helper_site_tool_field(
				'baza_helper_telegram',
				'token',
				__( 'Bot token', 'baza-helper' ),
				'',
				'password',
				array(),
				Telegram::has_token()
					? __( 'A token is saved (encrypted). Leave the dots to keep it, or type a new one.', 'baza-helper' )
					: __( 'Stored encrypted. To keep it out of the database, define <code>BAZA_HELPER_TELEGRAM_TOKEN</code> in wp-config.php.', 'baza-helper' ),
				Telegram::has_token()
			);
			baza_helper_site_tool_field( 'baza_helper_telegram', 'chats', __( 'Chats', 'baza-helper' ), $baza_helper_tg['chats'], 'textarea', array(), __( 'One chat id (a number, a group id starts with -) or a channel name like <code>@mychannel</code> per line.', 'baza-helper' ) );
			?>
		</div>
		<div class="baza-helper-button-row">
			<button type="button" class="bbc-button" id="baza-helper-tg-find"><?php esc_html_e( 'Find my chats', 'baza-helper' ); ?></button>
			<button type="button" class="bbc-button bbc-button-primary" data-messenger-test="telegram"><?php esc_html_e( 'Send a test message', 'baza-helper' ); ?></button>
		</div>
		<div class="baza-helper-button-row" id="baza-helper-tg-chats" data-empty="<?php esc_attr_e( 'No chats yet: write any message to the bot, then try again.', 'baza-helper' ); ?>" hidden></div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php echo esc_html( $baza_helper_ttl['whatsapp'] ); ?></h3>
		<p class="description"><?php esc_html_e( 'Uses the WhatsApp Cloud API of Meta: create an app with WhatsApp in developers.facebook.com, then copy its access token and the phone number id. WhatsApp lets a business write free text only to a number that wrote to it in the last 24 hours.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_whatsapp', 'enabled', __( 'Send notifications', 'baza-helper' ), $baza_helper_wa['enabled'], 'checkbox' );
			baza_helper_site_tool_field(
				'baza_helper_whatsapp',
				'token',
				__( 'Access token', 'baza-helper' ),
				'',
				'password',
				array(),
				WhatsApp::has_token()
					? __( 'A token is saved (encrypted). Leave the dots to keep it, or type a new one.', 'baza-helper' )
					: __( 'Stored encrypted. To keep it out of the database, define <code>BAZA_HELPER_WHATSAPP_TOKEN</code> in wp-config.php.', 'baza-helper' ),
				WhatsApp::has_token()
			);
			baza_helper_site_tool_field( 'baza_helper_whatsapp', 'phone_id', __( 'Phone number id', 'baza-helper' ), $baza_helper_wa['phone_id'], 'text', array(), __( 'The long number shown under "From" in the API setup of your app (not the phone number itself).', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_whatsapp', 'to', __( 'Send to', 'baza-helper' ), $baza_helper_wa['to'], 'textarea', array(), __( 'One phone number per line, with the country code: +380 50 123 45 67.', 'baza-helper' ) );
			?>
		</div>
		<div class="baza-helper-button-row">
			<button type="button" class="bbc-button bbc-button-primary" data-messenger-test="whatsapp"><?php esc_html_e( 'Send a test message', 'baza-helper' ); ?></button>
		</div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php echo esc_html( $baza_helper_ttl['viber'] ); ?></h3>
		<p class="description"><?php esc_html_e( 'Make a bot at partners.viber.com and paste its authentication token. Viber writes only to people who subscribed to the bot: put their Viber user ids below.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_viber', 'enabled', __( 'Send notifications', 'baza-helper' ), $baza_helper_vb['enabled'], 'checkbox' );
			baza_helper_site_tool_field(
				'baza_helper_viber',
				'token',
				__( 'Bot token', 'baza-helper' ),
				'',
				'password',
				array(),
				Viber::has_token()
					? __( 'A token is saved (encrypted). Leave the dots to keep it, or type a new one.', 'baza-helper' )
					: __( 'Stored encrypted. To keep it out of the database, define <code>BAZA_HELPER_VIBER_TOKEN</code> in wp-config.php.', 'baza-helper' ),
				Viber::has_token()
			);
			baza_helper_site_tool_field( 'baza_helper_viber', 'name', __( 'Sender name', 'baza-helper' ), $baza_helper_vb['name'], 'text', array(), __( 'Up to 28 characters. Empty: the name of the site.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_viber', 'to', __( 'Viber user ids', 'baza-helper' ), $baza_helper_vb['to'], 'textarea', array(), __( 'One Viber user id per line. A subscriber\'s id reaches your bot\'s webhook when the person subscribes or writes to the bot.', 'baza-helper' ) );
			?>
		</div>
		<div class="baza-helper-button-row">
			<button type="button" class="bbc-button bbc-button-primary" data-messenger-test="viber"><?php esc_html_e( 'Send a test message', 'baza-helper' ); ?></button>
		</div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'What to tell about', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			foreach ( Messengers::events() as $baza_helper_ev_key => $baza_helper_ev_label ) {
				baza_helper_site_tool_field( 'baza_helper_messengers', 'ev_' . $baza_helper_ev_key, $baza_helper_ev_label, $baza_helper_ev[ 'ev_' . $baza_helper_ev_key ], 'checkbox' );
			}
			?>
		</div>
		<p class="description"><?php esc_html_e( 'The events go to every channel that is on. Your own code can send a message too: do_action( \'baza_helper_messenger_send\', \'<b>Text</b>\' ).', 'baza-helper' ); ?></p>
	</div>
</div>
