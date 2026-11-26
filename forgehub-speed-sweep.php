<?php
/**
 * Plugin Name:       ForgeHub Speed & DB Sweep
 * Plugin URI:        https://wpforgehub.com/product/speed-sweep/
 * Description:       Clean database bloat, limit post revisions, disable unused frontend scripts, inspect autoloaded options, and self-host Google Fonts locally.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WPForgeHub
 * Author URI:        https://wpforgehub.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       forgehub-speed-sweep
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPFH_SS_VERSION', '1.0.0' );
define( 'WPFH_SS_FILE', __FILE__ );
define( 'WPFH_SS_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPFH_SS_URL', plugin_dir_url( __FILE__ ) );

// <wpfh-pro-only>
/**
 * Freemius SDK helper wrapper (included only in the Pro build).
 *
 * @return object
 */
if ( ! function_exists( 'wpfh_ss_fs' ) ) {
	function wpfh_ss_fs() {
		global $wpfh_ss_fs;

		if ( ! isset( $wpfh_ss_fs ) ) {
			$fs_config = apply_filters(
				'wpfh_ss_fs_config',
				array(
					'id'         => get_option( 'wpfh_ss_fs_id', '' ),
					'public_key' => get_option( 'wpfh_ss_fs_public_key', '' ),
				)
			);
			$force_pro = defined( 'WPFH_SS_FORCE_PRO' ) && WPFH_SS_FORCE_PRO;
			$fs_path   = WPFH_SS_PATH . 'freemius/start.php';

			if ( ! $force_pro && ! empty( $fs_config['id'] ) && ! empty( $fs_config['public_key'] ) && file_exists( $fs_path ) ) {
				require_once $fs_path;
				$wpfh_ss_fs = fs_dynamic_init(
					array(
						'id'             => (string) $fs_config['id'],
						'slug'           => 'forgehub-speed-sweep',
						'type'           => 'plugin',
						'public_key'     => (string) $fs_config['public_key'],
						'is_premium'     => false,
						'has_addons'     => false,
						'has_paid_plans' => true,
						'menu'           => array(
							'slug'       => 'forgehub-speed-sweep',
							'first-path' => 'options-general.php?page=forgehub-speed-sweep',
							'parent'     => array(
								'slug' => 'options-general.php',
							),
						),
					)
				);
				$wpfh_ss_fs->add_action( 'after_uninstall', 'wpfh_ss_uninstall_cleanup' );
			} else {
				$wpfh_ss_fs = new class( $force_pro ) {
					private $force_pro;

					public function __construct( $force_pro = false ) {
						$this->force_pro = (bool) $force_pro;
					}

					public function can_use_premium_code() {
						if ( $this->force_pro ) {
							return true;
						}
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_can_use_premium_code__forgehub-speed-sweep', false );
					}

					public function is__premium_only() {
						return $this->can_use_premium_code();
					}

					public function is_plan( $plan ) {
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_is_plan__forgehub-speed-sweep', false, $plan );
					}

					public function get_upgrade_url() {
						return 'https://wpforgehub.com/product/speed-sweep/#pricing';
					}
				};
			}
		}

		return $wpfh_ss_fs;
	}

	wpfh_ss_fs();
}

/**
 * Cleanup plugin data on uninstall (Pro build via after_uninstall hook).
 *
 * @return void
 */
function wpfh_ss_uninstall_cleanup() {
	delete_option( 'wpfh_ss_settings' );
	delete_option( 'wpfh_ss_pro_settings' );
	delete_option( 'wpfh_ss_last_sweep_log' );
	wp_clear_scheduled_hook( 'wpfh_ss_scheduled_sweep' );
}
// </wpfh-pro-only>

/**
 * Return the canonical upgrade URL.
 *
 * @return string
 */
function wpfh_ss_get_upgrade_url() {
	$url = 'https://wpforgehub.com/product/speed-sweep/#pricing';
	// <wpfh-pro-only>
	if ( function_exists( 'wpfh_ss_fs' ) ) {
		$url = wpfh_ss_fs()->get_upgrade_url();
	}
	// </wpfh-pro-only>
	return $url;
}

/**
 * Check whether Pro features are available and licensed.
 *
 * @return bool
 */
function wpfh_ss_is_pro() {
	$is_pro = false;
	// <wpfh-pro-only>
	$is_pro = file_exists( WPFH_SS_PATH . 'includes/pro/class-wpfh-ss-pro.php' )
		&& function_exists( 'wpfh_ss_fs' )
		&& wpfh_ss_fs()->can_use_premium_code();
	// </wpfh-pro-only>
	return $is_pro;
}

/**
 * Main Plugin Bootstrap Class.
 */
final class WPFH_SS_Speed_Sweep {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_SS_Speed_Sweep|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_SS_Speed_Sweep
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
		add_action( 'plugins_loaded', array( $this, 'init' ), 10 );
		add_filter( 'plugin_action_links_' . plugin_basename( WPFH_SS_FILE ), array( $this, 'action_links' ) );
		register_deactivation_hook( WPFH_SS_FILE, array( $this, 'on_deactivate' ) );
	}

	/**
	 * Initialize plugin modules.
	 *
	 * @return void
	 */
	public function init() {
		require_once WPFH_SS_PATH . 'includes/class-wpfh-ss-settings.php';
		require_once WPFH_SS_PATH . 'includes/class-wpfh-ss-cleaner.php';
		require_once WPFH_SS_PATH . 'includes/class-wpfh-ss-bloat.php';
		require_once WPFH_SS_PATH . 'includes/class-wpfh-ss-admin.php';

		WPFH_SS_Bloat::get_instance();
		WPFH_SS_Admin::get_instance();

		// <wpfh-pro-only>
		if ( wpfh_ss_is_pro() ) {
			$pro_file = WPFH_SS_PATH . 'includes/pro/class-wpfh-ss-pro.php';
			if ( file_exists( $pro_file ) ) {
				require_once $pro_file;
				WPFH_SS_Pro::get_instance();
			}
		}
		// </wpfh-pro-only>
	}

	/**
	 * Clear scheduled hooks on plugin deactivation.
	 *
	 * @return void
	 */
	public function on_deactivate() {
		wp_clear_scheduled_hook( 'wpfh_ss_scheduled_sweep' );
	}

	/**
	 * Add Settings link to the Plugins screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$settings_url = admin_url( 'options-general.php?page=forgehub-speed-sweep' );
		$custom_links = array(
			'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'forgehub-speed-sweep' ) . '</a>',
		);

		if ( ! wpfh_ss_is_pro() ) {
			$custom_links[] = '<a href="' . esc_url( wpfh_ss_get_upgrade_url() ) . '" target="_blank" rel="noopener noreferrer" style="color:#047857;font-weight:600;">' . esc_html__( 'Upgrade to Pro', 'forgehub-speed-sweep' ) . '</a>';
		}

		return array_merge( $custom_links, $links );
	}
}

WPFH_SS_Speed_Sweep::get_instance();
