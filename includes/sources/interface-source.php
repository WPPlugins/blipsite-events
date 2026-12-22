<?php
/**
 * Contract for a Planning Center data source.
 *
 * The free plugin ships the Calendar source. Pro registers more (Registrations,
 * Groups) through the `blipev_sources` filter.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

interface BLIPEV_Source {

	/**
	 * Machine id, e.g. "calendar".
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public function label();

	/**
	 * Pull from Planning Center and store locally.
	 *
	 * @param BLIPEV_API_Client $client Read-only API client.
	 * @return array|WP_Error Summary counts, e.g. array( 'events' => 25 ).
	 */
	public function sync( BLIPEV_API_Client $client );
}
