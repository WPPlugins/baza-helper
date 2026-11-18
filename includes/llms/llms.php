<?php
/**
 * llms.txt and llms-full.txt: a short, clean map of the site for AI assistants (the llms.txt convention: the name of the site, a one-paragraph summary,
 * then sections of `- [Title](address): what is on the page`), and the same pages with their full text.
 *
 * Both files are virtual (no file is written): `/llms.txt` and `/llms-full.txt` (and `/{language}/llms.txt` on a multilingual site). They are made from the
 * site's own content: the home page, the pages of the main menu, and the chosen post types (a limited number of the newest or first). The owner can hide an
 * entry, change its title and description, add links of his own and free text. The addresses and titles of the entries are remembered; when a page of
 * the list is deleted, hidden from the public, gets another address or another title, or when a new important page appears, the tool says the file needs
 * fixing (the tool tab, the admin bar) and the changed entry is marked, with a button that accepts the change.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

use BazaHelper\Translate\Content;

defined( 'ABSPATH' ) || exit;

final class Llms {

	public const OPTION = 'baza_helper_llms';
	public const SEEN   = 'baza_helper_llms_seen';

	private const ENTRY_TEXT = 6000;
	private const FULL_TEXT  = 600000;

	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'serve' ), -29 );
		add_action( 'wp_ajax_baza_helper_llms_save', array( self::class, 'ajax_save' ) );
		add_action( 'wp_ajax_baza_helper_llms_fix', array( self::class, 'ajax_fix' ) );
		// Whatever changes the list or the pages in it drops the made file; a file on disk (the "static" option) is written again.
		foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'wp_update_nav_menu', 'update_option_page_on_front', 'update_option_blogname', 'update_option_blogdescription') as $hook ) {
			add_action( $hook, array( self::class, 'invalidate' ) );
		}
		// Saving this tool writes the real files at once: a timer of the site (WP-Cron) may not run for hours on a quiet site or when the host runs it
		// from a system job, and the owner would look at a file without the text he has just saved.
		add_action( 'update_option_' . self::OPTION, array( self::class, 'saved' ) );
		add_action( 'add_option_' . self::OPTION, array( self::class, 'saved' ) );
	}

	// -- Cache and files --------------------------------------------------------------------------------------------------

	private const CACHE = 'baza_helper_llms_cache';
	private const FILES = 'baza_helper_llms_files';
	private const WROTE = 'baza_helper_llms_wrote';

	public static function saved(): void {
		delete_option( self::CACHE );
		if ( self::settings()['static'] ) {
			self::write_files();
		} else {
			self::remove_files();
		}
	}

	/** Drops the made files; with the "static" option the two real files in the site folder are written again. */
	public static function invalidate(): void {
		if ( did_action( 'baza_helper_llms_invalidate' ) > 20 ) {
			return;
		}
		do_action( 'baza_helper_llms_invalidate' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Our own prefix.
		delete_option( self::CACHE );
		if ( self::settings()['static'] ) {
			if ( ! wp_next_scheduled( 'baza_helper_llms_write' ) ) {
				wp_schedule_single_event( time() + 15, 'baza_helper_llms_write' );
			}
		} else {
			self::remove_files();
		}
	}

	/** The text of one file, made at most once until something changes. */
	private static function cached( bool $full, string $lang ): string {
		$cache = get_option( self::CACHE, array() );
		$key   = ( $full ? 'full' : 'short' ) . '|' . $lang;
		if ( is_array( $cache ) && isset( $cache[ $key ] ) && is_string( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}
		$body = $full ? self::full_text( $lang ) : self::text( $lang );
		$cache = is_array( $cache ) ? array_slice( $cache, -7, null, true ) : array();
		$cache[ $key ] = $body;
		update_option( self::CACHE, $cache, false );
		return $body;
	}

	/** Writes llms.txt and llms-full.txt (the default language) into the site folder so the web server hands them out without PHP. */
	public static function write_files(): bool {
		if ( ! self::settings()['static'] || '0' === (string) get_option( 'blog_public' ) ) {
			return false;
		}
		$known = (array) get_option( self::FILES, array() );
		$lang  = self::default_lang();
		$ok    = true;
		foreach ( array( 'llms.txt' => false, 'llms-full.txt' => true ) as $name => $full ) {
			$path = ABSPATH . $name;
			// A file the owner made by hand is never overwritten: only a file this tool wrote (its hash is remembered) is replaced.
			if ( file_exists( $path ) && ( ! isset( $known[ $name ] ) || md5_file( $path ) !== $known[ $name ] ) ) {
				$ok = false;
				continue;
			}
			$body = $full ? self::full_text( $lang ) : self::text( $lang );
			if ( ! is_writable( dirname( $path ) ) || false === file_put_contents( $path, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- A plain file for the web server.
				$ok = false;
				continue;
			}
			$known[ $name ] = md5( $body );
		}
		update_option( self::FILES, $known, false );
		update_option( self::WROTE, array( 'time' => time(), 'ok' => $ok ), false );
		return $ok;
	}

	/** Deletes the files this tool wrote (never a file made by hand). */
	public static function remove_files(): void {
		$known = (array) get_option( self::FILES, array() );
		foreach ( $known as $name => $hash ) {
			$path = ABSPATH . $name;
			if ( in_array( $name, array( 'llms.txt', 'llms-full.txt' ), true ) && file_exists( $path ) && md5_file( $path ) === $hash ) {
				wp_delete_file( $path );
			}
		}
		delete_option( self::FILES );
	}

	/** @return array{time:int,ok:bool} When the real files were written last and whether both were. */
	public static function last_write(): array {
		$w = get_option( self::WROTE, array() );
		return array( 'time' => (int) ( is_array( $w ) ? ( $w['time'] ?? 0 ) : 0 ), 'ok' => ! empty( $w['ok'] ) );
	}

	/** @return array{llms.txt:string,llms-full.txt:string} What is on disk now: 'ours', 'other' (made by hand) or ''. */
	public static function file_state(): array {
		$known = (array) get_option( self::FILES, array() );
		$out   = array();
		foreach ( array( 'llms.txt', 'llms-full.txt' ) as $name ) {
			$path        = ABSPATH . $name;
			$out[ $name ] = ! file_exists( $path ) ? '' : ( isset( $known[ $name ] ) && md5_file( $path ) === $known[ $name ] ? 'ours' : 'other' );
		}
		return $out;
	}

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'post_types' => array( 'page', 'post' ),
			'per_type'   => 20,
			'menu'       => 1,
			'exclude'    => '',
			'summary'    => '',
			'notes'      => '',
			'custom'     => '',
			'skip'       => '',
			'post_limit' => 0,
			'order'      => "Products\nPricing\nQuick facts\nServices",
			'guides'     => '',
			'geo'        => '',
			'facts'      => '',
			'static'     => 0,
			'overrides'  => array(),
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * @param mixed $input Posted settings.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$types = array_keys( self::post_types() );
		$out   = self::defaults();

		$out['post_types'] = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $input['post_types'] ?? array() ) ), $types ) );
		$out['per_type']   = max( 1, min( 200, (int) ( $input['per_type'] ?? 20 ) ) );
		$out['menu']       = empty( $input['menu'] ) ? 0 : 1;
		$out['exclude']    = implode( ',', array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) ( $input['exclude'] ?? '' ) ) ?: array() ) ) );
		$out['summary']    = sanitize_textarea_field( (string) ( $input['summary'] ?? '' ) );
		$out['notes']      = sanitize_textarea_field( (string) ( $input['notes'] ?? '' ) );
		$out['custom']     = sanitize_textarea_field( (string) ( $input['custom'] ?? '' ) );
		$out['skip']       = sanitize_textarea_field( (string) ( $input['skip'] ?? '' ) );
		$out['post_limit'] = max( 0, min( 200, (int) ( $input['post_limit'] ?? 0 ) ) );
		$out['order']      = array_key_exists( 'order', $input ) ? sanitize_textarea_field( (string) $input['order'] ) : self::defaults()['order'];
		$out['guides']     = sanitize_textarea_field( (string) ( $input['guides'] ?? '' ) );
		$out['geo']        = sanitize_textarea_field( (string) ( $input['geo'] ?? '' ) );
		$out['facts']      = sanitize_textarea_field( (string) ( $input['facts'] ?? '' ) );
		$out['static']     = empty( $input['static'] ) ? 0 : 1;
		foreach ( (array) ( $input['overrides'] ?? array() ) as $id => $row ) {
			$id = absint( $id );
			if ( ! $id || ! is_array( $row ) ) {
				continue;
			}
			$item = array(
				'title' => sanitize_text_field( (string) ( $row['title'] ?? '' ) ),
				'desc'  => sanitize_text_field( (string) ( $row['desc'] ?? '' ) ),
				'hide'  => empty( $row['hide'] ) ? 0 : 1,
			);
			if ( '' !== $item['title'] || '' !== $item['desc'] || $item['hide'] ) {
				$out['overrides'][ $id ] = $item;
			}
		}
		return $out;
	}

	/** @return array<string,\WP_Post_Type> Public post types, without attachments. */
	public static function post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	public static function url( bool $full = false, string $lang = '' ): string {
		$default = self::default_lang();
		$prefix  = '' !== $lang && $lang !== $default ? $lang . '/' : '';
		return home_url( '/' . $prefix . ( $full ? 'llms-full.txt' : 'llms.txt' ) );
	}

	private static function default_lang(): string {
		return Content::is_multilingual() && method_exists( Content::class, 'default_language' ) ? (string) Content::default_language() : '';
	}

	// -- The entries --------------------------------------------------------------------------------------------------

	/**
	 * The pages that go into the file, before the owner's own links: id, address, title, description, section.
	 *
	 * @return array<int,array{id:int,url:string,title:string,desc:string,section:string,hidden:bool}>
	 */
	public static function auto_entries( string $lang = '' ): array {
		$s       = self::settings();
		$skip    = array_map( 'absint', preg_split( '/[\s,]+/', (string) $s['exclude'] ) ?: array() );
		$ids     = array();
		$entries = array();
		$add     = static function ( int $id, string $section ) use ( &$ids, &$entries, $skip, $s, $lang ): void {
			$post = get_post( $id );
			if ( ! $post || isset( $ids[ $id ] ) || in_array( $id, $skip, true ) || 'publish' !== $post->post_status || ! empty( $post->post_password ) ) {
				return;
			}
			if ( '' !== $lang && Content::is_multilingual() && Content::post_language( $id ) !== $lang ) {
				return;
			}
			if ( ! self::listable( $post ) || self::skipped( $post ) ) {
				return;
			}
			$ids[ $id ] = true;
			$over       = $s['overrides'][ $id ] ?? array();
			$title      = trim( wp_strip_all_tags( get_the_title( $post ) ) );
			$desc       = trim( wp_strip_all_tags( has_excerpt( $post ) ? get_the_excerpt( $post ) : '' ) );
			$entries[]  = array(
				'id'      => $id,
				'url'     => (string) get_permalink( $post ),
				'title'   => '' !== ( $over['title'] ?? '' ) ? (string) $over['title'] : $title,
				'desc'    => '' !== ( $over['desc'] ?? '' ) ? (string) $over['desc'] : mb_substr( $desc, 0, 200 ),
				'section' => $section,
				'hidden'  => ! empty( $over['hide'] ),
				'auto'    => $title . '|' . $desc,
			);
		};
		$front = (int) get_option( 'page_on_front' );
		if ( $front ) {
			$add( $front, __( 'Main pages', 'baza-helper' ) );
		}
		if ( ! empty( $s['menu'] ) ) {
			$locations = (array) get_nav_menu_locations();
			$menu_id   = (int) ( reset( $locations ) ?: 0 );
			foreach ( $menu_id ? (array) wp_get_nav_menu_items( $menu_id ) : array() as $item ) {
				if ( 'post_type' === $item->type && ! (int) $item->menu_item_parent ) {
					$add( (int) $item->object_id, __( 'Main pages', 'baza-helper' ) );
				}
			}
		}
		$types = self::post_types();
		foreach ( (array) $s['post_types'] as $type ) {
			if ( ! isset( $types[ $type ] ) ) {
				continue;
			}
			$query = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'posts_per_page' => (int) $s['per_type'] * ( Content::is_multilingual() ? 4 : 1 ),
					'orderby'        => is_post_type_hierarchical( $type ) ? array( 'menu_order' => 'ASC', 'title' => 'ASC' ) : 'date',
					'order'          => is_post_type_hierarchical( $type ) ? 'ASC' : 'DESC',
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$count = 0;
			$limit = 'post' === $type && (int) $s['post_limit'] > 0 ? (int) $s['post_limit'] : (int) $s['per_type'];
			foreach ( $query as $id ) {
				$before = count( $entries );
				$add( (int) $id, (string) $types[ $type ]->labels->name );
				if ( count( $entries ) > $before && ++$count >= $limit ) {
					break;
				}
			}
		}
		return $entries;
	}

	/**
	 * Whether a page is kept out of both files by the owner's rules ("Leave out" field; one rule per line or separated by commas): an ID, "cat:slug" or
	 * "tag:slug" (a category or a tag), "term:taxonomy:slug" (any taxonomy), or a piece of the address ("-vs-", "alternative", "/news/"). Nothing is left
	 * out until a rule is written. The rules apply to the pages the tool picks itself, not to the links typed by hand.
	 */
	public static function skipped( \WP_Post $post ): bool {
		$rules = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) self::settings()['skip'] ) ?: array() ) );
		if ( ! $rules ) {
			return false;
		}
		$path = strtolower( (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_PATH ) );
		foreach ( $rules as $rule ) {
			$low = strtolower( $rule );
			if ( ctype_digit( $rule ) ) {
				$hit = (int) $rule === (int) $post->ID;
			} elseif ( 0 === strpos( $low, 'cat:' ) ) {
				$hit = has_term( substr( $rule, 4 ), 'category', $post );
			} elseif ( 0 === strpos( $low, 'tag:' ) ) {
				$hit = has_term( substr( $rule, 4 ), 'post_tag', $post );
			} elseif ( 0 === strpos( $low, 'term:' ) && 2 === substr_count( $rule, ':' ) ) {
				list( , $tax, $slug ) = explode( ':', $rule );
				$hit                  = taxonomy_exists( $tax ) && has_term( $slug, $tax, $post );
			} else {
				$hit = false !== strpos( $path, $low );
			}
			if ( $hit ) {
				return true;
			}
		}
		return false;
	}

	/** The owner's own links: "Title | https://address | description", one per line. @return array<int,array{url:string,title:string,desc:string}> */
	public static function custom_entries( string $key = 'custom' ): array {
		$out     = array();
		$section = '';
		foreach ( preg_split( '/\R/', (string) ( self::settings()[ $key ] ?? '' ) ) ?: array() as $line ) {
			// A line "## Pricing" starts a section of its own; the links under it belong there.
			if ( preg_match( '/^\s*##\s+(.+?)\s*$/', $line, $m ) ) {
				$section = $m[1];
				continue;
			}
			$part = array_map( 'trim', explode( '|', $line, 3 ) );
			$raw  = $part[1] ?? '';
			// A short address ("/geo-vs-seo/") is taken from the home address of the site.
			if ( 0 === strpos( $raw, '/' ) && 0 !== strpos( $raw, '//' ) ) {
				$raw = home_url( $raw );
			}
			$url = esc_url_raw( $raw );
			if ( '' !== ( $part[0] ?? '' ) && '' !== $url && self::listable_url( $url ) ) {
				$out[] = array( 'title' => $part[0], 'url' => $url, 'desc' => $part[2] ?? '', 'section' => $section );
			}
		}
		return $out;
	}

	/** The lines of the "Quick facts" text, each as a list item. @return array<int,string> */
	public static function facts(): array {
		$out = array();
		foreach ( preg_split( '/\R/', (string) self::settings()['facts'] ) ?: array() as $line ) {
			$line = trim( (string) preg_replace( '/^[-*]\s+/', '', trim( $line ) ) );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * Whether a page may go into the file: it is public, not asked to stay out of search (noindex of this plugin, Yoast, Rank Math, SEOPress), not
	 * moved by a redirect and not a "thank you" page. A site can change the answer with the filter.
	 */
	public static function listable( \WP_Post $post ): bool {
		static $noindex = null;
		if ( null === $noindex ) {
			$noindex = class_exists( '\\BazaHelper\\Landing\\TechnicalSEO' ) ? array_map( 'intval', (array) \BazaHelper\Landing\TechnicalSEO::noindex_ids() ) : array();
		}
		$id = (int) $post->ID;
		$ok = 'publish' === $post->post_status && empty( $post->post_password ) && ! in_array( $id, $noindex, true )
			&& '1' !== (string) get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true )
			&& 'yes' !== (string) get_post_meta( $id, '_seopress_robots_index', true )
			&& ! in_array( 'noindex', (array) get_post_meta( $id, 'rank_math_robots', true ), true )
			&& ! self::is_thanks( (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_PATH ) );
		// A published page answers at its own permalink, so a redirect rule left from an old address does not matter here.
		return (bool) apply_filters( 'baza_helper_llms_listable', $ok, $post ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Our own prefix.
	}

	/** The same for an address typed by hand: an address of this site is checked like a page (a page that does not exist is left out), another site's is kept. */
	public static function listable_url( string $url ): bool {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( '' === $host || strtolower( $host ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return true;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( self::is_thanks( $path ) ) {
			return false;
		}
		if ( '' === trim( $path, '/' ) ) {
			return true;
		}
		$id = (int) url_to_postid( $url );
		if ( $id ) {
			$post = get_post( $id );
			return $post instanceof \WP_Post && self::listable( $post );
		}
		if ( self::is_redirected( $path ) ) {
			return false;
		}
		// Not a post: an archive, a term or the page of another plugin. The owner chose it by hand, so it stays.
		return true;
	}

	public static function is_thanks( string $path ): bool {
		$slug = basename( untrailingslashit( $path ) );
		return (bool) preg_match( '/(^|[-_])(thank-?you|thanks|spasibo|dyakuyu|danke|dziekujemy|dakujeme|order-received|confirmation|success)([-_]|$)/i', $slug );
	}

	/** Whether a redirect rule of the Redirects tool moves this path elsewhere (exact rules, enabled). */
	public static function is_redirected( string $path ): bool {
		global $wpdb;
		if ( ! class_exists( '\\BazaHelper\\Redirects' ) || '' === $path ) {
			return false;
		}
		$table = Redirects::table();
		$found = wp_cache_get( 'llms_rd_' . md5( $path ), 'baza_helper' );
		if ( false === $found ) {
			$quiet = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, cached for the request just above.
			$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE enabled = 1 AND match_type = %s AND source IN (%s, %s) AND code IN (301, 302, 303, 307, 308, 410, 451)', $table, 'exact', untrailingslashit( $path ), trailingslashit( $path ) ) );
			$wpdb->suppress_errors( $quiet );
			wp_cache_set( 'llms_rd_' . md5( $path ), $found, 'baza_helper', 300 );
		}
		return (int) $found > 0;
	}

	// -- The files ------------------------------------------------------------------------------------------------------

	public static function text( string $lang = '' ): string {
		$s    = self::settings();
		$name = trim( wp_strip_all_tags( get_bloginfo( 'name' ) ) );
		$out  = '# ' . ( '' !== $name ? $name : home_url() ) . "\n\n";
		$sum  = '' !== trim( (string) $s['summary'] ) ? trim( (string) $s['summary'] ) : trim( wp_strip_all_tags( get_bloginfo( 'description' ) ) );
		if ( '' !== $sum ) {
			$out .= '> ' . preg_replace( '/\s*\R\s*/', ' ', $sum ) . "\n\n";
		}
		if ( '' !== trim( (string) $s['notes'] ) ) {
			$out .= trim( (string) $s['notes'] ) . "\n\n";
		}
		$sections = array();
		foreach ( self::auto_entries( $lang ) as $e ) {
			if ( ! $e['hidden'] ) {
				$sections[ $e['section'] ][] = $e;
			}
		}
		$extra = static function ( array $list, string $label ) use ( &$sections ): void {
			foreach ( $list as $e ) {
				$sections[ '' !== (string) ( $e['section'] ?? '' ) ? $e['section'] : $label ][] = $e;
			}
		};
		$extra( self::custom_entries( 'guides' ), __( 'Comparisons and guides', 'baza-helper' ) );
		$extra( self::custom_entries( 'geo' ), __( 'GEO and AI search', 'baza-helper' ) );
		$extra( self::custom_entries(), __( 'More', 'baza-helper' ) );
		$facts = self::facts();
		if ( $facts ) {
			foreach ( $facts as $f ) {
				$sections[ __( 'Quick facts', 'baza-helper' ) ][] = array( 'fact' => $f );
			}
		}
		$sections = self::ordered( $sections );
		foreach ( $sections as $title => $list ) {
			$out .= '## ' . $title . "\n";
			foreach ( $list as $e ) {
				if ( isset( $e['fact'] ) ) {
					$out .= '- ' . $e['fact'] . "\n";
					continue;
				}
				$out .= '- [' . str_replace( array( '[', ']' ), '', $e['title'] ) . '](' . $e['url'] . ')' . ( '' !== $e['desc'] ? ': ' . $e['desc'] : '' ) . "\n";
			}
			$out .= "\n";
		}
		return rtrim( $out ) . "\n";
	}

	/** The sections in the order the owner wrote (the "Section order" field), the rest after them in the order they were made. */
	private static function ordered( array $sections ): array {
		$names = array();
		foreach ( $sections as $title => $unused ) {
			$names[ strtolower( (string) $title ) ] = $title;
		}
		// The English names of the built-in sections work in any language of the admin.
		foreach ( array( 'Quick facts', 'Comparisons and guides', 'GEO and AI search', 'More', 'Main pages' ) as $english ) {
			$local = __( $english, 'baza-helper' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- The same names as above.
			if ( isset( $sections[ $local ] ) ) {
				$names[ strtolower( $english ) ] = $local;
			}
		}
		$out = array();
		foreach ( preg_split( '/[\r\n]+/', (string) self::settings()['order'] ) ?: array() as $wanted ) {
			$key = strtolower( trim( $wanted ) );
			if ( isset( $names[ $key ] ) && ! isset( $out[ $names[ $key ] ] ) ) {
				$out[ $names[ $key ] ] = $sections[ $names[ $key ] ];
			}
		}
		return $out + $sections;
	}

	public static function full_text( string $lang = '' ): string {
		$out = self::text( $lang ) . "\n---\n\n";
		foreach ( self::auto_entries( $lang ) as $e ) {
			if ( $e['hidden'] ) {
				continue;
			}
			$post = get_post( (int) $e['id'] );
			if ( ! $post ) {
				continue;
			}
			$html = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.
			$html = (string) preg_replace_callback( '~<h([1-6])\b[^>]*>(.*?)</h\1>~is', static fn( $m ) => "\n\n" . str_repeat( '#', (int) $m[1] ) . ' ' . wp_strip_all_tags( $m[2] ) . "\n\n", $html );
			$html = (string) preg_replace( '~<(script|style|noscript|svg|form|nav)\b.*?</\1>~is', '', $html );
			$html = (string) preg_replace( '~<li\b[^>]*>~i', "\n- ", $html );
			$html = (string) preg_replace( '~<br\s*/?>|</(?:p|div|section|article|ul|ol|li|tr|table|blockquote|figure|figcaption)>~i', "\n", $html );
			$text = self::clean_text( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
			$out .= '## ' . $e['title'] . "\n" . $e['url'] . "\n\n" . mb_substr( $text, 0, self::ENTRY_TEXT ) . "\n\n";
			if ( strlen( $out ) > self::FULL_TEXT ) {
				break;
			}
		}
		return rtrim( $out ) . "\n";
	}

	/**
	 * Plain text from the markup of a page: each line trimmed, spaces collapsed, one blank line between paragraphs, and the scraps a layout leaves
	 * (a counter "03", the initials of an avatar, a lone symbol) dropped, so a carousel or a reviews block does not fill the file with air.
	 */
	public static function clean_text( string $text ): string {
		$out = array();
		foreach ( preg_split( '/\R/u', str_replace( "\xC2\xA0", ' ', $text ) ) ?: array() as $line ) {
			$line = trim( (string) preg_replace( '/[ \t]+/u', ' ', $line ) );
			if ( '' === $line ) {
				if ( $out && '' !== end( $out ) ) {
					$out[] = '';
				}
				continue;
			}
			if ( preg_match( '/^[\d\W]{1,3}$/u', $line ) || ( mb_strlen( $line ) <= 2 && ! preg_match( '/^[-*#]/', $line ) ) ) {
				continue;
			}
			$out[] = $line;
		}
		return trim( implode( "\n", $out ) );
	}

	/** @return array{full:bool,lang:string}|null */
	public static function route( string $path ): ?array {
		$home = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( 0 !== strpos( $path, $home ) ) {
			return null;
		}
		$rest = substr( $path, strlen( $home ) );
		if ( ! preg_match( '~^(?:([a-z]{2,3}(?:[_-][a-zA-Z]{2,4})?)/)?(llms|llms-full)\.txt$~', $rest, $m ) ) {
			return null;
		}
		$lang = (string) $m[1];
		if ( '' !== $lang && ( ! Content::is_multilingual() || ! isset( Content::languages()[ $lang ] ) ) ) {
			return null;
		}
		return array( 'full' => 'llms-full' === $m[2], 'lang' => '' !== $lang ? $lang : self::default_lang() );
	}

	public static function serve(): void {
		$route = self::route( (string) \BazaHelper\Request::path() );
		if ( ! $route || '0' === (string) get_option( 'blog_public' ) || file_exists( ABSPATH . ( $route['full'] ? 'llms-full.txt' : 'llms.txt' ) ) ) {
			return;
		}
		$body = self::cached( (bool) $route['full'], (string) $route['lang'] );
		self::remember();
		$etag = '"' . md5( $body ) . '"';
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'Cache-Control: public, max-age=3600, s-maxage=3600' );
		header( 'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + HOUR_IN_SECONDS ) . ' GMT' ); // WordPress sends a date in the past for a virtual page; a file made to be cached must not.
		header( 'ETag: ' . $etag );
		header( 'X-Robots-Tag: noindex' );
		header( 'X-Content-Type-Options: nosniff' );
		if ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && trim( (string) wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) === $etag ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared.
			status_header( 304 );
			exit;
		}
		status_header( 200 );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A text/plain file (nosniff): markup in it is never run; escaping would turn ">" and "&" into entities.
		exit;
	}

	// -- Changes ----------------------------------------------------------------------------------------------------------

	/** Saves the list as it is now, when none was saved before (the first file the site gives is the baseline). */
	private static function remember(): void {
		if ( ! get_option( self::SEEN ) ) {
			self::accept_all();
		}
	}

	private static function accept_all(): void {
		$seen = array();
		foreach ( self::auto_entries( self::default_lang() ) as $e ) {
			$seen[ (int) $e['id'] ] = array( 'url' => $e['url'], 'title' => $e['title'], 'hash' => md5( $e['auto'] ) );
		}
		update_option( self::SEEN, $seen, false );
	}

	/**
	 * What changed since the list was last accepted: gone (deleted, unpublished, private or under a password), url (another address), text (another title
	 * or excerpt) and new (a page that would be listed now and was not).
	 *
	 * @return array<int,array{id:int,kind:string,title:string,old:string,new:string}>
	 */
	public static function changes(): array {
		$seen = get_option( self::SEEN, array() );
		if ( ! is_array( $seen ) || ! $seen ) {
			return array();
		}
		$now = array();
		foreach ( self::auto_entries( self::default_lang() ) as $e ) {
			$now[ (int) $e['id'] ] = $e;
		}
		$out = array();
		foreach ( $seen as $id => $was ) {
			$id = (int) $id;
			if ( ! isset( $now[ $id ] ) ) {
				$out[] = array( 'id' => $id, 'kind' => 'gone', 'title' => (string) ( $was['title'] ?? '' ), 'old' => (string) ( $was['url'] ?? '' ), 'new' => '' );
			} elseif ( ( $was['url'] ?? '' ) !== $now[ $id ]['url'] ) {
				$out[] = array( 'id' => $id, 'kind' => 'url', 'title' => $now[ $id ]['title'], 'old' => (string) ( $was['url'] ?? '' ), 'new' => $now[ $id ]['url'] );
			} elseif ( ( $was['hash'] ?? '' ) !== md5( $now[ $id ]['auto'] ) ) {
				$out[] = array( 'id' => $id, 'kind' => 'text', 'title' => $now[ $id ]['title'], 'old' => (string) ( $was['title'] ?? '' ), 'new' => $now[ $id ]['title'] );
			}
		}
		foreach ( $now as $id => $e ) {
			if ( ! isset( $seen[ $id ] ) && ! $e['hidden'] ) {
				$out[] = array( 'id' => (int) $id, 'kind' => 'new', 'title' => $e['title'], 'old' => '', 'new' => $e['url'] );
			}
		}
		return $out;
	}

	/** One line for the admin bar when the file needs fixing. @return array<int,array<string,string>> */
	public static function warnings( string $tool_url ): array {
		if ( ! Modules::enabled( 'llms' ) ) {
			return array();
		}
		// Only what can break the file warns: a page that is gone or has another address. New pages and new titles are listed in the tool, quietly.
		// The count is made in the admin, where titles, menus and addresses are in the default language. On a page of the site they follow the
		// visitor's language (a translated title is not a change), so the front reads the last count made in the admin.
		if ( is_admin() ) {
			$count = count( array_filter( self::changes(), static fn( $c ) => in_array( $c['kind'], array( 'gone', 'url' ), true ) ) );
			set_transient( 'baza_helper_llms_warn', $count, DAY_IN_SECONDS );
		} else {
			$count = (int) get_transient( 'baza_helper_llms_warn' );
		}
		if ( ! $count ) {
			return array();
		}
		return array(
			array(
				'id'    => 'llms-changes',
				/* translators: %d: number of entries. */
				'title' => sprintf( _n( 'llms.txt needs fixing: %d change', 'llms.txt needs fixing: %d changes', $count, 'baza-helper' ), $count ),
				'text'  => __( 'A page of the list was removed or got another address. Open the tool, check the marked entries and accept the changes.', 'baza-helper' ),
				'url'   => $tool_url . '#baza-helper-llms-changes',
			),
		);
	}

	// -- Saving ------------------------------------------------------------------------------------------------------------

	private static function authorize(): void {
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	public static function ajax_save(): void {
		self::authorize();
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_llms' ) ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	/** Accepts one change (the id) or all of them (no id): the remembered list takes the page as it is now, or forgets the page that is gone. */
	public static function ajax_fix(): void {
		self::authorize();
		delete_transient( 'baza_helper_llms_warn' );
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		if ( ! $id ) {
			self::accept_all();
			wp_send_json_success( array( 'message' => __( 'The list is up to date.', 'baza-helper' ) ) );
		}
		$seen = (array) get_option( self::SEEN, array() );
		$now  = array();
		foreach ( self::auto_entries( self::default_lang() ) as $e ) {
			$now[ (int) $e['id'] ] = $e;
		}
		if ( isset( $now[ $id ] ) ) {
			$seen[ $id ] = array( 'url' => $now[ $id ]['url'], 'title' => $now[ $id ]['title'], 'hash' => md5( $now[ $id ]['auto'] ) );
		} else {
			unset( $seen[ $id ] );
		}
		update_option( self::SEEN, $seen, false );
		wp_send_json_success( array( 'message' => __( 'Accepted.', 'baza-helper' ) ) );
	}
}

add_action( 'baza_helper_llms_write', array( Llms::class, 'write_files' ) );
Llms::boot();
