<?php
/**
 * Main plugin bootstrap.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires everything together.
 */
class BLIPEV_Plugin {

	/**
	 * Instance.
	 *
	 * @var BLIPEV_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get (and on first call, boot) the plugin.
	 *
	 * @return BLIPEV_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Is a Pro add-on active? Pro hooks this filter.
	 *
	 * @return bool
	 */
	public static function is_pro() {
		return (bool) apply_filters( 'blipev_is_pro', false );
	}

	/**
	 * Register hooks.
	 */
	private function boot() {
		BLIPEV_Upgrade::move_old_names();
		BLIPEV_Post_Types::init();
		BLIPEV_Sync::init();
		BLIPEV_Event_Page::init();
		BLIPEV_Ical::init();
		BLIPEV_Blocks::init();
		BLIPEV_Shortcodes::init();
		if ( is_admin() ) {
			BLIPEV_Admin::init();
		}

		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 1 );
		add_action( 'init', array( __CLASS__, 'maybe_flush_rewrites' ), 99 );

		/**
		 * Fires once the free plugin is loaded. Pro hooks in here.
		 */
		do_action( 'blipev_loaded' );
	}

	/**
	 * Create or update the database table after an update.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'blipev_db_version' ) !== BLIPEV_DB_VERSION ) {
			BLIPEV_Instances::install();
		}
	}

	/**
	 * Flush rewrite rules once after the event address changes.
	 */
	public static function maybe_flush_rewrites() {
		if ( get_option( 'blipev_flush_rewrites' ) ) {
			delete_option( 'blipev_flush_rewrites' );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Activation.
	 */
	public static function activate() {
		BLIPEV_Upgrade::move_old_names();
		BLIPEV_Instances::install();
		BLIPEV_Sync::init();
		BLIPEV_Sync::schedule();
		update_option( 'blipev_flush_rewrites', 1 );
	}

	/**
	 * Deactivation.
	 */
	public static function deactivate() {
		BLIPEV_Sync::unschedule();
		flush_rewrite_rules( false );
	}
}
