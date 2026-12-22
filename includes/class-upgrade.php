<?php
/**
 * One-time move from the plugin's earlier internal names.
 *
 * Before 1.0.0 was listed on WordPress.org, the plugin stored everything under a
 * shorter prefix. Sites that installed it from the website keep their settings,
 * Planning Center connection, events and license by having them renamed once.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renames stored data from the earlier prefix, once.
 */
class BLIPEV_Upgrade {

	/**
	 * Set once the move has been checked or done.
	 */
	const DONE = 'blipev_names_moved';

	/**
	 * The earlier prefix.
	 */
	const OLD = 'ces';

	/**
	 * Move everything stored under the earlier prefix, if there is anything.
	 */
	public static function move_old_names() {
		if ( get_option( self::DONE ) ) {
			return;
		}
		$old = self::OLD;
		if ( false === get_option( $old . '_settings' ) && false === get_option( $old . '_db_version' ) ) {
			update_option( self::DONE, 1 );
			return;
		}

		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		// Options, including the encrypted Planning Center connection and the Pro license.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $old . '_' ) . '%' ) );
		foreach ( (array) $names as $name ) {
			$new = 'blipev_' . substr( $name, strlen( $old ) + 1 );
			if ( false === get_option( $new ) ) {
				update_option( $new, get_option( $name ) );
			}
			delete_option( $name );
		}

		$settings = get_option( 'blipev_settings' );
		if ( is_array( $settings ) && isset( $settings['look'] ) && 'theme' !== $settings['look'] ) {
			$settings['look'] = 'brand';
		}
		if ( is_array( $settings ) && ! empty( $settings['custom_css'] ) ) {
			// Own CSS written for the earlier class names.
			$settings['custom_css'] = preg_replace( '/(\.|--)' . $old . '(?=[^A-Za-z0-9_]|$)/', '$1blipev', (string) $settings['custom_css'] );
		}
		if ( is_array( $settings ) ) {
			update_option( 'blipev_settings', $settings );
		}

		// Synced events and groups, their tags and their details.
		foreach ( array( 'event', 'group' ) as $type ) {
			$wpdb->update( $wpdb->posts, array( 'post_type' => 'blipev_' . $type ), array( 'post_type' => $old . '_' . $type ) );
		}
		foreach ( array( 'tag', 'group_type' ) as $tax ) {
			$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => 'blipev_' . $tax ), array( 'taxonomy' => $old . '_' . $tax ) );
		}
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_key = CONCAT( '_blipev_', SUBSTRING( meta_key, %d ) ) WHERE meta_key LIKE %s",
				strlen( $old ) + 3,
				$wpdb->esc_like( '_' . $old . '_' ) . '%'
			)
		);

		// Pages that show events with the earlier block or shortcode names.
		$swaps = array(
			'wp:' . $old . '/'         => 'wp:blipev/',
			'[centerpress_'            => '[blipsite_',
			'[pco_events'              => '[blipsite_events',
			'[pco_next_service'        => '[blipsite_next_service',
			'[pco_signups'             => '[blipsite_signups',
			'[pco_groups'              => '[blipsite_groups',
		);
		foreach ( $swaps as $from => $to ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = REPLACE( post_content, %s, %s ) WHERE post_content LIKE %s", $from, $to, '%' . $wpdb->esc_like( $from ) . '%' ) );
		}

		// The table of event dates.
		$old_table = $wpdb->prefix . $old . '_instances';
		$new_table = $wpdb->prefix . 'blipev_instances';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_table ) ) === $old_table ) {
			// An empty new table may already have been made when the plugin was switched on.
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_table ) ) === $new_table
				&& 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $new_table ) ) ) {
				$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $new_table ) );
			}
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_table ) ) !== $new_table ) {
				$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old_table, $new_table ) );
			}
		}
		// phpcs:enable

		// Scheduled jobs under the earlier names.
		wp_clear_scheduled_hook( $old . '_sync_event' );
		wp_clear_scheduled_hook( $old . '_pro_license_check' );

		// The earlier copy of the plugin, if it is still switched on beside this one.
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active( 'centerpress/centerpress.php' ) ) {
			deactivate_plugins( 'centerpress/centerpress.php', true );
		}

		update_option( 'blipev_flush_rewrites', 1 );
		wp_cache_flush();
		update_option( self::DONE, 1 );
	}
}
