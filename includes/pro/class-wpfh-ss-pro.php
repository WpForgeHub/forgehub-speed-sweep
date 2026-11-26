<?php
/**
 * Pro features for ForgeHub Speed & DB Sweep:
 * - wp_options Autoload Inspector & Safe Toggle
 * - Local Google Fonts Self-Hoster (GDPR & Zero External CDN)
 * - WP-Cron Event Inspector & Manager
 * - Scheduled Automatic DB Cleanup
 *
 * @package ForgeHub_Speed_Sweep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_SS_Pro
 */
final class WPFH_SS_Pro {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_SS_Pro|null
	 */
	private static $instance = null;

	/**
	 * Core option names that must never be disabled from autoload.
	 *
	 * @var array
	 */
	private static $protected_options = array(
		'siteurl',
		'home',
		'blogname',
		'blogdescription',
		'users_can_register',
		'admin_email',
		'start_of_week',
		'use_balanceTags',
		'use_smilies',
		'require_name_email',
		'comments_notify',
		'posts_per_rss',
		'rss_use_excerpt',
		'mailserver_url',
		'mailserver_login',
		'mailserver_pass',
		'mailserver_port',
		'default_category',
		'default_comment_status',
		'default_ping_status',
		'default_pingback_flag',
		'posts_per_page',
		'date_format',
		'time_format',
		'links_updated_date_format',
		'comment_moderation',
		'moderation_notify',
		'permalink_structure',
		'rewrite_rules',
		'hack_file',
		'blog_charset',
		'active_plugins',
		'category_base',
		'ping_sites',
		'template',
		'stylesheet',
		'cron',
		'sidebars_widgets',
		'widget_block',
		'wp_user_roles',
		'db_version',
		'WPLANG',
	);

	/**
	 * Core WP-Cron hooks that must not be deleted.
	 *
	 * @var array
	 */
	private static $protected_cron_hooks = array(
		'wp_privacy_delete_old_export_files',
		'wp_version_check',
		'wp_update_plugins',
		'wp_update_themes',
		'wp_scheduled_delete',
		'wp_scheduled_auto_draft_delete',
		'delete_expired_transients',
		'wp_site_health_scheduled_check',
		'recovery_mode_clean_expired_keys',
	);

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_SS_Pro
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
		add_filter( 'cron_schedules', array( $this, 'register_monthly_schedule' ) );
		add_action( 'wpfh_ss_scheduled_sweep', array( $this, 'run_scheduled_sweep' ) );
		add_action( 'update_option_' . WPFH_SS_Settings::PRO_OPTION_KEY, array( $this, 'sync_schedule' ), 10, 2 );

		$pro = WPFH_SS_Settings::get_pro();
		if ( ! empty( $pro['enable_local_google_fonts'] ) && ! is_admin() ) {
			add_filter( 'style_loader_src', array( $this, 'intercept_google_font_src' ), 20, 2 );
		}

		add_action( 'wp_ajax_wpfh_ss_toggle_autoload', array( $this, 'ajax_toggle_autoload' ) );
		add_action( 'wp_ajax_wpfh_ss_purge_fonts', array( $this, 'ajax_purge_fonts' ) );
		add_action( 'wp_ajax_wpfh_ss_cron_action', array( $this, 'ajax_cron_action' ) );
	}

	/**
	 * Register monthly cron interval if missing.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function register_monthly_schedule( $schedules ) {
		if ( ! isset( $schedules['wpfh_monthly'] ) ) {
			$schedules['wpfh_monthly'] = array(
				'interval' => 30 * DAY_IN_SECONDS,
				'display'  => __( 'Once Monthly', 'forgehub-speed-sweep' ),
			);
		}
		return $schedules;
	}

	/**
	 * Sync WP-Cron schedule when Pro settings are updated.
	 *
	 * @param mixed $old_value Previous value.
	 * @param array $new_value Updated value.
	 * @return void
	 */
	public function sync_schedule( $old_value, $new_value ) {
		wp_clear_scheduled_hook( 'wpfh_ss_scheduled_sweep' );

		if ( ! is_array( $new_value ) || empty( $new_value['scheduled_sweep_freq'] ) || 'off' === $new_value['scheduled_sweep_freq'] ) {
			return;
		}

		$recurrence = ( 'monthly' === $new_value['scheduled_sweep_freq'] ) ? 'wpfh_monthly' : 'weekly';
		wp_schedule_event( time() + HOUR_IN_SECONDS, $recurrence, 'wpfh_ss_scheduled_sweep' );
	}

	/**
	 * Execute scheduled automatic DB cleanup.
	 *
	 * @return void
	 */
	public function run_scheduled_sweep() {
		$pro   = WPFH_SS_Settings::get_pro();
		$tasks = ! empty( $pro['scheduled_sweep_tasks'] ) && is_array( $pro['scheduled_sweep_tasks'] )
			? $pro['scheduled_sweep_tasks']
			: array( 'revisions', 'auto_drafts', 'expired_transients' );

		WPFH_SS_Cleaner::run_sweep( $tasks );
	}

	/**
	 * Check whether an option name is protected from autoload toggling.
	 *
	 * @param string $option_name Option name.
	 * @return bool
	 */
	public static function is_protected_option( $option_name ) {
		global $wpdb;
		if ( in_array( $option_name, self::$protected_options, true ) ) {
			return true;
		}
		if ( $wpdb->prefix . 'user_roles' === $option_name ) {
			return true;
		}
		return false;
	}

	/**
	 * Return top autoloaded options ordered by byte size descending.
	 *
	 * @param int $limit Max rows to return.
	 * @return array
	 */
	public static function get_top_autoload_options( $limit = 15 ) {
		global $wpdb;

		$limit = max( 1, min( 50, (int) $limit ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, autoload, LENGTH(option_value) AS size_bytes
				 FROM {$wpdb->options}
				 WHERE autoload IN (%s, %s, %s, %s)
				 ORDER BY size_bytes DESC
				 LIMIT %d",
				'yes',
				'on',
				'auto',
				'auto-on',
				$limit
			),
			ARRAY_A
		);

		$out = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$name  = (string) $row['option_name'];
				$bytes = (int) $row['size_bytes'];
				$out[] = array(
					'option_name' => $name,
					'autoload'    => (string) $row['autoload'],
					'size_bytes'  => $bytes,
					'size_kb'     => round( $bytes / 1024, 2 ),
					'protected'   => self::is_protected_option( $name ),
				);
			}
		}

		return $out;
	}

	/**
	 * AJAX handler: Toggle autoload on a non-core wp_options row.
	 *
	 * @return void
	 */
	public function ajax_toggle_autoload() {
		check_ajax_referer( 'wpfh_ss_ajax', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'forgehub-speed-sweep' ) ), 403 );
		}

		$option_name = isset( $_POST['option_name'] ) ? sanitize_text_field( wp_unslash( $_POST['option_name'] ) ) : '';
		$new_state   = isset( $_POST['autoload'] ) && 'yes' === sanitize_key( wp_unslash( $_POST['autoload'] ) ) ? 'yes' : 'no';

		if ( '' === $option_name ) {
			wp_send_json_error( array( 'message' => __( 'Invalid option name.', 'forgehub-speed-sweep' ) ), 400 );
		}

		if ( self::is_protected_option( $option_name ) ) {
			wp_send_json_error( array( 'message' => __( 'Core WordPress options are protected and cannot be disabled.', 'forgehub-speed-sweep' ) ), 400 );
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$wpdb->options,
			array( 'autoload' => $new_state ),
			array( 'option_name' => $option_name ),
			array( '%s' ),
			array( '%s' )
		);

		if ( false === $updated ) {
			wp_send_json_error( array( 'message' => __( 'Failed to update option autoload status.', 'forgehub-speed-sweep' ) ), 500 );
		}

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( $option_name, 'options' );

		wp_send_json_success(
			array(
				'option_name' => $option_name,
				'autoload'    => $new_state,
				'stats'       => WPFH_SS_Cleaner::get_stats(),
			)
		);
	}

	/**
	 * Return local Google Fonts cache directory info.
	 *
	 * @return array
	 */
	public static function get_font_cache_dir() {
		$upload = wp_upload_dir();
		return array(
			'path' => trailingslashit( $upload['basedir'] ) . 'forgehub-fonts',
			'url'  => trailingslashit( $upload['baseurl'] ) . 'forgehub-fonts',
		);
	}

	/**
	 * Count cached local font files.
	 *
	 * @return int
	 */
	public static function get_cached_font_count() {
		$dir = self::get_font_cache_dir();
		if ( ! is_dir( $dir['path'] ) ) {
			return 0;
		}
		$files = glob( $dir['path'] . '/*' );
		return is_array( $files ) ? count( $files ) : 0;
	}

	/**
	 * Intercept enqueued fonts.googleapis.com stylesheets and serve a cached local copy.
	 *
	 * @param string $src    Stylesheet URL.
	 * @param string $handle Stylesheet handle.
	 * @return string
	 */
	public function intercept_google_font_src( $src, $handle ) {
		if ( ! is_string( $src ) || false === strpos( $src, 'fonts.googleapis.com/css' ) ) {
			return $src;
		}

		$normalized = ( 0 === strpos( $src, '//' ) ) ? 'https:' . $src : $src;
		$hash       = md5( $normalized );
		$cache_dir  = self::get_font_cache_dir();
		$css_file   = $cache_dir['path'] . '/gf-' . $hash . '.css';
		$css_url    = $cache_dir['url'] . '/gf-' . $hash . '.css';

		if ( file_exists( $css_file ) ) {
			return $css_url;
		}

		$response = wp_remote_get(
			$normalized,
			array(
				'timeout'    => 10,
				'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return $src;
		}

		$css = wp_remote_retrieve_body( $response );
		if ( '' === $css ) {
			return $src;
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			return $src;
		}

		wp_mkdir_p( $cache_dir['path'] );

		if ( preg_match_all( '/url\((["\']?)(https:\/\/fonts\.gstatic\.com\/[^"\')]+)\1\)/i', $css, $matches ) ) {
			$font_urls = array_unique( $matches[2] );
			foreach ( $font_urls as $font_url ) {
				$ext        = pathinfo( (string) wp_parse_url( $font_url, PHP_URL_PATH ), PATHINFO_EXTENSION );
				$ext        = in_array( strtolower( $ext ), array( 'woff2', 'woff', 'ttf' ), true ) ? strtolower( $ext ) : 'woff2';
				$local_name = 'font-' . md5( $font_url ) . '.' . $ext;
				$local_path = $cache_dir['path'] . '/' . $local_name;

				if ( ! file_exists( $local_path ) ) {
					$font_resp = wp_remote_get( $font_url, array( 'timeout' => 10 ) );
					if ( ! is_wp_error( $font_resp ) && 200 === (int) wp_remote_retrieve_response_code( $font_resp ) ) {
						$wp_filesystem->put_contents( $local_path, wp_remote_retrieve_body( $font_resp ), FS_CHMOD_FILE );
					}
				}

				if ( file_exists( $local_path ) ) {
					$css = str_replace( $font_url, $cache_dir['url'] . '/' . $local_name, $css );
				}
			}
		}

		if ( $wp_filesystem->put_contents( $css_file, $css, FS_CHMOD_FILE ) ) {
			return $css_url;
		}

		return $src;
	}

	/**
	 * AJAX handler: Purge cached local Google Fonts files.
	 *
	 * @return void
	 */
	public function ajax_purge_fonts() {
		check_ajax_referer( 'wpfh_ss_ajax', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'forgehub-speed-sweep' ) ), 403 );
		}

		$dir     = self::get_font_cache_dir();
		$removed = 0;

		if ( is_dir( $dir['path'] ) ) {
			$files = glob( $dir['path'] . '/*' );
			if ( is_array( $files ) ) {
				foreach ( $files as $file ) {
					if ( is_file( $file ) ) {
						wp_delete_file( $file );
						++$removed;
					}
				}
			}
		}

		wp_send_json_success(
			array(
				'removed' => $removed,
				/* translators: %d: number of deleted cached font files. */
				'message' => sprintf( __( 'Purged %d cached local font files.', 'forgehub-speed-sweep' ), $removed ),
			)
		);
	}

	/**
	 * Return flattened list of scheduled WP-Cron events.
	 *
	 * @param int $limit Maximum events to return.
	 * @return array
	 */
	public static function get_cron_events( $limit = 20 ) {
		$crons  = _get_cron_array();
		$events = array();

		if ( ! is_array( $crons ) ) {
			return $events;
		}

		$now = time();
		foreach ( $crons as $timestamp => $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( $hooks as $hook => $keys ) {
				foreach ( $keys as $sig => $data ) {
					$events[] = array(
						'hook'      => (string) $hook,
						'sig'       => (string) $sig,
						'timestamp' => (int) $timestamp,
						'schedule'  => ! empty( $data['schedule'] ) ? (string) $data['schedule'] : 'once',
						'overdue'   => ( (int) $timestamp < $now ),
						'next_run'  => gmdate( 'Y-m-d H:i:s', (int) $timestamp ) . ' UTC',
						'protected' => in_array( (string) $hook, self::$protected_cron_hooks, true ),
					);
					if ( count( $events ) >= $limit ) {
						return $events;
					}
				}
			}
		}

		return $events;
	}

	/**
	 * AJAX handler: Run or delete a WP-Cron event.
	 *
	 * @return void
	 */
	public function ajax_cron_action() {
		check_ajax_referer( 'wpfh_ss_ajax', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'forgehub-speed-sweep' ) ), 403 );
		}

		$op        = isset( $_POST['cron_op'] ) ? sanitize_key( wp_unslash( $_POST['cron_op'] ) ) : '';
		$hook      = isset( $_POST['hook'] ) ? sanitize_text_field( wp_unslash( $_POST['hook'] ) ) : '';
		$sig       = isset( $_POST['sig'] ) ? sanitize_text_field( wp_unslash( $_POST['sig'] ) ) : '';
		$timestamp = isset( $_POST['timestamp'] ) ? (int) $_POST['timestamp'] : 0;

		if ( '' === $hook || ! in_array( $op, array( 'run', 'delete' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid cron action parameters.', 'forgehub-speed-sweep' ) ), 400 );
		}

		$crons = _get_cron_array();
		$args  = array();
		if ( is_array( $crons ) && isset( $crons[ $timestamp ][ $hook ][ $sig ]['args'] ) ) {
			$args = (array) $crons[ $timestamp ][ $hook ][ $sig ]['args'];
		}

		if ( 'run' === $op ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
			do_action_ref_array( $hook, $args );
			wp_send_json_success(
				array(
					'op'      => 'run',
					/* translators: %s: WP-Cron hook name. */
					'message' => sprintf( __( 'Executed cron hook "%s" immediately.', 'forgehub-speed-sweep' ), $hook ),
				)
			);
		}

		if ( in_array( $hook, self::$protected_cron_hooks, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Core WordPress cron hooks cannot be deleted.', 'forgehub-speed-sweep' ) ), 400 );
		}

		wp_unschedule_event( $timestamp, $hook, $args );
		wp_send_json_success(
			array(
				'op'      => 'delete',
				/* translators: %s: WP-Cron hook name. */
				'message' => sprintf( __( 'Unscheduled cron event "%s".', 'forgehub-speed-sweep' ), $hook ),
			)
		);
	}
}
