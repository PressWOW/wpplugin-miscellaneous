<?php
/**
 * Integration tests for small admin and frontend features.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\SmallFrontend;

use PressWOW\Miscellaneous\Features\CleanAdmin\Feature as Clean_Admin;
use PressWOW\Miscellaneous\Features\HideTitlePrefixes\Feature as Hide_Title_Prefixes;
use PressWOW\Miscellaneous\Features\TabAwayMessage\Feature as Tab_Away;
use WP_Admin_Bar;
use WP_UnitTestCase;

final class SmallFeaturesTest extends WP_UnitTestCase {

	public function test_clean_admin_executes_admin_cleanup_hooks(): void {
		if ( ! class_exists( WP_Admin_Bar::class ) ) {
			require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		}

		$feature = new Clean_Admin();
		$feature->register_hooks();
		$feature->register_admin_hooks();

		self::assertTrue( defined( 'DISALLOW_FILE_EDIT' ) );

		$bar = new WP_Admin_Bar();
		$bar->add_node( array( 'id' => 'wp-logo', 'title' => 'WordPress' ) );
		$feature->remove_admin_bar_nodes( $bar );
		self::assertNull( $bar->get_node( 'wp-logo' ) );

		$GLOBALS['menu'] = array(
			25 => array( 'Comments', 'edit_posts', 'edit-comments.php' ),
			30 => array( 'Gutenberg', 'edit_posts', 'gutenberg' ),
		);
		$feature->remove_admin_menus();
		self::assertSame( array(), $GLOBALS['menu'] );
		self::assertSame( '', apply_filters( 'admin_footer_text', 'Thank you' ) );
		self::assertSame( '', apply_filters( 'update_footer', 'Version 7.2' ) );

		set_current_screen( 'dashboard' );
		$screen = get_current_screen();
		$screen->add_help_tab( array( 'id' => 'pwmisc-test-help', 'title' => 'Help', 'content' => 'Content' ) );
		$feature->remove_help_tabs();
		self::assertSame( array(), $screen->get_help_tabs() );

		$GLOBALS['current_screen'] = null;
		$feature->remove_help_tabs();

		ob_start();
		$feature->hide_collapse_button();
		self::assertStringContainsString( '#collapse-menu', (string) ob_get_clean() );
	}

	public function test_hide_title_prefixes_strips_private_and_protected_prefixes(): void {
		$feature = new Hide_Title_Prefixes();
		$feature->register_hooks();

		self::assertSame( '%s', apply_filters( 'private_title_format', 'Private: %s' ) );
		self::assertSame( '%s', apply_filters( 'protected_title_format', 'Protected: %s' ) );
	}

	public function test_tab_away_localizes_resolved_placeholder_and_registers_option_path(): void {
		update_option(
			'pwmisc_feature_tab_away_message_settings',
			array(
				'pwmisc_tab_away_text'  => 'Return to {{site_title}}',
				'pwmisc_tab_away_timer' => 3,
			)
		);

		$feature = new Tab_Away();
		$feature->register_hooks();
		$feature->enqueue_scripts();

		self::assertTrue( wp_script_is( 'pwmisc-tab-away', 'enqueued' ) );
		$localized = (string) wp_scripts()->get_data( 'pwmisc-tab-away', 'data' );
		self::assertStringContainsString( 'Return to ' . get_bloginfo( 'name' ), $localized );

		update_option( 'pwmisc_active_features', array() );
		self::assertSame( array(), apply_filters( 'pwmlang_option_paths', array() ) );

		update_option( 'pwmisc_active_features', array( 'tab-away-message' ) );
		$registrations = apply_filters( 'pwmlang_option_paths', array() );

		self::assertCount( 1, $registrations );
		self::assertSame( 'pwmisc_feature_tab_away_message_settings', $registrations[0]['option'] );
		self::assertSame( 'pwmisc_tab_away_text', $registrations[0]['path'] );
		self::assertSame( 'string', $registrations[0]['type'] );
		self::assertTrue( $registrations[0]['validator']( 'Come back' ) );
		self::assertFalse( $registrations[0]['validator']( 123 ) );
	}
}
