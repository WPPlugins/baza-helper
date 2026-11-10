<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
$baza_helper_technical = \BazaHelper\Landing\TechnicalSEO::settings();
$baza_helper_owner     = \BazaHelper\Landing\TechnicalSEO::owner();
?>
<div class="baza-helper-landing-admin baza-helper-site-tools" data-site-tools-section="seo-technical" data-site-tools-action="baza_helper_technical_seo_save">
	<?php echo wp_kses( \BazaHelper\Environment::discouraged_notice(), baza_helper_allowed_html() ); ?>
	<?php
	if ( $baza_helper_owner ) :
		?>
		<div class="notice notice-warning inline"><p><?php /* translators: placeholder values (names, counts, URLs). */ echo esc_html( sprintf( __( '%s controls technical SEO. Theme robots and sitemap changes are skipped.', 'baza-helper' ), $baza_helper_owner ) ); ?></p></div><?php endif; ?>
	<?php
	if ( \BazaHelper\Landing\TechnicalSEO::physical_robots() ) :
		?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'A physical robots.txt exists. The web server serves it before WordPress; the theme will not overwrite it.', 'baza-helper' ); ?></p></div><?php endif; ?>
	<div class="baza-helper-ui-card"><h3><?php esc_html_e( 'Technical SEO ownership', 'baza-helper' ); ?></h3>
	<?php
	baza_helper_site_tool_field(
		'baza_helper_technical_seo',
		'ownership',
		__( 'Technical SEO owner', 'baza-helper' ),
		$baza_helper_technical['ownership'],
		'select',
		array(
			'auto'     => __( 'Automatic: theme or detected SEO plugin', 'baza-helper' ),
			'external' => __( 'Another SEO system', 'baza-helper' ),
		)
	);
	?>
	<p class="description"><?php esc_html_e( 'Page titles, descriptions, canonical URLs and indexing remain in the page SEO metabox.', 'baza-helper' ); ?></p></div>
	<div class="baza-helper-ui-card"><h3>robots.txt</h3><div class="baza-helper-fields">
	<?php
	baza_helper_site_tool_field( 'baza_helper_technical_seo', 'robots', __( 'Manage virtual robots.txt', 'baza-helper' ), $baza_helper_technical['robots'], 'checkbox', array(), __( 'WordPress builds robots.txt on the fly. Turn this on to add the paths below and the sitemap address to it. It has no effect while a real robots.txt file exists in the site folder.', 'baza-helper' ) );
	baza_helper_site_tool_field( 'baza_helper_technical_seo', 'disallow', __( 'Additional Disallow paths', 'baza-helper' ), $baza_helper_technical['disallow'], 'textarea', array(), __( 'One path per line, for example /private/. A path typed without the leading slash gets one. Core wp-admin protection and admin-ajax access are always kept.', 'baza-helper' ) );
	baza_helper_site_tool_field( 'baza_helper_technical_seo', 'allow', __( 'Additional Allow paths', 'baza-helper' ), $baza_helper_technical['allow'], 'textarea', array(), __( 'One path per line. Use it to allow a path inside a folder you blocked. Do not block CSS, JavaScript or images. robots.txt controls crawling, not indexing: use the page’s noindex for that.', 'baza-helper' ) );
	?>
	<div class="baza-helper-field">
		<label><?php esc_html_e( 'The file', 'baza-helper' ); ?></label>
		<div class="baza-helper-field-input">
			<a href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open robots.txt', 'baza-helper' ); ?></a>
			<p class="description"><?php echo \BazaHelper\Landing\TechnicalSEO::physical_robots() ? esc_html__( 'A real robots.txt file exists in the site folder. The web server serves it before WordPress runs, so the settings above do not change it. Edit or delete that file to use these settings.', 'baza-helper' ) : esc_html__( 'Changes appear here after saving. If an old version still shows, a cache (host, CDN or browser) is holding it.', 'baza-helper' ); ?></p>
		</div>
	</div></div></div>
	<div class="baza-helper-ui-card"><h3><?php esc_html_e( 'Article structured data', 'baza-helper' ); ?></h3><div class="baza-helper-fields">
	<?php baza_helper_site_tool_field( 'baza_helper_technical_seo', 'article_schema', __( 'Add structured data to every post', 'baza-helper' ), $baza_helper_technical['article_schema'], 'checkbox', array(), __( 'Prints a filled-in schema.org BlogPosting (headline, description, dates, author, picture, category, tags, language, publisher with the site logo) in the head of every single post, from the post itself. Nothing to fill in. It steps aside when Yoast, Rank Math, All in One SEO, SEOPress or The SEO Framework is active.', 'baza-helper' ) ); ?>
	</div></div>
	<div class="baza-helper-ui-card"><h3><?php esc_html_e( 'Social meta tags', 'baza-helper' ); ?></h3><div class="baza-helper-fields">
	<?php baza_helper_site_tool_field( 'baza_helper_technical_seo', 'social_meta', __( 'Add Open Graph and Twitter tags to every page', 'baza-helper' ), $baza_helper_technical['social_meta'], 'checkbox', array(), __( 'Title, description, address, site name, language and a picture for link previews, made from the page itself. The picture is the one chosen in the Page SEO box, else the featured image, else the first picture of the text, else the site logo or icon. Posts also get their dates, author, section and tags. Category, tag and other archive pages and the blog page get a canonical address. It steps aside when Yoast, Rank Math, All in One SEO, SEOPress or The SEO Framework is active, and never prints a tag twice on a page the Page SEO box already covers.', 'baza-helper' ) ); ?>
	</div></div>
	<div class="baza-helper-ui-card"><h3>sitemap.xml</h3><div class="baza-helper-fields">
	<?php
	baza_helper_site_tool_field( 'baza_helper_technical_seo', 'sitemap', __( 'Enable XML sitemap', 'baza-helper' ), $baza_helper_technical['sitemap'], 'checkbox' );
	if ( class_exists( '\BazaHelper\Sitemap' ) ) {
		baza_helper_site_tool_field( 'baza_helper_technical_seo', 'sitemap_own', __( 'Use the Baza Helper sitemap instead of WordPress\'s', 'baza-helper' ), $baza_helper_technical['sitemap_own'], 'checkbox', array(), __( 'Gives every page its real modification date and, if you want, its pictures and the links between its translations. It is served at /sitemap.xml and the WordPress one (wp-sitemap.xml) redirects there. Files are kept for twelve hours and made again when something changes.', 'baza-helper' ) );
		baza_helper_site_tool_field( 'baza_helper_technical_seo', 'sitemap_images', __( 'Add pictures to the sitemap', 'baza-helper' ), $baza_helper_technical['sitemap_images'], 'checkbox', array(), __( 'The featured picture and the first four pictures of the text, for every page. Only with the Baza Helper sitemap.', 'baza-helper' ) );
		baza_helper_site_tool_field( 'baza_helper_technical_seo', 'sitemap_hreflang', __( 'Link the translations (hreflang)', 'baza-helper' ), $baza_helper_technical['sitemap_hreflang'], 'checkbox', array(), __( 'On a site with more than one language every page names its translations, which tells search engines which version to show where. Only with the Baza Helper sitemap.', 'baza-helper' ) );
	}
	?>
	<fieldset><legend><?php esc_html_e( 'Post types in the sitemap', 'baza-helper' ); ?></legend>
	<?php
	foreach ( get_post_types( array( 'public' => true ), 'objects' )as$type ) :
		if ( $type->name === 'attachment' ) {
			continue;}
		?>
	<div class="baza-helper-field"><label for="baza-helper-sitemap-type-<?php echo esc_attr( $type->name ); ?>"><?php echo esc_html( $type->labels->name ); ?></label><div class="baza-helper-field-input"><input type="checkbox" id="baza-helper-sitemap-type-<?php echo esc_attr( $type->name ); ?>" name="baza_helper_technical_seo[post_types][]" value="<?php echo esc_attr( $type->name ); ?>"<?php checked( in_array( $type->name, $baza_helper_technical['post_types'], true ) ); ?>></div></div>
	<?php endforeach; ?></fieldset>
	<?php
	baza_helper_site_tool_field( 'baza_helper_technical_seo', 'users', __( 'Include author archives', 'baza-helper' ), $baza_helper_technical['users'], 'checkbox' );
	baza_helper_site_tool_field( 'baza_helper_technical_seo', 'taxonomies', __( 'Include public taxonomy archives', 'baza-helper' ), $baza_helper_technical['taxonomies'], 'checkbox' );
	?>
	</div><p class="description"><?php esc_html_e( 'WordPress generates paginated XML with real modification dates. Private, password-protected, noindex and noncanonical pages are excluded. Site visibility in Settings > Reading is respected. Unless the Baza Helper sitemap is on, sitemap.xml redirects to the WordPress sitemap index.', 'baza-helper' ); ?></p><a href="<?php echo esc_url( home_url( '/sitemap.xml' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open sitemap.xml', 'baza-helper' ); ?></a></div>
</div>
