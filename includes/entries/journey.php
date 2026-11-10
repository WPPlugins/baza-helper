<?php
/**
 * Visitor journey of a form entry: the log a form sends with its fields (a line per step: time into the visit, kind of step,
 * what it was, the page) read into a timeline, and the same logs of all entries added up for the charts of the Journey
 * analytics card.
 *
 * A journey is recognised by its shape, not by a field name: lines that look like `26:53 | section | hdr-btn | /`, possibly
 * under a header line ("Session: 27:24, events: 120"). Nothing is collected here; this only reads what the form saved.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class EntryJourney {

	/** Most entries read for the charts (the newest). */
	private const LIMIT = 500;

	/** Longest journey kept with an entry. */
	public const MAX_CHARS = 30000;

	/** A step line: time, kind, what, page. */
	// The time is mm:ss, h:mm:ss, or minutes of any length ("3201:00": a session that stayed open for days, other trackers write it so).
	private const STEP = '/^\s*(\d{1,5}):(\d{2})(?::(\d{2}))?\s*\|\s*([^|]*?)\s*\|\s*([^|]*?)\s*(?:\|\s*(.*?))?\s*$/u';

	/** Whether a text is a journey (checked before it is cut to the usual length). */
	public static function looks_like( string $text ): bool {
		// Two steps are enough: a visitor who lands on a page and clicks a buy link has exactly a page view and a click.
		return substr_count( $text, "\n" ) >= 2 && preg_match_all( substr( self::STEP, 0, -1 ) . 'mu', $text ) >= 2;
	}

	/**
	 * A journey text as a list of steps.
	 *
	 * @return array{header:string,steps:array<int,array{t:int,type:string,label:string,path:string}>,duration:int}|null
	 */
	public static function parse( string $text ): ?array {
		$header = '';
		$steps  = array();
		foreach ( preg_split( '/\r?\n/', $text ) as $line ) {
			if ( preg_match( self::STEP, $line, $m ) ) {
				$seconds = isset( $m[3] ) && '' !== $m[3] ? (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3] : (int) $m[1] * 60 + (int) $m[2];
				$type  = '' !== $m[4] ? mb_strtolower( $m[4] ) : 'step';
				$label = $m[5];
				$path  = isset( $m[6] ) ? $m[6] : '';
				// Other trackers name a page view "landing" or "pageview"; and a line with a type and only an address ("tab_hidden | /") has the address in the second place.
				if ( in_array( $type, array( 'landing', 'pageview', 'page_view', 'page-view' ), true ) ) {
					$type = 'page';
				}
				// A page line may carry the site name before the address ("title | site | /address/"): the address is the last part, the rest stays in the label.
				if ( false !== strpos( $path, '|' ) ) {
					$parts = array_map( 'trim', explode( '|', $path ) );
					$path  = (string) array_pop( $parts );
					$label = trim( $label . ' | ' . implode( ' | ', $parts ), ' |' );
				}
				if ( '' === $path && '' !== $label && '/' === $label[0] ) {
					$path  = $label;
					$label = '';
				}
				$steps[] = array(
					't'     => $seconds,
					'type'  => $type,
					'label' => $label,
					'path'  => $path,
				);
			} elseif ( ! $steps && '' === $header && '' !== trim( $line ) ) {
				$header = trim( $line );
			}
		}
		if ( count( $steps ) < 2 ) {
			return null;
		}
		return array(
			'header'   => $header,
			'steps'    => $steps,
			'duration' => max( wp_list_pluck( $steps, 't' ) ),
		);
	}

	/** The journey of an entry's fields: the first field that is one, as [field label, journey]. */
	public static function of_fields( array $fields ): ?array {
		foreach ( $fields as $label => $text ) {
			if ( strlen( (string) $text ) > 40 && self::looks_like( (string) $text ) ) {
				$journey = self::parse( (string) $text );
				if ( $journey ) {
					return array( (string) $label, $journey );
				}
			}
		}
		return null;
	}

	public static function clock( int $seconds ): string {
		return $seconds >= 3600 ? sprintf( '%d:%02d:%02d', intdiv( $seconds, 3600 ), intdiv( $seconds % 3600, 60 ), $seconds % 60 ) : sprintf( '%02d:%02d', intdiv( $seconds, 60 ), $seconds % 60 );
	}

	/** The same step repeated one after another becomes one line with a count. */
	private static function collapse( array $steps ): array {
		$out = array();
		foreach ( $steps as $step ) {
			$last = count( $out ) - 1;
			if ( $last >= 0 && $out[ $last ]['type'] === $step['type'] && $out[ $last ]['label'] === $step['label'] && $out[ $last ]['path'] === $step['path'] ) {
				++$out[ $last ]['n'];
			} else {
				$step['n'] = 1;
				$out[]     = $step;
			}
		}
		return $out;
	}

	/** The timeline of one journey: figures on top, the steps below, folded when long. */
	public static function timeline( array $journey, string $label = '' ): string {
		$steps  = $journey['steps'];
		$types  = array_count_values( wp_list_pluck( $steps, 'type' ) );
		$pages  = array_unique( array_filter( wp_list_pluck( $steps, 'path' ) ) );
		$rows   = self::collapse( $steps );
		arsort( $types );
		$html  = '<div class="baza-helper-journey"' . ( '' !== $label ? ' data-field="' . esc_attr( $label ) . '"' : '' ) . '>';
		$html .= '<div class="baza-helper-journey-stats">';
		$html .= '<div><span>' . esc_html__( 'Time on the site', 'baza-helper' ) . '</span><strong>' . esc_html( self::clock( (int) $journey['duration'] ) ) . '</strong></div>';
		$html .= '<div><span>' . esc_html__( 'Steps', 'baza-helper' ) . '</span><strong>' . esc_html( baza_helper_number( count( $steps ) ) ) . '</strong></div>';
		$html .= '<div><span>' . esc_html__( 'Pages', 'baza-helper' ) . '</span><strong>' . esc_html( baza_helper_number( max( 1, count( $pages ) ) ) ) . '</strong></div>';
		$html .= '</div>';
		$html .= '<ul class="baza-helper-journey-types">';
		foreach ( $types as $type => $count ) {
			$html .= '<li class="is-' . esc_attr( sanitize_html_class( (string) $type ) ) . '"><span class="baza-helper-journey-dot" aria-hidden="true"></span>' . esc_html( (string) $type ) . ' <strong>' . esc_html( baza_helper_number( $count ) ) . '</strong></li>';
		}
		$html .= '</ul>';
		$list  = '<ol class="baza-helper-journey-list">';
		foreach ( $rows as $row ) {
			$list .= '<li class="is-' . esc_attr( sanitize_html_class( $row['type'] ) ) . '"><time>' . esc_html( self::clock( (int) $row['t'] ) ) . '</time><span class="baza-helper-journey-type">' . esc_html( $row['type'] ) . '</span><span class="baza-helper-journey-label">' . esc_html( $row['label'] ) . ( $row['n'] > 1 ? ' <em>×' . esc_html( baza_helper_number( $row['n'] ) ) . '</em>' : '' ) . '</span>' . ( '' !== $row['path'] ? '<code class="baza-helper-journey-path">' . esc_html( $row['path'] ) . '</code>' : '' ) . '</li>';
		}
		$list .= '</ol>';
		$title = esc_html( sprintf( /* translators: %d: number of lines. */ _n( 'The visit step by step (%d line)', 'The visit step by step (%d lines)', count( $rows ), 'baza-helper' ), count( $rows ) ) );
		$html .= baza_helper_accordion_html( $title, $list, true, 'baza-helper-journey-fold' );
		// The mouse recording of the visit, when the collector made one (Pro): a button that opens the replay.
		if ( class_exists( '\\BazaHelper\\JourneyMouse' ) ) {
			$html .= JourneyMouse::entry_button( (string) $journey['header'] );
		}
		return $html . '</div>';
	}

	/**
	 * Why entries may have no journey: the conditions the collector needs, checked one by one, and what the entries show.
	 *
	 * @return array<int,array{state:string,label:string,detail:string,tab:string}> state is ok, warn or bad.
	 */
	public static function diagnose( string $form = '' ): array {
		$rows   = array();
		$add    = static function ( string $state, string $label, string $detail = '', string $tab = '' ) use ( &$rows ): void {
			$rows[] = array( 'state' => $state, 'label' => $label, 'detail' => $detail, 'tab' => $tab );
		};
		if ( Entries::settings()['journey'] ) {
			$add( 'ok', __( 'Collecting is on', 'baza-helper' ), __( 'The setting in the Collecting tab of Journey analytics is on.', 'baza-helper' ) );
		} else {
			$add( 'bad', __( 'Collecting is off', 'baza-helper' ), __( 'Turn on "Collect the visitor\'s path and attach it to entries" in the Collecting tab of Journey analytics: until then the script is not loaded.', 'baza-helper' ), 'collecting' );
		}
		$analytics = function_exists( '\\BazaHelper\\Landing\\settings' ) ? ( \BazaHelper\Landing\settings()['analytics'] ?? array() ) : array();
		if ( empty( $analytics['enabled'] ) ) {
			$add( 'bad', __( 'Analytics tracking is off', 'baza-helper' ), __( 'The collector asks the analytics tracking whether the visitor agreed. Turn the tracking on in the analytics settings, otherwise the script is not loaded.', 'baza-helper' ) );
		} elseif ( empty( $analytics['consent_required'] ) ) {
			$add( 'ok', __( 'Consent', 'baza-helper' ), __( 'Consent is not required in the tracking settings: every visitor is recorded.', 'baza-helper' ) );
		} elseif ( function_exists( 'baza_helper_cookie_consent_enabled' ) && baza_helper_cookie_consent_enabled() ) {
			$add( 'ok', __( 'Consent', 'baza-helper' ), __( 'Consent is required: only visitors who accepted analytics in the cookie banner are recorded. A visitor who declined, or has not chosen yet, leaves no path.', 'baza-helper' ) );
		} else {
			$add( 'warn', __( 'Consent is required, the cookie banner is off', 'baza-helper' ), __( 'Nobody can accept analytics through the plugin\'s banner, so nothing is recorded unless another banner passes the choice to the tracking script.', 'baza-helper' ) );
		}

		$entries  = self::entries( $form );
		$total    = (int) ( wp_count_posts( Entries::POST_TYPE )->private ?? 0 );
		$journeys = self::journeys( $entries );
		if ( ! $entries ) {
			$add( 'warn', __( 'No entries yet', 'baza-helper' ), __( 'Send a test form on the site after accepting analytics: the path is attached when the form is sent.', 'baza-helper' ) );
			return $rows;
		}
		/* translators: 1: entries with a path, 2: entries looked at, 3: all entries. */
		$summary = sprintf( __( '%1$d of the newest %2$d entries have a path (%3$d entries in all).', 'baza-helper' ), count( $journeys ), count( $entries ), $total );
		$add( $journeys ? 'ok' : 'bad', $journeys ? __( 'Entries with a Journey field', 'baza-helper' ) : __( 'No entry has a Journey field', 'baza-helper' ), $summary );
		$without = count( $entries ) - count( $journeys );
		if ( $without > 0 ) {
			$first = 0;
			$with  = array();
			foreach ( $journeys as list( , $entry ) ) {
				$time    = (int) get_post_timestamp( $entry );
				$first   = 0 === $first ? $time : min( $first, $time );
				$with[ $entry->ID ] = true;
			}
			$before = 0;
			$plugin = array();
			foreach ( $entries as $entry ) {
				if ( isset( $with[ $entry->ID ] ) ) {
					continue;
				}
				if ( $first && (int) get_post_timestamp( $entry ) < $first ) {
					++$before;
				}
				$name            = (string) get_post_meta( $entry->ID, '_baza_helper_plugin', true );
				$plugin[ $name ] = ( $plugin[ $name ] ?? 0 ) + 1;
			}
			arsort( $plugin );
			$after  = $first ? $without - $before : 0;
			$detail = array();
			if ( $first && $before ) {
				/* translators: %d: number of entries. */
				$detail[] = sprintf( _n( '%d entry is older than the first one with a path: it was sent before collecting began.', '%d entries are older than the first one with a path: they were sent before collecting began.', $before, 'baza-helper' ), $before );
			}
			if ( $after ) {
				/* translators: %d: number of entries. */
				$detail[] = sprintf( _n( '%d entry came after that without a path: the visitor did not accept analytics, the page came from a cache made before the script was added, or the form was sent by a script that does not submit the form.', '%d entries came after that without a path: the visitor did not accept analytics, the page came from a cache made before the script was added, or the form was sent by a script that does not submit the form.', $after, 'baza-helper' ), $after );
			}
			if ( ! $first ) {
				$detail[] = __( 'Probably collecting was off, the visitors did not accept analytics, or the forms are not sent through a form plugin the collector can see.', 'baza-helper' );
			}
			$parts = array();
			foreach ( $plugin as $name => $count ) {
				$parts[] = ( '' !== $name ? $name : __( 'Other', 'baza-helper' ) ) . ': ' . $count;
			}
			$detail[] = __( 'Without a path, by source', 'baza-helper' ) . ' - ' . implode( ', ', $parts ) . '.';
			$add( $first ? 'warn' : 'bad', sprintf( /* translators: %d: number of entries. */ _n( '%d entry has no path', '%d entries have no path', $without, 'baza-helper' ), $without ), implode( "\n", $detail ) );
		}
		return $rows;
	}

	/** The checks as a folded card: "Why is it empty?". The card is open when $open. */
	public static function diagnostics( string $form = '', bool $open = false ): string {
		$rows  = self::diagnose( $form );
		$bad   = count( array_filter( wp_list_pluck( $rows, 'state' ), static fn( $state ) => 'ok' !== $state ) );
		$icons = array( 'ok' => 'check', 'warn' => 'warning', 'bad' => 'error' );
		$title = esc_html__( 'Why is it empty?', 'baza-helper' ) . ( $bad ? ' <span>' . esc_html( sprintf( /* translators: %d: number of checks that need attention. */ _n( '%d check needs attention', '%d checks need attention', $bad, 'baza-helper' ), $bad ) ) . '</span>' : '' );
		$html  = '<ul>';
		foreach ( $rows as $row ) {
			$html .= '<li class="is-' . esc_attr( $row['state'] ) . '">' . baza_helper_ui_icon( $icons[ $row['state'] ], 18 ) . '<div><strong>' . esc_html( $row['label'] ) . '</strong>' . ( '' !== $row['detail'] ? '<p>' . nl2br( esc_html( $row['detail'] ) ) . ( ! empty( $row['tab'] ) ? ' <a href="' . esc_url( admin_url( 'admin.php?page=' . JourneyPage::PAGE . '#' . $row['tab'] ) ) . '" data-journey-tab-link="' . esc_attr( $row['tab'] ) . '">' . esc_html__( 'Open the Collecting tab', 'baza-helper' ) . '</a>' : '' ) . '</p>' : '' ) . '</div></li>';
		}
		return baza_helper_accordion_html( $title, $html . '</ul>', $open, 'baza-helper-journey-why' );
	}

	/**
	 * The newest entries (the newest LIMIT of a form and a period).
	 *
	 * @param string $form Form name ('' for all).
	 * @param int    $days Only the last N days (0 for all).
	 * @return \WP_Post[]
	 */
	public static function entries( string $form = '', int $days = 0, int $offset = 0 ): array {
		$args = array(
			'post_type'      => Entries::POST_TYPE,
			'post_status'    => 'private',
			'posts_per_page' => self::LIMIT,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		);
		if ( '' !== $form ) {
			$args['meta_query'] = array( array( 'key' => '_baza_helper_form', 'value' => $form ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One filter on a small private list.
		}
		if ( $days > 0 ) {
			// $offset: the same length of time, that many days earlier (the period before this one, for a comparison).
			$range = array( 'after' => gmdate( 'Y-m-d H:i:s', time() - ( $days + $offset ) * DAY_IN_SECONDS ) );
			if ( $offset > 0 ) {
				$range['before'] = gmdate( 'Y-m-d H:i:s', time() - $offset * DAY_IN_SECONDS );
			}
			$args['date_query'] = array( $range );
		}
		return get_posts( $args );
	}

	/** The journeys of entries, as [ journey, entry ] pairs (the entries that have one). @param \WP_Post[] $entries */
	public static function journeys( array $entries ): array {
		$out = array();
		foreach ( $entries as $entry ) {
			$found = self::of_fields( Entries::fields_of( $entry ) );
			if ( $found ) {
				$out[] = array( $found[1], $entry );
			}
		}
		return $out;
	}

	/** The newest entries' journeys added up. @return array<string,mixed> */
	public static function stats( string $form = '', int $days = 0, int $offset = 0 ): array {
		$entries   = self::entries( $form, $days, $offset );
		$durations = array();
		$counts    = array();
		$types     = array();
		$elements  = array();
		$pages     = array();
		$landing   = array();
		$last      = array();
		$daily     = array();
		foreach ( self::journeys( $entries ) as list( $journey, $entry ) ) {
			$steps       = $journey['steps'];
			$durations[] = (int) $journey['duration'];
			$counts[]    = count( $steps );
			foreach ( $steps as $step ) {
				$types[ $step['type'] ] = ( $types[ $step['type'] ] ?? 0 ) + 1;
				// "Buttons and sections": a page is counted in its own list and a scroll depth (25, 50, 75, 90) is a number, not a thing the visitor used.
				if ( '' !== $step['label'] && ! in_array( $step['type'], array( 'page', 'scroll' ), true ) ) {
					$key              = $step['type'] . "\n" . $step['label'];
					$elements[ $key ] = ( $elements[ $key ] ?? 0 ) + 1;
				}
				if ( '' !== $step['path'] ) {
					$pages[ $step['path'] ] = ( $pages[ $step['path'] ] ?? 0 ) + 1;
				}
			}
			$first = reset( $steps );
			$end   = end( $steps );
			if ( '' !== $first['path'] ) {
				$landing[ $first['path'] ] = ( $landing[ $first['path'] ] ?? 0 ) + 1;
			}
			if ( '' !== $end['label'] ) {
				$last[ $end['label'] ] = ( $last[ $end['label'] ] ?? 0 ) + 1;
			}
			$day                    = gmdate( 'Y-m-d', (int) get_post_timestamp( $entry ) );
			$daily[ $day ]['n']     = ( $daily[ $day ]['n'] ?? 0 ) + 1;
			$daily[ $day ]['total'] = ( $daily[ $day ]['total'] ?? 0 ) + (int) $journey['duration'];
		}
		$top = static function ( array $map, int $limit = 10 ): array {
			arsort( $map );
			$out = array();
			foreach ( array_slice( $map, 0, $limit, true ) as $name => $count ) {
				$out[] = array( 'name' => (string) $name, 'count' => $count );
			}
			return $out;
		};
		$buckets = static function ( array $values, array $edges, array $names ): array {
			$out = array_fill( 0, count( $names ), 0 );
			foreach ( $values as $value ) {
				$i = 0;
				while ( $i < count( $edges ) && $value >= $edges[ $i ] ) {
					++$i;
				}
				++$out[ $i ];
			}
			return array( 'labels' => $names, 'values' => $out );
		};
		sort( $durations );
		$n      = count( $durations );
		$median = $n ? ( $n % 2 ? $durations[ intdiv( $n, 2 ) ] : (int) round( ( $durations[ $n / 2 - 1 ] + $durations[ $n / 2 ] ) / 2 ) ) : 0;
		$elems  = array();
		foreach ( $top( $elements, 10 ) as $row ) {
			list( $type, $label ) = explode( "\n", $row['name'], 2 );
			$elems[]              = array( 'name' => $label, 'type' => $type, 'count' => $row['count'] );
		}
		// The last 30 days, each one, also those without an entry (0 entries, no average): a chart of "the last 30 days" that shows only the days with
		// a lead stretched two bars across the whole width.
		$series = array();
		for ( $back = 29; $back >= 0; $back-- ) {
			$day      = gmdate( 'Y-m-d', time() - $back * DAY_IN_SECONDS );
			$row      = $daily[ $day ] ?? array();
			$series[] = array(
				'date'    => $day,
				'entries' => (int) ( $row['n'] ?? 0 ),
				'avg'     => isset( $row['n'] ) ? (int) round( $row['total'] / max( 1, $row['n'] ) ) : null,
			);
		}
		$type_rows = array();
		foreach ( $top( $types, 12 ) as $row ) {
			$type_rows[] = array( 'name' => $row['name'], 'count' => $row['count'] );
		}
		return array(
			'entries'   => count( $entries ),
			'journeys'  => $n,
			'avg'       => $n ? (int) round( array_sum( $durations ) / $n ) : 0,
			'median'    => $median,
			'avg_steps' => $n ? (int) round( array_sum( $counts ) / $n ) : 0,
			'duration'  => $buckets( $durations, array( 30, 60, 120, 300, 600 ), array( '<30s', '30-60s', '1-2m', '2-5m', '5-10m', '10m+' ) ),
			'steps'     => $buckets( $counts, array( 10, 25, 50, 100, 200 ), array( '<10', '10-24', '25-49', '50-99', '100-199', '200+' ) ),
			'types'     => $type_rows,
			'elements'  => $elems,
			'pages'     => $top( $pages, 10 ),
			'landing'   => $top( $landing, 8 ),
			'last'      => $top( $last, 8 ),
			'daily'     => $series,
		);
	}
}
