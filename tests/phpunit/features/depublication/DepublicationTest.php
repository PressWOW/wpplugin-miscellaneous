<?php
/**
 * Tests for the Depublication feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\Depublication;

use PressWOW\Miscellaneous\Features\Depublication\Cron_Handler;
use PressWOW\Miscellaneous\Features\Depublication\Date_Column;
use PressWOW\Miscellaneous\Features\Depublication\Feature;
use PressWOW\Miscellaneous\Features\Depublication\Meta_Handler;
use WP_UnitTestCase;

final class DepublicationTest extends WP_UnitTestCase {

	public function test_meta_handler_sanitizes_stores_and_converts_iso_offsets_to_site_timezone(): void {
		$original_tz  = get_option( 'timezone_string' );
		$original_gmt = get_option( 'gmt_offset' );
		$handler      = new Meta_Handler();
		$post_id      = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		update_option( 'timezone_string', 'Europe/Zurich' );
		try {
			self::assertSame( '2026-05-26T10:30:00', $handler->sanitize_depublication_date( '2026-05-26 10:30:00' ) );
			self::assertSame( '2026-06-15T12:00:00', $handler->sanitize_depublication_date( '2026-06-15T10:00:00Z' ) );
			self::assertSame( '2026-06-15T12:00:00', $handler->sanitize_depublication_date( '2026-06-15T10:00:00.123Z' ) );
			self::assertSame( '2026-06-15T16:00:00', $handler->sanitize_depublication_date( '2026-06-15T10:00:00-04:00' ) );
			self::assertSame( '2026-01-15T11:00:00', $handler->sanitize_depublication_date( '2026-01-15T10:00:00Z' ) );
			self::assertSame( '2026-06-15T10:30:00', $handler->sanitize_depublication_date( '2026-06-15T10:30:00' ) );
			self::assertSame( '', $handler->sanitize_depublication_date( '2026-02-30T10:00:00' ) );
			self::assertSame( '', $handler->sanitize_depublication_date( 'not a date' ) );
			self::assertSame( '', $handler->sanitize_depublication_date( array( 'invalid' ) ) );
		} finally {
			update_option( 'timezone_string', $original_tz );
			update_option( 'gmt_offset', $original_gmt );
		}

		Meta_Handler::update_depublication_date( $post_id, '2026-05-26T10:30:00' );
		self::assertSame( '2026-05-26T10:30:00', Meta_Handler::get_depublication_date( $post_id ) );

		Meta_Handler::update_depublication_date( $post_id, '' );
		self::assertSame( '', Meta_Handler::get_depublication_date( $post_id ) );
	}

	public function test_supported_post_types_exclude_media_and_block_templates(): void {
		global $wp_post_types;

		$excluded = array( 'attachment', 'wp_template', 'wp_template_part' );
		$previous = array();
		$injected = array();

		foreach ( $excluded as $post_type ) {
			if ( isset( $wp_post_types[ $post_type ] ) ) {
				$previous[ $post_type ]              = $wp_post_types[ $post_type ]->public;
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

	public function test_date_column_appends_formatted_depublication_date(): void {
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_post_meta( $post_id, Meta_Handler::META_KEY, '2026-05-26T10:30:00' );

		$status = ( new Date_Column() )->append_depublication_status( 'Published', get_post( $post_id ), 'date', 'list' );

		self::assertStringContainsString( 'Published<br />', $status );
		self::assertStringContainsString( 'Depubl.:', $status );
	}

	public function test_cron_schedules_on_demand_uses_single_meta_join_and_handles_update_failures(): void {
		global $wpdb;

		wp_unschedule_hook( Cron_Handler::HOOK );

		$meta_handler = new Meta_Handler();
		$cron_handler = new Cron_Handler();
		$meta_handler->register_hooks();
		$cron_handler->register_hooks();

		$schedules = Cron_Handler::register_schedule( array() );
		self::assertSame( 60, $schedules[ Cron_Handler::SCHEDULE ]['interval'] );
		self::assertFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		$due_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_date'   => current_time( 'mysql' ),
			)
		);
		Meta_Handler::update_depublication_date( $due_id, '2000-01-01T00:00:00' );
		self::assertNotFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		Meta_Handler::update_depublication_date( $due_id, '' );
		self::assertFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		Meta_Handler::update_depublication_date( $due_id, '2000-01-01T00:00:00' );
		self::assertNotFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		$depublished_count = 0;
		$count_listener    = static function () use ( &$depublished_count ): void {
			++$depublished_count;
		};
		$captured_sql = array();
		$sql_listener = static function ( string $sql ) use ( &$captured_sql ): string {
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

		$cron_handler->process_depublications();
		self::assertSame( 'pending', get_post_status( $due_id ) );
		self::assertSame( '', get_post_meta( $due_id, Meta_Handler::META_KEY, true ) );
		self::assertFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		$future_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		Meta_Handler::update_depublication_date( $future_id, '2099-01-01T00:00:00' );
		self::assertNotFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		// Moving the only scheduled post back to draft unschedules cron; republishing reschedules it.
		wp_update_post( array( 'ID' => $future_id, 'post_status' => 'draft' ) );
		self::assertFalse( wp_next_scheduled( Cron_Handler::HOOK ) );
		wp_update_post( array( 'ID' => $future_id, 'post_status' => 'publish' ) );
		self::assertNotFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		$cron_handler->handle_deactivation( 'other-feature' );
		self::assertNotFalse( wp_next_scheduled( Cron_Handler::HOOK ) );

		$cron_handler->handle_deactivation( Cron_Handler::FEATURE_SLUG );
		self::assertFalse( wp_next_scheduled( Cron_Handler::HOOK ) );
	}

	public function test_enforces_post_type_publish_and_per_post_edit_capabilities_and_editor_gating(): void {
		register_post_type(
			'pwmisc_event',
			array(
				'public'          => true,
				'capability_type' => array( 'pwmisc_event', 'pwmisc_events' ),
				'map_meta_cap'    => true,
			)
		);

		$admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );

		try {
			wp_set_current_user( $editor_id );
			self::assertFalse( Meta_Handler::user_can_configure_post_type( 'pwmisc_event' ) );

			$admin = get_user_by( 'id', $admin_id );
			self::assertInstanceOf( \WP_User::class, $admin );
			$admin->add_cap( 'publish_pwmisc_events' );
			wp_set_current_user( $admin_id );
			self::assertTrue( Meta_Handler::user_can_configure_post_type( 'pwmisc_event' ) );
		} finally {
			unregister_post_type( 'pwmisc_event' );
		}

		$others_post = self::factory()->post->create( array( 'post_author' => $admin_id, 'post_status' => 'publish' ) );
		$own_post    = self::factory()->post->create( array( 'post_author' => $author_id, 'post_status' => 'publish' ) );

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

		$feature = new Feature();
		$feature->register_hooks();
		$feature->register_admin_hooks();

		set_current_screen( 'post' );
		$GLOBALS['current_screen']->post_type = 'post';
		wp_dequeue_script( 'pwmisc-depublication-editor' );
		$_GET['post'] = (string) $others_post;
		try {
			$feature->enqueue_editor_assets();
			self::assertFalse( wp_script_is( 'pwmisc-depublication-editor', 'enqueued' ) );

			wp_set_current_user( $admin_id );
			unset( $_GET['post'] );
			$feature->enqueue_editor_assets();
			self::assertTrue( wp_script_is( 'pwmisc-depublication-editor', 'enqueued' ) );

			wp_dequeue_script( 'pwmisc-depublication-editor' );
			$GLOBALS['current_screen']->post_type = 'attachment';
			$feature->enqueue_editor_assets();
			self::assertFalse( wp_script_is( 'pwmisc-depublication-editor', 'enqueued' ) );
		} finally {
			unset( $_GET['post'] );
			set_current_screen( 'front' );
		}
	}
}
