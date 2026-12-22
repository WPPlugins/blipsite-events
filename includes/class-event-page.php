<?php
/**
 * Single event pages: details, add to calendar, Event schema, redirects.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Works with any theme by adding to the_content rather than replacing templates,
 * so the theme's own header, footer, title and typography stay in charge.
 */
class BLIPEV_Event_Page {

	/**
	 * Hook up.
	 */
	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'content' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'schema' ) );
		add_action( 'template_redirect', array( __CLASS__, 'redirects' ) );
		add_filter( 'render_block', array( __CLASS__, 'hide_post_meta_blocks' ), 10, 2 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'sitemap_args' ), 10, 2 );
		add_action( 'pre_get_posts', array( __CLASS__, 'search_args' ) );
	}

	/**
	 * Meta query that leaves out events published as "link only" in Church Center.
	 *
	 * @return array
	 */
	private static function not_link_only() {
		return array(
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

	/**
	 * Link-only events are meant to be shared by link, so keep them out of search engines.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		if ( is_singular( BLIPEV_Post_Types::EVENT ) && get_post_meta( get_queried_object_id(), '_blipev_link_only', true ) ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}

	/**
	 * Leave link-only events out of the XML sitemap.
	 *
	 * @param array  $args      Query args.
	 * @param string $post_type Post type.
	 * @return array
	 */
	public static function sitemap_args( $args, $post_type ) {
		if ( BLIPEV_Post_Types::EVENT === $post_type ) {
			$args['meta_query'] = array( self::not_link_only() ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		return $args;
	}

	/**
	 * Leave link-only events out of site search.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function search_args( $query ) {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() ) {
			return;
		}
		$meta   = (array) $query->get( 'meta_query' );
		$meta[] = array(
			'relation' => 'OR',
			array(
				'key'     => '_blipev_link_only',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => '_blipev_link_only',
				'value'   => '1',
				'compare' => '!=',
			),
		);
		$query->set( 'meta_query', $meta );
	}

	/**
	 * On event pages, block themes would show the sync date and "by admin" as if
	 * it were a blog post. Hide those theme blocks; the event's own date shows instead.
	 *
	 * @param string $html  Block HTML.
	 * @param array  $block Block.
	 * @return string
	 */
	public static function hide_post_meta_blocks( $html, $block ) {
		if ( ! is_singular( BLIPEV_Post_Types::EVENT ) || empty( $block['blockName'] ) ) {
			return $html;
		}
		$hide = apply_filters( 'blipev_hidden_theme_blocks', array( 'core/post-date', 'core/post-author', 'core/post-author-name', 'core/post-author-biography', 'core/post-navigation-link', 'core/post-terms', 'core/comments' ) );
		return in_array( $block['blockName'], $hide, true ) ? '' : $html;
	}

	/**
	 * Whether we are rendering the main content of a single event.
	 *
	 * @return bool
	 */
	private static function is_event_main() {
		return is_singular( BLIPEV_Post_Types::EVENT ) && in_the_loop() && is_main_query();
	}

	/**
	 * Next (or a chosen) occurrence for an event.
	 *
	 * @param int $post_id Post id.
	 * @return object|null
	 */
	public static function current_instance( $post_id ) {
		$list = BLIPEV_Instances::upcoming_for_post( $post_id, 1 );
		return $list ? $list[0] : null;
	}

	/**
	 * Wrap the event description with details and actions.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function content( $content ) {
		if ( ! self::is_event_main() ) {
			return $content;
		}
		$post = get_post();
		$inst = self::current_instance( $post->ID );
		BLIPEV_Renderer::enqueue();

		$tags = BLIPEV_Query::tags_for_post( $post->ID );
		$html = '<div class="blipev blipev-single">';

		$pills = '';
		foreach ( $tags as $t ) {
			if ( $t['category'] ) {
				$pills .= BLIPEV_Renderer::tag_pill( $t );
			}
		}
		if ( $pills ) {
			$html .= '<div class="blipev-single__tags">' . $pills . '</div>';
		}
		if ( $post->post_excerpt && false === strpos( wp_strip_all_tags( $content ), mb_substr( $post->post_excerpt, 0, 60 ) ) ) {
			$html .= '<p class="blipev-single__summary">' . esc_html( $post->post_excerpt ) . '</p>';
		}

		$html .= '<div class="blipev-single__grid"><div class="blipev-single__main">';

		if ( $inst ) {
			$html .= '<div class="blipev-facts">';
			$html .= '<div class="blipev-fact">' . self::icon( 'calendar' ) . '<div><div class="blipev-fact__main">' . esc_html( BLIPEV_Renderer::date_line( $inst ) ) . '</div>' . ( BLIPEV_Renderer::is_multi_day( $inst ) && $inst->all_day ? '' : '<div class="blipev-fact__sub">' . esc_html( BLIPEV_Renderer::time_range( $inst ) ) . '</div>' ) . '</div></div>';
			if ( $inst->location ) {
				$maps  = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $inst->location );
				$html .= '<div class="blipev-fact">' . self::icon( 'pin' ) . '<div><div class="blipev-fact__main">' . esc_html( $inst->location ) . '</div><div class="blipev-fact__sub"><a href="' . esc_url( $maps ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get directions', 'blipsite-events' ) . '</a></div></div></div>';
			}
			$html .= '</div>';
		} else {
			$html .= '<p class="blipev-notice">' . esc_html__( 'This event has no upcoming dates.', 'blipsite-events' ) . '</p>';
		}

		/**
		 * The event's description on its page. Pro fills an empty one from the event's sign-up.
		 *
		 * @param string  $content Description HTML.
		 * @param WP_Post $post    Event post.
		 */
		$content = (string) apply_filters( 'blipev_event_description', $content, $post );
		if ( trim( wp_strip_all_tags( $content ) ) !== '' ) {
			$html .= '<h2 class="blipev-single__h">' . esc_html__( 'About this event', 'blipsite-events' ) . '</h2><div class="blipev-single__desc">' . $content . '</div>';
		}

		$upcoming = BLIPEV_Instances::upcoming_for_post( $post->ID, 7 );
		if ( count( $upcoming ) > 1 ) {
			$html .= '<h2 class="blipev-single__h">' . esc_html__( 'Upcoming dates', 'blipsite-events' ) . '</h2><ul class="blipev-dates">';
			foreach ( $upcoming as $u ) {
				$html .= '<li>' . esc_html( wp_date( 'D, M j', $u->start->getTimestamp() ) ) . ' · ' . esc_html( BLIPEV_Renderer::time_range( $u ) ) . '</li>';
			}
			$html .= '</ul>';
		}

		$html .= '</div><aside class="blipev-single__aside">';
		$html .= self::register_card( $post, $inst );
		if ( $inst ) {
			$html .= self::calendar_card( $post, $inst );
		}
		$html .= self::contact_card( $tags );
		$html .= '</aside></div>';

		$html .= apply_filters( 'blipev_single_after', '', $post, $inst );
		return $html . '</div>';
	}

	/**
	 * Register card when the event has a registration link.
	 *
	 * @param WP_Post     $post Post.
	 * @param object|null $inst Instance.
	 * @return string
	 */
	private static function register_card( $post, $inst ) {
		$reg = (string) get_post_meta( $post->ID, '_blipev_registration_url', true );
		/**
		 * Replace the registration card (Pro shows open, closing and full status).
		 *
		 * @param string|null $html Card HTML or null for default.
		 */
		$custom = apply_filters( 'blipev_register_card', null, $post, $inst, $reg );
		if ( is_string( $custom ) ) {
			return $custom;
		}
		if ( ! $reg ) {
			if ( $inst && $inst->cc_url ) {
				return '<section class="blipev-box"><a class="blipev-btn blipev-btn--block" href="' . esc_url( $inst->cc_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'View on Church Center', 'blipsite-events' ) . '</a></section>';
			}
			return '';
		}
		return '<section class="blipev-box"><a class="blipev-btn blipev-btn--primary blipev-btn--block" href="' . esc_url( $reg ) . '" target="_blank" rel="noopener">' . esc_html__( 'Register', 'blipsite-events' ) . '</a><p class="blipev-box__note">' . esc_html__( 'Opens the Church Center sign-up form', 'blipsite-events' ) . '</p></section>';
	}

	/**
	 * Add to calendar links.
	 *
	 * @param WP_Post $post Post.
	 * @param object  $inst Instance.
	 * @return string
	 */
	private static function calendar_card( $post, $inst ) {
		$links = self::calendar_links( $post, $inst );
		$html  = '<section class="blipev-box"><h2 class="blipev-box__h">' . esc_html__( 'Add to calendar', 'blipsite-events' ) . '</h2><div class="blipev-stack">';
		$html .= '<a class="blipev-btn blipev-btn--ghost" href="' . esc_url( $links['google'] ) . '" target="_blank" rel="noopener">Google Calendar</a>';
		$html .= '<a class="blipev-btn blipev-btn--ghost" href="' . esc_url( $links['ics'] ) . '">' . esc_html__( 'Apple Calendar (.ics)', 'blipsite-events' ) . '</a>';
		$html .= '<a class="blipev-btn blipev-btn--ghost" href="' . esc_url( $links['outlook'] ) . '" target="_blank" rel="noopener">Outlook</a>';
		return $html . '</div></section>';
	}

	/**
	 * Google, Outlook and .ics links for one occurrence.
	 *
	 * @param WP_Post $post Post.
	 * @param object  $inst Instance.
	 * @return array
	 */
	public static function calendar_links( $post, $inst ) {
		$utc     = new DateTimeZone( 'UTC' );
		$title   = BLIPEV_Renderer::title( $post );
		$details = wp_strip_all_tags( $post->post_excerpt ? $post->post_excerpt : '' ) . "\n\n" . get_permalink( $post );
		if ( $inst->all_day ) {
			$dates = $inst->start->format( 'Ymd' ) . '/' . $inst->end->format( 'Ymd' );
		} else {
			$dates = $inst->start->setTimezone( $utc )->format( 'Ymd\THis\Z' ) . '/' . $inst->end->setTimezone( $utc )->format( 'Ymd\THis\Z' );
		}
		$google  = add_query_arg(
			array(
				'action'   => 'TEMPLATE',
				'text'     => rawurlencode( $title ),
				'dates'    => $dates,
				'details'  => rawurlencode( $details ),
				'location' => rawurlencode( (string) $inst->location ),
			),
			'https://calendar.google.com/calendar/render'
		);
		$outlook = add_query_arg(
			array(
				'path'     => rawurlencode( '/calendar/action/compose' ),
				'rru'      => 'addevent',
				'subject'  => rawurlencode( $title ),
				'startdt'  => rawurlencode( $inst->start->format( 'c' ) ),
				'enddt'    => rawurlencode( $inst->end->format( 'c' ) ),
				'allday'   => $inst->all_day ? 'true' : 'false',
				'body'     => rawurlencode( $details ),
				'location' => rawurlencode( (string) $inst->location ),
			),
			'https://outlook.live.com/calendar/0/deeplink/compose'
		);
		return array(
			'google'  => $google,
			'outlook' => $outlook,
			'ics'     => BLIPEV_Ical::event_url( $post->ID, $inst->pco_id ),
		);
	}

	/**
	 * Ministry contact for the first tag that has one.
	 *
	 * @param array $tags Tags.
	 * @return string
	 */
	private static function contact_card( array $tags ) {
		$contacts = (array) BLIPEV_Settings::get( 'contacts', array() );
		if ( ! $contacts ) {
			return '';
		}
		$ids = wp_list_pluck( $tags, 'id' );
		foreach ( $contacts as $c ) {
			if ( empty( $c['tag'] ) || ! in_array( (string) $c['tag'], $ids, true ) ) {
				continue;
			}
			$html = '<section class="blipev-box"><h2 class="blipev-box__h">' . esc_html__( 'Questions?', 'blipsite-events' ) . '</h2>';
			if ( ! empty( $c['name'] ) ) {
				$html .= '<div class="blipev-contact__name">' . esc_html( $c['name'] ) . '</div>';
			}
			if ( ! empty( $c['email'] ) && is_email( $c['email'] ) ) {
				$html .= '<a href="' . esc_url( 'mailto:' . antispambot( $c['email'] ) ) . '">' . esc_html( antispambot( $c['email'] ) ) . '</a>';
			}
			return $html . '</section>';
		}
		return '';
	}

	/**
	 * Inline SVG icons.
	 *
	 * @param string $name Icon.
	 * @return string
	 */
	private static function icon( $name ) {
		$paths = array(
			'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"></rect><path d="M16 2v4M8 2v4M3 10h18"></path>',
			'pin'      => '<path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z"></path><circle cx="12" cy="10" r="2.5"></circle>',
		);
		return '<svg class="blipev-icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Event JSON-LD for search engines.
	 */
	public static function schema() {
		if ( ! is_singular( BLIPEV_Post_Types::EVENT ) ) {
			return;
		}
		$post = get_queried_object();
		$inst = self::current_instance( $post->ID );
		if ( ! $inst ) {
			return;
		}
		$data = array(
			'@context'            => 'https://schema.org',
			'@type'               => 'Event',
			'name'                => BLIPEV_Renderer::title( $post ),
			'startDate'           => $inst->all_day ? $inst->start->format( 'Y-m-d' ) : $inst->start->format( 'c' ),
			'endDate'             => $inst->all_day ? $inst->end->modify( '-1 second' )->format( 'Y-m-d' ) : $inst->end->format( 'c' ),
			'eventStatus'         => 'https://schema.org/EventScheduled',
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
			'url'                 => get_permalink( $post ),
			'description'         => wp_trim_words( wp_strip_all_tags( $post->post_excerpt ? $post->post_excerpt : $post->post_content ), 60, '…' ),
			'organizer'           => array(
				'@type' => 'Organization',
				'name'  => get_bloginfo( 'name' ),
				'url'   => home_url( '/' ),
			),
		);
		if ( $inst->location ) {
			$parts            = preg_split( '/\s+[-–]\s+/u', $inst->location, 2 );
			$data['location'] = array(
				'@type'   => 'Place',
				'name'    => trim( $parts[0] ),
				'address' => isset( $parts[1] ) ? trim( $parts[1] ) : ( BLIPEV_Settings::get( 'service_address' ) ? BLIPEV_Settings::get( 'service_address' ) : trim( $parts[0] ) ),
			);
		}
		$img = get_the_post_thumbnail_url( $post, 'full' );
		if ( $img ) {
			$data['image'] = array( $img );
		}
		$reg = (string) get_post_meta( $post->ID, '_blipev_registration_url', true );
		if ( $reg ) {
			$data['offers'] = array(
				'@type' => 'Offer',
				'url'   => $reg,
			);
		}
		$data = apply_filters( 'blipev_event_schema', $data, $post, $inst );
		echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n";
	}

	/**
	 * Old event links go to the events page; with event pages off, to Church Center.
	 */
	public static function redirects() {
		if ( is_singular( BLIPEV_Post_Types::EVENT ) && ! BLIPEV_Settings::get( 'single_pages', true ) ) {
			$inst = self::current_instance( get_queried_object_id() );
			if ( $inst && $inst->cc_url ) {
				wp_redirect( $inst->cc_url, 302 ); // phpcs:ignore WordPress.Security.SafeRedirect
				exit;
			}
		}
		if ( ! is_404() ) {
			return;
		}
		$name = get_query_var( 'name' );
		if ( ! $name || get_query_var( 'post_type' ) !== BLIPEV_Post_Types::EVENT ) {
			return;
		}
		$page = (int) BLIPEV_Settings::get( 'events_page_id', 0 );
		$to   = $page && 'publish' === get_post_status( $page ) ? get_permalink( $page ) : home_url( '/' );
		wp_safe_redirect( $to, 302 );
		exit;
	}
}
