<?php
/**
 * Read-only Planning Center API client.
 *
 * @package BlipsiteEvents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Talks to api.planningcenteronline.com with either a Planning Center sign-in
 * (OAuth, the default) or a personal access token.
 * Only ever sends GET requests: this plugin never writes to Planning Center.
 */
class BLIPEV_API_Client {

	/**
	 * Application id.
	 *
	 * @var string
	 */
	private $app_id;

	/**
	 * Secret.
	 *
	 * @var string
	 */
	private $secret;

	/**
	 * Whether to authenticate with the Planning Center sign-in instead of a personal access token.
	 *
	 * @var bool
	 */
	private $oauth = false;

	/**
	 * Number of requests made, for diagnostics.
	 *
	 * @var int
	 */
	public $request_count = 0;

	/**
	 * Constructor.
	 *
	 * @param string $app_id Application id.
	 * @param string $secret Secret.
	 */
	public function __construct( $app_id, $secret ) {
		$this->app_id = $app_id;
		$this->secret = $secret;
	}

	/**
	 * Client built from saved settings.
	 *
	 * @return self|WP_Error
	 */
	public static function from_settings() {
		list( $id, $secret ) = BLIPEV_Settings::credentials();
		$has_pat             = '' !== $id && '' !== $secret;

		// The sign-in wins. A saved personal access token is the fallback if the sign-in has ended.
		if ( BLIPEV_OAuth::is_connected() || ( BLIPEV_OAuth::has_tokens() && ! $has_pat ) ) {
			$client        = new self( '', '' );
			$client->oauth = true;
			return $client;
		}
		if ( ! $has_pat ) {
			return new WP_Error( 'blipev_no_credentials', __( 'Connect your Planning Center account first.', 'blipsite-events' ) );
		}
		return new self( $id, $secret );
	}

	/**
	 * Authorization header value.
	 *
	 * @param string $rejected For the sign-in: an access token Planning Center just refused.
	 * @return string|WP_Error
	 */
	private function authorization( $rejected = '' ) {
		if ( ! $this->oauth ) {
			return 'Basic ' . base64_encode( $this->app_id . ':' . $this->secret ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
		$token = BLIPEV_OAuth::access_token( $rejected );
		return is_wp_error( $token ) ? $token : 'Bearer ' . $token;
	}

	/**
	 * API base URL. Filterable so tests can point at a mock server.
	 *
	 * @return string
	 */
	public static function base() {
		return untrailingslashit( apply_filters( 'blipev_api_base', 'https://api.planningcenteronline.com' ) );
	}

	/**
	 * GET one page.
	 *
	 * @param string $path Path like /calendar/v2/events or a full URL from links.next.
	 * @param array  $args Query args.
	 * @return array|WP_Error Decoded JSON:API document.
	 */
	public function get( $path, array $args = array() ) {
		$url = 0 === strpos( $path, 'http' ) ? $path : self::base() . $path;
		if ( $args ) {
			$url = add_query_arg( array_map( 'rawurlencode', $args ), $url );
		}

		// Only follow links that stay on the API host.
		$host = wp_parse_url( self::base(), PHP_URL_HOST );
		if ( wp_parse_url( $url, PHP_URL_HOST ) !== $host ) {
			return new WP_Error( 'blipev_bad_host', 'Refusing to call an unexpected host.' );
		}

		$attempts  = 0;
		$refreshed = false;
		$auth      = $this->authorization();
		do {
			if ( is_wp_error( $auth ) ) {
				return $auth;
			}
			++$attempts;
			++$this->request_count;
			$response = wp_remote_get(
				$url,
				array(
					'timeout'    => 20,
					'headers'    => array(
						'Authorization'     => $auth,
						'Accept'            => 'application/json',
						'X-PCO-API-Version' => '2022-07-07',
					),
					'user-agent' => 'WordPress blipsite-events/' . BLIPEV_VERSION,
				)
			);
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( 429 === $code && $attempts < 4 ) {
				$wait = (int) wp_remote_retrieve_header( $response, 'retry-after' );
				sleep( max( 1, min( 20, $wait ? $wait : 5 ) ) );
				continue;
			}
			if ( 401 === $code && $this->oauth && ! $refreshed ) {
				// The access token was refused before its expiry: renew it once and retry.
				$refreshed = true;
				$auth      = $this->authorization( substr( $auth, 7 ) );
				continue;
			}
			break;
		} while ( true );

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $this->oauth && 401 === $code ) {
			return new WP_Error( 'blipev_auth', __( 'Planning Center did not accept the connection. Open the Connection tab and choose Connect to Planning Center again.', 'blipsite-events' ), array( 'status' => $code ) );
		}
		if ( $this->oauth && 403 === $code ) {
			return new WP_Error( 'blipev_auth', __( 'The Planning Center login that connected this site does not have access to Calendar. Reconnect with a login that can view Calendar.', 'blipsite-events' ), array( 'status' => $code ) );
		}
		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'blipev_auth', __( 'Planning Center did not accept the token. Check the application id and secret, and that the login has view access to Calendar.', 'blipsite-events' ), array( 'status' => $code ) );
		}
		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$detail = is_array( $body ) && isset( $body['errors'][0]['detail'] ) ? $body['errors'][0]['detail'] : '';
			/* translators: 1: HTTP status code, 2: error detail */
			return new WP_Error( 'blipev_http', sprintf( __( 'Planning Center returned an error (%1$d). %2$s', 'blipsite-events' ), $code, $detail ), array( 'status' => $code ) );
		}
		return $body;
	}

	/**
	 * GET every page of a collection, following links.next.
	 *
	 * @param string $path      Path.
	 * @param array  $args      Query args.
	 * @param int    $max_pages Safety cap.
	 * @return array|WP_Error array( 'data' => [], 'included' => [], 'meta' => [] )
	 */
	public function get_all( $path, array $args = array(), $max_pages = 50 ) {
		$out  = array(
			'data'     => array(),
			'included' => array(),
			'meta'     => array(),
		);
		$page = 0;
		$next = $path;
		while ( $next && $page < $max_pages ) {
			$doc = $this->get( $next, 0 === $page ? $args : array() );
			if ( is_wp_error( $doc ) ) {
				return $doc;
			}
			$out['data']     = array_merge( $out['data'], isset( $doc['data'] ) ? (array) $doc['data'] : array() );
			$out['included'] = array_merge( $out['included'], isset( $doc['included'] ) ? (array) $doc['included'] : array() );
			$out['meta']     = isset( $doc['meta'] ) ? $doc['meta'] : array();
			$next            = isset( $doc['links']['next'] ) ? $doc['links']['next'] : '';
			++$page;
		}
		return $out;
	}

	/**
	 * Index a JSON:API included array by "type:id".
	 *
	 * @param array $included Included resources.
	 * @return array
	 */
	public static function index_included( array $included ) {
		$map = array();
		foreach ( $included as $res ) {
			if ( isset( $res['type'], $res['id'] ) ) {
				$map[ $res['type'] . ':' . $res['id'] ] = $res;
			}
		}
		return $map;
	}

	/**
	 * Check the connection and return the organization name plus a count of public events.
	 *
	 * @return array|WP_Error
	 */
	public function test() {
		$org = $this->get( '/calendar/v2' );
		if ( is_wp_error( $org ) ) {
			return $org;
		}
		$name   = isset( $org['data']['attributes']['name'] ) ? $org['data']['attributes']['name'] : '';
		$tz     = isset( $org['data']['attributes']['time_zone'] ) ? $org['data']['attributes']['time_zone'] : '';
		$events = $this->get(
			'/calendar/v2/events',
			array(
				'filter'                          => 'future',
				'where[visible_in_church_center]' => 'true',
				'per_page'                        => 1,
			)
		);
		$count  = is_wp_error( $events ) || ! isset( $events['meta']['total_count'] ) ? null : (int) $events['meta']['total_count'];
		return array(
			'org_name'      => $name,
			'time_zone'     => $tz,
			'public_events' => $count,
		);
	}
}
