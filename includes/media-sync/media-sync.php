<?php
/**
 * Image sync: finds the pictures of an original page that its translations (Polylang, WPML or any plugin told through the baza_helper_translation_driver filter) do not have and, after the owner has
 * looked at the proposal and ticked what to apply, puts them into the translation at the place that matches the original.
 *
 * Nothing is written until the owner confirms. Before a post is changed a WordPress revision is saved and a snapshot (content,
 * Elementor data, featured image) is kept on the post, so a run can be undone from the tab. The planners live in `blocks.php`
 * (blocks and classic text) and `elementor.php`; this class finds the pairs, builds the preview, writes and undoes.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

// The language helpers of the Translate tool (Polylang, WPML, a plugin told through a filter, or its own link) serve this tool whether or not that tool is on.
if ( ! class_exists( '\\BazaHelper\\Translate\\Content' ) ) {
	require_once __DIR__ . '/../translate/providers.php';
	require_once __DIR__ . '/../translate/settings.php';
	require_once __DIR__ . '/../translate/engine.php';
	require_once __DIR__ . '/../translate/content.php';
}

use BazaHelper\MediaSync\Blocks;
use BazaHelper\MediaSync\Elementor;
use BazaHelper\MediaSync\Images;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/images.php';
require_once __DIR__ . '/blocks.php';
require_once __DIR__ . '/elementor.php';

final class MediaSync {

	public const OPTION = 'baza_helper_media_sync';
	public const RUNS   = 'baza_helper_media_sync_runs';
	public const BACKUP = '_baza_helper_media_sync_backup';
	private const STEP  = 5;
	private const KEEP_RUNS    = 20;
	private const KEEP_BACKUPS = 5;

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'post_types' => array( 'page', 'post' ),
			'source'     => '',
			'thumbnail'  => 1,
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::defaults() ) : array() );
	}

	/** Public post types a translation can exist for. @return array<string,\WP_Post_Type> */
	public static function post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	/** @param mixed $input Posted settings. @return array<string,mixed> */
	public static function sanitize( $input ): array {
		$input  = is_array( $input ) ? $input : array();
		$source = isset( $input['source'] ) ? sanitize_key( $input['source'] ) : '';
		return array(
			'post_types' => array_values( array_intersect( array_keys( self::post_types() ), array_map( 'sanitize_key', (array) ( $input['post_types'] ?? array() ) ) ) ),
			'source'     => in_array( $source, array_keys( self::languages() ), true ) ? $source : '',
			'thumbnail'  => empty( $input['thumbnail'] ) ? 0 : 1,
		);
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_media_sync_save', array( self::class, 'ajax_save' ) );
		add_action( 'wp_ajax_baza_helper_media_sync_scan', array( self::class, 'ajax_scan' ) );
		add_action( 'wp_ajax_baza_helper_media_sync_apply', array( self::class, 'ajax_apply' ) );
		add_action( 'wp_ajax_baza_helper_media_sync_undo', array( self::class, 'ajax_undo' ) );
	}

	// ── Languages and pairs ──────────────────────────────────────────────────

	/** Whether the site has more than one language and a way to tell which posts are translations of each other. */
	public static function available(): bool {
		return \BazaHelper\Translate\Content::is_multilingual();
	}

	/** @return array<string,string> slug => name */
	public static function languages(): array {
		$names = \BazaHelper\Translate\Content::languages();
		$out   = array();
		foreach ( \BazaHelper\Translate\Content::site_languages() as $slug ) {
			$out[ (string) $slug ] = (string) ( $names[ $slug ] ?? $slug );
		}
		return $out;
	}

	/** The language the pictures are taken from. */
	public static function source(): string {
		$source = (string) self::settings()['source'];
		if ( '' === $source ) {
			$source = \BazaHelper\Translate\Content::default_language();
		}
		return $source;
	}

	/**
	 * Originals: posts of the source language that have at least one translation.
	 *
	 * @return array{ids:int[],total:int}
	 */
	public static function originals( int $offset, int $limit ): array {
		$types = (array) self::settings()['post_types'];
		if ( ! self::available() || ! $types ) {
			return array(
				'ids'   => array(),
				'total' => 0,
			);
		}
		$args = array(
			'post_type'      => $types,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => $limit,
			'offset'         => $offset,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
		);
		// Polylang narrows the query to a language by itself; for any other plugin the posts are taken as they are and the language is judged per post.
		if ( function_exists( 'pll_languages_list' ) && 'polylang' === \BazaHelper\Translate\Content::linker() ) {
			$args['lang'] = self::source();
		}
		$query = new \WP_Query( $args );
		$ids   = array_map( 'intval', $query->posts );
		if ( ! isset( $args['lang'] ) ) {
			$source = self::source();
			$ids    = array_values( array_filter( $ids, static fn( $id ) => \BazaHelper\Translate\Content::post_language( $id ) === $source ) );
		}
		return array(
			'ids'   => $ids,
			'total' => (int) $query->found_posts,
		);
	}

	/** The translations of a post, language => ID, without the post itself and trashed ones. @return array<string,int> */
	public static function translations( int $post_id ): array {
		if ( ! self::available() ) {
			return array();
		}
		$out = array();
		foreach ( \BazaHelper\Translate\Content::translations( $post_id ) as $lang => $id ) {
			$id = (int) $id;
			if ( $id && $id !== $post_id && in_array( get_post_status( $id ), array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) ) {
				$out[ (string) $lang ] = $id;
			}
		}
		return $out;
	}

	// ── Planning one pair ────────────────────────────────────────────────────

	/**
	 * Compares one translation with its original.
	 *
	 * @return array{kind:string,items:array<int,array<string,mixed>>,original_images:int}
	 */
	public static function plan( int $orig_id, int $trans_id ): array {
		$orig = get_post( $orig_id );
		$post = get_post( $trans_id );
		if ( ! $orig || ! $post ) {
			return array(
				'kind'            => 'none',
				'items'           => array(),
				'original_images' => 0,
			);
		}
		$seed  = $orig_id . '>' . $trans_id;
		$o_el  = Elementor::data( $orig_id );
		$t_el  = Elementor::data( $trans_id );
		$have  = Images::lookup( $t_el ? Elementor::inventory( $t_el ) : Blocks::inventory( (string) $post->post_content ) );
		$items = array();
		$count = 0;
		$kind  = 'blocks';

		if ( $o_el && $t_el ) {
			$kind   = 'elementor';
			$result = Elementor::plan( $o_el, $t_el, $have, $seed );
			$items  = $result['items'];
			$count  = count( Elementor::inventory( $o_el ) );
		} else {
			$refs  = $o_el ? Elementor::inventory( $o_el ) : Blocks::inventory( (string) $orig->post_content );
			$count = count( $refs );
			if ( $o_el || $t_el ) {
				$kind   = $o_el ? 'elementor' : 'blocks';
				$reason = $o_el ? __( 'The original is built with Elementor and the translation is not, so there is no place to compare.', 'baza-helper' ) : __( 'The translation is built with Elementor and the original is not, so there is no place to compare.', 'baza-helper' );
				foreach ( $refs as $ref ) {
					if ( ! Images::present( Images::keys( $ref['id'], $ref['url'] ), $have ) ) {
						$items[] = array(
							'uid'    => md5( $seed . '|' . $ref['id'] . '|' . $ref['url'] ),
							'status' => 'manual',
							'source' => 'block',
							'image'  => Images::describe( $ref['id'], $ref['url'] ),
							'where'  => '',
							'reason' => $reason,
						);
					}
				}
			} else {
				$result = Blocks::plan( (string) $orig->post_content, (string) $post->post_content, $have, $seed );
				$items  = $result['items'];
			}
		}

		if ( ! empty( self::settings()['thumbnail'] ) ) {
			$original_thumb = (int) get_post_thumbnail_id( $orig_id );
			if ( $original_thumb > 0 && get_post( $original_thumb ) ) {
				++$count;
				$mine = (int) get_post_thumbnail_id( $trans_id );
				$ref  = array(
					'id'  => $original_thumb,
					'url' => '',
				);
				$keys = Images::keys( $original_thumb );
				$same = $mine > 0 && array_intersect( $keys, Images::keys( $mine ) );
				if ( ! $same ) {
					$described = Images::describe( $original_thumb );
					$entry     = array(
						'uid'    => md5( $seed . '|thumbnail|' . $original_thumb ),
						'status' => $mine > 0 ? 'replaced' : 'insert',
						'source' => 'thumbnail',
						'image'  => $described,
						'where'  => __( 'Featured image', 'baza-helper' ),
						'reason' => $mine > 0 ? __( 'The translation uses its own featured image.', 'baza-helper' ) : '',
					);
					if ( $mine <= 0 ) {
						$entry['op']     = array(
							'type' => 'thumbnail',
							'id'   => $original_thumb,
						);
						$entry['images'] = array( $described );
					}
					array_unshift( $items, $entry );
				}
				unset( $ref );
			}
		}

		return array(
			'kind'            => $kind,
			'items'           => $items,
			'original_images' => $count,
		);
	}

	/** Strips what the browser does not need. @param array<int,array<string,mixed>> $items @return array<int,array<string,mixed>> */
	private static function public_items( array $items ): array {
		foreach ( $items as &$item ) {
			unset( $item['op'] );
		}
		unset( $item );
		return $items;
	}

	// ── Ajax ─────────────────────────────────────────────────────────────────

	private static function authorize(): void {
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	public static function ajax_save(): void {
		self::authorize();
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_media_sync' ) ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Sanitized by self::sanitize(); nonce verified in authorize().
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	/** One step of the scan: a few originals with all their translations. Nothing is written. */
	public static function ajax_scan(): void {
		self::authorize();
		if ( ! self::available() ) {
			wp_send_json_error( array( 'message' => __( 'No multilingual plugin that links translations is active.', 'baza-helper' ) ) );
		}
		$offset = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		$page   = self::originals( $offset, self::STEP );
		$groups = array();
		$pairs  = 0;
		foreach ( $page['ids'] as $orig_id ) {
			$rows = array();
			foreach ( self::translations( $orig_id ) as $lang => $trans_id ) {
				if ( ! current_user_can( 'edit_post', $trans_id ) ) {
					continue;
				}
				++$pairs;
				$plan  = self::plan( $orig_id, $trans_id );
				$items = array_values( array_filter( $plan['items'], static fn( $i ) => in_array( $i['status'], array( 'insert', 'manual' ), true ) ) );
				if ( ! $items ) {
					continue;
				}
				$rows[] = array(
					'id'       => $trans_id,
					'lang'     => $lang,
					'title'    => get_the_title( $trans_id ),
					'edit'     => (string) get_edit_post_link( $trans_id, 'raw' ),
					'status'   => get_post_status( $trans_id ),
					'kind'     => $plan['kind'],
					'original_images' => $plan['original_images'],
					'items'    => self::public_items( array_values( $plan['items'] ) ),
				);
			}
			if ( $rows ) {
				$groups[] = array(
					'id'           => $orig_id,
					'title'        => get_the_title( $orig_id ),
					'edit'         => (string) get_edit_post_link( $orig_id, 'raw' ),
					'lang'         => \BazaHelper\Translate\Content::post_language( $orig_id ),
					'translations' => $rows,
				);
			}
		}
		$next = $offset + self::STEP;
		wp_send_json_success(
			array(
				'groups' => $groups,
				'pairs'  => $pairs,
				'next'   => $next < $page['total'] ? $next : 0,
				'total'  => $page['total'],
				'done'   => $next >= $page['total'],
			)
		);
	}

	/** Applies what the owner ticked: `selection` is a JSON list of { orig, trans, uids }. */
	public static function ajax_apply(): void {
		self::authorize();
		$selection = \BazaHelper\Request::posted_json( 'selection' );
		if ( ! is_array( $selection ) || ! $selection ) {
			wp_send_json_error( array( 'message' => __( 'Nothing is selected.', 'baza-helper' ) ) );
		}
		wp_send_json_success( self::apply( $selection ) );
	}

	public static function ajax_undo(): void {
		self::authorize();
		$run   = isset( $_POST['run'] ) ? sanitize_key( wp_unslash( $_POST['run'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		$force = ! empty( $_POST['force'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		wp_send_json_success( self::undo( $run, $force ) );
	}

	// ── Writing ──────────────────────────────────────────────────────────────

	/** A fingerprint of what a run writes, to tell later whether the post has been edited since. */
	public static function fingerprint( int $post_id ): string {
		$post = get_post( $post_id );
		return md5( (string) ( $post ? $post->post_content : '' ) . '|' . (string) get_post_meta( $post_id, '_elementor_data', true ) . '|' . (string) get_post_meta( $post_id, '_thumbnail_id', true ) );
	}

	/**
	 * Applies the chosen items.
	 *
	 * @param array<int,mixed> $selection List of array{orig:int,trans:int,uids:string[]}.
	 * @return array{run:string,posts:array<int,array<string,mixed>>}
	 */
	public static function apply( array $selection ): array {
		$run   = strtolower( wp_generate_password( 10, false ) );
		$posts = array();
		foreach ( $selection as $row ) {
			$orig  = (int) ( $row['orig'] ?? 0 );
			$trans = (int) ( $row['trans'] ?? 0 );
			$uids  = array_map( 'strval', (array) ( $row['uids'] ?? array() ) );
			$entry = array(
				'id'      => $trans,
				'title'   => get_the_title( $trans ),
				'edit'    => (string) get_edit_post_link( $trans, 'raw' ),
				'lang'    => self::available() ? \BazaHelper\Translate\Content::post_language( $trans ) : '',
				'changes' => array(),
				'failed'  => array(),
				'error'   => '',
				'undone'  => false,
			);
			if ( ! $orig || ! $trans || ! $uids || ! current_user_can( 'edit_post', $trans ) || ! in_array( $trans, self::translations( $orig ), true ) ) {
				$entry['error'] = __( 'This page cannot be changed.', 'baza-helper' );
				$posts[]        = $entry;
				continue;
			}
			$plan   = self::plan( $orig, $trans );
			$chosen = array_values( array_filter( $plan['items'], static fn( $i ) => 'insert' === $i['status'] && in_array( $i['uid'], $uids, true ) && ! empty( $i['op'] ) ) );
			if ( ! $chosen ) {
				$entry['error'] = __( 'Nothing to insert any more: the page has changed since the scan. Scan again.', 'baza-helper' );
				$posts[]        = $entry;
				continue;
			}
			$entry = self::write_post( $run, $trans, $chosen, $entry );
			$posts[] = $entry;
		}
		self::remember( $run, $posts );
		return array(
			'run'   => $run,
			'posts' => $posts,
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $chosen Plan items with their operations.
	 * @param array<string,mixed> $entry Report row.
	 * @return array<string,mixed>
	 */
	private static function write_post( string $run, int $post_id, array $chosen, array $entry ): array {
		$post = get_post( $post_id );
		$with = static function ( array $item ): array {
			return $item['op'] + array( 'uid' => $item['uid'] );
		};
		$by_type = array(
			'blocks'    => array(),
			'elementor' => array(),
			'thumbnail' => array(),
		);
		foreach ( $chosen as $item ) {
			$type = (string) $item['op']['type'];
			$by_type[ 0 === strpos( $type, 'elementor' ) ? 'elementor' : ( 'thumbnail' === $type ? 'thumbnail' : 'blocks' ) ][] = $item;
		}

		// A revision first, then our own snapshot (content, Elementor data, featured image), so the run can be undone.
		if ( function_exists( 'wp_revisions_to_keep' ) && wp_revisions_to_keep( $post ) !== 0 ) {
			wp_save_post_revision( $post_id );
		}
		$thumb    = metadata_exists( 'post', $post_id, '_thumbnail_id' ) ? (string) get_post_meta( $post_id, '_thumbnail_id', true ) : null;
		$snapshot = array(
			'run'       => $run,
			'time'      => time(),
			'user'      => get_current_user_id(),
			'content'   => (string) $post->post_content,
			'elementor' => metadata_exists( 'post', $post_id, '_elementor_data' ) ? (string) get_post_meta( $post_id, '_elementor_data', true ) : null,
			'thumb'     => $thumb,
			'after'     => '',
		);

		$applied = array();
		if ( $by_type['blocks'] ) {
			$new = Blocks::apply( (string) $post->post_content, array_map( $with, $by_type['blocks'] ) );
			if ( null !== $new && $new !== $post->post_content ) {
				$saved = wp_update_post(
					array(
						'ID'           => $post_id,
						'post_content' => wp_slash( $new ),
					),
					true
				);
				if ( ! is_wp_error( $saved ) ) {
					$applied = array_merge( $applied, array_column( $by_type['blocks'], 'uid' ) );
				}
			}
		}
		if ( $by_type['elementor'] ) {
			$data = Elementor::data( $post_id );
			if ( $data ) {
				$result = Elementor::apply( $data, array_map( $with, $by_type['elementor'] ) );
				if ( $result['applied'] ) {
					update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $result['data'] ) ) );
					delete_post_meta( $post_id, '_elementor_css' );
					$applied = array_merge( $applied, $result['applied'] );
				}
			}
		}
		foreach ( $by_type['thumbnail'] as $item ) {
			if ( ! (int) get_post_thumbnail_id( $post_id ) && set_post_thumbnail( $post_id, (int) $item['op']['id'] ) ) {
				$applied[] = $item['uid'];
			}
		}

		foreach ( $chosen as $item ) {
			if ( in_array( $item['uid'], $applied, true ) ) {
				$entry['changes'][] = array(
					'image'  => $item['image']['label'],
					'thumb'  => $item['image']['thumb'],
					'source' => $item['source'],
					'where'  => $item['where'],
				);
			} else {
				$entry['failed'][] = array(
					'image' => $item['image']['label'],
					'where' => $item['where'],
				);
			}
		}
		if ( $applied ) {
			$snapshot['after'] = self::fingerprint( $post_id );
			$list              = get_post_meta( $post_id, self::BACKUP, true );
			$list              = is_array( $list ) ? $list : array();
			$list[]            = $snapshot;
			update_post_meta( $post_id, self::BACKUP, wp_slash( array_slice( $list, -self::KEEP_BACKUPS ) ) );
		}
		return $entry;
	}

	/** @param array<int,array<string,mixed>> $posts */
	private static function remember( string $run, array $posts ): void {
		$runs = get_option( self::RUNS, array() );
		$runs = is_array( $runs ) ? $runs : array();
		array_unshift(
			$runs,
			array(
				'id'    => $run,
				'time'  => time(),
				'user'  => get_current_user_id(),
				'posts' => array_values( array_filter( $posts, static fn( $p ) => ! empty( $p['changes'] ) ) ),
			)
		);
		update_option( self::RUNS, array_slice( $runs, 0, self::KEEP_RUNS ), false );
	}

	/** @return array<int,array<string,mixed>> */
	public static function runs(): array {
		$runs = get_option( self::RUNS, array() );
		return is_array( $runs ) ? $runs : array();
	}

	/**
	 * Puts the posts of a run back as they were. A post that has been edited since is left alone unless `$force`.
	 *
	 * @return array{run:string,restored:int[],changed:int[],missing:int[]}
	 */
	public static function undo( string $run, bool $force = false ): array {
		$out  = array(
			'run'      => $run,
			'restored' => array(),
			'changed'  => array(),
			'missing'  => array(),
		);
		$runs = self::runs();
		foreach ( $runs as $r => $record ) {
			if ( ( $record['id'] ?? '' ) !== $run ) {
				continue;
			}
			foreach ( (array) $record['posts'] as $p => $entry ) {
				$post_id = (int) $entry['id'];
				if ( ! empty( $entry['undone'] ) ) {
					continue;
				}
				$list = get_post_meta( $post_id, self::BACKUP, true );
				$list = is_array( $list ) ? $list : array();
				$at   = null;
				foreach ( $list as $n => $snapshot ) {
					if ( ( $snapshot['run'] ?? '' ) === $run ) {
						$at = $n;
					}
				}
				if ( null === $at || ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
					$out['missing'][] = $post_id;
					continue;
				}
				$snapshot = $list[ $at ];
				if ( ! $force && self::fingerprint( $post_id ) !== $snapshot['after'] ) {
					$out['changed'][] = $post_id;
					continue;
				}
				wp_update_post(
					array(
						'ID'           => $post_id,
						'post_content' => wp_slash( (string) $snapshot['content'] ),
					)
				);
				if ( null !== $snapshot['elementor'] ) {
					update_post_meta( $post_id, '_elementor_data', wp_slash( (string) $snapshot['elementor'] ) );
					delete_post_meta( $post_id, '_elementor_css' );
				}
				if ( null === $snapshot['thumb'] ) {
					delete_post_meta( $post_id, '_thumbnail_id' );
				} else {
					update_post_meta( $post_id, '_thumbnail_id', (int) $snapshot['thumb'] );
				}
				unset( $list[ $at ] );
				update_post_meta( $post_id, self::BACKUP, wp_slash( array_values( $list ) ) );
				$runs[ $r ]['posts'][ $p ]['undone'] = true;
				$out['restored'][]                   = $post_id;
			}
		}
		update_option( self::RUNS, $runs, false );
		return $out;
	}
}

MediaSync::boot();
