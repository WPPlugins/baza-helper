<?php
namespace BazaHelper\Optimization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class Admin {
	public static function boot(): void {
		$methods = array( 'save', 'command', 'status' );
		foreach ( $methods as $method ) {
			add_action( 'wp_ajax_baza_helper_cache_' . $method, array( self::class, $method ) ); }
		add_action(
			'admin_enqueue_scripts',
			static function (): void {
				if ( sanitize_key( $_GET['page'] ?? '' ) !== 'baza-helper' ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked by the caller, or read-only navigation state.
					return; }
				\BazaHelper\Assets::script( 'optimization-admin' );
				\BazaHelper\Assets::script( 'browser-cache-admin' );
				\BazaHelper\Assets::script( 'advisor-admin' );
				\BazaHelper\Assets::script( 'performance-admin' );
				wp_localize_script(
					'baza-helper-optimization-admin',
					'bazaHelperCacheAdmin',
					array(
						'ajaxUrl'             => admin_url( 'admin-ajax.php' ),
						'nonce'               => wp_create_nonce( 'baza_helper_settings_save' ),
						'saved'               => __( 'Settings saved.', 'baza-helper' ),
						'copied'              => __( 'Copied to the clipboard.', 'baza-helper' ),
						'rulesRemoveConfirm'  => __( 'Remove the rules from the server configuration? Caching headers and rules this plugin added are taken out.', 'baza-helper' ),
						'advisor'             => array(
							'working'   => __( 'Reading the site…', 'baza-helper' ),
							'nothing'   => __( 'Nothing to turn on: the recommended switches are already on.', 'baza-helper' ),
							'turnOn'    => __( 'Turn on the selected', 'baza-helper' ),
							'on'        => __( 'Already on', 'baza-helper' ),
							'manual'    => __( 'Do it yourself', 'baza-helper' ),
							'theme'     => __( 'For the theme developer', 'baza-helper' ),
							'themeHint' => __( 'The plugin cannot fix these: they are in the code of the theme or of another plugin.', 'baza-helper' ),
							'copy'      => __( 'Copy the list', 'baza-helper' ),
							'copied'    => __( 'The list was copied.', 'baza-helper' ),
							'report'    => __( 'Includes the Lighthouse report of', 'baza-helper' ),
							'noReport'  => __( 'No Lighthouse report was imported yet: import one below for a fuller list.', 'baza-helper' ),
						),
						'performanceChecking' => __( 'Checking…', 'baza-helper' ),
						'performanceComplete' => __( 'Check complete', 'baza-helper' ),
						'perf'                => array(
							'WARNING' => __( 'Needs attention', 'baza-helper' ),
							'ERROR'   => __( 'Problem', 'baza-helper' ),
							'PASS'    => __( 'Good', 'baza-helper' ),
							'INFO'    => __( 'Note', 'baza-helper' ),
							'page'    => __( 'The page', 'baza-helper' ),
							'files'   => __( 'Scripts and styles', 'baza-helper' ),
							'name'    => __( 'Name', 'baza-helper' ),
							'file'    => __( 'File', 'baza-helper' ),
							'cache'   => __( 'Browser cache', 'baza-helper' ),
							'none'    => __( 'not cached', 'baza-helper' ),
							'unknown' => __( 'not checked', 'baza-helper' ),
							/* translators: %d: number of seconds. */
							'sec'     => __( '%d seconds', 'baza-helper' ),
							/* translators: %d: number of minutes. */
							'min'     => __( '%d minutes', 'baza-helper' ),
							/* translators: %d: number of hours. */
							'hour'    => __( '%d hours', 'baza-helper' ),
							/* translators: %d: number of days. */
							'day'     => __( '%d days', 'baza-helper' ),
							'summary' => __( 'Summary', 'baza-helper' ),
						),
						'bcDays'              => __( 'days', 'baza-helper' ),
						/* translators: 1: files that send a long cache lifetime, 2: files checked. */
						'bcOf'                => __( '%1$d of %2$d', 'baza-helper' ),
						'bcNoHeader'          => __( 'no Cache-Control', 'baza-helper' ),
						'error'               => __( 'Request failed.', 'baza-helper' ),
						'cacheOwner'          => __( 'Another page-cache owner is active. Theme page caching is bypassed:', 'baza-helper' ),
						'assetOwner'          => __( 'An asset optimizer is active. Theme asset optimization is bypassed.', 'baza-helper' ),
						'errors'              => __( 'Errors', 'baza-helper' ),
						/* translators: %d: number of errors. */
						'errorsCount'         => __( 'errors: %d', 'baza-helper' ),
						'expired'             => __( 'This page has been open for too long and cannot ask the server any more. Reload it to go on.', 'baza-helper' ),
						'warmDone'            => __( 'Cache warm-up complete.', 'baza-helper' ),
						'states'              => array(
							'ready'     => __( 'Ready', 'baza-helper' ),
							'running'   => __( 'Running', 'baza-helper' ),
							'complete'  => __( 'Complete', 'baza-helper' ),
							'cancelled' => __( 'Cancelled', 'baza-helper' ),
						),
					)
				);
			}
		);
	}
	private static function authorize(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		} check_ajax_referer( 'baza_helper_settings_save', 'nonce' ); }
	public static function data(): array {
		$job = (array) get_option( WARM_JOB, array() );
		unset( $job['urls'] );
		return array(
			'settings'       => Config::get(),
			'conflicts'      => Config::conflicts(),
			'asset_conflict' => Config::asset_conflict(),
			'storage'        => Storage::stats(),
			'job'            => $job,
			'cron_disabled'  => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
		);
	}
	public static function save(): void {
		self::authorize();
		$input  = isset( $_POST['baza_helper_cache_settings'] ) ? \BazaHelper\Request::post_array( 'baza_helper_cache_settings' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller, or read-only navigation state.
		$config = Config::sanitize( $input );
		// Direct HTML delivery is a Pro option (licence feature `direct-html-delivery`): without the licence it is never on.
		update_option( OPTION, $config, false );
		Rebuild::run( 'settings' );
		if ( ! $config['enabled'] ) {
			Warm::cancel(); }
		wp_send_json_success(
			array(
				'message' => __( 'Settings saved.', 'baza-helper' ),
				'status'  => self::data(),
			)
		);
	}
	public static function command(): void {
		self::authorize();
		$command = sanitize_key( $_POST['command'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller, or read-only navigation state.
		$message = '';
		if ( $command === 'purge' ) {
			Warm::cancel();
			Storage::purge(); } elseif ( $command === 'purge_assets' ) {
			Warm::cancel();
			self::clear_assets();
			$message = __( 'The CSS and JavaScript copies and the page cache are cleared. They are made again as pages are opened.', 'baza-helper' ); } elseif ( $command === 'warm' ) {
			$job = Warm::start();
			if ( is_wp_error( $job ) ) {
				wp_send_json_error( array( 'message' => $job->get_error_message() ), 400 ); }
			} elseif ( $command === 'cancel' ) {
				Warm::cancel(); } elseif ( $command === 'step' ) {
				Warm::step(); } else {
				wp_send_json_error( array( 'message' => __( 'Unknown cache command.', 'baza-helper' ) ), 400 ); }
				wp_send_json_success( array( 'status' => self::data(), 'message' => $message ) );
	}

	/**
	 * The merged CSS and JavaScript files, the font-display copies of stylesheets and, because the pages point at those files, the page cache.
	 * Everything is made again from the current files of the theme and plugins when the next page is opened.
	 */
	public static function clear_assets(): void {
		Combine::clear( 0 );
		if ( class_exists( '\\BazaHelper\\ImageFormats\\Styles' ) ) {
			$root = \BazaHelper\ImageFormats\Styles::root();
			if ( is_dir( $root ) && ! is_link( $root ) ) {
				foreach ( (array) glob( $root . '/font-*.css' ) as $copy ) {
					if ( is_file( $copy ) && ! is_link( $copy ) ) {
						wp_delete_file( $copy );
					}
				}
			}
		}
		Storage::purge();
	}
	public static function status(): void {
		self::authorize();
		wp_send_json_success( array( 'status' => self::data() ) ); }
	private static function field( string $key, string $label, string $type = 'checkbox', string $help = '', int $min = 0, int $max = 0 ): void {
		$config = Config::get();
		$id     = 'baza-helper-cache-' . $key;
		echo '<div class="baza-helper-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><div class="baza-helper-field-input">';
		if ( $type === 'textarea' ) {
			echo '<textarea id="' . esc_attr( $id ) . '" name="baza_helper_cache_settings[' . esc_attr( $key ) . ']" rows="5">' . esc_textarea( $config[ $key ] ) . '</textarea>'; } else {
			echo wp_kses( '<input id="' . esc_attr( $id ) . '" type="' . esc_attr( $type ) . '" name="baza_helper_cache_settings[' . esc_attr( $key ) . ']" value="' . esc_attr( $type === 'checkbox' ? '1' : (string) $config[ $key ] ) . '"' . ( $type === 'checkbox' ? checked( $config[ $key ], true, false ) : ' min="' . $min . '" max="' . $max . '" step="1"' ) . '>', baza_helper_allowed_html() ); }
			if ( $help ) {
				echo '<p class="description">' . esc_html( $help ) . '</p>';
			}
			// The manual font list is cut down by "Keep only the preload of the largest text's font": say so next to the list.
			if ( 'font_preloads' === $key && $config['font_preload_lcp_only'] && $config['lcp_preload'] ) {
				echo '<p class="description"><strong>' . esc_html__( 'Right now this list is ignored:', 'baza-helper' ) . '</strong> ' . esc_html__( '"Keep only the preload of the largest text\'s font" is on, so every font preload but the one for the largest text is taken out of the page, these URLs included. Turn that option off above to preload the fonts listed here.', 'baza-helper' ) . '</p>';
			}
			echo '</div></div>';
	}
	/** The "Remove unused CSS" card: the options of a licence that has the feature, else the way to the plans (the options and the scan are in the Pro build only). */
	private static function render_rucss(): void {
		echo '<div class="baza-helper-ui-card"><h3>' . esc_html__( 'Remove unused CSS', 'baza-helper' ) . '</h3>';
		if ( ! \BazaHelper\License::can( 'Remove unused CSS' ) ) {
			echo wp_kses_post( \BazaHelper\Modules::pro_stub( __( 'Remove unused CSS', 'baza-helper' ), __( 'Each stylesheet is replaced by a shorter copy made from what your pages really use. Nothing is removed until you press "Scan the site": it opens your pages one by one and asks them which rules they use. Scan again after changing the theme, a plugin or the design.', 'baza-helper' ), 'https://bazadevelopers.com/docs/baza-helper/remove-unused-css-a-shorter-copy-of-each-stylesheet-from-your-own-scan/' ) );
		} else {
		}
		echo '</div>';
	}
	private static function cache_card(): void {
		echo '<div class="baza-helper-ui-card baza-helper-queue-card" id="baza-helper-cache-card"><h3>' . esc_html__( 'Cache management', 'baza-helper' ) . '</h3><div class="baza-helper-queue-head"><p id="baza-helper-cache-warm-status" class="baza-helper-queue-state" role="status" aria-live="polite"></p><span id="baza-helper-cache-percent" class="baza-helper-queue-percent" aria-hidden="true">0%</span></div><progress id="baza-helper-cache-warm-progress" class="baza-helper-queue-bar" max="100" value="0"></progress><dl class="baza-helper-image-metrics"><div><dt>' . esc_html__( 'Cached pages', 'baza-helper' ) . '</dt><dd data-cache-metric="entries">0</dd></div><div><dt>' . esc_html__( 'Cache size (bytes)', 'baza-helper' ) . '</dt><dd data-cache-metric="bytes">0</dd></div><div><dt>' . esc_html__( 'Expired entries', 'baza-helper' ) . '</dt><dd data-cache-metric="expired">0</dd></div></dl><div class="baza-helper-image-actions">';
		foreach ( array(
			'purge'  => __( 'Clear page cache', 'baza-helper' ),
			'purge_assets' => __( 'Clear CSS and JS cache', 'baza-helper' ),
			'warm'   => __( 'Warm public pages', 'baza-helper' ),
			'cancel' => __( 'Stop warmup', 'baza-helper' ),
		) as $key => $label ) {
			echo '<button type="button" class="bbc-button" data-cache-command="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</button>'; }
		echo '</div><p class="description">' . esc_html__( 'Warmup requests up to 100 published pages in bounded WP-Cron batches. The cache skips personalized responses and does not alter wp-config.php, server rules or cache plugins.', 'baza-helper' ) . '</p><ul id="baza-helper-cache-errors"></ul></div>';
	}
	public static function render(): void {
		echo '<div class="baza-helper-landing-admin baza-helper-cache-manager"><p class="description">' . esc_html__( 'Technical optimization for public pages. SEO content and indexing remain in the page SEO metabox.', 'baza-helper' ) . '</p><div class="notice notice-warning inline" id="baza-helper-cache-conflict" hidden><p></p></div><div class="notice notice-warning inline" id="baza-helper-cache-cron-warning" hidden><p>' . esc_html__( 'WP-Cron is disabled. Warmup and cleanup require your server cron runner.', 'baza-helper' ) . '</p></div>';
		$panes = array(
			'overview' => __( 'Overview', 'baza-helper' ),
			'cache'    => __( 'Caching', 'baza-helper' ),
			'css'      => __( 'HTML and CSS', 'baza-helper' ),
			'js'       => __( 'JavaScript', 'baza-helper' ),
			'media'    => __( 'Images and fonts', 'baza-helper' ),
			'more'     => __( 'More', 'baza-helper' ),
		);
		// The page is long: the tabs (the same bar as the other tools) show one part at a time. All the fields stay in the one form, so Save keeps all of them.
		echo '<div data-panes="optimization"><div class="baza-helper-cr-bar"><div class="baza-helper-cr-tabs" role="tablist" aria-label="' . esc_attr__( 'Cache & Optimization sections', 'baza-helper' ) . '">';
		$first = true;
		foreach ( $panes as $key => $label ) {
			echo '<button type="button" role="tab" class="' . ( $first ? 'is-active' : '' ) . '" aria-selected="' . ( $first ? 'true' : 'false' ) . '" data-pane-tab="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</button>';
			$first = false;
		}
		echo '</div></div>';
		echo '<section class="baza-helper-pane" data-pane="overview">';
		self::cache_card();
		Advisor::render();
		Diagnostics::render();
		echo '<p class="description">' . esc_html__( 'No unsafe runtime JavaScript rewriting; CSS is removed only from a scan you start yourself, and merging files is opt-in and conservative. Brotli/Gzip and static-file browser caching belong to the web server or CDN.', 'baza-helper' ) . '</p>';
		echo '</section>';
		echo '<section class="baza-helper-pane" data-pane="cache" hidden>';
		echo '<div class="baza-helper-ui-card"><h3>' . esc_html__( 'Page cache', 'baza-helper' ) . '</h3><div class="baza-helper-fields">';
		self::field( 'enabled', __( 'Enable public page caching', 'baza-helper' ), 'checkbox', __( 'Only anonymous GET requests without cookies or query parameters are cached. Account, checkout and excluded paths bypass the cache.', 'baza-helper' ) );
		self::field( 'ttl', __( 'Cache lifetime (seconds)', 'baza-helper' ), 'number', __( 'Default: one hour. The cache is cleared when content changes; a short lifetime keeps booking data and security tokens fresh, a long one (up to a day) keeps the site fast for every visitor.', 'baza-helper' ), 60, 86400 );
		self::field( 'max_entries', __( 'Maximum cached pages', 'baza-helper' ), 'number', '', 10, 2000 );
		self::field( 'auto_purge', __( 'Clear cache when content or theme settings change', 'baza-helper' ) );
		self::field( 'excluded_paths', __( 'Excluded URL paths', 'baza-helper' ), 'textarea', __( 'One path per line, starting with /. Matching paths and their children bypass caching.', 'baza-helper' ) );
		self::field( 'cache_ignore_cookies', __( 'Cookies that do not stop page caching', 'baza-helper' ), 'textarea', __( 'A page that sets a cookie is not cached, because the cookie may belong to one visitor. List here the cookies that are only a visit mark or a counter (one name per line, a * at the end means a prefix). The page is cached without them. Never add a login, cart or session cookie (wordpress_logged_in, woocommerce_*, PHPSESSID).', 'baza-helper' ) );
		echo '</div></div>';
		BrowserCache::render();
		if ( \BazaHelper\License::can( 'Direct HTML delivery' ) ) {
		} else {
			echo '<div class="baza-helper-ui-card"><h3>' . esc_html__( 'Direct HTML delivery', 'baza-helper' ) . '</h3>' . wp_kses_post( \BazaHelper\Modules::pro_stub( __( 'Direct HTML delivery', 'baza-helper' ), __( 'The web server sends the saved copy of a page without starting WordPress: the page is ready in a few milliseconds.', 'baza-helper' ), 'https://bazadevelopers.com/docs/baza-helper/direct-html-delivery-serve-cached-pages-without-php/' ) ) . '</div>';
		}
		echo '</section>';
		echo '<section class="baza-helper-pane" data-pane="css" hidden>';
		echo '<div class="baza-helper-ui-card"><h3>' . esc_html__( 'HTML and CSS', 'baza-helper' ) . '</h3><div class="baza-helper-fields">';
		self::field( 'html_minify', __( 'Conservative HTML minification', 'baza-helper' ), 'checkbox', __( 'Removes comments, line breaks and indentation between tags. Preserves inline text spaces, scripts, JSON-LD, styles, SVG, pre and textarea.', 'baza-helper' ) );
		self::field( 'css_minify', __( 'Use compiled minified theme CSS', 'baza-helper' ) );
		self::field( 'combine_css', __( 'Combine local stylesheets into one file', 'baza-helper' ), 'checkbox', __( 'For visitors who are not logged in: stylesheets of this site that load one after another become one file, in the same order. Styles with inline code, other media types or @import stay separate. Test the pages after turning it on; cache plugins may do the same.', 'baza-helper' ) );
		self::field( 'inline_small_css', __( 'Print small stylesheets inline', 'baza-helper' ), 'checkbox', __( 'A stylesheet of 1 or 2 KB blocks the first paint like a big one and costs a request of its own. Local stylesheets of 32 KB or less (96 KB all together) that block the page are put into the page itself, in the same place, so the order of the styles does not change. Stylesheets that are loaded later, use @import or relative addresses, and anything that is not a file of this site stay as they are.', 'baza-helper' ) );
		// The drawings come from Elementor's own files: without Elementor the option has nothing to work with, so it is not shown.
		if ( defined( 'ELEMENTOR_ASSETS_PATH' ) ) {
			self::field( 'icon_fonts_svg', __( 'Replace icon fonts with inline SVG (Elementor)', 'baza-helper' ), 'checkbox', __( 'Font Awesome and Elementor icons (eicons) are fonts of 80 KB and more, often used for three icons. Every finished page is read: each icon becomes an inline SVG made of the drawings Elementor ships, and when nothing on the page needs an icon font any more, the font stylesheets, preloads and the Font Awesome 4 shim are left out of that page. A page with an icon that cannot be drawn this way (Font Awesome 4 names, sizes and spin classes, an icon font that the theme declares itself, a stylesheet rule that sets the font and the icon in different places) keeps its fonts as they are. Icons that a stylesheet draws with the font are redrawn as SVG masks. Check icons in accordions, lists and menus after turning it on.', 'baza-helper' ) );
		}
		echo '</div></div>';
		self::render_rucss();
		echo '</section>';
		echo '<section class="baza-helper-pane" data-pane="js" hidden>';
		echo '<div class="baza-helper-ui-card"><h3>' . esc_html__( 'JavaScript', 'baza-helper' ) . '</h3><div class="baza-helper-fields">';
		self::field( 'js_minify', __( 'Use compiled minified theme JavaScript', 'baza-helper' ) );
		self::field( 'defer_theme_js', __( 'Defer compatible theme scripts', 'baza-helper' ), 'checkbox', __( 'Uses WordPress dependency-aware loading. External provider scripts and booking plugin assets are preserved.', 'baza-helper' ) );
		if ( Config::booking_plugin_active() ) {
			self::field( 'defer_booking_js', __( 'Defer booking calendar scripts', 'baza-helper' ), 'checkbox', __( 'Loads the calendar scripts after the page is parsed, so they stop blocking the first paint. Scripts with an inline script after them stay as they are. Open the booking form and make a test booking after turning it on.', 'baza-helper' ) );
		}
		self::field( 'defer_all_js', __( 'Defer all scripts (jQuery and the theme included)', 'baza-helper' ), 'checkbox', __( 'Every script file is loaded after the page is parsed, so none holds the first paint back. WordPress keeps the order of scripts that need each other; a script with inline code printed after it, and visitors who are logged in, are left as they are, and if the page runs inline code that calls jQuery by itself, jQuery is kept first. Test the forms, menus and sliders after turning it on.', 'baza-helper' ) );
		self::field( 'defer_all_exclude', __( 'Scripts kept as they are when deferring all', 'baza-helper' ), 'textarea', __( 'One WordPress handle per line. Use it for a script the first screen waits for (a theme script that shows or animates the first screen): it stays in the head as before, everything else is still deferred.', 'baza-helper' ) );
		self::field( 'delay_js', __( 'Delay jQuery and Elementor scripts until the first touch', 'baza-helper' ), 'checkbox', __( 'The page builder\'s scripts run for hundreds of milliseconds on a phone before the visitor has done anything, which PageSpeed reports as Total Blocking Time. They stay in the page but wait: they run, in their original order, on the first touch, scroll, key press or mouse move, or a few seconds after the page has loaded. The first click on a tab title is repeated once they are ready, and elements that wait for Elementor\'s entrance animation are shown at once. Not applied to logged-in visitors, the admin and previews. Open the home page and try menus, tabs, accordions, sliders and forms after turning it on, and list in the next field what must not wait.', 'baza-helper' ) );
		self::field( 'delay_analytics', __( 'Delay Google Tag Manager and Google Analytics until the first touch', 'baza-helper' ), 'checkbox', __( 'The Google tag costs one to two seconds of main-thread work on a phone, and PageSpeed reports it as the largest item of "Too much work on the main thread". The script stays in the page but loads on the first touch, scroll, key press or mouse move, or four seconds after the page has loaded; what the page sends to the data layer before that is kept and counted when it loads. Not applied to logged-in visitors, the admin and previews. A visit that leaves within those seconds without touching anything is not counted.', 'baza-helper' ) );
		self::field( 'delay_js_exclude', __( 'Scripts that must not wait', 'baza-helper' ), 'textarea', __( 'One part of a script address or one WordPress handle per line, for example /elementor/assets/js/frontend.min.js. A script that matches stays where it is. jQuery and Elementor are delayed together, in order: leave one of them out only if you know it does not need the other.', 'baza-helper' ) );
		self::field( 'captcha_where_needed', __( 'Load reCAPTCHA, hCaptcha and Turnstile only where a form is', 'baza-helper' ), 'checkbox', __( 'A plugin prints the captcha script on every page, and it costs about 350 KB and 200 ms of main-thread work on a phone. With this option a page keeps it only when it holds a captcha widget or a form (a search form and the add-to-cart form do not count), and on the login, registration, cart, checkout and account pages. Pages without a form get no captcha script. Open a page with a form and one without, and send a form, after turning it on.', 'baza-helper' ) );
		self::field( 'captcha_keep', __( 'Pages that always keep the captcha', 'baza-helper' ), 'textarea', __( 'One part of a page address per line, for example /contact/ or /booking/. Use it for a page where the captcha is added by a script after the page has loaded (a popup form).', 'baza-helper' ) );
		self::field( 'defer_builder_js', __( 'Defer Elementor and add-on scripts', 'baza-helper' ), 'checkbox', __( 'Loads the scripts of Elementor and its add-ons after the page is parsed, so they stop sitting in the critical request chain that PageSpeed shows under "Network dependency tree". They are found by the plugin folder they live in, so new add-ons are covered. jQuery, scripts that have inline code after them and the editor are left alone. Test sliders, counters, menus, popups and forms after turning it on.', 'baza-helper' ) );
		self::field( 'defer_js_handles', __( 'Additional script handles to defer', 'baza-helper' ), 'textarea', __( 'One WordPress handle per line. Native dependency rules remain authoritative. Test navigation and forms after changing this list.', 'baza-helper' ) );
		self::field( 'drop_jquery_migrate', __( 'Do not load jQuery Migrate on the public site', 'baza-helper' ), 'checkbox', __( 'jQuery Migrate only serves old scripts that use methods removed in jQuery 3. Modern themes and builders do not need it, and it saves a request of about 10 KB. The admin, the login page and builder previews keep it. After turning it on, open the home page, forms, menus and sliders and check the browser console for errors; old plugins are the usual exception.', 'baza-helper' ) );
		self::field( 'native_paste', __( 'Allow native paste in frontend fields', 'baza-helper' ), 'checkbox', __( 'Stops paste-blocking handlers without reading clipboard data. Verify third-party form masks.', 'baza-helper' ) );
		echo '</div></div>';
		echo '</section>';
		echo '<section class="baza-helper-pane" data-pane="media" hidden>';
		echo '<div class="baza-helper-ui-card"><h3>' . esc_html__( 'Images and video', 'baza-helper' ) . '</h3><div class="baza-helper-fields">';
		self::field( 'image_dimensions', __( 'Fill missing local image dimensions', 'baza-helper' ), 'checkbox', __( 'Adds dimensions only when both are absent. Existing editor values and image alt text are preserved.', 'baza-helper' ) );
		self::field( 'lazy_images', __( 'Lazy-load unconfigured images after the first three', 'baza-helper' ), 'checkbox', __( 'Explicit loading and high-priority images are preserved. Verify the first screen at all sizes.', 'baza-helper' ) );
		self::field( 'lcp_preload', __( 'Preload the largest picture of each page', 'baza-helper' ), 'checkbox', __( 'The visitor\'s browser reports which picture it painted as the largest one (an image, a section background, a slide); after two visits agree, the page head gets a high-priority preload for it, separately for phones and larger screens. This fixes the PageSpeed notes "LCP request discovery" and "fetchpriority=high" for any builder. Pages and the cache are refreshed by themselves; saving a page forgets what was learned for it.', 'baza-helper' ) );
		self::field( 'protect_lcp', __( 'Keep initially visible content static for LCP', 'baza-helper' ), 'checkbox', __( 'Below-fold widget animations remain available. The first screen is not held behind an entrance animation.', 'baza-helper' ) );
		self::field( 'lazy_video', __( 'Start autoplay videos after the page has loaded', 'baza-helper' ), 'checkbox', __( 'A background video that starts by itself (a hero loop of many megabytes) is not downloaded while the page loads: it starts once the page is ready and the video is on the screen, and stays on its poster on a slow connection or with Data Saver. Give such a video a poster image. Videos the visitor starts by hand load only their first frame.', 'baza-helper' ) );
		self::field( 'iframe_facade', __( 'Load embedded YouTube videos on click', 'baza-helper' ), 'checkbox', __( 'An embedded video shows its picture and a play button; the player (hundreds of kilobytes of script) loads when the visitor clicks. The picture comes from YouTube (i.ytimg.com), the player from youtube.com only after the click. Embeds that start by themselves are left as they are; add data-baza-no-facade to one that must stay.', 'baza-helper' ) );
		self::field( 'video_phone_poster', __( 'On phones, keep the poster until the visitor presses play', 'baza-helper' ), 'checkbox', __( 'Works with the option above. A phone does not download the video by itself (many megabytes on mobile data): it shows the poster, and the video loads when the visitor presses the play button or the video. Computers still start it after the page has loaded.', 'baza-helper' ) );
		echo '</div></div>';
		echo '<div class="baza-helper-ui-card"><h3>' . esc_html__( 'Fonts', 'baza-helper' ) . '</h3><div class="baza-helper-fields">';
		self::field( 'font_display_swap', __( 'Use font-display swap for local stylesheets', 'baza-helper' ), 'checkbox', __( 'Creates a hashed CSS copy in the CSS cache. Provider files and relative asset paths are preserved.', 'baza-helper' ) );
		self::field( 'font_preload_auto', __( 'Preload the font of the largest text automatically', 'baza-helper' ), 'checkbox', __( 'Visitors\' browsers report which font the largest text of a page (its LCP) is set in; after two visits agree, that one font file gets a preload, and no other. Needs the Critical CSS (the font is matched with its @font-face rules) and "Preload the largest picture of each page". A font nobody proved the LCP needs is never preloaded, because every preloaded file competes with the stylesheet.', 'baza-helper' ) );
		self::field( 'font_preload_lcp_only', __( 'Keep only the preload of the largest text\'s font', 'baza-helper' ), 'checkbox', __( 'Every other font preload on the page, whoever printed it (the theme, a builder, the list below), is taken out. A preloaded font is fetched at high priority and competes with the stylesheet the first screen waits for: on the measured site four preloads moved the largest text from 3.7 s to 6 s on a slow phone. The font of the largest text is found by visitors\' browsers (needs the largest-picture learning to be on).', 'baza-helper' ) );
		self::field( 'font_preload_max', __( 'Most fonts to preload automatically', 'baza-helper' ), 'number', __( 'From 1 to 5. Every preloaded font is downloaded even when the page does not use it, so keep it low.', 'baza-helper' ), 1, 5 );
		self::field( 'font_preloads', __( 'Preload important font URLs', 'baza-helper' ), 'textarea', __( 'Up to five WOFF2, WOFF, TTF or OTF URLs. Preload only fonts used above the fold.', 'baza-helper' ) );
		echo '</div></div>';
		echo '</section>';
		echo '<section class="baza-helper-pane" data-pane="more" hidden>';
		echo '<div class="baza-helper-ui-card"><h3>' . esc_html__( 'Page tidy-up', 'baza-helper' ) . '</h3><div class="baza-helper-fields">';
		self::field( 'aria_fix', __( 'Repair accessibility markup automatically', 'baza-helper' ), 'checkbox', __( 'Fixes what PageSpeed reports as accessibility errors, for any builder: links, buttons and selects with no name get an aria-label from where they go or from their class and icon (menu, search, close, cart, social networks), the viewport no longer forbids zooming, list items that a carousel moved out of their list are marked as plain blocks, a page with no main landmark gets one on its content area, and aria-valuenow and similar attributes are removed from elements whose role cannot use them (Elementor progress bars). Nothing that already has a name or role is changed.', 'baza-helper' ) );
		self::field( 'meta_description', __( 'Add a meta description to pages that have none', 'baza-helper' ), 'checkbox', __( 'Only when the finished page has no description at all (no SEO plugin, no description set): taken from the excerpt or the text of the page, the site tagline on the home page, the description of a category. A description you or an SEO plugin set is never replaced.', 'baza-helper' ) );
		self::field( 'disable_emoji', __( 'Turn off WordPress emoji', 'baza-helper' ), 'checkbox', __( 'Leaves out WordPress\'s emoji script, styles and the connection hint to its emoji server on the site, in the admin, the editor, feeds and e-mail. Browsers draw emoji themselves, so typed emoji keep working. Remove any snippet that does the same, so it is not done twice.', 'baza-helper' ) );
		echo '</div></div>';
		echo '</section>';
		echo '</div>';
		echo '</div>';
	}
}
