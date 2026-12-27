<?php
/**
 * Clone Post feature.
 *
 * One-click post cloning for post types with an admin interface.
 * Adds a "Clone" row action that creates a draft copy.
 *
 * @package PressWOW\Miscellaneous\Features\ClonePost
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\ClonePost;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;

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
		if ( ! is_array( $actions ) ) {
			return $actions;
		}

		$actions[ self::BULK_ACTION ] = __( 'Duplicate', 'presswow-miscellaneous' );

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
	 * Handle the clone action.
	 *
	 * Verifies nonce and capabilities, clones the post, redirects back.
	 *
	 * @return void
	 */
	public function handle_clone(): void {
		$raw_post = $_GET['post'] ?? 0;
		$post_id  = is_scalar( $raw_post ) ? absint( $raw_post ) : 0;

		if ( ! $post_id ) {
			wp_die( esc_html__( 'No post to clone.', 'presswow-miscellaneous' ) );
		}

		$raw_nonce = $_GET['_wpnonce'] ?? '';
		$nonce     = is_string( $raw_nonce ) ? sanitize_key( wp_unslash( $raw_nonce ) ) : '';

		// Verify nonce.
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::ACTION . '_' . $post_id ) ) {
			wp_die( esc_html__( 'Security check failed.', 'presswow-miscellaneous' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			wp_die( esc_html__( 'Post not found.', 'presswow-miscellaneous' ) );
		}

		// Check that the post type still supports cloning.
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

		// Store notice data in a transient (user-specific).
		set_transient(
			'pwmisc_clone_notice_' . get_current_user_id(),
			$new_id,
			30
		);

		// Redirect back to the post list.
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

			if ( ! $post || ! $this->can_clone_post( $post ) ) {
				++$skipped;
				continue;
			}

			$result = $this->clone_post( $post );
			if ( is_wp_error( $result ) ) {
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
	 * Clone a post with all its data.
	 *
	 * @param \WP_Post $post The source post.
	 * @return int|\WP_Error New post ID or error.
	 */
	private function clone_post( \WP_Post $post ): int|\WP_Error {
		$new_post = array(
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
		);

		$new_id = wp_insert_post( $new_post, true );

		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		$this->clone_taxonomies( $post, $new_id );
		$this->assign_multilingual_language( $post->ID, $new_id );
		$this->clone_meta( $post->ID, $new_id );

		return $new_id;
	}

	/**
	 * Clone all taxonomy terms from source to new post.
	 *
	 * @param \WP_Post $source_post The source post.
	 * @param int      $new_id      The new post ID.
	 * @return void
	 */
	private function clone_taxonomies( \WP_Post $source_post, int $new_id ): void {
		$taxonomies = get_object_taxonomies( $source_post->post_type );

		foreach ( $taxonomies as $taxonomy ) {
			if ( $this->is_polylang_taxonomy( $taxonomy ) ) {
				continue;
			}

			$terms = wp_get_object_terms( $source_post->ID, $taxonomy, array( 'fields' => 'ids' ) );

			if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
				wp_set_object_terms( $new_id, $terms, $taxonomy );
			}
		}
	}

	/**
	 * Clone all post meta from source to new post.
	 *
	 * Skips internal WordPress meta keys that should not be duplicated.
	 *
	 * @param int $source_id The source post ID.
	 * @param int $new_id    The new post ID.
	 * @return void
	 */
	private function clone_meta( int $source_id, int $new_id ): void {
		$meta             = get_post_meta( $source_id );
		$source_post_type = get_post_type( $source_id );
		$registered_meta  = get_registered_meta_keys( 'post' );

		if ( is_string( $source_post_type ) ) {
			$registered_meta = array_merge(
				$registered_meta,
				get_registered_meta_keys( 'post', $source_post_type )
			);
		}

		if ( ! is_array( $meta ) ) {
			return;
		}

		foreach ( $meta as $key => $values ) {
			if ( $this->is_excluded_meta_key( $key ) ) {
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
		if ( ! in_array( $post->post_type, $this->get_supported_post_types(), true ) ) {
			return false;
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return false;
		}

		$post_type_object = get_post_type_object( $post->post_type );
		if ( ! $post_type_object || ! isset( $post_type_object->cap->create_posts ) ) {
			return false;
		}

		return current_user_can( $post_type_object->cap->create_posts );
	}

	/**
	 * Check whether a taxonomy belongs to Polylang.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return bool
	 */
	private function is_polylang_taxonomy( string $taxonomy ): bool {
		if ( in_array( $taxonomy, array( 'language', 'post_translations' ), true ) ) {
			return true;
		}

		$taxonomy_object = get_taxonomy( $taxonomy );
		if ( ! $taxonomy_object ) {
			return false;
		}

		$taxonomy_properties = get_object_vars( $taxonomy_object );

		return ! empty( $taxonomy_properties['_pll'] );
	}

	/**
	 * Assign the source language without copying its translation group.
	 *
	 * @param int $source_id Source post ID.
	 * @param int $new_id    New post ID.
	 * @return void
	 */
	private function assign_multilingual_language( int $source_id, int $new_id ): void {
		if ( function_exists( 'pwmlang_get_post_language' ) && function_exists( 'pwmlang_set_post_language' ) ) {
			$language = pwmlang_get_post_language( $source_id );
			if ( '' !== $language ) {
				pwmlang_set_post_language( $new_id, $language );
			}

			return;
		}

		if ( ! function_exists( 'pll_get_post_language' ) || ! function_exists( 'pll_set_post_language' ) ) {
			return;
		}

		$language = pll_get_post_language( $source_id, 'slug' );
		if ( is_string( $language ) && '' !== $language ) {
			pll_set_post_language( $new_id, $language );
		}
	}

	/**
	 * Check whether a meta key contains identity or bookkeeping data.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private function is_excluded_meta_key( string $key ): bool {
		return in_array( $key, self::EXCLUDED_META_KEYS, true )
		|| str_starts_with( $key, '_pll' )
		|| str_starts_with( $key, 'pll_' );
	}

	/**
	 * Show an admin notice after successful cloning.
	 *
	 * @return void
	 */
	public function show_clone_notice(): void {
		$has_bulk_notice = isset( $_GET['pwmisc_duplicated'] ) || isset( $_GET['pwmisc_duplicate_skipped'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $has_bulk_notice ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Redirect summary counts from bulk handler.
			$raw_duplicated = $_GET['pwmisc_duplicated'] ?? 0;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Redirect summary counts from bulk handler.
			$raw_skipped = $_GET['pwmisc_duplicate_skipped'] ?? 0;
			$duplicated  = is_scalar( $raw_duplicated ) ? absint( wp_unslash( (string) $raw_duplicated ) ) : 0;
			$skipped     = is_scalar( $raw_skipped ) ? absint( wp_unslash( (string) $raw_skipped ) ) : 0;
			$messages    = array();

			if ( 0 < $duplicated ) {
				$messages[] = sprintf(
					/* translators: %s: Number of duplicated posts. */
					_n( '%s post duplicated.', '%s posts duplicated.', $duplicated, 'presswow-miscellaneous' ),
					number_format_i18n( $duplicated )
				);
			} else {
				$messages[] = __( 'No posts were duplicated.', 'presswow-miscellaneous' );
			}

			if ( 0 < $skipped ) {
				$messages[] = sprintf(
					/* translators: %s: Number of skipped posts. */
					_n( '%s post skipped.', '%s posts skipped.', $skipped, 'presswow-miscellaneous' ),
					number_format_i18n( $skipped )
				);
			}

			printf(
				'<div class="notice %s is-dismissible"><p>%s</p></div>',
				esc_attr( 0 < $duplicated ? 'notice-success' : 'notice-error' ),
				esc_html( implode( ' ', $messages ) )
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
		$suffix    = $edit_link
		? sprintf( ' <a href="%s">%s</a>.', esc_url( $edit_link ), esc_html__( 'Edit the clone', 'presswow-miscellaneous' ) )
		: '';

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s%s</p></div>',
			esc_html__( 'Post cloned successfully.', 'presswow-miscellaneous' ),
			wp_kses( $suffix, array( 'a' => array( 'href' => array() ) ) )
		);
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
