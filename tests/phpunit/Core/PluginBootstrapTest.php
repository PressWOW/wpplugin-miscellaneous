<?php
/**
 * Integration coverage for plugin kernel boot, deactivation crons, and uninstall cleanup.
 *
 * @package PressWOW\Miscellaneous\Tests\Core
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Core;

use PressWOW\Miscellaneous\Features\Depublication\Cron_Handler as Depublication_Cron_Handler;
use PressWOW\Miscellaneous\Features\Depublication\Meta_Handler as Depublication_Meta_Handler;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Feature as Smtp_Feature;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\PostTypes\Email_Log_Post_Type;
use PressWOW\Miscellaneous\Features\Popup\Feature as Popup_Feature;
use PressWOW\Miscellaneous\Features\Popup\PostTypes\Popup_Post_Type;
use PressWOW\Miscellaneous\Features\ReusableBlocks\Feature as Reusable_Blocks_Feature;
use PressWOW\Miscellaneous\Features\ReusableBlocks\PostTypes\Reusable_Block_Post_Type;
use PressWOW\Miscellaneous\Generated\Plugin_Kernel;
use PressWOW\Miscellaneous\Plugin;
use WP_UnitTestCase;

final class PluginBootstrapTest extends WP_UnitTestCase {

	public function test_kernel_boots_plugin_and_registers_admin_action_links(): void {
		self::assertTrue( Plugin_Kernel::check_requirements() );
		self::assertTrue( Plugin_Kernel::load_autoloader() );

		$instance_prop     = new \ReflectionProperty( Plugin::class, 'instance' );
		$original_instance = $instance_prop->getValue();
		$instance_prop->setValue( null, null );
		set_current_screen( 'plugins' );

		try {
			Plugin_Kernel::boot();

			$links = apply_filters( 'plugin_action_links_' . PWMISC_BASENAME, array( '<a href="#">Deactivate</a>' ) );

			self::assertStringContainsString( 'pwmisc-features', $links[0] );
			self::assertStringContainsString( 'Deactivate', $links[1] );
		} finally {
			set_current_screen( 'front' );
			$instance_prop->setValue( null, $original_instance );
		}
	}

	public function test_deactivation_unschedules_all_four_cron_hooks(): void {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'pwmisc_auto_update_run' );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', Depublication_Cron_Handler::HOOK );
		wp_schedule_single_event( time() + HOUR_IN_SECONDS, Smtp_Feature::CRON_HOOK, array( 123 ) );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Smtp_Feature::CLEANUP_CRON_HOOK );

		self::assertNotFalse( wp_next_scheduled( 'pwmisc_auto_update_run' ) );
		self::assertNotFalse( wp_next_scheduled( Depublication_Cron_Handler::HOOK ) );
		self::assertNotFalse( wp_next_scheduled( Smtp_Feature::CRON_HOOK, array( 123 ) ) );
		self::assertNotFalse( wp_next_scheduled( Smtp_Feature::CLEANUP_CRON_HOOK ) );

		\pwmisc_deactivate();

		self::assertFalse( wp_next_scheduled( 'pwmisc_auto_update_run' ) );
		self::assertFalse( wp_next_scheduled( Depublication_Cron_Handler::HOOK ) );
		self::assertFalse( wp_next_scheduled( Smtp_Feature::CRON_HOOK, array( 123 ) ) );
		self::assertFalse( wp_next_scheduled( Smtp_Feature::CLEANUP_CRON_HOOK ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_uninstall_removes_plugin_posts_meta_options_transients_and_crons(): void {
		( new Email_Log_Post_Type() )->register();
		( new Popup_Post_Type() )->register();
		( new Reusable_Block_Post_Type() )->register();

		$email_id = self::factory()->post->create( array( 'post_type' => Email_Log_Post_Type::POST_TYPE, 'post_status' => 'private' ) );
		$popup_id = self::factory()->post->create( array( 'post_type' => Popup_Feature::POST_TYPE, 'post_status' => 'publish' ) );
		$block_id = self::factory()->post->create( array( 'post_type' => Reusable_Blocks_Feature::POST_TYPE, 'post_status' => 'publish' ) );
		$page_id  = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );

		update_post_meta( $page_id, Depublication_Meta_Handler::META_KEY, '2026-06-15T12:00:00' );
		update_option( 'pwmisc_active_features', array( 'popup', 'depublication' ) );
		update_option( 'pwmisc_feature_popup_settings', array( 'custom' => 'value' ) );
		set_transient( 'pwmisc_yt_latest_test', 'video123', HOUR_IN_SECONDS );

		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'pwmisc_auto_update_run' );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', Depublication_Cron_Handler::HOOK );
		wp_schedule_single_event( time() + HOUR_IN_SECONDS, Smtp_Feature::CRON_HOOK, array( $email_id ) );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Smtp_Feature::CLEANUP_CRON_HOOK );

		define( 'WP_UNINSTALL_PLUGIN', PWMISC_BASENAME );
		require PWMISC_PATH . 'uninstall.php';

		self::assertNull( get_post( $email_id ) );
		self::assertNull( get_post( $popup_id ) );
		self::assertNull( get_post( $block_id ) );
		self::assertNotNull( get_post( $page_id ) );
		self::assertSame( '', get_post_meta( $page_id, Depublication_Meta_Handler::META_KEY, true ) );
		self::assertFalse( get_option( 'pwmisc_active_features', false ) );
		self::assertFalse( get_option( 'pwmisc_feature_popup_settings', false ) );
		self::assertFalse( get_transient( 'pwmisc_yt_latest_test' ) );
		self::assertFalse( wp_next_scheduled( 'pwmisc_auto_update_run' ) );
		self::assertFalse( wp_next_scheduled( Depublication_Cron_Handler::HOOK ) );
		self::assertFalse( wp_next_scheduled( Smtp_Feature::CRON_HOOK, array( $email_id ) ) );
		self::assertFalse( wp_next_scheduled( Smtp_Feature::CLEANUP_CRON_HOOK ) );
	}
}
