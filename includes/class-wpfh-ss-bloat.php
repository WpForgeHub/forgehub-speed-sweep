<?php
/**
 * Frontend bloat removal, revision limits, and Heartbeat API controls.
 *
 * @package ForgeHub_Speed_Sweep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_SS_Bloat
 */
final class WPFH_SS_Bloat {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_SS_Bloat|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_SS_Bloat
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
		$settings = WPFH_SS_Settings::get();

		if ( ! empty( $settings['disable_emojis'] ) ) {
			add_action( 'init', array( $this, 'disable_emojis' ) );
		}

		if ( ! empty( $settings['disable_embeds'] ) ) {
			add_action( 'init', array( $this, 'disable_embeds' ), 9999 );
		}

		if ( ! empty( $settings['remove_rsd_wlw_shortlink'] ) ) {
			remove_action( 'wp_head', 'rsd_link' );
			remove_action( 'wp_head', 'wlwmanifest_link' );
			remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		}

		if ( ! empty( $settings['remove_generator'] ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
		}

		if ( ! empty( $settings['disable_dashicons_guest'] ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'disable_dashicons_for_guests' ), 100 );
		}

		if ( ! empty( $settings['remove_query_strings'] ) && ! is_admin() ) {
			add_filter( 'style_loader_src', array( $this, 'strip_ver_query_arg' ), 15 );
			add_filter( 'script_loader_src', array( $this, 'strip_ver_query_arg' ), 15 );
		}

		if ( ! empty( $settings['disable_self_pingbacks'] ) ) {
			add_action( 'pre_ping', array( $this, 'disable_self_pingbacks' ) );
		}

		if ( isset( $settings['revision_limit'] ) && (int) $settings['revision_limit'] >= 0 ) {
			add_filter( 'wp_revisions_to_keep', array( $this, 'filter_revisions_to_keep' ), 10, 2 );
		}

		add_action( 'init', array( $this, 'control_heartbeat_scripts' ), 1 );
		add_filter( 'heartbeat_settings', array( $this, 'filter_heartbeat_settings' ) );
	}

	/**
	 * Disable emoji scripts and styles.
	 *
	 * @return void
	 */
	public function disable_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'emoji_svg_url', '__return_false' );
		add_filter( 'tiny_mce_plugins', array( $this, 'disable_emojis_tinymce' ) );
	}

	/**
	 * Remove wpemoji from TinyMCE plugins.
	 *
	 * @param array $plugins TinyMCE plugins.
	 * @return array
	 */
	public function disable_emojis_tinymce( $plugins ) {
		if ( is_array( $plugins ) ) {
			return array_diff( $plugins, array( 'wpemoji' ) );
		}
		return array();
	}

	/**
	 * Disable oEmbed discovery links and JS.
	 *
	 * @return void
	 */
	public function disable_embeds() {
		remove_action( 'rest_api_init', 'wp_oembed_register_route' );
		add_filter( 'embed_oembed_discover', '__return_false' );
		remove_filter( 'oembed_dataparse', 'wp_filter_oembed_result', 10 );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
	}

	/**
	 * Dequeue Dashicons stylesheet for logged-out frontend visitors.
	 *
	 * @return void
	 */
	public function disable_dashicons_for_guests() {
		if ( ! is_user_logged_in() ) {
			wp_deregister_style( 'dashicons' );
		}
	}

	/**
	 * Strip ?ver= query parameter from static asset URLs.
	 *
	 * @param string $src Asset URL.
	 * @return string
	 */
	public function strip_ver_query_arg( $src ) {
		if ( is_string( $src ) && false !== strpos( $src, 'ver=' ) ) {
			$src = remove_query_arg( 'ver', $src );
		}
		return $src;
	}

	/**
	 * Prevent self-pingbacks to the same site URL.
	 *
	 * @param array $links Links to ping.
	 * @return void
	 */
	public function disable_self_pingbacks( &$links ) {
		$home = home_url();
		foreach ( $links as $index => $link ) {
			if ( 0 === strpos( $link, $home ) ) {
				unset( $links[ $index ] );
			}
		}
	}

	/**
	 * Limit post revisions per post.
	 *
	 * @param int     $num  Number of revisions to keep.
	 * @param WP_Post $post Post object.
	 * @return int
	 */
	public function filter_revisions_to_keep( $num, $post ) {
		$settings = WPFH_SS_Settings::get();
		if ( isset( $settings['revision_limit'] ) && (int) $settings['revision_limit'] >= 0 ) {
			return (int) $settings['revision_limit'];
		}
		return $num;
	}

	/**
	 * Deregister Heartbeat script where disabled.
	 *
	 * @return void
	 */
	public function control_heartbeat_scripts() {
		$settings = WPFH_SS_Settings::get();

		if ( ! is_admin() ) {
			if ( 'disable' === $settings['heartbeat_frontend'] ) {
				wp_deregister_script( 'heartbeat' );
			}
			return;
		}

		global $pagenow;
		$is_editor = in_array( $pagenow, array( 'post.php', 'post-new.php' ), true );

		if ( $is_editor ) {
			if ( wpfh_ss_is_pro() ) {
				$pro = WPFH_SS_Settings::get_pro();
				if ( 'disable' === $pro['heartbeat_editor'] ) {
					wp_deregister_script( 'heartbeat' );
				}
			}
		} elseif ( 'disable' === $settings['heartbeat_admin'] ) {
			wp_deregister_script( 'heartbeat' );
		}
	}

	/**
	 * Adjust Heartbeat polling interval when slowed.
	 *
	 * @param array $hb_settings Heartbeat settings.
	 * @return array
	 */
	public function filter_heartbeat_settings( $hb_settings ) {
		$settings = WPFH_SS_Settings::get();
		$interval = 60;

		if ( wpfh_ss_is_pro() ) {
			$pro      = WPFH_SS_Settings::get_pro();
			$interval = max( 15, (int) $pro['heartbeat_interval'] );
		}

		if ( ! is_admin() && 'slow' === $settings['heartbeat_frontend'] ) {
			$hb_settings['interval'] = $interval;
			return $hb_settings;
		}

		if ( is_admin() ) {
			global $pagenow;
			$is_editor = in_array( $pagenow, array( 'post.php', 'post-new.php' ), true );
			if ( $is_editor && wpfh_ss_is_pro() ) {
				$pro = WPFH_SS_Settings::get_pro();
				if ( 'slow' === $pro['heartbeat_editor'] ) {
					$hb_settings['interval'] = $interval;
				}
			} elseif ( ! $is_editor && 'slow' === $settings['heartbeat_admin'] ) {
				$hb_settings['interval'] = $interval;
			}
		}

		return $hb_settings;
	}
}
