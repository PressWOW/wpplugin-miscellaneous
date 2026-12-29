<?php
/**
 * Clone Post feature.
 *
 * One-click post cloning and bulk duplication for post types with an admin UI.
 *
 * @package PressWOW\Miscellaneous\Features\ClonePost
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\ClonePost;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;
use PressWOW\Miscellaneous\Services\Multilingual;

/**
 * Clone Post feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Admin action name for the clone handler.
	 */
	private const ACTION = 'pwmisc_clone_post';

	/**
	 * Bulk action name for duplicating selected posts.
	 */
	private const BULK_ACTION = 'pwmisc_duplicate';

	/**
	 * Post meta keys to skip when cloning.
	 *
	 * @var array<int, string>
	 */
	private const EXCLUDED_META_KEYS = array(
		'_edit_lock',
		'_edit_last',
		'_wp_old_slug',
		'_wp_old_date',
		'_wp_trash_meta_status',
		'_wp_trash_meta_time',
		'_wp_trash_meta_comments_status',
		'_wp_desired_post_slug',
		'_pwsocimg_generated_id',
		'_pwsocimg_hash',
	);

	/**
	 * Register WordPress hooks (admin-only feature).
	 *
	 * @return void
	 */
	public function register_hooks(): void {}

	/**
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		add_action( 'admin_action_' . self::ACTION, array( $this, 'handle_clone' ) );
		add_action( 'admin_init', array( $this, 'register_row_actions' ) );
		add_action( 'admin_init', array( $this, 'register_bulk_actions' ) );
		add_action( 'admin_notices', array( $this, 'show_clone_notice' ) );
	}

	/**
	 * Register row action filters.
	 *
	 * @return void
	 */
	public function register_row_actions(): void {
		add_filter( 'post_row_actions', array( $this, 'add_clone_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'add_clone_action' ), 10, 2 );
	}

	/**
	 * Register bulk action filters for all supported post types.
	 *
	 * @return void
	 */
	public function register_bulk_actions(): void {
		foreach ( $this->get_supported_post_types() as $post_type ) {
			add_filter( 'bulk_actions-edit-' . $post_type, array( $this, 'add_bulk_action' ) );
			add_filter( 'handle_bulk_actions-edit-' . $post_type, array( $this, 'handle_bulk_clone' ), 10, 3 );
		}
	}

	/**
	 * Add Duplicate to the bulk actions menu.
	 *
	 * @param mixed $actions Existing bulk actions.
	 * @return mixed
	 */
	public function add_bulk_action( mixed $actions ): mixed {
		if ( is_array( $actions ) ) {
			$actions[ self::BULK_ACTION ] = __( 'Duplicate', 'presswow-miscellaneous' );
		}

		return $actions;
	}

	/**
	 * Add the "Clone" link to post row actions.
	 *
	 * @param mixed $actions Existing row actions.
	 * @param mixed $post    The current post.
	 * @return mixed
	 */
	public function add_clone_action( mixed $actions, mixed $post ): mixed {
		if ( ! is_array( $actions ) || ! $post instanceof \WP_Post || ! $this->can_clone_post( $post ) ) {
			return $actions;
		}

		$url = wp_nonce_url(
			admin_url( 'admin.php?action=' . self::ACTION . '&post=' . $post->ID ),
			self::ACTION . '_' . $post->ID
		);

		$actions['pwmisc_clone'] = sprintf(
			'<a href="%s" aria-label="%s">%s</a>',
			esc_url( $url ),
			/* translators: %s: Post title. */
			esc_attr( sprintf( __( 'Clone &#8220;%s&#8221;', 'presswow-miscellaneous' ), $post->post_title ) ),
			esc_html__( 'Clone', 'presswow-miscellaneous' )
		);

		return $actions;
	}

	/**
	 * Handle the single-post clone action.
	 *
	 * @return void
	 */
	public function handle_clone(): void {
		$raw_post = $_GET['post'] ?? 0;
		$post_id  = is_scalar( $raw_post ) ? absint( $raw_post ) : 0;
		if ( 0 === $post_id ) {
			wp_die( esc_html__( 'No post to clone.', 'presswow-miscellaneous' ) );
		}

		$raw_nonce = $_GET['_wpnonce'] ?? '';
		$nonce     = is_string( $raw_nonce ) ? sanitize_key( wp_unslash( $raw_nonce ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::ACTION . '_' . $post_id ) ) {
			wp_die( esc_html__( 'Security check failed.', 'presswow-miscellaneous' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			wp_die( esc_html__( 'Post not found.', 'presswow-miscellaneous' ) );
		}

		if ( ! in_array( $post->post_type, $this->get_supported_post_types(), true ) ) {
			wp_die( esc_html__( 'This post type does not support cloning.', 'presswow-miscellaneous' ) );
		}

		if ( ! $this->can_clone_post( $post ) ) {
			wp_die( esc_html__( 'You are not allowed to clone this post.', 'presswow-miscellaneous' ) );
		}

		$new_id = $this->clone_post( $post );
		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ) );
		}

		set_transient( 'pwmisc_clone_notice_' . get_current_user_id(), $new_id, 30 );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . $post->post_type ) );
		exit;
	}

	/**
	 * Duplicate eligible posts selected through the bulk actions menu.
	 *
	 * @param mixed $redirect_url Redirect URL for the current list screen.
	 * @param mixed $action       Selected bulk action.
	 * @param mixed $post_ids     Selected post identifiers.
	 * @return mixed
	 */
	public function handle_bulk_clone( mixed $redirect_url, mixed $action, mixed $post_ids ): mixed {
		if ( ! is_string( $redirect_url ) || self::BULK_ACTION !== $action || ! is_array( $post_ids ) ) {
			return $redirect_url;
		}

		$duplicated = 0;
		$skipped    = 0;

		foreach ( $post_ids as $post_id ) {
			$post = is_scalar( $post_id ) ? get_post( absint( $post_id ) ) : null;
			if ( ! $post instanceof \WP_Post || ! $this->can_clone_post( $post ) || is_wp_error( $this->clone_post( $post ) ) ) {
				++$skipped;
				continue;
			}
			++$duplicated;
		}

		return add_query_arg(
			array(
				'pwmisc_duplicated'        => $duplicated,
				'pwmisc_duplicate_skipped' => $skipped,
			),
			$redirect_url
		);
	}

	/**
	 * Show an admin notice after single or bulk cloning.
	 *
	 * @return void
	 */
	public function show_clone_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Redirect summary counts from bulk handler.
		if ( isset( $_GET['pwmisc_duplicated'] ) || isset( $_GET['pwmisc_duplicate_skipped'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$duplicated = is_scalar( $_GET['pwmisc_duplicated'] ?? 0 ) ? absint( wp_unslash( (string) ( $_GET['pwmisc_duplicated'] ?? 0 ) ) ) : 0;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$skipped  = is_scalar( $_GET['pwmisc_duplicate_skipped'] ?? 0 ) ? absint( wp_unslash( (string) ( $_GET['pwmisc_duplicate_skipped'] ?? 0 ) ) ) : 0;
			$messages = array(
				$duplicated > 0
					/* translators: %s: Number of duplicated posts. */
					? sprintf( _n( '%s post duplicated.', '%s posts duplicated.', $duplicated, 'presswow-miscellaneous' ), number_format_i18n( $duplicated ) )
					: __( 'No posts were duplicated.', 'presswow-miscellaneous' ),
			);

			if ( $skipped > 0 ) {
				/* translators: %s: Number of skipped posts. */
				$messages[] = sprintf( _n( '%s post skipped.', '%s posts skipped.', $skipped, 'presswow-miscellaneous' ), number_format_i18n( $skipped ) );
			}

			wp_admin_notice(
				esc_html( implode( ' ', $messages ) ),
				array(
					'type'        => $duplicated > 0 ? 'success' : 'error',
					'dismissible' => true,
				)
			);
			return;
		}

		$transient_key = 'pwmisc_clone_notice_' . get_current_user_id();
		$new_id        = get_transient( $transient_key );
		if ( ! $new_id ) {
			return;
		}

		delete_transient( $transient_key );
		$edit_link = get_edit_post_link( (int) $new_id );
		$message   = esc_html__( 'Post cloned successfully.', 'presswow-miscellaneous' );
		if ( is_string( $edit_link ) && '' !== $edit_link ) {
			$message .= sprintf( ' <a href="%s">%s</a>.', esc_url( $edit_link ), esc_html__( 'Edit the clone', 'presswow-miscellaneous' ) );
		}

		wp_admin_notice(
			$message,
			array(
				'type'        => 'success',
				'dismissible' => true,
			)
		);
	}

	/**
	 * Clone a post with its taxonomies, language, and allowed meta.
	 *
	 * @param \WP_Post $post The source post.
	 * @return int|\WP_Error New post ID or error.
	 */
	private function clone_post( \WP_Post $post ): int|\WP_Error {
		$new_id = wp_insert_post(
			array(
				'post_title'     => wp_slash(
					sprintf(
						/* translators: %s: Original post title. */
						__( 'Copy of %s', 'presswow-miscellaneous' ),
						$post->post_title
					)
				),
				'post_content'   => wp_slash( $post->post_content ),
				'post_excerpt'   => wp_slash( $post->post_excerpt ),
				'post_type'      => $post->post_type,
				'post_status'    => 'draft',
				'post_author'    => get_current_user_id(),
				'post_parent'    => $post->post_parent,
				'menu_order'     => $post->menu_order,
				'comment_status' => $post->comment_status,
				'ping_status'    => $post->ping_status,
				'post_password'  => '',
			),
			true
		);

		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) && array() !== $terms ) {
				wp_set_object_terms( $new_id, $terms, $taxonomy );
			}
		}

		Multilingual::copy_post_language( $post->ID, $new_id );
		$this->clone_meta( $post->ID, $post->post_type, $new_id );

		return $new_id;
	}

	/**
	 * Clone allowed post meta from source to new post.
	 *
	 * @param int    $source_id   Source post ID.
	 * @param string $post_type   Source post type.
	 * @param int    $new_id      New post ID.
	 * @return void
	 */
	private function clone_meta( int $source_id, string $post_type, int $new_id ): void {
		$meta = get_post_meta( $source_id );
		if ( ! is_array( $meta ) ) {
			return;
		}

		$registered_meta = array_merge(
			get_registered_meta_keys( 'post' ),
			get_registered_meta_keys( 'post', $post_type )
		);

		foreach ( $meta as $key => $values ) {
			if ( in_array( $key, self::EXCLUDED_META_KEYS, true ) ) {
				continue;
			}

			if ( ! empty( $registered_meta[ $key ]['single'] ) ) {
				delete_post_meta( $new_id, $key );
				if ( isset( $values[0] ) ) {
					add_post_meta( $new_id, wp_slash( $key ), wp_slash( maybe_unserialize( $values[0] ) ), true );
				}
				continue;
			}

			foreach ( $values as $value ) {
				add_post_meta( $new_id, wp_slash( $key ), wp_slash( maybe_unserialize( $value ) ) );
			}
		}
	}

	/**
	 * Check whether the current user may clone a post.
	 *
	 * @param \WP_Post $post Source post.
	 * @return bool
	 */
	private function can_clone_post( \WP_Post $post ): bool {
		if ( ! in_array( $post->post_type, $this->get_supported_post_types(), true ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return false;
		}

		$create_cap = get_post_type_object( $post->post_type )?->cap->create_posts ?? '';

		return '' !== $create_cap && current_user_can( $create_cap );
	}

	/**
	 * Get post types with an admin interface that support cloning.
	 *
	 * @return array<int, string>
	 */
	private function get_supported_post_types(): array {
		$post_types = get_post_types( array( 'show_ui' => true ), 'names' );
		unset( $post_types['attachment'] );

		return array_values( $post_types );
	}
}
