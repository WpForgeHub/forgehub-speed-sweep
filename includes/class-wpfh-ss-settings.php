<?php
/**
 * Settings schema and sanitization for ForgeHub Speed & DB Sweep.
 *
 * @package ForgeHub_Speed_Sweep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_SS_Settings
 */
final class WPFH_SS_Settings {

	/**
	 * Option name for core settings.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'wpfh_ss_settings';

	/**
	 * Option name for Pro settings.
	 *
	 * @var string
	 */
	const PRO_OPTION_KEY = 'wpfh_ss_pro_settings';

	/**
	 * Return default Free settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'disable_emojis'          => false,
			'disable_embeds'          => false,
			'remove_rsd_wlw_shortlink'=> false,
			'remove_generator'        => false,
			'disable_dashicons_guest' => false,
			'remove_query_strings'    => false,
			'disable_self_pingbacks'  => true,
			'revision_limit'          => -1,
			'heartbeat_frontend'      => 'default',
			'heartbeat_admin'         => 'default',
		);
	}

	/**
	 * Return default Pro settings.
	 *
	 * @return array
	 */
	public static function pro_defaults() {
		return array(
			'enable_local_google_fonts' => false,
			'heartbeat_editor'          => 'default',
			'heartbeat_interval'        => 60,
			'scheduled_sweep_freq'      => 'off',
			'scheduled_sweep_tasks'     => array( 'revisions', 'auto_drafts', 'expired_transients' ),
		);
	}

	/**
	 * Get merged Free settings.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Get merged Pro settings.
	 *
	 * @return array
	 */
	public static function get_pro() {
		$saved = get_option( self::PRO_OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::pro_defaults() );
	}

	/**
	 * Sanitize Free settings.
	 *
	 * @param array $raw Raw submitted input.
	 * @return array
	 */
	public static function sanitize( $raw ) {
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		$allowed_revisions = array( -1, 0, 3, 5, 10, 20 );
		$rev               = isset( $raw['revision_limit'] ) ? (int) $raw['revision_limit'] : -1;
		if ( ! in_array( $rev, $allowed_revisions, true ) ) {
			$rev = -1;
		}

		$allowed_hb_front = array( 'default', 'slow', 'disable' );
		$hb_front         = isset( $raw['heartbeat_frontend'] ) ? sanitize_key( $raw['heartbeat_frontend'] ) : 'default';
		if ( ! in_array( $hb_front, $allowed_hb_front, true ) ) {
			$hb_front = 'default';
		}

		$allowed_hb_admin = array( 'default', 'slow', 'disable' );
		$hb_admin         = isset( $raw['heartbeat_admin'] ) ? sanitize_key( $raw['heartbeat_admin'] ) : 'default';
		if ( ! in_array( $hb_admin, $allowed_hb_admin, true ) ) {
			$hb_admin = 'default';
		}

		return array(
			'disable_emojis'           => ! empty( $raw['disable_emojis'] ),
			'disable_embeds'           => ! empty( $raw['disable_embeds'] ),
			'remove_rsd_wlw_shortlink' => ! empty( $raw['remove_rsd_wlw_shortlink'] ),
			'remove_generator'         => ! empty( $raw['remove_generator'] ),
			'disable_dashicons_guest'  => ! empty( $raw['disable_dashicons_guest'] ),
			'remove_query_strings'     => ! empty( $raw['remove_query_strings'] ),
			'disable_self_pingbacks'   => ! empty( $raw['disable_self_pingbacks'] ),
			'revision_limit'           => $rev,
			'heartbeat_frontend'       => $hb_front,
			'heartbeat_admin'          => $hb_admin,
		);
	}

	/**
	 * Sanitize Pro settings.
	 *
	 * @param array $raw Raw submitted input.
	 * @return array
	 */
	public static function sanitize_pro( $raw ) {
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		$allowed_hb = array( 'default', 'slow', 'disable' );
		$hb_editor  = isset( $raw['heartbeat_editor'] ) ? sanitize_key( $raw['heartbeat_editor'] ) : 'default';
		if ( ! in_array( $hb_editor, $allowed_hb, true ) ) {
			$hb_editor = 'default';
		}

		$allowed_intervals = array( 15, 30, 60, 120 );
		$interval          = isset( $raw['heartbeat_interval'] ) ? (int) $raw['heartbeat_interval'] : 60;
		if ( ! in_array( $interval, $allowed_intervals, true ) ) {
			$interval = 60;
		}

		$allowed_freq = array( 'off', 'weekly', 'monthly' );
		$freq         = isset( $raw['scheduled_sweep_freq'] ) ? sanitize_key( $raw['scheduled_sweep_freq'] ) : 'off';
		if ( ! in_array( $freq, $allowed_freq, true ) ) {
			$freq = 'off';
		}

		$allowed_tasks = array( 'revisions', 'auto_drafts', 'trashed_posts', 'spam_comments', 'expired_transients', 'orphaned_postmeta' );
		$tasks         = array();
		if ( ! empty( $raw['scheduled_sweep_tasks'] ) && is_array( $raw['scheduled_sweep_tasks'] ) ) {
			foreach ( $raw['scheduled_sweep_tasks'] as $task ) {
				$clean_task = sanitize_key( $task );
				if ( in_array( $clean_task, $allowed_tasks, true ) ) {
					$tasks[] = $clean_task;
				}
			}
		}

		return array(
			'enable_local_google_fonts' => ! empty( $raw['enable_local_google_fonts'] ),
			'heartbeat_editor'          => $hb_editor,
			'heartbeat_interval'        => $interval,
			'scheduled_sweep_freq'      => $freq,
			'scheduled_sweep_tasks'     => array_values( array_unique( $tasks ) ),
		);
	}
}
