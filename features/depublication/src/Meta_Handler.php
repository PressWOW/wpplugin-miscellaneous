<?php
/**
 * Meta handler for depublication date.
 *
 * @package PressWOW\Miscellaneous\Features\Depublication
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\Depublication;

/**
 * Handles depublication metadata registration and management.
 */
class Meta_Handler {

	/**
	 * Meta key for storing depublication date.
	 */
	public const META_KEY = '_pwmisc_depublication_date';

	/**
	 * Post types that must never support depublication.
	 *
	 * @var string[]
	 */
	private const UNSUPPORTED_POST_TYPES = array(
		'attachment',
		'wp_template',
		'wp_template_part',
	);

	/**
	 * Register hooks for meta handling.
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_meta' ) );
		add_action( 'updated_post_meta', array( $this, 'handle_meta_update' ), 10, 4 );
		add_action( 'added_post_meta', array( $this, 'handle_meta_update' ), 10, 4 );
		add_action( 'deleted_post_meta', array( $this, 'handle_meta_delete' ), 10, 4 );
	}

	/**
	 * Register the depublication date meta field.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		foreach ( self::get_supported_post_types() as $post_type ) {
			register_post_meta(
				$post_type,
				self::META_KEY,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'default'           => '',
					'sanitize_callback' => array( $this, 'sanitize_depublication_date' ),
					'auth_callback'     => static function ( mixed $allowed = false, mixed $meta_key = '', mixed $object_id = 0 ) use ( $post_type ): bool {
						unset( $allowed, $meta_key );
						$post_id = is_scalar( $object_id ) ? absint( $object_id ) : 0;

						return $post_id > 0
							? self::user_can_configure_post( $post_id )
							: self::user_can_configure_post_type( $post_type );
					},
				)
			);
		}
	}

	/**
	 * Get post types that support depublication.
	 *
	 * @return string[] Supported public post type names.
	 */
	public static function get_supported_post_types(): array {
		$post_types = get_post_types( array( 'public' => true ), 'names' );

		foreach ( self::UNSUPPORTED_POST_TYPES as $post_type ) {
			unset( $post_types[ $post_type ] );
		}

		return array_values( $post_types );
	}

	/**
	 * Determine whether depublication supports a post type.
	 *
	 * @param string $post_type Post type name.
	 * @return bool Whether the post type supports depublication.
	 */
	public static function is_supported_post_type( string $post_type ): bool {
		return in_array( $post_type, self::get_supported_post_types(), true );
	}

	/**
	 * Determine whether depublication supports a post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool Whether the post supports depublication.
	 */
	public static function is_supported_post( int $post_id ): bool {
		$post_type = get_post_type( $post_id );

		return is_string( $post_type ) && self::is_supported_post_type( $post_type );
	}

	/**
	 * Determine whether the current user can configure depublication for a post type.
	 *
	 * @param string $post_type Post type slug.
	 * @return bool
	 */
	public static function user_can_configure_post_type( string $post_type ): bool {
		$post_type_object = get_post_type_object( $post_type );
		$capability       = $post_type_object?->cap->publish_posts ?? 'publish_posts';

		return current_user_can( $capability );
	}

	/**
	 * Determine whether the current user can configure depublication for a specific post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function user_can_configure_post( int $post_id ): bool {
		$post_type = get_post_type( $post_id );

		if ( ! is_string( $post_type ) || ! self::is_supported_post_type( $post_type ) ) {
			return false;
		}

		return self::user_can_configure_post_type( $post_type ) && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Sanitize depublication date value.
	 *
	 * Accepts ISO 8601 date strings (including UTC/offset forms) and normalizes
	 * them to site-local Y-m-d\TH:i:s in wp_timezone().
	 *
	 * @param mixed $value The value to sanitize.
	 * @return string The sanitized value.
	 */
	public function sanitize_depublication_date( mixed $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		$site_timezone = wp_timezone();

		// Parse strings that carry an explicit UTC or offset designator and convert to site timezone.
		$zoned_formats = array(
			'Y-m-d\TH:i:sP',
			'Y-m-d\TH:i:s.uP',
			'Y-m-d\TH:i:s.vP',
			'Y-m-d\TH:i:sp',
			'Y-m-d\TH:i:s.up',
			'Y-m-d\TH:i:s.vp',
			'Y-m-d\TH:iP',
			'Y-m-d\TH:ip',
		);

		foreach ( $zoned_formats as $format ) {
			$date = \DateTimeImmutable::createFromFormat( '!' . $format, $value );
			if ( false !== $date ) {
				return $date->setTimezone( $site_timezone )->format( 'Y-m-d\TH:i:s' );
			}
		}

		// Parse timezoneless strings directly in the site timezone without shifting.
		$local_formats = array(
			'Y-m-d\TH:i:s',
			'Y-m-d\TH:i:s.u',
			'Y-m-d\TH:i',
			'Y-m-d H:i:s',
			'Y-m-d H:i',
		);

		foreach ( $local_formats as $format ) {
			$date = \DateTimeImmutable::createFromFormat( '!' . $format, $value, $site_timezone );
			if ( false !== $date ) {
				return $date->format( 'Y-m-d\TH:i:s' );
			}
		}

		// Fallback for other valid date strings, interpreted in site timezone.
		$date = date_create_immutable( $value, $site_timezone );
		if ( false !== $date ) {
			return $date->setTimezone( $site_timezone )->format( 'Y-m-d\TH:i:s' );
		}

		return '';
	}

	/**
	 * Handle meta updates (added or updated).
	 *
	 * @param mixed $meta_id    The meta ID.
	 * @param mixed $post_id    The post ID.
	 * @param mixed $meta_key   The meta key.
	 * @param mixed $meta_value The meta value.
	 */
	public function handle_meta_update( mixed $meta_id, mixed $post_id, mixed $meta_key, mixed $meta_value ): void {
		unset( $meta_id );

		if ( self::META_KEY !== $meta_key ) {
			return;
		}

		$post_id = is_scalar( $post_id ) ? absint( $post_id ) : 0;
		if ( 0 === $post_id || ! self::is_supported_post( $post_id ) ) {
			return;
		}

		$date = is_scalar( $meta_value ) ? trim( (string) $meta_value ) : '';

		if ( '' !== $date ) {
			Cron_Handler::schedule( $post_id, $date );
		} else {
			Cron_Handler::clear( $post_id );
		}
	}

	/**
	 * Handle meta deletion.
	 *
	 * @param mixed $meta_ids   Array of deleted meta IDs.
	 * @param mixed $post_id    The post ID.
	 * @param mixed $meta_key   The meta key.
	 * @param mixed $meta_value The meta value.
	 *
	 * @return void
	 */
	public function handle_meta_delete( mixed $meta_ids, mixed $post_id, mixed $meta_key, mixed $meta_value ): void {
		unset( $meta_ids, $meta_value );

		if ( self::META_KEY !== $meta_key ) {
			return;
		}

		$post_id = is_scalar( $post_id ) ? absint( $post_id ) : 0;
		if ( 0 === $post_id || ! self::is_supported_post( $post_id ) ) {
			return;
		}

		Cron_Handler::clear( $post_id );
	}

	/**
	 * Get the depublication date for a post.
	 *
	 * @param int $post_id The post ID.
	 * @return string The depublication date or empty string.
	 */
	public static function get_depublication_date( int $post_id ): string {
		if ( ! self::is_supported_post( $post_id ) ) {
			return '';
		}

		$date = get_post_meta( $post_id, self::META_KEY, true );
		return ( '' === $date ) ? '' : (string) $date;
	}

	/**
	 * Update the depublication date for a post.
	 *
	 * Cron scheduling is handled automatically via the updated/added_post_meta hooks.
	 *
	 * @param int    $post_id The post ID.
	 * @param string $date    The depublication date or empty string.
	 */
	public static function update_depublication_date( int $post_id, string $date ): void {
		if ( ! self::is_supported_post( $post_id ) ) {
			return;
		}

		if ( '' === $date ) {
			delete_post_meta( $post_id, self::META_KEY );
		} else {
			update_post_meta( $post_id, self::META_KEY, $date );
		}
	}
}
