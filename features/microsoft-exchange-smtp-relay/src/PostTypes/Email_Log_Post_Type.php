<?php
/**
 * Email log custom post type.
 *
 * @package PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\PostTypes;

/**
 * Registers and manages the private email log CPT.
 */
class Email_Log_Post_Type {

	/**
	 * Post type key.
	 */
	public const POST_TYPE = 'pwmisc_email_log';

	/**
	 * Meta prefix.
	 */
	private const META_PREFIX = '_pwmisc_email_';

	/**
	 * Meta keys that store JSON arrays.
	 *
	 * @var array<string>
	 */
	private const ARRAY_META_KEYS = array(
		'to',
		'cc',
		'bcc',
		'reply_to',
		'headers',
		'attachments',
		'embeds',
	);

	/**
	 * Constructor.
	 *
	 * @param int $retention_days Number of days to keep logs.
	 */
	public function __construct(
		private int $retention_days,
	) {}

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register the private email log post type.
	 *
	 * @return void
	 */
	public function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Email Logs', 'presswow-miscellaneous' ),
					'singular_name' => __( 'Email Log', 'presswow-miscellaneous' ),
				),
				'description'         => __( 'Private queued email delivery logs.', 'presswow-miscellaneous' ),
				'public'              => false,
				'hierarchical'        => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_admin_bar'   => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false,
				'query_var'           => false,
				'rewrite'             => false,
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'supports'            => array( 'title', 'editor' ),
				'taxonomies'          => array(),
				'has_archive'         => false,
				'can_export'          => false,
				'delete_with_user'    => false,
			)
		);
	}

	/**
	 * Create a new email log post.
	 *
	 * @param array<string, mixed> $data Email log data.
	 * @return int Post ID, or 0 on failure.
	 */
	public function create_log( array $data ): int {
		$subject = sanitize_text_field( (string) ( $data['subject'] ?? '' ) );
		if ( '' === $subject ) {
			$subject = __( '(no subject)', 'presswow-miscellaneous' );
		}

		$kses_active = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' )
		|| false !== has_filter( 'content_filtered_save_pre', 'wp_filter_post_kses' );

		if ( $kses_active ) {
			kses_remove_filters();
		}

		try {
			$post_id = wp_insert_post(
				array(
					'post_type'    => self::POST_TYPE,
					'post_status'  => 'private',
					'post_title'   => wp_slash( $subject ),
					'post_content' => wp_slash( (string) ( $data['message'] ?? '' ) ),
				),
				true
			);
		} finally {
			if ( $kses_active ) {
				kses_init_filters();
			}
		}

		if ( is_wp_error( $post_id ) ) {
			return 0;
		}

		$meta = array(
			'status'       => $data['status'] ?? 'queued',
			'to'           => $data['to'] ?? array(),
			'cc'           => $data['cc'] ?? array(),
			'bcc'          => $data['bcc'] ?? array(),
			'from_email'   => $data['from_email'] ?? '',
			'from_name'    => $data['from_name'] ?? '',
			'reply_to'     => $data['reply_to'] ?? array(),
			'headers'      => $data['headers'] ?? array(),
			'attachments'  => $data['attachments'] ?? array(),
			'embeds'       => $data['embeds'] ?? array(),
			'content_type' => $data['content_type'] ?? 'text/plain',
			'charset'      => $data['charset'] ?? get_bloginfo( 'charset' ),
			'smtp_host'    => $data['smtp_host'] ?? '',
			'attempts'     => 0,
			'last_error'   => '',
			'queued_at'    => current_time( 'mysql', true ),
			'sent_at'      => '',
			'failed_at'    => '',
		);

		foreach ( $meta as $key => $value ) {
			$this->update_meta( $post_id, $key, $value );
		}

		return $post_id;
	}

	/**
	 * Update log delivery status.
	 *
	 * @param int    $post_id Email log post ID.
	 * @param string $status  New status.
	 * @param string $error   Optional error message.
	 * @return void
	 */
	public function update_status( int $post_id, string $status, string $error = '' ): void {
		$this->update_meta( $post_id, 'status', $status );

		if ( '' !== $error ) {
			$this->update_meta( $post_id, 'last_error', $error );
		}

		if ( 'sent' === $status ) {
			$this->update_meta( $post_id, 'sent_at', current_time( 'mysql', true ) );
			$this->update_meta( $post_id, 'failed_at', '' );
		}

		if ( 'failed' === $status ) {
			$this->update_meta( $post_id, 'failed_at', current_time( 'mysql', true ) );
		}
	}

	/**
	 * Increment the attempts counter.
	 *
	 * @param int $post_id Email log post ID.
	 * @return int Updated attempt count.
	 */
	public function increment_attempts( int $post_id ): int {
		$attempts = absint( $this->get_meta( $post_id, 'attempts', 0 ) ) + 1;
		$this->update_meta( $post_id, 'attempts', $attempts );

		return $attempts;
	}

	/**
	 * Get a stored meta value.
	 *
	 * @param int    $post_id Email log post ID.
	 * @param string $key     Logical meta key without prefix.
	 * @param mixed  $default_value Default value.
	 * @return mixed
	 */
	public function get_meta( int $post_id, string $key, mixed $default_value = null ): mixed {
		$value = get_post_meta( $post_id, self::META_PREFIX . $key, true );

		if ( '' === $value ) {
			return $default_value;
		}

		if ( in_array( $key, self::ARRAY_META_KEYS, true ) ) {
			$decoded = json_decode( (string) $value, true );
			return is_array( $decoded ) ? $decoded : $default_value;
		}

		return $value;
	}

	/**
	 * Atomically claim a queued or retrying log entry for sending.
	 *
	 * @param int $post_id Email log post ID.
	 * @return bool True if this worker claimed the entry, false otherwise.
	 */
	public function claim_for_sending( int $post_id ): bool {
		$wpdb = $GLOBALS['wpdb'] ?? null;
		if ( ! $wpdb instanceof \wpdb ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic conditional state transition to prevent duplicate concurrent deliveries.
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE post_id = %d AND meta_key = %s AND meta_value IN ( %s, %s )",
				'sending',
				$post_id,
				self::META_PREFIX . 'status',
				'queued',
				'retrying'
			)
		);

		if ( ! is_int( $updated ) || $updated < 1 ) {
			return false;
		}

		wp_cache_delete( $post_id, 'post_meta' );

		return true;
	}

	/**
	 * Update one logical meta value.
	 *
	 * @param int    $post_id Email log post ID.
	 * @param string $key     Logical meta key without prefix.
	 * @param mixed  $value   Value to store.
	 * @return void
	 */
	public function update_meta( int $post_id, string $key, mixed $value ): void {
		if ( in_array( $key, self::ARRAY_META_KEYS, true ) ) {
			$encoded = wp_json_encode( is_array( $value ) ? $value : array() );
			$value   = false !== $encoded ? $encoded : '[]';
		}

		update_post_meta( $post_id, self::META_PREFIX . $key, wp_slash( $value ) );
	}

	/**
	 * Delete email logs older than the retention window in bounded batches.
	 *
	 * @param int $batch_size Maximum logs deleted per query batch.
	 * @return void
	 */
	public function cleanup_old_logs( int $batch_size = 100 ): void {
		$batch_size = max( 1, $batch_size );
		$cutoff     = gmdate( 'Y-m-d H:i:s', time() - ( $this->retention_days * DAY_IN_SECONDS ) );

		do {
			$query = new \WP_Query(
				array(
					'post_type'              => self::POST_TYPE,
					'post_status'            => 'private',
					'fields'                 => 'ids',
					'posts_per_page'         => $batch_size,
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'date_query'             => array(
						array(
							'column' => 'post_date_gmt',
							'before' => $cutoff,
						),
					),
				)
			);

			$batch_count      = count( $query->posts );
			$deleted_in_batch = 0;

			foreach ( $query->posts as $post_id ) {
				if ( wp_delete_post( (int) $post_id, true ) instanceof \WP_Post ) {
					++$deleted_in_batch;
				}
			}
		} while ( $batch_count === $batch_size && $deleted_in_batch > 0 );
	}
}
