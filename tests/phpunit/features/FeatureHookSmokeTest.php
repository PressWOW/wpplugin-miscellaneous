<?php
/**
 * Smoke coverage for safe hook registration and no-op branches.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Features\AdminOverflowMenu\Feature as Admin_Overflow_Menu;
use PressWOW\Miscellaneous\Features\AutoUpdates\Feature as Auto_Updates;
use PressWOW\Miscellaneous\Features\CleanAdmin\Feature as Clean_Admin;
use PressWOW\Miscellaneous\Features\ClonePost\Feature as Clone_Post;
use PressWOW\Miscellaneous\Features\Custom404Page\Feature as Custom_404_Page;
use PressWOW\Miscellaneous\Features\Depublication\Classic_Meta_Box;
use PressWOW\Miscellaneous\Features\Depublication\Cron_Handler;
use PressWOW\Miscellaneous\Features\Depublication\Feature as Depublication;
use PressWOW\Miscellaneous\Features\Depublication\Meta_Handler;
use PressWOW\Miscellaneous\Features\GroupAlignment\Feature as Group_Alignment;
use PressWOW\Miscellaneous\Features\LatestYoutubeVideo\Feature as Latest_Youtube_Video;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Feature as Smtp_Relay;
use PressWOW\Miscellaneous\Features\PageOrdering\Feature as Page_Ordering;
use PressWOW\Miscellaneous\Features\PolylangEnhancements\Feature as Polylang_Enhancements;
use PressWOW\Miscellaneous\Features\Popup\Feature as Popup;
use PressWOW\Miscellaneous\Features\SvgUpload\Feature as Svg_Upload;
use PressWOW\Miscellaneous\Features\TocExclude\Feature as Toc_Exclude;
use WP_Query;
use WP_UnitTestCase;

final class FeatureHookSmokeTest extends WP_UnitTestCase {
	public function test_safe_hook_registration_methods_attach_callbacks(): void {
		$features = array(
			new Admin_Overflow_Menu(),
			new Auto_Updates(),
			new Clean_Admin(),
			new Clone_Post(),
			new Custom_404_Page(),
			new Depublication(),
			new Group_Alignment(),
			new Latest_Youtube_Video(),
			new Page_Ordering(),
			new Polylang_Enhancements(),
			new Popup(),
			new Svg_Upload(),
			new Toc_Exclude(),
			new Smtp_Relay(),
		);

		foreach ( $features as $feature ) {
			$feature->register_hooks();
			if ( $feature instanceof Admin_Feature_Interface ) {
				$feature->register_admin_hooks();
			}
		}

		self::assertGreaterThan( 0, has_action( 'template_redirect' ) );
		self::assertGreaterThan( 0, has_action( 'rest_api_init' ) );
		self::assertGreaterThan( 0, has_action( 'admin_menu' ) );
		self::assertGreaterThan( 0, has_filter( 'render_block_core/group' ) );
		self::assertTrue( shortcode_exists( 'translation-url' ) );
	}

	public function test_safe_noop_branches_execute_without_side_effects(): void {
		$custom_404 = new Custom_404_Page();
		self::assertTrue( $custom_404->maybe_serve_custom_404( true, new WP_Query() ) );

		$svg = new Svg_Upload();
		$svg->enqueue_admin_css( 'upload.php' );
		$svg->render_media_library_svg_fix();

		$toc = new Toc_Exclude();
		$toc->maybe_register_fallback_toc_block();
		$toc->enqueue_editor_assets();

		$group = new Group_Alignment();
		$group->register_frontend_styles();
		$group->enqueue_editor_assets();

		$auto = new Auto_Updates();
		$auto->show_update_notice();
		$auto->handle_deactivation( array( 'auto-updates' ), array() );

		$cron = new Cron_Handler();
		$cron->register_hooks();
		$cron->ensure_scheduled();
		Cron_Handler::schedule( 1, '2026-05-26T10:00:00' );
		Cron_Handler::clear( 1 );

		$meta = new Meta_Handler();
		$meta->register_hooks();
		$meta->register_meta();
		$meta->handle_meta_update( 1, 0, 'other_key', '' );
		$meta->handle_meta_delete( array(), 0, 'other_key', '' );

		$box = new Classic_Meta_Box();
		$box->register_hooks();

		$page_ordering = new Page_Ordering();
		$page_ordering->load_edit_screen();
		$page_ordering->conditionally_load_assets();

		self::assertFalse( wp_style_is( 'pwmisc-group-alignment', 'enqueued' ) );
	}
}
