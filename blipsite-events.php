<?php
/**
 * Plugin Name:       Blipsite Events for Planning Center
 * Description:       Your Planning Center events as real pages on your own site, where search engines can read them. They update on their own.
 * Version:           1.0.5
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Plugin URI:        https://events.blipsite.com/
 * Author:            Blipsite LLC
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       blipsite-events
 *
 * This plugin is an independent product and is not affiliated with or endorsed by Planning Center or WordPress.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

define( 'BLIPEV_VERSION', '1.0.5' );
define( 'BLIPEV_DB_VERSION', '1' );
define( 'BLIPEV_FILE', __FILE__ );
define( 'BLIPEV_DIR', plugin_dir_path( __FILE__ ) );
define( 'BLIPEV_URL', plugin_dir_url( __FILE__ ) );

require_once BLIPEV_DIR . 'includes/class-upgrade.php';
require_once BLIPEV_DIR . 'includes/class-settings.php';
require_once BLIPEV_DIR . 'includes/class-crypto.php';
require_once BLIPEV_DIR . 'includes/class-oauth.php';
require_once BLIPEV_DIR . 'includes/class-api-client.php';
require_once BLIPEV_DIR . 'includes/class-post-types.php';
require_once BLIPEV_DIR . 'includes/class-instances.php';
require_once BLIPEV_DIR . 'includes/class-images.php';
require_once BLIPEV_DIR . 'includes/sources/interface-source.php';
require_once BLIPEV_DIR . 'includes/sources/class-calendar-source.php';
require_once BLIPEV_DIR . 'includes/class-sync.php';
require_once BLIPEV_DIR . 'includes/class-query.php';
require_once BLIPEV_DIR . 'includes/class-appearance.php';
require_once BLIPEV_DIR . 'includes/class-renderer.php';
require_once BLIPEV_DIR . 'includes/class-event-page.php';
require_once BLIPEV_DIR . 'includes/class-ical.php';
require_once BLIPEV_DIR . 'includes/class-blocks.php';
require_once BLIPEV_DIR . 'includes/class-shortcodes.php';
require_once BLIPEV_DIR . 'includes/admin/class-admin.php';
require_once BLIPEV_DIR . 'includes/admin/class-design.php';
require_once BLIPEV_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'BLIPEV_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'BLIPEV_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'BLIPEV_Plugin', 'instance' ) );
