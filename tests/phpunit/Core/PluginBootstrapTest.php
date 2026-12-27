<?php
/**
 * Coverage for global plugin bootstrap helpers.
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
use PressWOW\Miscellaneous\Plugin;
use WP_UnitTestCase;

final class PluginBootstrapTest extends WP_UnitTestCase {
	public function test_global_bootstrap_helpers_and_plugin_links_are_available(): void {
		self::assertTrue( \pwmisc_check_requirements() );
		self::assertTrue( \pwmisc_load_autoloader() );

		$instance_prop     = new \ReflectionProperty( Plugin::class, 'instance' );
		$original_instance = $instance_prop->getValue();
		$instance_prop->setValue( null, null );

		// The plugin action links filter is only registered in the admin
		// context (see Plugin::register_hooks()), so simulate the plugins
		// screen before bootstrapping and restore it afterwards.
		set_current_screen( 'plugins' );

		try {
			\pwmisc_init();
			\pwmisc_activate();
			\pwmisc_deactivate();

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
		( new Email_Log_Post_Type( 14 ) )->register();
		( new Popup_Post_Type() )->register();
		( new Reusable_Block_Post_Type() )->register();

		$email_id = self::factory()->post->create(
			array(
				'post_type'   => Email_Log_Post_Type::POST_TYPE,
				'post_status' => 'private',
			)
		);
		$popup_id = self::factory()->post->create(
			array(
				'post_type'   => Popup_Feature::POST_TYPE,
				'post_status' => 'publish',
			)
		);
		$block_id = self::factory()->post->create(
			array(
				'post_type'   => Reusable_Blocks_Feature::POST_TYPE,
				'post_status' => 'publish',
			)
		);
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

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

	public function test_requirements_notice_is_registered_for_unsupported_wordpress_versions(): void {
		global $wp_version;

		$original_version        = $wp_version;
		$wp_version              = '7.1';
		$translated_strings      = array();
		$translation_calls       = static function ( string $translation, string $text, string $domain ) use ( &$translated_strings ): string {
			if ( 'presswow-miscellaneous' === $domain ) {
				$translated_strings[] = $text;
			}

			return $translation;
		};
		$translations_after_check = 0;
		$html                     = '';

		add_filter( 'gettext', $translation_calls, 10, 3 );

		try {
			self::assertFalse( \pwmisc_check_requirements() );
			$translations_after_check = count( $translated_strings );

			ob_start();
			do_action( 'admin_notices' );
			$html = (string) ob_get_clean();
		} finally {
			$wp_version = $original_version;
			remove_filter( 'gettext', $translation_calls );
			remove_all_actions( 'admin_notices' );
		}

		self::assertSame( 0, $translations_after_check );
		self::assertContains( 'PressWOW Miscellaneous requires WordPress %s or higher.', $translated_strings );
		self::assertStringContainsString( 'PressWOW Miscellaneous requires WordPress 7.2 or higher.', $html );
	}
}
