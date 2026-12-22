<?php
/**
 * Event post type and Planning Center tag taxonomy.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers blipev_event and blipev_tag.
 */
class BLIPEV_Post_Types {

	const EVENT = 'blipev_event';
	const TAG   = 'blipev_tag';

	/**
	 * Hook up.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'admin_notices', array( __CLASS__, 'edit_notice' ) );
	}

	/**
	 * Register post type and taxonomy.
	 */
	public static function register() {
		$single = (bool) BLIPEV_Settings::get( 'single_pages', true );
		$slug   = sanitize_title( BLIPEV_Settings::get( 'event_slug', 'events' ) );
		if ( '' === $slug ) {
			$slug = 'events';
		}

		register_post_type(
			self::EVENT,
			array(
				'labels'              => array(
					'name'          => __( 'Synced events', 'blipsite-events' ),
					'singular_name' => __( 'Event', 'blipsite-events' ),
					'menu_name'     => __( 'Synced events', 'blipsite-events' ),
					'edit_item'     => __( 'View synced event', 'blipsite-events' ),
					'search_items'  => __( 'Search events', 'blipsite-events' ),
					'not_found'     => __( 'No events synced yet.', 'blipsite-events' ),
				),
				'public'              => $single,
				'publicly_queryable'  => $single,
				'exclude_from_search' => ! $single,
				'show_ui'             => true,
				'show_in_menu'        => 'blipev-settings',
				'show_in_rest'        => true,
				'has_archive'         => false,
				'rewrite'             => array(
					'slug'       => $slug,
					'with_front' => false,
				),
				'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
				'capability_type'     => 'post',
				'capabilities'        => array( 'create_posts' => 'do_not_allow' ),
				'map_meta_cap'        => true,
			)
		);

		register_taxonomy(
			self::TAG,
			self::EVENT,
			array(
				'labels'            => array(
					'name'          => __( 'Planning Center tags', 'blipsite-events' ),
					'singular_name' => __( 'Planning Center tag', 'blipsite-events' ),
				),
				'public'            => false,
				'show_ui'           => true,
				'show_in_menu'      => false,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'hierarchical'      => false,
				'rewrite'           => false,
			)
		);
	}

	/**
	 * Explain on the edit screen that Planning Center is the source of truth.
	 */
	public static function edit_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::EVENT !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'This event comes from Planning Center. Edit it there; changes made here are replaced at the next sync.', 'blipsite-events' ) . '</p></div>';
	}

	/**
	 * Find the post for a Planning Center event id.
	 *
	 * @param string $pco_id Planning Center event id.
	 * @return int Post id or 0.
	 */
	public static function post_for_pco_id( $pco_id ) {
		$ids = get_posts(
			array(
				'post_type'        => self::EVENT,
				'post_status'      => 'any',
				'meta_key'         => '_blipev_pco_id', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'       => (string) $pco_id, // phpcs:ignore WordPress.DB.SlowDBQuery
				'fields'           => 'ids',
				'posts_per_page'   => 1,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Find the term for a Planning Center tag id.
	 *
	 * @param string $pco_tag_id Tag id.
	 * @return WP_Term|null
	 */
	public static function term_for_pco_tag( $pco_tag_id ) {
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAG,
				'hide_empty' => false,
				'meta_key'   => '_blipev_pco_id', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value' => (string) $pco_tag_id, // phpcs:ignore WordPress.DB.SlowDBQuery
				'number'     => 1,
			)
		);
		return ( ! is_wp_error( $terms ) && $terms ) ? $terms[0] : null;
	}

	/**
	 * All synced tags with their Planning Center data, for admin pickers.
	 *
	 * @return array[] Each: id (PCO), name, color, group, group_id, category.
	 */
	public static function all_tags() {
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAG,
				'hide_empty' => false,
			)
		);
		$out   = array();
		if ( is_wp_error( $terms ) ) {
			return $out;
		}
		foreach ( $terms as $t ) {
			$out[] = array(
				'id'       => (string) get_term_meta( $t->term_id, '_blipev_pco_id', true ),
				'term_id'  => $t->term_id,
				'name'     => $t->name,
				'color'    => (string) get_term_meta( $t->term_id, '_blipev_color', true ),
				'group'    => (string) get_term_meta( $t->term_id, '_blipev_group_name', true ),
				'group_id' => (string) get_term_meta( $t->term_id, '_blipev_group_id', true ),
				'category' => (bool) get_term_meta( $t->term_id, '_blipev_cc_category', true ),
				'count'    => (int) $t->count,
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return strcasecmp( $a['group'] . $a['name'], $b['group'] . $b['name'] );
			}
		);
		return $out;
	}
}
