<?php
/**
 * Integration tests for smaller miscellaneous features.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\MiscellaneousFeaturePack;

use PressWOW\Miscellaneous\Features\CleanAdmin\Feature as Clean_Admin_Feature;
use PressWOW\Miscellaneous\Features\ClonePost\Feature as Clone_Post_Feature;
use PressWOW\Miscellaneous\Features\GroupAlignment\Feature as Group_Alignment_Feature;
use PressWOW\Miscellaneous\Features\PageOrdering\Feature as Page_Ordering_Feature;
use PressWOW\Miscellaneous\Features\Popup\Feature as Popup_Feature;
use PressWOW\Miscellaneous\Features\Popup\PostTypes\Popup_Post_Type;
use PressWOW\Miscellaneous\Features\TabAwayMessage\Feature as Tab_Away_Feature;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use PressWOW\Miscellaneous\Tests\Support\Traps_Wp_Die;
use WP_Admin_Bar;
use WP_Query;
use WP_UnitTestCase;

final class MiscellaneousFeaturePackTest extends WP_UnitTestCase {
	use Invokes_Private_Methods;
	use Traps_Wp_Die;

	public function test_clean_admin_registers_and_executes_admin_cleanup_hooks(): void {
		if ( ! class_exists( WP_Admin_Bar::class ) ) {
			require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		}

		$feature = new Clean_Admin_Feature();
		$feature->register_hooks();
		$feature->register_admin_hooks();

		self::assertGreaterThan( 0, has_action( 'admin_bar_menu', array( $feature, 'remove_admin_bar_nodes' ) ) );
		self::assertTrue( defined( 'DISALLOW_FILE_EDIT' ) );

		$bar = new WP_Admin_Bar();
		$bar->add_node( array( 'id' => 'wp-logo', 'title' => 'WordPress' ) );
		$feature->remove_admin_bar_nodes( $bar );
		self::assertNull( $bar->get_node( 'wp-logo' ) );

		$GLOBALS['menu'] = array();
		$feature->remove_admin_menus();
		$feature->remove_dashboard_widgets();
		set_current_screen( 'dashboard' );
		$screen = get_current_screen();
		$screen->add_help_tab(
			array(
				'id'      => 'pwmisc-test-help',
				'title'   => 'Help',
				'content' => 'Content',
			)
		);
		$feature->remove_help_tabs();
		self::assertSame( array(), $screen->get_help_tabs() );

		$GLOBALS['current_screen'] = null;
		$feature->remove_help_tabs();

		ob_start();
		$feature->hide_collapse_button();
		self::assertStringContainsString( '#collapse-menu', (string) ob_get_clean() );
	}

	public function test_group_alignment_handles_settings_assets_and_frontend_width_edges(): void {
		$feature = new Group_Alignment_Feature();
		$feature->register_hooks();
		$feature->register_admin_hooks();

		self::assertGreaterThan( 0, has_filter( 'block_type_metadata_settings', array( $feature, 'extend_group_alignment' ) ) );
		self::assertGreaterThan( 0, has_filter( 'render_block_core/group', array( $feature, 'apply_frontend_width' ) ) );
		self::assertSame(
			array( 'supports' => array( 'align' => true ) ),
			$feature->extend_group_alignment(
				array( 'supports' => array( 'align' => true ) ),
				array( 'name' => 'core/group' )
			)
		);
		self::assertSame(
			array( 'supports' => array( 'align' => array( 'left', 'right' ) ) ),
			$feature->extend_group_alignment(
				array( 'supports' => array( 'align' => 'wide' ) ),
				array( 'name' => 'core/group' )
			)
		);
		self::assertSame(
			array( 'supports' => array( 'align' => array( 'wide' ) ) ),
			$feature->extend_group_alignment(
				array( 'supports' => array( 'align' => array( 'wide' ) ) ),
				array( 'name' => 'core/paragraph' )
			)
		);

		$feature->enqueue_editor_assets();
		self::assertTrue( wp_script_is( 'pwmisc-group-alignment-editor', 'enqueued' ) );

		self::assertSame(
			'plain text',
			$feature->apply_frontend_width(
				'plain text',
				array( 'attrs' => array( 'align' => 'left', 'sideAlignWidth' => 30 ) )
			)
		);
		self::assertStringContainsString(
			'max-width:50%',
			$feature->apply_frontend_width(
				'<div style="float:left">Content</div>',
				array( 'attrs' => array( 'align' => 'left', 'sideAlignWidth' => 10 ) )
			)
		);
	}

	public function test_clone_post_copies_content_taxonomies_and_allowed_meta(): void {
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
			'_pll_sync_post',
			'pll_custom_state',
		);
		foreach ( $excluded_meta_keys as $excluded_meta_key ) {
			update_post_meta( $post_id, $excluded_meta_key, 'skip-me' );
		}

		$feature = new Clone_Post_Feature();
		$feature->register_admin_hooks();
		self::assertGreaterThan( 0, has_action( 'admin_init', array( $feature, 'register_bulk_actions' ) ) );

		register_post_type(
			'pwmisc_bulk_test',
			array(
				'public'  => false,
				'show_ui' => true,
			)
		);
		register_post_type(
			'pwmisc_hidden_test',
			array(
				'public'  => false,
				'show_ui' => false,
			)
		);
		$feature->register_bulk_actions();
		self::assertGreaterThan( 0, has_filter( 'bulk_actions-edit-post', array( $feature, 'add_bulk_action' ) ) );
		self::assertGreaterThan( 0, has_filter( 'handle_bulk_actions-edit-post', array( $feature, 'handle_bulk_clone' ) ) );
		self::assertGreaterThan( 0, has_filter( 'bulk_actions-edit-page', array( $feature, 'add_bulk_action' ) ) );
		self::assertGreaterThan( 0, has_filter( 'handle_bulk_actions-edit-page', array( $feature, 'handle_bulk_clone' ) ) );
		self::assertGreaterThan( 0, has_filter( 'bulk_actions-edit-pwmisc_bulk_test', array( $feature, 'add_bulk_action' ) ) );
		self::assertGreaterThan( 0, has_filter( 'handle_bulk_actions-edit-pwmisc_bulk_test', array( $feature, 'handle_bulk_clone' ) ) );
		self::assertFalse( has_filter( 'bulk_actions-edit-pwmisc_hidden_test', array( $feature, 'add_bulk_action' ) ) );
		self::assertFalse( has_filter( 'handle_bulk_actions-edit-pwmisc_hidden_test', array( $feature, 'handle_bulk_clone' ) ) );
		self::assertSame(
			array(
				'edit'             => 'Bulk edit',
				'pwmisc_duplicate' => 'Duplicate',
			),
			$feature->add_bulk_action( array( 'edit' => 'Bulk edit' ) )
		);
		$actions = $feature->add_clone_action( array(), get_post( $post_id ) );

		self::assertArrayHasKey( 'pwmisc_clone', $actions );
		self::assertContains( 'post', $this->invoke_private( $feature, 'get_supported_post_types' ) );
		self::assertContains( 'pwmisc_bulk_test', $this->invoke_private( $feature, 'get_supported_post_types' ) );
		self::assertNotContains( 'pwmisc_hidden_test', $this->invoke_private( $feature, 'get_supported_post_types' ) );
		self::assertNotContains( 'attachment', $this->invoke_private( $feature, 'get_supported_post_types' ) );

		$non_public_post_id = self::factory()->post->create(
			array(
				'post_type'  => 'pwmisc_bulk_test',
				'post_title' => 'Non-public editable post',
			)
		);
		self::assertArrayHasKey(
			'pwmisc_clone',
			$feature->add_clone_action( array(), get_post( $non_public_post_id ) )
		);

		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'Attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'text/plain',
			)
		);
		self::assertSame( array(), $feature->add_clone_action( array(), get_post( $attachment_id ) ) );
		unregister_post_type( 'pwmisc_bulk_test' );
		unregister_post_type( 'pwmisc_hidden_test' );

		$new_id = $this->invoke_private( $feature, 'clone_post', array( get_post( $post_id ) ) );

		self::assertIsInt( $new_id );
		$new_post = get_post( $new_id );
		self::assertInstanceOf( \WP_Post::class, $new_post );
		self::assertSame( 'Copy of Original', $new_post->post_title );
		self::assertSame( '', $new_post->post_name );
		self::assertNotSame( 'source-custom-slug', $new_post->post_name );
		self::assertSame( 'draft', $new_post->post_status );
		self::assertSame( $user_id, (int) $new_post->post_author );
		self::assertSame( $parent_post_id, (int) $new_post->post_parent );
		self::assertSame( 12, $new_post->menu_order );
		self::assertSame( 'open', $new_post->comment_status );
		self::assertSame( 'open', $new_post->ping_status );
		self::assertSame( '', $new_post->post_password );
		self::assertNotSame( '2020-01-02 03:04:05', $new_post->post_date );
		self::assertGreaterThan( strtotime( '2020-01-02 03:04:05' ), strtotime( $new_post->post_date ) );
		self::assertSame( 'yes', get_post_meta( $new_id, '_custom_keep', true ) );
		foreach ( $excluded_meta_keys as $excluded_meta_key ) {
			self::assertSame( '', get_post_meta( $new_id, $excluded_meta_key, true ) );
		}
		self::assertSame( array( $category_id ), wp_get_object_terms( $new_id, 'category', array( 'fields' => 'ids' ) ) );

		self::assertSame( $new_id, wp_update_post( array( 'ID' => $new_id, 'post_status' => 'publish' ) ) );
		self::assertSame( 'copy-of-original', get_post( $new_id )->post_name );

		set_transient( 'pwmisc_clone_notice_' . $user_id, $new_id, 30 );
		ob_start();
		$feature->show_clone_notice();
		self::assertStringContainsString( 'Post cloned successfully.', (string) ob_get_clean() );
	}

	public function test_clone_post_keeps_polylang_language_without_copying_translation_identity(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		register_taxonomy(
			'language',
			'post',
			array(
				'public' => false,
				'_pll'   => true,
			)
		);
		register_taxonomy(
			'post_translations',
			'post',
			array(
				'public' => false,
				'_pll'   => true,
			)
		);

		$language_term    = wp_insert_term( 'English', 'language' );
		$translation_term = wp_insert_term( 'pll_123', 'post_translations' );
		$category_id      = self::factory()->category->create();
		$post_id          = self::factory()->post->create( array( 'post_title' => 'Translated source' ) );
		wp_set_object_terms( $post_id, array( $language_term['term_id'] ), 'language' );
		wp_set_object_terms( $post_id, array( $translation_term['term_id'] ), 'post_translations' );
		wp_set_object_terms( $post_id, array( $category_id ), 'category' );
		update_post_meta( $post_id, '_pll_sync_post', 'skip-me' );
		update_post_meta( $post_id, 'pll_custom_state', 'skip-me-too' );
		$GLOBALS['pwmisc_test_pll_post_languages'] = array( $post_id => 'en' );
		$GLOBALS['pwmisc_test_pll_post_translations'] = array(
			$post_id => array( 'en' => $post_id ),
		);

		try {
			$feature = new Clone_Post_Feature();
			$new_id  = $this->invoke_private( $feature, 'clone_post', array( get_post( $post_id ) ) );

			self::assertIsInt( $new_id );
			self::assertSame( 'en', $GLOBALS['pwmisc_test_pll_post_languages'][ $new_id ] ?? '' );
			self::assertSame( array(), wp_get_object_terms( $new_id, 'language', array( 'fields' => 'ids' ) ) );
			self::assertSame( array(), wp_get_object_terms( $new_id, 'post_translations', array( 'fields' => 'ids' ) ) );
			self::assertSame( array( $category_id ), wp_get_object_terms( $new_id, 'category', array( 'fields' => 'ids' ) ) );
			self::assertSame( '', get_post_meta( $new_id, '_pll_sync_post', true ) );
			self::assertSame( '', get_post_meta( $new_id, 'pll_custom_state', true ) );
			self::assertArrayNotHasKey( $new_id, $GLOBALS['pwmisc_test_pll_post_translations'] );
		} finally {
			unset( $GLOBALS['pwmisc_test_pll_post_languages'], $GLOBALS['pwmisc_test_pll_post_translations'] );
			unregister_taxonomy( 'language' );
			unregister_taxonomy( 'post_translations' );
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_clone_post_prefers_presswow_multilanguage_and_keeps_clone_ungrouped(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/pwmlang-functions.php';

		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$post_id = self::factory()->post->create( array( 'post_title' => 'PressWOW language source' ) );
		$GLOBALS['pwmisc_test_pwmlang_post_languages'] = array( $post_id => 'de' );
		$GLOBALS['pwmisc_test_pll_post_languages']     = array( $post_id => 'fr' );
		$GLOBALS['pwmisc_test_pwmlang_post_translations'] = array(
			$post_id => array( 'de' => $post_id ),
		);

		try {
			$feature = new Clone_Post_Feature();
			$new_id  = $this->invoke_private( $feature, 'clone_post', array( get_post( $post_id ) ) );

			self::assertIsInt( $new_id );
			self::assertSame( 'de', $GLOBALS['pwmisc_test_pwmlang_post_languages'][ $new_id ] ?? '' );
			self::assertArrayNotHasKey( $new_id, $GLOBALS['pwmisc_test_pwmlang_post_translations'] );
		} finally {
			unset(
				$GLOBALS['pwmisc_test_pwmlang_post_languages'],
				$GLOBALS['pwmisc_test_pwmlang_post_translations'],
				$GLOBALS['pwmisc_test_pll_post_languages']
			);
		}
	}

	public function test_clone_post_replaces_registered_single_meta_created_during_insert(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$meta_key = '_pwmisc_single_clone_test';
		register_post_meta(
			'post',
			$meta_key,
			array(
				'single' => true,
				'type'   => 'string',
			)
		);

		$post_id = self::factory()->post->create( array( 'post_title' => 'Single meta source' ) );
		update_post_meta( $post_id, $meta_key, 'source-value' );

		$seed_clone_meta = static function ( int $saved_post_id, \WP_Post $saved_post ) use ( $meta_key ): void {
			if ( str_starts_with( $saved_post->post_title, 'Copy of ' ) ) {
				update_post_meta( $saved_post_id, $meta_key, 'insert-hook-value' );
			}
		};
		add_action( 'save_post_post', $seed_clone_meta, 10, 2 );

		try {
			$feature = new Clone_Post_Feature();
			$new_id  = $this->invoke_private( $feature, 'clone_post', array( get_post( $post_id ) ) );

			self::assertIsInt( $new_id );
			self::assertSame( array( 'source-value' ), get_post_meta( $new_id, $meta_key, false ) );
		} finally {
			remove_action( 'save_post_post', $seed_clone_meta, 10 );
			unregister_post_meta( 'post', $meta_key );
		}
	}

	public function test_clone_post_preserves_backslashes_and_unicode_escape_sequences(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$single_key = '_pwmisc_clone_single_backslash';
		register_post_meta(
			'post',
			$single_key,
			array(
				'single' => true,
				'type'   => 'string',
			)
		);

		$tricky_title   = 'Title \\ double \\\\ quote \\" unicode \\u00fc';
		$tricky_content = '<!-- wp:paragraph --><p>\\ single \\\\ double \\" quote \\u00fc</p><!-- /wp:paragraph -->';
		$tricky_excerpt = 'Excerpt \\ \\\\ \\" \\u00fc';
		$tricky_meta    = 'Meta \\ \\\\ \\" \\u00fc';
		$tricky_array   = array(
			'escaped' => '\\u00fc',
			'double'  => '\\\\path\\"quoted\\"',
		);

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

		try {
			$feature = new Clone_Post_Feature();
			$new_id  = $this->invoke_private( $feature, 'clone_post', array( get_post( $post_id ) ) );

			self::assertIsInt( $new_id );
			$cloned = get_post( $new_id );
			self::assertInstanceOf( \WP_Post::class, $cloned );
			self::assertSame( 'Copy of ' . $tricky_title, $cloned->post_title );
			self::assertSame( $tricky_content, $cloned->post_content );
			self::assertSame( $tricky_excerpt, $cloned->post_excerpt );
			self::assertSame( $tricky_meta, get_post_meta( $new_id, '_pwmisc_clone_multi_backslash', true ) );
			self::assertSame( $tricky_meta, get_post_meta( $new_id, $single_key, true ) );
			self::assertSame( $tricky_array, get_post_meta( $new_id, '_pwmisc_clone_array_backslash', true ) );
		} finally {
			unregister_post_meta( 'post', $single_key );
		}
	}

	public function test_clone_post_requires_the_post_type_create_capability(): void {
		$post_type = 'pwmisc_clone_lock';
		register_post_type(
			$post_type,
			array(
				'public'       => false,
				'show_ui'      => true,
				'capabilities' => array(
					'create_posts' => 'pwmisc_create_restricted_posts',
				),
				'map_meta_cap' => true,
			)
		);

		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		$user = get_user_by( 'id', $user_id );
		self::assertInstanceOf( \WP_User::class, $user );
		$user->add_cap( 'pwmisc_create_restricted_posts' );
		$post_id = self::factory()->post->create(
			array(
				'post_type'  => $post_type,
				'post_title' => 'Restricted source',
			)
		);
		$user->remove_cap( 'pwmisc_create_restricted_posts' );
		$feature = new Clone_Post_Feature();

		try {
			self::assertTrue( current_user_can( 'edit_post', $post_id ) );
			self::assertFalse( current_user_can( 'pwmisc_create_restricted_posts' ) );
			self::assertSame( array(), $feature->add_clone_action( array(), get_post( $post_id ) ) );

			$redirect = $feature->handle_bulk_clone( 'edit.php', 'pwmisc_duplicate', array( $post_id ) );
			$query    = wp_parse_args( (string) wp_parse_url( $redirect, PHP_URL_QUERY ) );

			self::assertSame( '0', $query['pwmisc_duplicated'] );
			self::assertSame( '1', $query['pwmisc_duplicate_skipped'] );
		} finally {
			unregister_post_type( $post_type );
		}
	}

	public function test_clone_post_bulk_action_duplicates_eligible_posts_and_counts_skipped_items(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$category_id = self::factory()->category->create();
		$first_id    = self::factory()->post->create(
			array(
				'post_title'   => 'Bulk Source One',
				'post_content' => 'First content',
				'post_excerpt' => 'First excerpt',
				'post_status'  => 'publish',
			)
		);
		$second_id   = self::factory()->post->create(
			array(
				'post_title'   => 'Bulk Source Two',
				'post_content' => 'Second content',
				'post_excerpt' => 'Second excerpt',
				'post_status'  => 'publish',
			)
		);

		foreach ( array( $first_id, $second_id ) as $post_id ) {
			wp_set_object_terms( $post_id, array( $category_id ), 'category' );
			update_post_meta( $post_id, '_custom_keep', 'yes' );
		}

		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'Unsupported attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'text/plain',
			)
		);
		$feature       = new Clone_Post_Feature();
		$original_url  = 'edit.php?post_type=post';

		self::assertSame(
			$original_url,
			$feature->handle_bulk_clone( $original_url, 'edit', array( $first_id ) )
		);

		$redirect = $feature->handle_bulk_clone(
			$original_url,
			'pwmisc_duplicate',
			array( $first_id, $second_id, 999999, $attachment_id )
		);
		$query    = wp_parse_args( (string) wp_parse_url( $redirect, PHP_URL_QUERY ) );

		self::assertSame( '2', $query['pwmisc_duplicated'] );
		self::assertSame( '2', $query['pwmisc_duplicate_skipped'] );

		$copies = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'draft',
				'posts_per_page' => -1,
			)
		);
		self::assertCount( 2, $copies );

		$copies_by_title = array();
		foreach ( $copies as $copy ) {
			$copies_by_title[ $copy->post_title ] = $copy;
		}

		self::assertArrayHasKey( 'Copy of Bulk Source One', $copies_by_title );
		self::assertArrayHasKey( 'Copy of Bulk Source Two', $copies_by_title );

		$first_copy = $copies_by_title['Copy of Bulk Source One'];
		self::assertSame( 'draft', $first_copy->post_status );
		self::assertSame( 'First content', $first_copy->post_content );
		self::assertSame( 'First excerpt', $first_copy->post_excerpt );
		self::assertSame( 'yes', get_post_meta( $first_copy->ID, '_custom_keep', true ) );
		self::assertSame( array( $category_id ), wp_get_object_terms( $first_copy->ID, 'category', array( 'fields' => 'ids' ) ) );

		$second_copy = $copies_by_title['Copy of Bulk Source Two'];
		self::assertSame( 'draft', $second_copy->post_status );
		self::assertSame( 'Second content', $second_copy->post_content );
		self::assertSame( 'Second excerpt', $second_copy->post_excerpt );
		self::assertSame( 'yes', get_post_meta( $second_copy->ID, '_custom_keep', true ) );
		self::assertSame( array( $category_id ), wp_get_object_terms( $second_copy->ID, 'category', array( 'fields' => 'ids' ) ) );
	}

	public function test_clone_post_bulk_action_counts_capability_and_insert_failures_as_skipped(): void {
		$administrator_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$author_id        = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id          = self::factory()->post->create(
			array(
				'post_author' => $administrator_id,
				'post_status' => 'private',
			)
		);
		$feature          = new Clone_Post_Feature();

		wp_set_current_user( $author_id );
		$redirect = $feature->handle_bulk_clone( 'edit.php', 'pwmisc_duplicate', array( $post_id ) );
		$query    = wp_parse_args( (string) wp_parse_url( $redirect, PHP_URL_QUERY ) );
		self::assertSame( '0', $query['pwmisc_duplicated'] );
		self::assertSame( '1', $query['pwmisc_duplicate_skipped'] );

		wp_set_current_user( $administrator_id );
		$reject_insert = static function (): bool {
			return true;
		};
		add_filter( 'wp_insert_post_empty_content', $reject_insert );
		try {
			$redirect = $feature->handle_bulk_clone( 'edit.php', 'pwmisc_duplicate', array( $post_id ) );
		} finally {
			remove_filter( 'wp_insert_post_empty_content', $reject_insert );
		}

		$query = wp_parse_args( (string) wp_parse_url( $redirect, PHP_URL_QUERY ) );
		self::assertSame( '0', $query['pwmisc_duplicated'] );
		self::assertSame( '1', $query['pwmisc_duplicate_skipped'] );
	}

	public function test_clone_post_bulk_notices_report_success_partial_and_failure_results(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		delete_transient( 'pwmisc_clone_notice_' . $user_id );

		$feature = new Clone_Post_Feature();

		$_GET = array(
			'pwmisc_duplicated' => '2',
		);
		ob_start();
		$feature->show_clone_notice();
		$notice = (string) ob_get_clean();
		self::assertStringContainsString( 'notice-success', $notice );
		self::assertStringContainsString( '2 posts duplicated.', $notice );
		self::assertStringNotContainsString( 'skipped', $notice );

		$_GET = array(
			'pwmisc_duplicated'        => '1',
			'pwmisc_duplicate_skipped' => '2',
		);
		ob_start();
		$feature->show_clone_notice();
		$notice = (string) ob_get_clean();
		self::assertStringContainsString( 'notice-success', $notice );
		self::assertStringContainsString( '1 post duplicated.', $notice );
		self::assertStringContainsString( '2 posts skipped.', $notice );

		$_GET = array(
			'pwmisc_duplicated'        => '0',
			'pwmisc_duplicate_skipped' => '1',
		);
		ob_start();
		$feature->show_clone_notice();
		$notice = (string) ob_get_clean();
		self::assertStringContainsString( 'notice-error', $notice );
		self::assertStringContainsString( 'No posts were duplicated.', $notice );
		self::assertStringContainsString( '1 post skipped.', $notice );

		$_GET = array();
	}

	public function test_clone_post_admin_action_denies_invalid_requests(): void {
		$feature = new Clone_Post_Feature();
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		$_GET = array();
		$die  = $this->capture_wp_die(
			static function () use ( $feature ): void {
				$feature->handle_clone();
			}
		);
		self::assertSame( 'No post to clone.', $die->getMessage() );

		$_GET = array(
			'post'     => (string) $post_id,
			'_wpnonce' => 'invalid',
		);
		$die  = $this->capture_wp_die(
			static function () use ( $feature ): void {
				$feature->handle_clone();
			}
		);
		self::assertSame( 'Security check failed.', $die->getMessage() );

		$_GET = array(
			'post'     => '999999',
			'_wpnonce' => wp_create_nonce( 'pwmisc_clone_post_999999' ),
		);
		$die  = $this->capture_wp_die(
			static function () use ( $feature ): void {
				$feature->handle_clone();
			}
		);
		self::assertSame( 'Post not found.', $die->getMessage() );

		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber_id );
		$_GET = array(
			'post'     => (string) $post_id,
			'_wpnonce' => wp_create_nonce( 'pwmisc_clone_post_' . $post_id ),
		);
		$die  = $this->capture_wp_die(
			static function () use ( $feature ): void {
				$feature->handle_clone();
			}
		);
		self::assertSame( 'You are not allowed to clone this post.', $die->getMessage() );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'Attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'text/plain',
			)
		);
		$_GET = array(
			'post'     => (string) $attachment_id,
			'_wpnonce' => wp_create_nonce( 'pwmisc_clone_post_' . $attachment_id ),
		);
		$die  = $this->capture_wp_die(
			static function () use ( $feature ): void {
				$feature->handle_clone();
			}
		);
		self::assertSame( 'This post type does not support cloning.', $die->getMessage() );

		$_GET = array();
	}

	public function test_page_ordering_reorders_siblings_and_sets_query_controls(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$first  = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'A', 'menu_order' => 1 ) );
		$second = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'B', 'menu_order' => 2 ) );
		$third  = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'C', 'menu_order' => 3 ) );

		$feature = new Page_Ordering_Feature();

		self::assertTrue( $this->invoke_private( $feature, 'is_post_type_sortable', array( 'page' ) ) );
		self::assertTrue( $this->invoke_private( $feature, 'check_edit_others_caps', array( 'page' ) ) );

		$result = $this->invoke_private( $feature, 'page_ordering', array( $third, false, $first, 1, array( $third ) ) );

		self::assertIsObject( $result );
		self::assertSame( 1, get_post( $third )->menu_order );
		self::assertSame( 2, get_post( $first )->menu_order );
		self::assertSame( 3, get_post( $second )->menu_order );

		global $wp_query, $wp_the_query;
		$query        = new WP_Query();
		$wp_query     = $query;
		$wp_the_query = $query;
		$_GET['id'] = 'simple-page-ordering';
		$feature->filter_query( $query );
		self::assertSame( -1, $query->get( 'posts_per_page' ) );

		set_query_var( 'orderby', 'menu_order title' );
		$views = $feature->sort_by_order_link( array() );
		self::assertStringContainsString( 'Sort by Order', $views['byorder'] );
	}

	public function test_popup_matching_prepares_frontend_data_and_renders_template(): void {
		( new Popup_Post_Type() )->register();

		$popup_id = self::factory()->post->create(
			array(
				'post_type'    => Popup_Feature::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Popup',
				'post_content' => '<p>Hello popup</p>',
			)
		);
		update_post_meta( $popup_id, '_pwmisc_popup_show_on', 'url_parameter' );
		update_post_meta( $popup_id, '_pwmisc_popup_url_param_name', 'offer' );
		update_post_meta( $popup_id, '_pwmisc_popup_url_param_value', 'yes' );
		update_post_meta( $popup_id, '_pwmisc_popup_triggers', array( 'time_delay', 'scroll' ) );
		update_post_meta( $popup_id, '_pwmisc_popup_show_close_button', true );

		$_GET['offer'] = 'yes';
		$feature       = new Popup_Feature();

		self::assertSame( array( Popup_Feature::POST_TYPE => Popup_Feature::POST_TYPE ), $feature->register_polylang_post_type( array() ) );
		$feature->register_meta();

		$data = $this->invoke_private( $feature, 'prepare_popup_data', array( array( get_post( $popup_id ) ) ) );
		self::assertSame( $popup_id, $data[0]['id'] );
		self::assertSame( array( 'time_delay', 'scroll' ), $data[0]['triggers'] );
		self::assertTrue( $this->invoke_private( $feature, 'popup_matches_page', array( $popup_id ) ) );

		ob_start();
		$feature->render_popup_containers();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'pwmisc-popup-tpl-' . $popup_id, $html );
		self::assertStringContainsString( 'window.pwmiscPopupData', $html );
	}

	public function test_tab_away_small_behaviors(): void {
		update_option(
			'pwmisc_feature_tab_away_message_settings',
			array(
				'pwmisc_tab_away_text'  => 'Come back to {{site_title}}',
				'pwmisc_tab_away_timer' => 10,
			)
		);

		$tab = new Tab_Away_Feature();
		$tab->register_hooks();
		$tab->enqueue_scripts();

		self::assertTrue( wp_script_is( 'pwmisc-tab-away', 'registered' ) || wp_script_is( 'pwmisc-tab-away', 'enqueued' ) );
	}
}
