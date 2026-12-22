<?php
/**
 * Removes plugin data. Media Library images copied from Planning Center are kept.
 *
 * @package BlipsiteEvents
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// End the Planning Center sign-in so no working tokens are left behind.
if ( get_option( 'blipev_oauth' ) ) {
	if ( ! defined( 'BLIPEV_VERSION' ) ) {
		define( 'BLIPEV_VERSION', 'uninstall' );
	}
	require_once __DIR__ . '/includes/class-settings.php';
	require_once __DIR__ . '/includes/class-crypto.php';
	require_once __DIR__ . '/includes/class-oauth.php';
	BLIPEV_OAuth::disconnect();
}

$blipev_posts = get_posts(
	array(
		'post_type'      => 'blipev_event',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $blipev_posts as $blipev_id ) {
	wp_delete_post( $blipev_id, true );
}

$blipev_terms = $wpdb->get_col( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->term_taxonomy} t WHERE t.taxonomy = %s", 'blipev_tag' ) ); // phpcs:ignore WordPress.DB
foreach ( $blipev_terms as $blipev_term_id ) {
	$wpdb->delete( $wpdb->termmeta, array( 'term_id' => (int) $blipev_term_id ) ); // phpcs:ignore WordPress.DB
	$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => (int) $blipev_term_id ) ); // phpcs:ignore WordPress.DB
	$wpdb->delete(
		$wpdb->term_taxonomy,
		array(
			'term_id'  => (int) $blipev_term_id,
			'taxonomy' => 'blipev_tag',
		)
	); // phpcs:ignore WordPress.DB
	$wpdb->delete( $wpdb->terms, array( 'term_id' => (int) $blipev_term_id ) ); // phpcs:ignore WordPress.DB
}

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}blipev_instances" ); // phpcs:ignore WordPress.DB

foreach ( array( 'blipev_settings', 'blipev_oauth', 'blipev_oauth_lock', 'blipev_sync_status', 'blipev_db_version', 'blipev_tag_groups', 'blipev_cache_gen', 'blipev_flush_rewrites', 'blipev_names_moved' ) as $blipev_opt ) {
	delete_option( $blipev_opt );
}
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_blipev\_%' OR option_name LIKE '\_transient\_timeout\_blipev\_%'" ); // phpcs:ignore WordPress.DB
wp_clear_scheduled_hook( 'blipev_sync_event' );
