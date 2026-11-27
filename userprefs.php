<?php
/**
 * Plugin Name:       UserPrefs Accessibility Widget
 * Plugin URI:        https://wandzilakwebdesign.com/apps/userprefs/
 * Description:       Adds the hosted UserPrefs accessibility preferences widget to your site, so visitors can adjust text size, contrast, spacing and motion. The widget is served by Wandzilak Web Design.
 * Version:           1.8.2
 * Requires at least: 6.7
 * Requires PHP:      8.0
 * Author:            Wandzilak Web Design
 * Author URI:        https://wandzilakwebdesign.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       userprefs-accessibility-widget
 *
 * @package UserPrefs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'USERPREFS_VERSION',     '1.8.2' );
define( 'USERPREFS_PLUGIN_FILE', __FILE__ );
define( 'USERPREFS_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'USERPREFS_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );

// Origin of the hosted UserPrefs service (widget files, license checks and
// the "Connect this site" endpoints).
// A site can point the plugin at another origin, for example a test copy of
// the service, by defining USERPREFS_SERVICE_URL in wp-config.php.
if ( ! defined( 'USERPREFS_SERVICE_URL' ) ) {
	define( 'USERPREFS_SERVICE_URL', 'https://userprefs.wandzilakwebdesign.com' );
}

// The loader (NOT widget.js) is the entry point: it exposes window.UserPrefs
// immediately so custom triggers like <button onclick="UserPrefs.open()">
// work before the widget finishes downloading. The loader reads the data-*
// attributes off its own <script> tag and passes them to the widget.
define( 'USERPREFS_LOADER_URL', rtrim( (string) USERPREFS_SERVICE_URL, '/' ) . '/loader.js' );

// Product page and its pricing section.
define( 'USERPREFS_HOME_URL',    'https://wandzilakwebdesign.com/apps/userprefs/' );
define( 'USERPREFS_PRICING_URL', 'https://wandzilakwebdesign.com/apps/userprefs/#pricing' );

require_once USERPREFS_PLUGIN_DIR . 'includes/class-userprefs-license.php';
require_once USERPREFS_PLUGIN_DIR . 'includes/class-userprefs-placement.php';
require_once USERPREFS_PLUGIN_DIR . 'includes/class-userprefs-connect.php';
require_once USERPREFS_PLUGIN_DIR . 'includes/class-userprefs-settings.php';

/**
 * Bootstrap the plugin.
 *
 * Translations for plugins hosted on WordPress.org are loaded by WordPress
 * itself (since 4.6), so there is no load_plugin_textdomain() call here.
 *
 * @return void
 */
function userprefs_bootstrap() {
	UserPrefs_Connect::maybe_upgrade();
	new UserPrefs_Connect();
	new UserPrefs_Settings();
	new UserPrefs_Placement();
}
add_action( 'plugins_loaded', 'userprefs_bootstrap' );

/**
 * Daily license re-check.
 *
 * Runs only when a license key has been entered. It asks the service which
 * plan the key carries for this site and stores the answer, which the
 * settings page shows. The plan does not change what the plugin outputs: the
 * hosted service decides, per site, whether the panel shows the site's own
 * branding (paid plans) or the studio's name (free plan).
 *
 * @return void
 */
function userprefs_daily_recheck() {
	$settings = get_option( 'userprefs_settings', array() );
	if ( ! is_array( $settings ) ) {
		return;
	}
	$key = isset( $settings['license_key'] ) ? (string) $settings['license_key'] : '';
	if ( '' === $key ) {
		return; // No key, nothing to check.
	}
	$domain = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	UserPrefs_License::verify( $key, $domain ); // Persists the resolved plan.
}
add_action( 'userprefs_daily_recheck', 'userprefs_daily_recheck' );

/**
 * On first activation, seed the default settings.
 *
 * The white-label text fields start empty: when they are empty the hosted
 * widget uses its own wording, and the plugin itself adds no credit line.
 *
 * Before seeding, record whether this site already had settings from an
 * earlier version (see UserPrefs_Connect::maybe_upgrade()). A new activation
 * loads nothing on the public site until an administrator agrees to the Terms
 * and the Privacy Policy in Settings → UserPrefs (recorded on this site only),
 * or connects the site.
 *
 * @return void
 */
function userprefs_activate() {
	UserPrefs_Connect::maybe_upgrade();

	// Schedule the daily license re-check. Idempotent, and done on every
	// activation so a deactivate/activate cycle restores it.
	if ( ! wp_next_scheduled( 'userprefs_daily_recheck' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'userprefs_daily_recheck' );
	}

	$existing = get_option( 'userprefs_settings', null );
	if ( is_array( $existing ) ) {
		return;
	}

	$defaults = array(
		'license_key'     => '',
		'plan'            => 'free',
		'plan_checked_at' => 0,
		// Automatic placement is ON by default on every plan: activate the
		// plugin and the widget appears on every front-end page. The
		// settings page can switch it off (for example to place the tag by
		// hand).
		UserPrefs_Placement::SETTING => true,
	) + UserPrefs_Placement::defaults();
	update_option( 'userprefs_settings', $defaults, false );

	// Flag the one-time welcome notice. Cleared on dismiss or on the first
	// visit to the settings page.
	update_option( 'userprefs_welcome', '1', false );
}
register_activation_hook( __FILE__, 'userprefs_activate' );

/**
 * Tear down the cron schedule when the plugin is deactivated.
 *
 * @return void
 */
function userprefs_deactivate() {
	wp_clear_scheduled_hook( 'userprefs_daily_recheck' );
}
register_deactivation_hook( __FILE__, 'userprefs_deactivate' );

// ───────────────────────────────────────────────────────────────────────
//  Plugins screen links, welcome notice, Site Health
// ───────────────────────────────────────────────────────────────────────

/**
 * Add a "Settings" link on the Plugins admin page row.
 *
 * @param array<int,string> $links Existing action links.
 * @return array<int,string>
 */
function userprefs_plugin_action_links( $links ) {
	$settings_url = admin_url( 'options-general.php?page=userprefs' );
	$settings     = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'userprefs-accessibility-widget' ) . '</a>';
	array_unshift( $links, $settings );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'userprefs_plugin_action_links' );

/**
 * Add Pricing / Documentation / Support links to the plugin row meta.
 *
 * @param array<int,string> $meta Existing meta links.
 * @param string            $file Plugin basename of the row being filtered.
 * @return array<int,string>
 */
function userprefs_plugin_row_meta( $meta, $file ) {
	if ( plugin_basename( __FILE__ ) !== $file ) {
		return $meta;
	}
	$extra = array(
		'<a href="' . esc_url( USERPREFS_HOME_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'userprefs-accessibility-widget' ) . '</a>',
		'<a href="' . esc_url( USERPREFS_PRICING_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Pricing', 'userprefs-accessibility-widget' ) . '</a>',
		'<a href="https://wordpress.org/support/plugin/userprefs-accessibility-widget/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support', 'userprefs-accessibility-widget' ) . '</a>',
	);
	return array_merge( $meta, $extra );
}
add_filter( 'plugin_row_meta', 'userprefs_plugin_row_meta', 10, 2 );

/**
 * Handle the welcome notice's Dismiss link.
 *
 * Runs on admin_init, before any output, so the redirect can send headers.
 *
 * @return void
 */
function userprefs_handle_welcome_dismiss() {
	if ( ! isset( $_GET['userprefs_dismiss_welcome'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'userprefs_dismiss_welcome' );
	delete_option( 'userprefs_welcome' );
	wp_safe_redirect( remove_query_arg( array( 'userprefs_dismiss_welcome', '_wpnonce' ) ) );
	exit;
}
add_action( 'admin_init', 'userprefs_handle_welcome_dismiss' );

/**
 * Render the one-time welcome notice after activation.
 *
 * Shown only on the Plugins screen and the Dashboard, only to administrators,
 * until the user dismisses it or opens Settings → UserPrefs. It carries no
 * upgrade prompt.
 *
 * @return void
 */
function userprefs_welcome_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! get_option( 'userprefs_welcome', false ) ) {
		return;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen ) {
		return;
	}
	// Self-dismiss once the user has opened the settings page.
	if ( 'settings_page_userprefs' === $screen->id ) {
		delete_option( 'userprefs_welcome' );
		return;
	}
	if ( ! in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) ) {
		return;
	}

	$settings_url = admin_url( 'options-general.php?page=userprefs' );
	$dismiss_url  = wp_nonce_url( add_query_arg( 'userprefs_dismiss_welcome', '1' ), 'userprefs_dismiss_welcome' );
	$shown        = UserPrefs_Connect::widget_allowed( UserPrefs_Connect::state() );
	?>
	<div class="notice notice-success">
		<p>
			<strong><?php esc_html_e( 'UserPrefs is active.', 'userprefs-accessibility-widget' ); ?></strong>
			<?php
			if ( $shown ) {
				esc_html_e( 'The accessibility widget now appears on the front-end pages of your site.', 'userprefs-accessibility-widget' );
			} else {
				esc_html_e( 'To show the accessibility widget, open Settings → UserPrefs, tick “I agree to the Terms and the Privacy Policy” and click Save.', 'userprefs-accessibility-widget' );
			}
			?>
		</p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( $settings_url ); ?>">
				<?php esc_html_e( 'Open Settings → UserPrefs', 'userprefs-accessibility-widget' ); ?>
			</a>
			<a href="<?php echo esc_url( $dismiss_url ); ?>" style="margin-left:12px;">
				<?php esc_html_e( 'Dismiss', 'userprefs-accessibility-widget' ); ?>
			</a>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'userprefs_welcome_notice' );

/**
 * Surface UserPrefs config in Tools → Site Health → Info → UserPrefs.
 *
 * Anything we put here is visible to anyone the user shares their Site
 * Health debug export with, so the license key is masked.
 *
 * @param array<string,array<string,mixed>> $info Existing Site Health Info sections.
 * @return array<string,array<string,mixed>>
 */
function userprefs_site_health_info( $info ) {
	$settings = get_option( 'userprefs_settings', array() );
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}
	$plan         = isset( $settings['plan'] ) ? (string) $settings['plan'] : 'free';
	$key          = isset( $settings['license_key'] ) ? (string) $settings['license_key'] : '';
	$key_masked   = '' === $key ? __( '(none, free plan)', 'userprefs-accessibility-widget' ) : '…' . substr( $key, max( 0, strlen( $key ) - 4 ) );
	$site_host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$placement    = UserPrefs_Placement::is_on( $settings ) ? __( 'Yes', 'userprefs-accessibility-widget' ) : __( 'No', 'userprefs-accessibility-widget' );
	$states       = array(
		UserPrefs_Connect::STATE_CONNECTED     => __( 'Connected', 'userprefs-accessibility-widget' ),
		UserPrefs_Connect::STATE_LICENSED      => __( 'Not connected; the widget loads under a paid license', 'userprefs-accessibility-widget' ),
		UserPrefs_Connect::STATE_LEGACY        => __( 'Not connected; the widget loads as before 1.8.0', 'userprefs-accessibility-widget' ),
		UserPrefs_Connect::STATE_AGREED        => __( 'Not connected; the widget loads because an administrator agreed to the Terms and the Privacy Policy on this site', 'userprefs-accessibility-widget' ),
		UserPrefs_Connect::STATE_NOT_CONNECTED => __( 'Not connected; the widget does not load', 'userprefs-accessibility-widget' ),
	);
	$state        = UserPrefs_Connect::state();

	$info['userprefs'] = array(
		'label'       => __( 'UserPrefs', 'userprefs-accessibility-widget' ),
		'description' => __( 'Configuration, connection and license state for the UserPrefs accessibility widget. Useful when filing a support ticket. The site token is never shown.', 'userprefs-accessibility-widget' ),
		'fields'      => array(
			'version'      => array(
				'label' => __( 'Plugin version', 'userprefs-accessibility-widget' ),
				'value' => USERPREFS_VERSION,
			),
			'plan'         => array(
				'label' => __( 'Plan', 'userprefs-accessibility-widget' ),
				'value' => ucfirst( $plan ),
			),
			'license_key'  => array(
				'label' => __( 'License key', 'userprefs-accessibility-widget' ),
				'value' => $key_masked,
			),
			'domain'       => array(
				'label' => __( 'Site hostname', 'userprefs-accessibility-widget' ),
				'value' => $site_host,
			),
			'automatic_placement' => array(
				'label' => __( 'Automatic placement on', 'userprefs-accessibility-widget' ),
				'value' => $placement,
			),
			'connection'   => array(
				'label' => __( 'Connection to the service', 'userprefs-accessibility-widget' ),
				'value' => $states[ $state ],
			),
			'widget_url'   => array(
				'label' => __( 'Widget loader', 'userprefs-accessibility-widget' ),
				'value' => USERPREFS_LOADER_URL,
			),
		),
	);
	return $info;
}
add_filter( 'debug_information', 'userprefs_site_health_info' );
