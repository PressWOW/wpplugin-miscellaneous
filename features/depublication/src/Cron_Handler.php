<?php
/**
 * Cron handler for post depublication.
 *
 * Uses an on-demand 1-minute recurring cron event while published or scheduled
 * posts have depublication dates, unscheduling automatically when none remain.
 *
 * @package PressWOW\Miscellaneous\Features\Depublication
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\Depublication;

/**
 * Handles scheduled depublication of posts.
 */
class Cron_Handler {

	/**
	 * Feature slug.
	 */
	public const FEATURE_SLUG = 'depublication';

	/**
	 * The cron hook name.
	 */
	public const HOOK = 'pwmisc_check_depublications';

	/**
	 * Custom cron schedule interval name.
	 */
	public const SCHEDULE = 'pwmisc_every_minute';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Depublication needs minute-level precision for scheduled content changes.
		add_filter( 'cron_schedules', array( self::class, 'register_schedule' ) );
		add_action( self::HOOK, array( $this, 'process_depublications' ) );
		add_action( 'transition_post_status', array( $this, 'handle_post_status_transition' ), 10, 3 );
		add_action( 'pwmisc_feature_deactivated', array( $this, 'handle_deactivation' ) );
	}

	/**
	 * Register the one-minute cron schedule when missing.
	 *
	 * @param mixed $schedules Existing schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_schedule( mixed $schedules ): array {
		$schedules = is_array( $schedules ) ? $schedules : array();

		if ( ! isset( $schedules[ self::SCHEDULE ] ) ) {
			$schedules[ self::SCHEDULE ] = array(
				// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Depublication needs minute-level precision for scheduled content changes.
				'interval' => 60,
				'display'  => __( 'Every minute', 'presswow-miscellaneous' ),
			);
		}

		return $schedules;
	}

	/**
	 * Sync the recurring cron event when a post changes status.
	 *
	 * @param mixed $new_status New post status.
	 * @param mixed $old_status Previous post status.
	 * @param mixed $post       Post object.
	 * @return void
	 */
	public function handle_post_status_transition( mixed $new_status, mixed $old_status, mixed $post ): void {
		if ( ! $post instanceof \WP_Post || ! Meta_Handler::is_supported_post_type( $post->post_type ) ) {
			return;
		}

		if ( in_array( $new_status, array( 'publish', 'future' ), true ) ) {
			$date = Meta_Handler::get_depublication_date( $post->ID );
			if ( '' !== $date ) {
				self::schedule( $post->ID, $date );
			}
			return;
		}

		if ( in_array( $old_status, array( 'publish', 'future' ), true ) ) {
			self::maybe_unschedule();
		}
	}

	/**
	 * Unschedule the depublication cron hook when the feature is deactivated.
	 *
	 * @param mixed $slug Deactivated feature slug.
	 * @return void
	 */
	public function handle_deactivation( mixed $slug ): void {
		if ( self::FEATURE_SLUG === $slug ) {
			wp_unschedule_hook( self::HOOK );
		}
	}

	/**
	 * Process all posts due for depublication.
	 *
	 * @return void
	 */
	public function process_depublications(): void {
		$due_ids = self::query_post_ids(
			array(
				'key'     => Meta_Handler::META_KEY,
				'value'   => array( '0000-01-01T00:00:00', current_time( 'Y-m-d\TH:i:s' ) ),
				'compare' => 'BETWEEN',
				'type'    => 'CHAR',
			),
			50
		);

		foreach ( $due_ids as $post_id ) {
			self::execute_depublish( $post_id );
		}

		self::maybe_unschedule();
	}

	/**
	 * Schedule the recurring depublication check when an active post has a date.
	 *
	 * @param int    $post_id The post ID.
	 * @param string $date    The depublication date.
	 * @return void
	 */
	public static function schedule( int $post_id, string $date ): void {
		if ( '' === trim( $date ) ) {
			self::clear( $post_id );
			return;
		}

		if ( ! in_array( get_post_status( $post_id ), array( 'publish', 'future' ), true ) ) {
			return;
		}

		if ( ! isset( wp_get_schedules()[ self::SCHEDULE ] ) ) {
			$callback = array( self::class, 'register_schedule' );
			if ( false === has_filter( 'cron_schedules', $callback ) ) {
				// phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Uses static register_schedule() which defines the 60s interval above.
				add_filter( 'cron_schedules', $callback );
			}
		}

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), self::SCHEDULE, self::HOOK );
		}
	}

	/**
	 * Clear scheduled depublication cron if no active posts still need it.
	 *
	 * @param int $post_id The post ID.
	 * @return void
	 */
	public static function clear( int $post_id ): void {
		unset( $post_id );
		self::maybe_unschedule();
	}

	/**
	 * Check whether any published or scheduled post still has a depublication date.
	 *
	 * @return bool
	 */
	public static function has_scheduled_depublications(): bool {
		return array() !== self::query_post_ids(
			array(
				'key'     => Meta_Handler::META_KEY,
				'value'   => '',
				'compare' => '!=',
			),
			1
		);
	}

	/**
	 * Query published/scheduled post IDs matching a depublication meta clause.
	 *
	 * @param array<string, mixed> $meta_clause Meta query clause.
	 * @param int                  $limit       Maximum rows to fetch.
	 * @return array<int, int>
	 */
	private static function query_post_ids( array $meta_clause, int $limit ): array {
		$post_types = Meta_Handler::get_supported_post_types();
		if ( array() === $post_types ) {
			return array();
		}

		$query = new \WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => array( 'publish', 'future' ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded on-demand depublication cron query.
				'meta_query'             => array( $meta_clause ),
				'posts_per_page'         => $limit,
				'no_found_rows'          => true,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return array_map( 'intval', $query->posts );
	}

	/**
	 * Unschedule the recurring depublication check when no active dates remain.
	 *
	 * @return void
	 */
	private static function maybe_unschedule(): void {
		if ( ! self::has_scheduled_depublications() ) {
			wp_unschedule_hook( self::HOOK );
		}
	}

	/**
	 * Execute depublication for a post.
	 *
	 * @param int $post_id The post ID.
	 * @return void
	 */
	private static function execute_depublish( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
			return;
		}

		$statuses      = get_post_stati( array( 'internal' => false ) );
		$target_status = isset( $statuses['pending'] ) ? 'pending' : 'draft';
		$result        = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => $target_status,
			),
			true
		);

		if ( is_wp_error( $result ) || 0 === $result ) {
			return;
		}

		delete_post_meta( $post_id, Meta_Handler::META_KEY );
		do_action( 'pwmisc_post_depublished', $post_id, $target_status );
	}
}
