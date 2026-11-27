<?php
/**
 * Fires when the user deletes the plugin from the WordPress admin.
 * Disconnects the site from the service (if it was connected) and cleans up
 * every option and transient the plugin wrote, including the locally
 * recorded agreement to the Terms and the Privacy Policy.
 *
 * @package UserPrefs
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// If this site is connected, tell the service once (best effort: 3 second
// timeout, result ignored). The plugin's main file is not loaded during
// uninstall, so the service address is worked out here.
$userprefs_token = get_option( 'userprefs_site_token', '' );
if ( is_string( $userprefs_token ) && preg_match( '/^[a-f0-9]{64}$/', $userprefs_token ) ) {
	$userprefs_service = defined( 'USERPREFS_SERVICE_URL' ) ? (string) USERPREFS_SERVICE_URL : 'https://userprefs.wandzilakwebdesign.com';
	wp_remote_post(
		rtrim( $userprefs_service, '/' ) . '/api/sites/disconnect',
		array(
			'timeout' => 3,
			'headers' => array(
				'Authorization' => 'Bearer ' . $userprefs_token,
				'Accept'        => 'application/json',
			),
		)
	);
}

// Drop the namespaced options (both single-site and network-wide).
foreach ( array( 'userprefs_settings', 'userprefs_welcome', 'userprefs_site_token', 'userprefs_connection', 'userprefs_legacy', 'userprefs_db_version', 'userprefs_agreement' ) as $userprefs_option ) {
	delete_option( $userprefs_option );
	delete_site_option( $userprefs_option );
}

// Drop the cached load numbers and any pending connection proof.
delete_transient( 'userprefs_stats' );
delete_transient( 'userprefs_connect_proof' );

// Explicitly clear the daily license re-verify cron. Deactivate already does this, but uninstall belt-and-suspenders avoids an orphaned hook if the user deletes without deactivating first.
wp_clear_scheduled_hook( 'userprefs_daily_recheck' );
