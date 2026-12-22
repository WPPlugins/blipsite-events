<?php
/**
 * Blocks and shared front-end assets.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Events and Next Service blocks (server-rendered).
 */
class BLIPEV_Blocks {

	/**
	 * Hook up.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'init', array( __CLASS__, 'register_blocks' ), 20 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
	}

	/**
	 * Register CSS/JS used by blocks, shortcodes and event pages.
	 */
	public static function register_assets() {
		wp_register_style( 'blipev-frontend', BLIPEV_URL . 'assets/css/frontend.css', array(), BLIPEV_VERSION );
		wp_add_inline_style( 'blipev-frontend', BLIPEV_Appearance::css() );
		wp_register_script(
			'blipev-frontend',
			BLIPEV_URL . 'assets/js/frontend.js',
			array(),
			BLIPEV_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_register_script(
			'blipev-blocks-editor',
			BLIPEV_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
			BLIPEV_VERSION,
			true
		);
	}

	/**
	 * Data for the block editor (tags for pickers, layouts).
	 *
	 * @return array
	 */
	private static function editor_data() {
		$tags = array();
		foreach ( BLIPEV_Post_Types::all_tags() as $t ) {
			$tags[] = array(
				'id'       => $t['id'],
				'name'     => $t['name'],
				'group'    => $t['group'],
				'category' => $t['category'],
			);
		}
		$layouts = array();
		foreach ( BLIPEV_Renderer::layouts() as $value => $label ) {
			$layouts[] = array(
				'value' => $value,
				'label' => $label,
			);
		}
		return array(
			'tags'        => $tags,
			'layouts'     => $layouts,
			'connected'   => BLIPEV_Settings::has_credentials(),
			'settingsUrl' => admin_url( 'admin.php?page=blipev-settings' ),
		);
	}

	/**
	 * Register the blocks.
	 */
	public static function register_blocks() {
		register_block_type(
			BLIPEV_DIR . 'blocks/events',
			array(
				'render_callback' => function ( $attributes ) {
					$wrapper = get_block_wrapper_attributes();
					return '<div ' . $wrapper . '>' . BLIPEV_Renderer::events( (array) $attributes ) . '</div>';
				},
			)
		);
		register_block_type(
			BLIPEV_DIR . 'blocks/next-service',
			array(
				'render_callback' => function ( $attributes ) {
					$wrapper = get_block_wrapper_attributes();
					return '<div ' . $wrapper . '>' . BLIPEV_Renderer::next_service( (array) $attributes ) . '</div>';
				},
			)
		);
	}

	/**
	 * Pass tags and layouts to the editor script.
	 */
	public static function editor_assets() {
		wp_add_inline_script( 'blipev-blocks-editor', 'window.blipevBlocks = ' . wp_json_encode( self::editor_data() ) . ';', 'before' );
	}
}
