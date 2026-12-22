<?php
/**
 * Finds upcoming events for blocks, shortcodes and feeds.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Query helper with a small cache that every sync clears.
 */
class BLIPEV_Query {

	/**
	 * Parse ids from a comma list, Church Center URL or pasted embed code.
	 * "3888", "3888, 3930", "https://x.churchcenter.com/calendar?tag=3888" all work.
	 *
	 * @param mixed $value Raw value.
	 * @return string[]
	 */
	public static function parse_ids( $value ) {
		if ( is_array( $value ) ) {
			$value = implode( ',', $value );
		}
		$value = (string) $value;
		if ( '' === trim( $value ) ) {
			return array();
		}
		$ids = array();
		// URL parameters first (category=, tag=, tag_ids[]=, categories=).
		if ( preg_match_all( '/(?:category|categories|tag|tags|tag_ids(?:%5B%5D|\[\])?)=([0-9,%2C]+)/i', $value, $m ) ) {
			foreach ( $m[1] as $chunk ) {
				$ids = array_merge( $ids, preg_split( '/,|%2C/i', $chunk ) );
			}
		} elseif ( preg_match( '#https?://#i', $value ) ) {
			// A URL without a recognised parameter: take a trailing numeric path segment.
			if ( preg_match( '#/(\d+)(?:[/?\#"\']|$)#', $value, $mm ) ) {
				$ids[] = $mm[1];
			}
		} else {
			$ids = preg_split( '/[\s,]+/', $value );
		}
		$ids = array_filter( array_map( 'trim', $ids ), 'ctype_digit' );
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Term ids for Planning Center tag ids.
	 *
	 * @param string[] $pco_ids Tag ids.
	 * @return int[]
	 */
	public static function term_ids( array $pco_ids ) {
		$out = array();
		foreach ( $pco_ids as $id ) {
			$term = BLIPEV_Post_Types::term_for_pco_tag( $id );
			if ( $term ) {
				$out[] = (int) $term->term_id;
			}
		}
		return $out;
	}

	/**
	 * Upcoming events.
	 *
	 * @param array $args {
	 *     @type string|array $category        Church Center category ids (tag ids).
	 *     @type string|array $tags            More tag ids (combined with category as "any of").
	 *     @type string|array $hide_tags       Tag ids to leave out.
	 *     @type int          $count           Max items.
	 *     @type bool         $group_recurring Show a repeating event once (its next date).
	 *     @type bool         $featured_only   Only events marked Featured in Planning Center.
	 *     @type int          $days            Only events starting within this many days (0 = no limit).
	 * }
	 * @return array[] Items: post, instance, tags.
	 */
	public static function upcoming( array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'category'        => '',
				'tags'            => '',
				'hide_tags'       => '',
				'count'           => 10,
				'group_recurring' => true,
				'featured_only'   => false,
				'days'            => 0,
			)
		);

		$cache_key = 'blipev_q_' . self::generation() . '_' . md5( wp_json_encode( $args ) . gmdate( 'YmdH' ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return self::hydrate_items( $cached );
		}

		$want = array_merge( self::parse_ids( $args['category'] ), self::parse_ids( $args['tags'] ) );
		$hide = self::parse_ids( $args['hide_tags'] );

		$post_query = array(
			'post_type'        => BLIPEV_Post_Types::EVENT,
			'post_status'      => 'publish',
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'tax_query'        => array(), // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_query'       => array(), // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		if ( $want ) {
			$terms = self::term_ids( $want );
			if ( ! $terms ) {
				return array();
			}
			$post_query['tax_query'][] = array(
				'taxonomy' => BLIPEV_Post_Types::TAG,
				'field'    => 'term_id',
				'terms'    => $terms,
			);
		}
		if ( $hide ) {
			$terms = self::term_ids( $hide );
			if ( $terms ) {
				$post_query['tax_query'][] = array(
					'taxonomy' => BLIPEV_Post_Types::TAG,
					'field'    => 'term_id',
					'terms'    => $terms,
					'operator' => 'NOT IN',
				);
			}
		}
		if ( ! BLIPEV_Settings::get( 'show_link_only' ) ) {
			$post_query['meta_query'][] = array(
				'relation' => 'OR',
				array(
					'key'     => '_blipev_link_only',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => '_blipev_link_only',
					'value' => '0',
				),
			);
		}
		if ( $args['featured_only'] ) {
			$post_query['meta_query'][] = array(
				'key'   => '_blipev_featured',
				'value' => '1',
			);
		}

		$post_ids = get_posts( apply_filters( 'blipev_query_post_args', $post_query, $args ) );
		if ( ! $post_ids ) {
			set_transient( $cache_key, array(), HOUR_IN_SECONDS );
			return array();
		}

		$count = max( 1, min( 100, (int) $args['count'] ) );
		$until = $args['days'] ? gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS * (int) $args['days'] ) : '';
		$rows  = BLIPEV_Instances::upcoming( $post_ids, $args['group_recurring'] ? 2000 : $count, $until );

		$pairs = array();
		$used  = array();
		foreach ( $rows as $row ) {
			if ( $args['group_recurring'] && isset( $used[ $row->post_id ] ) ) {
				continue;
			}
			$used[ $row->post_id ] = true;
			$pairs[]               = array( (int) $row->post_id, (string) $row->pco_id );
			if ( count( $pairs ) >= $count ) {
				break;
			}
		}
		set_transient( $cache_key, $pairs, HOUR_IN_SECONDS );
		return self::hydrate_items( $pairs );
	}

	/**
	 * Turn cached (post id, instance id) pairs into full items.
	 *
	 * @param array $pairs Pairs.
	 * @return array[]
	 */
	private static function hydrate_items( array $pairs ) {
		$items = array();
		foreach ( $pairs as $pair ) {
			$post     = get_post( $pair[0] );
			$instance = BLIPEV_Instances::get_by_pco_id( $pair[1] );
			if ( ! $post || ! $instance ) {
				continue;
			}
			$items[] = array(
				'post'     => $post,
				'instance' => $instance,
				'tags'     => self::tags_for_post( $post->ID ),
			);
		}
		return $items;
	}

	/**
	 * Tags for one event.
	 *
	 * @param int $post_id Post id.
	 * @return array[] id, name, color, group_id.
	 */
	public static function tags_for_post( $post_id ) {
		$terms = get_the_terms( $post_id, BLIPEV_Post_Types::TAG );
		$out   = array();
		if ( ! $terms || is_wp_error( $terms ) ) {
			return $out;
		}
		foreach ( $terms as $t ) {
			$out[] = array(
				'id'       => (string) get_term_meta( $t->term_id, '_blipev_pco_id', true ),
				'name'     => $t->name,
				'color'    => (string) get_term_meta( $t->term_id, '_blipev_color', true ),
				'group_id' => (string) get_term_meta( $t->term_id, '_blipev_group_id', true ),
				'category' => (bool) get_term_meta( $t->term_id, '_blipev_cc_category', true ),
			);
		}
		return $out;
	}

	/**
	 * Cache generation number.
	 *
	 * @return int
	 */
	private static function generation() {
		return (int) get_option( 'blipev_cache_gen', 1 );
	}

	/**
	 * Invalidate cached queries.
	 */
	public static function flush_cache() {
		update_option( 'blipev_cache_gen', self::generation() + 1, false );
	}
}
