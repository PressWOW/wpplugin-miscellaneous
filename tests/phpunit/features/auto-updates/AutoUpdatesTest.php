<?php
/**
 * Tests for the Auto Updates feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\AutoUpdates;

use PressWOW\Miscellaneous\Features\AutoUpdates\Feature;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use PressWOW\Miscellaneous\Tests\Support\Traps_Wp_Die;
use WP_UnitTestCase;

final class AutoUpdatesTest extends WP_UnitTestCase {
	use Invokes_Private_Methods;
	use Traps_Wp_Die;

	protected function setUp(): void {
		parent::setUp();
		delete_option( 'pwmisc_auto_updates_first_seen' );
		delete_option( 'pwmisc_auto_updates_scheduled_time' );
		update_option(
			'pwmisc_feature_auto_updates_settings',
			array(
				'pwmisc_auto_updates_daily_time'        => '04:30',
				'pwmisc_auto_updates_core_major_delay'  => 1,
				'pwmisc_auto_updates_core_minor_delay'  => 0,
				'pwmisc_auto_updates_plugin_delay'      => 1,
				'pwmisc_auto_updates_theme_delay'       => 1,
				'pwmisc_auto_updates_translation_delay' => 1,
				'pwmisc_auto_updates_excluded_plugins'  => array( 'akismet/akismet.php' ),
				'pwmisc_auto_updates_excluded_themes'   => array( 'twentytwentyfour' ),
			)
		);
	}

	public function test_cron_schedule_and_first_seen_tracking_are_maintained(): void {
		global $wpdb;

		$feature = new Feature();

		$feature->ensure_cron_scheduled();

		self::assertNotFalse( wp_next_scheduled( 'pwmisc_auto_update_run' ) );
		self::assertSame( '04:30', get_option( 'pwmisc_auto_updates_scheduled_time' ) );

		$scheduled_autoload = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT autoload FROM {$wpdb->options} WHERE option_name = %s",
				'pwmisc_auto_updates_scheduled_time'
			)
		);
		self::assertContains( $scheduled_autoload, array( 'off', 'no' ) );

		$feature->track_plugin_first_seen(
			(object) array(
				'response' => array(
					'hello/hello.php' => (object) array( 'plugin' => 'hello/hello.php', 'new_version' => '2.0.0' ),
				),
			)
		);

		$first_seen = get_option( 'pwmisc_auto_updates_first_seen' );
		self::assertArrayHasKey( 'plugin:hello/hello.php:2.0.0', $first_seen );

		$first_seen_autoload = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT autoload FROM {$wpdb->options} WHERE option_name = %s",
				'pwmisc_auto_updates_first_seen'
			)
		);
		self::assertContains( $first_seen_autoload, array( 'off', 'no' ) );

		$this->invoke_private( $feature, 'sync_first_seen', array( 'plugin:', array() ) );
		self::assertSame( array(), get_option( 'pwmisc_auto_updates_first_seen' ) );
	}

	public function test_update_filters_honor_exclusions_and_delay_windows(): void {
		if ( ! defined( 'PWMISC_DOING_AUTO_UPDATE' ) ) {
			define( 'PWMISC_DOING_AUTO_UPDATE', true );
		}

		$feature = new Feature();

		self::assertFalse( $feature->block_default_auto_updates() );
		self::assertFalse( $feature->should_update_plugin( null, (object) array( 'plugin' => 'akismet/akismet.php', 'new_version' => '6.0' ) ) );
		self::assertFalse( $feature->should_update_theme( null, (object) array( 'theme' => 'twentytwentyfour', 'new_version' => '2.0' ) ) );

		update_option(
			'pwmisc_auto_updates_first_seen',
			array(
				'plugin:hello/hello.php:2.0.0'      => time() - ( 2 * DAY_IN_SECONDS ),
				'theme:twentytwentythree:2.0.0'     => time() - ( 2 * DAY_IN_SECONDS ),
				'translation:plugin:hello:de_DE:2026-05-26 00:00:00' => time() - ( 2 * DAY_IN_SECONDS ),
				'core:major:7.0'                    => time() - ( 2 * DAY_IN_SECONDS ),
			)
		);

		self::assertTrue( $feature->should_update_plugin( null, (object) array( 'plugin' => 'hello/hello.php', 'new_version' => '2.0.0' ) ) );
		self::assertTrue( $feature->should_update_theme( null, (object) array( 'theme' => 'twentytwentythree', 'new_version' => '2.0.0' ) ) );
		self::assertTrue( $feature->should_update_translation( null, (object) array( 'type' => 'plugin', 'slug' => 'hello', 'language' => 'de_DE', 'updated' => '2026-05-26 00:00:00' ) ) );
		self::assertTrue( $feature->should_update_core( null, (object) array( 'current' => '7.0' ) ) );
	}

	public function test_major_core_update_detection(): void {
		$feature = new Feature();

		self::assertTrue( $this->invoke_private( $feature, 'is_major_core_update', array( '6.9.4', '7.0' ) ) );
		self::assertFalse( $this->invoke_private( $feature, 'is_major_core_update', array( '7.0', '7.0.1' ) ) );
	}

	public function test_transient_tracking_records_themes_core_and_translations(): void {
		$feature      = new Feature();
		$next_version = ( (int) get_bloginfo( 'version' ) + 1 ) . '.0';

		update_option(
			'pwmisc_auto_updates_first_seen',
			array(
				'theme:stale-theme:1.0.0' => time() - DAY_IN_SECONDS,
				'core:major:6.9'          => time() - DAY_IN_SECONDS,
			)
		);

		$feature->track_theme_first_seen(
			(object) array(
				'response'     => array(
					'twentytwentysix' => array( 'new_version' => '2.0.0' ),
				),
				'translations' => array(
					array(
						'type'     => 'theme',
						'slug'     => 'twentytwentysix',
						'language' => 'de_DE',
						'updated'  => '2026-05-26 00:00:00',
					),
				),
			)
		);

		$first_seen = get_option( 'pwmisc_auto_updates_first_seen' );
		self::assertArrayHasKey( 'theme:twentytwentysix:2.0.0', $first_seen );
		self::assertArrayNotHasKey( 'theme:stale-theme:1.0.0', $first_seen );
		self::assertArrayHasKey( 'translation:theme:twentytwentysix:de_DE:2026-05-26 00:00:00', $first_seen );

		$feature->track_core_first_seen(
			(object) array(
				'updates' => array(
					(object) array( 'response' => 'latest', 'current' => get_bloginfo( 'version' ) ),
					(object) array( 'response' => 'upgrade', 'current' => $next_version ),
					(object) array( 'response' => 'upgrade', 'current' => '' ),
				),
			)
		);

		$first_seen = get_option( 'pwmisc_auto_updates_first_seen' );
		self::assertArrayHasKey( 'core:major:' . $next_version, $first_seen );
		self::assertArrayNotHasKey( 'core:major:6.9', $first_seen );
	}

	public function test_delay_filters_reject_unknown_first_seen_and_allow_zero_delay(): void {
		$feature = new Feature();

		update_option(
			'pwmisc_feature_auto_updates_settings',
			array(
				'pwmisc_auto_updates_core_major_delay'  => 0,
				'pwmisc_auto_updates_core_minor_delay'  => 1,
				'pwmisc_auto_updates_plugin_delay'      => 1,
				'pwmisc_auto_updates_theme_delay'       => 1,
				'pwmisc_auto_updates_translation_delay' => 0,
				'pwmisc_auto_updates_excluded_plugins'  => array(),
				'pwmisc_auto_updates_excluded_themes'   => array(),
			)
		);
		delete_option( 'pwmisc_auto_updates_first_seen' );

		self::assertFalse( $feature->should_update_plugin( null, (object) array( 'plugin' => 'hello/hello.php', 'new_version' => '2.0.0' ) ) );
		self::assertFalse( $feature->should_update_theme( null, (object) array( 'theme' => 'twentytwentysix', 'new_version' => '2.0.0' ) ) );
		self::assertFalse( $feature->should_update_core( null, (object) array( 'current' => get_bloginfo( 'version' ) . '.1' ) ) );
		self::assertTrue( $feature->should_update_core( null, (object) array( 'current' => '8.0' ) ) );
		self::assertTrue( $feature->should_update_translation( null, (object) array( 'type' => 'plugin', 'slug' => 'hello', 'language' => 'de_DE', 'updated' => 'now' ) ) );
	}

	public function test_admin_notice_deactivation_and_invalid_schedule_branches(): void {
		$feature = new Feature();

		update_option(
			'pwmisc_feature_auto_updates_settings',
			array( 'pwmisc_auto_updates_daily_time' => 'not-a-time' )
		);
		$feature->ensure_cron_scheduled();
		self::assertFalse( wp_next_scheduled( 'pwmisc_auto_update_run' ) );

		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'pwmisc_auto_update_run' );
		update_option( 'pwmisc_auto_updates_first_seen', array( 'plugin:test:1.0' => time() ) );
		update_option( 'pwmisc_auto_updates_scheduled_time', '03:00' );

		$feature->handle_deactivation( array( 'auto-updates' ), array() );

		self::assertFalse( wp_next_scheduled( 'pwmisc_auto_update_run' ) );
		self::assertFalse( get_option( 'pwmisc_auto_updates_first_seen' ) );
		self::assertFalse( get_option( 'pwmisc_auto_updates_scheduled_time' ) );

		set_current_screen( 'tools' );
		$_GET = array( 'pwmisc_updated' => '1' );

		ob_start();
		$feature->show_update_notice();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'Auto updates completed successfully.', $html );

		set_current_screen( 'dashboard' );
		$_GET = array( 'pwmisc_updated' => '1' );
		ob_start();
		$feature->show_update_notice();
		self::assertSame( '', (string) ob_get_clean() );

		$_GET = array();
		set_current_screen( 'front' );

		$feature->handle_deactivation( 'auto-updates', array() );
	}

	public function test_run_now_handler_noops_and_denies_users_without_update_capability(): void {
		$feature = new Feature();

		$_GET = array();
		$feature->handle_run_now();

		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber_id );

		$_GET = array(
			'pwmisc_run_updates' => '1',
			'_wpnonce'           => wp_create_nonce( 'pwmisc_run_updates' ),
		);
		$_REQUEST = $_GET;

		$die = $this->capture_wp_die(
			static function () use ( $feature ): void {
				$feature->handle_run_now();
			}
		);

		self::assertSame( 'You do not have permission to run updates.', $die->getMessage() );

		$_GET = array();
		$_REQUEST = array();
	}

	public function test_cron_scheduling_avoids_frontend_init_and_widened_hooks_handle_mixed_inputs(): void {
		$feature = new Feature();
		$feature->register_hooks();
		$feature->register_admin_hooks();

		if ( ! wp_doing_cron() && ( ! defined( 'WP_CLI' ) || ! WP_CLI ) ) {
			self::assertFalse( has_action( 'init', array( $feature, 'ensure_cron_scheduled' ) ) );
		}
		self::assertGreaterThan( 0, has_action( 'admin_init', array( $feature, 'ensure_cron_scheduled' ) ) );
		self::assertGreaterThan( 0, has_action( 'update_option_pwmisc_feature_auto_updates_settings', array( $feature, 'ensure_cron_scheduled' ) ) );

		// Widened core hook callbacks must safely ignore unexpected payload shapes.
		$feature->track_plugin_first_seen( false );
		$feature->track_theme_first_seen( null );
		$feature->track_core_first_seen( array() );
		self::assertNull( $feature->should_update_plugin( null, 'not-an-object' ) );
		self::assertNull( $feature->should_update_theme( null, 'not-an-object' ) );
		self::assertNull( $feature->should_update_core( null, 'not-an-object' ) );
		self::assertNull( $feature->should_update_translation( null, 'not-an-object' ) );

		// Capability check must require both manage_options and update_plugins before nonce verification.
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$editor    = get_user_by( 'id', $editor_id );
		self::assertInstanceOf( \WP_User::class, $editor );
		$editor->add_cap( 'manage_options' );
		wp_set_current_user( $editor_id );

		$_GET = array(
			'pwmisc_run_updates' => '1',
			'_wpnonce'           => 'invalid',
		);
		try {
			$die = $this->capture_wp_die(
				static function () use ( $feature ): void {
					$feature->handle_run_now();
				}
			);
			self::assertSame( 'You do not have permission to run updates.', $die->getMessage() );
		} finally {
			$_GET = array();
		}
	}
}
