<?php
/**
 * Integration tests for the Clone Post feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\ClonePost;

use PressWOW\Miscellaneous\Features\ClonePost\Feature;
use PressWOW\Miscellaneous\Tests\Support\Traps_Wp_Die;
use WP_Post;
use WP_UnitTestCase;

final class ClonePostTest extends WP_UnitTestCase {
	use Traps_Wp_Die;

	protected function tearDown(): void {
		unset(
			$GLOBALS['pwmisc_test_pwmlang_post_languages'],
			$GLOBALS['pwmisc_test_pwmlang_post_translations']
		);
		$_GET = array();
		parent::tearDown();
	}

	private function clone_via_bulk( Feature $feature, int $post_id, string $post_type = 'post' ): WP_Post {
		$redirect = $feature->handle_bulk_clone( 'edit.php', 'pwmisc_duplicate', array( $post_id ) );
		$query    = wp_parse_args( (string) wp_parse_url( $redirect, PHP_URL_QUERY ) );
		self::assertSame( '1', $query['pwmisc_duplicated'] ?? null );

		$copies = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'draft',
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'posts_per_page' => 1,
			)
		);
		self::assertCount( 1, $copies );

		return $copies[0];
	}

	public function test_clones_content_terms_allowed_meta_and_resets_publishing_fields(): void {
		$user_id        = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$source_author  = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$parent_post_id = self::factory()->post->create();
		wp_set_current_user( $user_id );

		$category_id = self::factory()->category->create();
		$post_id     = self::factory()->post->create(
			array(
				'post_author'    => $source_author,
				'post_title'     => 'Original',
				'post_name'      => 'source-custom-slug',
				'post_content'   => 'Content',
				'post_excerpt'   => 'Excerpt',
				'post_status'    => 'publish',
				'post_date'      => '2020-01-02 03:04:05',
				'post_date_gmt'  => '2020-01-02 03:04:05',
				'post_parent'    => $parent_post_id,
				'menu_order'     => 12,
				'comment_status' => 'open',
				'ping_status'    => 'open',
				'post_password'  => 'source-secret',
			)
		);
		wp_set_object_terms( $post_id, array( $category_id ), 'category' );
		update_post_meta( $post_id, '_custom_keep', 'yes' );

		$excluded_meta_keys = array(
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
		foreach ( $excluded_meta_keys as $excluded_meta_key ) {
			update_post_meta( $post_id, $excluded_meta_key, 'skip-me' );
		}

		$feature = new Feature();
		$feature->register_admin_hooks();

		register_post_type( 'pwmisc_bulk_test', array( 'public' => false, 'show_ui' => true ) );
		register_post_type( 'pwmisc_hidden_test', array( 'public' => false, 'show_ui' => false ) );

		try {
			$feature->register_bulk_actions();
			self::assertGreaterThan( 0, has_filter( 'bulk_actions-edit-post', array( $feature, 'add_bulk_action' ) ) );
			self::assertGreaterThan( 0, has_filter( 'bulk_actions-edit-pwmisc_bulk_test', array( $feature, 'add_bulk_action' ) ) );
			self::assertFalse( has_filter( 'bulk_actions-edit-pwmisc_hidden_test', array( $feature, 'add_bulk_action' ) ) );
			self::assertSame(
				array( 'edit' => 'Bulk edit', 'pwmisc_duplicate' => 'Duplicate' ),
				$feature->add_bulk_action( array( 'edit' => 'Bulk edit' ) )
			);

			$non_public_id = self::factory()->post->create( array( 'post_type' => 'pwmisc_bulk_test', 'post_title' => 'Non-public' ) );
			$attachment_id = wp_insert_attachment( array( 'post_title' => 'Attachment', 'post_status' => 'inherit', 'post_mime_type' => 'text/plain' ) );

			self::assertArrayHasKey( 'pwmisc_clone', $feature->add_clone_action( array(), get_post( $post_id ) ) );
			self::assertArrayHasKey( 'pwmisc_clone', $feature->add_clone_action( array(), get_post( $non_public_id ) ) );
			self::assertSame( array(), $feature->add_clone_action( array(), get_post( $attachment_id ) ) );
		} finally {
			unregister_post_type( 'pwmisc_bulk_test' );
			unregister_post_type( 'pwmisc_hidden_test' );
		}

		$new_post = $this->clone_via_bulk( $feature, $post_id );

		self::assertSame( 'Copy of Original', $new_post->post_title );
		self::assertSame( '', $new_post->post_name );
		self::assertSame( 'draft', $new_post->post_status );
		self::assertSame( $user_id, (int) $new_post->post_author );
		self::assertSame( $parent_post_id, (int) $new_post->post_parent );
		self::assertSame( 12, $new_post->menu_order );
		self::assertSame( 'open', $new_post->comment_status );
		self::assertSame( 'open', $new_post->ping_status );
		self::assertSame( '', $new_post->post_password );
		self::assertGreaterThan( strtotime( '2020-01-02 03:04:05' ), strtotime( $new_post->post_date ) );
		self::assertSame( 'yes', get_post_meta( $new_post->ID, '_custom_keep', true ) );
		foreach ( $excluded_meta_keys as $excluded_meta_key ) {
			self::assertSame( '', get_post_meta( $new_post->ID, $excluded_meta_key, true ) );
		}
		self::assertSame( array( $category_id ), wp_get_object_terms( $new_post->ID, 'category', array( 'fields' => 'ids' ) ) );

		self::assertSame( $new_post->ID, wp_update_post( array( 'ID' => $new_post->ID, 'post_status' => 'publish' ) ) );
		self::assertSame( 'copy-of-original', get_post( $new_post->ID )->post_name );

		set_transient( 'pwmisc_clone_notice_' . $user_id, $new_post->ID, 30 );
		ob_start();
		$feature->show_clone_notice();
		self::assertStringContainsString( 'Post cloned successfully.', (string) ob_get_clean() );
	}

	public function test_preserves_presswow_multilanguage_without_joining_translation_group(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$post_id = self::factory()->post->create( array( 'post_title' => 'PressWOW language source' ) );
		$GLOBALS['pwmisc_test_pwmlang_post_languages']    = array( $post_id => 'de' );
		$GLOBALS['pwmisc_test_pwmlang_post_translations'] = array( $post_id => array( 'de' => $post_id ) );

		$cloned = $this->clone_via_bulk( new Feature(), $post_id );

		self::assertSame( 'de', $GLOBALS['pwmisc_test_pwmlang_post_languages'][ $cloned->ID ] ?? '' );
		self::assertArrayNotHasKey( $cloned->ID, $GLOBALS['pwmisc_test_pwmlang_post_translations'] );
	}

	public function test_replaces_single_meta_from_insert_hooks_and_preserves_backslashes(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$single_key = '_pwmisc_clone_single_meta';
		register_post_meta( 'post', $single_key, array( 'single' => true, 'type' => 'string' ) );

		$tricky_title   = 'Title \\ double \\\\ quote \\" unicode \\u00fc';
		$tricky_content = '<!-- wp:paragraph --><p>\\ single \\\\ double \\" quote \\u00fc</p><!-- /wp:paragraph -->';
		$tricky_excerpt = 'Excerpt \\ \\\\ \\" \\u00fc';
		$tricky_meta    = 'Meta \\ \\\\ \\" \\u00fc';
		$tricky_array   = array( 'escaped' => '\\u00fc', 'double' => '\\\\path\\"quoted\\"' );

		$post_id = wp_insert_post(
			array(
				'post_title'   => wp_slash( $tricky_title ),
				'post_content' => wp_slash( $tricky_content ),
				'post_excerpt' => wp_slash( $tricky_excerpt ),
				'post_status'  => 'publish',
			),
			true
		);
		self::assertIsInt( $post_id );

		update_post_meta( $post_id, '_pwmisc_clone_multi_backslash', wp_slash( $tricky_meta ) );
		update_post_meta( $post_id, $single_key, wp_slash( $tricky_meta ) );
		update_post_meta( $post_id, '_pwmisc_clone_array_backslash', wp_slash( $tricky_array ) );

		$seed_clone_meta = static function ( int $saved_post_id, WP_Post $saved_post ) use ( $single_key ): void {
			if ( str_starts_with( $saved_post->post_title, 'Copy of ' ) ) {
				update_post_meta( $saved_post_id, $single_key, 'insert-hook-value' );
			}
		};
		add_action( 'save_post_post', $seed_clone_meta, 10, 2 );

		try {
			$cloned = $this->clone_via_bulk( new Feature(), $post_id );

			self::assertSame( 'Copy of ' . $tricky_title, $cloned->post_title );
			self::assertSame( $tricky_content, $cloned->post_content );
			self::assertSame( $tricky_excerpt, $cloned->post_excerpt );
			self::assertSame( $tricky_meta, get_post_meta( $cloned->ID, '_pwmisc_clone_multi_backslash', true ) );
			self::assertSame( array( $tricky_meta ), get_post_meta( $cloned->ID, $single_key, false ) );
			self::assertSame( $tricky_array, get_post_meta( $cloned->ID, '_pwmisc_clone_array_backslash', true ) );
		} finally {
			remove_action( 'save_post_post', $seed_clone_meta, 10 );
			unregister_post_meta( 'post', $single_key );
		}
	}

	public function test_bulk_clone_enforces_capabilities_counts_skipped_and_renders_notices(): void {
		$admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $admin_id );

		register_post_type(
			'pwmisc_clone_lock',
			array(
				'public'       => false,
				'show_ui'      => true,
				'capabilities' => array( 'create_posts' => 'pwmisc_create_restricted_posts' ),
				'map_meta_cap' => true,
			)
		);

		try {
			$admin = get_user_by( 'id', $admin_id );
			self::assertInstanceOf( \WP_User::class, $admin );
			$admin->add_cap( 'pwmisc_create_restricted_posts' );
			$restricted_id = self::factory()->post->create( array( 'post_type' => 'pwmisc_clone_lock', 'post_title' => 'Restricted' ) );
			$admin->remove_cap( 'pwmisc_create_restricted_posts' );

			$feature = new Feature();
			self::assertSame( array(), $feature->add_clone_action( array(), get_post( $restricted_id ) ) );
			$query = wp_parse_args( (string) wp_parse_url( $feature->handle_bulk_clone( 'edit.php', 'pwmisc_duplicate', array( $restricted_id ) ), PHP_URL_QUERY ) );
			self::assertSame( '0', $query['pwmisc_duplicated'] );
			self::assertSame( '1', $query['pwmisc_duplicate_skipped'] );
		} finally {
			unregister_post_type( 'pwmisc_clone_lock' );
		}

		$first_id      = self::factory()->post->create( array( 'post_title' => 'Bulk One', 'post_status' => 'publish' ) );
		$private_id    = self::factory()->post->create( array( 'post_author' => $admin_id, 'post_status' => 'private' ) );
		$attachment_id = wp_insert_attachment( array( 'post_title' => 'Att', 'post_status' => 'inherit', 'post_mime_type' => 'text/plain' ) );
		$feature       = new Feature();

		self::assertSame( 'edit.php', $feature->handle_bulk_clone( 'edit.php', 'edit', array( $first_id ) ) );

		$redirect = $feature->handle_bulk_clone( 'edit.php', 'pwmisc_duplicate', array( $first_id, 999999, $attachment_id ) );
		$query    = wp_parse_args( (string) wp_parse_url( $redirect, PHP_URL_QUERY ) );
		self::assertSame( '1', $query['pwmisc_duplicated'] );
		self::assertSame( '2', $query['pwmisc_duplicate_skipped'] );

		wp_set_current_user( $author_id );
		$query = wp_parse_args( (string) wp_parse_url( $feature->handle_bulk_clone( 'edit.php', 'pwmisc_duplicate', array( $private_id ) ), PHP_URL_QUERY ) );
		self::assertSame( '0', $query['pwmisc_duplicated'] );
		self::assertSame( '1', $query['pwmisc_duplicate_skipped'] );

		wp_set_current_user( $admin_id );
		add_filter( 'wp_insert_post_empty_content', '__return_true' );
		try {
			$query = wp_parse_args( (string) wp_parse_url( $feature->handle_bulk_clone( 'edit.php', 'pwmisc_duplicate', array( $private_id ) ), PHP_URL_QUERY ) );
		} finally {
			remove_filter( 'wp_insert_post_empty_content', '__return_true' );
		}
		self::assertSame( '0', $query['pwmisc_duplicated'] );
		self::assertSame( '1', $query['pwmisc_duplicate_skipped'] );

		delete_transient( 'pwmisc_clone_notice_' . $admin_id );
		foreach ( array(
			array( array( 'pwmisc_duplicated' => '2' ), 'notice-success' ),
			array( array( 'pwmisc_duplicated' => '1', 'pwmisc_duplicate_skipped' => '2' ), 'notice-success' ),
			array( array( 'pwmisc_duplicated' => '0', 'pwmisc_duplicate_skipped' => '1' ), 'notice-error' ),
		) as [ $params, $expected_class ] ) {
			$_GET = $params;
			ob_start();
			$feature->show_clone_notice();
			self::assertStringContainsString( $expected_class, (string) ob_get_clean() );
		}
	}

	public function test_admin_action_denies_invalid_and_unauthorized_requests(): void {
		$feature       = new Feature();
		$post_id       = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$admin_id      = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$attachment_id = wp_insert_attachment( array( 'post_title' => 'Att', 'post_status' => 'inherit', 'post_mime_type' => 'text/plain' ) );

		$cases = array(
			array( 0, array(), 'No post to clone.' ),
			array( 0, array( 'post' => (string) $post_id, '_wpnonce' => 'invalid' ), 'Security check failed.' ),
			array( $admin_id, array( 'post' => '999999', '_wpnonce' => '' ), 'Post not found.' ),
			array( $subscriber_id, array( 'post' => (string) $post_id, '_wpnonce' => '' ), 'You are not allowed to clone this post.' ),
			array( $admin_id, array( 'post' => (string) $attachment_id, '_wpnonce' => '' ), 'This post type does not support cloning.' ),
		);

		foreach ( $cases as [ $uid, $get, $expected_message ] ) {
			wp_set_current_user( $uid );
			if ( isset( $get['_wpnonce'] ) && '' === $get['_wpnonce'] ) {
				$get['_wpnonce'] = wp_create_nonce( 'pwmisc_clone_post_' . $get['post'] );
			}
			$_GET = $get;
			$die  = $this->capture_wp_die( static fn() => $feature->handle_clone() );
			self::assertSame( $expected_message, $die->getMessage() );
		}
	}
}
