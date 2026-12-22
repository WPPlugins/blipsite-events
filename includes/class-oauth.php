<?php
/**
 * Planning Center sign-in (OAuth) through the connection service.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * A WordPress plugin cannot keep an OAuth client secret, so the sign-in goes
 * through a small connection service (the "broker") that holds it. This class
 * starts the sign-in, finishes it, keeps the tokens (encrypted) and refreshes
 * them. Each sign-in is bound to this site with PKCE: the verifier never
 * leaves this server except in the final server-to-server exchange.
 */
class BLIPEV_OAuth {

	const OPTION  = 'blipev_oauth';
	const LOCK    = 'blipev_oauth_lock';
	const PENDING = 'blipev_oauth_pending_';

	/**
	 * Address of the connection service (the Worker in ../broker). If this is
	 * emptied, only personal access tokens are offered.
	 */
	const DEFAULT_BROKER = 'https://connect.centerpresswp.com';

	/**
	 * Refresh this many seconds before the access token expires.
	 */
	const LEEWAY = 300;

	/**
	 * Connection service address, without a trailing slash.
	 *
	 * @return string
	 */
	public static function broker_url() {
		$url = defined( 'BLIPEV_BROKER_URL' ) ? (string) BLIPEV_BROKER_URL : self::DEFAULT_BROKER;
		/**
		 * Change the connection service address (for self-hosting or testing).
		 *
		 * @param string $url Address.
		 */
		$url = untrailingslashit( trim( (string) apply_filters( 'blipev_broker_url', $url ) ) );
		return preg_match( '#^https?://[^\s/]+#i', $url ) ? $url : '';
	}

	/**
	 * Whether sign-in can be offered.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return '' !== self::broker_url() && function_exists( 'openssl_encrypt' );
	}

	/**
	 * Planning Center scopes to ask for. Pro adds registrations and groups.
	 *
	 * @return string[]
	 */
	public static function scopes() {
		$scopes = (array) apply_filters( 'blipev_oauth_scopes', array( 'calendar' ) );
		$scopes = array_filter( array_map( 'sanitize_key', $scopes ) );
		return $scopes ? array_values( array_unique( $scopes ) ) : array( 'calendar' );
	}

	/**
	 * Stored token record.
	 *
	 * @param bool $fresh Skip the object cache (another request may have refreshed).
	 * @return array
	 */
	private static function data( $fresh = false ) {
		if ( $fresh ) {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		$data = get_option( self::OPTION, array() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Whether a sign-in is stored and readable.
	 *
	 * @return bool
	 */
	public static function has_tokens() {
		$data = self::data();
		return ! empty( $data['refresh'] ) && '' !== BLIPEV_Crypto::decrypt( (string) $data['refresh'] );
	}

	/**
	 * Whether the stored sign-in stopped working and needs to be redone.
	 *
	 * @return bool
	 */
	public static function needs_reconnect() {
		$data = self::data();
		return ! empty( $data['needs_reconnect'] );
	}

	/**
	 * Whether the sign-in is usable.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return self::has_tokens() && ! self::needs_reconnect();
	}

	/**
	 * When the site was connected (Unix time), or 0.
	 *
	 * @return int
	 */
	public static function connected_at() {
		$data = self::data();
		return isset( $data['connected_at'] ) ? (int) $data['connected_at'] : 0;
	}

	// Sign-in.

	/**
	 * Start a sign-in and return the address to send the administrator to.
	 *
	 * @param string $return_url This site's settings screen.
	 * @return string|WP_Error
	 */
	public static function begin( $return_url ) {
		if ( ! self::is_available() ) {
			return new WP_Error( 'blipev_oauth_unavailable', __( 'Planning Center sign-in is not available on this site.', 'blipsite-events' ) );
		}
		$verifier = self::random( 64 );
		$state    = self::random( 40 );
		set_transient(
			self::PENDING . get_current_user_id(),
			array(
				'verifier' => BLIPEV_Crypto::encrypt( $verifier ),
				'state'    => $state,
			),
			15 * MINUTE_IN_SECONDS
		);
		return add_query_arg(
			array(
				'return'    => rawurlencode( $return_url ),
				'state'     => $state,
				'challenge' => self::base64url( hash( 'sha256', $verifier, true ) ),
				'scope'     => rawurlencode( implode( ' ', self::scopes() ) ),
			),
			self::broker_url() . '/connect'
		);
	}

	/**
	 * Does this state belong to the sign-in this administrator started here?
	 *
	 * @param string $state State from the return address.
	 * @return bool
	 */
	public static function state_matches( $state ) {
		$pending = get_transient( self::PENDING . get_current_user_id() );
		return is_array( $pending ) && ! empty( $pending['state'] ) && '' !== (string) $state && hash_equals( (string) $pending['state'], (string) $state );
	}

	/**
	 * Finish a sign-in: check the state and trade the code for tokens.
	 *
	 * @param string $code  Authorization code from the return address.
	 * @param string $state State from the return address.
	 * @return true|WP_Error
	 */
	public static function complete( $code, $state ) {
		if ( ! self::state_matches( $state ) ) {
			// Leave any sign-in in progress alone: this request did not come from it.
			return new WP_Error( 'blipev_oauth_state', __( 'That sign-in could not be matched to a request from this site. Choose Connect to Planning Center to try again.', 'blipsite-events' ) );
		}
		$key     = self::PENDING . get_current_user_id();
		$pending = get_transient( $key );
		delete_transient( $key );
		$verifier = BLIPEV_Crypto::decrypt( (string) $pending['verifier'] );
		if ( '' === $verifier || '' === $code ) {
			return new WP_Error( 'blipev_oauth_state', __( 'The sign-in did not finish. Choose Connect to Planning Center to try again.', 'blipsite-events' ) );
		}

		$result = self::broker_post(
			'/token',
			array(
				'code'          => $code,
				'code_verifier' => $verifier,
			)
		);
		if ( is_wp_error( $result ) ) {
			if ( 'blipev_oauth_rejected' === $result->get_error_code() ) {
				return new WP_Error( 'blipev_oauth_rejected', __( 'Planning Center did not accept the sign-in. It may have timed out. Choose Connect to Planning Center to try again.', 'blipsite-events' ) );
			}
			return $result;
		}
		if ( empty( $result['refresh_token'] ) ) {
			return new WP_Error( 'blipev_oauth_rejected', __( 'Planning Center did not return a complete sign-in. Try again.', 'blipsite-events' ) );
		}
		self::store( $result, array( 'connected_at' => time() ) );
		return true;
	}

	/**
	 * Remove the sign-in from this site and revoke it at Planning Center.
	 */
	public static function disconnect() {
		$data    = self::data( true );
		$refresh = isset( $data['refresh'] ) ? BLIPEV_Crypto::decrypt( (string) $data['refresh'] ) : '';
		if ( '' !== $refresh && '' !== self::broker_url() ) {
			// Best effort. Revoking the refresh token also ends its access token.
			self::broker_post( '/revoke', array( 'token' => $refresh ), 10 );
		}
		delete_option( self::OPTION );
		delete_option( self::LOCK );
	}

	// Tokens.

	/**
	 * A usable access token, refreshing it first when it is about to expire.
	 *
	 * @param string $rejected An access token Planning Center just refused. Forces a refresh unless
	 *                         another request has already replaced it.
	 * @return string|WP_Error
	 */
	public static function access_token( $rejected = '' ) {
		$token = self::current_token( self::data(), $rejected );
		if ( null !== $token ) {
			return $token;
		}
		return self::refresh( $rejected );
	}

	/**
	 * The stored access token if it can be used as is.
	 *
	 * @param array  $data     Token record.
	 * @param string $rejected Token that must not be returned.
	 * @return string|WP_Error|null Null when a refresh is needed.
	 */
	private static function current_token( array $data, $rejected = '' ) {
		if ( empty( $data['refresh'] ) ) {
			return new WP_Error( 'blipev_no_credentials', __( 'Connect your Planning Center account first.', 'blipsite-events' ) );
		}
		if ( ! empty( $data['needs_reconnect'] ) ) {
			return self::reconnect_error();
		}
		$access  = isset( $data['access'] ) ? BLIPEV_Crypto::decrypt( (string) $data['access'] ) : '';
		$expires = isset( $data['expires_at'] ) ? (int) $data['expires_at'] : 0;
		if ( '' !== $access && $access !== $rejected && $expires - self::LEEWAY > time() ) {
			return $access;
		}
		return null;
	}

	/**
	 * Get a new token pair. Only one request refreshes at a time, because
	 * Planning Center replaces the refresh token on every use.
	 *
	 * @param string $rejected Token that was refused, if any.
	 * @return string|WP_Error
	 */
	private static function refresh( $rejected = '' ) {
		$waited = 0;
		while ( ! self::lock() ) {
			if ( $waited >= 10 ) {
				return new WP_Error( 'blipev_oauth_busy', __( 'The Planning Center connection is being renewed. Try again in a minute.', 'blipsite-events' ) );
			}
			sleep( 1 );
			++$waited;
			$token = self::current_token( self::data( true ), $rejected );
			if ( null !== $token ) {
				return $token;
			}
		}

		// Another request may have refreshed while we were getting the lock.
		$data  = self::data( true );
		$token = self::current_token( $data, $rejected );
		if ( null !== $token ) {
			self::unlock();
			return $token;
		}

		$refresh = BLIPEV_Crypto::decrypt( (string) $data['refresh'] );
		if ( '' === $refresh ) {
			// The site's salts changed, so the stored sign-in can no longer be read.
			self::flag_reconnect( $data );
			self::unlock();
			return self::reconnect_error();
		}

		$result = self::broker_post( '/refresh', array( 'refresh_token' => $refresh ) );
		if ( is_wp_error( $result ) ) {
			if ( 'blipev_oauth_rejected' === $result->get_error_code() ) {
				self::flag_reconnect( $data );
				$result = self::reconnect_error();
			}
			self::unlock();
			return $result;
		}

		self::store( $result, $data );
		self::unlock();
		return (string) $result['access_token'];
	}

	/**
	 * Save a token response.
	 *
	 * @param array $tokens   Response from the connection service.
	 * @param array $previous Previous record, for values a refresh does not repeat.
	 */
	private static function store( array $tokens, array $previous = array() ) {
		$refresh = ! empty( $tokens['refresh_token'] ) ? BLIPEV_Crypto::encrypt( (string) $tokens['refresh_token'] ) : ( isset( $previous['refresh'] ) ? $previous['refresh'] : '' );
		$expires = isset( $tokens['expires_in'] ) ? (int) $tokens['expires_in'] : 7200;
		update_option(
			self::OPTION,
			array(
				'access'          => BLIPEV_Crypto::encrypt( (string) $tokens['access_token'] ),
				'refresh'         => $refresh,
				'expires_at'      => time() + max( 60, $expires ),
				'scope'           => ! empty( $tokens['scope'] ) ? sanitize_text_field( (string) $tokens['scope'] ) : ( isset( $previous['scope'] ) ? $previous['scope'] : '' ),
				'connected_at'    => isset( $previous['connected_at'] ) ? (int) $previous['connected_at'] : time(),
				'needs_reconnect' => false,
			),
			false
		);
	}

	/**
	 * Mark the sign-in as needing to be redone.
	 *
	 * @param array $data Token record.
	 */
	private static function flag_reconnect( array $data ) {
		$data['needs_reconnect'] = true;
		$data['access']          = '';
		update_option( self::OPTION, $data, false );
	}

	/**
	 * Error shown when the administrator has to sign in again.
	 *
	 * @return WP_Error
	 */
	private static function reconnect_error() {
		return new WP_Error( 'blipev_auth', __( 'The Planning Center connection has ended. Open the Connection tab and choose Connect to Planning Center again.', 'blipsite-events' ), array( 'status' => 401 ) );
	}

	// Lock.

	/**
	 * Take the refresh lock. Uses an atomic insert so two requests cannot both win.
	 *
	 * @return bool
	 */
	private static function lock() {
		global $wpdb;
		$got = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK, (string) time() ) ); // phpcs:ignore WordPress.DB
		if ( $got ) {
			return true;
		}
		// Clear a lock left behind by a request that died.
		$since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) ); // phpcs:ignore WordPress.DB
		if ( $since && $since < time() - 60 ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, (string) $since ) ); // phpcs:ignore WordPress.DB
		}
		return false;
	}

	/**
	 * Release the refresh lock.
	 */
	private static function unlock() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) ); // phpcs:ignore WordPress.DB
	}

	// Connection service.

	/**
	 * POST JSON to the connection service.
	 *
	 * @param string $path    Path.
	 * @param array  $body    Body.
	 * @param int    $timeout Seconds.
	 * @return array|WP_Error blipev_oauth_rejected means the grant is no longer valid;
	 *                        blipev_oauth_temporary means try again later.
	 */
	private static function broker_post( $path, array $body, $timeout = 20 ) {
		$response = wp_remote_post(
			self::broker_url() . $path,
			array(
				'timeout'     => $timeout,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'user-agent'  => 'WordPress blipsite-events/' . BLIPEV_VERSION,
				'body'        => wp_json_encode( $body ),
			)
		);
		$temporary = new WP_Error( 'blipev_oauth_temporary', __( 'The connection service could not be reached. Nothing was changed; it will be tried again.', 'blipsite-events' ) );
		if ( is_wp_error( $response ) ) {
			return $temporary;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 400 === $code ) {
			return new WP_Error( 'blipev_oauth_rejected', __( 'Planning Center did not accept the request.', 'blipsite-events' ) );
		}
		if ( 200 !== $code || ! is_array( $data ) ) {
			return $temporary;
		}
		if ( '/revoke' !== $path && empty( $data['access_token'] ) ) {
			return $temporary;
		}
		return $data;
	}

	// Helpers.

	/**
	 * Random URL-safe string.
	 *
	 * @param int $length Length.
	 * @return string
	 */
	private static function random( $length ) {
		return substr( self::base64url( random_bytes( $length ) ), 0, $length );
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $bytes Bytes.
	 * @return string
	 */
	private static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}
}
