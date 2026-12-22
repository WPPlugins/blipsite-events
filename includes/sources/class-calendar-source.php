<?php
/**
 * Planning Center Calendar source.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Syncs Calendar events that are published to Church Center.
 */
class BLIPEV_Calendar_Source implements BLIPEV_Source {

	/**
	 * Max instance pages per event (100 per page).
	 */
	const MAX_INSTANCE_PAGES = 3;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'calendar';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Calendar events', 'blipsite-events' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param BLIPEV_API_Client $client Client.
	 */
	public function sync( BLIPEV_API_Client $client ) {
		$settings = BLIPEV_Settings::all();

		// 1. Tags and tag groups, so admin pickers list every tag.
		$tag_map = $this->sync_tags( $client );
		if ( is_wp_error( $tag_map ) ) {
			return $tag_map;
		}

		// 2. Future events published to Church Center.
		$events = $client->get_all(
			'/calendar/v2/events',
			array(
				'filter'                          => 'future',
				'where[visible_in_church_center]' => 'true',
				'include'                         => 'tags',
				'per_page'                        => 100,
			)
		);
		if ( is_wp_error( $events ) ) {
			return $events;
		}
		$included = BLIPEV_API_Client::index_included( $events['included'] );

		$include_tags = array_map( 'strval', (array) $settings['include_tags'] );
		$hide_tags    = array_map( 'strval', (array) $settings['hide_tags'] );
		$horizon      = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS * max( 7, (int) $settings['horizon_days'] ) );

		$seen     = array();
		$counts   = array(
			'events'    => 0,
			'instances' => 0,
			'skipped'   => 0,
			'images'    => 0,
		);
		$warnings = array();

		foreach ( $events['data'] as $event ) {
			$attr = isset( $event['attributes'] ) ? $event['attributes'] : array();

			// Belt and braces: never store an event hidden from Church Center.
			if ( empty( $attr['visible_in_church_center'] ) ) {
				++$counts['skipped'];
				continue;
			}

			$tag_ids = array();
			if ( ! empty( $event['relationships']['tags']['data'] ) ) {
				foreach ( $event['relationships']['tags']['data'] as $rel ) {
					$tag_ids[] = (string) $rel['id'];
					// Tags without a group are only discoverable through events.
					if ( ! isset( $tag_map[ $rel['id'] ] ) && isset( $included[ 'Tag:' . $rel['id'] ] ) ) {
						$tag_map[ $rel['id'] ] = $this->upsert_tag( $included[ 'Tag:' . $rel['id'] ], null );
					}
				}
			}

			if ( array_intersect( $tag_ids, $hide_tags ) ) {
				++$counts['skipped'];
				continue;
			}
			if ( $include_tags && ! array_intersect( $tag_ids, $include_tags ) ) {
				++$counts['skipped'];
				continue;
			}

			$instances = $this->fetch_instances( $client, $event['id'], $horizon );
			if ( is_wp_error( $instances ) ) {
				$warnings[] = $instances->get_error_message();
				continue;
			}
			if ( ! $instances ) {
				++$counts['skipped'];
				continue;
			}

			$post_id = $this->upsert_event( $event, $attr, $tag_ids, $tag_map );
			if ( is_wp_error( $post_id ) ) {
				$warnings[] = $post_id->get_error_message();
				continue;
			}
			$seen[] = $post_id;

			BLIPEV_Instances::replace_for_post( $post_id, $instances );
			$counts['instances'] += count( $instances );
			++$counts['events'];

			if ( $settings['copy_images'] ) {
				$img = BLIPEV_Images::sync_featured_image( $post_id, isset( $attr['image_url'] ) ? (string) $attr['image_url'] : '', $attr['name'] );
				if ( is_wp_error( $img ) ) {
					$warnings[] = sprintf( '%s: %s', $attr['name'], $img->get_error_message() );
				} elseif ( $img ) {
					++$counts['images'];
				}
			}

			/**
			 * After one Calendar event is stored. Pro uses this to join Registrations data.
			 *
			 * @param int   $post_id Post id.
			 * @param array $event   Raw JSON:API event resource.
			 * @param array $included Included resources indexed by "type:id".
			 */
			do_action( 'blipev_calendar_event_synced', $post_id, $event, $included );
		}

		$counts['unpublished'] = $this->unpublish_missing( $seen );
		$counts['warnings']    = $warnings;
		return $counts;
	}

	/**
	 * Fetch tag groups with their tags and store them as terms.
	 *
	 * @param BLIPEV_API_Client $client Client.
	 * @return array|WP_Error Map of PCO tag id => term id.
	 */
	private function sync_tags( BLIPEV_API_Client $client ) {
		$groups = $client->get_all(
			'/calendar/v2/tag_groups',
			array(
				'include'  => 'tags',
				'per_page' => 100,
			)
		);
		if ( is_wp_error( $groups ) ) {
			return $groups;
		}
		$included = BLIPEV_API_Client::index_included( $groups['included'] );
		$map      = array();
		$names    = array();
		foreach ( $groups['data'] as $group ) {
			$names[ $group['id'] ] = isset( $group['attributes']['name'] ) ? $group['attributes']['name'] : '';
			if ( empty( $group['relationships']['tags']['data'] ) ) {
				continue;
			}
			foreach ( $group['relationships']['tags']['data'] as $rel ) {
				if ( isset( $included[ 'Tag:' . $rel['id'] ] ) ) {
					$map[ $rel['id'] ] = $this->upsert_tag( $included[ 'Tag:' . $rel['id'] ], $group );
				}
			}
		}
		update_option( 'blipev_tag_groups', $names, false );
		return $map;
	}

	/**
	 * Create or update a term for a Planning Center tag.
	 *
	 * @param array      $tag   Tag resource.
	 * @param array|null $group Tag group resource.
	 * @return int Term id.
	 */
	private function upsert_tag( array $tag, $group ) {
		$attr = $tag['attributes'];
		$term = BLIPEV_Post_Types::term_for_pco_tag( $tag['id'] );
		if ( $term ) {
			if ( $term->name !== $attr['name'] ) {
				wp_update_term( $term->term_id, BLIPEV_Post_Types::TAG, array( 'name' => $attr['name'] ) );
			}
			$term_id = $term->term_id;
		} else {
			$created = wp_insert_term( $attr['name'], BLIPEV_Post_Types::TAG, array( 'slug' => sanitize_title( $attr['name'] . '-' . $tag['id'] ) ) );
			if ( is_wp_error( $created ) ) {
				$term_id = (int) $created->get_error_data( 'term_exists' );
			} else {
				$term_id = (int) $created['term_id'];
			}
			update_term_meta( $term_id, '_blipev_pco_id', (string) $tag['id'] );
		}
		update_term_meta( $term_id, '_blipev_color', isset( $attr['color'] ) ? sanitize_hex_color( $attr['color'] ) : '' );
		update_term_meta( $term_id, '_blipev_cc_category', ! empty( $attr['church_center_category'] ) ? 1 : 0 );
		if ( $group ) {
			update_term_meta( $term_id, '_blipev_group_id', (string) $group['id'] );
			update_term_meta( $term_id, '_blipev_group_name', isset( $group['attributes']['name'] ) ? $group['attributes']['name'] : '' );
		}
		return $term_id;
	}

	/**
	 * Future instances of one event, within the horizon (always at least the next one).
	 *
	 * @param BLIPEV_API_Client $client   Client.
	 * @param string         $event_id Event id.
	 * @param string         $horizon  UTC datetime.
	 * @return array|WP_Error Rows for BLIPEV_Instances.
	 */
	private function fetch_instances( BLIPEV_API_Client $client, $event_id, $horizon ) {
		$doc = $client->get_all(
			'/calendar/v2/events/' . rawurlencode( $event_id ) . '/event_instances',
			array(
				'filter'   => 'future',
				'include'  => 'event_times',
				'order'    => 'starts_at',
				'per_page' => 100,
			),
			self::MAX_INSTANCE_PAGES
		);
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$included = BLIPEV_API_Client::index_included( $doc['included'] );
		$rows     = array();
		foreach ( $doc['data'] as $inst ) {
			$a     = $inst['attributes'];
			$start = ! empty( $a['published_starts_at'] ) ? $a['published_starts_at'] : $a['starts_at'];
			$end   = ! empty( $a['published_ends_at'] ) ? $a['published_ends_at'] : $a['ends_at'];
			$start = gmdate( 'Y-m-d H:i:s', strtotime( $start ) );
			$end   = gmdate( 'Y-m-d H:i:s', strtotime( $end ) );
			if ( $rows && $start > $horizon ) {
				continue;
			}

			$times = array();
			if ( ! empty( $inst['relationships']['event_times']['data'] ) ) {
				foreach ( $inst['relationships']['event_times']['data'] as $rel ) {
					$t = isset( $included[ 'EventTime:' . $rel['id'] ] ) ? $included[ 'EventTime:' . $rel['id'] ]['attributes'] : null;
					if ( $t && ! empty( $t['visible_on_widget_and_ical'] ) ) {
						$times[] = array(
							'name'      => isset( $t['name'] ) ? $t['name'] : '',
							'starts_at' => $t['starts_at'],
							'ends_at'   => isset( $t['ends_at'] ) ? $t['ends_at'] : '',
						);
					}
				}
			}

			$rows[] = array(
				'pco_id'          => (string) $inst['id'],
				'starts_at'       => $start,
				'ends_at'         => $end,
				'all_day'         => ! empty( $a['all_day_event'] ),
				'location'        => isset( $a['location'] ) ? (string) $a['location'] : '',
				'cc_url'          => isset( $a['church_center_url'] ) ? esc_url_raw( $a['church_center_url'] ) : '',
				'recurrence'      => isset( $a['recurrence'] ) ? (string) $a['recurrence'] : '',
				'recurrence_desc' => isset( $a['recurrence_description'] ) ? (string) $a['recurrence_description'] : '',
				'times'           => $times,
			);
		}
		usort(
			$rows,
			function ( $x, $y ) {
				return strcmp( $x['starts_at'], $y['starts_at'] );
			}
		);
		return $rows;
	}

	/**
	 * Create or update the post for one event.
	 *
	 * @param array $event   Event resource.
	 * @param array $attr    Event attributes.
	 * @param array $tag_ids PCO tag ids.
	 * @param array $tag_map PCO tag id => term id.
	 * @return int|WP_Error
	 */
	private function upsert_event( array $event, array $attr, array $tag_ids, array $tag_map ) {
		$post_id = BLIPEV_Post_Types::post_for_pco_id( $event['id'] );
		// Planning Center calls the public description "details"; older API versions called it "description".
		$text = '';
		foreach ( array( 'details', 'description' ) as $key ) {
			if ( isset( $attr[ $key ] ) && '' !== trim( (string) $attr[ $key ] ) ) {
				$text = trim( (string) $attr[ $key ] );
				break;
			}
		}
		// Plain text arrives with line breaks only: turn those into paragraphs.
		if ( '' !== $text && false === strpos( $text, '<' ) ) {
			$text = wpautop( esc_html( $text ) );
		}
		$data = array(
			'post_type'    => BLIPEV_Post_Types::EVENT,
			'post_status'  => 'publish',
			'post_title'   => wp_strip_all_tags( (string) $attr['name'] ),
			'post_content' => wp_kses_post( $text ),
			'post_excerpt' => sanitize_textarea_field( isset( $attr['summary'] ) ? (string) $attr['summary'] : '' ),
		);
		// Skip unchanged events so the post is not re-saved every sync (that would
		// bump modified dates and make caching and SEO plugins purge and re-index).
		$hash = md5( wp_json_encode( array( $data, $tag_ids, isset( $attr['registration_url'] ) ? $attr['registration_url'] : '', ! empty( $attr['featured'] ), ! empty( $attr['link_only'] ) ) ) );
		if ( $post_id && 'publish' === get_post_status( $post_id ) && get_post_meta( $post_id, '_blipev_hash', true ) === $hash ) {
			return $post_id;
		}

		if ( $post_id ) {
			$data['ID'] = $post_id;
			$result     = wp_update_post( wp_slash( $data ), true );
		} else {
			$result = wp_insert_post( wp_slash( $data ), true );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$post_id = (int) $result;

		update_post_meta( $post_id, '_blipev_pco_id', (string) $event['id'] );
		update_post_meta( $post_id, '_blipev_source', 'calendar' );
		update_post_meta( $post_id, '_blipev_registration_url', isset( $attr['registration_url'] ) ? esc_url_raw( (string) $attr['registration_url'] ) : '' );
		update_post_meta( $post_id, '_blipev_featured', ! empty( $attr['featured'] ) ? 1 : 0 );
		update_post_meta( $post_id, '_blipev_link_only', ! empty( $attr['link_only'] ) ? 1 : 0 );
		update_post_meta( $post_id, '_blipev_tag_ids', $tag_ids );
		update_post_meta( $post_id, '_blipev_pco_updated', isset( $attr['updated_at'] ) ? (string) $attr['updated_at'] : '' );
		update_post_meta( $post_id, '_blipev_hash', $hash );

		$term_ids = array();
		foreach ( $tag_ids as $tid ) {
			if ( isset( $tag_map[ $tid ] ) ) {
				$term_ids[] = (int) $tag_map[ $tid ];
			}
		}
		wp_set_object_terms( $post_id, $term_ids, BLIPEV_Post_Types::TAG );

		return $post_id;
	}

	/**
	 * Events no longer public in Planning Center become drafts (never deleted),
	 * so old links can redirect to the events page.
	 *
	 * @param int[] $seen Post ids seen this sync.
	 * @return int Number unpublished.
	 */
	private function unpublish_missing( array $seen ) {
		$stale = get_posts(
			array(
				'post_type'      => BLIPEV_Post_Types::EVENT,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'post__not_in'   => $seen ? $seen : array( 0 ),
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'   => '_blipev_source',
						'value' => 'calendar',
					),
				),
			)
		);
		foreach ( $stale as $id ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'draft',
				)
			);
			BLIPEV_Instances::delete_for_post( $id );
		}
		return count( $stale );
	}
}
