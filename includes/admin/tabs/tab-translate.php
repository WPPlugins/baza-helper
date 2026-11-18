<?php
/**
 * Translation tab: connect AI models and translation services, choose how they are used, edit the prompts,
 * and translate pages, posts and categories through a queue.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\Translate\Content;
use BazaHelper\Translate\Engine;
use BazaHelper\Translate\Settings;

$baza_helper_tr        = Settings::get();
$baza_helper_providers = Settings::for_screen();
$baza_helper_langs     = Content::languages();
$baza_helper_post_types = get_post_types( array( 'show_ui' => true ), 'objects' );
unset( $baza_helper_post_types['attachment'], $baza_helper_post_types['wp_block'], $baza_helper_post_types['wp_template'], $baza_helper_post_types['wp_template_part'], $baza_helper_post_types['wp_navigation'], $baza_helper_post_types['wp_global_styles'] );
$baza_helper_taxonomies = get_taxonomies( array( 'show_ui' => true ), 'objects' );
unset( $baza_helper_taxonomies['post_format'], $baza_helper_taxonomies['link_category'] );
$baza_helper_kinds = array(
	'ai' => __( 'AI models', 'baza-helper' ),
	'mt' => __( 'Translation services', 'baza-helper' ),
);
$baza_helper_services = array();
foreach ( $baza_helper_providers as $baza_helper_id => $baza_helper_p ) {
	$baza_helper_services[ $baza_helper_id ] = $baza_helper_p['name'];
}
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-tr" id="baza-helper-translate" data-site-tools-section="translate" data-site-tools-action="baza_helper_translate_save">

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Services', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Connect the AI models and translation services you already have an account with. Keys are saved encrypted on this server and are never shown again; nothing is sent anywhere until you translate or check spelling.', 'baza-helper' ); ?></p>
		<?php foreach ( $baza_helper_kinds as $baza_helper_kind => $baza_helper_kind_label ) : ?>
			<h4 class="baza-helper-tr-kind"><?php echo esc_html( $baza_helper_kind_label ); ?></h4>
			<div class="baza-helper-tr-grid">
				<?php foreach ( $baza_helper_providers as $baza_helper_id => $baza_helper_p ) : ?>
					<?php
					if ( $baza_helper_kind !== $baza_helper_p['kind'] ) {
						continue;
					}
					$baza_helper_n = 'settings[providers][' . $baza_helper_id . ']';
					?>
					<div class="baza-helper-tr-card<?php echo $baza_helper_p['ready'] && $baza_helper_p['enabled'] ? ' is-on' : ''; ?>" data-provider="<?php echo esc_attr( $baza_helper_id ); ?>" data-ready="<?php echo $baza_helper_p['ready'] ? '1' : '0'; ?>">
						<button type="button" class="baza-helper-tr-head" aria-expanded="false">
							<img src="<?php echo esc_url( $baza_helper_p['logo'] ); ?>" alt="" width="28" height="28" loading="lazy">
							<span class="baza-helper-tr-name"><?php echo esc_html( $baza_helper_p['name'] ); ?></span>
							<span class="baza-helper-tr-state"><?php echo $baza_helper_p['ready'] ? ( $baza_helper_p['enabled'] ? esc_html__( 'Connected', 'baza-helper' ) : esc_html__( 'Paused', 'baza-helper' ) ) : esc_html__( 'Not set up', 'baza-helper' ); ?></span>
						</button>
						<div class="baza-helper-tr-body" hidden>
							<?php if ( '' !== $baza_helper_p['note'] ) : ?>
								<p class="description"><?php echo esc_html( $baza_helper_p['note'] ); ?></p>
							<?php endif; ?>
							<?php foreach ( $baza_helper_p['fields'] as $baza_helper_f ) : ?>
								<div class="baza-helper-field">
									<label><?php echo esc_html( $baza_helper_f['label'] ); ?></label>
									<div class="baza-helper-field-input">
										<?php if ( 'secret' === $baza_helper_f['type'] ) : ?>
											<input type="password" autocomplete="new-password"<?php echo wp_kses( baza_helper_secret_attrs(), baza_helper_allowed_html() ); ?> name="<?php echo esc_attr( $baza_helper_n . '[' . $baza_helper_f['key'] . ']' ); ?>" value="<?php echo ! empty( $baza_helper_f['set'] ) ? esc_attr( \BazaHelper\Secrets::MASK ) : ''; ?>"<?php echo ! empty( $baza_helper_f['set'] ) ? ' data-secret-mask="' . esc_attr( \BazaHelper\Secrets::MASK ) . '"' : ''; ?> placeholder="<?php echo esc_attr( ! empty( $baza_helper_f['set'] ) ? $baza_helper_f['hint'] : $baza_helper_f['placeholder'] ); ?>">
											<?php if ( ! empty( $baza_helper_f['set'] ) ) : ?>
												<label class="baza-helper-tr-inline"><input type="checkbox" name="<?php echo esc_attr( $baza_helper_n . '[' . $baza_helper_f['key'] . '_clear]' ); ?>" value="1"> <?php esc_html_e( 'Remove the saved key', 'baza-helper' ); ?></label>
											<?php endif; ?>
										<?php else : ?>
											<input type="text" name="<?php echo esc_attr( $baza_helper_n . '[' . $baza_helper_f['key'] . ']' ); ?>" value="<?php echo esc_attr( $baza_helper_f['value'] ); ?>" placeholder="<?php echo esc_attr( $baza_helper_f['placeholder'] ); ?>">
										<?php endif; ?>
									</div>
								</div>
							<?php endforeach; ?>
							<div class="baza-helper-field">
								<label><?php esc_html_e( 'Use this service', 'baza-helper' ); ?></label>
								<div class="baza-helper-field-input"><input type="checkbox" class="baza-helper-toggle" name="<?php echo esc_attr( $baza_helper_n . '[enabled]' ); ?>" value="1"<?php checked( $baza_helper_p['enabled'] ); ?>><p class="description"><?php esc_html_e( 'Several services can be on at once. They work as a chain: the first one in Priority translates, and if it fails the next one takes over. Turning one on never turns another off.', 'baza-helper' ); ?></p></div>
							</div>
							<div class="baza-helper-field">
								<label><?php esc_html_e( 'Priority (lower goes first)', 'baza-helper' ); ?></label>
								<div class="baza-helper-field-input"><input type="number" min="0" max="99" name="<?php echo esc_attr( $baza_helper_n . '[order]' ); ?>" value="<?php echo esc_attr( (string) $baza_helper_p['order'] ); ?>"></div>
							</div>
							<div class="baza-helper-tr-actions">
								<button type="button" class="bbc-button" data-tr-test><?php esc_html_e( 'Test the connection', 'baza-helper' ); ?></button>
								<?php if ( '' !== $baza_helper_p['docs'] ) : ?>
									<a href="<?php echo esc_url( $baza_helper_p['docs'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( '' !== $baza_helper_p['docs_label'] ? $baza_helper_p['docs_label'] : __( 'Get a key', 'baza-helper' ) ); ?></a>
								<?php endif; ?>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
			<?php if ( 'ai' === $baza_helper_kind && ! isset( $baza_helper_providers['openai'] ) ) : ?>
				<?php echo wp_kses_post( \BazaHelper\Modules::pro_stub( __( 'Your own AI accounts', 'baza-helper' ), __( 'Connect OpenAI, Anthropic Claude, Google Gemini, Mistral, DeepSeek, xAI Grok, Groq, OpenRouter, Ollama or any OpenAI-compatible service with your own key. Available in Baza Helper Pro.', 'baza-helper' ), 'https://bazadevelopers.com/docs/baza-helper/translation-ai-models-translation-engines-and-the-editor-button/' ) ); ?>
			<?php endif; ?>
		<?php endforeach; ?>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Smart choice', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field(
				'settings',
				'strategy',
				__( 'Which service translates', 'baza-helper' ),
				$baza_helper_tr['strategy'],
				'select',
				array(
					'auto'  => __( 'Choose automatically', 'baza-helper' ),
					'fixed' => __( 'Always the one chosen below', 'baza-helper' ),
				)
			);
			baza_helper_site_tool_field(
				'settings',
				'prefer',
				__( 'When choosing automatically, prefer', 'baza-helper' ),
				$baza_helper_tr['prefer'],
				'select',
				array(
					'quality' => __( 'Quality: AI models for page text, engines for short texts', 'baza-helper' ),
					'cost'    => __( 'Lower cost: translation engines first', 'baza-helper' ),
				)
			);
			baza_helper_site_tool_field( 'settings', 'fixed', __( 'The fixed service', 'baza-helper' ), $baza_helper_tr['fixed'], 'select', array( '' => __( '(none)', 'baza-helper' ) ) + $baza_helper_services );
			?>
		</div>
		<p class="description"><?php esc_html_e( 'Automatic: titles and short labels go to a translation engine, long page text goes to an AI model, which keeps the voice and the markup. A language a service cannot write is skipped, and if a service fails the next one takes over. Spell checking always uses an AI model.', 'baza-helper' ); ?></p>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Languages and style', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'settings', 'source', __( 'Language of the originals', 'baza-helper' ), $baza_helper_tr['source'], 'select', array( '' => __( 'Detect: the page’s language, else the site’s', 'baza-helper' ) ) + $baza_helper_langs );
			baza_helper_site_tool_field(
				'settings',
				'tone',
				__( 'Tone', 'baza-helper' ),
				$baza_helper_tr['tone'],
				'select',
				array(
					'neutral'   => __( 'Neutral', 'baza-helper' ),
					'friendly'  => __( 'Friendly', 'baza-helper' ),
					'formal'    => __( 'Formal', 'baza-helper' ),
					'marketing' => __( 'Marketing', 'baza-helper' ),
				)
			);
			?>
			<div class="baza-helper-field">
				<label><?php esc_html_e( 'Languages offered in the editor', 'baza-helper' ); ?></label>
				<div class="baza-helper-field-input baza-helper-tr-langs">
					<?php foreach ( $baza_helper_langs as $baza_helper_code => $baza_helper_name ) : ?>
						<label><input type="checkbox" name="settings[targets][]" value="<?php echo esc_attr( $baza_helper_code ); ?>"<?php checked( in_array( $baza_helper_code, $baza_helper_tr['targets'], true ) ); ?>> <?php echo esc_html( $baza_helper_name ); ?></label>
					<?php endforeach; ?>
				</div>
			</div>
			<?php baza_helper_site_tool_field( 'settings', 'glossary', __( 'Never translate these words', 'baza-helper' ), $baza_helper_tr['glossary'], 'textarea' ); ?>
		</div>
		<p class="description"><?php esc_html_e( 'One word or phrase per line: brand and product names, for example. With no language ticked the editor offers all of them.', 'baza-helper' ); ?></p>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'What is created', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field(
				'settings',
				'status',
				__( 'The translation is saved as', 'baza-helper' ),
				$baza_helper_tr['status'],
				'select',
				array(
					'draft'   => __( 'Draft', 'baza-helper' ),
					'pending' => __( 'Pending review', 'baza-helper' ),
				)
			);
			?>
			<input type="hidden" name="settings[slug]" value="0">
			<?php baza_helper_site_tool_field( 'settings', 'slug', __( 'Make the address from the translated title', 'baza-helper' ), $baza_helper_tr['slug'], 'checkbox' ); ?>
			<?php baza_helper_site_tool_field( 'settings', 'overwrite', __( 'Replace an existing translation', 'baza-helper' ), $baza_helper_tr['overwrite'], 'checkbox' ); ?>
			<?php baza_helper_site_tool_field( 'settings', 'cron', __( 'Work through the queue in the background (WP-Cron)', 'baza-helper' ), $baza_helper_tr['cron'], 'checkbox' ); ?>
		</div>
		<p class="description">
			<?php
			$baza_helper_linker = Content::linker();
			echo esc_html(
				'polylang' === $baza_helper_linker ? __( 'Polylang is active: translations are created in their language and linked to the original.', 'baza-helper' ) : (
					'wpml' === $baza_helper_linker ? __( 'WPML is active: translations are created in their language and linked to the original.', 'baza-helper' ) :
					__( 'No multilingual plugin found: each translation is a separate copy, marked with its language. Polylang or WPML would link them as translations.', 'baza-helper' )
				)
			);
			?>
		</p>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Prompts', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'The instructions the AI receives. The standard text is a good start; change it to match your voice. {source_language}, {target_language} and {tone} are filled in. The answer format is added automatically.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<div class="baza-helper-field">
				<label for="baza-helper-tr-prompt-translate"><?php esc_html_e( 'Translation', 'baza-helper' ); ?></label>
				<div class="baza-helper-field-input">
					<textarea id="baza-helper-tr-prompt-translate" name="settings[prompt_translate]" rows="9"><?php echo esc_textarea( Engine::prompt( 'translate' ) ); ?></textarea>
					<button type="button" class="bbc-button" data-tr-reset="translate"><?php esc_html_e( 'Restore the standard text', 'baza-helper' ); ?></button>
				</div>
			</div>
			<div class="baza-helper-field">
				<label for="baza-helper-tr-prompt-spell"><?php esc_html_e( 'Spelling', 'baza-helper' ); ?></label>
				<div class="baza-helper-field-input">
					<textarea id="baza-helper-tr-prompt-spell" name="settings[prompt_spell]" rows="7"><?php echo esc_textarea( Engine::prompt( 'spell' ) ); ?></textarea>
					<button type="button" class="bbc-button" data-tr-reset="spell"><?php esc_html_e( 'Restore the standard text', 'baza-helper' ); ?></button>
				</div>
			</div>
		</div>
	</div>

	<div class="baza-helper-ui-card" data-tr-run>
		<h3><?php esc_html_e( 'Translate content', 'baza-helper' ); ?></h3>
		<?php if ( ! Settings::configured() ) : ?>
			<p class="description"><?php esc_html_e( 'Connect and save at least one service above to start.', 'baza-helper' ); ?></p>
		<?php endif; ?>
		<div class="baza-helper-fields">
			<div class="baza-helper-field">
				<label for="baza-helper-tr-type"><?php esc_html_e( 'What', 'baza-helper' ); ?></label>
				<div class="baza-helper-field-input">
					<select id="baza-helper-tr-type">
						<optgroup label="<?php esc_attr_e( 'Pages and posts', 'baza-helper' ); ?>">
							<?php foreach ( $baza_helper_post_types as $baza_helper_pt ) : ?>
								<option value="post:<?php echo esc_attr( $baza_helper_pt->name ); ?>"><?php echo esc_html( $baza_helper_pt->labels->name ); ?></option>
							<?php endforeach; ?>
						</optgroup>
						<optgroup label="<?php esc_attr_e( 'Categories and tags', 'baza-helper' ); ?>">
							<?php foreach ( $baza_helper_taxonomies as $baza_helper_tx ) : ?>
								<option value="term:<?php echo esc_attr( $baza_helper_tx->name ); ?>"><?php echo esc_html( $baza_helper_tx->labels->name ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					</select>
					<input type="search" id="baza-helper-tr-search" placeholder="<?php esc_attr_e( 'Search…', 'baza-helper' ); ?>" aria-label="<?php esc_attr_e( 'Search…', 'baza-helper' ); ?>">
				</div>
			</div>
			<div class="baza-helper-field">
				<label><?php esc_html_e( 'Pick', 'baza-helper' ); ?></label>
				<div class="baza-helper-field-input">
					<label class="baza-helper-tr-inline"><input type="checkbox" id="baza-helper-tr-all"> <?php esc_html_e( 'Select all', 'baza-helper' ); ?></label>
					<div class="baza-helper-tr-items" id="baza-helper-tr-items"></div>
				</div>
			</div>
			<div class="baza-helper-field">
				<label><?php esc_html_e( 'Into', 'baza-helper' ); ?></label>
				<div class="baza-helper-field-input baza-helper-tr-langs" id="baza-helper-tr-into">
					<?php foreach ( $baza_helper_langs as $baza_helper_code => $baza_helper_name ) : ?>
						<label><input type="checkbox" value="<?php echo esc_attr( $baza_helper_code ); ?>"> <?php echo esc_html( $baza_helper_name ); ?></label>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<div class="baza-helper-tr-actions">
			<button type="button" class="bbc-button bbc-button-primary" id="baza-helper-tr-add"><?php esc_html_e( 'Add to the queue', 'baza-helper' ); ?></button>
			<button type="button" class="bbc-button" id="baza-helper-tr-go"><?php esc_html_e( 'Translate now', 'baza-helper' ); ?></button>
			<span class="baza-helper-tr-result" id="baza-helper-tr-msg" role="status"></span>
		</div>
	</div>

	<div class="baza-helper-ui-card baza-helper-tr-queue-card">
		<h3><?php esc_html_e( 'Queue', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'The queue is also worked through in the background by WP-Cron, so you can leave this page. “Translate now” does it here, one item at a time.', 'baza-helper' ); ?></p>
		<div class="baza-helper-tr-queue" id="baza-helper-tr-queue"></div>
		<div class="baza-helper-tr-actions">
			<button type="button" class="bbc-button" data-tr-queue="retry"><?php esc_html_e( 'Retry the failed', 'baza-helper' ); ?></button>
			<button type="button" class="bbc-button" data-tr-queue="clear"><?php esc_html_e( 'Remove finished', 'baza-helper' ); ?></button>
		</div>
	</div>
</div>
