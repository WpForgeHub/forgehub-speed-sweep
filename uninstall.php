<?php
/**
 * Uninstall cleanup for ForgeHub Speed & DB Sweep (Free build).
 *
 * @package ForgeHub_Speed_Sweep
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpfh_ss_settings' );
delete_option( 'wpfh_ss_pro_settings' );
delete_option( 'wpfh_ss_last_sweep_log' );
wp_clear_scheduled_hook( 'wpfh_ss_scheduled_sweep' );
