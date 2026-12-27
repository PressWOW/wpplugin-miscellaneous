<?php
/**
 * Uninstall handler for PressWOW Miscellaneous.
 *
 * Removes all plugin-owned options, transients, custom post type entries,
 * plugin-owned post meta, and scheduled cron hooks across single-site and
 * Multisite installations.
 *
 * @package PressWOW\Miscellaneous
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! function_exists( 'pwmisc_uninstall_site' ) ) {
	/**
	 * Remove all PressWOW Miscellaneous data for the current site.
	 *
	 * @return void
	 */
	function pwmisc_uninstall_site(): void {
		$cron_hooks = array(
			'pwmisc_auto_update_run',
			'pwmisc_check_depublications',
			'pwmisc_exchange_smtp_send_email',
			'pwmisc_exchange_smtp_cleanup_logs',
		);

		foreach ( $cron_hooks as $cron_hook ) {
			wp_unschedule_hook( $cron_hook );
		}

		$post_types = array(
			'pwmisc_email_log',
			'pwmisc_popup',
			'pwmisc_reuse_block',
		);

		foreach ( $post_types as $post_type ) {
			do {
				$post_ids = get_posts(
					array(
						'post_type'              => $post_type,
						'post_status'            => 'any',
						'posts_per_page'         => 100,
						'no_found_rows'          => true,
						'fields'                 => 'ids',
						'update_post_meta_cache' => false,
						'update_post_term_cache' => false,
						'suppress_filters'       => true,
					)
				);

				$batch_count      = count( $post_ids );
				$deleted_in_batch = 0;

				foreach ( $post_ids as $post_id ) {
					if ( wp_delete_post( (int) $post_id, true ) instanceof WP_Post ) {
						++$deleted_in_batch;
					}
				}
			} while ( 100 === $batch_count && $deleted_in_batch > 0 );
		}

		$wpdb = $GLOBALS['wpdb'] ?? null;

		if ( $wpdb instanceof \wpdb ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Enumerate plugin-owned meta keys once during uninstall.
			$meta_keys = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
					$wpdb->esc_like( '_pwmisc_' ) . '%'
				)
			);

			if ( is_array( $meta_keys ) ) {
				foreach ( $meta_keys as $meta_key ) {
					if ( is_string( $meta_key ) && '' !== $meta_key ) {
						delete_post_meta_by_key( $meta_key );
					}
				}
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Enumerate plugin-owned options and transients once during uninstall.
			$option_names = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
					$wpdb->esc_like( 'pwmisc_' ) . '%',
					$wpdb->esc_like( '_transient_pwmisc_' ) . '%',
					$wpdb->esc_like( '_transient_timeout_pwmisc_' ) . '%'
				)
			);

			if ( is_array( $option_names ) ) {
				foreach ( $option_names as $option_name ) {
					if ( is_string( $option_name ) && '' !== $option_name ) {
						delete_option( $option_name );
					}
				}
			}
		}

		wp_cache_delete( 'published_version', 'pwmisc_popup' );
		flush_rewrite_rules();
	}
}

if ( is_multisite() ) {
	$pwmisc_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	if ( is_array( $pwmisc_site_ids ) ) {
		foreach ( $pwmisc_site_ids as $pwmisc_site_id ) {
			switch_to_blog( (int) $pwmisc_site_id );
			try {
				pwmisc_uninstall_site();
			} finally {
				restore_current_blog();
			}
		}
	}
} else {
	pwmisc_uninstall_site();
}
