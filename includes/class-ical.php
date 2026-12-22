<?php
/**
 * .ics downloads and iCal subscription feed.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Served from ?blipev_ics=event&event=ID&instance=PCO_ID and ?blipev_ics=feed[&category=IDS].
 */
class BLIPEV_Ical {

	/**
	 * Hook up.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 1 );
	}

	/**
	 * Single event .ics URL.
	 *
	 * @param int    $post_id     Post id.
	 * @param string $instance_id Planning Center instance id.
	 * @return string
	 */
	public static function event_url( $post_id, $instance_id ) {
		return add_query_arg(
			array(
				'blipev_ics'  => 'event',
				'event'    => (int) $post_id,
				'instance' => rawurlencode( (string) $instance_id ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Feed URL, optionally for categories.
	 *
	 * @param string $category Category ids.
	 * @return string
	 */
	public static function feed_url( $category = '' ) {
		$args = array( 'blipev_ics' => 'feed' );
		$ids  = BLIPEV_Query::parse_ids( $category );
		if ( $ids ) {
			$args['category'] = implode( ',', $ids );
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Output the calendar file.
	 */
	public static function serve() {
		if ( empty( $_GET['blipev_ics'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$mode   = sanitize_key( wp_unslash( $_GET['blipev_ics'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$events = array();

		if ( 'event' === $mode ) {
			$post_id = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
			$inst_id = isset( $_GET['instance'] ) ? sanitize_text_field( wp_unslash( $_GET['instance'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			$post    = get_post( $post_id );
			$inst    = $inst_id ? BLIPEV_Instances::get_by_pco_id( $inst_id ) : null;
			if ( ! $post || BLIPEV_Post_Types::EVENT !== $post->post_type || 'publish' !== $post->post_status || ! $inst || (int) $inst->post_id !== $post_id ) {
				status_header( 404 );
				exit;
			}
			$events[] = array(
				'post'     => $post,
				'instance' => $inst,
			);
			$filename = sanitize_title( $post->post_title ) . '.ics';
		} elseif ( 'feed' === $mode ) {
			$category = isset( $_GET['category'] ) ? sanitize_text_field( wp_unslash( $_GET['category'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			$events   = BLIPEV_Query::upcoming(
				array(
					'category'        => $category,
					'count'           => 100,
					'group_recurring' => false,
				)
			);
			$filename = 'events.ics';
		} else {
			return;
		}

		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: ' . ( 'event' === $mode ? 'attachment' : 'inline' ) . '; filename="' . $filename . '"' );
		echo self::build( $events ); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/**
	 * Build an iCalendar document.
	 *
	 * @param array $items Items with post and instance.
	 * @return string
	 */
	public static function build( array $items ) {
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//' . $host . '//blipsite-events ' . BLIPEV_VERSION . '//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::esc( get_bloginfo( 'name' ) ),
		);
		$stamp = gmdate( 'Ymd\THis\Z' );
		$utc   = new DateTimeZone( 'UTC' );
		foreach ( $items as $it ) {
			$post    = $it['post'];
			$inst    = $it['instance'];
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:pco-' . $inst->pco_id . '@' . $host;
			$lines[] = 'DTSTAMP:' . $stamp;
			if ( $inst->all_day ) {
				$lines[] = 'DTSTART;VALUE=DATE:' . $inst->start->format( 'Ymd' );
				$lines[] = 'DTEND;VALUE=DATE:' . $inst->end->format( 'Ymd' );
			} else {
				$lines[] = 'DTSTART:' . $inst->start->setTimezone( $utc )->format( 'Ymd\THis\Z' );
				$lines[] = 'DTEND:' . $inst->end->setTimezone( $utc )->format( 'Ymd\THis\Z' );
			}
			$lines[] = 'SUMMARY:' . self::esc( BLIPEV_Renderer::title( $post ) );
			if ( $inst->location ) {
				$lines[] = 'LOCATION:' . self::esc( $inst->location );
			}
			$desc    = wp_strip_all_tags( $post->post_excerpt ? $post->post_excerpt : $post->post_content );
			$lines[] = 'DESCRIPTION:' . self::esc( trim( $desc ) );
			$lines[] = 'URL:' . esc_url_raw( BLIPEV_Renderer::event_url( $post, $inst ) );
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( array( __CLASS__, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * Escape text for iCalendar.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function esc( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		return str_replace( array( '\\', ';', ',', "\r\n", "\n" ), array( '\\\\', '\;', '\,', '\n', '\n' ), $text );
	}

	/**
	 * Fold lines longer than 75 octets.
	 *
	 * @param string $line Line.
	 * @return string
	 */
	private static function fold( $line ) {
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}
		$out = '';
		$cur = '';
		foreach ( preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY ) as $ch ) {
			if ( strlen( $cur . $ch ) > 74 ) {
				$out .= $cur . "\r\n ";
				$cur  = '';
			}
			$cur .= $ch;
		}
		return $out . $cur;
	}
}
