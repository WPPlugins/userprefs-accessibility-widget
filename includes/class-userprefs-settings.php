<?php
/**
 * UserPrefs settings page.
 *
 * Single screen at Settings → UserPrefs. Renders the Connect (or Connected)
 * card from UserPrefs_Connect, then three sections (License, Widget
 * Configuration, Your Script Tag), and wires every form submission, AJAX
 * action, and asset enqueue.
 *
 * @package UserPrefs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UserPrefs_Settings {

	const OPTION_KEY = 'userprefs_settings';
	const MENU_SLUG  = 'userprefs';
	const NONCE      = 'userprefs_settings_nonce';

	/**
	 * Cached settings array for the current request.
	 *
	 * @var array<string,mixed>|null
	 */
	private $settings = null;

	public function __construct() {
		add_action( 'admin_menu',  array( $this, 'register_menu' ) );
		add_action( 'admin_init',  array( $this, 'maybe_handle_post' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		add_action( 'wp_ajax_userprefs_verify_license',     array( $this, 'ajax_verify_license' ) );
		add_action( 'wp_ajax_userprefs_toggle_placement', array( $this, 'ajax_toggle_placement' ) );
	}

	// ── Menu registration ────────────────────────────────────────────────

	/**
	 * Add the plugin's page under Settings.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'UserPrefs — Accessibility Widget', 'userprefs-accessibility-widget' ),
			__( 'UserPrefs', 'userprefs-accessibility-widget' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin CSS/JS only on the plugin's own settings page.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'userprefs-admin',
			USERPREFS_PLUGIN_URL . 'assets/admin.css',
			array(),
			USERPREFS_VERSION
		);

		wp_enqueue_script(
			'userprefs-admin',
			USERPREFS_PLUGIN_URL . 'assets/admin.js',
			array(),
			USERPREFS_VERSION,
			true
		);

		$settings  = $this->get_settings();
		$site_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		wp_localize_script(
			'userprefs-admin',
			'UserPrefsAdmin',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonceVerify'    => wp_create_nonce( 'userprefs_verify_license' ),
				'noncePlacement' => wp_create_nonce( 'userprefs_toggle_placement' ),
				'loaderUrl'      => USERPREFS_LOADER_URL,
				'domain'         => $site_host,
				'plan'           => UserPrefs_License::get_plan(),
				'placementOn'    => UserPrefs_Placement::is_on( $settings ),
				'i18n'           => array(
					'copy'              => __( 'Copy Script Tag', 'userprefs-accessibility-widget' ),
					'copied'            => __( 'Copied ✓', 'userprefs-accessibility-widget' ),
					/* translators: shown on the Copy button when the browser cannot copy: the arrow points at the selected tag preview above; ⌘C is the Mac shortcut, Ctrl+C the Windows one. */
					'copyByHand'        => __( '↑ Press ⌘C / Ctrl+C', 'userprefs-accessibility-widget' ),
					'placementTurnOn'   => __( 'Turn On Automatic Placement', 'userprefs-accessibility-widget' ),
					'placementTurnOff'  => __( 'Turn Off Automatic Placement', 'userprefs-accessibility-widget' ),
					'placementIsOn'     => __( 'The widget is on your site’s pages.', 'userprefs-accessibility-widget' ),
					'placementIsOff'    => __( 'Automatic placement is off. Place the tag by hand, or turn it back on.', 'userprefs-accessibility-widget' ),
					'verifying'         => __( 'Verifying…', 'userprefs-accessibility-widget' ),
					'verifyFailed'      => __( 'Could not verify the license.', 'userprefs-accessibility-widget' ),
					'networkError'      => __( 'Network error. Please try again.', 'userprefs-accessibility-widget' ),
				),
			)
		);
	}

	// ── Form handling ────────────────────────────────────────────────────

	/**
	 * Handle the settings form submission. Runs early during admin_init so a
	 * successful save can redirect back with a status flag.
	 *
	 * @return void
	 */
	public function maybe_handle_post() {
		// Nonce verified below via check_admin_referer; the action key is unslashed + sanitized for WPCS compliance even though it's compared to a literal.
		if ( empty( $_POST['userprefs_action'] ) ) {
			return;
		}
		$action = sanitize_text_field( wp_unslash( $_POST['userprefs_action'] ) );
		if ( 'save_settings' !== $action ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage UserPrefs settings.', 'userprefs-accessibility-widget' ) );
		}
		check_admin_referer( self::NONCE );

		// Read only the known fields from $_POST['userprefs'], each sanitized
		// by its type as it is read: text with sanitize_text_field(), the
		// color with sanitize_hex_color(), the URLs with esc_url_raw(), which
		// keeps their %-encoding (sanitize_text_field() would strip it). The
		// URL inputs are type="url", which browsers trim. Anything else in
		// the request is ignored. sanitize_settings() then applies defaults
		// and the position whitelist.
		$incoming = array();
		if ( isset( $_POST['userprefs'] ) && is_array( $_POST['userprefs'] ) ) {
			foreach ( array( 'license_key', 'widget_title', 'brand_text', 'statement_text', 'about_text', 'icon_position' ) as $field ) {
				if ( isset( $_POST['userprefs'][ $field ] ) && is_string( $_POST['userprefs'][ $field ] ) ) {
					$incoming[ $field ] = sanitize_text_field( wp_unslash( $_POST['userprefs'][ $field ] ) );
				}
			}
			if ( isset( $_POST['userprefs']['icon_color'] ) && is_string( $_POST['userprefs']['icon_color'] ) ) {
				$incoming['icon_color'] = (string) sanitize_hex_color( sanitize_text_field( wp_unslash( $_POST['userprefs']['icon_color'] ) ) );
			}
			foreach ( array( 'brand_url', 'statement_url', 'about_url' ) as $field ) {
				if ( isset( $_POST['userprefs'][ $field ] ) && is_string( $_POST['userprefs'][ $field ] ) ) {
					$incoming[ $field ] = esc_url_raw( wp_unslash( $_POST['userprefs'][ $field ] ) );
				}
			}
		}

		$existing = $this->get_settings();
		$clean    = $this->sanitize_settings( $incoming, $existing );

		update_option( self::OPTION_KEY, $clean, false );

		$redirect = add_query_arg(
			array(
				'page'             => self::MENU_SLUG,
				'userprefs_status' => 'saved',
			),
			admin_url( 'options-general.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Sanitize one settings payload, preserving fields the form didn't touch.
	 *
	 * @param array<string,mixed> $incoming Raw user input.
	 * @param array<string,mixed> $existing Current saved settings.
	 * @return array<string,mixed>
	 */
	private function sanitize_settings( array $incoming, array $existing ) {
		$clean = $existing;

		// License key (text, may be empty).
		if ( isset( $incoming['license_key'] ) ) {
			$clean['license_key'] = sanitize_text_field( (string) $incoming['license_key'] );
		}

		// Color: validate as hex (3 or 6 hex chars after a #).
		if ( isset( $incoming['icon_color'] ) ) {
			$candidate = sanitize_hex_color( (string) $incoming['icon_color'] );
			$clean['icon_color'] = $candidate ? $candidate : '#1A6FB8';
		}

		// Position: whitelist.
		$valid_positions = array( 'bottom-right', 'bottom-left', 'top-right', 'top-left' );
		if ( isset( $incoming['icon_position'] ) && in_array( $incoming['icon_position'], $valid_positions, true ) ) {
			$clean['icon_position'] = (string) $incoming['icon_position'];
		}

		// Plain text fields (short). Empty means "use the widget's own
		// wording", so an empty value is stored as empty.
		$text_fields = array( 'widget_title', 'brand_text', 'statement_text', 'about_text' );
		foreach ( $text_fields as $field ) {
			if ( isset( $incoming[ $field ] ) ) {
				$clean[ $field ] = sanitize_text_field( (string) $incoming[ $field ] );
			}
		}

		// URL fields (may be empty).
		$url_fields = array( 'brand_url', 'statement_url', 'about_url' );
		foreach ( $url_fields as $field ) {
			if ( isset( $incoming[ $field ] ) ) {
				$raw = trim( (string) $incoming[ $field ] );
				$clean[ $field ] = ( '' === $raw ) ? '' : esc_url_raw( $raw );
			}
		}

		// Plan and automatic placement are not edited by this form; the
		// AJAX endpoints change them. Preserve them as they are.
		$clean['plan']                         = isset( $existing['plan'] ) ? (string) $existing['plan'] : 'free';
		$clean[ UserPrefs_Placement::SETTING ] = UserPrefs_Placement::is_on( $existing );

		// A cleared license key means the free plan. The daily re-check
		// sends nothing without a key, so reset the stored plan here.
		if ( isset( $incoming['license_key'] ) && '' === $clean['license_key'] ) {
			$clean['plan']            = 'free';
			$clean['plan_checked_at'] = time();
		}

		return $clean;
	}

	// ── AJAX endpoints ───────────────────────────────────────────────────

	/**
	 * AJAX: verify the entered license key, persist the resolved plan, return
	 * the badge HTML and a status message.
	 *
	 * @return void
	 */
	public function ajax_verify_license() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'userprefs-accessibility-widget' ) ), 403 );
		}
		check_ajax_referer( 'userprefs_verify_license', 'nonce' );

		$key    = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$domain = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		// Persist the key as the user typed it (sanitized) so a page reload
		// surfaces the same value they just verified.
		$settings = $this->get_settings();
		$settings['license_key'] = $key;
		update_option( self::OPTION_KEY, $settings, false );

		$result = UserPrefs_License::verify( $key, $domain );

		wp_send_json_success(
			array(
				'valid'   => (bool) $result['valid'],
				'plan'    => (string) $result['plan'],
				'message' => (string) $result['message'],
				'cached'  => ! empty( $result['cached'] ),
				'badgeHtml' => self::badge_html( (string) $result['plan'] ),
			)
		);
	}

	/**
	 * AJAX: turn automatic placement on or off.
	 *
	 * @return void
	 */
	public function ajax_toggle_placement() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'userprefs-accessibility-widget' ) ), 403 );
		}
		check_ajax_referer( 'userprefs_toggle_placement', 'nonce' );

		// Automatic placement works the same on every plan.

		// Nonce verified above via check_ajax_referer; the flag is unslashed + sanitized even though compared to literal '1'.
		$desired = isset( $_POST['placement'] ) && is_string( $_POST['placement'] ) ? sanitize_text_field( wp_unslash( $_POST['placement'] ) ) : '1';
		$on      = ( '1' === $desired );

		$settings = $this->get_settings();
		$settings[ UserPrefs_Placement::SETTING ] = $on;
		update_option( self::OPTION_KEY, $settings, false );

		if ( ! $on ) {
			$message = __( 'Automatic placement is off. Place the tag by hand, or turn it back on.', 'userprefs-accessibility-widget' );
		} elseif ( UserPrefs_Connect::widget_allowed( UserPrefs_Connect::state() ) ) {
			$message = __( 'The widget is on your site’s pages.', 'userprefs-accessibility-widget' );
		} else {
			$message = __( 'Automatic placement is on. The widget appears once you agree to the Terms and the Privacy Policy at the top of this page and click Save.', 'userprefs-accessibility-widget' );
		}

		wp_send_json_success(
			array(
				'placementOn' => $on,
				'message'     => $message,
			)
		);
	}

	// ── Rendering ────────────────────────────────────────────────────────

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings  = $this->get_settings();
		$site_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$plan      = UserPrefs_License::get_plan();
		// Display-only flag added by the redirect in maybe_handle_post(), which
		// verified the nonce; it changes nothing and is compared to a literal.
		$saved     = isset( $_GET['userprefs_status'] ) && 'saved' === sanitize_text_field( wp_unslash( $_GET['userprefs_status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$shown     = UserPrefs_Connect::widget_allowed( UserPrefs_Connect::state() );

		$attrs     = UserPrefs_Placement::settings_to_attrs( $settings, $site_host );
		$script_tag = $this->build_preview_script_tag( $attrs );
		?>
		<div class="wrap userprefs-wrap">

			<header class="userprefs-header">
				<h1>
					<span class="userprefs-mark" aria-hidden="true"></span>
					<?php esc_html_e( 'UserPrefs', 'userprefs-accessibility-widget' ); ?>
					<small><?php esc_html_e( 'Accessibility Widget', 'userprefs-accessibility-widget' ); ?></small>
				</h1>
				<p class="userprefs-tagline">
					<?php esc_html_e( 'Gives your visitors control over text size, contrast, spacing and motion. The widget is a hosted service: this plugin adds one script tag that loads it from Wandzilak Web Design. Every control works on the free plan.', 'userprefs-accessibility-widget' ); ?>
				</p>
			</header>

			<?php if ( $saved ) : ?>
				<div class="userprefs-toast userprefs-toast--success" role="status">
					<?php esc_html_e( 'Settings saved.', 'userprefs-accessibility-widget' ); ?>
				</div>
			<?php endif; ?>

			<?php
			UserPrefs_Connect::render_status();
			UserPrefs_Connect::render_card();
			?>

			<form method="post" class="userprefs-form" action="">
				<?php wp_nonce_field( self::NONCE ); ?>
				<input type="hidden" name="userprefs_action" value="save_settings" />

				<!-- Section 1 — License -->
				<section class="userprefs-card" id="userprefs-license">
					<header class="userprefs-card__head">
						<h2><?php esc_html_e( 'License', 'userprefs-accessibility-widget' ); ?></h2>
						<p class="userprefs-card__desc">
							<?php esc_html_e( 'No key is needed for the free plan. If you bought a paid plan, enter its key here to tie the license to this site. Verifying sends the key and this site’s domain to the UserPrefs service.', 'userprefs-accessibility-widget' ); ?>
						</p>
					</header>

					<div class="userprefs-grid userprefs-grid--license">
						<label class="userprefs-field">
							<span class="userprefs-field__label"><?php esc_html_e( 'This Site', 'userprefs-accessibility-widget' ); ?></span>
							<input type="text" value="<?php echo esc_attr( $site_host ); ?>" readonly />
							<span class="userprefs-field__hint"><?php esc_html_e( 'Detected automatically from your site URL.', 'userprefs-accessibility-widget' ); ?></span>
						</label>

						<label class="userprefs-field">
							<span class="userprefs-field__label"><?php esc_html_e( 'License Key', 'userprefs-accessibility-widget' ); ?></span>
							<input
								type="text"
								id="userprefs-license-key"
								name="userprefs[license_key]"
								value="<?php echo esc_attr( (string) ( $settings['license_key'] ?? '' ) ); ?>"
								placeholder="WZUP-XXXX-XXXX-XXXX"
								autocomplete="off"
								spellcheck="false"
							/>
							<span class="userprefs-field__hint"><?php esc_html_e( 'Only needed for a paid plan.', 'userprefs-accessibility-widget' ); ?></span>
						</label>

						<div class="userprefs-field userprefs-field--actions">
							<button type="button" class="userprefs-btn userprefs-btn--primary" id="userprefs-verify">
								<?php esc_html_e( 'Verify License', 'userprefs-accessibility-widget' ); ?>
							</button>
							<div class="userprefs-plan-badge" id="userprefs-plan-badge">
								<?php echo wp_kses_post( self::badge_html( $plan ) ); ?>
							</div>
						</div>

						<div class="userprefs-verify-feedback" id="userprefs-verify-feedback" aria-live="polite"></div>
					</div>
				</section>

				<!-- Section 2 — Widget configuration -->
				<section class="userprefs-card" id="userprefs-config">
					<header class="userprefs-card__head">
						<h2><?php esc_html_e( 'Widget Configuration', 'userprefs-accessibility-widget' ); ?></h2>
						<p class="userprefs-card__desc">
							<?php esc_html_e( 'Icon color and position apply on every plan. Leave a text or link field empty to use the widget’s own wording.', 'userprefs-accessibility-widget' ); ?>
						</p>
					</header>

					<div class="userprefs-grid userprefs-grid--config">

						<label class="userprefs-field userprefs-field--color">
							<span class="userprefs-field__label"><?php esc_html_e( 'Icon Color', 'userprefs-accessibility-widget' ); ?></span>
							<span class="userprefs-color-row">
								<input type="color"
									id="userprefs-icon-color-picker"
									value="<?php echo esc_attr( (string) ( $settings['icon_color'] ?? '#1A6FB8' ) ); ?>" />
								<input type="text"
									id="userprefs-icon-color"
									name="userprefs[icon_color]"
									data-attr="data-icon-color"
									value="<?php echo esc_attr( (string) ( $settings['icon_color'] ?? '#1A6FB8' ) ); ?>"
									pattern="^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$"
									maxlength="7"
									spellcheck="false" />
							</span>
						</label>

						<label class="userprefs-field">
							<span class="userprefs-field__label"><?php esc_html_e( 'Icon Position', 'userprefs-accessibility-widget' ); ?></span>
							<select id="userprefs-icon-position"
								name="userprefs[icon_position]"
								data-attr="data-icon-position">
								<?php
								$positions = array(
									'bottom-right' => __( 'Bottom Right', 'userprefs-accessibility-widget' ),
									'bottom-left'  => __( 'Bottom Left', 'userprefs-accessibility-widget' ),
									'top-right'    => __( 'Top Right', 'userprefs-accessibility-widget' ),
									'top-left'     => __( 'Top Left', 'userprefs-accessibility-widget' ),
								);
								$current = (string) ( $settings['icon_position'] ?? 'bottom-right' );
								foreach ( $positions as $value => $label ) {
									printf(
										'<option value="%s"%s>%s</option>',
										esc_attr( $value ),
										selected( $current, $value, false ),
										esc_html( $label )
									);
								}
								?>
							</select>
						</label>

						<p class="userprefs-notice userprefs-notice--info userprefs-grid__full">
							<?php esc_html_e( 'Branding: the title, footer, statement and about fields below are always saved and sent with the script tag. The panel shows them on paid plans. On the free plan the panel shows “Accessibility by Wandzilak Web Design” instead.', 'userprefs-accessibility-widget' ); ?>
							<a href="<?php echo esc_url( USERPREFS_PRICING_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See plans', 'userprefs-accessibility-widget' ); ?></a>
						</p>

						<label class="userprefs-field">
							<span class="userprefs-field__label"><?php esc_html_e( 'Widget Title', 'userprefs-accessibility-widget' ); ?></span>
							<input type="text"
								name="userprefs[widget_title]"
								data-attr="data-widget-title"
								value="<?php echo esc_attr( (string) ( $settings['widget_title'] ?? '' ) ); ?>"
								placeholder="<?php esc_attr_e( 'Accessibility Adjustments', 'userprefs-accessibility-widget' ); ?>"
								maxlength="80" />
						</label>

						<label class="userprefs-field">
							<span class="userprefs-field__label"><?php esc_html_e( 'Panel Footer Text', 'userprefs-accessibility-widget' ); ?></span>
							<input type="text"
								name="userprefs[brand_text]"
								data-attr="data-brand-text"
								value="<?php echo esc_attr( (string) ( $settings['brand_text'] ?? '' ) ); ?>"
								placeholder="<?php esc_attr_e( 'Your company name', 'userprefs-accessibility-widget' ); ?>"
								maxlength="120" />
						</label>

						<label class="userprefs-field">
							<span class="userprefs-field__label"><?php esc_html_e( 'Panel Footer Link', 'userprefs-accessibility-widget' ); ?></span>
							<input type="url"
								name="userprefs[brand_url]"
								data-attr="data-brand-url"
								value="<?php echo esc_attr( (string) ( $settings['brand_url'] ?? '' ) ); ?>"
								placeholder="https://" />
						</label>

						<label class="userprefs-field">
							<span class="userprefs-field__label"><?php esc_html_e( 'Accessibility Statement Text', 'userprefs-accessibility-widget' ); ?></span>
							<input type="text"
								name="userprefs[statement_text]"
								data-attr="data-statement-text"
								value="<?php echo esc_attr( (string) ( $settings['statement_text'] ?? '' ) ); ?>"
								placeholder="<?php esc_attr_e( 'Statement', 'userprefs-accessibility-widget' ); ?>"
								maxlength="80" />
						</label>

						<label class="userprefs-field">
							<span class="userprefs-field__label"><?php esc_html_e( 'Accessibility Statement URL', 'userprefs-accessibility-widget' ); ?></span>
							<input type="url"
								name="userprefs[statement_url]"
								data-attr="data-statement-url"
								value="<?php echo esc_attr( (string) ( $settings['statement_url'] ?? '' ) ); ?>"
								placeholder="https://" />
						</label>

						<label class="userprefs-field">
							<span class="userprefs-field__label"><?php esc_html_e( 'About Link Text', 'userprefs-accessibility-widget' ); ?></span>
							<input type="text"
								name="userprefs[about_text]"
								data-attr="data-about-text"
								value="<?php echo esc_attr( (string) ( $settings['about_text'] ?? '' ) ); ?>"
								placeholder="<?php esc_attr_e( 'Learn More', 'userprefs-accessibility-widget' ); ?>"
								maxlength="80" />
						</label>

						<label class="userprefs-field">
							<span class="userprefs-field__label"><?php esc_html_e( 'About Link URL', 'userprefs-accessibility-widget' ); ?></span>
							<input type="url"
								name="userprefs[about_url]"
								data-attr="data-about-url"
								value="<?php echo esc_attr( (string) ( $settings['about_url'] ?? '' ) ); ?>"
								placeholder="https://" />
						</label>
					</div>

					<div class="userprefs-card__foot">
						<button type="submit" class="userprefs-btn userprefs-btn--primary">
							<?php esc_html_e( 'Save Settings', 'userprefs-accessibility-widget' ); ?>
						</button>
					</div>
				</section>

				<!-- Section 3 — Your Script Tag -->
				<section class="userprefs-card userprefs-card--script" id="userprefs-script">
					<header class="userprefs-card__head">
						<h2><?php esc_html_e( 'Your Script Tag', 'userprefs-accessibility-widget' ); ?></h2>
						<p class="userprefs-card__desc">
							<?php
							if ( $shown ) {
								esc_html_e( 'While automatic placement is on, the plugin adds this tag to every front-end page for you. Copy it only if you turn automatic placement off and place the tag by hand. The preview updates as you edit the fields above.', 'userprefs-accessibility-widget' );
							} else {
								esc_html_e( 'Once you agree to the Terms and the Privacy Policy at the top of this page, and while automatic placement is on, the plugin adds this tag to every front-end page for you. Copy it only if you turn automatic placement off and place the tag by hand. The preview updates as you edit the fields above.', 'userprefs-accessibility-widget' );
							}
							?>
						</p>
					</header>

					<label class="userprefs-preview-label" for="userprefs-preview">
						<span class="userprefs-field__label"><?php esc_html_e( 'Preview', 'userprefs-accessibility-widget' ); ?></span>
					</label>
					<textarea
						id="userprefs-preview"
						class="userprefs-preview"
						rows="12"
						readonly
						spellcheck="false"
					><?php echo esc_textarea( $script_tag ); ?></textarea>

					<div class="userprefs-script-actions">
						<button type="button" class="userprefs-btn userprefs-btn--primary" id="userprefs-copy">
							<?php esc_html_e( 'Copy Script Tag', 'userprefs-accessibility-widget' ); ?>
						</button>

						<button type="button"
							class="userprefs-btn userprefs-btn--secondary"
							id="userprefs-placement"
							data-placed="<?php echo UserPrefs_Placement::is_on( $settings ) ? '1' : '0'; ?>">
							<?php
							echo UserPrefs_Placement::is_on( $settings )
								? esc_html__( 'Turn Off Automatic Placement', 'userprefs-accessibility-widget' )
																: esc_html__( 'Turn On Automatic Placement', 'userprefs-accessibility-widget' );
							?>
						</button>

						<span class="userprefs-script-feedback" id="userprefs-placement-feedback" aria-live="polite"></span>
					</div>
				</section>

			</form>

			<footer class="userprefs-footer">
				<p>
					<?php
					printf(
						/* translators: %s: Wandzilak Web Design link. */
						esc_html__( 'UserPrefs is built and maintained by %s.', 'userprefs-accessibility-widget' ),
						wp_kses(
							'<a href="https://wandzilakwebdesign.com" target="_blank" rel="noopener noreferrer">Wandzilak Web Design</a>',
							array(
								'a' => array(
									'href'   => array(),
									'target' => array(),
									'rel'    => array(),
								),
							)
						)
					);
					?>
				</p>
			</footer>
		</div>
		<?php
	}

	// ── Helpers ──────────────────────────────────────────────────────────

	/**
	 * Fetch + cache the settings array for this request.
	 *
	 * @return array<string,mixed>
	 */
	private function get_settings() {
		if ( null !== $this->settings ) {
			return $this->settings;
		}
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$defaults = array(
			'license_key'    => '',
			'plan'           => 'free',
			'plan_checked_at' => 0,
			// Mirror the userprefs_activate() default: automatic placement
			// is on by default on every plan.
			UserPrefs_Placement::SETTING => true,
		) + UserPrefs_Placement::defaults();

		$this->settings = array_merge( $defaults, $stored );
		return $this->settings;
	}

	/**
	 * Build the live preview script tag from a data-* attribute set.
	 *
	 * @param array<string,string> $attrs Data-attribute set keyed by HTML attribute name.
	 * @return string
	 */
	private function build_preview_script_tag( array $attrs ) {
		$lines   = array();
		$lines[] = '<script';
		$lines[] = '  src="' . esc_attr( USERPREFS_LOADER_URL ) . '"';
		foreach ( $attrs as $name => $value ) {
			// esc_attr() on both name and value so the displayed preview is bulletproof against any user-entered " or & in white-label fields.
			$lines[] = '  ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}
		$lines[] = '  defer>';
		$lines[] = '</script>';
		return implode( "\n", $lines );
	}

	/**
	 * Render the colored plan badge for a given plan slug.
	 *
	 * @param string $plan One of free|single|agency|unlimited.
	 * @return string
	 */
	public static function badge_html( $plan ) {
		$plan   = in_array( $plan, UserPrefs_License::VALID_PLANS, true ) ? $plan : 'free';
		$labels = array(
			'free'      => __( 'FREE', 'userprefs-accessibility-widget' ),
			'single'    => __( 'SINGLE', 'userprefs-accessibility-widget' ),
			'agency'    => __( 'AGENCY', 'userprefs-accessibility-widget' ),
			'unlimited' => __( 'UNLIMITED', 'userprefs-accessibility-widget' ),
		);
		$label = isset( $labels[ $plan ] ) ? $labels[ $plan ] : $labels['free'];

		return sprintf(
			'<span class="userprefs-badge userprefs-badge--%1$s">%2$s</span>',
			esc_attr( $plan ),
			esc_html( $label )
		);
	}
}
