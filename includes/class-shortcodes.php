<?php
/**
 * Shortcodes for classic themes and page builders.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * [blipsite_events] and [blipsite_next_service].
 *
 * Shortcode names follow the spec. They are not trademark-prefixed plugin names,
 * but may be renamed with the plugin; the old names would stay as aliases.
 */
class BLIPEV_Shortcodes {

	/**
	 * Hook up.
	 */
	public static function init() {
		add_shortcode( 'blipsite_events', array( __CLASS__, 'events' ) );
		add_shortcode( 'blipsite_next_service', array( __CLASS__, 'next_service' ) );
	}

	/**
	 * [blipsite_events category="3888" layout="cards" count="6" tags="" hide_tags="" heading="" show_filters="1"]
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function events( $atts ) {
		$atts = shortcode_atts(
			array(
				'category'        => '',
				'tags'            => '',
				'hide_tags'       => '',
				'layout'          => '',
				'view'            => '',
				'count'           => 6,
				'heading'         => '',
				'show_images'     => 'true',
				'show_filters'    => 'false',
				'group_recurring' => 'true',
				'featured'        => 'false',
				'more_link'       => 'false',
				'ical'            => 'false',
			),
			$atts,
			'blipsite_events'
		);
		return BLIPEV_Renderer::events(
			array(
				'category'       => $atts['category'],
				'tags'           => $atts['tags'],
				'hideTags'       => $atts['hide_tags'],
				'layout'         => $atts['layout'] ? $atts['layout'] : $atts['view'],
				'count'          => $atts['count'],
				'heading'        => $atts['heading'],
				'showImages'     => $atts['show_images'],
				'showFilters'    => $atts['show_filters'],
				'groupRecurring' => $atts['group_recurring'],
				'featuredOnly'   => $atts['featured'],
				'showMoreLink'   => $atts['more_link'],
				'showIcal'       => $atts['ical'],
			)
		);
	}

	/**
	 * [blipsite_next_service heading="Join us" style="card|banner|plain" show_countdown="true" show_address="true"]
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function next_service( $atts ) {
		$atts = shortcode_atts(
			array(
				'heading'        => '',
				'style'          => 'card',
				'show_countdown' => 'true',
				'show_address'   => 'true',
			),
			$atts,
			'blipsite_next_service'
		);
		return BLIPEV_Renderer::next_service(
			array(
				'heading'       => $atts['heading'],
				'style'         => sanitize_key( $atts['style'] ),
				'showCountdown' => $atts['show_countdown'],
				'showAddress'   => $atts['show_address'],
			)
		);
	}
}
