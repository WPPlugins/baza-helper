<?php
namespace BazaHelper\Landing;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class Admin {
	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_save_tracking', array( self::class, 'save_ajax' ) );
		add_action(
			'admin_init',
			static function (): void {
				if ( isset( $_GET['page'] ) && sanitize_key( wp_unslash( $_GET['page'] ) ) === 'baza-helper-tracking' ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked by the caller, or read-only navigation state.
					wp_safe_redirect( admin_url( 'admin.php?page=baza-helper&section=analytics' ) );
					exit;
				}
			}
		);
		add_action(
			'admin_enqueue_scripts',
			static function ( $hook ): void {
				$on_term = TermSEO::on_screen( (string) $hook );
				if ( $hook !== 'toplevel_page_baza-helper' && ! $on_term && ! ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && PageSEO::supports( (string) get_current_screen()->post_type ) ) ) {
					return; }
				// On a term screen the previews show the page of that term.
				$term_id = 'term.php' === $hook && isset( $_GET['tag_ID'] ) ? absint( $_GET['tag_ID'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which term is open.
				if ( $term_id ) {
					$GLOBALS['baza_helper_seo_term_id'] = $term_id; } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Read by settings().
				global $post;
				if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && $post instanceof \WP_Post && PageSEO::supports( $post->post_type ) ) {
					$GLOBALS['baza_helper_seo_page_id'] = $post->ID; } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable in an included template.
				baza_helper_media_field_assets();
				\BazaHelper\Assets::style();
				// The mark before the metabox title (a title made of markup would leak into every label that repeats it).
				wp_add_inline_style( \BazaHelper\Assets::ADMIN, '#baza-helper-page-seo .hndle::before{content:"";display:inline-block;width:22px;height:22px;margin-inline-end:8px;vertical-align:-6px;border-radius:5px;background:url("' . esc_url( BAZA_HELPER_URL . 'assets/images/logo-mark.svg' ) . '") center/contain no-repeat}' );
				\BazaHelper\Assets::script( 'landing-admin', false );
				\BazaHelper\Assets::script( 'cookie-banner', false );
				if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
					\BazaHelper\Assets::script( 'landing-page-seo', false );
					wp_localize_script(
						'baza-helper-landing-page-seo',
						'bazaHelperLandingSeoCheck',
						array(
							'pageUrl' => isset( $GLOBALS['baza_helper_seo_page_id'] ) ? get_permalink( $GLOBALS['baza_helper_seo_page_id'] ) : '',
							'i18n'    => array(
								'empty'     => __( 'Add a focus keyword to check how well this page is prepared for it.', 'baza-helper' ),
								/* translators: 1: checks passed, 2: all checks. */
								'score'     => __( '%1$d of %2$d checks passed', 'baza-helper' ),
								'source'    => __( 'Content read from the saved page (builder content).', 'baza-helper' ),
								'reread'    => __( 'Read the page again', 'baza-helper' ),
								'title_in'  => __( 'The keyword is in the SEO title.', 'baza-helper' ),
								'title_no'  => __( 'Put the keyword in the SEO title, ideally near the start.', 'baza-helper' ),
								'desc_in'   => __( 'The keyword is in the meta description.', 'baza-helper' ),
								'desc_no'   => __( 'Mention the keyword in the meta description.', 'baza-helper' ),
								'url_in'    => __( 'The keyword is in the URL.', 'baza-helper' ),
								'url_no'    => __( 'Use the keyword in the URL slug.', 'baza-helper' ),
								'intro_in'  => __( 'The keyword appears in the opening of the text.', 'baza-helper' ),
								'intro_no'  => __( 'Mention the keyword in the first paragraph.', 'baza-helper' ),
								'head_in'   => __( 'The keyword is in a subheading.', 'baza-helper' ),
								'head_no'   => __( 'Use the keyword in at least one subheading (H2–H4).', 'baza-helper' ),
								'alt_in'    => __( 'An image has the keyword in its alt text.', 'baza-helper' ),
								'alt_no'    => __( 'Add the keyword to the alt text of an image.', 'baza-helper' ),
								'alt_none'  => __( 'There are no images to describe with the keyword.', 'baza-helper' ),
								/* translators: 1: times, 2: percent. */
								'tstart_in' => __( 'The SEO title starts with the keyword.', 'baza-helper' ),
								'tstart_no' => __( 'Move the keyword closer to the start of the SEO title.', 'baza-helper' ),
								'klen_ok'   => __( 'The keyword is short enough to be a real search phrase.', 'baza-helper' ),
								'klen_long' => __( 'The keyword is long: four words or fewer work best.', 'baza-helper' ),
								'int_in'    => __( 'The text links to other pages of the site.', 'baza-helper' ),
								'int_no'    => __( 'Add a link to another page of this site.', 'baza-helper' ),
								'out_in'    => __( 'The text links to another website.', 'baza-helper' ),
								'out_no'    => __( 'Consider a link to a trusted source on another site.', 'baza-helper' ),
								'img_in'    => __( 'The page has images.', 'baza-helper' ),
								'img_no'    => __( 'Add at least one image.', 'baza-helper' ),
								/* translators: 1: words, 2: minutes. */
								'insights'  => __( 'Insights: %1$d words, about %2$d min to read.', 'baza-helper' ),
								'h_seo'     => __( 'SEO analysis', 'baza-helper' ),
								'h_read'    => __( 'Readability analysis', 'baza-helper' ),
								'r_short'   => __( 'Write at least 50 words of text to analyse readability.', 'baza-helper' ),
								/* translators: %d: percent. */
								'r_sent_ok' => __( 'Sentence length is good: %d%% of sentences are long.', 'baza-helper' ),
								/* translators: %d: percent. */
								'r_sent_bad' => __( '%d%% of sentences are over 20 words. Shorten some.', 'baza-helper' ),
								'r_para_ok' => __( 'Paragraphs are a good length.', 'baza-helper' ),
								/* translators: %d: number of paragraphs. */
								'r_para_bad' => __( '%d paragraphs are over 150 words. Split them.', 'baza-helper' ),
								'r_head_ok' => __( 'Subheadings break the text up well.', 'baza-helper' ),
								/* translators: %d: words. */
								'r_head_bad' => __( 'A stretch of %d words has no subheading. Add one.', 'baza-helper' ),
								'r_start_ok' => __( 'Sentences begin with varied words.', 'baza-helper' ),
								/* translators: %d: sentences in a row. */
								'r_start_bad' => __( '%d sentences in a row start with the same word. Vary them.', 'baza-helper' ),
								/* translators: %d: Flesch reading ease score. */
								'r_flesch_ok' => __( 'Flesch reading ease is %d: easy to read.', 'baza-helper' ),
								/* translators: %d: Flesch reading ease score. */
								'r_flesch_bad' => __( 'Flesch reading ease is %d: the text is hard to read. Use shorter sentences and simpler words.', 'baza-helper' ),
								/* translators: 1: times, 2: percent. */
								'dens_ok'   => __( 'Keyword used %1$d times (%2$s%%): a natural amount.', 'baza-helper' ),
								/* translators: 1: times, 2: percent. */
								'dens_low'  => __( 'Keyword used %1$d times (%2$s%%): use it a little more.', 'baza-helper' ),
								/* translators: 1: times, 2: percent. */
								'dens_high' => __( 'Keyword used %1$d times (%2$s%%): that reads as stuffing, use it less.', 'baza-helper' ),
								/* translators: %d: number of words. */
								'len_ok'    => __( '%d words: enough to cover the topic.', 'baza-helper' ),
								/* translators: %d: number of words. */
								'len_short' => __( '%d words: this is short, add more useful content.', 'baza-helper' ),
								/* translators: %d: number of words. */
								'len_bad'   => __( '%d words: too little text to rank for anything.', 'baza-helper' ),
								/* translators: %d: number of characters. */
								'tlen_ok'   => __( 'The SEO title is %d characters: fits a result line.', 'baza-helper' ),
								/* translators: %d: number of characters. */
								'tlen_bad'  => __( 'The SEO title is %d characters: aim for 30–60.', 'baza-helper' ),
								/* translators: %d: number of characters. */
								'dlen_ok'   => __( 'The description is %d characters: a good length.', 'baza-helper' ),
								/* translators: %d: number of characters. */
								'dlen_bad'  => __( 'The description is %d characters: aim for 70–160.', 'baza-helper' ),
							),
						)
					);
				}
				$s    = settings();
				$term_link = $term_id ? get_term_link( $term_id ) : '';
				$page = isset( $GLOBALS['baza_helper_seo_page_id'] ) ? get_permalink( $GLOBALS['baza_helper_seo_page_id'] ) : ( $term_id && ! is_wp_error( $term_link ) ? (string) $term_link : ( $s['page_id'] ? get_permalink( $s['page_id'] ) : home_url( '/' ) ) );
				wp_localize_script(
					'baza-helper-landing-admin',
					'bazaHelperLandingAdmin',
					array(
						'pageUrl'       => $page,
						'siteName'      => get_bloginfo( 'name' ),
						'year'          => gmdate( 'Y' ),
						'schema'        => $s['seo']['schema'],
						'types'         => Schema::TYPES,
						'fields'        => Schema::FIELDS,
						'icons'         => array( 'close' => \baza_helper_ui_icon( 'close' ) ),
						'i18n'          => array(
							'scriptsNone'    => __( 'No external scripts added yet.', 'baza-helper' ),
							'scriptNo'       => __( 'Script', 'baza-helper' ),
							'removeScript'   => __( 'Remove script', 'baza-helper' ),
							'scriptUrl'      => __( 'Script address (HTTPS)', 'baza-helper' ),
							'scriptUrlHelp'  => __( 'The full https:// address of the script file.', 'baza-helper' ),
							'scriptIntegrity' => __( 'Integrity hash (optional)', 'baza-helper' ),
							'scriptIntegrityHelp' => __( 'A Subresource Integrity value (sha256, sha384 or sha512). The browser refuses the script if the file ever changes.', 'baza-helper' ),
							'scriptCategory' => __( 'Runs after consent for', 'baza-helper' ),
							'catAnalytics'   => __( 'Analytics', 'baza-helper' ),
							'catMarketing'   => __( 'Marketing', 'baza-helper' ),
							'schemaNode'     => __( 'Schema node', 'baza-helper' ),
							'schemaType'     => __( 'Schema type', 'baza-helper' ),
							'enableNode'     => __( 'Enable this node', 'baza-helper' ),
							'stableKey'      => __( 'Stable node key (#ID)', 'baza-helper' ),
							'removeNode'     => __( 'Remove schema node', 'baza-helper' ),
							'faqNote'        => __( 'Questions and answers come only from visible FAQ widgets.', 'baza-helper' ),
							'breadcrumbNote' => __( 'Breadcrumb schema requires actual visible breadcrumbs.', 'baza-helper' ),
						),
					)
				);
			}
		);
	}
	/** The page's URL slug; saved with the page. Only on the page edit screen and with pretty permalinks. */
	private static function slug_field(): void {
		$id = (int) ( $GLOBALS['baza_helper_seo_page_id'] ?? 0 );
		if ( ! $id ) {
			return;
		}
		$sample = get_sample_permalink( $id );
		$token  = ! empty( $sample[0] ) && false !== strpos( (string) $sample[0], '%postname%' ) ? '%postname%' : '%pagename%';
		if ( empty( $sample[0] ) || false === strpos( (string) $sample[0], $token ) ) {
			return;
		}
		$prefix = (string) preg_replace( '#(?<!:)/{2,}#', '/', str_replace( $token, '', (string) $sample[0] ) );
		echo '<div class="baza-helper-landing-admin-field baza-helper-field"><label for="baza-helper-landing-slug">' . esc_html__( 'URL slug', 'baza-helper' ) . '</label><div class="baza-helper-landing-slug"><span>' . esc_html( preg_replace( '#^https?://#', '', $prefix ) ) . '</span><input class="baza-helper-field-input" type="text" id="baza-helper-landing-slug" name="baza_helper_page_slug" value="' . esc_attr( (string) get_post_field( 'post_name', $id ) ) . '" data-prefix="' . esc_attr( $prefix ) . '" autocomplete="off"></div></div>';
	}
	private static function field( string $group, string $key, string $label, string $type = 'text', array $choices = array(), string $help = '' ): void {
		$s     = settings();
		$value = $group ? $s[ $group ][ $key ] : $s[ $key ];
		$id    = 'baza-helper-landing-' . ( 'cookie' === $group ? 'cookie-' : '' ) . $key;
		$name  = 'baza_helper_landing_settings' . ( $group ? '[' . $group . ']' : '' ) . '[' . $key . ']';
		echo '<div class="baza-helper-landing-admin-field baza-helper-field' . ( $type === 'checkbox' ? ' baza-helper-switch-field' : '' ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		if ( 'checkbox' === $type ) {
			echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" ' . checked( $value, true, false ) . '>'; } elseif ( 'color' === $type ) {
			echo '<input class="baza-helper-field-input baza-helper-color-picker color-picker" type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" data-coloris placeholder="' . esc_attr__( 'Automatic', 'baza-helper' ) . '">'; } elseif ( 'select' === $type ) {
			echo '<select class="baza-helper-field-input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
			foreach ( $choices as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '" ' . selected( (string) $value, (string) $key, false ) . '>' . esc_html( $label ) . '</option>';
			} echo '</select>'; } elseif ( 'textarea' === $type ) {
				echo '<textarea class="baza-helper-field-input" rows="3" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">' . esc_textarea( $value ) . '</textarea>'; } elseif ( 'events' === $type ) {
				echo '<input type="text" id="' . esc_attr( $id ) . '" data-baza-helper-landing-event-map name="' . esc_attr( $name ) . '" value="' . esc_attr( implode( ',', $value ) ) . '">'; } elseif ( 'media' === $type ) {
					// A picture for sharing: Facebook and others show 1200 x 630 px best and refuse very small ones.
					baza_helper_media_field(
						array(
							'name'       => $name,
							'id'         => $id,
							'value'      => $value,
							'store'      => 'id',
							'shape'      => 'wide',
							'mimes'      => array( 'image/jpeg', 'image/png', 'image/webp' ),
							'min_width'  => 600,
							'min_height' => 315,
							'max_bytes'  => 8 * MB_IN_BYTES,
							'title'      => $label,
							'hint'       => __( 'Drop a picture here, or click to choose one. 1200 x 630 px is best, at least 600 x 315 px. JPG, PNG or WebP, up to 8 MB.', 'baza-helper' ),
						)
					); } else {
					echo '<input class="baza-helper-field-input" type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">'; }
					if ( $help ) {
						echo '<p class="description">' . esc_html( $help ) . '</p>'; }
					echo '</div>';
	}
	public static function sections( array $ids ): string {
		ob_start();
		self::markup();
		$html = ob_get_clean();
		preg_match_all( '~<section id="baza-helper-landing-panel-([a-z]+)">.*?</section>~s', $html, $matches, PREG_SET_ORDER );
		$nav  = '<nav class="nav-tab-wrapper" aria-label="Settings sections">';
		$body = '';
		// The tabs stand in the order of $ids (the first one is the one shown when the screen opens), not in the order the sections are printed.
		$by_id = array();
		foreach ( $matches as $match ) {
			$by_id[ $match[1] ] = $match; }
		foreach ( $ids as $id ) {
			if ( ! isset( $by_id[ $id ] ) ) {
				continue; }
			$match = $by_id[ $id ];
			preg_match( '~<h2>(.*?)</h2>~s', $match[0], $title );
			$nav  .= '<a class="nav-tab" href="#baza-helper-landing-panel-' . esc_attr( $match[1] ) . '">' . ( $title[1] ?? esc_html( $match[1] ) ) . '</a>';
			$body .= $match[0];
		}
		return $nav . '</nav>' . $body;
	}
	/**
	 * The tracking settings screen. Embedded in the Baza Helper tabs it shows only some sections: the Analytics tab shows verification and
	 * tracking, the Cookie banner tab shows the banner (`$part = 'cookies'`, saved on its own without touching the tracking settings).
	 *
	 * @param bool          $embedded Inside a Baza Helper tab (no own form).
	 * @param string[]|null $ids      Sections to show.
	 * @param string        $part     Which tab saves (sent as `_part`).
	 */
	public static function page( bool $embedded = false, ?array $ids = null, string $part = '' ): void {
		if ( ! \BazaHelper\Access::can() ) {
			return; }
		if ( null === $ids ) {
			$ids = $embedded ? array( 'analytics', 'verification' ) : array( 'analytics', 'verification', 'cookies' ); }
		echo $embedded ? '<div class="baza-helper-landing-admin">' : '<div class="wrap baza-helper-landing-admin"><h1>' . esc_html__( 'Analytics & Verification', 'baza-helper' ) . '</h1>';
		settings_errors( OPTION );
		echo $embedded ? '<div id="' . ( 'cookies' === $part ? 'baza-helper-landing-cookies-form' : 'baza-helper-landing-manager-form' ) . '">' : '<form method="post" action="options.php" id="baza-helper-landing-manager-form">';
		if ( ! $embedded ) {
			settings_fields( 'baza_helper_landing_group' ); }
		echo '<input type="hidden" name="baza_helper_landing_settings[_scope]" value="site">';
		if ( '' !== $part ) {
			echo '<input type="hidden" name="baza_helper_landing_settings[_part]" value="' . esc_attr( $part ) . '">'; }
		$html = self::sections( $ids );
		if ( 1 === count( $ids ) ) {
			// One section needs no tab bar, and its own heading is the tab's heading.
			$html = (string) preg_replace( '~<nav class="nav-tab-wrapper".*?</nav>~s', '', $html, 1 );
			$html = (string) preg_replace( '~(<section id="baza-helper-landing-panel-[a-z]+">)\s*<h2>.*?</h2>~s', '$1', $html, 1 ); }
		echo wp_kses( $html, baza_helper_allowed_html() );
		if ( ! $embedded ) {
			submit_button(); }
		echo $embedded ? '</div></div>' : '</form></div>';
	}
	/** Save provider/verification settings without touching page metadata or theme options. */
	public static function save_ajax(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'baza-helper' ) ), 403 ); }
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		$posted = isset( $_POST['baza_helper_landing_settings'] ) && is_array( $_POST['baza_helper_landing_settings'] ) ? \BazaHelper\Request::post_array( 'baza_helper_landing_settings' ) : array();
		if ( ( $posted['_scope'] ?? '' ) === 'site' && 'cookies' === ( $posted['_part'] ?? '' ) && is_array( $posted['cookie'] ?? null ) ) {
			// The Cookie banner tab saves the banner only: tracking and verification stay as they are.
			$stored           = settings();
			$stored['cookie'] = \BazaHelper\CookieBanner::sanitize( $posted['cookie'] );
			update_option( OPTION, $stored );
			wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) ); }
		if ( ( $posted['_scope'] ?? '' ) !== 'site' || ! isset( $posted['analytics'] ) || ! is_array( $posted['analytics'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Failed to save settings.', 'baza-helper' ) ), 400 ); }
		$keys   = array_fill_keys( array( 'google_verify', 'bing_verify', 'pinterest_verify', 'custom_verify_name', 'custom_verify_value' ), true );
		$input  = array(
			'_scope'    => 'site',
			'analytics' => $posted['analytics'],
			'cookie'    => is_array( $posted['cookie'] ?? null ) ? $posted['cookie'] : null,
			'seo'       => array_intersect_key( is_array( $posted['seo'] ?? null ) ? $posted['seo'] : array(), $keys ),
		);
		$clean  = Settings::sanitize( $input );
		$errors = array_filter(
			get_settings_errors( OPTION ),
			static function ( $error ) {
				return $error['type'] === 'error';
			}
		);
		if ( $errors ) {
			wp_send_json_error( array( 'message' => implode( ' ', array_column( $errors, 'message' ) ) ), 400 ); }
		update_option( OPTION, $clean );
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}
	private static function markup(): void {
		if ( ! current_user_can( 'edit_pages' ) ) {
			return; }
		$s = settings();
		echo '<div class="wrap baza-helper-landing-admin"><h1>' . esc_html__( 'Landing Manager', 'baza-helper' ) . '</h1><p>' . esc_html__( 'Technical configuration only. Enter your own content; no marketing copy is generated.', 'baza-helper' ) . '</p>';
		settings_errors( OPTION );
		$external = SEO::external_owner();
		if ( $external ) {
			/* translators: placeholder values (names, counts, URLs). */
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( '%s owns SEO output. Baza Helper will not output competing metadata. Disable the other module before selecting this module as owner.', 'baza-helper' ), $external ) ) . '</p></div>'; }
		if ( $s['analytics']['ga4_enabled'] && $s['analytics']['gtm_enabled'] ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'GA4 appears to be configured both directly and through GTM. Verify that page_view is not being sent twice.', 'baza-helper' ) . '</p></div>'; }
		echo '<form method="post" action="options.php" id="baza-helper-landing-manager-form">';
		settings_fields( 'baza_helper_landing_group' );
		$pages = array( 0 => __( 'Site front page', 'baza-helper' ) );
		foreach ( get_posts(
			array(
				'post_type'   => 'page',
				'numberposts' => 200,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		) as $page ) {
			$pages[ $page->ID ] = $page->post_title; }
		self::field( '', 'page_id', __( 'Landing page managed by SEO', 'baza-helper' ), 'select', $pages );
		$tabs = array(
			'search'       => __( 'Search Appearance', 'baza-helper' ),
			'social'       => 'Social',
			'indexing'     => __( 'Canonical & Indexing', 'baza-helper' ),
			'schema'       => __( 'Structured Data', 'baza-helper' ),
			'verification' => __( 'Site Verification', 'baza-helper' ),
			'analytics'    => __( 'Analytics & Tracking', 'baza-helper' ),
			'cookies'      => __( 'Cookie banner', 'baza-helper' ),
			'audit'        => __( 'SEO Audit', 'baza-helper' ),
		);
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Manager sections', 'baza-helper' ) . '">';
		foreach ( $tabs as $id => $label ) {
			echo '<a class="nav-tab" href="#baza-helper-landing-panel-' . esc_attr( $id ) . '">' . esc_html( $label ) . '</a>';
		} echo '</nav>';
		echo '<section id="baza-helper-landing-panel-search"><h2>' . esc_html__( 'Search Appearance', 'baza-helper' ) . '</h2>';
		echo '<div class="baza-helper-landing-serp"><span id="baza-helper-landing-serp-url"></span><strong id="baza-helper-landing-serp-title"></strong><p id="baza-helper-landing-serp-description"></p></div>';
		echo '<div class="baza-helper-landing-grid">';
		self::field( 'seo', 'focus_keyword', __( 'Focus keyword', 'baza-helper' ), 'text', array(), __( 'The phrase this page should be found for.', 'baza-helper' ) );
		self::slug_field();
		echo '</div>';
		echo '<div id="baza-helper-landing-seo-checks" class="baza-helper-landing-checks" aria-live="polite"></div>';
		self::field( 'seo', 'title', __( 'SEO title', 'baza-helper' ), 'text', array(), '{{site_name}}, {{year}}' );
		echo '<p id="baza-helper-landing-title-guidance" class="baza-helper-landing-count" role="status"></p>';
		self::field( 'seo', 'description', __( 'Meta description', 'baza-helper' ), 'textarea' );
		echo '<p id="baza-helper-landing-description-guidance" class="baza-helper-landing-count" role="status"></p><p class="description">' . esc_html__( 'Preview only: Google may rewrite titles and descriptions. Lengths are guidance; nothing is truncated.', 'baza-helper' ) . '</p></section>';
		echo '<section id="baza-helper-landing-panel-social"><h2>' . esc_html__( 'Social', 'baza-helper' ) . '</h2>';
		foreach ( array(
			'og_title'            => __( 'OG title', 'baza-helper' ),
			'og_description'      => __( 'OG description', 'baza-helper' ),
			'og_alt'              => __( 'OG image alt', 'baza-helper' ),
			'twitter_title'       => __( 'Twitter/X title', 'baza-helper' ),
			'twitter_description' => __( 'Twitter/X description', 'baza-helper' ),
		) as $key => $label ) {
			self::field( 'seo', $key, $label, strpos( $key, 'description' ) !== false ? 'textarea' : 'text' ); }
		self::field( 'seo', 'og_image', __( 'Open Graph image', 'baza-helper' ), 'media' );
		self::field( 'seo', 'twitter_image', __( 'Twitter/X image (falls back to OG image)', 'baza-helper' ), 'media' );
		self::field(
			'seo',
			'og_type',
			'OG type',
			'select',
			array(
				'website' => 'website',
				'article' => 'article',
				'profile' => 'profile',
			)
		);
		self::field(
			'seo',
			'twitter_card',
			__( 'Twitter card', 'baza-helper' ),
			'select',
			array(
				'summary'             => 'summary',
				'summary_large_image' => 'summary_large_image',
			)
		);
		echo '</section>';
		echo '<section id="baza-helper-landing-panel-indexing"><h2>' . esc_html__( 'Canonical & Indexing', 'baza-helper' ) . '</h2>';
		self::field(
			'seo',
			'ownership',
			__( 'Metadata owner', 'baza-helper' ),
			'select',
			array(
				'auto'     => __( 'Automatic (defer to detected SEO plugin)', 'baza-helper' ),
				'external' => __( 'Another SEO system', 'baza-helper' ),
				'ours'     => __( 'Baza Helper (conflicts must be resolved first)', 'baza-helper' ),
			)
		);
		self::field( 'seo', 'canonical', __( 'Canonical URL (blank uses WordPress canonical)', 'baza-helper' ), 'url' );
		$robots = array(
			'noindex'      => __( 'Keep out of search results (noindex)', 'baza-helper' ),
			'nofollow'     => __( 'Do not follow links (nofollow)', 'baza-helper' ),
			'noarchive'    => __( 'No cached copy (noarchive)', 'baza-helper' ),
			'nosnippet'    => __( 'No text snippet (nosnippet)', 'baza-helper' ),
			'noimageindex' => __( 'Do not index images (noimageindex)', 'baza-helper' ),
		);
		echo '<div class="baza-helper-landing-switch-group">';
		foreach ( $robots as $key => $label ) {
			self::field( 'seo', $key, $label, 'checkbox' );
		}
		echo '</div>';
		self::field( 'seo', 'max_snippet', 'max-snippet (blank: untouched; -1: unlimited)', 'number' );
		self::field( 'seo', 'max_video_preview', 'max-video-preview (blank: untouched; -1: unlimited)', 'number' );
		self::field(
			'seo',
			'max_image_preview',
			'max-image-preview',
			'select',
			array(
				''         => 'Untouched',
				'none'     => 'none',
				'standard' => 'standard',
				'large'    => 'large',
			)
		);
		echo '</section>';
		echo '<section id="baza-helper-landing-panel-schema"><h2>' . esc_html__( 'Structured Data', 'baza-helper' ) . '</h2><p>' . esc_html__( 'Select only applicable types. Incomplete nodes are omitted. Node keys provide stable #IDs; provider/itemOffered reference another node key. FAQ comes only from rendered FAQ blocks. BreadcrumbList requires a real visible breadcrumb integration.', 'baza-helper' ) . '</p><div id="baza-helper-landing-schema-builder"></div><button type="button" class="button" id="baza-helper-landing-add-schema">' . esc_html__( 'Add schema node', 'baza-helper' ) . '</button>';
		foreach ( $s['seo']['schema'] as $node ) {
			if ( ! empty( $node['enabled'] ) && Schema::errors( $node ) ) {
				echo '<p class="baza-helper-landing-warning">' . esc_html( $node['type'] . ': ' . implode( '; ', Schema::errors( $node ) ) ) . '</p>';
			}
		} echo '</section>';
		echo '<section id="baza-helper-landing-panel-verification"><h2>' . esc_html__( 'Site Verification', 'baza-helper' ) . '</h2>';
		foreach ( array(
			'google_verify'       => __( 'Google Search Console token', 'baza-helper' ),
			'bing_verify'         => __( 'Bing Webmaster Tools token', 'baza-helper' ),
			'pinterest_verify'    => __( 'Pinterest token', 'baza-helper' ),
			'custom_verify_name'  => __( 'Custom verification meta name', 'baza-helper' ),
			'custom_verify_value' => __( 'Custom verification token', 'baza-helper' ),
		) as $key => $label ) {
			self::field( 'seo', $key, $label );
		} echo '</section>';
		echo '<section id="baza-helper-landing-panel-analytics"><h2>' . esc_html__( 'Analytics & Tracking', 'baza-helper' ) . '</h2><p>' . esc_html__( 'Disabled providers load no scripts. Consent is required by default; connect your consent banner to ULPTracking.setConsent(). Verification uses the Site Verification section above.', 'baza-helper' ) . '</p>';
		echo '<p id="baza-helper-landing-delivery-warning" class="baza-helper-alert" role="status"' . ( $s['analytics']['ga4_enabled'] && $s['analytics']['gtm_enabled'] ? '' : ' hidden' ) . '>' . esc_html__( 'GA4 appears to be configured both directly and through GTM. Verify that page_view is not being sent twice.', 'baza-helper' ) . '</p>';
		echo '<div class="baza-helper-ui-card baza-helper-tracking-help"><h3>' . esc_html__( 'Which events are sent', 'baza-helper' ) . '</h3><ul>'
			. '<li><strong>' . esc_html__( 'Forms (switch "Track forms automatically")', 'baza-helper' ) . '</strong>: ' . esc_html__( 'form_start and form_submit for any form (not search, login, comments or the cart); form_success, generate_lead and form_error from Contact Form 7, Elementor Forms, WPForms, Gravity Forms, Fluent Forms, Forminator, Formidable, HubSpot and Mailchimp for WP. generate_lead is Google\'s recommended event: mark it as a key event in GA4 (Admin > Events).', 'baza-helper' ) . '</li>'
			. '<li><strong>' . esc_html__( 'Your own events', 'baza-helper' ) . '</strong>: ' . esc_html__( 'add data-track-event="my_event" (and, if you like, data-track-id="header") to any button or link; or call ULPTracking.emit( \'my_event\', { id: \'header\' } ) from your script. An event name is lowercase letters, digits and underscores.', 'baza-helper' ) . '</li>'
			. '<li><strong>' . esc_html__( 'Always on', 'baza-helper' ) . '</strong>: ' . esc_html__( 'phone, e-mail and outside-link clicks on links with data-track-id, booking events, and scroll depth when it is switched on.', 'baza-helper' ) . '</li>'
			. '<li><strong>' . esc_html__( 'Check it', 'baza-helper' ) . '</strong>: ' . esc_html__( 'switch on the administrator-only event debugger: a click or a submit is shown in the window, with what each service would have received, and is not counted.', 'baza-helper' ) . '</li>'
			. '</ul></div>';
		$ai_prompt = "You are adding analytics event tracking to the HTML of a WordPress site that runs the Baza Helper plugin. The plugin already loads GA4 / GTM and sends events; it listens to HTML attributes. Change nothing else: no layout, text, classes or scripts.\n\n"
			. "ATTRIBUTES\n"
			. "- data-track-event=\"event_name\" on a button, link or block: a click on it sends that event. On <details> the event is sent when it opens; on <video> it sends video_start and video_complete.\n"
			. "- data-track-id=\"place\" (optional): where it is, for example header, footer, hero, pricing, sidebar. Use a short lowercase word.\n"
			. "- Phone (tel:), e-mail (mailto:) and outside links are tracked by themselves once they carry data-track-id.\n"
			. "- Forms are tracked by the plugin (form_start, form_submit, form_success, generate_lead, form_error): do not add attributes to form fields.\n"
			. "- In Elementor put the attribute in the element's Advanced > Attributes box as: data-track-event|event_name. In the block editor use Advanced > Additional HTML attributes. From a script: ULPTracking.emit( 'event_name', { id: 'place' } ).\n\n"
			. "NAMES\n"
			. "- An event name is lowercase letters, digits and underscores, at most 40 characters, starting with a letter. Verbs describe the action: click_call, click_email, click_whatsapp, click_telegram, click_viber, open_menu, open_faq, start_booking, select_package, add_extra, download_price, download_catalog, view_gallery, play_video, share_page, subscribe, request_callback.\n"
			. "- Keep Google's own names where they fit: generate_lead (a request was sent), sign_up, login, search, share, select_content, begin_checkout, add_to_cart, purchase. Never reuse a name for two different actions.\n"
			. "- Never put personal data (names, e-mails, phone numbers, order numbers) into event names or ids.\n\n"
			. "WHAT TO DO\n"
			. "1. Go through the pages and templates I give you and find every action worth knowing: calls to action, contact buttons, messenger links, price and brochure downloads, booking and order starts, menu and FAQ openings, video plays.\n"
			. "2. Add the attributes only where such an action is. One event per action; do not track decorative clicks.\n"
			. "3. Answer with a table: file or page, element, the attribute you added, and why. Then list the events I should mark as key events in GA4 (at least generate_lead).\n"
			. "4. Tell me how to check: turn on the administrator-only event debugger on the Analytics tab of Baza Helper, click the elements, and read the window (a click is shown, not sent).\n\n"
			. "Here is the markup or the list of pages:\n";
		echo '<div class="baza-helper-ui-card baza-helper-tracking-help"><h3>' . esc_html__( 'Track any action with tags', 'baza-helper' ) . '</h3>'
			. '<p class="description">' . esc_html__( 'You do not need a developer for every new goal: put a tag on the element and the plugin sends the event. Three steps: choose the action (a button, a link, a block), give it a name with lowercase letters and underscores, and add data-track-event="name" to it. Turn on the event debugger to see what is sent. The text below is written for an AI assistant: paste it with your page or its HTML and it adds the tags for you.', 'baza-helper' ) . '</p>'
			. '<pre><code>' . esc_html( '<a href="/pricing/" data-track-event="open_pricing" data-track-id="hero">Prices</a>' ) . '</code></pre>'
			. '<div class="baza-helper-codebox"><textarea id="baza-helper-tracking-prompt" class="large-text code" style="width:100%" rows="12" readonly aria-label="' . esc_attr__( 'Prompt for an AI assistant', 'baza-helper' ) . '">' . esc_textarea( $ai_prompt ) . '</textarea>'
			. '<button type="button" class="baza-helper-codebox-copy" data-baza-copy-from="#baza-helper-tracking-prompt" title="' . esc_attr__( 'Copy the prompt', 'baza-helper' ) . '" aria-label="' . esc_attr__( 'Copy the prompt', 'baza-helper' ) . '">' . wp_kses( baza_helper_ui_icon( 'copy' ), baza_helper_svg_allowed() ) . '</button></div></div>';
		$groups = array(
			__( 'General settings', 'baza-helper' ) => array(
				array( 'enabled', __( 'Enable tracking manager', 'baza-helper' ), 'checkbox' ),
				array( 'consent_required', __( 'Require consent before provider loading', 'baza-helper' ), 'checkbox' ),
				array( 'google_early', __( 'Load Google tags before consent (Consent Mode)', 'baza-helper' ), 'checkbox', array(), __( 'The Google tag (analytics and Ads) loads at once, but in the denied state of Google Consent Mode: it sets no cookies and identifies nobody until the visitor agrees, and sends only anonymous pings. Google Tag Assistant and the Ads conversion test then find the tags. When the visitor accepts, the tag starts to use cookies. Meta, Clarity and Tag Manager still wait for consent. Use it with the cookie banner on; where the law forbids even anonymous pings before consent, leave it off.', 'baza-helper' ) ),
				array( 'delay_load', __( 'Load analytics scripts after the first touch (or 4 seconds)', 'baza-helper' ), 'checkbox' ),
				array( 'delay_granted', __( 'Also wait when consent is given or not needed', 'baza-helper' ), 'checkbox', array(), __( 'The tags wait for the first touch (or 4 seconds) even when the visitor has agreed or no consent is needed, so the Google tag does not take a second of the phone\'s work out of the first load, which PageSpeed counts as Total Blocking Time. A visit that leaves within 4 seconds without a touch is then not counted. Switch off to count every visit at once.', 'baza-helper' ) ),
				array( 'idle_load', __( 'Load the tags when the page is idle', 'baza-helper' ), 'checkbox', array(), __( 'Tags that load at once (no waiting for a touch) still wait until the page has finished loading and the browser is idle, so they do not compete with the first paint and slow the page on phones. Cookies are set a moment later, still before the visitor does anything.', 'baza-helper' ) ),
				array( 'debug', __( 'Administrator-only event debugger', 'baza-helper' ), 'checkbox' ),
				array( 'scroll', __( 'Enable scroll-depth events', 'baza-helper' ), 'checkbox' ),
				array( 'forms', __( 'Track forms automatically (form_start, form_submit, form_success, generate_lead)', 'baza-helper' ), 'checkbox' ),
				array( 'attribution', __( 'Consent-based attribution (first touch: 30-day expiry)', 'baza-helper' ), 'checkbox' ),
				array(
					'delivery',
					__( 'Primary delivery mechanism', 'baza-helper' ),
					'select',
					array(
						'direct' => __( 'Direct providers', 'baza-helper' ),
						'gtm'    => __( 'GTM (direct GA4/Ads disabled)', 'baza-helper' ),
					),
				),
			),
			'Google Analytics 4'                   => array(
				array( 'ga4_enabled', __( 'Enable GA4', 'baza-helper' ), 'checkbox' ),
				array( 'ga4_id', __( 'GA4 Measurement ID (G-…)', 'baza-helper' ) ),
				array( 'enhanced', __( 'Enhanced measurement compatibility', 'baza-helper' ), 'checkbox' ),
			),
			'Google Tag Manager'                   => array(
				array( 'gtm_enabled', __( 'Enable GTM', 'baza-helper' ), 'checkbox' ),
				array( 'gtm_id', __( 'GTM Container ID (GTM-…)', 'baza-helper' ) ),
				array( 'ga4_in_gtm', __( 'GA4 is already deployed through GTM (disable direct GA4)', 'baza-helper' ), 'checkbox' ),
				array(
					'gtm_category',
					__( 'Consent category required by this GTM container', 'baza-helper' ),
					'select',
					array(
						'marketing' => __( 'marketing', 'baza-helper' ),
						'analytics' => __( 'analytics (only analytics tags)', 'baza-helper' ),
					),
				),
			),
			'Meta Pixel'                           => array( array( 'meta_enabled', __( 'Enable Meta Pixel', 'baza-helper' ), 'checkbox' ), array( 'meta_id', __( 'Meta Pixel ID', 'baza-helper' ) ) ),
			'Microsoft Clarity'                    => array( array( 'clarity_enabled', __( 'Enable Clarity', 'baza-helper' ), 'checkbox' ), array( 'clarity_id', __( 'Clarity Project ID', 'baza-helper' ) ) ),
			'Google Ads'                           => array(
				array( 'ads_id', __( 'Google Ads Conversion ID (AW-…)', 'baza-helper' ) ),
				array( 'ads_label', __( 'Google Ads Conversion Label', 'baza-helper' ) ),
				array( 'ads_events', __( 'Google Ads mapped events (comma separated)', 'baza-helper' ), 'events' ),
			),
		);
		foreach ( $groups as $heading => $fields ) {
			echo '<div class="baza-helper-ui-card"><h3>' . esc_html( $heading ) . '</h3><div class="baza-helper-ui-card-fields">';
			foreach ( $fields as $field ) {
				self::field( 'analytics', $field[0], $field[1], $field[2] ?? 'text', $field[3] ?? array() ); }
			if ( $heading === 'Meta Pixel' ) {
				echo '<div class="baza-helper-landing-admin-field baza-helper-field"><label for="baza-helper-landing-meta-events">' . esc_html__( 'Meta event mapping (JSON object)', 'baza-helper' ) . '</label><textarea id="baza-helper-landing-meta-events" name="baza_helper_landing_settings[analytics][meta_events_json]" rows="3">' . esc_textarea( json( $s['analytics']['meta_events'] ) ) . '</textarea><p class="description">' . esc_html__( 'Internal event > Lead, Contact, Schedule, Purchase, ViewContent, CompleteRegistration. Empty means no conversion mappings.', 'baza-helper' ) . '</p></div>';
			}
			echo '</div></div>';
		}
		echo '<p><a href="https://analytics.google.com/" target="_blank" rel="noopener">Google Analytics</a> | <a href="https://tagmanager.google.com/" target="_blank" rel="noopener">GTM</a> | <a href="https://search.google.com/search-console" target="_blank" rel="noopener">Search Console</a> | <a href="https://clarity.microsoft.com/" target="_blank" rel="noopener">Clarity</a></p><p class="description">' . esc_html__( 'No provider APIs are connected; this page reports configuration only, not traffic or revenue.', 'baza-helper' ) . '</p></section>';
		echo '<section id="baza-helper-landing-panel-cookies"><h2>' . esc_html__( 'Cookie banner', 'baza-helper' ) . '</h2><p>' . esc_html__( 'The small window visitors use to accept or refuse analytics and marketing. It appears only while the tracking manager is on and consent is required. After a choice it folds into a cookie icon that opens it again.', 'baza-helper' ) . '</p>';
		$cookie_cards = array(
			__( 'Behaviour', 'baza-helper' )         => array(
				array( 'enabled', __( 'Show the cookie banner', 'baza-helper' ), 'checkbox' ),
				array(
					'position',
					__( 'Corner of the screen', 'baza-helper' ),
					'select',
					array(
						'left'  => __( 'Bottom left', 'baza-helper' ),
						'right' => __( 'Bottom right', 'baza-helper' ),
					),
				),
				array(
					'start',
					__( 'First visit', 'baza-helper' ),
					'select',
					array(
						'open' => __( 'Show the window open', 'baza-helper' ),
						'icon' => __( 'Show only the cookie icon', 'baza-helper' ),
					),
				),
				array( 'privacy_url', __( 'Privacy policy link', 'baza-helper' ), 'url', array(), __( 'Leave empty to use the privacy page of WordPress.', 'baza-helper' ) ),
			),
			__( 'Cookie icon', 'baza-helper' )       => array(
				array(
					'icon_visibility',
					__( 'The icon that opens the window again', 'baza-helper' ),
					'select',
					array(
						'always' => __( 'Always show it while the window is closed (unless a rule below is filled in)', 'baza-helper' ),
						'rules'  => __( 'Show it by the rules below', 'baza-helper' ),
						'never'  => __( 'Never show it', 'baza-helper' ),
					),
					__( 'Filling in the scroll or section fields below turns the rules on by itself. The icon only appears while the window is closed. With "Never show it" a visitor can still change the choice from any link or button that has the attribute data-cookie-open.', 'baza-helper' ),
				),
				array( 'icon_after', __( 'Show it after the visitor has scrolled', 'baza-helper' ), 'number', array(), __( 'Rules only. 0 means no scroll condition.', 'baza-helper' ) ),
				array(
					'icon_after_unit',
					__( 'Scroll measured in', 'baza-helper' ),
					'select',
					array(
						'px'      => __( 'Pixels from the top', 'baza-helper' ),
						'percent' => __( 'Percent of the page', 'baza-helper' ),
					),
				),
				array( 'icon_show_sections', __( 'Show it only while one of these sections is on the screen', 'baza-helper' ), 'textarea', array(), __( 'Rules only. One CSS selector per line, such as #pricing or .site-footer. Empty means every part of the page.', 'baza-helper' ) ),
				array( 'icon_hide_sections', __( 'Hide it while one of these sections is on the screen', 'baza-helper' ), 'textarea', array(), __( 'Rules only. One CSS selector per line, such as .hero or #contact-form, where the icon would be in the way.', 'baza-helper' ) ),
				array( 'icon_hide_full', __( 'Hide it only when the section is fully on the screen', 'baza-helper' ), 'checkbox', array(), __( 'Off: the icon hides as soon as any part of the section shows. On: only when the whole section is in view (a section taller than the screen counts when it fills the screen).', 'baza-helper' ) ),
				array( 'icon_gap', __( 'Scroll gap (px)', 'baza-helper' ), 'number', array(), __( 'Rules only. A section counts as being on the screen only when it is this many pixels inside the top and the bottom edge, so the icon does not blink while a section just touches the edge. 0 means no gap.', 'baza-helper' ) ),
			),
			__( 'Default choices', 'baza-helper' )   => array(
				array( 'analytics_default', __( 'Analytics is switched on at first', 'baza-helper' ), 'checkbox', array(), __( 'Only sets the switch the visitor sees when the window opens: nothing is sent before they press a button. In the EU and the UK consent must be an active choice, so leave it off there.', 'baza-helper' ) ),
				array( 'analytics_first', __( 'Count visitors who have not chosen yet (analytics only)', 'baza-helper' ), 'checkbox', array(), __( 'Analytics counts from the first page, before the visitor presses anything in the window; pressing Reject switches it off at once, and Accept or Save keeps their choice. Marketing tools still wait for a click. Use it only where the law lets you count visitors before they agree (not in the EU or the UK).', 'baza-helper' ) ),
				array( 'marketing_first', __( 'Count visitors who have not chosen yet (marketing too)', 'baza-helper' ), 'checkbox', array(), __( 'Marketing tools (Meta Pixel, Google Ads) work from the first page as well, until the visitor presses Reject, and the marketing switch stands on in the window. Together with the analytics option above, everything is on at the first visit. Use it only where the law lets you do so (not in the EU or the UK).', 'baza-helper' ) ),
				array( 'marketing_default', __( 'Marketing is switched on at first', 'baza-helper' ), 'checkbox', array(), __( 'The same for marketing tools (Meta Pixel, Google Ads). Leave it off where consent rules apply.', 'baza-helper' ) ),
			),
			__( 'Size and spacing', 'baza-helper' )  => array(
				array( 'width', __( 'Window width (px)', 'baza-helper' ), 'number' ),
				array( 'padding', __( 'Inner padding (px)', 'baza-helper' ), 'number' ),
				array( 'offset', __( 'Distance from the screen edge (px)', 'baza-helper' ), 'number' ),
				array( 'radius', __( 'Corner radius (px)', 'baza-helper' ), 'number' ),
				array( 'font_size', __( 'Text size (px)', 'baza-helper' ), 'number' ),
			),
			__( 'Colors', 'baza-helper' )            => array(
				array( 'bg', __( 'Background', 'baza-helper' ), 'color', array(), __( 'Left empty, a color comes from the theme.', 'baza-helper' ) ),
				array( 'text', __( 'Text', 'baza-helper' ), 'color' ),
				array( 'muted', __( 'Secondary text', 'baza-helper' ), 'color' ),
				array( 'border', __( 'Border', 'baza-helper' ), 'color' ),
				array( 'accent', __( 'Main button', 'baza-helper' ), 'color' ),
				array( 'accent_text', __( 'Main button text', 'baza-helper' ), 'color' ),
			),
		);
		foreach ( $cookie_cards as $heading => $fields ) {
			echo '<div class="baza-helper-ui-card"><h3>' . esc_html( $heading ) . '</h3><div class="baza-helper-ui-card-fields">';
			foreach ( $fields as $field ) {
				self::field( 'cookie', $field[0], $field[1], $field[2] ?? 'text', $field[3] ?? array(), $field[4] ?? '' ); }
			echo '</div></div>';
		}
		// Texts: one block per language; the select only switches which block is visible (it posts nothing).
		$builtin = \BazaHelper\CookieBanner::builtin();
		$labels  = array(
			'title'     => __( 'Title', 'baza-helper' ),
			'text'      => __( 'Message', 'baza-helper' ),
			'necessary' => __( 'Necessary switch', 'baza-helper' ),
			'analytics' => __( 'Analytics switch', 'baza-helper' ),
			'marketing' => __( 'Marketing switch', 'baza-helper' ),
			'reject'    => __( 'Reject button', 'baza-helper' ),
			'save'      => __( 'Save button', 'baza-helper' ),
			'accept'    => __( 'Accept button', 'baza-helper' ),
			'privacy'   => __( 'Privacy link text', 'baza-helper' ),
			'icon'      => __( 'Icon label (for screen readers)', 'baza-helper' ),
		);
		$sets    = array( 'default' => __( 'All other languages', 'baza-helper' ) ) + \BazaHelper\CookieBanner::locales();
		echo '<div class="baza-helper-ui-card baza-helper-cookie-texts"><h3>' . esc_html__( 'Texts', 'baza-helper' ) . '</h3><div class="baza-helper-ui-card-fields">';
		echo '<div class="baza-helper-landing-admin-field baza-helper-field"><label for="baza-helper-cookie-lang">' . esc_html__( 'Language', 'baza-helper' ) . '</label><select class="baza-helper-field-input" id="baza-helper-cookie-lang" data-cookie-lang>';
		foreach ( $sets as $code => $label ) {
			echo '<option value="' . esc_attr( $code ) . '">' . esc_html( $label ) . '</option>'; }
		echo '</select><p class="description">' . esc_html__( 'Write the texts once per language. A language without its own text uses the set for all other languages, and an empty field uses the built-in wording, which the plugin already translates.', 'baza-helper' ) . '</p></div>';
		foreach ( $sets as $code => $label ) {
			$row = (array) ( $s['cookie']['texts'][ $code ] ?? array() );
			foreach ( $labels as $key => $text_label ) {
				$id = 'baza-helper-landing-cookie-' . $code . '-' . $key;
				echo '<div class="baza-helper-landing-admin-field baza-helper-field baza-helper-cookie-lang" data-cookie-locale="' . esc_attr( $code ) . '"' . ( 'default' === $code ? '' : ' hidden' ) . '><label for="' . esc_attr( $id ) . '">' . esc_html( $text_label ) . '</label>';
				$attrs = 'id="' . esc_attr( $id ) . '" name="baza_helper_landing_settings[cookie][texts][' . esc_attr( $code ) . '][' . esc_attr( $key ) . ']" placeholder="' . esc_attr( $builtin[ $key ] ) . '"';
				if ( 'text' === $key ) {
					echo wp_kses( '<textarea class="baza-helper-field-input" rows="3" ' . $attrs . '>' . esc_textarea( $row[ $key ] ?? '' ) . '</textarea>', baza_helper_allowed_html() );
				} else {
					echo wp_kses( '<input class="baza-helper-field-input" type="text" ' . $attrs . ' value="' . esc_attr( $row[ $key ] ?? '' ) . '">', baza_helper_allowed_html() );
				}
				echo '</div>';
			}
		}
		echo '</div></div></section>';
		echo '<section id="baza-helper-landing-panel-audit"><h2>' . esc_html__( 'SEO Audit', 'baza-helper' ) . '</h2><p>' . esc_html__( 'Checks of public HTML and desktop CSS visibility, without executing page scripts. No ranking score is calculated. JS-generated content still requires browser QA.', 'baza-helper' ) . '</p><button type="button" class="button" id="baza-helper-landing-run-audit">Run audit of saved page</button><div id="baza-helper-landing-audit-results" aria-live="polite"></div></section>';
		submit_button();
		echo '</form></div>';
	}
}
