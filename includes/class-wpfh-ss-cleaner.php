<?php
/**
 * Database inspection and cleanup engine for ForgeHub Speed & DB Sweep.
 *
 * @package ForgeHub_Speed_Sweep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_SS_Cleaner
 */
final class WPFH_SS_Cleaner {

	/**
	 * Return live counts of cleanable database items and autoload total size.
	 *
	 * @return array
	 */
	public static function get_stats() {
		global $wpdb;

		$now = time();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$revisions = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = %s", 'revision' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$auto_drafts = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_status = %s", 'auto-draft' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$trashed_posts = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_status = %s", 'trash' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$spam_comments = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(comment_ID) FROM {$wpdb->comments} WHERE comment_approved IN (%s, %s)",
				'spam',
				'trash'
			)
		);

		$transient_like      = $wpdb->esc_like( '_transient_timeout_' ) . '%';
		$site_transient_like = $wpdb->esc_like( '_site_transient_timeout_' ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$expired_transients = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(option_id) FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND CAST(option_value AS UNSIGNED) < %d",
				$transient_like,
				$site_transient_like,
				$now
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$orphaned_postmeta = (int) $wpdb->get_var(
			"SELECT COUNT(pm.meta_id) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$autoload_bytes = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN (%s, %s, %s, %s)",
				'yes',
				'on',
				'auto',
				'auto-on'
			)
		);

		$autoload_kb = round( $autoload_bytes / 1024, 1 );
		$status      = 'ok';
		if ( $autoload_kb >= 800 ) {
			$status = 'error';
		} elseif ( $autoload_kb >= 500 ) {
			$status = 'warn';
		}

		return array(
			'revisions'          => $revisions,
			'auto_drafts'        => $auto_drafts,
			'trashed_posts'      => $trashed_posts,
			'spam_comments'      => $spam_comments,
			'expired_transients' => $expired_transients,
			'orphaned_postmeta'  => $orphaned_postmeta,
			'total_cleanable'    => $revisions + $auto_drafts + $trashed_posts + $spam_comments + $expired_transients + $orphaned_postmeta,
			'autoload_bytes'     => $autoload_bytes,
			'autoload_kb'        => $autoload_kb,
			'autoload_status'    => $status,
		);
	}

	/**
	 * Run selected database cleanup tasks safely.
	 *
	 * @param array $tasks List of task keys to run.
	 * @return array Cleanup summary per task and total rows removed.
	 */
	public static function run_sweep( $tasks ) {
		if ( ! is_array( $tasks ) ) {
			return array(
				'total'   => 0,
				'details' => array(),
			);
		}

		$details = array();
		$total   = 0;

		foreach ( $tasks as $task ) {
			$key     = sanitize_key( $task );
			$removed = 0;

			switch ( $key ) {
				case 'revisions':
					$removed = self::clean_posts_by_query( 'post_type', 'revision' );
					break;
				case 'auto_drafts':
					$removed = self::clean_posts_by_query( 'post_status', 'auto-draft' );
					break;
				case 'trashed_posts':
					$removed = self::clean_posts_by_query( 'post_status', 'trash' );
					break;
				case 'spam_comments':
					$removed = self::clean_spam_and_trashed_comments();
					break;
				case 'expired_transients':
					$removed = self::clean_expired_transients();
					break;
				case 'orphaned_postmeta':
					$removed = self::clean_orphaned_postmeta();
					break;
				default:
					continue 2;
			}

			$details[ $key ] = $removed;
			$total          += $removed;
		}

		update_option(
			'wpfh_ss_last_sweep_log',
			array(
				'timestamp' => current_time( 'mysql' ),
				'total'     => $total,
				'details'   => $details,
			),
			false
		);

		return array(
			'total'   => $total,
			'details' => $details,
		);
	}

	/**
	 * Permanently delete matching posts in safe batches using WordPress API.
	 *
	 * @param string $column Column name ('post_type' or 'post_status').
	 * @param string $value  Column value.
	 * @return int Number of deleted posts.
	 */
	private static function clean_posts_by_query( $column, $value ) {
		global $wpdb;

		if ( 'post_type' === $column ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = $wpdb->get_col(
				$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 500", $value )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = $wpdb->get_col(
				$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = %s LIMIT 500", $value )
			);
		}

		$deleted = 0;
		foreach ( $ids as $post_id ) {
			if ( wp_delete_post( (int) $post_id, true ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Permanently delete spam and trashed comments.
	 *
	 * @return int Number of deleted comments.
	 */
	private static function clean_spam_and_trashed_comments() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved IN (%s, %s) LIMIT 500",
				'spam',
				'trash'
			)
		);

		$deleted = 0;
		foreach ( $ids as $comment_id ) {
			if ( wp_delete_comment( (int) $comment_id, true ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Purge expired transients and their timeout rows.
	 *
	 * @return int Number of expired transients removed.
	 */
	private static function clean_expired_transients() {
		global $wpdb;

		$now                 = time();
		$transient_like      = $wpdb->esc_like( '_transient_timeout_' ) . '%';
		$site_transient_like = $wpdb->esc_like( '_site_transient_timeout_' ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$timeout_names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND CAST(option_value AS UNSIGNED) < %d LIMIT 500",
				$transient_like,
				$site_transient_like,
				$now
			)
		);

		$deleted = 0;
		foreach ( $timeout_names as $timeout_name ) {
			if ( 0 === strpos( $timeout_name, '_site_transient_timeout_' ) ) {
				$key = substr( $timeout_name, strlen( '_site_transient_timeout_' ) );
				if ( delete_site_transient( $key ) ) {
					++$deleted;
				}
			} elseif ( 0 === strpos( $timeout_name, '_transient_timeout_' ) ) {
				$key = substr( $timeout_name, strlen( '_transient_timeout_' ) );
				if ( delete_transient( $key ) ) {
					++$deleted;
				}
			}
		}

		return $deleted;
	}

	/**
	 * Remove orphaned postmeta rows whose parent post no longer exists.
	 *
	 * @return int Number of deleted rows.
	 */
	private static function clean_orphaned_postmeta() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$meta_ids = $wpdb->get_col(
			"SELECT pm.meta_id FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL LIMIT 500"
		);

		if ( empty( $meta_ids ) ) {
			return 0;
		}

		$deleted = 0;
		foreach ( $meta_ids as $meta_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$res = $wpdb->delete( $wpdb->postmeta, array( 'meta_id' => (int) $meta_id ), array( '%d' ) );
			if ( $res ) {
				++$deleted;
			}
		}

		return $deleted;
	}
}
