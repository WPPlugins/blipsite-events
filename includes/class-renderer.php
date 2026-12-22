<?php
/**
 * Server-side HTML for events. Everything renders on the server so content is
 * there on first paint, at the height of its content.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Templates for list, cards, event details and next service.
 */
class BLIPEV_Renderer {

	/**
	 * Layouts available. Pro adds month and slider.
	 *
	 * @return array slug => label
	 */
	public static function layouts() {
		return apply_filters(
			'blipev_event_layouts',
			array(
				'list'  => __( 'List', 'blipsite-events' ),
				'cards' => __( 'Cards', 'blipsite-events' ),
			)
		);
	}

	/**
	 * Mark that front-end assets are needed.
	 */
	public static function enqueue() {
		wp_enqueue_style( 'blipev-frontend' );
		wp_enqueue_script( 'blipev-frontend' );
	}

	// Formatting helpers.

	/**
	 * Time like "6:30 PM", or "6 PM" on the hour when the site uses g:i a style.
	 *
	 * @param DateTimeImmutable $dt Time.
	 * @return string
	 */
	public static function time( DateTimeImmutable $dt ) {
		$format = get_option( 'time_format', 'g:i a' );
		return wp_date( $format, $dt->getTimestamp() );
	}

	/**
	 * Join a list with commas and "and".
	 *
	 * @param string[] $parts Parts.
	 * @return string
	 */
	public static function join_and( array $parts ) {
		$parts = array_values( array_filter( $parts, 'strlen' ) );
		if ( count( $parts ) < 2 ) {
			return implode( '', $parts );
		}
		$last = array_pop( $parts );
		/* translators: 1: comma separated items, 2: last item */
		return sprintf( __( '%1$s and %2$s', 'blipsite-events' ), implode( ', ', $parts ), $last );
	}

	/**
	 * Plain-text event title (get_the_title() returns HTML entities such as &#038;).
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function title( $post ) {
		return html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Does an occurrence span more than one calendar day?
	 *
	 * @param object $inst Instance.
	 * @return bool
	 */
	public static function is_multi_day( $inst ) {
		// A late event that runs past midnight is still a one-day event.
		if ( ! $inst->all_day && ( $inst->end->getTimestamp() - $inst->start->getTimestamp() ) < DAY_IN_SECONDS ) {
			return false;
		}
		return $inst->start->format( 'Y-m-d' ) !== $inst->end->modify( '-1 second' )->format( 'Y-m-d' );
	}

	/**
	 * When an occurrence happens, as "6:30 to 8:00 PM", "9:00 and 11:00 AM", "All day" or "Jan 8 to 10".
	 *
	 * @param object $inst Instance.
	 * @return string
	 */
	public static function time_range( $inst ) {
		if ( self::is_multi_day( $inst ) ) {
			$same_month = $inst->start->format( 'Y-m' ) === $inst->end->format( 'Y-m' );
			$end        = $inst->all_day ? $inst->end->modify( '-1 second' ) : $inst->end;
			return sprintf(
				/* translators: 1: start date, 2: end date */
				__( '%1$s to %2$s', 'blipsite-events' ),
				wp_date( 'M j', $inst->start->getTimestamp() ),
				wp_date( $same_month ? 'j' : 'M j', $end->getTimestamp() )
			);
		}
		if ( $inst->all_day ) {
			return __( 'All day', 'blipsite-events' );
		}
		if ( count( $inst->times ) > 1 ) {
			$list = array();
			foreach ( $inst->times as $t ) {
				$list[] = self::time( $t['start'] );
			}
			return self::join_and( array_unique( $list ) );
		}
		if ( $inst->start == $inst->end ) { // phpcs:ignore Universal.Operators.StrictComparisons
			return self::time( $inst->start );
		}
		/* translators: 1: start time, 2: end time */
		return sprintf( __( '%1$s to %2$s', 'blipsite-events' ), self::time( $inst->start ), self::time( $inst->end ) );
	}

	/**
	 * Full date line, e.g. "Sunday, December 6, 2026" or "Fri, Jan 8 to Sun, Jan 10, 2027".
	 *
	 * @param object $inst Instance.
	 * @return string
	 */
	public static function date_line( $inst ) {
		$end = $inst->end->modify( '-1 second' );
		if ( self::is_multi_day( $inst ) ) {
			/* translators: 1: start date, 2: end date */
			return sprintf( __( '%1$s to %2$s', 'blipsite-events' ), wp_date( 'D, M j', $inst->start->getTimestamp() ), wp_date( 'D, M j, Y', $end->getTimestamp() ) );
		}
		return wp_date( 'l, F j, Y', $inst->start->getTimestamp() );
	}

	/**
	 * Short repeat label like "Every Sunday".
	 *
	 * @param object $inst Instance.
	 * @return string
	 */
	public static function recurrence_label( $inst ) {
		switch ( strtolower( (string) $inst->recurrence ) ) {
			case 'daily':
				return __( 'Every day', 'blipsite-events' );
			case 'weekly':
				/* translators: %s: weekday name */
				return sprintf( __( 'Every %s', 'blipsite-events' ), wp_date( 'l', $inst->start->getTimestamp() ) );
			case 'monthly':
				return __( 'Monthly', 'blipsite-events' );
			case 'yearly':
				return __( 'Yearly', 'blipsite-events' );
		}
		return '';
	}

	/**
	 * Link for an event: its page on this site, or Church Center when pages are off.
	 *
	 * @param WP_Post $post Post.
	 * @param object  $inst Instance.
	 * @return string
	 */
	public static function event_url( $post, $inst ) {
		if ( BLIPEV_Settings::get( 'single_pages', true ) ) {
			return get_permalink( $post );
		}
		return $inst->cc_url ? $inst->cc_url : home_url( '/' );
	}

	/**
	 * Button for an event in a list.
	 *
	 * @param WP_Post $post Post.
	 * @param object  $inst Instance.
	 * @return array label, url, primary, external.
	 */
	public static function cta( $post, $inst ) {
		$reg = (string) get_post_meta( $post->ID, '_blipev_registration_url', true );
		$cta = array(
			'label'    => __( 'Details', 'blipsite-events' ),
			'url'      => self::event_url( $post, $inst ),
			'primary'  => false,
			'external' => ! BLIPEV_Settings::get( 'single_pages', true ),
		);
		if ( $reg ) {
			$cta['label']   = __( 'Register', 'blipsite-events' );
			$cta['primary'] = true;
			if ( BLIPEV_Settings::get( 'register_direct' ) ) {
				$cta['url']      = $reg;
				$cta['external'] = true;
			}
		}
		/**
		 * Change an event's button. Pro sets "Full: join waitlist" and similar from Registrations.
		 *
		 * @param array   $cta  label, url, primary, external.
		 * @param WP_Post $post Event post.
		 * @param object  $inst Occurrence.
		 */
		return apply_filters( 'blipev_event_cta', $cta, $post, $inst );
	}

	/**
	 * Main tag to show on a card: the first Church Center category tag, else the first tag.
	 *
	 * @param array    $tags   Tags.
	 * @param string[] $prefer Tag ids to prefer (the block's own category).
	 * @return array|null
	 */
	public static function primary_tag( array $tags, array $prefer = array() ) {
		foreach ( $tags as $t ) {
			if ( in_array( $t['id'], $prefer, true ) ) {
				return $t;
			}
		}
		foreach ( $tags as $t ) {
			if ( $t['category'] ) {
				return $t;
			}
		}
		return $tags ? $tags[0] : null;
	}

	/**
	 * HTML for a tag pill.
	 *
	 * @param array|null $tag Tag.
	 * @return string
	 */
	public static function tag_pill( $tag ) {
		if ( ! $tag ) {
			return '';
		}
		$dot = '';
		if ( BLIPEV_Appearance::is_hex( $tag['color'] ) ) {
			$dot = '<span class="blipev-dot" style="background:' . esc_attr( $tag['color'] ) . '" aria-hidden="true"></span>';
		}
		return '<span class="blipev-tag">' . $dot . esc_html( $tag['name'] ) . '</span>';
	}

	/**
	 * Button/link HTML.
	 *
	 * @param array $cta CTA.
	 * @return string
	 */
	public static function button( array $cta ) {
		$attrs = $cta['external'] ? ' target="_blank" rel="noopener"' : '';
		$class = $cta['primary'] ? 'blipev-btn blipev-btn--primary' : 'blipev-btn';
		return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $cta['url'] ) . '"' . $attrs . '>' . esc_html( $cta['label'] ) . '</a>';
	}

	/**
	 * Image HTML for an event (or the fallback image).
	 *
	 * @param WP_Post $post Post.
	 * @param string  $size Image size.
	 * @return string
	 */
	public static function image( $post, $size = 'medium_large' ) {
		$id = (int) get_post_thumbnail_id( $post );
		if ( ! $id ) {
			$id = BLIPEV_Appearance::fallback_image();
		}
		if ( ! $id ) {
			return '';
		}
		return wp_get_attachment_image(
			$id,
			$size,
			false,
			array(
				'class'   => 'blipev-img',
				'loading' => 'lazy',
				'alt'     => '',
			)
		);
	}

	// Events block.

	/**
	 * Normalize block / shortcode attributes.
	 *
	 * @param array $atts Raw.
	 * @return array
	 */
	public static function normalize_atts( array $atts ) {
		$bool    = function ( $v ) {
			return is_bool( $v ) ? $v : in_array( strtolower( (string) $v ), array( '1', 'true', 'yes', 'on' ), true );
		};
		$a       = wp_parse_args(
			$atts,
			array(
				'category'       => '',
				'tags'           => '',
				'hideTags'       => '',
				'layout'         => BLIPEV_Settings::get( 'default_layout', 'list' ),
				'count'          => 6,
				'heading'        => '',
				'showImages'     => true,
				'showFilters'    => false,
				'groupRecurring' => true,
				'featuredOnly'   => false,
				'showMoreLink'   => false,
				'showIcal'       => false,
			)
		);
		$layouts = self::layouts();
		if ( '' === (string) $a['layout'] ) {
			$a['layout'] = BLIPEV_Settings::get( 'default_layout', 'list' );
		}
		if ( ! isset( $layouts[ $a['layout'] ] ) ) {
			$a['layout'] = 'list';
		}
		foreach ( array( 'showImages', 'showFilters', 'groupRecurring', 'featuredOnly', 'showMoreLink', 'showIcal' ) as $k ) {
			$a[ $k ] = $bool( $a[ $k ] );
		}
		$a['count'] = max( 1, min( 100, (int) $a['count'] ) );
		return $a;
	}

	/**
	 * Render the Events block / shortcode.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function events( array $atts ) {
		self::enqueue();
		$a            = self::normalize_atts( $atts );
		$a['_prefer'] = BLIPEV_Query::parse_ids( $a['category'] );
		$items        = BLIPEV_Query::upcoming(
			array(
				'category'        => $a['category'],
				'tags'            => $a['tags'],
				'hide_tags'       => $a['hideTags'],
				'count'           => $a['count'],
				'group_recurring' => $a['groupRecurring'],
				'featured_only'   => $a['featuredOnly'],
			)
		);

		$heading = $a['heading'];
		if ( 'auto' === strtolower( $heading ) ) {
			$ids     = BLIPEV_Query::parse_ids( $a['category'] );
			$term    = $ids ? BLIPEV_Post_Types::term_for_pco_tag( $ids[0] ) : null;
			$heading = $term ? $term->name : '';
		}

		$html  = '<div class="blipev blipev-events blipev-layout-' . esc_attr( $a['layout'] ) . '" data-blipev-events>';
		$html .= $heading ? '<h2 class="blipev-heading">' . esc_html( $heading ) . '</h2>' : '';

		if ( ! $items ) {
			$html .= '<div class="blipev-empty"><p>' . esc_html__( 'No upcoming events right now. Check back soon.', 'blipsite-events' ) . '</p></div></div>';
			return $html;
		}

		if ( $a['showFilters'] ) {
			$html .= self::filters( $items );
		}

		/**
		 * Render a layout other than list or cards (Pro: month, slider).
		 *
		 * @param string|null $html  Return HTML to take over rendering.
		 * @param array       $items Items.
		 * @param array       $a     Attributes.
		 */
		$custom = apply_filters( 'blipev_render_layout', null, $items, $a );
		if ( is_string( $custom ) ) {
			$html .= $custom;
		} elseif ( 'cards' === $a['layout'] ) {
			$html .= self::cards( $items, $a );
		} else {
			$html .= self::list_view( $items, $a );
		}

		$html .= '<p class="blipev-filter-empty" hidden>' . esc_html__( 'No events match that filter.', 'blipsite-events' ) . '</p>';

		$footer = '';
		$page   = (int) BLIPEV_Settings::get( 'events_page_id', 0 );
		if ( $a['showMoreLink'] && $page && get_post_status( $page ) === 'publish' && get_queried_object_id() !== $page ) {
			$footer .= '<a class="blipev-more" href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html__( 'See all events', 'blipsite-events' ) . '</a>';
		}
		if ( $a['showIcal'] ) {
			$footer .= '<a class="blipev-ical" href="' . esc_url( BLIPEV_Ical::feed_url( $a['category'] ) ) . '">' . esc_html__( 'Subscribe to this calendar', 'blipsite-events' ) . '</a>';
		}
		if ( $footer ) {
			$html .= '<div class="blipev-footer">' . $footer . '</div>';
		}

		return $html . '</div>';
	}

	/**
	 * Tag and campus filter controls (client-side filtering of the rendered items).
	 *
	 * @param array $items Items.
	 * @return string
	 */
	private static function filters( array $items ) {
		$campus_group = (string) BLIPEV_Settings::get( 'campus_group', '' );
		$chips        = array();
		$campuses     = array();
		foreach ( $items as $it ) {
			foreach ( $it['tags'] as $t ) {
				if ( $campus_group && $t['group_id'] === $campus_group ) {
					$campuses[ $t['id'] ] = $t;
				} elseif ( $t['category'] ) {
					$chips[ $t['id'] ] = $t;
				}
			}
		}
		$html = '';
		if ( count( $chips ) > 1 ) {
			uasort(
				$chips,
				function ( $x, $y ) {
					return strcasecmp( $x['name'], $y['name'] );
				}
			);
			$html .= '<div class="blipev-chips" role="group" aria-label="' . esc_attr__( 'Filter events', 'blipsite-events' ) . '">';
			$html .= '<button type="button" class="blipev-chip" aria-pressed="true" data-blipev-tag="">' . esc_html__( 'All', 'blipsite-events' ) . '</button>';
			foreach ( $chips as $t ) {
				$dot   = BLIPEV_Appearance::is_hex( $t['color'] ) ? '<span class="blipev-dot" style="background:' . esc_attr( $t['color'] ) . '" aria-hidden="true"></span>' : '';
				$html .= '<button type="button" class="blipev-chip" aria-pressed="false" data-blipev-tag="' . esc_attr( $t['id'] ) . '">' . $dot . esc_html( $t['name'] ) . '</button>';
			}
			$html .= '</div>';
		}
		// The campus menu only appears when there is more than one campus.
		if ( count( $campuses ) > 1 ) {
			$html .= '<label class="blipev-campus">' . esc_html__( 'Campus', 'blipsite-events' ) . ' <select data-blipev-campus><option value="">' . esc_html__( 'All campuses', 'blipsite-events' ) . '</option>';
			foreach ( $campuses as $t ) {
				$html .= '<option value="' . esc_attr( $t['id'] ) . '">' . esc_html( $t['name'] ) . '</option>';
			}
			$html .= '</select></label>';
		}
		return $html ? '<div class="blipev-filters">' . $html . '</div>' : '';
	}

	/**
	 * Data attribute listing an item's tag ids for filtering.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	private static function tag_attr( array $item ) {
		return ' data-blipev-tags="' . esc_attr( implode( ' ', wp_list_pluck( $item['tags'], 'id' ) ) ) . '"';
	}

	/**
	 * Date badge.
	 *
	 * @param object $inst Instance.
	 * @return string
	 */
	private static function date_badge( $inst ) {
		$ts = $inst->start->getTimestamp();
		return '<div class="blipev-date" aria-hidden="true"><span class="blipev-date__mon">' . esc_html( wp_date( 'M', $ts ) ) . '</span><span class="blipev-date__day">' . esc_html( wp_date( 'j', $ts ) ) . '</span><span class="blipev-date__dow">' . esc_html( wp_date( 'D', $ts ) ) . '</span></div>';
	}

	/**
	 * List layout.
	 *
	 * @param array $items Items.
	 * @param array $a     Atts.
	 * @return string
	 */
	private static function list_view( array $items, array $a ) {
		$html = '<ul class="blipev-list">';
		foreach ( $items as $it ) {
			$post  = $it['post'];
			$inst  = $it['instance'];
			$url   = self::event_url( $post, $inst );
			$ext   = BLIPEV_Settings::get( 'single_pages', true ) ? '' : ' target="_blank" rel="noopener"';
			$recur = $a['groupRecurring'] ? self::recurrence_label( $inst ) : '';
			$meta  = '<span class="screen-reader-text">' . esc_html( self::date_line( $inst ) ) . ', </span><span class="blipev-meta__time">' . esc_html( self::time_range( $inst ) ) . '</span>';
			if ( $inst->location ) {
				$meta .= '<span class="blipev-meta__where">' . esc_html( self::short_location( $inst->location ) ) . '</span>';
			}
			if ( $recur ) {
				$meta .= '<span class="blipev-recur">' . esc_html( $recur ) . '</span>';
			}
			$html .= '<li class="blipev-item blipev-row"' . self::tag_attr( $it ) . '>';
			$html .= self::date_badge( $inst );
			$html .= '<div class="blipev-row__body"><h3 class="blipev-title"><a href="' . esc_url( $url ) . '"' . $ext . '>' . esc_html( self::title( $post ) ) . '</a></h3><div class="blipev-meta">' . $meta . '</div></div>';
			$html .= '<div class="blipev-row__aside">' . self::tag_pill( self::primary_tag( $it['tags'], $a['_prefer'] ) );
			$html .= self::button( self::cta( $post, $inst ) ) . '</div>';
			$html .= '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Cards layout.
	 *
	 * @param array $items Items.
	 * @param array $a     Atts.
	 * @return string
	 */
	private static function cards( array $items, array $a ) {
		$html = '<ul class="blipev-cards">';
		foreach ( $items as $it ) {
			$post  = $it['post'];
			$inst  = $it['instance'];
			$url   = self::event_url( $post, $inst );
			$ext   = BLIPEV_Settings::get( 'single_pages', true ) ? '' : ' target="_blank" rel="noopener"';
			$ts    = $inst->start->getTimestamp();
			$img   = $a['showImages'] ? self::image( $post ) : '';
			$recur = $a['groupRecurring'] ? self::recurrence_label( $inst ) : '';

			$html .= '<li class="blipev-item blipev-card"' . self::tag_attr( $it ) . '>';
			if ( $a['showImages'] ) {
				$html .= '<div class="blipev-card__media">' . ( $img ? $img : '<div class="blipev-card__placeholder"></div>' );
				$html .= '<div class="blipev-card__badge" aria-hidden="true"><span class="blipev-date__mon">' . esc_html( wp_date( 'M', $ts ) ) . '</span><span class="blipev-date__day">' . esc_html( wp_date( 'j', $ts ) ) . '</span></div></div>';
			}
			$html .= '<div class="blipev-card__body">';
			$html .= self::tag_pill( self::primary_tag( $it['tags'], $a['_prefer'] ) );
			$html .= '<h3 class="blipev-title"><a href="' . esc_url( $url ) . '"' . $ext . '>' . esc_html( self::title( $post ) ) . '</a></h3>';
			$when  = self::is_multi_day( $inst ) ? self::date_line( $inst ) : wp_date( 'D, M j', $ts ) . ' · ' . self::time_range( $inst );
			$html .= '<div class="blipev-meta blipev-meta--stack"><span class="blipev-meta__time">' . esc_html( $when ) . '</span>';
			if ( $inst->location ) {
				$html .= '<span class="blipev-meta__where">' . esc_html( self::short_location( $inst->location ) ) . '</span>';
			}
			if ( $recur ) {
				$html .= '<span class="blipev-recur">' . esc_html( $recur ) . '</span>';
			}
			$html .= '</div>' . self::button( self::cta( $post, $inst ) ) . '</div></li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Location trimmed for lists: "Littleton Campus - 6560 S. Broadway, ..." becomes "Littleton Campus".
	 *
	 * @param string $location Location.
	 * @return string
	 */
	public static function short_location( $location ) {
		$parts = preg_split( '/\s+[-–]\s+/u', (string) $location, 2 );
		return apply_filters( 'blipev_short_location', trim( $parts[0] ), $location );
	}

	// Next service.

	/**
	 * Next service: from Calendar events with the chosen tag, else typed-in times.
	 *
	 * @return array|null date (DateTimeImmutable), times (string[]), location.
	 */
	public static function next_service_data() {
		$tag = (string) BLIPEV_Settings::get( 'service_tag', '' );
		if ( $tag ) {
			$items = BLIPEV_Query::upcoming(
				array(
					'tags'            => $tag,
					'count'           => 1,
					'group_recurring' => false,
				)
			);
			if ( $items ) {
				$inst  = $items[0]['instance'];
				$times = array();
				foreach ( $inst->times ? $inst->times : array( array( 'start' => $inst->start ) ) as $t ) {
					$times[] = self::time( $t['start'] );
				}
				return array(
					'start'    => $inst->start,
					'times'    => array_values( array_unique( $times ) ),
					'location' => $inst->location,
				);
			}
		}

		// Typed-in schedule, one per line: "Sunday 9:00 AM".
		$lines = preg_split( '/\r\n|\r|\n/', (string) BLIPEV_Settings::get( 'service_times', '' ) );
		$tz    = wp_timezone();
		$now   = new DateTimeImmutable( 'now', $tz );
		$next  = array();
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			try {
				$candidate = new DateTimeImmutable( 'this ' . $line, $tz );
				if ( $candidate < $now ) {
					$candidate = new DateTimeImmutable( 'next ' . $line, $tz );
				}
			} catch ( Exception $e ) {
				continue;
			}
			$next[] = $candidate;
		}
		if ( ! $next ) {
			return null;
		}
		sort( $next );
		$day   = $next[0]->format( 'Y-m-d' );
		$times = array();
		foreach ( $next as $dt ) {
			if ( $dt->format( 'Y-m-d' ) === $day ) {
				$times[] = self::time( $dt );
			}
		}
		return array(
			'start'    => $next[0],
			'times'    => $times,
			'location' => '',
		);
	}

	/**
	 * Render the Next service block.
	 *
	 * @param array $atts Attributes: heading, style (card, banner or plain), showCountdown, showAddress.
	 * @return string
	 */
	public static function next_service( array $atts = array() ) {
		self::enqueue();
		$style     = isset( $atts['style'] ) && in_array( $atts['style'], array( 'banner', 'plain' ), true ) ? $atts['style'] : 'card';
		$countdown = ! isset( $atts['showCountdown'] ) || filter_var( $atts['showCountdown'], FILTER_VALIDATE_BOOLEAN );
		$show_addr = ! isset( $atts['showAddress'] ) || filter_var( $atts['showAddress'], FILTER_VALIDATE_BOOLEAN );
		$data    = self::next_service_data();
		$label   = ! empty( $atts['heading'] ) ? $atts['heading'] : __( 'Next service', 'blipsite-events' );
		$address = (string) BLIPEV_Settings::get( 'service_address', '' );
		$watch   = (string) BLIPEV_Settings::get( 'watch_url', '' );

		$html = '<section class="blipev blipev-next-service blipev-next-service--' . esc_attr( $style ) . '" aria-label="' . esc_attr( $label ) . '"><span class="blipev-eyebrow">' . esc_html( $label ) . '</span>';
		if ( ! $data ) {
			$html .= '<p class="blipev-empty">' . esc_html__( 'Service times are not set yet.', 'blipsite-events' ) . '</p></section>';
			return $html;
		}
		$ts    = $data['start']->getTimestamp();
		$html .= '<h2 class="blipev-ns__day">' . esc_html( wp_date( 'l, F j', $ts ) ) . '</h2><div class="blipev-ns__times">';
		foreach ( $data['times'] as $t ) {
			$html .= '<span class="blipev-ns__time">' . esc_html( $t ) . '</span>';
		}
		$html .= '</div>';
		$where = $address ? $address : ( $data['location'] ? $data['location'] : '' );
		if ( $where && $show_addr ) {
			$html .= '<div class="blipev-ns__where">' . esc_html( $where ) . '</div>';
		}
		$diff = $ts - time();
		if ( $diff > 0 && $countdown ) {
			/* translators: %s: human time difference like "1 day" */
			$html .= '<div class="blipev-ns__soon">' . sprintf( esc_html__( 'Starts in %s', 'blipsite-events' ), '<strong>' . esc_html( human_time_diff( time(), $ts ) ) . '</strong>' ) . '</div>';
		}
		if ( $watch ) {
			$html .= '<a class="blipev-ns__watch" href="' . esc_url( $watch ) . '">' . esc_html__( 'Watch online', 'blipsite-events' ) . ' <span aria-hidden="true">→</span></a>';
		}
		return $html . '</section>';
	}
}
