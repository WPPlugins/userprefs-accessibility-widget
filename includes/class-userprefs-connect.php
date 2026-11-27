<?php
/**
 * "Connect this site": links this WordPress site to the hosted UserPrefs
 * service, but only when an administrator asks for it and agrees to the
 * Terms and the Privacy Policy.
 *
 * Requests this class makes (all from this WordPress server):
 *
 *   POST {service}/api/sites/connect     on the admin's click: this site's
 *        address, the plugin version and the SHA-256 of a one-time secret.
 *        The service then fetches the secret back from this site at
 *        /?rest_route=/userprefs/v1/connect-proof (the route registered here),
 *        so only this site's own server can connect its address.
 *   GET  {service}/api/sites/stats       when Settings → UserPrefs is opened,
 *        at most once every 10 minutes: the site token, as a Bearer header.
 *   POST {service}/api/sites/disconnect  on the admin's click, and once on
 *        uninstall: the site token, as a Bearer header.
 *
 * The token is kept in its own option, never autoloaded, never printed.
 *
 * Connecting is optional (1.8.1). A site can also turn the widget on with
 * the "Turn on the widget" card: an administrator ticks "I agree to the
 * Terms and the Privacy Policy" and saves. That agreement is recorded only in
 * this site's own database (option userprefs_agreement: the agreement and its
 * time) and sends nothing anywhere.
 *
 * @package UserPrefs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UserPrefs_Connect {

	const OPT_TOKEN      = 'userprefs_site_token';
	const OPT_CONNECTION = 'userprefs_connection';
	const OPT_LEGACY     = 'userprefs_legacy';
	const OPT_DB_VERSION = 'userprefs_db_version';
	const OPT_AGREEMENT  = 'userprefs_agreement';

	const T_PROOF = 'userprefs_connect_proof';
	const T_STATS = 'userprefs_stats';

	const REST_NAMESPACE = 'userprefs/v1';
	const REST_ROUTE     = '/connect-proof';

	const NONCE_CONNECT    = 'userprefs_connect';
	const NONCE_DISCONNECT = 'userprefs_disconnect';
	const NONCE_AGREE      = 'userprefs_agree';

	const TERMS_URL   = 'https://wandzilakwebdesign.com/terms/';
	const PRIVACY_URL = 'https://wandzilakwebdesign.com/privacy-policy/';

	// Widget states (see decide_state()).
	const STATE_CONNECTED     = 'connected';
	const STATE_LICENSED      = 'licensed';
	const STATE_LEGACY        = 'legacy';
	const STATE_AGREED        = 'agreed';
	const STATE_NOT_CONNECTED = 'not_connected';

	/**
	 * Hook the proof route and the two admin form handlers.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_post_userprefs_connect', array( $this, 'handle_connect' ) );
		add_action( 'admin_post_userprefs_disconnect', array( $this, 'handle_disconnect' ) );
		add_action( 'admin_post_userprefs_agree', array( $this, 'handle_agree' ) );
	}

	// ── State ────────────────────────────────────────────────────────────

	/**
	 * Record, once, whether this site ran an earlier version of the plugin.
	 *
	 * Runs on the first request served by 1.8.0 code (and at activation).
	 * A site that already had settings then is a "legacy" site and keeps
	 * the widget without connecting, so no existing site loses it.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( false !== get_option( self::OPT_DB_VERSION, false ) ) {
			return;
		}
		if ( is_array( get_option( 'userprefs_settings', null ) ) ) {
			update_option( self::OPT_LEGACY, '1', true );
		}
		update_option( self::OPT_DB_VERSION, USERPREFS_VERSION, true );
	}

	/**
	 * The one decision: which state is this site in?
	 *
	 * @param bool $connected Whether the site holds a connection to the service.
	 * @param bool $paid      Whether a verified paid license is stored.
	 * @param bool $legacy    Whether the site had settings before 1.8.0.
	 * @param bool $agreed    Whether an administrator agreed to the Terms and
	 *                        the Privacy Policy on this site (recorded locally).
	 * @return string One of the STATE_* constants.
	 */
	public static function decide_state( $connected, $paid, $legacy, $agreed = false ) {
		if ( $connected ) {
			return self::STATE_CONNECTED;
		}
		if ( $paid ) {
			return self::STATE_LICENSED;
		}
		if ( $legacy ) {
			return self::STATE_LEGACY;
		}
		if ( $agreed ) {
			return self::STATE_AGREED;
		}
		return self::STATE_NOT_CONNECTED;
	}

	/**
	 * Whether the plugin may place the widget in this state.
	 *
	 * @param string $state One of the STATE_* constants.
	 * @return bool
	 */
	public static function widget_allowed( $state ) {
		return self::STATE_NOT_CONNECTED !== $state;
	}

	/**
	 * This site's current state.
	 *
	 * @return string
	 */
	public static function state() {
		return self::decide_state(
			self::is_connected(),
			UserPrefs_License::is_paid(),
			'1' === get_option( self::OPT_LEGACY, '' ),
			self::is_agreed()
		);
	}

	/**
	 * The locally recorded agreement: whether an administrator agreed to the
	 * Terms and the Privacy Policy on this site, and when (Unix time).
	 *
	 * @return array{agreed:bool,at:int}
	 */
	public static function agreement() {
		$a = get_option( self::OPT_AGREEMENT, array() );
		if ( ! is_array( $a ) ) {
			$a = array();
		}
		return array(
			'agreed' => ! empty( $a['agreed'] ),
			'at'     => isset( $a['at'] ) ? (int) $a['at'] : 0,
		);
	}

	/**
	 * Whether an administrator agreed on this site (read from an autoloaded
	 * option, so the front end makes no extra query).
	 *
	 * @return bool
	 */
	public static function is_agreed() {
		$a = self::agreement();
		return $a['agreed'];
	}

	/**
	 * Whether this site's own address is one the service can never reach from
	 * the internet: an IP number, a single-label name such as localhost, or a
	 * name under a reserved or private ending such as .local or .test.
	 *
	 * @return bool
	 */
	public static function is_local_site() {
		$host = strtolower( UserPrefs_Placement::site_host() );
		if ( '' === $host ) {
			return false;
		}
		$host = trim( $host, '[]' );
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return true;
		}
		if ( false === strpos( $host, '.' ) ) {
			return true;
		}
		foreach ( array( '.localhost', '.local', '.test', '.example', '.invalid', '.internal', '.lan', '.home.arpa', '.localdomain' ) as $suffix ) {
			if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether this site holds a connection (read from an autoloaded option,
	 * so the front end never reads the token).
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$c = self::connection();
		return '' !== $c['host'];
	}

	/**
	 * The stored connection data: host, tier and connected_at.
	 *
	 * @return array{host:string,tier:string,connected_at:int}
	 */
	public static function connection() {
		$c = get_option( self::OPT_CONNECTION, array() );
		if ( ! is_array( $c ) ) {
			$c = array();
		}
		return array(
			'host'         => isset( $c['host'] ) ? (string) $c['host'] : '',
			'tier'         => isset( $c['tier'] ) ? (string) $c['tier'] : '',
			'connected_at' => isset( $c['connected_at'] ) ? (int) $c['connected_at'] : 0,
		);
	}

	/**
	 * The stored site token, or ''. Never print it.
	 *
	 * @return string
	 */
	private static function token() {
		$t = get_option( self::OPT_TOKEN, '' );
		return ( is_string( $t ) && preg_match( '/^[a-f0-9]{64}$/', $t ) ) ? $t : '';
	}

	/**
	 * Remove the local connection: token, connection data, cached numbers
	 * and any pending proof.
	 *
	 * @return void
	 */
	public static function forget() {
		delete_option( self::OPT_TOKEN );
		delete_option( self::OPT_CONNECTION );
		delete_transient( self::T_STATS );
		delete_transient( self::T_PROOF );
	}

	/**
	 * Full URL of a service endpoint.
	 *
	 * @param string $path Path starting with '/'.
	 * @return string
	 */
	public static function service_url( $path ) {
		return rtrim( (string) USERPREFS_SERVICE_URL, '/' ) . $path;
	}

	/**
	 * Host name of the service, for the consent text.
	 *
	 * @return string
	 */
	public static function service_host() {
		$h = wp_parse_url( (string) USERPREFS_SERVICE_URL, PHP_URL_HOST );
		return is_string( $h ) ? $h : 'userprefs.wandzilakwebdesign.com';
	}

	// ── Proof route ──────────────────────────────────────────────────────

	/**
	 * Register GET /userprefs/v1/connect-proof (public by design: it answers
	 * only while a connection started by an administrator is waiting, only to a
	 * request carrying that connection's challenge, and only once).
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_proof' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Answer the service's proof request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_proof( $request = null ) {
		$proof = get_transient( self::T_PROOF );
		// The service sends the challenge it was given (?c=<sha256 of the code>).
		// Only a request carrying it gets the code, and only once: someone polling
		// this address while a connection is waiting never learns the code.
		$c = ( $request instanceof WP_REST_Request ) ? (string) $request->get_param( 'c' ) : '';
		if ( ! is_string( $proof ) || '' === $proof || ! preg_match( '/^[a-f0-9]{64}$/', $c )
			|| ! hash_equals( hash( 'sha256', $proof ), $c ) ) {
			return new WP_Error( 'userprefs_no_proof', __( 'No connection is waiting.', 'userprefs-accessibility-widget' ), array( 'status' => 404 ) );
		}
		delete_transient( self::T_PROOF );
		$response = new WP_REST_Response( array( 'proof' => $proof ), 200 );
		$response->header( 'Cache-Control', 'no-store, max-age=0' );
		return $response;
	}

	// ── Requests to the service ──────────────────────────────────────────

	/**
	 * Connect this site. Returns array( 'ok' => bool, 'reason' => string ).
	 *
	 * @return array{ok:bool,reason:string}
	 */
	public static function connect() {
		$secret = bin2hex( random_bytes( 32 ) );
		set_transient( self::T_PROOF, $secret, 10 * MINUTE_IN_SECONDS );
		try {
			$response = wp_remote_post(
				self::service_url( '/api/sites/connect' ),
				array(
					'timeout' => 20,
					'headers' => array(
						'Content-Type' => 'application/json',
						'Accept'       => 'application/json',
					),
					'body'    => wp_json_encode(
						array(
							'site_url'       => home_url( '/' ),
							'plugin_version' => USERPREFS_VERSION,
							'challenge'      => hash( 'sha256', $secret ),
						)
					),
				)
			);
		} finally {
			delete_transient( self::T_PROOF );
		}

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'     => false,
				'reason' => 'network',
			);
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) ) {
			return array(
				'ok'     => false,
				'reason' => 'unexpected',
			);
		}

		$token = isset( $body['token'] ) ? strtolower( (string) $body['token'] ) : '';
		if ( true === ( $body['connected'] ?? null ) && preg_match( '/^[a-f0-9]{64}$/', $token ) ) {
			update_option( self::OPT_TOKEN, $token, false );
			update_option(
				self::OPT_CONNECTION,
				array(
					'host'         => sanitize_text_field( (string) ( $body['host'] ?? '' ) ),
					'tier'         => sanitize_key( (string) ( $body['tier'] ?? '' ) ),
					'connected_at' => isset( $body['connected_at'] ) ? (int) $body['connected_at'] : time(),
				),
				true
			);
			// A host is required to count as connected; fall back to ours.
			if ( ! self::is_connected() ) {
				$c         = self::connection();
				$c['host'] = UserPrefs_Placement::site_host();
				update_option( self::OPT_CONNECTION, $c, true );
			}
			delete_transient( self::T_STATS );
			return array(
				'ok'     => true,
				'reason' => '',
			);
		}

		$reason = isset( $body['reason'] ) ? self::clean_reason( (string) $body['reason'] ) : '';
		return array(
			'ok'     => false,
			'reason' => '' === $reason ? 'unexpected' : $reason,
		);
	}

	/**
	 * Disconnect this site. On success, or when the service no longer knows
	 * the token (401), the local connection is cleared.
	 *
	 * @param int $timeout Request timeout in seconds.
	 * @return array{ok:bool,reason:string}
	 */
	public static function disconnect( $timeout = 10 ) {
		$token = self::token();
		if ( '' === $token ) {
			self::forget();
			return array(
				'ok'     => true,
				'reason' => '',
			);
		}

		$response = wp_remote_post(
			self::service_url( '/api/sites/disconnect' ),
			array(
				'timeout' => $timeout,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'     => false,
				'reason' => 'network',
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 401 === $status || ( 200 === $status && is_array( $body ) && ! empty( $body['disconnected'] ) ) ) {
			self::forget();
			return array(
				'ok'     => true,
				'reason' => '',
			);
		}

		$reason = ( is_array( $body ) && isset( $body['reason'] ) ) ? self::clean_reason( (string) $body['reason'] ) : '';
		return array(
			'ok'     => false,
			'reason' => '' === $reason ? 'unexpected' : $reason,
		);
	}

	/**
	 * This site's load numbers, fetched from the service at most once every
	 * 10 minutes (every answer, good or bad, is cached that long).
	 *
	 * @return array<string,mixed> 'ok' => true with last_7_days, last_30_days,
	 *                             days, label, tier, blocked; or 'ok' => false
	 *                             with a reason.
	 */
	public static function stats() {
		$cached = get_transient( self::T_STATS );
		if ( is_array( $cached ) && isset( $cached['ok'] ) ) {
			return $cached;
		}
		$token = self::token();
		if ( '' === $token ) {
			return array(
				'ok'     => false,
				'reason' => 'no_token',
			);
		}

		$response = wp_remote_get(
			self::service_url( '/api/sites/stats' ),
			array(
				'timeout' => 10,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				),
			)
		);
		$result = self::parse_stats( $response );
		set_transient( self::T_STATS, $result, 10 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * Turn the service's stats answer into a clean array.
	 *
	 * @param array<string,mixed>|WP_Error $response HTTP response.
	 * @return array<string,mixed>
	 */
	private static function parse_stats( $response ) {
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'     => false,
				'reason' => 'network',
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $status ) {
			return array(
				'ok'     => false,
				'reason' => 'unknown_token',
			);
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status || ! is_array( $body ) || ! isset( $body['last_7_days'], $body['last_30_days'] ) || ! isset( $body['days'] ) || ! is_array( $body['days'] ) ) {
			return array(
				'ok'     => false,
				'reason' => 'unavailable',
			);
		}
		$days = array();
		foreach ( array_slice( $body['days'], -30 ) as $d ) {
			if ( ! is_array( $d ) || ! isset( $d['day'] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $d['day'] ) ) {
				continue;
			}
			$days[] = array(
				'day'      => (string) $d['day'],
				'requests' => max( 0, (int) ( $d['requests'] ?? 0 ) ),
			);
		}
		return array(
			'ok'           => true,
			'last_7_days'  => max( 0, (int) $body['last_7_days'] ),
			'last_30_days' => max( 0, (int) $body['last_30_days'] ),
			'days'         => $days,
			'label'        => sanitize_text_field( (string) ( $body['label'] ?? '' ) ),
			'tier'         => isset( $body['tier'] ) && is_string( $body['tier'] ) ? sanitize_key( $body['tier'] ) : '',
			'blocked'      => ! empty( $body['blocked'] ),
		);
	}

	/**
	 * Keep a reason code to lower-case letters, digits and underscores.
	 *
	 * @param string $reason Raw reason.
	 * @return string
	 */
	private static function clean_reason( $reason ) {
		return substr( (string) preg_replace( '/[^a-z0-9_]/', '', strtolower( $reason ) ), 0, 40 );
	}

	/**
	 * One plain sentence for each reason the service (src/sites.js) or this
	 * plugin can give.
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	public static function reason_message( $reason ) {
		$reason = self::clean_reason( $reason );
		if ( preg_match( '/^proof_http_(\d{3})$/', $reason, $m ) ) {
			return sprintf(
				/* translators: %s: HTTP status code, such as 403. */
				__( 'The service reached this site but got an HTTP %s error at the address it checks (/?rest_route=/userprefs/v1/connect-proof). A security plugin, firewall or login screen may be blocking that address.', 'userprefs-accessibility-widget' ),
				$m[1]
			);
		}
		switch ( $reason ) {
			case 'consent':
				return __( 'Tick the box to agree to the Terms and the Privacy Policy, then connect.', 'userprefs-accessibility-widget' );
			case 'network':
				return __( 'This site could not reach the UserPrefs service, so nothing was saved. Check that the site can make outgoing web requests, and try again.', 'userprefs-accessibility-widget' );
			case 'proof_unreachable':
				return __( 'The service could not reach this site at its public address. Connecting works only from the live site, not from a site that is offline or behind a login.', 'userprefs-accessibility-widget' );
			case 'proof_timeout':
				return __( 'The service reached for this site at its public address but got no answer within 8 seconds. Try again; if it keeps happening, the site may be slow or may be blocking the service.', 'userprefs-accessibility-widget' );
			case 'proof_left_site':
				return __( 'When the service checked this site’s address, it was sent on to a different domain. Connecting works only when the Site Address in Settings → General is the address visitors reach.', 'userprefs-accessibility-widget' );
			case 'proof_unreadable':
				return __( 'The service reached this site, but the answer at the address it checks was not the code it expected. Another plugin or a page cache may be changing that answer.', 'userprefs-accessibility-widget' );
			case 'proof_mismatch':
				return __( 'The code the service read from this site did not match. A page cache may have served an old copy of the address it checks; clear the cache and try again.', 'userprefs-accessibility-widget' );
			case 'https_required':
				return __( 'This site’s address starts with http://. Connecting needs an https:// address. Switch the site to https in Settings → General, then try again.', 'userprefs-accessibility-widget' );
			case 'bad_url':
			case 'host_empty':
			case 'host_syntax':
				return __( 'The service could not read this site’s address. Check the Site Address in Settings → General.', 'userprefs-accessibility-widget' );
			case 'host_single_label':
				return __( 'This site’s address is a local name, such as localhost. Only a site with a public domain name can connect.', 'userprefs-accessibility-widget' );
			case 'host_ip':
				return __( 'This site’s address is an IP number. Only a site with a public domain name can connect.', 'userprefs-accessibility-widget' );
			case 'host_private':
				return __( 'This site’s address ends in a private name, such as .local or .test. Only a site with a public domain name can connect.', 'userprefs-accessibility-widget' );
			case 'host_shared_suffix':
				return __( 'This site’s address is a shared ending such as co.uk, not a domain of its own, so it cannot connect.', 'userprefs-accessibility-widget' );
			case 'blocked':
				return __( 'The service has switched this site off, so it cannot connect. Contact Wandzilak Web Design support if you think this is a mistake.', 'userprefs-accessibility-widget' );
			case 'rate_limited':
				return __( 'The service is busy. Wait a minute and try again.', 'userprefs-accessibility-widget' );
			case 'read_only_channel':
				return __( 'This copy of the service is read-only and cannot connect or disconnect sites. Check the USERPREFS_SERVICE_URL setting in wp-config.php.', 'userprefs-accessibility-widget' );
			case 'service_error':
				return __( 'The service had a problem, so nothing was saved. Try again later.', 'userprefs-accessibility-widget' );
			case 'bad_json':
			case 'bad_challenge':
			case 'method':
			case 'not_found':
				return __( 'The service did not accept this plugin’s request, so nothing was saved. Update the plugin and try again.', 'userprefs-accessibility-widget' );
			default:
				return __( 'The service sent an answer this plugin does not understand, so nothing was saved. Try again later.', 'userprefs-accessibility-widget' );
		}
	}

	// ── Admin form handlers ──────────────────────────────────────────────

	/**
	 * admin-post.php?action=userprefs_connect
	 *
	 * @return void
	 */
	public function handle_connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage UserPrefs settings.', 'userprefs-accessibility-widget' ), 403 );
		}
		check_admin_referer( self::NONCE_CONNECT );

		// Nonce verified above; the box is compared to a literal.
		$consent = isset( $_POST['userprefs_consent'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['userprefs_consent'] ) );
		if ( ! $consent ) {
			self::redirect( array( 'userprefs_connect' => 'consent' ) );
			return;
		}

		$result = self::connect();
		self::redirect(
			$result['ok']
				? array( 'userprefs_connect' => 'connected' )
				: array( 'userprefs_connect' => $result['reason'] )
		);
	}

	/**
	 * admin-post.php?action=userprefs_disconnect
	 *
	 * @return void
	 */
	public function handle_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage UserPrefs settings.', 'userprefs-accessibility-widget' ), 403 );
		}
		check_admin_referer( self::NONCE_DISCONNECT );

		$result = self::disconnect();
		if ( $result['ok'] ) {
			// The admin asked for the widget to stop: an earlier version's
			// "keep working without connecting" no longer applies.
			delete_option( self::OPT_LEGACY );
		}
		self::redirect(
			$result['ok']
				? array( 'userprefs_connect' => 'disconnected' )
				: array( 'userprefs_disconnect' => $result['reason'] )
		);
	}

	/**
	 * admin-post.php?action=userprefs_agree
	 *
	 * Records (box ticked) or withdraws (box not ticked) the administrator's
	 * agreement to the Terms and the Privacy Policy, in this site's own
	 * database only. Sends nothing anywhere.
	 *
	 * @return void
	 */
	public function handle_agree() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage UserPrefs settings.', 'userprefs-accessibility-widget' ), 403 );
		}
		check_admin_referer( self::NONCE_AGREE );

		// Nonce verified above; the box is compared to a literal.
		$agree = isset( $_POST['userprefs_agree'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['userprefs_agree'] ) );
		if ( $agree ) {
			if ( ! self::is_agreed() ) {
				update_option(
					self::OPT_AGREEMENT,
					array(
						'agreed' => true,
						'at'     => time(),
					),
					true
				);
			}
			self::redirect( array( 'userprefs_agree' => 'on' ) );
			return;
		}
		$was = self::is_agreed();
		delete_option( self::OPT_AGREEMENT );
		self::redirect( array( 'userprefs_agree' => $was ? 'off' : 'consent' ) );
	}

	/**
	 * Redirect back to Settings → UserPrefs with a status flag.
	 *
	 * @param array<string,string> $args Query arguments.
	 * @return void
	 */
	private static function redirect( array $args ) {
		$url = add_query_arg(
			array_merge( array( 'page' => UserPrefs_Settings::MENU_SLUG ), $args ),
			admin_url( 'options-general.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	// ── Rendering ────────────────────────────────────────────────────────

	/**
	 * Plain name of a tier the service reports.
	 *
	 * @param string $tier Tier slug.
	 * @return string
	 */
	public static function tier_label( $tier ) {
		switch ( $tier ) {
			case 'free':
				return __( 'Free', 'userprefs-accessibility-widget' );
			case 'fleet':
				return __( 'Fleet (a site Wandzilak Web Design looks after)', 'userprefs-accessibility-widget' );
			case 'single':
				return __( 'Single', 'userprefs-accessibility-widget' );
			case 'agency':
				return __( 'Agency', 'userprefs-accessibility-widget' );
			case 'unlimited':
				return __( 'Unlimited', 'userprefs-accessibility-widget' );
			default:
				return __( 'None reported', 'userprefs-accessibility-widget' );
		}
	}

	/**
	 * Render the status line after a connect or disconnect, if any.
	 *
	 * @return void
	 */
	public static function render_status() {
		// Display-only flags set by the redirect in the handlers above, which
		// verified the nonce; they change nothing and only pick a message.
		$connect    = isset( $_GET['userprefs_connect'] ) ? sanitize_key( wp_unslash( $_GET['userprefs_connect'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$disconnect = isset( $_GET['userprefs_disconnect'] ) ? sanitize_key( wp_unslash( $_GET['userprefs_disconnect'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$agree      = isset( $_GET['userprefs_agree'] ) ? sanitize_key( wp_unslash( $_GET['userprefs_agree'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $connect && '' === $disconnect && '' === $agree ) {
			return;
		}
		if ( '' !== $agree ) {
			self::render_agree_status( $agree );
			return;
		}
		if ( 'connected' === $connect ) {
			$class = 'userprefs-toast--success';
			$text  = __( 'This site is connected to the UserPrefs service.', 'userprefs-accessibility-widget' );
		} elseif ( 'disconnected' === $connect ) {
			$class = 'userprefs-toast--success';
			$text  = __( 'This site is disconnected from the UserPrefs service.', 'userprefs-accessibility-widget' );
		} elseif ( '' !== $connect && self::is_local_site() && self::is_address_reason( $connect ) ) {
			$class = 'userprefs-toast--error';
			$text  = __( 'This site is not connected.', 'userprefs-accessibility-widget' ) . ' ' . self::local_site_message();
		} elseif ( '' !== $connect ) {
			$class = 'userprefs-toast--error';
			$text  = __( 'This site is not connected.', 'userprefs-accessibility-widget' ) . ' ' . self::reason_message( $connect );
		} else {
			$class = 'userprefs-toast--error';
			$text  = ( 'network' === $disconnect )
				? __( 'This site could not reach the UserPrefs service, so it is still connected. Try again.', 'userprefs-accessibility-widget' )
				: __( 'The service did not confirm the disconnection, so this site is still connected. Try again.', 'userprefs-accessibility-widget' ) . ' ' . self::reason_message( $disconnect );
		}
		printf(
			'<div class="userprefs-toast %1$s" role="status" id="userprefs-connect-status">%2$s</div>',
			esc_attr( $class ),
			esc_html( $text )
		);
	}

	/**
	 * Whether a connect failure is about this site's address or about the
	 * service reaching it (as opposed to, say, the service being busy).
	 *
	 * @param string $reason Reason code.
	 * @return bool
	 */
	public static function is_address_reason( $reason ) {
		$reason = self::clean_reason( $reason );
		return 0 === strpos( $reason, 'proof_' ) || 0 === strpos( $reason, 'host_' )
			|| in_array( $reason, array( 'https_required', 'bad_url' ), true );
	}

	/**
	 * The plain message for a failed connect from a local or private site.
	 *
	 * @return string
	 */
	public static function local_site_message() {
		$text = sprintf(
			/* translators: %s: this site's host name, such as localhost or 127.0.0.1. */
			__( 'Connecting needs this site’s public https:// address, because the service has to reach the site from the internet. This site’s address (%s) is a local or private one, so it cannot connect.', 'userprefs-accessibility-widget' ),
			UserPrefs_Placement::site_host()
		);
		$next = self::widget_allowed( self::state() )
			? __( 'The widget does not need connecting, and it is already on for this site.', 'userprefs-accessibility-widget' )
			: __( 'The widget does not need connecting: tick “I agree to the Terms and the Privacy Policy” under “Turn on the widget”, then click Save.', 'userprefs-accessibility-widget' );
		return $text . ' ' . $next;
	}

	/**
	 * The status line after the agreement form is saved.
	 *
	 * @param string $agree Flag set by handle_agree(): on, off or consent.
	 * @return void
	 */
	private static function render_agree_status( $agree ) {
		$placing  = UserPrefs_Placement::is_on( get_option( 'userprefs_settings', array() ) );
		$class    = 'userprefs-toast--success';
		if ( 'on' === $agree ) {
			$text = $placing
				? __( 'Saved. The widget now appears on this site’s pages.', 'userprefs-accessibility-widget' )
				: __( 'Saved. Your agreement is recorded. Automatic placement is off, so the plugin adds no tag: place it by hand, or turn automatic placement on below.', 'userprefs-accessibility-widget' );
		} elseif ( 'off' === $agree ) {
			$text = self::widget_allowed( self::state() )
				? __( 'Saved. Your agreement on this site is withdrawn. The widget still loads, because this site is connected, used an earlier version, or has a paid license.', 'userprefs-accessibility-widget' )
				: __( 'Saved. Your agreement is withdrawn, and the plugin no longer adds the widget to this site’s pages.', 'userprefs-accessibility-widget' );
		} else {
			$class = 'userprefs-toast--error';
			$text  = __( 'Nothing was saved. Tick the box to agree to the Terms and the Privacy Policy, then click Save.', 'userprefs-accessibility-widget' );
		}
		printf(
			'<div class="userprefs-toast %1$s" role="status" id="userprefs-agree-status">%2$s</div>',
			esc_attr( $class ),
			esc_html( $text )
		);
	}

	/**
	 * Render the "Turn on the widget" card (when this site needs it or has
	 * used it), then the Connect card or the Connected card.
	 *
	 * @return void
	 */
	public static function render_card() {
		$state = self::state();
		if ( self::STATE_NOT_CONNECTED === $state || self::is_agreed() ) {
			self::render_agree_card();
		}
		if ( self::STATE_CONNECTED === $state ) {
			self::render_connected_card();
		} else {
			self::render_connect_card( $state );
		}
	}

	/**
	 * The "Turn on the widget" card: the local agreement, recorded on this
	 * site only.
	 *
	 * @return void
	 */
	private static function render_agree_card() {
		$a          = self::agreement();
		$link_attrs = array(
			'a' => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		);
		?>
		<section class="userprefs-card userprefs-card--agree" id="userprefs-agree">
			<header class="userprefs-card__head">
				<h2><?php esc_html_e( 'Turn on the widget', 'userprefs-accessibility-widget' ); ?></h2>
				<p class="userprefs-card__desc">
					<?php
					if ( $a['agreed'] ) {
						$date = $a['at'] > 0 ? wp_date( (string) get_option( 'date_format', 'F j, Y' ), $a['at'] ) : '';
						if ( '' !== $date ) {
							printf(
								/* translators: %s: date of the agreement. */
								esc_html__( 'The widget is on. An administrator agreed to the Terms and the Privacy Policy on %s. To turn the widget off, untick the box and click Save.', 'userprefs-accessibility-widget' ),
								esc_html( $date )
							);
						} else {
							esc_html_e( 'The widget is on. To turn it off, untick the box and click Save.', 'userprefs-accessibility-widget' );
						}
					} else {
						esc_html_e( 'The widget does not appear on this site’s pages until you agree to the Terms and the Privacy Policy and click Save.', 'userprefs-accessibility-widget' );
					}
					?>
				</p>
			</header>

			<ul class="userprefs-connect-list">
				<li><?php esc_html_e( 'Saving records your agreement, with the date, in this site’s own database. Nothing is sent to the service when you save.', 'userprefs-accessibility-widget' ); ?></li>
				<li>
					<?php
					printf(
						/* translators: %s: service host name. */
						esc_html__( 'While the widget is on, each visitor’s browser loads it from %s. Their IP address, browser and the page address reach it, as with any web request.', 'userprefs-accessibility-widget' ),
						esc_html( self::service_host() )
					);
					?>
				</li>
				<li><?php esc_html_e( 'The service keeps a daily count of widget requests per website. No cookies, no visitor profiles.', 'userprefs-accessibility-widget' ); ?></li>
			</ul>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="userprefs-agree-form">
				<?php wp_nonce_field( self::NONCE_AGREE ); ?>
				<input type="hidden" name="action" value="userprefs_agree" />
				<label class="userprefs-consent">
					<input type="checkbox" name="userprefs_agree" value="1" id="userprefs-agree-box"<?php checked( $a['agreed'] ); ?> />
					<span>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: 1: Terms URL, 2: Privacy Policy URL. */
								__( 'I agree to the <a href="%1$s" target="_blank" rel="noopener noreferrer">Terms</a> and the <a href="%2$s" target="_blank" rel="noopener noreferrer">Privacy Policy</a>', 'userprefs-accessibility-widget' ),
								esc_url( self::TERMS_URL ),
								esc_url( self::PRIVACY_URL )
							),
							$link_attrs
						);
						?>
					</span>
				</label>
				<div class="userprefs-card__foot">
					<button type="submit" class="userprefs-btn userprefs-btn--primary" id="userprefs-agree-button">
						<?php esc_html_e( 'Save', 'userprefs-accessibility-widget' ); ?>
					</button>
				</div>
			</form>
		</section>
		<?php
	}

	/**
	 * The Connect card: what connecting sends and does, consent, button.
	 *
	 * @param string $state Current state.
	 * @return void
	 */
	private static function render_connect_card( $state ) {
		$link_attrs = array(
			'a' => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		);
		?>
		<section class="userprefs-card userprefs-card--connect" id="userprefs-connect">
			<header class="userprefs-card__head">
				<h2><?php esc_html_e( 'Connect this site to the UserPrefs service', 'userprefs-accessibility-widget' ); ?></h2>
				<p class="userprefs-card__desc">
					<?php
					if ( self::STATE_NOT_CONNECTED === $state ) {
						esc_html_e( 'Optional. The widget does not need connecting: the box above turns it on. Connecting also turns it on, and adds this site’s own load numbers to this page.', 'userprefs-accessibility-widget' );
					} else {
						esc_html_e( 'The widget already works on this site. Connecting adds this site’s own load numbers to this page.', 'userprefs-accessibility-widget' );
					}
					?>
				</p>
			</header>

			<ul class="userprefs-connect-list">
				<li>
					<?php
					printf(
						/* translators: 1: this site's address, 2: plugin version, 3: service host name. */
						esc_html__( 'This site’s address (%1$s) and the plugin version (%2$s) go to %3$s.', 'userprefs-accessibility-widget' ),
						esc_html( home_url( '/' ) ),
						esc_html( USERPREFS_VERSION ),
						esc_html( self::service_host() )
					);
					?>
				</li>
				<li><?php esc_html_e( 'The service then calls this site once, at its own address, to check a one-time code, so only this site can connect itself.', 'userprefs-accessibility-widget' ); ?></li>
				<li><?php esc_html_e( 'From then on each visitor’s browser loads the widget from the service. Their IP address, browser and the page address reach it, as with any web request.', 'userprefs-accessibility-widget' ); ?></li>
				<li><?php esc_html_e( 'The service keeps a daily count of widget requests for this site.', 'userprefs-accessibility-widget' ); ?></li>
				<li><?php esc_html_e( 'No cookies, no visitor profiles. No email address is collected.', 'userprefs-accessibility-widget' ); ?></li>
			</ul>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="userprefs-connect-form">
				<?php wp_nonce_field( self::NONCE_CONNECT ); ?>
				<input type="hidden" name="action" value="userprefs_connect" />
				<label class="userprefs-consent">
					<input type="checkbox" name="userprefs_consent" value="1" required />
					<span>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: 1: Terms URL, 2: Privacy Policy URL. */
								__( 'I agree to the <a href="%1$s" target="_blank" rel="noopener noreferrer">Terms</a> and the <a href="%2$s" target="_blank" rel="noopener noreferrer">Privacy Policy</a>', 'userprefs-accessibility-widget' ),
								esc_url( self::TERMS_URL ),
								esc_url( self::PRIVACY_URL )
							),
							$link_attrs
						);
						?>
					</span>
				</label>
				<div class="userprefs-card__foot">
					<button type="submit" class="userprefs-btn userprefs-btn--primary" id="userprefs-connect-button">
						<?php esc_html_e( 'Connect this site', 'userprefs-accessibility-widget' ); ?>
					</button>
					<span class="userprefs-field__hint" id="userprefs-connect-note"><?php esc_html_e( 'Connecting needs this site’s public https:// address, because the service has to reach the site from the internet. A local or private site, such as localhost or a .local or .test name, cannot connect.', 'userprefs-accessibility-widget' ); ?></span>
				</div>
			</form>
		</section>
		<?php
	}

	/**
	 * The Connected card: date, plan, load numbers, disconnect.
	 *
	 * @return void
	 */
	private static function render_connected_card() {
		$c       = self::connection();
		$stats   = self::stats();
		$tier    = ( ! empty( $stats['ok'] ) && '' !== $stats['tier'] ) ? $stats['tier'] : $c['tier'];
		$date    = $c['connected_at'] > 0 ? wp_date( (string) get_option( 'date_format', 'F j, Y' ), $c['connected_at'] ) : '';
		$agreed  = self::is_agreed();
		$confirm = $agreed
			? __( 'Disconnect this site? The load numbers stop. The widget stays on, because an administrator agreed to the Terms and the Privacy Policy on this site.', 'userprefs-accessibility-widget' )
			: __( 'Disconnect this site? The load numbers stop, and the plugin stops adding the widget to this site’s pages unless a paid license covers the site.', 'userprefs-accessibility-widget' );
		$hint    = $agreed
			? __( 'The load numbers stop. The widget stays on; to turn it off, untick the box under “Turn on the widget” and click Save.', 'userprefs-accessibility-widget' )
			: __( 'The load numbers stop, and the plugin stops adding the widget to this site’s pages unless a paid license covers the site.', 'userprefs-accessibility-widget' );
		?>
		<section class="userprefs-card userprefs-card--connected" id="userprefs-connected">
			<header class="userprefs-card__head">
				<h2><?php esc_html_e( 'Connected', 'userprefs-accessibility-widget' ); ?></h2>
				<p class="userprefs-card__desc">
					<?php
					if ( '' !== $date ) {
						printf(
							/* translators: %s: date the site was connected. */
							esc_html__( 'This site has been connected to the UserPrefs service since %s.', 'userprefs-accessibility-widget' ),
							esc_html( $date )
						);
					} else {
						esc_html_e( 'This site is connected to the UserPrefs service.', 'userprefs-accessibility-widget' );
					}
					?>
				</p>
			</header>

			<p class="userprefs-connected-plan">
				<?php
				printf(
					/* translators: %s: plan name reported by the service. */
					esc_html__( 'Plan reported by the service: %s', 'userprefs-accessibility-widget' ),
					'<strong>' . esc_html( self::tier_label( $tier ) ) . '</strong>'
				);
				?>
			</p>

			<?php if ( ! empty( $stats['ok'] ) ) : ?>
				<?php if ( ! empty( $stats['blocked'] ) ) : ?>
					<p class="userprefs-notice"><?php esc_html_e( 'The service reports that the widget is switched off for this site.', 'userprefs-accessibility-widget' ); ?></p>
				<?php endif; ?>
				<div class="userprefs-stats">
					<p class="userprefs-stat">
						<span class="userprefs-stat__value" id="userprefs-stat-7"><?php echo esc_html( number_format_i18n( $stats['last_7_days'] ) ); ?></span>
						<span class="userprefs-stat__label"><?php esc_html_e( 'Last 7 days', 'userprefs-accessibility-widget' ); ?></span>
					</p>
					<p class="userprefs-stat">
						<span class="userprefs-stat__value" id="userprefs-stat-30"><?php echo esc_html( number_format_i18n( $stats['last_30_days'] ) ); ?></span>
						<span class="userprefs-stat__label"><?php esc_html_e( 'Last 30 days', 'userprefs-accessibility-widget' ); ?></span>
					</p>
				</div>
				<?php
				$max = 0;
				foreach ( $stats['days'] as $d ) {
					$max = max( $max, $d['requests'] );
				}
				?>
				<ol class="userprefs-bars" aria-label="<?php esc_attr_e( 'Widget requests per day, last 30 days', 'userprefs-accessibility-widget' ); ?>">
					<?php foreach ( $stats['days'] as $d ) : ?>
						<?php $pct = $max > 0 ? (int) round( 100 * $d['requests'] / $max ) : 0; ?>
						<li class="userprefs-bars__day" title="<?php echo esc_attr( $d['day'] . ': ' . number_format_i18n( $d['requests'] ) ); ?>">
							<span class="userprefs-bars__bar" style="height:<?php echo esc_attr( (string) max( $pct, $d['requests'] > 0 ? 2 : 0 ) ); ?>%"></span>
							<span class="screen-reader-text"><?php echo esc_html( $d['day'] . ': ' . number_format_i18n( $d['requests'] ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ol>
				<p class="userprefs-stats__label" id="userprefs-stats-label"><?php echo esc_html( $stats['label'] ); ?></p>
			<?php elseif ( 'unknown_token' === ( $stats['reason'] ?? '' ) ) : ?>
				<p class="userprefs-notice" id="userprefs-stats-missing"><?php esc_html_e( 'Load numbers are not available right now. The service no longer recognizes this site’s connection; disconnect below, then connect again.', 'userprefs-accessibility-widget' ); ?></p>
			<?php else : ?>
				<p class="userprefs-notice" id="userprefs-stats-missing"><?php esc_html_e( 'Load numbers are not available right now.', 'userprefs-accessibility-widget' ); ?></p>
			<?php endif; ?>

			<p class="userprefs-card__desc userprefs-connected-note"><?php esc_html_e( 'The widget’s code comes from the service; this plugin installs nothing.', 'userprefs-accessibility-widget' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="userprefs-card__foot userprefs-disconnect-form" data-userprefs-confirm="<?php echo esc_attr( $confirm ); ?>">
				<?php wp_nonce_field( self::NONCE_DISCONNECT ); ?>
				<input type="hidden" name="action" value="userprefs_disconnect" />
				<button type="submit" class="userprefs-btn userprefs-btn--secondary" id="userprefs-disconnect-button">
					<?php esc_html_e( 'Disconnect this site', 'userprefs-accessibility-widget' ); ?>
				</button>
				<span class="userprefs-field__hint"><?php echo esc_html( $hint ); ?></span>
			</form>
		</section>
		<?php
	}
}
