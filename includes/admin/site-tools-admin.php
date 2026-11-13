<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
add_action(
	'admin_enqueue_scripts',
	static function (): void {
		if ( sanitize_key( $_GET['page'] ?? '' ) !== 'baza-helper' ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked by the caller, or read-only navigation state.
			return; }
		\BazaHelper\Assets::script( 'site-tools' );
		\BazaHelper\Assets::script( 'dashboard' );
		if ( class_exists( '\BazaHelper\Storage' ) ) {
			\BazaHelper\Assets::script( 'storage' );
			wp_localize_script(
				'baza-helper-storage',
				'bazaHelperStorage',
				array(
					/* translators: %s: number of records deleted so far. */
					'working'  => __( 'Deleted %s…', 'baza-helper' ),
					/* translators: %s: number of records deleted. */
					'done'     => __( 'Deleted %s.', 'baza-helper' ),
					'nothing'  => __( 'There is nothing to delete.', 'baza-helper' ),
					/* translators: 1: number of records, 2: size, e.g. "18 MB". */
					'total'    => __( 'In all: %1$s records, %2$s.', 'baza-helper' ),
					'error'    => __( 'The request failed.', 'baza-helper' ),
					'records'  => __( 'records', 'baza-helper' ),
				)
			);
		}
		if ( class_exists( '\BazaHelper\Backup\Controller' ) ) {
			\BazaHelper\Assets::script( 'backup' );
			wp_localize_script(
				'baza-helper-backup',
				'bazaHelperBackup',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( \BazaHelper\Backup\Controller::NONCE ),
					'chunk'   => (int) max( 262144, min( 4 * MB_IN_BYTES, (int) ( wp_max_upload_size() * 0.9 ) ) ),
					'i18n'    => array(
						'failed'        => __( 'Request failed.', 'baza-helper' ),
						'exporting'     => __( 'Creating the backup…', 'baza-helper' ),
						'exported'      => __( 'Backup created.', 'baza-helper' ),
						'download'      => __( 'Download', 'baza-helper' ),
						'restore'       => __( 'Restore', 'baza-helper' ),
						'remove'        => __( 'Delete', 'baza-helper' ),
						'deleting'      => __( 'Deleting…', 'baza-helper' ),
						'chooseWhat'    => __( 'Choose what to include.', 'baza-helper' ),
						'badType'       => __( 'Only .zip and .sql files can be imported.', 'baza-helper' ),
						'uploading'     => __( 'Uploading', 'baza-helper' ),
						'uploaded'      => __( 'Uploaded.', 'baza-helper' ),
						'fetching'      => __( 'Downloading the archive…', 'baza-helper' ),
						'size'          => __( 'Size', 'baza-helper' ),
						'created'       => __( 'Made', 'baza-helper' ),
						'site'          => __( 'Site', 'baza-helper' ),
						'wp'            => __( 'WordPress', 'baza-helper' ),
						'tables'        => __( 'Tables', 'baza-helper' ),
						'files'         => __( 'Files', 'baza-helper' ),
						/* translators: %s: file name. */
						'confirmDelete' => __( 'Delete %s from this server?', 'baza-helper' ),
						'confirmImport' => __( 'Import now? The current site content is replaced by the archive. This cannot be undone.', 'baza-helper' ),
						'safety'        => __( 'Saving a copy of the current database…', 'baza-helper' ),
						'importing'     => __( 'Importing…', 'baza-helper' ),
						/* translators: %d: number of values whose address was changed. */
						'imported'      => __( 'Import finished. Addresses changed in %d values.', 'baza-helper' ),
						'signIn'        => __( 'Sign in again', 'baza-helper' ),
						'portHint'      => __( 'The usual port for this encryption is', 'baza-helper' ),
						'portUse'       => __( 'Use it', 'baza-helper' ),
					),
				)
			);
		}
		\BazaHelper\Assets::script( 'diagnostics' );
		if ( class_exists( '\BazaHelper\Translate\Settings' ) ) {
			\BazaHelper\Assets::script( 'translate' );
			wp_localize_script(
				'baza-helper-translate',
				'bazaHelperTranslate',
				array(
					'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
					'nonce'    => wp_create_nonce( 'baza_helper_translate' ),
					'testing'  => __( 'Testing…', 'baza-helper' ),
					'connected' => __( 'Connected', 'baza-helper' ),
					'paused'    => __( 'Paused', 'baza-helper' ),
					'notset'    => __( 'Not set up', 'baza-helper' ),
					'notworking' => __( 'Not working', 'baza-helper' ),
					'saveToKeep' => __( 'Save the settings to keep it.', 'baza-helper' ),
					'error'    => __( 'Request failed.', 'baza-helper' ),
					'nothing'  => __( 'Nothing found.', 'baza-helper' ),
					'empty'    => __( 'The queue is empty.', 'baza-helper' ),
					'choose'   => __( 'Pick what to translate and at least one language.', 'baza-helper' ),
					'finished' => __( 'The queue is finished.', 'baza-helper' ),
					'noRetry'  => __( 'Nothing to retry: no item has failed.', 'baza-helper' ),
					'noClear'  => __( 'Nothing to remove: no item is finished yet.', 'baza-helper' ),
					'retried'  => __( 'The failed items are back in the queue.', 'baza-helper' ),
					'cleared'  => __( 'The finished items were removed.', 'baza-helper' ),
					'open'     => __( 'Open', 'baza-helper' ),
					'status'   => array(
						'waiting' => __( 'waiting', 'baza-helper' ),
						'running' => __( 'translating…', 'baza-helper' ),
						'done'    => __( 'done', 'baza-helper' ),
						'error'   => __( 'failed', 'baza-helper' ),
					),
				)
			);
		}
		if ( class_exists( '\BazaHelper\Redirects' ) ) {
			\BazaHelper\Assets::script( 'redirects' );
			wp_localize_script(
				'baza-helper-redirects',
				'bazaHelperRedirects',
				array(
					'addTitle'      => __( 'Add a redirect', 'baza-helper' ),
					'editTitle'     => __( 'Edit the redirect', 'baza-helper' ),
					'add'           => __( 'Add redirect', 'baza-helper' ),
					'save'          => __( 'Save changes', 'baza-helper' ),
					'edit'          => __( 'Edit', 'baza-helper' ),
					'remove'        => __( 'Delete', 'baza-helper' ),
					'redirect'      => __( 'Redirect', 'baza-helper' ),
					'ignore'        => __( 'Remove', 'baza-helper' ),
					'select'        => __( 'Select', 'baza-helper' ),
					'enabled'       => __( 'On', 'baza-helper' ),
					'pickSome'      => __( 'Select at least one redirect.', 'baza-helper' ),
					'confirmDelete' => __( 'Delete this redirect?', 'baza-helper' ),
					/* translators: %d: number of redirects. */
					'confirmBulk'   => __( 'Delete %d redirects?', 'baza-helper' ),
					'confirmClear'  => __( 'Empty the list of missing addresses?', 'baza-helper' ),
					/* translators: %d: number of missing addresses. */
					'addresses'     => __( '%d addresses', 'baza-helper' ),
					'alertTitle'    => __( 'Google asked for pages that do not exist', 'baza-helper' ),
					'alertAck'      => __( 'Mark as seen', 'baza-helper' ),
					'alertText'     => __( 'Google\'s ad bot or Googlebot found these addresses missing in the last 7 days. If an ad or a search result points to one of them, the ad can be disapproved ("landing page does not work") or the page dropped from search. Restore the page or add a redirect.', 'baza-helper' ),
					'types'         => array(
						'prefix' => __( 'starts with', 'baza-helper' ),
						'regex'  => __( 'regex', 'baza-helper' ),
					),
				)
			);
		}
		if ( class_exists( '\BazaHelper\Security' ) ) {
			\BazaHelper\Assets::script( 'security' );
		}
		\BazaHelper\Assets::script( 'unload' );
		wp_localize_script(
			'baza-helper-unload',
			'bazaHelperUnload',
			array(
				'scanning' => __( 'Scanning…', 'baza-helper' ),
				'empty'    => __( 'No files found.', 'baza-helper' ),
				'js'       => __( 'script', 'baza-helper' ),
				'css'      => __( 'style', 'baza-helper' ),
				'inRules'  => __( 'in the rules', 'baza-helper' ),
				'noHandle' => __( 'no handle: cannot be left out by name', 'baza-helper' ),
				'total'    => __( 'Files', 'baza-helper' ),
				'wholeSite' => __( 'the whole site', 'baza-helper' ),
				'homeOnly' => __( 'the home page only', 'baza-helper' ),
				'pathStarts' => __( 'addresses starting with', 'baza-helper' ),
				'noRules'  => __( 'No rules yet. Scan the home page and tick a file, or add a rule below.', 'baza-helper' ),
				'remove'   => __( 'Remove', 'baza-helper' ),
				'needHandle' => __( 'Type the handle of a file and, for a section, its address.', 'baza-helper' ),
				'scanPage'   => __( 'Reading page %1$d of %2$d…', 'baza-helper' ),
				'onPages'    => __( 'on %1$d of %2$d pages', 'baza-helper' ),
				'scanDone'   => __( 'Scanned %d pages.', 'baza-helper' ),
				'pagesRead'  => __( 'Pages read', 'baza-helper' ),
				'pagesFailed' => __( 'could not be read', 'baza-helper' ),
			)
		);
		\BazaHelper\Assets::script( 'google-fonts' );
		wp_localize_script(
			'baza-helper-google-fonts',
			'bazaHelperGoogleFonts',
			array(
				'checking' => __( 'Checking…', 'baza-helper' ),
					'fontsNone'     => __( 'No Google Fonts address was found on the home page.', 'baza-helper' ),
					'fontsFound'    => __( 'Asked for:', 'baza-helper' ),
					'fontsKept'     => __( 'Kept:', 'baza-helper' ),
					'fontsGone'     => __( 'Left out: none of its styles is on the list.', 'baza-helper' ),
					'fontsOriginal' => __( 'The site prints', 'baza-helper' ),
					'fontsResult'   => __( 'With these settings', 'baza-helper' ),
					'fontsSame'     => __( 'The address stays as it is.', 'baza-helper' ),
					'whyKept'       => __( 'Kept because:', 'baza-helper' ),
					'whyVariable'   => __( 'through the variable', 'baza-helper' ),
					'whyUnused'     => __( 'Left out: no rule of this page uses it.', 'baza-helper' ),
					'usageUncertain' => __( 'The page\'s CSS could not be read with confidence, so no family is left out.', 'baza-helper' ),
					'fontsNotes'    => array(
						'all_removed' => __( 'No style of any family would remain, so the original address is kept.', 'baza-helper' ),
						'unreadable'  => __( 'The address could not be read or cut safely, so the original address is kept.', 'baza-helper' ),
						'none_allowed' => __( 'None of the families in this address is on the allowed list, so the original address is kept.', 'baza-helper' ),
					),
					'notAllowed'    => __( 'Left out: not on the allowed list.', 'baza-helper' ),
					'badName'       => __( 'Not a family name, skipped:', 'baza-helper' ),
					'tooMany'       => __( 'At most 30 families.', 'baza-helper' ),
			)
		);
		\BazaHelper\Assets::script( 'cta-admin' );
		// The preview on the tab is the real button: its own stylesheet and script.
		if ( \BazaHelper\Modules::enabled( 'cta' ) ) {
			\BazaHelper\Assets::front( 'widgets' );
			\BazaHelper\Assets::front( 'cta' );
		}
		\BazaHelper\Assets::script( 'shortcodes' );
		\BazaHelper\Assets::script( 'settings-porter' );
		if ( class_exists( '\BazaHelper\ElementorKit\Templates' ) ) {
			\BazaHelper\Assets::script( 'elementor-templates' );
		}
		\BazaHelper\Assets::script( 'breadcrumbs' );
		\BazaHelper\Assets::script( 'html-sitemap' );
		\BazaHelper\Assets::script( 'llms' );
		if ( \BazaHelper\Modules::enabled( 'media-sync' ) ) {
			\BazaHelper\Assets::script( 'media-sync' );
			wp_localize_script(
				'baza-helper-media-sync',
				'bazaHelperMediaSync',
				array(
					'i18n' => array(
						'scanning'   => __( 'Scanning…', 'baza-helper' ),
						/* translators: 1: pages checked, 2: pages in total. */
						'progress'   => __( 'Checked %1$d of %2$d pages…', 'baza-helper' ),
						'nothing'    => __( 'Nothing to propose: every translation has the pictures of its original.', 'baza-helper' ),
						'insert'     => __( 'Will be inserted', 'baza-helper' ),
						'manual'     => __( 'Needs a decision by hand', 'baza-helper' ),
						'replaced'   => __( 'Kept: the translator used another picture', 'baza-helper' ),
						'before'     => __( 'Before', 'baza-helper' ),
						'after'      => __( 'After', 'baza-helper' ),
						'empty'      => __( 'nothing here', 'baza-helper' ),
						'startOfPage' => __( '(start)', 'baza-helper' ),
						'endOfPage'  => __( '(end)', 'baza-helper' ),
						'original'   => __( 'Original', 'baza-helper' ),
						'edit'       => __( 'Edit', 'baza-helper' ),
						'selectAll'  => __( 'Select all of this page', 'baza-helper' ),
						'apply'      => __( 'Apply selected', 'baza-helper' ),
						/* translators: %d: number of pictures ticked. */
						'applyCount' => __( 'Apply selected (%d)', 'baza-helper' ),
						'confirm'    => __( 'Put the ticked pictures into the translations? A revision and a snapshot are saved first, and the run can be undone.', 'baza-helper' ),
						'applying'   => __( 'Applying…', 'baza-helper' ),
						'report'     => __( 'Report', 'baza-helper' ),
						'inserted'   => __( 'Inserted', 'baza-helper' ),
						'failed'     => __( 'Could not insert', 'baza-helper' ),
						'undo'       => __( 'Undo this run', 'baza-helper' ),
						'undoConfirm' => __( 'Put the changed pages back as they were before this run?', 'baza-helper' ),
						'undoForce'  => __( 'Some pages were edited after the run. Restore them anyway and lose those edits?', 'baza-helper' ),
						'undone'     => __( 'Restored.', 'baza-helper' ),
						'more'       => __( 'pictures', 'baza-helper' ),
						'caption'    => __( 'Its caption and alt text stay in the language of the original.', 'baza-helper' ),
					),
				)
			);
		}
		\BazaHelper\Assets::script( 'order-settings' );
		if ( \BazaHelper\Assets::script( 'cf7' ) ) {
			\BazaHelper\Assets::data(
				'cf7',
				'bazaHelperCf7',
				array(
					'i18n' => array(
						'translate' => __( 'Translate the empty cells', 'baza-helper' ),
						'working'   => __( 'Translating…', 'baza-helper' ),
						/* translators: %d: number of cells. */
						'done'      => __( '%d cells translated. Check them, then press Save.', 'baza-helper' ),
						/* translators: %d: number of cells. */
						'imported'  => __( '%d cells imported. Check them, then press Save.', 'baza-helper' ),
						'none'      => __( 'Every cell has a translation already.', 'baza-helper' ),
						'nothing'   => __( 'No translations found in Polylang for these texts.', 'baza-helper' ),
						'failed'    => __( 'The request failed. Try again.', 'baza-helper' ),
					),
				)
			);
		}
		\BazaHelper\Assets::script( 'cyr-to-lat' );
		if ( \BazaHelper\Assets::script( 'external-links' ) ) {
			\BazaHelper\Assets::data(
				'external-links',
				'bazaHelperExtLinks',
				array(
					'i18n' => array(
						'empty'     => __( 'No external links found in the latest content.', 'baza-helper' ),
						'domain'    => __( 'Domain', 'baza-helper' ),
						'links'     => __( 'Links', 'baza-helper' ),
						'pages'     => __( 'Pages', 'baza-helper' ),
						'put'       => __( 'Put in', 'baza-helper' ),
						'own'       => __( 'Our site', 'baza-helper' ),
						'trusted'   => __( 'Trusted', 'baza-helper' ),
						'sponsored' => __( 'Paid', 'baza-helper' ),
						'skip'      => __( 'Never touch', 'baza-helper' ),
						'reset'     => __( 'Default', 'baza-helper' ),
						'scanning'  => __( 'Reading the content…', 'baza-helper' ),
						'failed'    => __( 'The request failed. Try again.', 'baza-helper' ),
					),
				)
			);
		}
		\BazaHelper\Assets::script( 'seo-import' );
		\BazaHelper\Assets::script( 'search-replace' );
		\BazaHelper\Assets::script( 'messengers' );
		\BazaHelper\Assets::script( 'environment' );
		wp_localize_script(
			'baza-helper-site-tools',
			'bazaHelperSiteTools',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'baza_helper_settings_save' ),
				'saving'         => __( 'Saving…', 'baza-helper' ),
				'saved'          => __( 'Settings saved.', 'baza-helper' ),
				'error'          => __( 'Request failed.', 'baza-helper' ),
				'copied'              => __( 'Copied to the clipboard.', 'baza-helper' ),
				'orderResetConfirm'   => __( 'Put this list back to the default order? The order you dragged is lost.', 'baza-helper' ),
				'logClearConfirm'     => __( 'Empty the PHP and WordPress log file? The entries cannot be restored.', 'baza-helper' ),
				'logCleared'          => __( 'The log is empty: nothing has gone wrong yet.', 'baza-helper' ),
				'envClearConfirm'     => __( 'Clear the list of blocked emails and requests?', 'baza-helper' ),
				'porterExported'      => __( 'The settings file was downloaded.', 'baza-helper' ),
				'porterImportConfirm' => __( 'Import the chosen settings? They replace the current ones on this site.', 'baza-helper' ),
				'generating'     => __( 'Generating site icons…', 'baza-helper' ),
				'openFile'       => __( 'Open file', 'baza-helper' ),
				'rasterError'    => __( 'SVG rasterization failed. Please try again.', 'baza-helper' ),
				'invalidFile'    => __( 'Choose a PNG, JPEG, WebP, AVIF or SVG file.', 'baza-helper' ),
				'previewSaved'   => __( 'Previews show the last successfully generated files. Labels explain where each icon is used.', 'baza-helper' ),
				'logEmpty'       => __( 'Nothing has been blocked yet.', 'baza-helper' ),
				'noLocks'        => __( 'No address is locked right now.', 'baza-helper' ),
				'twofaOn'        => __( 'On for your account.', 'baza-helper' ),
				'twofaOff'       => __( 'Off for your account.', 'baza-helper' ),
				'previewPending' => __( 'Appearance changed. Save to regenerate and update the previews.', 'baza-helper' ),
			)
		);
	}
);
/** Theme-wide tools share the same fields, status messages and AJAX save lifecycle. */
/**
 * The colour scheme button of the page header, printed with the page so it is there from the first paint (the script only sets its icon and its
 * click). The icon is the moon of the light palette, the one the page starts with; the script swaps it when the visitor chose the dark one.
 */
function baza_helper_scheme_button(): string {
	return '<button type="button" class="baza-helper-scheme" aria-live="polite" data-mode="light"><span class="baza-helper-scheme-icon" aria-hidden="true">' . baza_helper_ui_icon( 'moon', 16 ) . '</span></button>';
}

/** What a secret field (a token, a key, a password) tells the browser: not to remember it, not to offer it to a password manager, not to check its spelling. */
function baza_helper_secret_attrs(): string {
	return ' spellcheck="false" autocapitalize="off" data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other"';
}

function baza_helper_site_tool_field( string $prefix, string $key, string $label, $value, string $type = 'text', array $choices = array(), string $help = '', bool $saved = false ): void {
	$id = 'baza-helper-tool-' . $prefix . '-' . $key;
	echo '<div class="baza-helper-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><div class="baza-helper-field-input">';
	$name = $prefix . '[' . $key . ']';
	if ( $type === 'textarea' ) {
		echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="5">' . esc_textarea( $value ) . '</textarea>'; } elseif ( $type === 'select' ) {
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $choices as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $value, $key, false ) . '>' . esc_html( $label ) . '</option>';
		} echo '</select>'; } else {
			// A saved login must never be offered to a settings field: a password field is "new" and every other field says no.
			echo '<input id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" type="' . esc_attr( $type === 'color' ? 'text' : $type ) . '"' . ( 'checkbox' === $type ? '' : ' autocomplete="' . ( 'password' === $type ? 'new-password' : 'off' ) . '"' . ( 'password' === $type ? ' spellcheck="false" autocapitalize="off" data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other"' : '' ) ) . ' value="' . esc_attr( $type === 'checkbox' ? '1' : ( 'password' === $type && $saved ? \BazaHelper\Secrets::MASK : $value ) ) . '"' . ( 'password' === $type && $saved ? ' data-secret-mask="' . esc_attr( \BazaHelper\Secrets::MASK ) . '"' : '' ) . ( $type === 'checkbox' ? checked( $value, true, false ) : '' ) . ( $type === 'color' ? ' class="baza-helper-color-picker color-picker"' : '' ) . '>'; }
		if ( '' !== $help ) {
			// Guidance under the input, where the field needs it: plain text with links, code and bold only.
			echo '<p class="description">' . wp_kses(
				$help,
				array(
					'a'      => array(
						'href'   => true,
						'target' => true,
						'rel'    => true,
					),
					'code'   => array(),
					'strong' => array(),
				)
			) . '</p>';
		}
		echo '</div></div>';
}
