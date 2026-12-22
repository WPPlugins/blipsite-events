<?php
/**
 * Runs every registered source on a schedule.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sync orchestration, locking and WP-Cron scheduling.
 */
class BLIPEV_Sync {

	const HOOK = 'blipev_sync_event';
	const LOCK = 'blipev_sync_lock';

	/**
	 * Hook up.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'ensure_scheduled' ) );
	}

	/**
	 * Re-create the cron event if it went missing (for example after a migration).
	 */
	public static function ensure_scheduled() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	/**
	 * Extra cron intervals.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function schedules( $schedules ) {
		$schedules['blipev_15min'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes', 'blipsite-events' ),
		);
		return $schedules;
	}

	/**
	 * (Re)schedule the recurring sync.
	 */
	public static function schedule() {
		$interval = BLIPEV_Settings::get( 'sync_interval', 'hourly' );
		if ( ! in_array( $interval, array( 'blipev_15min', 'hourly', 'twicedaily', 'daily' ), true ) ) {
			$interval = 'hourly';
		}
		$current = wp_get_schedule( self::HOOK );
		if ( $current === $interval ) {
			return;
		}
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_event( time() + MINUTE_IN_SECONDS, $interval, self::HOOK );
	}

	/**
	 * Remove the cron event.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Registered sources.
	 *
	 * @return BLIPEV_Source[]
	 */
	public static function sources() {
		$sources = array( new BLIPEV_Calendar_Source() );
		/**
		 * Add data sources. Pro adds Registrations and Groups.
		 *
		 * @param BLIPEV_Source[] $sources Sources.
		 */
		$sources = apply_filters( 'blipev_sources', $sources );
		return array_filter(
			(array) $sources,
			function ( $s ) {
				return $s instanceof BLIPEV_Source;
			}
		);
	}

	/**
	 * Run a full sync.
	 *
	 * @return array|WP_Error Results keyed by source id.
	 */
	public static function run() {
		if ( get_transient( self::LOCK ) ) {
			return new WP_Error( 'blipev_locked', __( 'A sync is already running. Try again in a few minutes.', 'blipsite-events' ) );
		}
		$client = BLIPEV_API_Client::from_settings();
		if ( is_wp_error( $client ) ) {
			BLIPEV_Settings::set_status(
				array(
					'last_run'   => time(),
					'last_error' => $client->get_error_message(),
				)
			);
			return $client;
		}

		set_transient( self::LOCK, 1, 10 * MINUTE_IN_SECONDS );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		$results = array();
		$error   = null;
		foreach ( self::sources() as $source ) {
			$result = $source->sync( $client );
			if ( is_wp_error( $result ) ) {
				$error = $result;
				break;
			}
			$results[ $source->id() ] = $result;
		}
		delete_transient( self::LOCK );

		$status = array(
			'last_run' => time(),
			'requests' => $client->request_count,
		);
		if ( $error ) {
			$status['last_error'] = $error->get_error_message();
		} else {
			$status['last_success'] = time();
			$status['last_error']   = '';
			$status['results']      = $results;
		}
		BLIPEV_Settings::set_status( $status );

		// Rendered blocks are cached; clear them.
		BLIPEV_Query::flush_cache();

		do_action( 'blipev_sync_complete', $results, $error );
		return $error ? $error : $results;
	}
}
