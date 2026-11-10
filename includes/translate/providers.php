<?php
/**
 * The services translation can be sent to: AI models and translation engines.
 *
 * Each entry says what it is, what it needs (a key, a model, an address) and how to talk to it. Credentials
 * are the site owner's own, saved encrypted, and used only when someone asks for a translation. Nothing is
 * sent anywhere until a service is set up and a translation or a spelling check is requested.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Translate;

defined( 'ABSPATH' ) || exit;

final class Providers {

	/** @return array<string,array<string,mixed>> */
	public static function all(): array {
		static $list = null;
		if ( null !== $list ) {
			return $list;
		}
		$key   = array(
			'key'   => 'key',
			'label' => __( 'API key', 'baza-helper' ),
			'type'  => 'secret',
		);
		$model = static function ( string $default ): array {
			return array(
				'key'     => 'model',
				'label'   => __( 'Model', 'baza-helper' ),
				'type'    => 'text',
				'default' => $default,
			);
		};
		$list  = array(
			'wp-connectors'  => array(
				'name'       => __( 'WordPress Connectors (AI Client)', 'baza-helper' ),
				'kind'       => 'ai',
				'api'        => 'wp',
				'url'        => '',
				'fields'     => array(),
				'docs'       => admin_url( 'options-connectors.php' ),
				'docs_label' => __( 'Open Connectors', 'baza-helper' ),
				'note'       => __( 'Uses the AI provider you connected in Settings, Connectors (WordPress 7.0 and later). No key is saved here: the key and the model are chosen there, and shared with the other plugins.', 'baza-helper' ),
			),
			'deepl'          => array(
				'name'   => 'DeepL',
				'kind'   => 'mt',
				'api'    => 'deepl',
				'url'    => '',
				'fields' => array( $key ),
				'docs'   => 'https://www.deepl.com/your-account/keys',
			),
			'google-translate' => array(
				'name'   => 'Google Cloud Translation',
				'kind'   => 'mt',
				'api'    => 'google',
				'url'    => 'https://translation.googleapis.com/language/translate/v2',
				'fields' => array( $key ),
				'docs'   => 'https://console.cloud.google.com/apis/credentials',
			),
			'azure'          => array(
				'name'   => 'Microsoft Translator',
				'kind'   => 'mt',
				'api'    => 'azure',
				'url'    => 'https://api.cognitive.microsofttranslator.com/translate', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- The owner connects their own account and key; documented in readme.txt "External services".
				'fields' => array(
					$key,
					array(
						'key'     => 'region',
						'label'   => __( 'Region', 'baza-helper' ),
						'type'    => 'text',
						'default' => 'global',
					),
				),
				'docs'   => 'https://portal.azure.com',
			),
			'libretranslate' => array(
				'name'   => 'LibreTranslate',
				'kind'   => 'mt',
				'api'    => 'libre',
				'url'    => '',
				'fields' => array(
					array(
						'key'     => 'endpoint',
						'label'   => __( 'Address', 'baza-helper' ),
						'type'    => 'text',
						'default' => 'https://libretranslate.com/translate',
					),
					array(
						'key'   => 'key',
						'label' => __( 'API key (if the server needs one)', 'baza-helper' ),
						'type'  => 'secret',
					),
				),
				'docs'   => 'https://libretranslate.com',
			),
		);
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			unset( $list['wp-connectors'] );
		}
		return $list;
	}

	public static function logo_url( string $id ): string {
		// A service without a mark of its own gets the generic one, so a card never has an empty image address.
		$name = file_exists( BAZA_HELPER_DIR . 'assets/images/providers/' . $id . '.svg' ) ? $id : 'custom';
		return BAZA_HELPER_URL . 'assets/images/providers/' . $name . '.svg';
	}

	/** Whether the saved settings give this service everything it needs. */
	public static function ready( string $id, array $cfg ): bool {
		$def = self::all()[ $id ] ?? null;
		if ( ! $def || empty( $cfg['enabled'] ) ) {
			return false;
		}
		$val = static function ( string $k ) use ( $id, $cfg ): string {
			return trim( (string) ( $cfg[ $k ] ?? self::default_of( $id, $k ) ) );
		};
		if ( 'wp' === $def['api'] ) {
			return function_exists( 'wp_ai_client_prompt' );
		}
		if ( 'ai' === $def['kind'] ) {
			return '' !== $val( 'model' )
				&& ( 'custom' !== $id || '' !== $val( 'endpoint' ) )
				&& ( in_array( $id, array( 'ollama', 'custom' ), true ) || '' !== $val( 'key' ) );
		}
		return 'libretranslate' === $id || '' !== $val( 'key' );
	}

	/**
	 * One call to the service's own HTTP API.
	 *
	 * @param array<string,mixed> $args url, headers, body (array) and timeout.
	 * @return array<string,mixed>|\WP_Error The decoded JSON answer.
	 */
	private static function post( array $args ) {
		$response = wp_remote_post(
			$args['url'],
			array(
				'timeout' => (int) ( $args['timeout'] ?? 90 ),
				'headers' => array_merge( array( 'Content-Type' => 'application/json' ), $args['headers'] ?? array() ),
				'body'    => wp_json_encode( $args['body'] ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'baza_helper_translate_http', $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			$detail = '';
			if ( is_array( $data ) ) {
				$detail = (string) ( $data['error']['message'] ?? $data['message'] ?? ( is_string( $data['error'] ?? null ) ? $data['error'] : '' ) );
			}
			/* translators: 1: HTTP status, 2: the service's own message. */
			return new \WP_Error( 'baza_helper_translate_http', sprintf( __( 'The service answered %1$d. %2$s', 'baza-helper' ), $code, wp_strip_all_tags( $detail ) ) );
		}
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Ask an AI model: a system message and a user message in, its reply text out.
	 *
	 * @param array<string,mixed> $cfg Saved settings of the service.
	 * @return string|\WP_Error
	 */
	public static function chat( string $id, array $cfg, string $system, string $user ) {
		$def   = self::all()[ $id ] ?? null;
		$model = (string) ( $cfg['model'] ?? ( self::default_of( $id, 'model' ) ) );
		if ( ! $def || 'ai' !== $def['kind'] ) {
			return new \WP_Error( 'baza_helper_translate_kind', __( 'This service is not an AI model.', 'baza-helper' ) );
		}
		if ( 'wp' === $def['api'] ) {
			return self::connectors_chat( $system, $user );
		}
		return new \WP_Error( 'baza_helper_translate_kind', __( 'This service is not an AI model.', 'baza-helper' ) );
	}

	/**
	 * One question through the WordPress AI Client (Settings, Connectors): the provider and the key are the site's, not ours.
	 *
	 * @return string|\WP_Error
	 */
	private static function connectors_chat( string $system, string $user ) {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return new \WP_Error( 'baza_helper_translate_connectors', __( 'This WordPress has no AI Client (WordPress 7.0 or later is needed).', 'baza-helper' ) );
		}
		try {
			$builder = wp_ai_client_prompt( $user );
			if ( is_wp_error( $builder ) ) {
				return $builder;
			}
			if ( method_exists( $builder, 'using_system_instruction' ) ) {
				$builder = $builder->using_system_instruction( $system );
			} else {
				$builder = wp_ai_client_prompt( $system . "\n\n" . $user );
			}
			if ( is_object( $builder ) && method_exists( $builder, 'using_temperature' ) ) {
				$builder = $builder->using_temperature( 0.2 );
			}
			if ( is_object( $builder ) && method_exists( $builder, 'is_supported_for_text_generation' ) && ! $builder->is_supported_for_text_generation() ) {
				return new \WP_Error( 'baza_helper_translate_connectors', __( 'No AI provider that can write text is connected. Connect one in Settings, Connectors.', 'baza-helper' ) );
			}
			$text = $builder->generate_text();
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'baza_helper_translate_connectors', wp_strip_all_tags( $e->getMessage() ) );
		}
		if ( is_wp_error( $text ) ) {
			return new \WP_Error( 'baza_helper_translate_connectors', wp_strip_all_tags( $text->get_error_message() ) );
		}
		return (string) $text;
	}

	/**
	 * Translate a list of HTML strings with a translation engine.
	 *
	 * @param string[]            $strings Strings to translate.
	 * @param array<string,mixed> $cfg     Saved settings of the service.
	 * @return string[]|\WP_Error Same order, same count.
	 */
	public static function machine( string $id, array $cfg, array $strings, string $from, string $to ) {
		$def = self::all()[ $id ] ?? null;
		if ( ! $def || 'mt' !== $def['kind'] ) {
			return new \WP_Error( 'baza_helper_translate_kind', __( 'This service is not a translation engine.', 'baza-helper' ) );
		}
		$key = (string) ( $cfg['key'] ?? '' );
		$out = array();
		switch ( $def['api'] ) {
			case 'deepl':
				$host = ':fx' === substr( $key, -3 ) ? 'https://api-free.deepl.com' : 'https://api.deepl.com';
				$body = array(
					'text'         => array_values( $strings ),
					'target_lang'  => self::deepl_code( $to, true ),
					'tag_handling' => 'html',
				);
				if ( '' !== $from ) {
					$body['source_lang'] = self::deepl_code( $from, false );
				}
				$data = self::post(
					array(
						'url'     => $host . '/v2/translate',
						'headers' => array( 'Authorization' => 'DeepL-Auth-Key ' . $key ),
						'body'    => $body,
					)
				);
				if ( is_wp_error( $data ) ) {
					return $data;
				}
				foreach ( (array) ( $data['translations'] ?? array() ) as $row ) {
					$out[] = (string) ( $row['text'] ?? '' );
				}
				break;
			case 'google':
				$body = array(
					'q'      => array_values( $strings ),
					'target' => self::short_code( $to ),
					'format' => 'html',
				);
				if ( '' !== $from ) {
					$body['source'] = self::short_code( $from );
				}
				$data = self::post(
					array(
						'url'     => $def['url'],
						'headers' => array( 'X-goog-api-key' => $key ),
						'body'    => $body,
					)
				);
				if ( is_wp_error( $data ) ) {
					return $data;
				}
				foreach ( (array) ( $data['data']['translations'] ?? array() ) as $row ) {
					$out[] = html_entity_decode( (string) ( $row['translatedText'] ?? '' ), ENT_QUOTES, 'UTF-8' );
				}
				break;
			case 'azure':
				$query = array(
					'api-version' => '3.0',
					'to'          => self::short_code( $to ),
					'textType'    => 'html',
				);
				if ( '' !== $from ) {
					$query['from'] = self::short_code( $from );
				}
				$data = self::post(
					array(
						'url'     => add_query_arg( $query, $def['url'] ),
						'headers' => array(
							'Ocp-Apim-Subscription-Key'    => $key,
							'Ocp-Apim-Subscription-Region' => (string) ( $cfg['region'] ?? 'global' ),
						),
						'body'    => array_map(
							static function ( $text ) {
								return array( 'Text' => $text );
							},
							array_values( $strings )
						),
					)
				);
				if ( is_wp_error( $data ) ) {
					return $data;
				}
				foreach ( $data as $row ) {
					$out[] = (string) ( $row['translations'][0]['text'] ?? '' );
				}
				break;
			case 'libre':
				$url = (string) ( $cfg['endpoint'] ?? self::default_of( $id, 'endpoint' ) );
				foreach ( $strings as $text ) {
					$body = array(
						'q'      => $text,
						'source' => '' !== $from ? self::short_code( $from ) : 'auto',
						'target' => self::short_code( $to ),
						'format' => 'html',
					);
					if ( '' !== $key ) {
						$body['api_key'] = $key;
					}
					$data = self::post(
						array(
							'url'  => $url,
							'body' => $body,
						)
					);
					if ( is_wp_error( $data ) ) {
						return $data;
					}
					$out[] = (string) ( $data['translatedText'] ?? '' );
				}
				break;
		}
		if ( count( $out ) !== count( $strings ) ) {
			return new \WP_Error( 'baza_helper_translate_count', __( 'The service returned a different number of texts than were sent.', 'baza-helper' ) );
		}
		return $out;
	}

	public static function default_of( string $id, string $key ): string {
		foreach ( self::all()[ $id ]['fields'] ?? array() as $field ) {
			if ( $field['key'] === $key ) {
				return (string) ( $field['default'] ?? '' );
			}
		}
		return '';
	}

	/** "pt-BR" -> "pt", "uk_UA" -> "uk". */
	public static function short_code( string $code ): string {
		return strtolower( preg_split( '/[-_]/', $code )[0] );
	}

	/** DeepL wants EN-GB / PT-BR as a target and plain codes elsewhere; Ukrainian is UK, Norwegian NB. */
	private static function deepl_code( string $code, bool $target ): string {
		$short = self::short_code( $code );
		$map   = array( 'no' => 'NB' );
		$up    = strtoupper( $map[ $short ] ?? $short );
		if ( $target && in_array( $up, array( 'EN', 'PT' ), true ) ) {
			$region = strtoupper( (string) ( preg_split( '/[-_]/', $code )[1] ?? '' ) );
			return $up . '-' . ( 'EN' === $up ? ( in_array( $region, array( 'GB', 'US' ), true ) ? $region : 'GB' ) : ( 'BR' === $region ? 'BR' : 'PT' ) );
		}
		return $up;
	}

	/** Languages DeepL can write in (target); other engines accept the common codes. */
	public static function supports( string $id, string $to ): bool {
		if ( 'deepl' !== $id ) {
			return true;
		}
		$ok = array( 'ar', 'bg', 'cs', 'da', 'de', 'el', 'en', 'es', 'et', 'fi', 'fr', 'hu', 'id', 'it', 'ja', 'ko', 'lt', 'lv', 'nb', 'no', 'nl', 'pl', 'pt', 'ro', 'ru', 'sk', 'sl', 'sv', 'tr', 'uk', 'zh' );
		return in_array( self::short_code( $to ), $ok, true );
	}
}
