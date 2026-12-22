<?php
/**
 * How events look, applied through CSS custom properties.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the --blipev-* variables every template uses.
 */
class BLIPEV_Appearance {

	const PLUGIN_ACCENT = '#0F5E5E';

	/**
	 * Colors from the active theme's theme.json palette.
	 *
	 * @return array[] slug, name, color.
	 */
	public static function theme_palette() {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return array();
		}
		$palette = wp_get_global_settings( array( 'color', 'palette' ) );
		$out     = array();
		foreach ( array( 'theme', 'custom' ) as $origin ) {
			if ( empty( $palette[ $origin ] ) || ! is_array( $palette[ $origin ] ) ) {
				continue;
			}
			foreach ( $palette[ $origin ] as $c ) {
				if ( ! empty( $c['slug'] ) && ! empty( $c['color'] ) ) {
					$out[ $c['slug'] ] = array(
						'slug'  => $c['slug'],
						'name'  => isset( $c['name'] ) ? $c['name'] : $c['slug'],
						'color' => $c['color'],
					);
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * Best guess at the theme's main brand color: the first likely accent slug
	 * that is readable as a button on the theme background (3:1 or better),
	 * else the theme's text color.
	 *
	 * @return array|null slug, name, color.
	 */
	public static function theme_accent() {
		$palette = self::theme_palette();
		if ( ! $palette ) {
			return null;
		}
		$by_slug = array();
		foreach ( $palette as $c ) {
			if ( self::is_hex( $c['color'] ) ) {
				$by_slug[ $c['slug'] ] = $c;
			}
		}
		$background = '#ffffff';
		foreach ( array( 'base', 'background', 'white' ) as $slug ) {
			if ( isset( $by_slug[ $slug ] ) ) {
				$background = $by_slug[ $slug ]['color'];
				break;
			}
		}
		$preferred = array( 'primary', 'accent', 'brand', 'secondary', 'tertiary', 'accent-1', 'accent-2', 'accent-3', 'accent-4', 'accent-5', 'vivid-cyan-blue' );
		foreach ( $by_slug as $slug => $c ) {
			if ( preg_match( '/^(primary|accent|brand|secondary)/', $slug ) && ! in_array( $slug, $preferred, true ) ) {
				$preferred[] = $slug;
			}
		}
		foreach ( $preferred as $slug ) {
			if ( isset( $by_slug[ $slug ] ) && self::contrast_ratio( $by_slug[ $slug ]['color'], $background ) >= 3 ) {
				return $by_slug[ $slug ];
			}
		}
		foreach ( array( 'contrast', 'foreground', 'text', 'black' ) as $slug ) {
			if ( isset( $by_slug[ $slug ] ) ) {
				return $by_slug[ $slug ];
			}
		}
		return null;
	}

	/**
	 * Relative luminance of a hex color.
	 *
	 * @param string $hex Color.
	 * @return float
	 */
	public static function luminance( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return 1.0;
		}
		$lin = function ( $c ) {
			$c = $c / 255;
			return $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		};
		return 0.2126 * $lin( hexdec( substr( $hex, 0, 2 ) ) ) + 0.7152 * $lin( hexdec( substr( $hex, 2, 2 ) ) ) + 0.0722 * $lin( hexdec( substr( $hex, 4, 2 ) ) );
	}

	/**
	 * WCAG contrast ratio of two hex colors.
	 *
	 * @param string $a Color.
	 * @param string $b Color.
	 * @return float
	 */
	public static function contrast_ratio( $a, $b ) {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * Theme font families from theme.json, if any.
	 *
	 * @return string[] Slugs.
	 */
	public static function theme_font_slugs() {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return array();
		}
		$fonts = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
		$out   = array();
		foreach ( array( 'theme', 'custom' ) as $origin ) {
			if ( ! empty( $fonts[ $origin ] ) && is_array( $fonts[ $origin ] ) ) {
				foreach ( $fonts[ $origin ] as $f ) {
					if ( ! empty( $f['slug'] ) ) {
						$out[ $f['slug'] ] = isset( $f['name'] ) ? $f['name'] : $f['slug'];
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Is this a #rgb or #rrggbb color.
	 *
	 * @param string $color Color.
	 * @return bool
	 */
	public static function is_hex( $color ) {
		return (bool) preg_match( '/^#([0-9a-f]{3}){1,2}$/i', (string) $color );
	}

	/**
	 * Black or white text for a background.
	 *
	 * @param string $hex Background.
	 * @return string
	 */
	public static function contrast_text( $hex ) {
		return self::contrast_ratio( $hex, '#ffffff' ) >= self::contrast_ratio( $hex, '#111111' ) ? '#ffffff' : '#111111';
	}

	/**
	 * The built-in look's own colors.
	 *
	 * @return array
	 */
	public static function brand_colors() {
		return array(
			'accent'    => '#2a1e3b',
			'on_accent' => '#fbf3e4',
			'surface'   => '#fffcf6',
			'text'      => '#1d1528',
			'heading'   => '#2a1e3b',
			'muted'     => '#5c5068',
			'line'      => '#e6dcc8',
			'date'      => '#f2a93b',
		);
	}

	/**
	 * Corner size in pixels.
	 *
	 * @param mixed $value Setting value.
	 * @return int
	 */
	public static function radius_px( $value ) {
		return max( 0, min( 32, (int) $value ) );
	}

	/**
	 * The theme's page background, as far as theme.json says.
	 *
	 * @return string Hex color.
	 */
	public static function theme_background() {
		foreach ( self::theme_palette() as $c ) {
			if ( in_array( $c['slug'], array( 'base', 'background', 'white' ), true ) && self::is_hex( $c['color'] ) ) {
				return $c['color'];
			}
		}
		return '#ffffff';
	}

	/**
	 * The design settings in use.
	 *
	 * @return array Design settings.
	 */
	public static function design() {
		return BLIPEV_Settings::all();
	}

	/**
	 * All CSS generated from the design settings: the --blipev-* variables every template uses,
	 * and the rules for the chosen look and the details turned off.
	 *
	 * @param array|null $s Settings to render, or null for the saved ones.
	 * @return string
	 */
	public static function css( $s = null ) {
		$s     = is_array( $s ) ? array_merge( BLIPEV_Settings::defaults(), $s ) : self::design();
		$brand = 'theme' !== $s['look'];
		$own   = self::is_hex( $s['accent'] ) ? $s['accent'] : '';
		$vars  = array();
		$parts = array();

		if ( $brand ) {
			// The built-in look: plum and gold, a warm card, Fraunces for titles (bundled, never fetched).
			$b                          = self::brand_colors();
			$accent                     = $own ? $own : $b['accent'];
			$vars['--blipev-accent']       = $accent;
			$vars['--blipev-on-accent']    = $own ? self::contrast_text( $own ) : $b['on_accent'];
			$vars['--blipev-surface']      = $b['surface'];
			$vars['--blipev-text']         = $b['text'];
			$vars['--blipev-muted']        = $b['muted'];
			$vars['--blipev-line']         = $b['line'];
			$date                       = $own ? $own : $b['date'];
			$vars['--blipev-date-color']   = $date;
			$vars['--blipev-on-date']      = self::contrast_text( $date );
			$vars['--blipev-font-heading'] = '"CP Fraunces", Georgia, "Times New Roman", serif';
			$vars['--blipev-btn-radius']   = '999px';
			$parts['font']              = '@font-face{font-family:"CP Fraunces";font-style:normal;font-weight:100 900;font-display:swap;src:url("' . esc_url_raw( BLIPEV_URL . 'assets/fonts/fraunces-latin-normal.woff2' ) . '") format("woff2")}';
			$parts['titles']            = '.blipev .blipev-heading,.blipev .blipev-title,.blipev .blipev-single__h,.blipev .blipev-box__h,.blipev .blipev-ns__day{color:' . $b['heading'] . ';font-weight:600}';
			$parts['buttons']           = '.blipev .blipev-btn:not(.blipev-btn--ghost){background:var(--blipev-accent);color:var(--blipev-on-accent);--blipev-btn-text:var(--blipev-on-accent)}.blipev .blipev-btn:not(.blipev-btn--ghost):hover{filter:brightness(.92)}';
			$parts['dates']             = '.blipev .blipev-row .blipev-date{background:var(--blipev-date-color);color:var(--blipev-on-date);border-radius:14px;padding:9px 4px}.blipev .blipev-row .blipev-date span{color:inherit}';
		} else {
			// Use my theme's colors: the theme's colors and fonts, with the main color the church picked.
			$accent = $own;
			if ( ! $accent ) {
				$theme  = self::theme_accent();
				$accent = $theme ? $theme['color'] : '';
			}
			if ( ! $accent ) {
				// Classic theme with no palette: frontend.js reads the theme's link color.
				$accent               = self::PLUGIN_ACCENT;
				$vars['--blipev-detect'] = '1';
			}
			$vars['--blipev-accent']    = $accent;
			$vars['--blipev-on-accent'] = self::contrast_text( $accent );
			$fonts                   = self::theme_font_slugs();
			$heading_slug            = isset( $fonts['heading'] ) ? 'heading' : ( isset( $fonts['primary'] ) ? 'primary' : '' );
			if ( $heading_slug ) {
				$vars['--blipev-font-heading'] = 'var(--wp--preset--font-family--' . $heading_slug . ', inherit)';
			}
		}
		$vars['--blipev-radius'] = self::radius_px( $s['radius'] ) . 'px';

		$hide = array(
			'show_image'    => '.blipev .blipev-card__media',
			'show_time'     => '.blipev .blipev-meta__time',
			'show_location' => '.blipev .blipev-meta__where',
		);
		$parts['hide'] = '';
		foreach ( $hide as $key => $selector ) {
			if ( empty( $s[ $key ] ) ) {
				$parts['hide'] .= $selector . '{display:none}';
			}
		}

		/**
		 * The CSS variables, before they are written out.
		 *
		 * @param array $vars Variable => value.
		 * @param array $s    Settings they were built from.
		 */
		$vars = (array) apply_filters( 'blipev_css_variables', $vars, $s );
		/**
		 * The CSS rules after the variables, by name: font, titles, buttons, dates, hide.
		 *
		 * @param array $parts Name => CSS.
		 * @param array $s     Settings they were built from.
		 */
		$parts = (array) apply_filters( 'blipev_css_parts', $parts, $s );

		$css = '';
		foreach ( $vars as $k => $v ) {
			$css .= $k . ':' . $v . ';';
		}
		$css = '.blipev{' . $css . '}' . implode( '', $parts );

		/**
		 * The finished design CSS.
		 *
		 * @param string $css CSS.
		 * @param array  $s   Settings it was built from.
		 */
		return (string) apply_filters( 'blipev_css', $css, $s );
	}

	/**
	 * Kept for add-ons written against 0.2.
	 *
	 * @return string
	 */
	public static function css_variables() {
		return self::css();
	}

	/**
	 * Fallback image attachment id for events without a picture.
	 *
	 * @return int
	 */
	public static function fallback_image() {
		/**
		 * A picture for events that have none, as an attachment id.
		 *
		 * @param int $id Attachment id. 0 for none.
		 */
		return (int) apply_filters( 'blipev_fallback_image', 0 );
	}
}
