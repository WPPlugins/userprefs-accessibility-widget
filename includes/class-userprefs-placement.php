<?php
/**
 * Automatic placement: while it is on (the default on every plan), enqueue
 * the hosted UserPrefs loader on every front-end page, with the site's
 * settings as data-* attributes on its <script> tag. This class only adds
 * that one script tag; it downloads, writes and updates nothing.
 *
 * Nothing is placed while the site is "not connected" (a new activation where
 * no administrator has agreed to the Terms and the Privacy Policy or
 * connected the site yet): see UserPrefs_Connect::state().
 *
 * The plugin emits every setting the user saved, on every plan. The hosted
 * service decides per site whether the white-label settings are shown: on
 * the free plan the widget ignores them and the panel carries the studio's
 * name; on a paid plan the site's own branding appears.
 *
 * @package UserPrefs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UserPrefs_Placement {

	const HANDLE = 'userprefs-loader';

	/**
	 * Key, inside the userprefs_settings option, that stores whether
	 * automatic placement is on.
	 *
	 * The stored name comes from earlier versions and is kept unchanged on
	 * purpose: sites that already use the plugin keep their setting with no
	 * migration step, and a site that goes back to an earlier version still
	 * reads the same value. Code reads and writes it only through this
	 * constant.
	 */
	const SETTING = 'auto_install';

	/**
	 * Settings fields that map to white-label data-* attributes.
	 *
	 * @var array<string,string>
	 */
	const WHITE_LABEL_ATTRS = array(
		'widget_title'   => 'data-widget-title',
		'brand_text'     => 'data-brand-text',
		'brand_url'      => 'data-brand-url',
		'statement_text' => 'data-statement-text',
		'statement_url'  => 'data-statement-url',
		'about_text'     => 'data-about-text',
		'about_url'      => 'data-about-url',
	);

	/**
	 * Hook the front-end enqueue and the tag filter.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
		add_filter( 'script_loader_tag', array( $this, 'add_data_attributes' ), 10, 2 );
	}

	/**
	 * Enqueue the loader if the site may show the widget and automatic
	 * placement is on.
	 *
	 * @return void
	 */
	public function maybe_enqueue() {
		if ( ! UserPrefs_Connect::widget_allowed( UserPrefs_Connect::state() ) ) {
			return;
		}
		if ( ! self::is_on( get_option( 'userprefs_settings', array() ) ) ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			USERPREFS_LOADER_URL,
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the hosted service versions its own files.
			array(
				'strategy'  => 'defer',
				'in_footer' => false,
			)
		);
	}

	/**
	 * Add the site's settings to the loader's <script> tag as data-* attributes.
	 *
	 * @param string $tag    The full <script> tag WordPress built.
	 * @param string $handle The script handle.
	 * @return string
	 */
	public function add_data_attributes( $tag, $handle ) {
		if ( self::HANDLE !== $handle ) {
			return $tag;
		}
		$settings = get_option( 'userprefs_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$extra = '';
		foreach ( self::settings_to_attrs( $settings, self::site_host() ) as $name => $value ) {
			$extra .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}

		// Insert the attributes into the opening tag only.
		return preg_replace( '/<script\b/', '<script' . $extra, $tag, 1 );
	}

	/**
	 * Whether automatic placement is on in a saved settings array.
	 *
	 * @param mixed $settings The userprefs_settings option value.
	 * @return bool
	 */
	public static function is_on( $settings ) {
		return is_array( $settings ) && ! empty( $settings[ self::SETTING ] );
	}

	/**
	 * Host name the script is bound to.
	 *
	 * @return string
	 */
	public static function site_host() {
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		return is_string( $site_host ) ? $site_host : '';
	}

	/**
	 * Normalize the settings array into the data-* attribute set the loader
	 * reads off its own <script> tag.
	 *
	 * Used by both the front-end tag and the settings page preview so they
	 * are identical. Every saved white-label value is emitted, on every
	 * plan; empty fields are left out so the widget uses its own wording.
	 *
	 * @param array<string,mixed> $settings  Saved plugin settings.
	 * @param string              $site_host Host name the script is bound to.
	 * @return array<string,string>
	 */
	public static function settings_to_attrs( array $settings, $site_host ) {
		$merged = array_merge( self::defaults(), $settings );

		$attrs = array(
			'data-domain'        => (string) $site_host,
			'data-icon-color'    => (string) $merged['icon_color'],
			'data-icon-position' => (string) $merged['icon_position'],
		);

		foreach ( self::WHITE_LABEL_ATTRS as $field => $attr ) {
			$value = isset( $merged[ $field ] ) ? trim( (string) $merged[ $field ] ) : '';
			if ( '' !== $value ) {
				$attrs[ $attr ] = $value;
			}
		}

		return $attrs;
	}

	/**
	 * Default values for every editable widget setting.
	 *
	 * The white-label fields default to empty, so the plugin adds no credit
	 * or branding of its own; the widget then uses its built-in wording.
	 *
	 * @return array<string,string>
	 */
	public static function defaults() {
		return array(
			'icon_color'     => '#1A6FB8',
			'icon_position'  => 'bottom-right',
			'widget_title'   => '',
			'brand_text'     => '',
			'brand_url'      => '',
			'statement_text' => '',
			'statement_url'  => '',
			'about_text'     => '',
			'about_url'      => '',
		);
	}
}
