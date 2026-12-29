<?php
/**
 * Tests for the Admin Overflow Menu feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\AdminOverflowMenu;

use PressWOW\Miscellaneous\Features\AdminOverflowMenu\Feature;
use WP_UnitTestCase;

final class AdminOverflowMenuTest extends WP_UnitTestCase {

	private array $original_menu;

	protected function setUp(): void {
		parent::setUp();
		global $menu;
		$this->original_menu = is_array( $menu ) ? $menu : array();
		$menu                = array(
			2  => array( 'Dashboard', 'read', 'index.php', '', 'menu-top', 'menu-dashboard', '' ),
			5  => array( 'Posts', 'edit_posts', 'edit.php', '', 'menu-top', 'menu-posts', '' ),
			10 => array( 'Separator', 'read', 'separator1', '', 'wp-menu-separator', 'separator1', '' ),
			20 => array( 'Tools', 'manage_options', 'tools.php', '', 'menu-top', 'menu-tools', '' ),
		);

		update_option(
			'pwmisc_feature_admin_overflow_menu_settings',
			array( 'pwmisc_admin_overflow_menu_items' => array( 'edit.php', 'tools.php' ) )
		);
	}

	protected function tearDown(): void {
		global $menu;
		$menu = $this->original_menu;
		delete_option( 'pwmisc_feature_admin_overflow_menu_settings' );
		wp_dequeue_script( 'pwmisc-admin-overflow-menu' );
		wp_deregister_script( 'pwmisc-admin-overflow-menu' );
		wp_dequeue_style( 'pwmisc-admin-overflow-menu' );
		parent::tearDown();
	}

	public function test_print_fouc_style_hides_only_inactive_overflow_items(): void {
		global $parent_file;
		set_current_screen( 'dashboard' );
		$parent_file = 'edit.php';

		ob_start();
		( new Feature() )->print_fouc_style();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'pwmisc-overflow-initial', $html );
		self::assertStringContainsString( '#adminmenu > li#menu-tools', $html );
		self::assertStringNotContainsString( '#adminmenu > li#menu-posts', $html );

		update_option(
			'pwmisc_feature_admin_overflow_menu_settings',
			array( 'pwmisc_admin_overflow_menu_items' => array( 'edit.php' ) )
		);
		ob_start();
		( new Feature() )->print_fouc_style();
		self::assertSame( '', (string) ob_get_clean() );
	}

	public function test_reposition_active_overflow_item_moves_current_item_and_ignores_missing(): void {
		global $menu, $parent_file;
		set_current_screen( 'dashboard' );

		$feature     = new Feature();
		$parent_file = 'missing.php';
		$before      = $menu;
		$feature->reposition_active_overflow_item();
		self::assertSame( $before, $menu );

		$parent_file = 'tools.php';
		$feature->reposition_active_overflow_item();

		self::assertArrayNotHasKey( 20, $menu );
		self::assertSame( 'tools.php', $menu[899][2] );
	}

	public function test_enqueue_assets_localizes_overflow_state_and_handles_invalid_or_empty_configs(): void {
		global $menu, $parent_file;
		set_current_screen( 'dashboard' );
		$parent_file = 'edit.php';

		$feature = new Feature();
		$feature->register_admin_hooks();
		$feature->enqueue_assets();

		self::assertTrue( wp_style_is( 'pwmisc-admin-overflow-menu', 'enqueued' ) );
		self::assertTrue( wp_script_is( 'pwmisc-admin-overflow-menu', 'enqueued' ) );
		$localized = (string) wp_scripts()->get_data( 'pwmisc-admin-overflow-menu', 'data' );
		self::assertStringContainsString( '"activeId":"menu-posts"', $localized );
		self::assertStringContainsString( '"menu-tools"', $localized );

		wp_dequeue_script( 'pwmisc-admin-overflow-menu' );
		update_option( 'pwmisc_feature_admin_overflow_menu_settings', array( 'pwmisc_admin_overflow_menu_items' => 'not-array' ) );
		( new Feature() )->enqueue_assets();
		self::assertFalse( wp_script_is( 'pwmisc-admin-overflow-menu', 'enqueued' ) );

		$menu = array(
			2 => array( '', 'read', 'empty.php', '', 'menu-top', 'menu-empty', '' ),
			3 => array( 'No ID', 'read', 'no-id.php', '', 'menu-top', '', '' ),
		);
		update_option(
			'pwmisc_feature_admin_overflow_menu_settings',
			array( 'pwmisc_admin_overflow_menu_items' => array( 'empty.php', 'no-id.php' ) )
		);
		$parent_file = 'other.php';
		ob_start();
		( new Feature() )->print_fouc_style();
		$html = (string) ob_get_clean();
		self::assertStringContainsString( '#menu-empty', $html );
		self::assertStringNotContainsString( 'no-id', $html );
	}
}
