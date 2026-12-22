<?php
/**
 * Event occurrences table.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Each Planning Center event instance (one date of an event) is a row here,
 * linked to the event's post. Times are stored in UTC.
 */
class BLIPEV_Instances {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'blipev_instances';
	}

	/**
	 * Create or upgrade the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			pco_id varchar(40) NOT NULL,
			starts_at datetime NOT NULL,
			ends_at datetime NOT NULL,
			all_day tinyint(1) NOT NULL DEFAULT 0,
			location text NULL,
			cc_url varchar(255) NULL,
			recurrence varchar(40) NULL,
			recurrence_desc varchar(255) NULL,
			times longtext NULL,
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY starts_at (starts_at),
			KEY ends_at (ends_at)
			) {$charset};"
		);
		update_option( 'blipev_db_version', BLIPEV_DB_VERSION );
	}

	/**
	 * Drop the table (uninstall).
	 */
	public static function uninstall() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table() ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Replace all occurrences of one event.
	 *
	 * @param int   $post_id Post id.
	 * @param array $rows    Rows with keys matching the columns.
	 */
	public static function replace_for_post( $post_id, array $rows ) {
		global $wpdb;
		$table = self::table();
		$wpdb->delete( $table, array( 'post_id' => (int) $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $row ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'post_id'         => (int) $post_id,
					'pco_id'          => (string) $row['pco_id'],
					'starts_at'       => $row['starts_at'],
					'ends_at'         => $row['ends_at'],
					'all_day'         => $row['all_day'] ? 1 : 0,
					'location'        => (string) $row['location'],
					'cc_url'          => (string) $row['cc_url'],
					'recurrence'      => (string) $row['recurrence'],
					'recurrence_desc' => (string) $row['recurrence_desc'],
					'times'           => wp_json_encode( $row['times'] ),
				),
				array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
			);
		}
	}

	/**
	 * Delete occurrences of one event.
	 *
	 * @param int $post_id Post id.
	 */
	public static function delete_for_post( $post_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'post_id' => (int) $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Upcoming occurrences of one event.
	 *
	 * @param int $post_id Post id.
	 * @param int $limit   Max rows.
	 * @return object[]
	 */
	public static function upcoming_for_post( $post_id, $limit = 10 ) {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE post_id = %d AND ends_at >= %s ORDER BY starts_at ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$post_id,
				gmdate( 'Y-m-d H:i:s' ),
				$limit
			)
		);
		return array_map( array( __CLASS__, 'hydrate' ), (array) $rows );
	}

	/**
	 * One occurrence by Planning Center instance id.
	 *
	 * @param string $pco_id Instance id.
	 * @return object|null
	 */
	public static function get_by_pco_id( $pco_id ) {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE pco_id = %s", $pco_id ) ); // phpcs:ignore WordPress.DB
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Upcoming occurrences across many events.
	 *
	 * @param int[]|null $post_ids Restrict to these posts, or null for all.
	 * @param int        $limit    Max rows.
	 * @param string     $until    Optional UTC datetime upper bound.
	 * @return object[]
	 */
	public static function upcoming( $post_ids = null, $limit = 200, $until = '' ) {
		global $wpdb;
		if ( is_array( $post_ids ) && ! $post_ids ) {
			return array();
		}
		$table  = self::table();
		$where  = 'ends_at >= %s';
		$params = array( gmdate( 'Y-m-d H:i:s' ) );
		if ( is_array( $post_ids ) ) {
			$post_ids = array_map( 'intval', $post_ids );
			$where   .= ' AND post_id IN (' . implode( ',', array_fill( 0, count( $post_ids ), '%d' ) ) . ')';
			$params   = array_merge( $params, $post_ids );
		}
		if ( $until ) {
			$where   .= ' AND starts_at <= %s';
			$params[] = $until;
		}
		$params[] = (int) $limit;
		$sql      = "SELECT * FROM {$table} WHERE {$where} ORDER BY starts_at ASC, id ASC LIMIT %d";
		$rows     = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB
		return array_map( array( __CLASS__, 'hydrate' ), (array) $rows );
	}

	/**
	 * Decode JSON columns and add DateTime objects in the site's time zone.
	 *
	 * @param object $row DB row.
	 * @return object
	 */
	public static function hydrate( $row ) {
		$tz         = wp_timezone();
		$utc        = new DateTimeZone( 'UTC' );
		$row->start = ( new DateTimeImmutable( $row->starts_at, $utc ) )->setTimezone( $tz );
		$row->end   = ( new DateTimeImmutable( $row->ends_at, $utc ) )->setTimezone( $tz );
		$times      = json_decode( (string) $row->times, true );
		$row->times = array();
		foreach ( is_array( $times ) ? $times : array() as $t ) {
			if ( empty( $t['starts_at'] ) ) {
				continue;
			}
			$row->times[] = array(
				'name'  => isset( $t['name'] ) ? $t['name'] : '',
				'start' => ( new DateTimeImmutable( $t['starts_at'] ) )->setTimezone( $tz ),
				'end'   => empty( $t['ends_at'] ) ? null : ( new DateTimeImmutable( $t['ends_at'] ) )->setTimezone( $tz ),
			);
		}
		$row->all_day = (bool) $row->all_day;
		return $row;
	}
}
