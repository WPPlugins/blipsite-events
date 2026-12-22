<?php
/**
 * Settings screens.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI: Home, Design, Events, Pages, Sync, Connection, Pro.
 */
class BLIPEV_Admin {

	const PAGE = 'blipev-settings';
	const CAP  = 'manage_options';

	/**
	 * Hook up.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_blipev_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_blipev_test', array( __CLASS__, 'test_connection' ) );
		add_action( 'admin_post_blipev_oauth_start', array( __CLASS__, 'oauth_start' ) );
		add_action( 'admin_post_blipev_oauth_disconnect', array( __CLASS__, 'oauth_disconnect' ) );
		add_action( 'admin_init', array( __CLASS__, 'oauth_return' ) );
		add_action( 'admin_post_blipev_sync', array( __CLASS__, 'sync_now' ) );
		add_action( 'admin_post_blipev_create_page', array( __CLASS__, 'create_page' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BLIPEV_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ) );
	}

	/**
	 * Tabs. Pro can add more through the filter. The slugs are stable; only the labels changed in 0.3.
	 *
	 * @return array slug => label
	 */
	public static function tabs() {
		return apply_filters(
			'blipev_settings_tabs',
			array(
				'home'       => __( 'Home', 'blipsite-events' ),
				'appearance' => __( 'Design', 'blipsite-events' ),
				'sources'    => __( 'Events', 'blipsite-events' ),
				'display'    => __( 'Settings', 'blipsite-events' ),
				'sync'       => __( 'Sync', 'blipsite-events' ),
				'connection' => __( 'Connection', 'blipsite-events' ),
				'pro'        => __( 'Pro', 'blipsite-events' ),
			)
		);
	}

	/**
	 * The plugin's mark. One color in the menu; plum with the gold dot everywhere else.
	 *
	 * @param string $bars Bar color.
	 * @param string $dot  Dot color.
	 * @param int    $size Height in pixels.
	 * @return string SVG.
	 */
	public static function mark( $bars = '#2A1E3B', $dot = '#F2A93B', $size = 28 ) {
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="14 12.5 35 39" width="' . (int) round( $size * 35 / 39 ) . '" height="' . (int) $size . '" aria-hidden="true" focusable="false">'
			. '<g fill="' . esc_attr( $bars ) . '"><rect x="16" y="14.5" width="31" height="6.5" rx="3.25"/><rect x="16" y="24" width="13" height="6.5" rx="3.25"/><rect x="16" y="33.5" width="13" height="6.5" rx="3.25"/><rect x="16" y="43" width="31" height="6.5" rx="3.25"/></g>'
			. '<circle cx="40.5" cy="32" r="5.5" fill="' . esc_attr( $dot ) . '"/></svg>';
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_menu_page(
			'Blipsite Events',
			'Blipsite Events',
			self::CAP,
			self::PAGE,
			array( __CLASS__, 'render' ),
			'data:image/svg+xml;base64,' . base64_encode( self::mark( '#a7aaad', '#a7aaad', 20 ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- an inline menu icon, as WordPress documents.
			26
		);
		foreach ( self::tabs() as $slug => $label ) {
			$menu_slug = 'home' === $slug ? self::PAGE : self::PAGE . '&tab=' . $slug;
			add_submenu_page( self::PAGE, 'Blipsite Events', $label, self::CAP, $menu_slug, array( __CLASS__, 'render' ) );
		}
	}

	/**
	 * Highlight the right entry in the side menu for the section on screen.
	 *
	 * @param string|null $file Submenu entry WordPress picked.
	 * @return string|null
	 */
	public static function submenu_file( $file ) {
		global $plugin_page;
		if ( self::PAGE !== $plugin_page ) {
			return $file;
		}
		$tab = self::current_tab();
		return 'home' === $tab ? self::PAGE : self::PAGE . '&tab=' . $tab;
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'blipsite-events' ) . '</a>' );
		return $links;
	}

	/**
	 * Settings URL.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra args.
	 * @return string
	 */
	public static function url( $tab = 'home', array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Prompt to connect, shown once on the dashboard and plugins screen.
	 */
	public static function setup_notice() {
		$screen = get_current_screen();
		if ( ! current_user_can( self::CAP ) || ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || BLIPEV_Settings::has_credentials() ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'Blipsite Events is almost ready.', 'blipsite-events' ) . ' <a href="' . esc_url( self::url( 'home' ) ) . '">' . esc_html__( 'Connect Planning Center in about two minutes', 'blipsite-events' ) . '</a></p></div>';
	}

	/**
	 * CSS and JS for the settings page.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'blipev-admin', BLIPEV_URL . 'assets/css/admin.css', array(), BLIPEV_VERSION );
	}

	/**
	 * Flash a notice on the next page load.
	 *
	 * @param string $type    success|error|warning|info.
	 * @param string $message Message.
	 */
	private static function flash( $type, $message ) {
		set_transient( 'blipev_notice_' . get_current_user_id(), array( $type, $message ), 60 );
	}

	/**
	 * Print and clear the flashed notice.
	 */
	private static function print_flash() {
		$key    = 'blipev_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! $notice ) {
			return;
		}
		delete_transient( $key );
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $notice[0] ), wp_kses_post( $notice[1] ) );
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	private static function current_tab() {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'home'; // phpcs:ignore WordPress.Security.NonceVerification
		$tabs = self::tabs();
		return isset( $tabs[ $tab ] ) ? $tab : 'home';
	}

	// Page.

	/**
	 * Where setup stands. One place, so the header, Home and notices agree.
	 *
	 * @return array
	 */
	private static function state() {
		$status    = BLIPEV_Settings::status();
		$has_creds = BLIPEV_Settings::has_credentials();
		$broken    = BLIPEV_OAuth::has_tokens() && BLIPEV_OAuth::needs_reconnect() && ! BLIPEV_Settings::has_pat();
		$cal       = isset( $status['results']['calendar'] ) ? $status['results']['calendar'] : array();
		$page_id   = (int) BLIPEV_Settings::get( 'events_page_id', 0 );
		$page_live = $page_id && 'publish' === get_post_status( $page_id );
		return array(
			'connected' => $has_creds && ! $broken,
			'broken'    => $broken,
			'org'       => isset( $status['org_name'] ) ? (string) $status['org_name'] : '',
			'synced'    => ! empty( $status['last_success'] ) ? (int) $status['last_success'] : 0,
			'events'    => isset( $cal['events'] ) ? (int) $cal['events'] : 0,
			'error'     => isset( $status['last_error'] ) ? (string) $status['last_error'] : '',
			'page_url'  => $page_live ? get_permalink( $page_id ) : '',
			'designed'  => (bool) BLIPEV_Settings::get( 'design_saved', false ),
		);
	}

	/**
	 * Render the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$tab   = self::current_tab();
		$s     = BLIPEV_Settings::all();
		$state = self::state();
		if ( $state['broken'] ) {
			$pill = array( 'warn', __( 'Connection ended', 'blipsite-events' ) );
		} elseif ( $state['connected'] ) {
			/* translators: %s: church name in Planning Center */
			$pill = array( 'ok', $state['org'] ? sprintf( __( 'Connected to %s', 'blipsite-events' ), $state['org'] ) : __( 'Connected', 'blipsite-events' ) );
		} else {
			$pill = array( 'off', __( 'Not connected yet', 'blipsite-events' ) );
		}
		?>
		<div class="wrap blipev-admin blipev-admin--<?php echo esc_attr( $tab ); ?>">
			<header class="blipev-top">
				<a class="blipev-lockup" href="<?php echo esc_url( self::url( 'home' ) ); ?>">
					<?php echo self::mark(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<span class="blipev-wordmark">Blipsite <em>Events</em></span>
				</a>
				<?php if ( BLIPEV_Plugin::is_pro() ) : ?>
					<span class="blipev-badge">Pro</span>
				<?php endif; ?>
				<a class="blipev-pillstat blipev-pillstat--<?php echo esc_attr( $pill[0] ); ?>" href="<?php echo esc_url( self::url( 'connection' ) ); ?>"><?php echo esc_html( $pill[1] ); ?></a>
			</header>
			<h1 class="screen-reader-text">Blipsite Events</h1>
			<nav class="blipev-tabs" aria-label="<?php esc_attr_e( 'Blipsite Events sections', 'blipsite-events' ); ?>">
				<?php foreach ( self::tabs() as $slug => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $slug ) ); ?>" class="blipev-tab <?php echo $slug === $tab ? 'is-active' : ''; ?>" <?php echo $slug === $tab ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<hr class="wp-header-end">
			<?php self::print_flash(); ?>
			<div class="blipev-admin__body">
			<?php
			switch ( $tab ) {
				case 'home':
					self::tab_home( $s, $state );
					break;
				case 'connection':
					self::tab_connection( $s );
					break;
				case 'sources':
					self::tab_sources( $s );
					break;
				case 'sync':
					self::tab_sync( $s );
					break;
				case 'display':
					self::tab_display( $s );
					break;
				case 'appearance':
					BLIPEV_Design::tab( $s );
					break;
				case 'pro':
					self::tab_pro( $s );
					break;
				default:
					/**
					 * Render a custom settings tab.
					 *
					 * @param array $s Settings.
					 */
					do_action( 'blipev_settings_tab_' . $tab, $s );
			}
			?>
			</div>
			<p class="blipev-legal"><?php esc_html_e( 'This plugin is an independent product and is not affiliated with or endorsed by Planning Center or WordPress.', 'blipsite-events' ); ?></p>
		</div>
		<?php
	}

	/**
	 * A short page heading with one line of help.
	 *
	 * @param string $title Title.
	 * @param string $lede  One sentence.
	 */
	public static function intro( $title, $lede ) {
		echo '<div class="blipev-intro"><h2 class="blipev-h">' . esc_html( $title ) . '</h2><p>' . esc_html( $lede ) . '</p></div>';
	}

	/**
	 * Home: where things stand and the one next thing to do.
	 *
	 * @param array $s     Settings.
	 * @param array $state Setup state.
	 */
	private static function tab_home( array $s, array $state ) {
		$steps = array(
			array( $state['connected'], __( 'Connect Planning Center', 'blipsite-events' ), __( 'Sign in once. It takes about two minutes.', 'blipsite-events' ), self::url( 'connection' ) ),
			array( (bool) $state['synced'], __( 'Bring in your events', 'blipsite-events' ), __( 'The first sync copies your public events to this site.', 'blipsite-events' ), self::url( 'sync' ) ),
			array( (bool) $state['page_url'], __( 'Create your events page', 'blipsite-events' ), __( 'One page that always shows what is coming up.', 'blipsite-events' ), self::url( 'display' ) ),
		);
		$steps[] = array( $state['designed'], __( 'Make it yours', 'blipsite-events' ), __( 'Keep the built-in look, or switch to your theme\'s colors and pick a main color.', 'blipsite-events' ), self::url( 'appearance' ) );
		$current = -1;
		foreach ( $steps as $i => $step ) {
			if ( ! $step[0] ) {
				$current = $i;
				break;
			}
		}
		?>
		<section class="blipev-hero">
			<div class="blipev-hero__text">
			<?php if ( $state['broken'] ) : ?>
				<p class="blipev-eyebrow-admin"><?php esc_html_e( 'Needs attention', 'blipsite-events' ); ?></p>
				<h2 class="blipev-hero__h"><?php esc_html_e( 'The connection to Planning Center has ended.', 'blipsite-events' ); ?></h2>
				<p><?php esc_html_e( 'Your events are still on the site, but they have stopped updating. Connect again to pick up where you left off.', 'blipsite-events' ); ?></p>
				<div class="blipev-actions"><?php self::action_button( 'blipev_oauth_start', __( 'Connect again', 'blipsite-events' ), 'button button-primary button-hero' ); ?></div>
			<?php elseif ( 0 === $current ) : ?>
				<p class="blipev-eyebrow-admin"><?php esc_html_e( 'Welcome', 'blipsite-events' ); ?></p>
				<h2 class="blipev-hero__h"><?php echo wp_kses( __( 'Your events, in <em>your</em> church\'s look.', 'blipsite-events' ), array( 'em' => array() ) ); ?></h2>
				<p><?php esc_html_e( 'Connect Planning Center in about two minutes. After that, your events update on their own.', 'blipsite-events' ); ?></p>
				<div class="blipev-actions">
					<?php
					if ( BLIPEV_OAuth::is_available() ) {
						self::action_button( 'blipev_oauth_start', __( 'Connect to Planning Center', 'blipsite-events' ), 'button button-primary button-hero' );
					} else {
						echo '<a class="button button-primary button-hero" href="' . esc_url( self::url( 'connection' ) ) . '">' . esc_html__( 'Connect to Planning Center', 'blipsite-events' ) . '</a>';
					}
					?>
				</div>
			<?php elseif ( 1 === $current ) : ?>
				<p class="blipev-eyebrow-admin"><?php esc_html_e( 'Connected', 'blipsite-events' ); ?></p>
				<h2 class="blipev-hero__h"><?php esc_html_e( 'Now bring in your events.', 'blipsite-events' ); ?></h2>
				<p><?php esc_html_e( 'The first sync copies every event you have published to Church Center. It usually takes under a minute.', 'blipsite-events' ); ?></p>
				<div class="blipev-actions"><?php self::action_button( 'blipev_sync', __( 'Sync now', 'blipsite-events' ), 'button button-primary button-hero' ); ?></div>
			<?php elseif ( 2 === $current ) : ?>
				<p class="blipev-eyebrow-admin"><?php esc_html_e( 'Almost there', 'blipsite-events' ); ?></p>
				<h2 class="blipev-hero__h"><?php esc_html_e( 'Your events are ready for a page.', 'blipsite-events' ); ?></h2>
				<p>
					<?php
					/* translators: %d: number of events */
					echo esc_html( sprintf( _n( '%d event is on this site.', '%d events are on this site.', $state['events'], 'blipsite-events' ), $state['events'] ) . ' ' . __( 'Create an events page and we will put them on it for you.', 'blipsite-events' ) );
					?>
				</p>
				<div class="blipev-actions"><a class="button button-primary button-hero" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=blipev_create_page' ), 'blipev_create_page' ) ); ?>"><?php esc_html_e( 'Create my events page', 'blipsite-events' ); ?></a></div>
			<?php else : ?>
				<p class="blipev-eyebrow-admin"><?php esc_html_e( 'All set', 'blipsite-events' ); ?></p>
				<h2 class="blipev-hero__h"><?php esc_html_e( 'Connected to Planning Center', 'blipsite-events' ); ?></h2>
				<p>
					<?php
					/* translators: 1: number of events, 2: time since the last sync, e.g. "3 minutes" */
					echo esc_html( sprintf( _n( '%1$d event synced %2$s ago.', '%1$d events synced %2$s ago.', $state['events'], 'blipsite-events' ), $state['events'], human_time_diff( $state['synced'] ) ) . ' ' . __( 'Your events page is live.', 'blipsite-events' ) );
					?>
				</p>
				<div class="blipev-actions">
					<a class="button button-primary button-hero" href="<?php echo esc_url( $state['page_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View events page', 'blipsite-events' ); ?></a>
					<?php if ( ! $state['designed'] ) : ?>
						<a class="button button-hero" href="<?php echo esc_url( self::url( 'appearance' ) ); ?>"><?php esc_html_e( 'Make it yours', 'blipsite-events' ); ?></a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $state['error'] && ! $state['broken'] ) : ?>
				<p class="blipev-status blipev-status--err"><?php echo esc_html( $state['error'] ); ?></p>
			<?php endif; ?>
			</div>
			<ol class="blipev-press" aria-label="<?php esc_attr_e( 'Setup steps', 'blipsite-events' ); ?>">
				<?php foreach ( $steps as $i => $step ) : ?>
					<li class="blipev-press__step <?php echo $step[0] ? 'is-done' : ( $i === $current ? 'is-now' : '' ); ?>">
						<span class="blipev-press__dot" aria-hidden="true"></span>
						<a href="<?php echo esc_url( $step[3] ); ?>"><strong><?php echo esc_html( $step[1] ); ?></strong><span><?php echo esc_html( $step[0] ? __( 'Done', 'blipsite-events' ) : $step[2] ); ?></span></a>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>

		<div class="blipev-tiles">
			<a class="blipev-tile" href="<?php echo esc_url( self::url( 'appearance' ) ); ?>">
				<span class="blipev-tile__icon"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="13.5" cy="6.5" r="1"/><circle cx="17.5" cy="10.5" r="1"/><circle cx="8.5" cy="7.5" r="1"/><circle cx="6.5" cy="12.5" r="1"/><path d="M12 2a10 10 0 1 0 0 20c1.1 0 2-.9 2-2 0-.5-.2-1-.5-1.3-.3-.4-.5-.8-.5-1.3 0-1.1.9-2 2-2h2.3A4.7 4.7 0 0 0 22 10.7C22 5.9 17.5 2 12 2z"/></svg></span>
				<strong><?php esc_html_e( 'Design', 'blipsite-events' ); ?></strong>
				<span><?php esc_html_e( 'The look, a main color, corners, and which details show.', 'blipsite-events' ); ?></span>
			</a>
			<a class="blipev-tile" href="<?php echo esc_url( self::url( 'sources' ) ); ?>">
				<span class="blipev-tile__icon"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg></span>
				<strong><?php esc_html_e( 'Events', 'blipsite-events' ); ?></strong>
				<span><?php esc_html_e( 'Choose which events show, and which never do.', 'blipsite-events' ); ?></span>
			</a>
			<a class="blipev-tile" href="<?php echo esc_url( self::url( 'display' ) ); ?>">
				<span class="blipev-tile__icon"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg></span>
				<strong><?php esc_html_e( 'Settings', 'blipsite-events' ); ?></strong>
				<span><?php esc_html_e( 'Your events page, event pages, service times and contacts.', 'blipsite-events' ); ?></span>
			</a>
		</div>

		<section class="blipev-panel">
			<h2 class="blipev-h"><?php esc_html_e( 'Put events anywhere', 'blipsite-events' ); ?></h2>
			<p><?php echo wp_kses( __( 'In the page editor, add the <strong>Planning Center Events</strong> block or the <strong>Next Service</strong> block. Each block can show one ministry, a list or cards, and as many events as you like.', 'blipsite-events' ), array( 'strong' => array() ) ); ?></p>
			<p class="blipev-muted"><?php esc_html_e( 'Using a page builder? These shortcodes do the same thing:', 'blipsite-events' ); ?> <code>[blipsite_events]</code> <code>[blipsite_next_service]</code></p>
		</section>
		<?php
	}

	/**
	 * Opening of a settings form.
	 *
	 * @param string $tab Tab.
	 */
	public static function form_open( $tab ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="blipev-form">';
		echo '<input type="hidden" name="action" value="blipev_save"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		wp_nonce_field( 'blipev_save_' . $tab );
	}

	/**
	 * Close a settings form.
	 */
	public static function form_close() {
		submit_button( __( 'Save changes', 'blipsite-events' ) );
		echo '</form>';
	}

	/**
	 * A small button form for an admin-post action.
	 *
	 * @param string $action  Action.
	 * @param string $label   Label.
	 * @param string $button_class Button class.
	 */
	private static function action_button( $action, $label, $button_class = 'button' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="blipev-inline-form">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
		echo '<button type="submit" class="' . esc_attr( $button_class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Connection tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_connection( array $s ) {
		$status    = BLIPEV_Settings::status();
		$has_creds = BLIPEV_Settings::has_credentials();
		$has_pat   = BLIPEV_Settings::has_pat();
		$signed_in = BLIPEV_OAuth::is_connected();
		$expired   = BLIPEV_OAuth::has_tokens() && BLIPEV_OAuth::needs_reconnect();
		$available = BLIPEV_OAuth::is_available();
		$using_pat = $has_pat && ! $signed_in;
		$broken    = $expired && ! $has_pat;
		self::intro( __( 'Connection', 'blipsite-events' ), __( 'How this site talks to Planning Center. It only reads. It never changes anything there.', 'blipsite-events' ) );
		?>
		<div class="blipev-panel">
			<?php if ( $broken ) : ?>
				<p class="blipev-status blipev-status--warn"><?php esc_html_e( 'The Planning Center connection has ended. Connect again to keep events up to date.', 'blipsite-events' ); ?></p>
			<?php elseif ( $has_creds && ! empty( $status['org_name'] ) ) : ?>
				<p class="blipev-status blipev-status--ok">
					<?php
					/* translators: 1: organization name, 2: number of events */
					printf( esc_html__( 'Connected to %1$s. %2$s public upcoming events found.', 'blipsite-events' ), '<strong>' . esc_html( $status['org_name'] ) . '</strong>', esc_html( isset( $status['public_events'] ) ? (string) $status['public_events'] : '?' ) );
					?>
				</p>
				<p class="blipev-muted"><?php echo esc_html( $using_pat ? __( 'Using a personal access token.', 'blipsite-events' ) : __( 'Signed in with Planning Center.', 'blipsite-events' ) ); ?></p>
			<?php elseif ( $has_creds ) : ?>
				<p class="blipev-status"><?php echo esc_html( $using_pat ? __( 'Token saved. Test the connection to check it.', 'blipsite-events' ) : __( 'Signed in with Planning Center. Test the connection to check it.', 'blipsite-events' ) ); ?></p>
			<?php else : ?>
				<p class="blipev-status blipev-status--warn"><?php esc_html_e( 'Not connected yet.', 'blipsite-events' ); ?></p>
			<?php endif; ?>

			<?php if ( $available && ! $signed_in ) : ?>
				<p><?php esc_html_e( 'You will be sent to Planning Center to approve read-only access to Calendar, then brought back here. Sign in with a login that can view Calendar.', 'blipsite-events' ); ?></p>
			<?php endif; ?>
			<div class="blipev-actions">
			<?php
			if ( $available && ! $signed_in ) {
				self::action_button( 'blipev_oauth_start', $expired ? __( 'Connect to Planning Center again', 'blipsite-events' ) : __( 'Connect to Planning Center', 'blipsite-events' ), 'button button-primary' );
			}
			if ( $has_creds && ! $broken ) {
				self::action_button( 'blipev_test', __( 'Test connection', 'blipsite-events' ) );
			}
			if ( BLIPEV_OAuth::has_tokens() ) {
				self::action_button( 'blipev_oauth_disconnect', __( 'Disconnect', 'blipsite-events' ), 'button button-link-delete' );
			}
			?>
			</div>
			<?php if ( $available ) : ?>
				<p class="description">
					<?php
					/* translators: %s: host name of the connection service */
					printf( esc_html__( 'The sign-in passes through %s, which hands the connection to this site and keeps no copy of it. Event data travels directly between this site and Planning Center.', 'blipsite-events' ), '<code>' . esc_html( (string) wp_parse_url( BLIPEV_OAuth::broker_url(), PHP_URL_HOST ) ) . '</code>' );
					?>
				</p>
			<?php endif; ?>
		</div>

		<?php if ( $available ) : ?>
			<details class="blipev-advanced" <?php echo $using_pat ? 'open' : ''; ?>>
			<summary><?php esc_html_e( 'Use a personal access token instead (advanced)', 'blipsite-events' ); ?></summary>
			<p class="description"><?php esc_html_e( 'For churches that prefer not to use the sign-in. A token is only used when the site is not signed in with Planning Center.', 'blipsite-events' ); ?></p>
		<?php endif; ?>
		<?php self::form_open( 'connection' ); ?>
		<h2><?php esc_html_e( 'Personal access token', 'blipsite-events' ); ?></h2>
		<ol class="blipev-steps">
			<li><?php echo wp_kses_post( __( 'Sign in at <a href="https://api.planningcenteronline.com/oauth/applications" target="_blank" rel="noopener">api.planningcenteronline.com</a> with a Planning Center login that has <strong>view</strong> access to Calendar (and Registrations and Groups if you use Pro). A dedicated "website" login is best, so this site can read but never change anything.', 'blipsite-events' ) ); ?></li>
			<li><?php esc_html_e( 'Under Personal Access Tokens, choose New Personal Access Token and give it a name like "Website".', 'blipsite-events' ); ?></li>
			<li><?php esc_html_e( 'Copy the Application ID and Secret into the fields below.', 'blipsite-events' ); ?></li>
		</ol>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="blipev-app-id"><?php esc_html_e( 'Application ID', 'blipsite-events' ); ?></label></th>
				<td><input type="text" id="blipev-app-id" name="app_id" class="regular-text code" autocomplete="off" value="<?php echo esc_attr( $s['app_id'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="blipev-secret"><?php esc_html_e( 'Secret', 'blipsite-events' ); ?></label></th>
				<td>
					<input type="password" id="blipev-secret" name="secret" class="regular-text code" autocomplete="new-password" value="" placeholder="<?php echo $s['secret'] ? esc_attr__( 'Saved. Leave empty to keep it.', 'blipsite-events' ) : ''; ?>">
					<p class="description"><?php esc_html_e( 'Stored encrypted in the WordPress database. Never shown to visitors.', 'blipsite-events' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
		self::form_close();
		if ( $available ) {
			echo '</details>';
		}
	}

	/**
	 * Tag checkbox list grouped by tag group.
	 *
	 * @param string $name     Field name.
	 * @param array  $selected Selected PCO ids.
	 */
	private static function tag_checkboxes( $name, array $selected ) {
		$tags = BLIPEV_Post_Types::all_tags();
		if ( ! $tags ) {
			echo '<p class="description">' . esc_html__( 'Tags appear here after the first sync.', 'blipsite-events' ) . '</p>';
			return;
		}
		$groups = array();
		foreach ( $tags as $t ) {
			$groups[ $t['group'] ? $t['group'] : __( 'Individual tags', 'blipsite-events' ) ][] = $t;
		}
		echo '<div class="blipev-taggroups">';
		foreach ( $groups as $group => $list ) {
			echo '<fieldset class="blipev-taggroup"><legend>' . esc_html( $group ) . '</legend>';
			foreach ( $list as $t ) {
				$dot = BLIPEV_Appearance::is_hex( $t['color'] ) ? '<span class="blipev-dot" style="background:' . esc_attr( $t['color'] ) . '"></span>' : '';
				printf(
					'<label><input type="checkbox" name="%1$s[]" value="%2$s" %3$s> %4$s%5$s <span class="blipev-muted">%6$s</span></label>',
					esc_attr( $name ),
					esc_attr( $t['id'] ),
					checked( in_array( $t['id'], $selected, true ), true, false ),
					$dot, // phpcs:ignore WordPress.Security.EscapeOutput
					esc_html( $t['name'] ),
					esc_html( $t['category'] ? sprintf( /* translators: %s: id */ __( 'category %s', 'blipsite-events' ), $t['id'] ) : '#' . $t['id'] )
				);
			}
			echo '</fieldset>';
		}
		echo '</div>';
	}

	/**
	 * Sources tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_sources( array $s ) {
		self::intro( __( 'Events', 'blipsite-events' ), __( 'Choose which Planning Center events show on this site.', 'blipsite-events' ) );
		self::form_open( 'sources' );
		$groups = get_option( 'blipev_tag_groups', array() );
		?>
		<h2><?php esc_html_e( 'Calendar events', 'blipsite-events' ); ?></h2>
		<p><label><input type="checkbox" checked disabled> <?php esc_html_e( 'Only events published to Church Center. Always on, so internal events like rehearsals and room bookings never appear.', 'blipsite-events' ); ?></label></p>
		<p><label><input type="checkbox" name="show_link_only" value="1" <?php checked( $s['show_link_only'] ); ?>> <?php esc_html_e( 'Also list events published as "link only" in Church Center (they always get their own page either way).', 'blipsite-events' ); ?></label></p>

		<h3><?php esc_html_e( 'Only sync events with these tags', 'blipsite-events' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Leave all unchecked to sync every public event. Blocks can narrow this further by category.', 'blipsite-events' ); ?></p>
		<?php self::tag_checkboxes( 'include_tags', array_map( 'strval', (array) $s['include_tags'] ) ); ?>

		<h3><?php esc_html_e( 'Never show events tagged', 'blipsite-events' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Keeps things like volunteer shifts off public pages everywhere. Blocks can hide more.', 'blipsite-events' ); ?></p>
		<?php self::tag_checkboxes( 'hide_tags', array_map( 'strval', (array) $s['hide_tags'] ) ); ?>

		<h3><?php esc_html_e( 'Campus filter', 'blipsite-events' ); ?></h3>
		<p>
			<label for="blipev-campus"><?php esc_html_e( 'Campus filter comes from this tag group:', 'blipsite-events' ); ?></label>
			<select id="blipev-campus" name="campus_group">
				<option value=""><?php esc_html_e( 'None', 'blipsite-events' ); ?></option>
				<?php foreach ( (array) $groups as $gid => $gname ) : ?>
					<option value="<?php echo esc_attr( $gid ); ?>" <?php selected( (string) $s['campus_group'], (string) $gid ); ?>><?php echo esc_html( $gname ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="description"><?php esc_html_e( 'With only one campus, the campus menu stays hidden automatically.', 'blipsite-events' ); ?></p>

		<div class="blipev-pro-box">
			<h3><?php esc_html_e( 'More sources', 'blipsite-events' ); ?> <span class="blipev-badge">Pro</span></h3>
			<?php if ( BLIPEV_Plugin::is_pro() ) : ?>
				<?php do_action( 'blipev_sources_tab_pro', $s ); ?>
			<?php else : ?>
				<p><?php esc_html_e( 'Sign-ups from Registrations and public Groups come with Pro.', 'blipsite-events' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		self::form_close();
	}

	/**
	 * Sync tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_sync( array $s ) {
		$status = BLIPEV_Settings::status();
		$cal    = isset( $status['results']['calendar'] ) ? $status['results']['calendar'] : null;
		self::intro( __( 'Sync', 'blipsite-events' ), __( 'Your events update on their own. Sync now if you just changed something in Planning Center.', 'blipsite-events' ) );
		?>
		<div class="blipev-panel">
			<?php if ( ! empty( $status['last_success'] ) ) : ?>
				<p class="blipev-status blipev-status--ok">
					<?php
					/* translators: 1: time ago, 2: event count, 3: date count */
					printf( esc_html__( 'Last synced %1$s ago. %2$d events with %3$d upcoming dates.', 'blipsite-events' ), esc_html( human_time_diff( (int) $status['last_success'] ) ), (int) ( $cal ? $cal['events'] : 0 ), (int) ( $cal ? $cal['instances'] : 0 ) );
					?>
				</p>
			<?php endif; ?>
			<?php if ( ! empty( $status['last_error'] ) ) : ?>
				<p class="blipev-status blipev-status--err"><?php echo esc_html( $status['last_error'] ); ?></p>
			<?php endif; ?>
			<?php if ( $cal && ! empty( $cal['warnings'] ) ) : ?>
				<details><summary><?php echo esc_html( sprintf( /* translators: %d: count */ _n( '%d warning', '%d warnings', count( $cal['warnings'] ), 'blipsite-events' ), count( $cal['warnings'] ) ) ); ?></summary>
					<ul>
					<?php
					foreach ( array_slice( $cal['warnings'], 0, 20 ) as $w ) :
						?>
						<li><?php echo esc_html( $w ); ?></li><?php endforeach; ?></ul>
				</details>
			<?php endif; ?>
			<?php
			$next = wp_next_scheduled( BLIPEV_Sync::HOOK );
			if ( $next ) {
				/* translators: %s: time until next sync */
				echo '<p class="blipev-muted">' . esc_html( sprintf( __( 'Next automatic sync in %s.', 'blipsite-events' ), human_time_diff( time(), $next ) ) ) . '</p>';
			}
			self::action_button( 'blipev_sync', __( 'Sync now', 'blipsite-events' ), 'button button-primary' );
			?>
		</div>
		<?php self::form_open( 'sync' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="blipev-interval"><?php esc_html_e( 'Check for changes', 'blipsite-events' ); ?></label></th>
				<td><select id="blipev-interval" name="sync_interval">
					<?php
					foreach ( array(
						'blipev_15min'  => __( 'Every 15 minutes', 'blipsite-events' ),
						'hourly'     => __( 'Every hour', 'blipsite-events' ),
						'twicedaily' => __( 'Twice a day', 'blipsite-events' ),
						'daily'      => __( 'Once a day', 'blipsite-events' ),
					) as $v => $l ) {
						echo '<option value="' . esc_attr( $v ) . '" ' . selected( $s['sync_interval'], $v, false ) . '>' . esc_html( $l ) . '</option>';
					}
					?>
				</select>
				<p class="description"><?php esc_html_e( 'Uses WP-Cron, which runs when someone visits the site.', 'blipsite-events' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Images', 'blipsite-events' ); ?></th>
				<td><label><input type="checkbox" name="copy_images" value="1" <?php checked( $s['copy_images'] ); ?>> <?php esc_html_e( 'Copy event images into the Media Library (Planning Center image links expire)', 'blipsite-events' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="blipev-horizon"><?php esc_html_e( 'Look ahead', 'blipsite-events' ); ?></label></th>
				<td><input type="number" min="7" max="730" id="blipev-horizon" name="horizon_days" value="<?php echo esc_attr( $s['horizon_days'] ); ?>" class="small-text"> <?php esc_html_e( 'days', 'blipsite-events' ); ?></td>
			</tr>
		</table>
		<?php do_action( 'blipev_sync_tab_pro', $s ); ?>
		<?php
		self::form_close();
	}

	/**
	 * Display tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_display( array $s ) {
		self::intro( __( 'Settings', 'blipsite-events' ), __( 'Choices for your whole site: how lists look, where your events page is, and the details shown with events.', 'blipsite-events' ) );
		self::form_open( 'display' );
		$tags     = BLIPEV_Post_Types::all_tags();
		$contacts = array_values( (array) $s['contacts'] );
		$rows     = max( 3, count( $contacts ) + 1 );
		for ( $i = count( $contacts ); $i < $rows; $i++ ) {
			$contacts[] = array(
				'tag'   => '',
				'name'  => '',
				'email' => '',
			);
		}
		?>
		<h2><?php esc_html_e( 'Event lists and pages', 'blipsite-events' ); ?></h2>
		<p class="description"><?php esc_html_e( 'These choices apply to your whole site. Saving them never changes what is written on a page.', 'blipsite-events' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="blipev-layout"><?php esc_html_e( 'Usual layout for lists', 'blipsite-events' ); ?></label></th>
				<td><select id="blipev-layout" name="default_layout">
					<?php foreach ( BLIPEV_Renderer::layouts() as $v => $l ) : ?>
						<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $s['default_layout'], $v ); ?>><?php echo esc_html( $l ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'How event lists look everywhere on your site, unless a block or shortcode chooses its own layout.', 'blipsite-events' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="blipev-page"><?php esc_html_e( 'Your main events page', 'blipsite-events' ); ?></label></th>
				<td>
					<?php
					wp_dropdown_pages(
						array(
							'name'              => 'events_page_id',
							'id'                => 'blipev-page',
							'selected'          => (int) $s['events_page_id'],
							'show_option_none'  => esc_html__( 'Choose a page', 'blipsite-events' ),
							'option_none_value' => '0',
						)
					);
					?>
					<p class="description"><?php esc_html_e( 'Choose the page that already shows your full list of events. "See all events" links and links to past events send visitors there. This does not add events to the page: the page needs an Events block or shortcode of its own.', 'blipsite-events' ); ?>
					<?php if ( ! $s['events_page_id'] ) : ?>
						<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=blipev_create_page' ), 'blipev_create_page' ) ); ?>"><?php esc_html_e( 'Create an Events page for me', 'blipsite-events' ); ?></a>
					<?php endif; ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'A page for each event', 'blipsite-events' ); ?></th>
				<td>
					<label><input type="checkbox" name="single_pages" value="1" <?php checked( $s['single_pages'] ); ?>> <?php esc_html_e( 'Give each event its own page on this site', 'blipsite-events' ); ?></label>
					<p class="description"><?php esc_html_e( 'Ticked: clicking an event opens a page on your website with its details. Search engines can find it. Unticked: clicking an event opens Church Center in a new tab.', 'blipsite-events' ); ?></p>
					<p><label for="blipev-slug"><?php esc_html_e( 'Event pages live at:', 'blipsite-events' ); ?></label> <code><?php echo esc_html( home_url( '/' ) ); ?></code><input type="text" id="blipev-slug" name="event_slug" value="<?php echo esc_attr( $s['event_slug'] ); ?>" class="small-text code"><code>/event-name/</code></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Register buttons in lists', 'blipsite-events' ); ?></th>
				<td><label><input type="checkbox" name="register_direct" value="1" <?php checked( $s['register_direct'] ); ?>> <?php esc_html_e( 'Go straight to the Church Center sign-up', 'blipsite-events' ); ?></label>
				<p class="description"><?php esc_html_e( 'Unticked: Register opens the event’s page on your website first. Ticked: it skips that page and opens the sign-up on Church Center.', 'blipsite-events' ); ?></p></td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Next service', 'blipsite-events' ); ?></h2>
		<p class="description"><?php esc_html_e( 'A small box that tells visitors when your next service is. It appears only where you add it, for example on your home page. Skip this part if you do not use it.', 'blipsite-events' ); ?></p>
		<div class="blipev-howto">
			<p><strong><?php esc_html_e( 'How to add it to a page', 'blipsite-events' ); ?></strong></p>
			<p><?php esc_html_e( 'In the block editor, add the Next Service block and choose its look in the block’s settings. In a page builder, paste one of these shortcodes:', 'blipsite-events' ); ?></p>
			<ul>
				<li><code>[blipsite_next_service]</code> <?php esc_html_e( 'A card.', 'blipsite-events' ); ?></li>
				<li><code>[blipsite_next_service style="banner"]</code> <?php esc_html_e( 'A banner in your main color.', 'blipsite-events' ); ?></li>
				<li><code>[blipsite_next_service style="plain"]</code> <?php esc_html_e( 'Plain text, no box.', 'blipsite-events' ); ?></li>
			</ul>
			<p><?php esc_html_e( 'Add heading="Join us Sunday" to change the small label. Add show_countdown="false" or show_address="false" to leave those lines out.', 'blipsite-events' ); ?></p>
		</div>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="blipev-service-tag"><?php esc_html_e( 'Take service times from events tagged', 'blipsite-events' ); ?></label></th>
				<td><select id="blipev-service-tag" name="service_tag">
					<option value=""><?php esc_html_e( 'None (I will type the times below)', 'blipsite-events' ); ?></option>
					<?php foreach ( $tags as $t ) : ?>
						<option value="<?php echo esc_attr( $t['id'] ); ?>" <?php selected( (string) $s['service_tag'], $t['id'] ); ?>><?php echo esc_html( $t['name'] . ( $t['group'] ? ' (' . $t['group'] . ')' : '' ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'If your services are events in Planning Center Calendar, choose the tag they carry. The block then follows your calendar, including one-off changes. The events must be published to Church Center.', 'blipsite-events' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="blipev-service-times"><?php esc_html_e( 'Or type your service times', 'blipsite-events' ); ?></label></th>
				<td><textarea id="blipev-service-times" name="service_times" rows="3" class="regular-text" placeholder="Sunday 9:00 AM&#10;Sunday 11:00 AM"><?php echo esc_textarea( $s['service_times'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One per line, a weekday and a time, such as Sunday 9:00 AM. Used when no tag is chosen above, or no tagged event is coming up.', 'blipsite-events' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="blipev-address"><?php esc_html_e( 'Where you meet', 'blipsite-events' ); ?></label></th>
				<td><input type="text" id="blipev-address" name="service_address" value="<?php echo esc_attr( $s['service_address'] ); ?>" class="regular-text">
				<p class="description"><?php esc_html_e( 'Your street address, shown in the Next Service block. Optional.', 'blipsite-events' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="blipev-watch"><?php esc_html_e( 'Watch online link', 'blipsite-events' ); ?></label></th>
				<td><input type="url" id="blipev-watch" name="watch_url" value="<?php echo esc_attr( $s['watch_url'] ); ?>" class="regular-text code">
				<p class="description"><?php esc_html_e( 'The address of your live stream. The Next Service block shows a Watch online link to it. Optional.', 'blipsite-events' ); ?></p></td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Ministry contacts', 'blipsite-events' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Who should visitors ask about an event? Planning Center events do not carry a public contact, so add one per ministry. For example: Students, a name and an email. Every event tagged Students then shows a "Questions?" box with that name and email on its page. Leave the rows empty to show nothing.', 'blipsite-events' ); ?></p>
		<table class="widefat striped blipev-contacts">
			<thead><tr><th><?php esc_html_e( 'Ministry or tag', 'blipsite-events' ); ?></th><th><?php esc_html_e( 'Contact’s name', 'blipsite-events' ); ?></th><th><?php esc_html_e( 'Contact’s email', 'blipsite-events' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $contacts as $i => $c ) : ?>
				<tr>
					<td><select name="contacts[<?php echo (int) $i; ?>][tag]" aria-label="<?php esc_attr_e( 'Tag', 'blipsite-events' ); ?>">
						<option value=""></option>
						<?php foreach ( $tags as $t ) : ?>
							<option value="<?php echo esc_attr( $t['id'] ); ?>" <?php selected( (string) $c['tag'], $t['id'] ); ?>><?php echo esc_html( $t['name'] ); ?></option>
						<?php endforeach; ?>
					</select></td>
					<td><input type="text" name="contacts[<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr( $c['name'] ); ?>" aria-label="<?php esc_attr_e( 'Name', 'blipsite-events' ); ?>"></td>
					<td><input type="email" name="contacts[<?php echo (int) $i; ?>][email]" value="<?php echo esc_attr( $c['email'] ); ?>" aria-label="<?php esc_attr_e( 'Email', 'blipsite-events' ); ?>"></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		self::form_close();
	}

	/**
	 * Pro tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_pro( array $s ) {
		if ( BLIPEV_Plugin::is_pro() ) {
			do_action( 'blipev_settings_tab_pro', $s );
			return;
		}
		?>
		<section class="blipev-panel blipev-panel--pro">
			<p class="blipev-eyebrow-admin"><?php esc_html_e( 'More from Planning Center', 'blipsite-events' ); ?></p>
			<h2 class="blipev-hero__h">The Pro <em>add-on</em></h2>
			<p><?php esc_html_e( 'A separate plugin that adds sign-ups, groups and full design control.', 'blipsite-events' ); ?></p>
			<ul class="blipev-checks">
				<li><?php esc_html_e( 'Sign-ups from Planning Center Registrations, showing open, closing soon and full', 'blipsite-events' ); ?></li>
				<li><?php esc_html_e( 'Groups from Planning Center Groups, each with its own page', 'blipsite-events' ); ?></li>
				<li><?php esc_html_e( 'Match my site: one button reads your website\'s colors, fonts and buttons and uses them', 'blipsite-events' ); ?></li>
				<li><?php esc_html_e( 'The full Design screen: every color, fonts, buttons, cards, spacing and layout, with a live preview', 'blipsite-events' ); ?></li>
				<li><?php esc_html_e( 'A shortcode builder: tick ministries by name and copy the shortcode', 'blipsite-events' ); ?></li>
				<li><?php esc_html_e( 'Your own CSS, for your web designer', 'blipsite-events' ); ?></li>
				<li><?php esc_html_e( 'Updates on the Plugins screen, like any other plugin', 'blipsite-events' ); ?></li>
			</ul>
			<p><a class="button button-primary" href="https://events.blipsite.com/#plans" target="_blank" rel="noopener"><?php esc_html_e( 'See the Pro add-on', 'blipsite-events' ); ?></a></p>
			<p class="blipev-muted"><?php esc_html_e( 'Pro is a second plugin. After you buy it, install it here and paste your license key.', 'blipsite-events' ); ?></p>
		</section>
		<?php
	}

	// Actions.

	/**
	 * Save a tab.
	 */
	public static function save() {
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'blipev_save_' . $tab ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'blipsite-events' ) );
		}
		$before = BLIPEV_Settings::all();
		$values = array();

		// Each value is read and cleaned on its own; the raw form never travels further.
		$text = function ( $key ) {
			return isset( $_POST[ $key ] ) && ! is_array( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		};
		$lines = function ( $key ) {
			return isset( $_POST[ $key ] ) && ! is_array( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		};
		$ids = function ( $key ) {
			$list = isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST[ $key ] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
			return array_values( array_filter( $list, 'ctype_digit' ) );
		};
		$digits = function ( $key ) use ( $text ) {
			$value = $text( $key );
			return ctype_digit( $value ) ? $value : '';
		};

		switch ( $tab ) {
			case 'connection':
				$values['app_id'] = preg_replace( '/[^A-Za-z0-9_-]/', '', $text( 'app_id' ) );
				$secret           = $text( 'secret' );
				if ( '' !== $secret ) {
					$values['secret'] = BLIPEV_Crypto::encrypt( preg_replace( '/[^A-Za-z0-9_-]/', '', $secret ) );
				}
				if ( '' === $values['app_id'] ) {
					$values['secret'] = '';
				}
				break;
			case 'sources':
				$values['include_tags']   = $ids( 'include_tags' );
				$values['hide_tags']      = $ids( 'hide_tags' );
				$values['campus_group']   = $digits( 'campus_group' );
				$values['show_link_only'] = '' !== $text( 'show_link_only' );
				break;
			case 'sync':
				$interval                = $text( 'sync_interval' );
				$values['sync_interval'] = in_array( $interval, array( 'blipev_15min', 'hourly', 'twicedaily', 'daily' ), true ) ? $interval : 'hourly';
				$values['copy_images']   = '' !== $text( 'copy_images' );
				$values['horizon_days']  = '' !== $text( 'horizon_days' ) ? max( 7, min( 730, absint( $text( 'horizon_days' ) ) ) ) : 365;
				break;
			case 'display':
				$layout                    = $text( 'default_layout' );
				$values['default_layout']  = array_key_exists( $layout, BLIPEV_Renderer::layouts() ) ? $layout : 'list';
				$values['events_page_id']  = absint( $text( 'events_page_id' ) );
				$values['single_pages']    = '' !== $text( 'single_pages' );
				$slug                      = sanitize_title( $text( 'event_slug' ) );
				$values['event_slug']      = '' === $slug ? 'events' : $slug;
				$values['register_direct'] = '' !== $text( 'register_direct' );
				$values['service_tag']     = $digits( 'service_tag' );
				$values['service_times']   = $lines( 'service_times' );
				$values['service_address'] = $text( 'service_address' );
				$values['watch_url']       = isset( $_POST['watch_url'] ) && ! is_array( $_POST['watch_url'] ) ? esc_url_raw( wp_unslash( $_POST['watch_url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
				$contacts                  = array();
				$rows                      = isset( $_POST['contacts'] ) && is_array( $_POST['contacts'] ) ? wp_unslash( $_POST['contacts'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- checked above; each field is cleaned on the next lines.
				foreach ( $rows as $c ) {
					if ( ! is_array( $c ) ) {
						continue;
					}
					$tag   = isset( $c['tag'] ) ? sanitize_text_field( $c['tag'] ) : '';
					$tag   = ctype_digit( $tag ) ? $tag : '';
					$name  = isset( $c['name'] ) ? sanitize_text_field( $c['name'] ) : '';
					$email = isset( $c['email'] ) ? sanitize_email( $c['email'] ) : '';
					if ( $tag && ( $name || $email ) ) {
						$contacts[] = compact( 'tag', 'name', 'email' );
					}
				}
				$values['contacts'] = $contacts;
				break;
			case 'appearance':
				$values                 = BLIPEV_Design::from_post();
				$values['design_saved'] = true;
				break;
			default:
				/**
				 * Values to save from an add-on's own tab. The callback reads and cleans its own fields.
				 *
				 * @param array $values Values to save.
				 */
				$values = (array) apply_filters( 'blipev_sanitize_tab_' . $tab, array() );
		}

		BLIPEV_Settings::update( $values );
		BLIPEV_Query::flush_cache();

		if ( isset( $values['event_slug'] ) && ( $values['event_slug'] !== $before['event_slug'] || $values['single_pages'] !== (bool) $before['single_pages'] ) ) {
			update_option( 'blipev_flush_rewrites', 1 );
		}
		if ( isset( $values['sync_interval'] ) ) {
			BLIPEV_Sync::schedule();
		}
		if ( 'sources' === $tab && ( $values['include_tags'] !== $before['include_tags'] || $values['hide_tags'] !== $before['hide_tags'] ) ) {
			self::flash( 'success', __( 'Saved. Run Sync now on the Sync tab to apply tag changes right away.', 'blipsite-events' ) );
		} elseif ( 'connection' === $tab && BLIPEV_Settings::has_pat() && ! BLIPEV_OAuth::is_connected() ) {
			self::do_test();
		} else {
			self::flash( 'success', __( 'Saved.', 'blipsite-events' ) );
		}
		wp_safe_redirect( self::url( $tab ) );
		exit;
	}

	/**
	 * Run a connection test and flash the result.
	 */
	private static function do_test() {
		$client = BLIPEV_API_Client::from_settings();
		$result = is_wp_error( $client ) ? $client : $client->test();
		if ( is_wp_error( $result ) ) {
			BLIPEV_Settings::set_status( array( 'org_name' => '' ) );
			self::flash( 'error', esc_html( $result->get_error_message() ) );
			return;
		}
		BLIPEV_Settings::set_status( $result );
		$msg = sprintf(
			/* translators: 1: org name, 2: count */
			__( 'Connected to %1$s. %2$s public upcoming events found.', 'blipsite-events' ),
			'<strong>' . esc_html( $result['org_name'] ) . '</strong>',
			esc_html( null === $result['public_events'] ? '?' : (string) $result['public_events'] )
		);
		if ( empty( BLIPEV_Settings::status()['last_success'] ) ) {
			$msg .= ' <a href="' . esc_url( self::url( 'sync' ) ) . '">' . esc_html__( 'Run the first sync', 'blipsite-events' ) . '</a>';
		}
		$site_tz = wp_timezone_string();
		if ( ! empty( $result['time_zone'] ) && $result['time_zone'] !== $site_tz ) {
			/* translators: 1: Planning Center time zone, 2: site time zone */
			$msg .= '<br>' . esc_html( sprintf( __( 'Note: Planning Center uses %1$s but this site uses %2$s. Event times show in the site\'s time zone (Settings, General).', 'blipsite-events' ), $result['time_zone'], $site_tz ) );
		}
		self::flash( 'success', $msg );
	}

	/**
	 * Connect to Planning Center button: send the administrator to the connection service.
	 */
	public static function oauth_start() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'blipev_oauth_start' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'blipsite-events' ) );
		}
		$url = BLIPEV_OAuth::begin( self::url( 'connection' ) );
		if ( is_wp_error( $url ) ) {
			self::flash( 'error', esc_html( $url->get_error_message() ) );
			wp_safe_redirect( self::url( 'connection' ) );
			exit;
		}
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- the connection service is on another host by design.
		exit;
	}

	/**
	 * The administrator comes back from Planning Center with a code or an error.
	 */
	public static function oauth_return() {
		// phpcs:disable WordPress.Security.NonceVerification -- the state value checked in BLIPEV_OAuth::complete() is the nonce.
		if ( ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] || ( ! isset( $_GET['blipev_oauth_code'] ) && ! isset( $_GET['blipev_oauth_error'] ) ) ) {
			return;
		}
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$state = isset( $_GET['blipev_oauth_state'] ) ? sanitize_text_field( wp_unslash( $_GET['blipev_oauth_state'] ) ) : '';
		$code  = isset( $_GET['blipev_oauth_code'] ) ? sanitize_text_field( wp_unslash( $_GET['blipev_oauth_code'] ) ) : '';
		$error = isset( $_GET['blipev_oauth_error'] ) ? sanitize_key( wp_unslash( $_GET['blipev_oauth_error'] ) ) : '';
		// phpcs:enable

		if ( '' !== $error ) {
			// Only a sign-in this site started can be called off, so a link from elsewhere changes nothing.
			if ( BLIPEV_OAuth::state_matches( $state ) ) {
				delete_transient( BLIPEV_OAuth::PENDING . get_current_user_id() );
			}
			self::flash( 'warning', esc_html__( 'Planning Center was not connected. Nothing was changed.', 'blipsite-events' ) );
		} else {
			$result = BLIPEV_OAuth::complete( $code, $state );
			if ( is_wp_error( $result ) ) {
				self::flash( 'error', esc_html( $result->get_error_message() ) );
			} else {
				self::do_test();
			}
		}
		// Drop the code from the address bar and browser history.
		wp_safe_redirect( self::url( 'connection' ) );
		exit;
	}

	/**
	 * Disconnect button.
	 */
	public static function oauth_disconnect() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'blipev_oauth_disconnect' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'blipsite-events' ) );
		}
		BLIPEV_OAuth::disconnect();
		// The organization shown came from the sign-in; a saved token has to be tested again.
		BLIPEV_Settings::set_status( array( 'org_name' => '' ) );
		self::flash( 'success', esc_html__( 'Disconnected from Planning Center. Events already on the site stay until you remove them.', 'blipsite-events' ) );
		wp_safe_redirect( self::url( 'connection' ) );
		exit;
	}

	/**
	 * Test connection button.
	 */
	public static function test_connection() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'blipev_test' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'blipsite-events' ) );
		}
		self::do_test();
		wp_safe_redirect( self::url( 'connection' ) );
		exit;
	}

	/**
	 * Sync now button.
	 */
	public static function sync_now() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'blipev_sync' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'blipsite-events' ) );
		}
		$result = BLIPEV_Sync::run();
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', esc_html( $result->get_error_message() ) );
		} else {
			$c = isset( $result['calendar'] ) ? $result['calendar'] : array();
			self::flash(
				'success',
				esc_html(
					sprintf(
						/* translators: 1: events, 2: dates, 3: images, 4: unpublished */
						__( 'Sync finished: %1$d events, %2$d upcoming dates, %3$d images, %4$d removed from the site.', 'blipsite-events' ),
						isset( $c['events'] ) ? $c['events'] : 0,
						isset( $c['instances'] ) ? $c['instances'] : 0,
						isset( $c['images'] ) ? $c['images'] : 0,
						isset( $c['unpublished'] ) ? $c['unpublished'] : 0
					)
				)
			);
		}
		wp_safe_redirect( self::url( 'sync' ) );
		exit;
	}

	/**
	 * Create an Events page with the block on it.
	 */
	public static function create_page() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'blipev_create_page' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'blipsite-events' ) );
		}
		$slug    = BLIPEV_Settings::get( 'event_slug', 'events' );
		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Events', 'blipsite-events' ),
				'post_name'    => $slug,
				'post_content' => '<!-- wp:blipev/events {"count":30,"showFilters":true,"showIcal":true} /-->',
			),
			true
		);
		if ( is_wp_error( $page_id ) ) {
			self::flash( 'error', esc_html( $page_id->get_error_message() ) );
		} else {
			BLIPEV_Settings::update( array( 'events_page_id' => (int) $page_id ) );
			/* translators: %s: link */
			self::flash( 'success', sprintf( __( 'Events page created. %s', 'blipsite-events' ), '<a href="' . esc_url( get_permalink( $page_id ) ) . '">' . esc_html__( 'View it', 'blipsite-events' ) . '</a>' ) );
		}
		wp_safe_redirect( self::url( 'home' ) );
		exit;
	}
}
