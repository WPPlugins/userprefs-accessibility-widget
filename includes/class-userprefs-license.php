<?php
/**
 * License verification against the hosted UserPrefs service.
 *
 * The plugin sends the key, the site's domain and the product name to
 * {USERPREFS_SERVICE_URL}/api/validate when a key is verified, and once a
 * day by WP-Cron while a key is set. With no key, it sends nothing. The
 * stored plan is informational: the plugin's output does not depend on it.
 *
 * When the request fails, the result is treated as inconclusive and the
 * previously stored plan is kept; the daily re-check retries.
 *
 * @package UserPrefs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UserPrefs_License {

	const PRODUCT_SLUG = 'userprefs';

	const VALID_PLANS = array( 'free', 'single', 'agency', 'unlimited' );

	/**
	 * Full URL of the validation endpoint.
	 *
	 * @return string
	 */
	public static function endpoint() {
		return rtrim( (string) USERPREFS_SERVICE_URL, '/' ) . '/api/validate';
	}

	/**
	 * Verify a license key against the hosted service.
	 *
	 * Returns a normalized array shape regardless of network state:
	 *   array(
	 *     'valid'   => (bool)   — whether the key is recognized,
	 *     'plan'    => (string) — one of free|single|agency|unlimited,
	 *     'message' => (string) — short status line for the UI,
	 *     'cached'  => (bool)   — true when the result came from cache,
	 *   )
	 *
	 * @param string $key    License key to check.
	 * @param string $domain Domain to bind the check to.
	 * @return array<string,mixed>
	 */
	public static function verify( $key, $domain ) {
		$key    = is_string( $key ) ? trim( $key ) : '';
		$domain = is_string( $domain ) ? trim( $domain ) : '';

		// Empty key → always free tier; don't hit the network.
		if ( '' === $key ) {
			self::persist_plan( 'free' );
			return array(
				'valid'   => false,
				'plan'    => 'free',
				'message' => __( 'No license key entered. This site is on the free plan.', 'userprefs-accessibility-widget' ),
			);
		}

		$response = wp_remote_post(
			self::endpoint(),
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'key'     => $key,
						'domain'  => $domain,
						'product' => self::PRODUCT_SLUG,
					)
				),
			)
		);

		// Network failure: leave the stored plan untouched; the daily
		// re-check retries. Report a soft error to the settings page.
		if ( is_wp_error( $response ) ) {
			return array(
				'valid'   => false,
				'plan'    => self::get_plan(),
				'message' => __( 'The license service could not be reached. The last known plan is kept, and the plugin checks again tomorrow.', 'userprefs-accessibility-widget' ),
				'transient_failure' => true,
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );

		// Rate limited: the reply says nothing about the key. Keep the
		// stored plan, as for a network failure.
		if ( 429 === $status ) {
			return array(
				'valid'   => false,
				'plan'    => self::get_plan(),
				'message' => __( 'The license service is busy. The last known plan is kept; try again in a minute.', 'userprefs-accessibility-widget' ),
				'transient_failure' => true,
			);
		}

		if ( $status >= 500 || ! is_array( $body ) ) {
			return array(
				'valid'   => false,
				'plan'    => self::get_plan(),
				'message' => __( 'The license service sent an unexpected response. The last known plan is kept.', 'userprefs-accessibility-widget' ),
				'transient_failure' => true,
			);
		}

		$valid   = ! empty( $body['valid'] );
		$plan    = isset( $body['plan'] ) ? (string) $body['plan'] : 'free';
		$message = isset( $body['message'] ) ? (string) $body['message'] : '';

		if ( ! in_array( $plan, self::VALID_PLANS, true ) ) {
			$plan = 'free';
		}

		self::persist_plan( $plan );

		if ( '' === $message ) {
			$message = $valid
				? __( 'License verified.', 'userprefs-accessibility-widget' )
				: __( 'License key not recognized. This site is on the free plan.', 'userprefs-accessibility-widget' );
		}

		return array(
			'valid'        => $valid,
			'plan'         => $plan,
			'message'      => $message,
			'max_domains'  => isset( $body['max_domains'] ) ? (int) $body['max_domains'] : null,
			'expires_at'   => isset( $body['expires_at'] )   ? (int) $body['expires_at']   : null,
			'domains_used' => isset( $body['domains_used'] ) ? (int) $body['domains_used'] : null,
		);
	}

	/**
	 * Return the currently-stored plan slug.
	 *
	 * @return string
	 */
	public static function get_plan() {
		$settings = get_option( 'userprefs_settings', array() );
		if ( ! is_array( $settings ) ) {
			return 'free';
		}
		$plan = isset( $settings['plan'] ) ? (string) $settings['plan'] : 'free';
		if ( ! in_array( $plan, self::VALID_PLANS, true ) ) {
			$plan = 'free';
		}

		return $plan;
	}

	/**
	 * Whether the active plan is any paid tier.
	 *
	 * @return bool
	 */
	public static function is_paid() {
		return in_array( self::get_plan(), array( 'single', 'agency', 'unlimited' ), true );
	}

	/**
	 * Persist the resolved plan back to the options table.
	 *
	 * @param string $plan One of free|single|agency|unlimited.
	 * @return void
	 */
	private static function persist_plan( $plan ) {
		$settings = get_option( 'userprefs_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$settings['plan']            = $plan;
		$settings['plan_checked_at'] = time();
		update_option( 'userprefs_settings', $settings, false );
	}

}
