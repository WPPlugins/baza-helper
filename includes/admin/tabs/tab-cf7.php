<?php
/**
 * Contact Form 7 tab: translated forms, scripts only where a form is, spam without a service, mail tags, failed mails and a check of every form.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\Cf7;
use BazaHelper\Translate\Content;

$baza_helper_cf7 = Cf7::settings();
if ( ! Cf7::available() ) {
	?>
	<div class="baza-helper-landing-admin">
		<div class="baza-helper-ui-card">
			<h3><?php esc_html_e( 'Contact Form 7', 'baza-helper' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Install and activate Contact Form 7 to use this tool.', 'baza-helper' ); ?></p>
		</div>
	</div>
	<?php
	return;
}
$baza_helper_cf7_languages = Content::languages();
$baza_helper_cf7_default   = Content::default_language();
$baza_helper_cf7_targets   = array_diff_key( $baza_helper_cf7_languages, array( $baza_helper_cf7_default => true ) );
$baza_helper_cf7_tokens    = Cf7::scan();
$baza_helper_cf7_strings   = Cf7::strings();
$baza_helper_cf7_forms     = Cf7::forms();
$baza_helper_cf7_pages     = Cf7::pages();
$baza_helper_cf7_failures  = Cf7::failures();
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-cf7" data-site-tools-section="cf7" data-site-tools-action="baza_helper_cf7_save">
	<?php
	$baza_helper_cf7_panes = array(
		'forms' => __( 'Translated forms', 'baza-helper' ),
		'speed' => __( 'Speed and spam', 'baza-helper' ),
		'mail'  => __( 'Mail', 'baza-helper' ),
		'check' => __( 'Check of the forms', 'baza-helper' ),
	);
	?>
	<div data-panes="cf7">
	<div class="baza-helper-cr-bar"><div class="baza-helper-cr-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Contact Form 7 sections', 'baza-helper' ); ?>">
		<?php foreach ( $baza_helper_cf7_panes as $baza_helper_cf7_key => $baza_helper_cf7_label ) : ?>
			<button type="button" role="tab" class="<?php echo 'forms' === $baza_helper_cf7_key ? 'is-active' : ''; ?>" aria-selected="<?php echo 'forms' === $baza_helper_cf7_key ? 'true' : 'false'; ?>" data-pane-tab="<?php echo esc_attr( $baza_helper_cf7_key ); ?>"><?php echo esc_html( $baza_helper_cf7_label ); ?></button>
		<?php endforeach; ?>
	</div></div>
	<section class="baza-helper-pane" data-pane="forms">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Translated forms', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'The texts of your forms are found by themselves: labels, placeholders, buttons, the choices of a list, the consent text with its link, the messages and the mail to the visitor. Write each translation below; every visitor sees the form in the language of the page, and a text without a translation shows as written. You can still put a text between braces, for example [submit "{Send}"], to translate a text this search does not see (for example in the mail to the site).', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php baza_helper_site_tool_field( 'baza_helper_cf7', 'translate', __( 'Translate the forms', 'baza-helper' ), $baza_helper_cf7['translate'], 'checkbox', array(), __( 'The form in the editor is never changed: the replacement happens when the form is shown and sent.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_cf7', 'auto', __( 'Find the texts without braces', 'baza-helper' ), $baza_helper_cf7['auto'], 'checkbox', array(), __( 'Off: only a text between braces {like this} is translated. A text is matched as written, so after you change it in the form, its translation has to be written again.', 'baza-helper' ) ); ?>
		</div>
		<?php if ( ! $baza_helper_cf7_tokens ) : ?>
			<p class="baza-helper-cf7-empty"><?php esc_html_e( 'No texts to translate in your forms yet.', 'baza-helper' ); ?></p>
		<?php else : ?>
			<div class="baza-helper-cf7-bar">
				<?php if ( $baza_helper_cf7_targets ) : ?>
					<button type="button" class="bbc-button" data-cf7-translate><?php esc_html_e( 'Translate the empty cells', 'baza-helper' ); ?></button>
				<?php endif; ?>
				<?php if ( function_exists( 'PLL' ) && class_exists( 'PLL_MO' ) ) : ?>
					<button type="button" class="bbc-button" data-cf7-import><?php esc_html_e( 'Import from Polylang strings', 'baza-helper' ); ?></button>
				<?php endif; ?>
				<span class="description"><?php esc_html_e( 'Cells filled this way are only proposed: check them, then press Save.', 'baza-helper' ); ?></span>
			</div>
			<div class="baza-helper-cf7-matrix">
				<?php foreach ( $baza_helper_cf7_tokens as $baza_helper_cf7_token => $baza_helper_cf7_use ) : ?>
					<?php $baza_helper_cf7_hash = md5( (string) $baza_helper_cf7_token ); ?>
					<div class="baza-helper-cf7-row">
						<div class="baza-helper-cf7-source">
							<strong><?php echo esc_html( wp_strip_all_tags( (string) $baza_helper_cf7_token ) ); ?></strong>
							<small><?php echo esc_html( implode( ', ', array_values( (array) $baza_helper_cf7_use['forms'] ) ) ); ?></small>
							<input type="hidden" name="baza_helper_cf7[src][<?php echo esc_attr( $baza_helper_cf7_hash ); ?>]" value="<?php echo esc_attr( (string) $baza_helper_cf7_token ); ?>">
						</div>
						<div class="baza-helper-cf7-cells">
						<?php foreach ( $baza_helper_cf7_targets as $baza_helper_cf7_code => $baza_helper_cf7_name ) : ?>
							<?php
							$baza_helper_cf7_value = (string) ( $baza_helper_cf7_strings[ $baza_helper_cf7_token ][ $baza_helper_cf7_code ] ?? '' );
							$baza_helper_cf7_long  = strlen( (string) $baza_helper_cf7_token ) > 70 || false !== strpos( (string) $baza_helper_cf7_token, '<' );
							$baza_helper_cf7_attr  = 'name="baza_helper_cf7[str][' . esc_attr( $baza_helper_cf7_hash ) . '][' . esc_attr( (string) $baza_helper_cf7_code ) . ']" data-cf7-lang="' . esc_attr( (string) $baza_helper_cf7_code ) . '" data-cf7-source="' . esc_attr( (string) $baza_helper_cf7_token ) . '" aria-label="' . esc_attr( (string) $baza_helper_cf7_name ) . '"';
							?>
							<label class="baza-helper-cf7-cell">
								<span><?php echo esc_html( (string) $baza_helper_cf7_name ); ?></span>
								<?php if ( $baza_helper_cf7_long ) : ?>
									<textarea rows="3" <?php echo wp_kses( $baza_helper_cf7_attr, baza_helper_allowed_html() ); ?>><?php echo esc_textarea( $baza_helper_cf7_value ); ?></textarea>
								<?php else : ?>
									<input type="text" <?php echo wp_kses( $baza_helper_cf7_attr, baza_helper_allowed_html() ); ?> value="<?php echo esc_attr( $baza_helper_cf7_value ); ?>">
								<?php endif; ?>
							</label>
						<?php endforeach; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( class_exists( '\BazaHelper\ContentReview\Fields' ) ) : ?>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Translate with a chat assistant', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'An assistant can fill the empty cells for you through Content Review: it hands in one proposal, you check and apply it. Steps: 1. In Content Review, section Site settings, switch on the Contact Form 7 card. 2. Copy the prompt of the Content Review tab to your assistant. 3. Then send it the task below.', 'baza-helper' ); ?></p>
		<div class="baza-helper-codebox"><textarea id="baza-helper-cf7-task" rows="6" readonly spellcheck="false"><?php echo esc_textarea( __( 'Translate the Contact Form 7 texts through Content Review. Read GET /settings, take the key "cf7", and for every language of the site except the default one find the texts without a translation. Translate each one, keep the mail tags and shortcodes ([your-name], [_site_title]) exactly, and send the proposals as {"type":"setting","after":{"cf7:<language>:<id>":"translation"}}, about 50 texts per proposal. Do not translate the mail to the site owner. Tell me when the proposals are ready to review.', 'baza-helper' ) ); ?></textarea>
		<button type="button" class="baza-helper-codebox-copy" data-baza-copy-from="#baza-helper-cf7-task" title="<?php esc_attr_e( 'Copy the task', 'baza-helper' ); ?>" aria-label="<?php esc_attr_e( 'Copy the task', 'baza-helper' ); ?>"><?php echo wp_kses( baza_helper_ui_icon( 'copy' ), baza_helper_allowed_html() ); ?></button></div>
		<p><a class="bbc-button" href="<?php echo esc_url( admin_url( 'admin.php?page=baza-helper&section=content-review' ) ); ?>"><?php esc_html_e( 'Open Content Review', 'baza-helper' ); ?></a></p>
	</div>
	<?php endif; ?>

	</section>
	<section class="baza-helper-pane" data-pane="speed" hidden>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Speed and tidiness', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_cf7', 'scripts', __( 'Load the scripts only on pages that show a form', 'baza-helper' ), $baza_helper_cf7['scripts'], 'checkbox', array(), __( 'Contact Form 7, reCAPTCHA and Turnstile scripts are left out of every page that prints no form (a form in a pop-up counts, it is printed with the page).', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_cf7', 'no_css', __( 'Do not load the stylesheet of Contact Form 7', 'baza-helper' ), $baza_helper_cf7['no_css'], 'checkbox', array(), __( 'Use it when your theme styles the forms itself.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_cf7', 'no_autop', __( 'No automatic paragraphs and line breaks in forms', 'baza-helper' ), $baza_helper_cf7['no_autop'], 'checkbox', array(), __( 'The form is printed exactly as written. Check how your forms look after turning it on.', 'baza-helper' ) );
			?>
		</div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Spam', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_cf7', 'spam', __( 'Block spam without a service', 'baza-helper' ), $baza_helper_cf7['spam'], 'checkbox', array(), __( 'A hidden field that people never see and a minimum time between showing and sending the form. Robots fill the field or send at once. Pages kept in a cache keep their old copy of a form until the cache is cleared; such a form is not checked.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_cf7', 'spam_wait', __( 'Shortest time to fill the form, in seconds', 'baza-helper' ), $baza_helper_cf7['spam_wait'], 'number' );
			?>
		</div>
	</div>

	</section>
	<section class="baza-helper-pane" data-pane="mail" hidden>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Mail', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_cf7', 'tags', __( 'Mail tags [_language] and [_language_name]', 'baza-helper' ), $baza_helper_cf7['tags'], 'checkbox', array(), __( 'Put them in the subject or the body of a mail to see in which language the form was sent.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_cf7', 'mail_log', __( 'Remember the mails that could not be sent', 'baza-helper' ), $baza_helper_cf7['mail_log'], 'checkbox', array(), __( 'The last 30 failures with the reason, shown below. What visitors sent is still kept in the form entries.', 'baza-helper' ) );
			?>
		</div>
		<?php if ( $baza_helper_cf7_failures ) : ?>
			<div class="baza-helper-cf7-failures" data-cf7-failures>
				<?php foreach ( $baza_helper_cf7_failures as $baza_helper_cf7_failure ) : ?>
					<div class="baza-helper-cf7-failure">
						<strong><?php echo esc_html( (string) $baza_helper_cf7_failure['form'] ); ?></strong>
						<span><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $baza_helper_cf7_failure['time'] ) ); ?></span>
						<small><?php echo esc_html( (string) $baza_helper_cf7_failure['error'] ); ?></small>
					</div>
				<?php endforeach; ?>
				<button type="button" class="bbc-button" data-cf7-clear><?php esc_html_e( 'Clear the list', 'baza-helper' ); ?></button>
			</div>
		<?php endif; ?>
	</div>

	</section>
	<section class="baza-helper-pane" data-pane="check" hidden>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Check of the forms', 'baza-helper' ); ?></h3>
		<?php if ( ! $baza_helper_cf7_forms ) : ?>
			<p class="baza-helper-cf7-empty"><?php esc_html_e( 'No forms yet.', 'baza-helper' ); ?></p>
		<?php endif; ?>
		<?php foreach ( $baza_helper_cf7_forms as $baza_helper_cf7_form ) : ?>
			<?php
			$baza_helper_cf7_health = Cf7::health( $baza_helper_cf7_form );
			$baza_helper_cf7_where  = (array) ( $baza_helper_cf7_pages[ $baza_helper_cf7_form['id'] ] ?? array() );
			?>
			<div class="baza-helper-cf7-form">
				<div class="baza-helper-cf7-form-head">
					<strong><?php echo esc_html( (string) $baza_helper_cf7_form['title'] ); ?></strong>
					<code>[contact-form-7 id="<?php echo (int) $baza_helper_cf7_form['id']; ?>"]</code>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpcf7&post=' . (int) $baza_helper_cf7_form['id'] . '&action=edit' ) ); ?>"><?php esc_html_e( 'Edit', 'baza-helper' ); ?></a>
				</div>
				<ul class="baza-helper-cf7-health">
					<?php if ( ! $baza_helper_cf7_health ) : ?>
						<li class="is-ok"><?php esc_html_e( 'Nothing to improve.', 'baza-helper' ); ?></li>
					<?php endif; ?>
					<?php foreach ( $baza_helper_cf7_health as $baza_helper_cf7_line ) : ?>
						<li class="is-<?php echo esc_attr( $baza_helper_cf7_line[0] ); ?>"><?php echo esc_html( $baza_helper_cf7_line[1] ); ?></li>
					<?php endforeach; ?>
				</ul>
				<p class="description">
					<?php
					if ( $baza_helper_cf7_where ) {
						esc_html_e( 'Shown on:', 'baza-helper' );
						echo ' ';
						$baza_helper_cf7_links = array();
						foreach ( array_slice( $baza_helper_cf7_where, 0, 6, true ) as $baza_helper_cf7_post => $baza_helper_cf7_title ) {
							$baza_helper_cf7_links[] = '<a href="' . esc_url( (string) get_edit_post_link( (int) $baza_helper_cf7_post, 'raw' ) ) . '">' . esc_html( '' !== $baza_helper_cf7_title ? $baza_helper_cf7_title : '#' . $baza_helper_cf7_post ) . '</a>';
						}
						echo wp_kses( implode( ', ', $baza_helper_cf7_links ), array( 'a' => array( 'href' => true ) ) );
					} else {
						esc_html_e( 'Not found in the text of any page (it may be shown by the theme).', 'baza-helper' );
					}
					?>
				</p>
			</div>
		<?php endforeach; ?>
	</div>
	</section>
	</div>
</div>
