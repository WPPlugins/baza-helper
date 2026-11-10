<?php
/**
 * Translation settings: which services are connected (their keys saved encrypted), how to choose between
 * them, the languages, and the prompts.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Translate;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'baza_helper_translate';

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'providers'        => array(),
			'strategy'         => 'auto',
			'prefer'           => 'quality',
			'fixed'            => '',
			'source'           => '',
			'targets'          => array(),
			'tone'             => 'neutral',
			'glossary'         => '',
			'prompt_translate' => '',
			'prompt_spell'     => '',
			'status'           => 'draft',
			'overwrite'        => 0,
			'slug'             => 1,
			'cron'             => 1,
		);
	}

	/** @return array<string,mixed> */
	public static function get(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/** The configuration of one service with its key decrypted, for use in a request (never sent to a browser). */
	public static function provider( string $id ): array {
		$cfg = self::get()['providers'][ $id ] ?? array();
		foreach ( Providers::all()[ $id ]['fields'] ?? array() as $field ) {
			if ( 'secret' === $field['type'] && isset( $cfg[ $field['key'] ] ) ) {
				$cfg[ $field['key'] ] = self::reveal( (string) $cfg[ $field['key'] ] );
			}
		}
		return $cfg;
	}

	// ── Keys at rest ────────────────────────────────────────────────────────

	private static function seal( string $plain ): string {
		return \BazaHelper\Secrets::seal( $plain );
	}

	private static function reveal( string $stored ): string {
		return \BazaHelper\Secrets::reveal( $stored );
	}

	/**
	 * What the settings screen is told: every service with its fields, and whether a key is saved (never the key).
	 *
	 * @return array<string,mixed>
	 */
	public static function for_screen(): array {
		$settings = self::get();
		$out      = array();
		foreach ( Providers::all() as $id => $def ) {
			$cfg    = $settings['providers'][ $id ] ?? array();
			$fields = array();
			foreach ( $def['fields'] as $field ) {
				$row = array(
					'key'         => $field['key'],
					'label'       => $field['label'],
					'type'        => $field['type'],
					'placeholder' => $field['placeholder'] ?? '',
				);
				if ( 'secret' === $field['type'] ) {
					$plain       = self::reveal( (string) ( $cfg[ $field['key'] ] ?? '' ) );
					$row['set']  = '' !== $plain;
					$row['hint'] = '' !== $plain ? '••••' . substr( $plain, -4 ) : '';
				} else {
					$row['value'] = (string) ( $cfg[ $field['key'] ] ?? ( $field['default'] ?? '' ) );
				}
				$fields[] = $row;
			}
			$out[ $id ] = array(
				'id'      => $id,
				'name'    => $def['name'],
				'kind'    => $def['kind'],
				'logo'    => Providers::logo_url( $id ),
				'docs'    => $def['docs'],
				'docs_label' => $def['docs_label'] ?? '',
				'note'    => $def['note'] ?? '',
				'enabled' => ! empty( $cfg['enabled'] ),
				'order'   => (int) ( $cfg['order'] ?? 0 ),
				'ready'   => Providers::ready( $id, self::provider( $id ) ),
				'fields'  => $fields,
			);
		}
		return $out;
	}

	/**
	 * Save what the screen posted. A key left empty keeps the saved one; `clear` removes it.
	 *
	 * @param array<string,mixed> $in Posted values.
	 */
	public static function save( array $in ): void {
		$old  = self::get();
		$new  = self::defaults();
		$prov = array();
		foreach ( Providers::all() as $id => $def ) {
			$post = (array) ( $in['providers'][ $id ] ?? array() );
			$cfg  = (array) ( $old['providers'][ $id ] ?? array() );
			foreach ( $def['fields'] as $field ) {
				$k = $field['key'];
				if ( 'secret' === $field['type'] ) {
					if ( ! empty( $post[ $k . '_clear' ] ) ) {
						unset( $cfg[ $k ] );
					} elseif ( isset( $post[ $k ] ) && '' !== Secrets::typed( (string) $post[ $k ] ) ) {
						$cfg[ $k ] = self::seal( trim( sanitize_text_field( (string) $post[ $k ] ) ) );
					}
				} elseif ( isset( $post[ $k ] ) ) {
					$cfg[ $k ] = 'endpoint' === $k ? esc_url_raw( trim( (string) $post[ $k ] ) ) : sanitize_text_field( (string) $post[ $k ] );
				}
			}
			$cfg['enabled'] = empty( $post['enabled'] ) ? 0 : 1;
			$cfg['order']   = isset( $post['order'] ) ? (int) $post['order'] : (int) ( $cfg['order'] ?? 0 );
			if ( $cfg ) {
				$prov[ $id ] = $cfg;
			}
		}
		$new['providers'] = $prov;
		$new['strategy']  = 'fixed' === ( $in['strategy'] ?? '' ) ? 'fixed' : 'auto';
		$new['prefer']    = 'cost' === ( $in['prefer'] ?? '' ) ? 'cost' : 'quality';
		$new['fixed']     = isset( Providers::all()[ (string) ( $in['fixed'] ?? '' ) ] ) ? (string) $in['fixed'] : '';
		$new['source']    = sanitize_text_field( (string) ( $in['source'] ?? '' ) );
		$new['targets']   = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) ( $in['targets'] ?? array() ) ) ) ) );
		$tones            = array( 'neutral', 'friendly', 'formal', 'marketing' );
		$new['tone']      = in_array( $in['tone'] ?? '', $tones, true ) ? $in['tone'] : 'neutral';
		$new['glossary']  = sanitize_textarea_field( (string) ( $in['glossary'] ?? '' ) );
		$new['prompt_translate'] = trim( sanitize_textarea_field( (string) ( $in['prompt_translate'] ?? '' ) ) );
		$new['prompt_spell']     = trim( sanitize_textarea_field( (string) ( $in['prompt_spell'] ?? '' ) ) );
		// A prompt equal to the standard one is stored as "use the standard", so improvements to it reach everybody who never changed it.
		if ( $new['prompt_translate'] === Engine::default_prompt( 'translate' ) ) {
			$new['prompt_translate'] = '';
		}
		if ( $new['prompt_spell'] === Engine::default_prompt( 'spell' ) ) {
			$new['prompt_spell'] = '';
		}
		$new['status']    = 'pending' === ( $in['status'] ?? '' ) ? 'pending' : 'draft';
		$new['overwrite'] = empty( $in['overwrite'] ) ? 0 : 1;
		$new['slug']      = empty( $in['slug'] ) ? 0 : 1;
		$new['cron']      = empty( $in['cron'] ) ? 0 : 1;
		update_option( self::OPTION, $new, false );
	}

	/** Whether at least one service is connected (the editor offers translation only then). */
	public static function configured(): bool {
		return (bool) Engine::ready_ids();
	}
}
