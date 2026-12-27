<?php
/**
 * Cron handler for post depublication.
 *
 * Uses a recurring cron event that runs every minute to check for posts
 * whose depublication date has passed, instead of per-post single events
 * (which are unreliable due to WordPress duplicate event prevention).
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
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedule' ) );
		add_action( self::HOOK, array( $this, 'process_depublications' ) );
		add_action( 'transition_post_status', array( $this, 'handle_post_status_transition' ), 10, 3 );
		add_action( 'update_option_pwmisc_active_features', array( $this, 'handle_deactivation' ), 10, 2 );
	}

	/**
	 * Add a one-minute cron schedule.
	 *
	 * @param mixed $schedules Existing schedules.
	 * @return array<string, array<string, mixed>> Modified schedules.
	 */
	public function add_cron_schedule( mixed $schedules ): array {
		return self::register_schedule( $schedules );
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
	 * Ensure the recurring cron event is scheduled.
	 *
	 * @return void
	 */
	public function ensure_scheduled(): void {
		self::ensure_schedule_registered();

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), self::SCHEDULE, self::HOOK );
		}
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
	 * @param mixed $old_value Previous active features list.
	 * @param mixed $new_value Updated active features list.
	 * @return void
	 */
	public function handle_deactivation( mixed $old_value, mixed $new_value = array() ): void {
		if ( ! is_array( $old_value ) || ! is_array( $new_value ) ) {
			return;
		}

		if ( ! in_array( self::FEATURE_SLUG, $old_value, true ) || in_array( self::FEATURE_SLUG, $new_value, true ) ) {
			return;
		}

		wp_unschedule_hook( self::HOOK );
	}

	/**
	 * Process all posts due for depublication.
	 *
	 * Queries posts with a depublication date in the past and transitions them.
	 *
	 * @return void
	 */
	public function process_depublications(): void {
		$post_types = Meta_Handler::get_supported_post_types();

		if ( empty( $post_types ) ) {
			wp_unschedule_hook( self::HOOK );
			return;
		}

		$now = current_time( 'Y-m-d\TH:i:s' );

		$query = new \WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => array( 'publish', 'future' ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Cron worker queries due scheduled depublications in bounded batches.
				'meta_query'             => array(
					array(
						'key'     => Meta_Handler::META_KEY,
						'value'   => array( '0000-01-01T00:00:00', $now ),
						'compare' => 'BETWEEN',
						'type'    => 'CHAR',
					),
				),
				'posts_per_page'         => 50,
				'no_found_rows'          => true,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $query->posts as $post_id ) {
			self::execute_depublish( (int) $post_id );
		}

		self::maybe_unschedule();
	}

	/**
	 * Schedule the recurring depublication check when an active post has a date.
	 *
	 * @param int    $post_id The post ID.
	 * @param string $date    The depublication date.
	 *
	 * @return void
	 */
	public static function schedule( int $post_id, string $date ): void {
		if ( '' === trim( $date ) ) {
			self::clear( $post_id );
			return;
		}

		$status = get_post_status( $post_id );
		if ( ! in_array( $status, array( 'publish', 'future' ), true ) ) {
			return;
		}

		self::ensure_schedule_registered();

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), self::SCHEDULE, self::HOOK );
		}
	}

	/**
	 * Clear scheduled depublication cron if no active posts still need it.
	 *
	 * @param int $post_id The post ID.
	 *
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
		$post_types = Meta_Handler::get_supported_post_types();
		if ( empty( $post_types ) ) {
			return false;
		}

		$query = new \WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => array( 'publish', 'future' ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Checks existence of at least one pending depublication to manage on-demand cron.
				'meta_query'             => array(
					array(
						'key'     => Meta_Handler::META_KEY,
						'value'   => '',
						'compare' => '!=',
					),
				),
				'posts_per_page'         => 1,
				'no_found_rows'          => true,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return ! empty( $query->posts );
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
	 * Ensure the custom one-minute cron schedule is available before scheduling.
	 *
	 * @return void
	 */
	private static function ensure_schedule_registered(): void {
		$schedules = wp_get_schedules();
		if ( isset( $schedules[ self::SCHEDULE ] ) ) {
			return;
		}

		$callback = array( self::class, 'register_schedule' );
		if ( false === has_filter( 'cron_schedules', $callback ) ) {
			// phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Uses static register_schedule() which defines the 60s interval above.
			add_filter( 'cron_schedules', $callback );
		}
	}

	/**
	 * Execute depublication for a post.
	 *
	 * @param int $post_id The post ID.
	 *
	 * @return void
	 */
	private static function execute_depublish( int $post_id ): void {
		$post = get_post( $post_id );

		if ( ! $post instanceof \WP_Post || ( 'publish' !== $post->post_status && 'future' !== $post->post_status ) ) {
			return;
		}

		$statuses      = get_post_stati( array( 'internal' => false ) );
		$target_status = isset( $statuses['pending'] ) ? 'pending' : 'draft';

		$result = wp_update_post(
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
