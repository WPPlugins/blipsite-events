<?php
/**
 * The Design screen: the look, one main color, corners, and which details show.
 *
 * Events start in the built-in look. "Use my theme's colors" hands colors and fonts to the theme.
 * The Pro add-on replaces this screen with its own (`blipev_design_screen`) and adds its own
 * settings to what is saved (`blipev_design_keys`, `blipev_sanitize_design`).
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Design screen and cleaning what it saves.
 */
class BLIPEV_Design {

	/**
	 * Corner choices, in pixels.
	 *
	 * @return array px => label
	 */
	public static function corners() {
		return array(
			0  => __( 'Square', 'blipsite-events' ),
			8  => __( 'Slightly rounded', 'blipsite-events' ),
			14 => __( 'Round', 'blipsite-events' ),
		);
	}

	/**
	 * The keys the Design screen saves.
	 *
	 * @return string[]
	 */
	public static function keys() {
		/**
		 * More keys an add-on's Design screen saves. Each is read as text, then cleaned in `blipev_sanitize_design`.
		 *
		 * @param string[] $keys Setting keys.
		 */
		return (array) apply_filters( 'blipev_design_keys', array( 'look', 'accent', 'radius', 'show_image', 'show_time', 'show_location' ) );
	}

	/**
	 * Every Design key, read from the submitted form, cleaned as text, then narrowed by sanitize().
	 *
	 * @return array
	 */
	public static function from_post() {
		$p = array();
		// phpcs:disable WordPress.Security.NonceVerification -- callers check the nonce first.
		foreach ( self::keys() as $key ) {
			if ( isset( $_POST[ $key ] ) && ! is_array( $_POST[ $key ] ) ) {
				$p[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
			}
		}
		if ( empty( $_POST['accent_own'] ) && ! isset( $_POST['blipev_full_design'] ) ) {
			$p['accent'] = '';
		}
		// phpcs:enable
		return self::sanitize( $p );
	}

	/**
	 * Clean design values.
	 *
	 * @param array $p Values, already cleaned as text.
	 * @return array
	 */
	public static function sanitize( array $p ) {
		$v = array(
			'look'          => isset( $p['look'] ) && 'theme' === $p['look'] ? 'theme' : 'brand',
			'accent'        => isset( $p['accent'] ) ? (string) sanitize_hex_color( trim( (string) $p['accent'] ) ) : '',
			'radius'        => isset( $p['radius'] ) && is_numeric( $p['radius'] ) ? BLIPEV_Appearance::radius_px( $p['radius'] ) : 14,
			'show_image'    => ! empty( $p['show_image'] ),
			'show_time'     => ! empty( $p['show_time'] ),
			'show_location' => ! empty( $p['show_location'] ),
		);
		/**
		 * Clean the values an add-on's Design screen saves.
		 *
		 * @param array $v Cleaned values.
		 * @param array $p Values from the form, already cleaned as text.
		 */
		return (array) apply_filters( 'blipev_sanitize_design', $v, $p );
	}

	/**
	 * The Design tab.
	 *
	 * @param array $s Settings.
	 */
	public static function tab( array $s ) {
		if ( has_action( 'blipev_design_screen' ) ) {
			/**
			 * An add-on's own Design screen, in place of this one.
			 *
			 * @param array $s Settings.
			 */
			do_action( 'blipev_design_screen', $s );
			return;
		}
		$own    = BLIPEV_Appearance::is_hex( $s['accent'] );
		$brand  = BLIPEV_Appearance::brand_colors();
		$theme  = BLIPEV_Appearance::theme_accent();
		$color  = $own ? $s['accent'] : ( 'theme' === $s['look'] && $theme && BLIPEV_Appearance::is_hex( $theme['color'] ) ? $theme['color'] : $brand['accent'] );
		$radius = BLIPEV_Appearance::radius_px( $s['radius'] );
		BLIPEV_Admin::intro( __( 'Design', 'blipsite-events' ), __( 'Choose how events look on your site. Changes go live when you save.', 'blipsite-events' ) );
		BLIPEV_Admin::form_open( 'appearance' );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Look', 'blipsite-events' ); ?></th>
				<td><fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Look', 'blipsite-events' ); ?></legend>
					<label><input type="radio" name="look" value="brand" <?php checked( 'theme' !== $s['look'] ); ?>> <?php esc_html_e( 'Built-in look: plum buttons, gold date badges and serif titles', 'blipsite-events' ); ?></label><br>
					<label><input type="radio" name="look" value="theme" <?php checked( 'theme', $s['look'] ); ?>> <?php esc_html_e( 'Use my theme\'s colors: the colors and fonts your theme sets', 'blipsite-events' ); ?></label>
				</fieldset></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Main color', 'blipsite-events' ); ?></th>
				<td>
					<label><input type="checkbox" name="accent_own" value="1" <?php checked( $own ); ?>> <?php esc_html_e( 'Use my own color for buttons, links and date badges', 'blipsite-events' ); ?></label><br>
					<label class="screen-reader-text" for="blipev-accent"><?php esc_html_e( 'Main color', 'blipsite-events' ); ?></label>
					<input type="color" id="blipev-accent" name="accent" value="<?php echo esc_attr( strtolower( $color ) ); ?>">
					<p class="description"><?php esc_html_e( 'Leave the box unticked to use the look\'s own color.', 'blipsite-events' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Corners', 'blipsite-events' ); ?></th>
				<td><fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Corners', 'blipsite-events' ); ?></legend>
					<?php foreach ( self::corners() as $px => $label ) : ?>
						<label><input type="radio" name="radius" value="<?php echo (int) $px; ?>" <?php checked( $radius, (int) $px ); ?>> <?php echo esc_html( $label ); ?></label><br>
					<?php endforeach; ?>
				</fieldset></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Show', 'blipsite-events' ); ?></th>
				<td><fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Show', 'blipsite-events' ); ?></legend>
					<label><input type="checkbox" name="show_image" value="1" <?php checked( ! empty( $s['show_image'] ) ); ?>> <?php esc_html_e( 'Pictures on cards', 'blipsite-events' ); ?></label><br>
					<label><input type="checkbox" name="show_time" value="1" <?php checked( ! empty( $s['show_time'] ) ); ?>> <?php esc_html_e( 'Times', 'blipsite-events' ); ?></label><br>
					<label><input type="checkbox" name="show_location" value="1" <?php checked( ! empty( $s['show_location'] ) ); ?>> <?php esc_html_e( 'Places', 'blipsite-events' ); ?></label>
				</fieldset></td>
			</tr>
		</table>
		<p class="blipev-muted"><?php esc_html_e( 'More colors, fonts, a live preview and Match my site come with the Pro add-on, a separate plugin.', 'blipsite-events' ); ?> <a href="<?php echo esc_url( BLIPEV_Admin::url( 'pro' ) ); ?>"><?php esc_html_e( 'See what Pro adds', 'blipsite-events' ); ?></a></p>
		<?php
		BLIPEV_Admin::form_close();
	}
}
