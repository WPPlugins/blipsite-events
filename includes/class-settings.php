<?php
/**
 * Settings storage with defaults.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * All plugin settings live in one option array.
 */
class BLIPEV_Settings {

	const OPTION = 'blipev_settings';
	const STATUS = 'blipev_sync_status';

	/**
	 * Defaults for every setting.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array(
			// Connection.
			'app_id'          => '',
			'secret'          => '', // Encrypted.
			// Sources.
			'include_tags'    => array(), // PCO tag ids. Empty means all.
			'hide_tags'       => array(), // PCO tag ids never shown.
			'campus_group'    => '',      // PCO tag group id used as campus filter.
			'show_link_only'  => false,   // List "link only" events too.
			// Sync.
			'sync_interval'   => 'hourly',
			'copy_images'     => true,
			'horizon_days'    => 365,
			// Display.
			'default_layout'  => 'list',
			'events_page_id'  => 0,
			'single_pages'    => true,
			'event_slug'      => 'events',
			'register_direct' => false,
			'service_tag'     => '',
			'service_times'   => '',
			'service_address' => '',
			'watch_url'       => '',
			'contacts'        => array(), // List of array( tag, name, email ).
			// Design.
			'look'            => 'brand', // brand (the built-in look) | theme.
			'accent'          => '',      // Main color. Empty: the look's own.
			'radius'          => 14,      // Corners in pixels.
			'show_image'      => true,
			'show_time'       => true,
			'show_location'   => true,
			'design_saved'    => false,   // The Design screen has been saved at least once.
		);
		/**
		 * Defaults for settings an add-on keeps alongside these.
		 *
		 * @param array $defaults Setting => default.
		 */
		return (array) apply_filters( 'blipev_settings_defaults', $defaults );
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $fallback Fallback.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Save a set of settings (merged over current ones).
	 *
	 * @param array $values Values to store.
	 */
	public static function update( array $values ) {
		$current = get_option( self::OPTION, array() );
		if ( ! is_array( $current ) ) {
			$current = array();
		}
		update_option( self::OPTION, array_merge( $current, $values ) );
	}

	/**
	 * Decrypted API credentials.
	 *
	 * @return array{0:string,1:string}
	 */
	public static function credentials() {
		$app_id = (string) self::get( 'app_id', '' );
		$secret = BLIPEV_Crypto::decrypt( (string) self::get( 'secret', '' ) );
		return array( $app_id, (string) $secret );
	}

	/**
	 * Whether a personal access token is saved.
	 *
	 * @return bool
	 */
	public static function has_pat() {
		list( $id, $secret ) = self::credentials();
		return '' !== $id && '' !== $secret;
	}

	/**
	 * Whether the site can talk to Planning Center, by sign-in or personal access token.
	 *
	 * @return bool
	 */
	public static function has_credentials() {
		return BLIPEV_OAuth::has_tokens() || self::has_pat();
	}

	/**
	 * Last sync status.
	 *
	 * @return array
	 */
	public static function status() {
		$status = get_option( self::STATUS, array() );
		return is_array( $status ) ? $status : array();
	}

	/**
	 * Update sync status.
	 *
	 * @param array $values Values.
	 */
	public static function set_status( array $values ) {
		update_option( self::STATUS, array_merge( self::status(), $values ), false );
	}
}
