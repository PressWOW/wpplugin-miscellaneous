<?php
/**
 * Tests for the Depublication feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\Depublication;

use PressWOW\Miscellaneous\Features\Depublication\Classic_Meta_Box;
use PressWOW\Miscellaneous\Features\Depublication\Cron_Handler;
use PressWOW\Miscellaneous\Features\Depublication\Date_Column;
use PressWOW\Miscellaneous\Features\Depublication\Feature;
use PressWOW\Miscellaneous\Features\Depublication\Meta_Handler;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use WP_UnitTestCase;

final class DepublicationTest extends WP_UnitTestCase {
	use Invokes_Private_Methods;

	public function test_meta_handler_sanitizes_and_stores_supported_post_dates(): void {
		$handler = new Meta_Handler();
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		self::assertSame( '2026-05-26T10:30:00', $handler->sanitize_depublication_date( '2026-05-26 10:30:00' ) );
		self::assertSame( '', $handler->sanitize_depublication_date( 'not a date' ) );

		Meta_Handler::update_depublication_date( $post_id, '2026-05-26T10:30:00' );
		self::assertSame( '2026-05-26T10:30:00', Meta_Handler::get_depublication_date( $post_id ) );

		Meta_Handler::update_depublication_date( $post_id, '' );
		self::assertSame( '', Meta_Handler::get_depublication_date( $post_id ) );
	}

	public function test_supported_post_types_exclude_media_and_block_templates(): void {
		global $wp_post_types;

		$excluded = array(
			'attachment',
			'wp_template',
			'wp_template_part',
		);
		$previous = array();
		$injected = array();

		foreach ( $excluded as $post_type ) {
			if ( isset( $wp_post_types[ $post_type ] ) ) {
				$previous[ $post_type ] = $wp_post_types[ $post_type ]->public;
				$wp_post_types[ $post_type ]->public = true;
			} else {
				$wp_post_types[ $post_type ]         = new \stdClass();
				$wp_post_types[ $post_type ]->name   = $post_type;
				$wp_post_types[ $post_type ]->public = true;
				$injected[]                          = $post_type;
			}
		}

		try {
			$supported = Meta_Handler::get_supported_post_types();

			foreach ( $excluded as $post_type ) {
				self::assertNotContains( $post_type, $supported );
			}
		} finally {
			foreach ( $previous as $post_type => $is_public ) {
				$wp_post_types[ $post_type ]->public = $is_public;
			}

			foreach ( $injected as $post_type ) {
				unset( $wp_post_types[ $post_type ] );
			}
		}
	}

	public function test_cron_process_moves_due_posts_to_pending_and_clears_meta(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_date'   => current_time( 'mysql' ),
			)
		);
		update_post_meta( $post_id, Meta_Handler::META_KEY, '2000-01-01T00:00:00' );

		$cron      = new Cron_Handler();
		$schedules = $cron->add_cron_schedule( array() );

		self::assertSame( 60, $schedules[ Cron_Handler::SCHEDULE ]['interval'] );

		$cron->process_depublications();

		self::assertSame( 'pending', get_post_status( $post_id ) );
		self::assertSame( '', get_post_meta( $post_id, Meta_Handler::META_KEY, true ) );
	}

	public function test_date_column_appends_formatted_depublication_date(): void {
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_post_meta( $post_id, Meta_Handler::META_KEY, '2026-05-26T10:30:00' );

		$status = ( new Date_Column() )->append_depublication_status( 'Published', get_post( $post_id ), 'date', 'list' );

		self::assertStringContainsString( 'Published<br />', $status );
		self::assertStringContainsString( 'Depubl.:', $status );
	}

	public function test_classic_meta_box_renders_and_saves_enabled_or_disabled_dates(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		Meta_Handler::update_depublication_date( $post_id, '2026-05-26T10:30:00' );

		$box = new Classic_Meta_Box();

		ob_start();
		$box->render( get_post( $post_id ) );
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'Plan depublication', $html );
		self::assertStringContainsString( '2026-05-26T10:30:00', $html );

		$_POST[ Classic_Meta_Box::NONCE_FIELD ] = wp_create_nonce( Classic_Meta_Box::NONCE_ACTION );
		$_POST['pwmisc_depublication_enabled']  = '0';
		$_POST['pwmisc_depublication_date']     = '';
		$_GET['meta-box-loader']                = '1';
		$box->save_meta( $post_id );
		unset( $_GET['meta-box-loader'] );

		self::assertSame( '2026-05-26T10:30:00', Meta_Handler::get_depublication_date( $post_id ) );

		$_POST['pwmisc_depublication_enabled'] = '';
		$box->save_meta( $post_id );

		self::assertSame( '2026-05-26T10:30:00', Meta_Handler::get_depublication_date( $post_id ) );

		$_POST['pwmisc_depublication_enabled']       = '1';
		$_POST['pwmisc_depublication_date']          = '2026-05-27 11:45:00';
		$box->save_meta( $post_id );

		self::assertSame( '2026-05-27 11:45:00', Meta_Handler::get_depublication_date( $post_id ) );

		$_POST['pwmisc_depublication_enabled'] = '0';
		$box->save_meta( $post_id );

		self::assertSame( '', Meta_Handler::get_depublication_date( $post_id ) );
	}

	public function test_feature_editor_assets_require_supported_screen_and_capability(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$feature = new Feature();
		$feature->register_hooks();
		$feature->register_admin_hooks();

		set_current_screen( 'post' );
		$GLOBALS['current_screen']->post_type = 'post';

		self::assertTrue( $this->invoke_private( $feature, 'is_public_post_type' ) );

		$feature->enqueue_editor_assets();

		self::assertTrue( wp_script_is( 'pwmisc-depublication-editor', 'enqueued' ) );
	}

	public function test_meta_handler_ignores_unsupported_updates_and_registers_meta(): void {
		$handler = new Meta_Handler();
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$handler->register_hooks();
		$handler->register_meta();
		update_post_meta( $page_id, Meta_Handler::META_KEY, '2026-05-26T10:30:00' );
		$handler->handle_meta_update( 1, $page_id, Meta_Handler::META_KEY, '2026-05-26T10:30:00' );

		self::assertSame( '2026-05-26T10:30:00', Meta_Handler::get_depublication_date( $page_id ) );

		$handler->handle_meta_update( 1, $page_id, Meta_Handler::META_KEY, '' );
		self::assertFalse( wp_next_scheduled( Cron_Handler::HOOK, array( $page_id ) ) );

		$handler->handle_meta_delete( array(), $page_id, Meta_Handler::META_KEY, '' );
		self::assertFalse( wp_next_scheduled( Cron_Handler::HOOK, array( $page_id ) ) );
	}

	public function test_custom_post_type_publish_capability_and_back_compat_metabox_flag(): void {
		global $wp_meta_boxes;

		register_post_type(
			'pwmisc_event',
			array(
				'public'          => true,
				'capability_type' => array( 'pwmisc_event', 'pwmisc_events' ),
				'map_meta_cap'    => true,
			)
		);

		try {
			$post_type_object = get_post_type_object( 'pwmisc_event' );
			self::assertNotNull( $post_type_object );
			self::assertSame( 'publish_pwmisc_events', $post_type_object->cap->publish_posts );

			$admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
			$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );

			wp_set_current_user( $editor_id );
			self::assertFalse( Meta_Handler::user_can_configure_post_type( 'pwmisc_event' ) );

			$admin = get_user_by( 'id', $admin_id );
			self::assertInstanceOf( \WP_User::class, $admin );
			$admin->add_cap( 'publish_pwmisc_events' );
			wp_set_current_user( $admin_id );
			self::assertTrue( Meta_Handler::user_can_configure_post_type( 'pwmisc_event' ) );

			$box = new Classic_Meta_Box();
			$box->add_meta_box();
			self::assertArrayHasKey( '__back_compat_meta_box', $wp_meta_boxes['pwmisc_event']['side']['default']['pwmisc-depublication']['args'] ?? array() );
			self::assertTrue( $wp_meta_boxes['pwmisc_event']['side']['default']['pwmisc-depublication']['args']['__back_compat_meta_box'] );
		} finally {
			unregister_post_type( 'pwmisc_event' );
		}
	}

	public function test_sanitize_depublication_date_converts_iso_offsets_to_site_timezone(): void {
		$original_tz = get_option( 'timezone_string' );
		$original_gmt = get_option( 'gmt_offset' );
		$handler     = new Meta_Handler();

		update_option( 'timezone_string', 'Europe/Zurich' );
		try {
			self::assertSame( '2026-06-15T12:00:00', $handler->sanitize_depublication_date( '2026-06-15T10:00:00Z' ) );
			self::assertSame( '2026-06-15T12:00:00', $handler->sanitize_depublication_date( '2026-06-15T10:00:00.123Z' ) );
			self::assertSame( '2026-06-15T16:00:00', $handler->sanitize_depublication_date( '2026-06-15T10:00:00-04:00' ) );
			self::assertSame( '2026-01-15T11:00:00', $handler->sanitize_depublication_date( '2026-01-15T10:00:00Z' ) );
			self::assertSame( '2026-06-15T10:30:00', $handler->sanitize_depublication_date( '2026-06-15T10:30:00' ) );
			self::assertSame( '', $handler->sanitize_depublication_date( array( 'invalid' ) ) );
		} finally {
			update_option( 'timezone_string', $original_tz );
			update_option( 'gmt_offset', $original_gmt );
		}
	}

	public function test_cron_schedules_on_demand_uses_single_meta_join_and_handles_update_failures(): void {
		global $wpdb;

		wp_unschedule_hook( Cron_Handler::HOOK );

		$meta_handler = new Meta_Handler();
		$cron_handler = new Cron_Handler();
		$meta_handler->register_hooks();
		$cron_handler->register_hooks();

		// Frontend init must not eagerly schedule depublication cron without scheduled posts.
		self::assertFalse( has_action( 'init', array( $cron_handler, 'ensure_scheduled' ) ) );
		self::assertFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		$due_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_date'   => current_time( 'mysql' ),
			)
		);
		Meta_Handler::update_depublication_date( $due_id, '2000-01-01T00:00:00' );
		self::assertNotFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		// Clearing the last scheduled date unschedules the cron hook.
		Meta_Handler::update_depublication_date( $due_id, '' );
		self::assertFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		// Failed wp_update_post must leave depublication meta intact, skip action, and keep cron scheduled.
		Meta_Handler::update_depublication_date( $due_id, '2000-01-01T00:00:00' );
		self::assertNotFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		$depublished_count = 0;
		$count_listener    = static function () use ( &$depublished_count ): void {
			++$depublished_count;
		};
		$captured_sql      = array();
		$sql_listener      = static function ( string $sql ) use ( &$captured_sql ): string {
			$captured_sql[] = $sql;
			return $sql;
		};

		add_action( 'pwmisc_post_depublished', $count_listener );
		add_filter( 'posts_request', $sql_listener );
		add_filter( 'wp_insert_post_empty_content', '__return_true' );

		try {
			$cron_handler->process_depublications();
		} finally {
			remove_filter( 'wp_insert_post_empty_content', '__return_true' );
			remove_filter( 'posts_request', $sql_listener );
			remove_action( 'pwmisc_post_depublished', $count_listener );
		}

		self::assertNotEmpty( $captured_sql );
		self::assertSame( 1, substr_count( $captured_sql[0], 'JOIN ' . $wpdb->postmeta ) );
		self::assertSame( 'publish', get_post_status( $due_id ) );
		self::assertSame( '2000-01-01T00:00:00', get_post_meta( $due_id, Meta_Handler::META_KEY, true ) );
		self::assertSame( 0, $depublished_count );
		self::assertNotFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		// When update succeeds and no dates remain, cron unschedules itself.
		$cron_handler->process_depublications();
		self::assertSame( 'pending', get_post_status( $due_id ) );
		self::assertSame( '', get_post_meta( $due_id, Meta_Handler::META_KEY, true ) );
		self::assertFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		// Deactivation also unschedules cron even while future dates remain.
		$future_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		Meta_Handler::update_depublication_date( $future_id, '2099-01-01T00:00:00' );
		self::assertNotFalse( wp_next_scheduled( Cron_Handler::HOOK ) );
		$cron_handler->handle_deactivation( array( Cron_Handler::FEATURE_SLUG ), array() );
		self::assertFalse( wp_next_scheduled( Cron_Handler::HOOK ) );
	}

	public function test_depublication_enforces_per_post_edit_capability(): void {
		$admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );

		$others_post = self::factory()->post->create(
			array(
				'post_author' => $admin_id,
				'post_status' => 'publish',
			)
		);
		$own_post = self::factory()->post->create(
			array(
				'post_author' => $author_id,
				'post_status' => 'publish',
			)
		);

		$meta_handler = new Meta_Handler();
		$meta_handler->register_meta();

		wp_set_current_user( $author_id );
		self::assertTrue( Meta_Handler::user_can_configure_post( $own_post ) );
		self::assertFalse( Meta_Handler::user_can_configure_post( $others_post ) );

		$registered = get_registered_meta_keys( 'post', 'post' );
		$auth_cb    = $registered[ Meta_Handler::META_KEY ]['auth_callback'] ?? null;
		self::assertIsCallable( $auth_cb );
		self::assertTrue( $auth_cb( false, Meta_Handler::META_KEY, $own_post ) );
		self::assertFalse( $auth_cb( false, Meta_Handler::META_KEY, $others_post ) );

		// Classic_Meta_Box::save_meta() must refuse saving on a post the author cannot edit.
		$_POST[ Classic_Meta_Box::NONCE_FIELD ] = wp_create_nonce( Classic_Meta_Box::NONCE_ACTION );
		$_POST['pwmisc_depublication_enabled']  = '1';
		$_POST['pwmisc_depublication_date']     = '2026-07-01T12:00:00';
		( new Classic_Meta_Box() )->save_meta( $others_post );
		unset( $_POST[ Classic_Meta_Box::NONCE_FIELD ], $_POST['pwmisc_depublication_enabled'], $_POST['pwmisc_depublication_date'] );

		self::assertSame( '', Meta_Handler::get_depublication_date( $others_post ) );

		// Editor asset enqueueing must also deny a post the current user cannot edit.
		$feature = new Feature();
		set_current_screen( 'post' );
		$GLOBALS['current_screen']->post_type = 'post';
		wp_dequeue_script( 'pwmisc-depublication-editor' );
		$_GET['post'] = (string) $others_post;
		try {
			$feature->enqueue_editor_assets();
			self::assertFalse( wp_script_is( 'pwmisc-depublication-editor', 'enqueued' ) );
		} finally {
			unset( $_GET['post'] );
			set_current_screen( 'front' );
		}
	}
}
