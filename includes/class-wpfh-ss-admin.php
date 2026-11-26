<?php
/**
 * Admin Settings Page and AJAX handlers for ForgeHub Speed & DB Sweep.
 *
 * @package ForgeHub_Speed_Sweep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_SS_Admin
 */
final class WPFH_SS_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_SS_Admin|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_SS_Admin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		add_action( 'wp_ajax_wpfh_ss_refresh_stats', array( $this, 'ajax_refresh_stats' ) );
		add_action( 'wp_ajax_wpfh_ss_run_sweep', array( $this, 'ajax_run_sweep' ) );
	}

	/**
	 * Register Settings submenu page.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'ForgeHub Speed & DB Sweep', 'forgehub-speed-sweep' ),
			__( 'Speed & DB Sweep', 'forgehub-speed-sweep' ),
			'manage_options',
			'forgehub-speed-sweep',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register plugin settings.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'wpfh_ss_settings_group',
			WPFH_SS_Settings::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'WPFH_SS_Settings', 'sanitize' ),
				'default'           => WPFH_SS_Settings::defaults(),
			)
		);

		// <wpfh-pro-only>
		if ( wpfh_ss_is_pro() ) {
			register_setting(
				'wpfh_ss_settings_group',
				WPFH_SS_Settings::PRO_OPTION_KEY,
				array(
					'type'              => 'array',
					'sanitize_callback' => array( 'WPFH_SS_Settings', 'sanitize_pro' ),
					'default'           => WPFH_SS_Settings::pro_defaults(),
				)
			);
		}
		// </wpfh-pro-only>
	}

	/**
	 * Enqueue admin CSS & JS with filemtime cache-busting.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_forgehub-speed-sweep' !== $hook ) {
			return;
		}

		$css_path = WPFH_SS_PATH . 'assets/admin.css';
		$js_path  = WPFH_SS_PATH . 'assets/admin.js';
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPFH_SS_VERSION;
		$js_ver   = file_exists( $js_path ) ? (string) filemtime( $js_path ) : WPFH_SS_VERSION;

		wp_enqueue_style( 'wpfh-ss-admin', WPFH_SS_URL . 'assets/admin.css', array(), $css_ver );
		wp_enqueue_script( 'wpfh-ss-admin', WPFH_SS_URL . 'assets/admin.js', array(), $js_ver, true );
		wp_localize_script(
			'wpfh-ss-admin',
			'wpfhSsData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wpfh_ss_ajax' ),
				'i18n'    => array(
					'sweeping'   => __( 'Sweeping database...', 'forgehub-speed-sweep' ),
					'refreshing' => __( 'Refreshing stats...', 'forgehub-speed-sweep' ),
					'selectOne'  => __( 'Please select at least one cleanup category first.', 'forgehub-speed-sweep' ),
					'error'      => __( 'Request failed. Please try again.', 'forgehub-speed-sweep' ),
					'purging'    => __( 'Purging local font cache...', 'forgehub-speed-sweep' ),
					'running'    => __( 'Running...', 'forgehub-speed-sweep' ),
				),
			)
		);
	}

	/**
	 * AJAX handler: Refresh live DB stats.
	 *
	 * @return void
	 */
	public function ajax_refresh_stats() {
		check_ajax_referer( 'wpfh_ss_ajax', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'forgehub-speed-sweep' ) ), 403 );
		}

		wp_send_json_success( array( 'stats' => WPFH_SS_Cleaner::get_stats() ) );
	}

	/**
	 * AJAX handler: Run selected database cleanup tasks.
	 *
	 * @return void
	 */
	public function ajax_run_sweep() {
		check_ajax_referer( 'wpfh_ss_ajax', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'forgehub-speed-sweep' ) ), 403 );
		}

		$raw_tasks = isset( $_POST['tasks'] ) ? wp_unslash( $_POST['tasks'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( is_string( $raw_tasks ) ) {
			$raw_tasks = array_filter( array_map( 'trim', explode( ',', $raw_tasks ) ) );
		}
		if ( ! is_array( $raw_tasks ) || empty( $raw_tasks ) ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one cleanup category.', 'forgehub-speed-sweep' ) ), 400 );
		}

		$clean_tasks = array_map( 'sanitize_key', $raw_tasks );
		$summary     = WPFH_SS_Cleaner::run_sweep( $clean_tasks );
		$new_stats   = WPFH_SS_Cleaner::get_stats();

		wp_send_json_success(
			array(
				'summary' => $summary,
				'stats'   => $new_stats,
				/* translators: %d: total number of cleaned database items. */
				'message' => sprintf( __( 'Sweep complete: removed %d database items.', 'forgehub-speed-sweep' ), (int) $summary['total'] ),
			)
		);
	}

	/**
	 * Render the Settings screen.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings    = WPFH_SS_Settings::get();
		$pro         = WPFH_SS_Settings::get_pro();
		$is_pro      = wpfh_ss_is_pro();
		$stats       = WPFH_SS_Cleaner::get_stats();
		$upgrade_url = wpfh_ss_get_upgrade_url();
		$last_log    = get_option( 'wpfh_ss_last_sweep_log', array() );

		$autoload_badge_class = 'wpfh-ss-badge--ok';
		$autoload_badge_label = __( 'Autoload Healthy', 'forgehub-speed-sweep' );
		if ( 'error' === $stats['autoload_status'] ) {
			$autoload_badge_class = 'wpfh-ss-badge--error';
			$autoload_badge_label = __( 'Autoload Heavy (> 800 KB)', 'forgehub-speed-sweep' );
		} elseif ( 'warn' === $stats['autoload_status'] ) {
			$autoload_badge_class = 'wpfh-ss-badge--warn';
			$autoload_badge_label = __( 'Autoload Elevated (> 500 KB)', 'forgehub-speed-sweep' );
		}

		$sweep_items = array(
			'revisions'          => __( 'Post Revisions', 'forgehub-speed-sweep' ),
			'auto_drafts'        => __( 'Auto-Drafts', 'forgehub-speed-sweep' ),
			'trashed_posts'      => __( 'Trashed Posts', 'forgehub-speed-sweep' ),
			'spam_comments'      => __( 'Spam & Trashed Comments', 'forgehub-speed-sweep' ),
			'expired_transients' => __( 'Expired Transients', 'forgehub-speed-sweep' ),
			'orphaned_postmeta'  => __( 'Orphaned Postmeta', 'forgehub-speed-sweep' ),
		);
		?>
		<div class="wrap wpfh-ss-wrap">
			<div class="wpfh-ss-header">
				<div>
					<h1><?php esc_html_e( 'ForgeHub Speed & DB Sweep', 'forgehub-speed-sweep' ); ?></h1>
					<p class="wpfh-ss-subtitle"><?php esc_html_e( 'Zero-bloat database cleanup, frontend script optimizer, revision limiter, autoload inspector, and local Google Fonts.', 'forgehub-speed-sweep' ); ?></p>
				</div>
				<div class="wpfh-ss-header-badges">
					<span class="wpfh-ss-pill <?php echo $is_pro ? 'wpfh-ss-pill--pro' : ''; ?>">
						<?php echo $is_pro ? esc_html__( 'Pro Active', 'forgehub-speed-sweep' ) : esc_html__( 'Free Edition', 'forgehub-speed-sweep' ); ?>
					</span>
					<span class="wpfh-ss-pill">v<?php echo esc_html( WPFH_SS_VERSION ); ?></span>
					<?php if ( ! $is_pro ) : ?>
						<a class="wpfh-ss-btn wpfh-ss-btn--primary" href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Upgrade to Pro', 'forgehub-speed-sweep' ); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>

			<!-- Live Database Health & One-Click Sweep Card -->
			<div class="wpfh-ss-card">
				<div class="wpfh-ss-card-head">
					<div>
						<h2><?php esc_html_e( 'Database Health & One-Click Sweep', 'forgehub-speed-sweep' ); ?></h2>
						<span id="wpfh-ss-autoload-badge" class="wpfh-ss-badge <?php echo esc_attr( $autoload_badge_class ); ?>">
							<?php echo esc_html( $autoload_badge_label ); ?>
						</span>
					</div>
					<button type="button" id="wpfh-ss-refresh-btn" class="button button-secondary">
						<?php esc_html_e( 'Refresh Stats', 'forgehub-speed-sweep' ); ?>
					</button>
				</div>

				<div class="wpfh-ss-metrics">
					<div class="wpfh-ss-metric">
						<span class="wpfh-ss-metric-label"><?php esc_html_e( 'Autoloaded Options', 'forgehub-speed-sweep' ); ?></span>
						<strong id="wpfh-ss-stat-autoload"><?php echo esc_html( number_format_i18n( $stats['autoload_kb'], 1 ) . ' KB' ); ?></strong>
					</div>
					<div class="wpfh-ss-metric">
						<span class="wpfh-ss-metric-label"><?php esc_html_e( 'Total Cleanable Items', 'forgehub-speed-sweep' ); ?></span>
						<strong id="wpfh-ss-stat-total"><?php echo esc_html( number_format_i18n( $stats['total_cleanable'] ) ); ?></strong>
					</div>
					<div class="wpfh-ss-metric">
						<span class="wpfh-ss-metric-label"><?php esc_html_e( 'Post Revisions', 'forgehub-speed-sweep' ); ?></span>
						<strong id="wpfh-ss-stat-revisions"><?php echo esc_html( number_format_i18n( $stats['revisions'] ) ); ?></strong>
					</div>
					<div class="wpfh-ss-metric">
						<span class="wpfh-ss-metric-label"><?php esc_html_e( 'Expired Transients', 'forgehub-speed-sweep' ); ?></span>
						<strong id="wpfh-ss-stat-expired_transients"><?php echo esc_html( number_format_i18n( $stats['expired_transients'] ) ); ?></strong>
					</div>
				</div>

				<div class="wpfh-ss-sweep-grid">
					<?php foreach ( $sweep_items as $key => $label ) : ?>
						<label class="wpfh-ss-sweep-item">
							<span>
								<input type="checkbox" class="wpfh-ss-sweep-cb" value="<?php echo esc_attr( $key ); ?>" checked="checked" />
								<?php echo esc_html( $label ); ?>
							</span>
							<span class="wpfh-ss-count-pill" id="wpfh-ss-count-<?php echo esc_attr( $key ); ?>">
								<?php echo esc_html( number_format_i18n( (int) $stats[ $key ] ) ); ?>
							</span>
						</label>
					<?php endforeach; ?>
				</div>

				<div class="wpfh-ss-action-bar">
					<button type="button" id="wpfh-ss-run-sweep-btn" class="wpfh-ss-btn wpfh-ss-btn--primary">
						<?php esc_html_e( 'Run Selected Database Sweep', 'forgehub-speed-sweep' ); ?>
					</button>
					<span id="wpfh-ss-sweep-status" class="wpfh-ss-status-text">
						<?php
						if ( ! empty( $last_log['timestamp'] ) ) {
							/* translators: 1: timestamp of last sweep, 2: total items removed. */
							echo esc_html( sprintf( __( 'Last sweep: %1$s (%2$d items removed)', 'forgehub-speed-sweep' ), $last_log['timestamp'], (int) $last_log['total'] ) );
						}
						?>
					</span>
				</div>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'wpfh_ss_settings_group' ); ?>

				<!-- Free Settings Card: Bloat Remover, Revision Limit & Heartbeat -->
				<div class="wpfh-ss-card">
					<div class="wpfh-ss-card-head">
						<h2><?php esc_html_e( 'Frontend Bloat, Revision Limit & Heartbeat', 'forgehub-speed-sweep' ); ?></h2>
					</div>

					<table class="form-table wpfh-ss-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Frontend Bloat Remover', 'forgehub-speed-sweep' ); ?></th>
							<td>
								<fieldset class="wpfh-ss-checkbox-stack">
									<label class="wpfh-ss-toggle">
										<input type="checkbox" id="wpfh-ss-disable-emojis" name="<?php echo esc_attr( WPFH_SS_Settings::OPTION_KEY ); ?>[disable_emojis]" value="1" <?php checked( ! empty( $settings['disable_emojis'] ) ); ?> />
										<span><?php esc_html_e( 'Disable Emojis script & styles (saves an extra HTTP request)', 'forgehub-speed-sweep' ); ?></span>
									</label>
									<label class="wpfh-ss-toggle">
										<input type="checkbox" name="<?php echo esc_attr( WPFH_SS_Settings::OPTION_KEY ); ?>[disable_embeds]" value="1" <?php checked( ! empty( $settings['disable_embeds'] ) ); ?> />
										<span><?php esc_html_e( 'Disable oEmbed discovery links & host script', 'forgehub-speed-sweep' ); ?></span>
									</label>
									<label class="wpfh-ss-toggle">
										<input type="checkbox" name="<?php echo esc_attr( WPFH_SS_Settings::OPTION_KEY ); ?>[remove_rsd_wlw_shortlink]" value="1" <?php checked( ! empty( $settings['remove_rsd_wlw_shortlink'] ) ); ?> />
										<span><?php esc_html_e( 'Remove RSD link, WLW Manifest & Shortlink from <head>', 'forgehub-speed-sweep' ); ?></span>
									</label>
									<label class="wpfh-ss-toggle">
										<input type="checkbox" name="<?php echo esc_attr( WPFH_SS_Settings::OPTION_KEY ); ?>[remove_generator]" value="1" <?php checked( ! empty( $settings['remove_generator'] ) ); ?> />
										<span><?php esc_html_e( 'Remove version generator meta tag from HTML & RSS', 'forgehub-speed-sweep' ); ?></span>
									</label>
									<label class="wpfh-ss-toggle">
										<input type="checkbox" name="<?php echo esc_attr( WPFH_SS_Settings::OPTION_KEY ); ?>[disable_dashicons_guest]" value="1" <?php checked( ! empty( $settings['disable_dashicons_guest'] ) ); ?> />
										<span><?php esc_html_e( 'Disable Dashicons stylesheet for logged-out visitors', 'forgehub-speed-sweep' ); ?></span>
									</label>
									<label class="wpfh-ss-toggle">
										<input type="checkbox" name="<?php echo esc_attr( WPFH_SS_Settings::OPTION_KEY ); ?>[remove_query_strings]" value="1" <?php checked( ! empty( $settings['remove_query_strings'] ) ); ?> />
										<span><?php esc_html_e( 'Remove ?ver= query strings from frontend static assets', 'forgehub-speed-sweep' ); ?></span>
									</label>
									<label class="wpfh-ss-toggle">
										<input type="checkbox" name="<?php echo esc_attr( WPFH_SS_Settings::OPTION_KEY ); ?>[disable_self_pingbacks]" value="1" <?php checked( ! empty( $settings['disable_self_pingbacks'] ) ); ?> />
										<span><?php esc_html_e( 'Disable self-pingbacks when linking to your own posts', 'forgehub-speed-sweep' ); ?></span>
									</label>
								</fieldset>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh-ss-revision-limit"><?php esc_html_e( 'Post Revision Limit', 'forgehub-speed-sweep' ); ?></label></th>
							<td>
								<select id="wpfh-ss-revision-limit" name="<?php echo esc_attr( WPFH_SS_Settings::OPTION_KEY ); ?>[revision_limit]">
									<option value="-1" <?php selected( (int) $settings['revision_limit'], -1 ); ?>><?php esc_html_e( 'Unlimited (Default)', 'forgehub-speed-sweep' ); ?></option>
									<option value="0" <?php selected( (int) $settings['revision_limit'], 0 ); ?>><?php esc_html_e( 'Disable Revisions (0)', 'forgehub-speed-sweep' ); ?></option>
									<option value="3" <?php selected( (int) $settings['revision_limit'], 3 ); ?>><?php esc_html_e( 'Keep Last 3 Revisions', 'forgehub-speed-sweep' ); ?></option>
									<option value="5" <?php selected( (int) $settings['revision_limit'], 5 ); ?>><?php esc_html_e( 'Keep Last 5 Revisions (Recommended)', 'forgehub-speed-sweep' ); ?></option>
									<option value="10" <?php selected( (int) $settings['revision_limit'], 10 ); ?>><?php esc_html_e( 'Keep Last 10 Revisions', 'forgehub-speed-sweep' ); ?></option>
									<option value="20" <?php selected( (int) $settings['revision_limit'], 20 ); ?>><?php esc_html_e( 'Keep Last 20 Revisions', 'forgehub-speed-sweep' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Prevents unbounded wp_posts growth by capping revisions stored per post.', 'forgehub-speed-sweep' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh-ss-hb-frontend"><?php esc_html_e( 'Heartbeat API (Frontend)', 'forgehub-speed-sweep' ); ?></label></th>
							<td>
								<select id="wpfh-ss-hb-frontend" name="<?php echo esc_attr( WPFH_SS_Settings::OPTION_KEY ); ?>[heartbeat_frontend]">
									<option value="default" <?php selected( $settings['heartbeat_frontend'], 'default' ); ?>><?php esc_html_e( 'Default', 'forgehub-speed-sweep' ); ?></option>
									<option value="slow" <?php selected( $settings['heartbeat_frontend'], 'slow' ); ?>><?php esc_html_e( 'Slow Down (60s)', 'forgehub-speed-sweep' ); ?></option>
									<option value="disable" <?php selected( $settings['heartbeat_frontend'], 'disable' ); ?>><?php esc_html_e( 'Disable on Frontend', 'forgehub-speed-sweep' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh-ss-hb-admin"><?php esc_html_e( 'Heartbeat API (Admin Dashboard)', 'forgehub-speed-sweep' ); ?></label></th>
							<td>
								<select id="wpfh-ss-hb-admin" name="<?php echo esc_attr( WPFH_SS_Settings::OPTION_KEY ); ?>[heartbeat_admin]">
									<option value="default" <?php selected( $settings['heartbeat_admin'], 'default' ); ?>><?php esc_html_e( 'Default', 'forgehub-speed-sweep' ); ?></option>
									<option value="slow" <?php selected( $settings['heartbeat_admin'], 'slow' ); ?>><?php esc_html_e( 'Slow Down (60s)', 'forgehub-speed-sweep' ); ?></option>
									<option value="disable" <?php selected( $settings['heartbeat_admin'], 'disable' ); ?>><?php esc_html_e( 'Disable on Dashboard', 'forgehub-speed-sweep' ); ?></option>
								</select>
							</td>
						</tr>
					</table>
				</div>

				<!-- Pro Settings Card: Local Google Fonts, Granular Heartbeat & Scheduled Sweep -->
				<div class="wpfh-ss-card <?php echo $is_pro ? '' : 'wpfh-ss-card--locked'; ?>">
					<div class="wpfh-ss-card-head">
						<div>
							<h2><?php esc_html_e( 'Pro Performance Suite: Local Google Fonts, Custom Heartbeat & Auto-Sweep', 'forgehub-speed-sweep' ); ?></h2>
							<span class="wpfh-ss-pill <?php echo $is_pro ? 'wpfh-ss-pill--pro' : ''; ?>">
								<?php echo $is_pro ? esc_html__( 'Unlocked', 'forgehub-speed-sweep' ) : esc_html__( 'Pro Feature', 'forgehub-speed-sweep' ); ?>
							</span>
						</div>
						<?php if ( ! $is_pro ) : ?>
							<a class="wpfh-ss-btn wpfh-ss-btn--secondary" href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Unlock Pro', 'forgehub-speed-sweep' ); ?>
							</a>
						<?php endif; ?>
					</div>

					<table class="form-table wpfh-ss-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Local Google Fonts (GDPR)', 'forgehub-speed-sweep' ); ?></th>
							<td>
								<label class="wpfh-ss-toggle">
									<input type="checkbox" id="wpfh-ss-local-fonts" name="<?php echo esc_attr( WPFH_SS_Settings::PRO_OPTION_KEY ); ?>[enable_local_google_fonts]" value="1" <?php checked( ! empty( $pro['enable_local_google_fonts'] ) ); ?> <?php disabled( ! $is_pro ); ?> />
									<span><?php esc_html_e( 'Automatically download & self-host Google Fonts (.woff2) locally', 'forgehub-speed-sweep' ); ?></span>
								</label>
								<p class="description"><?php esc_html_e( 'Eliminates external requests to fonts.googleapis.com and fonts.gstatic.com for faster LCP and GDPR compliance.', 'forgehub-speed-sweep' ); ?></p>
								<?php if ( $is_pro ) : ?>
									<div class="wpfh-ss-inline-controls">
										<button type="button" id="wpfh-ss-purge-fonts-btn" class="button button-secondary">
											<?php esc_html_e( 'Purge Local Font Cache', 'forgehub-speed-sweep' ); ?>
										</button>
										<span id="wpfh-ss-fonts-status" class="wpfh-ss-status-text">
											<?php
											// <wpfh-pro-only>
											if ( class_exists( 'WPFH_SS_Pro' ) ) {
												/* translators: %d: cached local font file count. */
												echo esc_html( sprintf( __( 'Cached files: %d', 'forgehub-speed-sweep' ), WPFH_SS_Pro::get_cached_font_count() ) );
											}
											// </wpfh-pro-only>
											?>
										</span>
									</div>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh-ss-hb-editor"><?php esc_html_e( 'Heartbeat API (Post Editor)', 'forgehub-speed-sweep' ); ?></label></th>
							<td>
								<div class="wpfh-ss-inline-controls">
									<select id="wpfh-ss-hb-editor" name="<?php echo esc_attr( WPFH_SS_Settings::PRO_OPTION_KEY ); ?>[heartbeat_editor]" <?php disabled( ! $is_pro ); ?>>
										<option value="default" <?php selected( $pro['heartbeat_editor'], 'default' ); ?>><?php esc_html_e( 'Default', 'forgehub-speed-sweep' ); ?></option>
										<option value="slow" <?php selected( $pro['heartbeat_editor'], 'slow' ); ?>><?php esc_html_e( 'Custom Interval', 'forgehub-speed-sweep' ); ?></option>
										<option value="disable" <?php selected( $pro['heartbeat_editor'], 'disable' ); ?>><?php esc_html_e( 'Disable in Editor', 'forgehub-speed-sweep' ); ?></option>
									</select>
									<label for="wpfh-ss-hb-interval"><?php esc_html_e( 'Custom interval:', 'forgehub-speed-sweep' ); ?></label>
									<select id="wpfh-ss-hb-interval" name="<?php echo esc_attr( WPFH_SS_Settings::PRO_OPTION_KEY ); ?>[heartbeat_interval]" <?php disabled( ! $is_pro ); ?>>
										<option value="15" <?php selected( (int) $pro['heartbeat_interval'], 15 ); ?>>15s</option>
										<option value="30" <?php selected( (int) $pro['heartbeat_interval'], 30 ); ?>>30s</option>
										<option value="60" <?php selected( (int) $pro['heartbeat_interval'], 60 ); ?>>60s</option>
										<option value="120" <?php selected( (int) $pro['heartbeat_interval'], 120 ); ?>>120s</option>
									</select>
								</div>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh-ss-sched-freq"><?php esc_html_e( 'Scheduled Auto-Sweep', 'forgehub-speed-sweep' ); ?></label></th>
							<td>
								<select id="wpfh-ss-sched-freq" name="<?php echo esc_attr( WPFH_SS_Settings::PRO_OPTION_KEY ); ?>[scheduled_sweep_freq]" <?php disabled( ! $is_pro ); ?>>
									<option value="off" <?php selected( $pro['scheduled_sweep_freq'], 'off' ); ?>><?php esc_html_e( 'Disabled', 'forgehub-speed-sweep' ); ?></option>
									<option value="weekly" <?php selected( $pro['scheduled_sweep_freq'], 'weekly' ); ?>><?php esc_html_e( 'Weekly Automatic Sweep', 'forgehub-speed-sweep' ); ?></option>
									<option value="monthly" <?php selected( $pro['scheduled_sweep_freq'], 'monthly' ); ?>><?php esc_html_e( 'Monthly Automatic Sweep', 'forgehub-speed-sweep' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Runs selected safe cleanups automatically via local WP-Cron.', 'forgehub-speed-sweep' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<?php submit_button( __( 'Save Speed & Sweep Settings', 'forgehub-speed-sweep' ) ); ?>
			</form>

			<!-- Pro Inspector Cards: Autoload Inspector & WP-Cron Manager -->
			<div class="wpfh-ss-card <?php echo $is_pro ? '' : 'wpfh-ss-card--locked'; ?>">
				<div class="wpfh-ss-card-head">
					<div>
						<h2><?php esc_html_e( 'wp_options Autoload Inspector (Pro)', 'forgehub-speed-sweep' ); ?></h2>
						<span class="wpfh-ss-pill <?php echo $is_pro ? 'wpfh-ss-pill--pro' : ''; ?>">
							<?php echo $is_pro ? esc_html__( 'Live Inspector', 'forgehub-speed-sweep' ) : esc_html__( 'Pro Feature', 'forgehub-speed-sweep' ); ?>
						</span>
					</div>
				</div>
				<?php if ( $is_pro ) : ?>
					<?php
					$top_options = array();
					// <wpfh-pro-only>
					if ( class_exists( 'WPFH_SS_Pro' ) ) {
						$top_options = WPFH_SS_Pro::get_top_autoload_options( 15 );
					}
					// </wpfh-pro-only>
					?>
					<p class="description"><?php esc_html_e( 'Top 15 largest autoloaded options loaded on every page request. Core WordPress options are protected.', 'forgehub-speed-sweep' ); ?></p>
					<table class="wpfh-ss-data-table" id="wpfh-ss-autoload-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Option Name', 'forgehub-speed-sweep' ); ?></th>
								<th><?php esc_html_e( 'Size (KB)', 'forgehub-speed-sweep' ); ?></th>
								<th><?php esc_html_e( 'Autoload', 'forgehub-speed-sweep' ); ?></th>
								<th><?php esc_html_e( 'Action', 'forgehub-speed-sweep' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $top_options as $row ) : ?>
								<tr>
									<td><code><?php echo esc_html( $row['option_name'] ); ?></code></td>
									<td><?php echo esc_html( number_format_i18n( $row['size_kb'], 2 ) ); ?> KB</td>
									<td class="wpfh-ss-autoload-state"><?php echo esc_html( $row['autoload'] ); ?></td>
									<td>
										<?php if ( $row['protected'] ) : ?>
											<span class="wpfh-ss-badge wpfh-ss-badge--ok"><?php esc_html_e( 'Core Protected', 'forgehub-speed-sweep' ); ?></span>
										<?php else : ?>
											<button type="button" class="button button-small wpfh-ss-toggle-autoload-btn" data-option="<?php echo esc_attr( $row['option_name'] ); ?>" data-next="no">
												<?php esc_html_e( 'Disable Autoload', 'forgehub-speed-sweep' ); ?>
											</button>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php else : ?>
					<p><?php esc_html_e( 'Upgrade to Pro to inspect the top autoloaded wp_options rows and disable bloated plugin autoload flags with one click.', 'forgehub-speed-sweep' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="wpfh-ss-card <?php echo $is_pro ? '' : 'wpfh-ss-card--locked'; ?>">
				<div class="wpfh-ss-card-head">
					<div>
						<h2><?php esc_html_e( 'WP-Cron Event Inspector & Manager (Pro)', 'forgehub-speed-sweep' ); ?></h2>
						<span class="wpfh-ss-pill <?php echo $is_pro ? 'wpfh-ss-pill--pro' : ''; ?>">
							<?php echo $is_pro ? esc_html__( 'Live Manager', 'forgehub-speed-sweep' ) : esc_html__( 'Pro Feature', 'forgehub-speed-sweep' ); ?>
						</span>
					</div>
				</div>
				<?php if ( $is_pro ) : ?>
					<?php
					$cron_events = array();
					// <wpfh-pro-only>
					if ( class_exists( 'WPFH_SS_Pro' ) ) {
						$cron_events = WPFH_SS_Pro::get_cron_events( 15 );
					}
					// </wpfh-pro-only>
					?>
					<div id="wpfh-ss-cron-status" class="wpfh-ss-status-text"></div>
					<table class="wpfh-ss-data-table" id="wpfh-ss-cron-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Hook', 'forgehub-speed-sweep' ); ?></th>
								<th><?php esc_html_e( 'Schedule', 'forgehub-speed-sweep' ); ?></th>
								<th><?php esc_html_e( 'Next Run', 'forgehub-speed-sweep' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'forgehub-speed-sweep' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $cron_events as $ev ) : ?>
								<tr>
									<td><code><?php echo esc_html( $ev['hook'] ); ?></code></td>
									<td><?php echo esc_html( $ev['schedule'] ); ?></td>
									<td>
										<?php echo esc_html( $ev['next_run'] ); ?>
										<?php if ( $ev['overdue'] ) : ?>
											<span class="wpfh-ss-badge wpfh-ss-badge--warn"><?php esc_html_e( 'Due', 'forgehub-speed-sweep' ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<button type="button" class="button button-small wpfh-ss-cron-btn" data-op="run" data-hook="<?php echo esc_attr( $ev['hook'] ); ?>" data-sig="<?php echo esc_attr( $ev['sig'] ); ?>" data-ts="<?php echo esc_attr( (string) $ev['timestamp'] ); ?>">
											<?php esc_html_e( 'Run Now', 'forgehub-speed-sweep' ); ?>
										</button>
										<?php if ( ! $ev['protected'] ) : ?>
											<button type="button" class="button button-small wpfh-ss-cron-btn" data-op="delete" data-hook="<?php echo esc_attr( $ev['hook'] ); ?>" data-sig="<?php echo esc_attr( $ev['sig'] ); ?>" data-ts="<?php echo esc_attr( (string) $ev['timestamp'] ); ?>">
												<?php esc_html_e( 'Delete', 'forgehub-speed-sweep' ); ?>
											</button>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php else : ?>
					<p><?php esc_html_e( 'Upgrade to Pro to inspect scheduled WP-Cron events, trigger hooks on demand, and remove orphaned third-party cron jobs.', 'forgehub-speed-sweep' ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
