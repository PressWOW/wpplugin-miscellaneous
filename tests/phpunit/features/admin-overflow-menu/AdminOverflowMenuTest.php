<?php
/**
 * Tests for the Admin Overflow Menu feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\AdminOverflowMenu;

use PressWOW\Miscellaneous\Features\AdminOverflowMenu\Feature;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use WP_UnitTestCase;

final class AdminOverflowMenuTest extends WP_UnitTestCase {
	use Invokes_Private_Methods;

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
		parent::tearDown();
	}

	public function test_print_fouc_style_hides_inactive_overflow_items(): void {
		global $parent_file;
		set_current_screen( 'dashboard' );
		$parent_file = 'edit.php';

		ob_start();
		( new Feature() )->print_fouc_style();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'pwmisc-overflow-initial', $html );
		self::assertStringContainsString( '#adminmenu > li#menu-tools', $html );
		self::assertStringNotContainsString( '#adminmenu > li#menu-posts', $html );
	}

	public function test_reposition_active_overflow_item_moves_current_menu_item_to_bottom(): void {
		global $menu, $parent_file;
		set_current_screen( 'dashboard' );
		$parent_file = 'tools.php';

		( new Feature() )->reposition_active_overflow_item();

		self::assertArrayNotHasKey( 20, $menu );
		self::assertSame( 'tools.php', $menu[899][2] );
	}

	public function test_enqueue_assets_localizes_overflow_state_and_private_empty_branches(): void {
		global $menu, $parent_file;
		set_current_screen( 'dashboard' );
		$parent_file = 'edit.php';

		$feature = new Feature();
		$feature->register_admin_hooks();
		$feature->enqueue_assets();

		self::assertTrue( wp_style_is( 'pwmisc-admin-overflow-menu', 'enqueued' ) );
		self::assertTrue( wp_script_is( 'pwmisc-admin-overflow-menu', 'enqueued' ) );
		self::assertSame( 'menu-posts', $this->invoke_private( $feature, 'get_active_overflow_id', array( array( 'menu-posts' => 'edit.php' ) ) ) );

		update_option( 'pwmisc_feature_admin_overflow_menu_settings', array( 'pwmisc_admin_overflow_menu_items' => 'not-array' ) );
		self::assertSame( array(), $this->invoke_private( $feature, 'get_overflow_slugs' ) );

		$menu = array();
		self::assertSame( array(), $this->invoke_private( $feature, 'get_overflow_element_ids' ) );
		self::assertSame( '', $this->invoke_private( $feature, 'build_fouc_css' ) );
	}

	public function test_overflow_menu_noops_when_active_item_or_hide_selectors_are_missing(): void {
		global $menu, $parent_file;
		set_current_screen( 'dashboard' );

		$feature     = new Feature();
		$parent_file = 'missing.php';

		$before = $menu;
		$feature->reposition_active_overflow_item();
		self::assertSame( $before, $menu );

		ob_start();
		$feature->print_fouc_style();
		self::assertStringContainsString( 'menu-posts', (string) ob_get_clean() );

		update_option(
			'pwmisc_feature_admin_overflow_menu_settings',
			array( 'pwmisc_admin_overflow_menu_items' => array( 'edit.php' ) )
		);
		$parent_file = 'edit.php';

		self::assertSame( '', $this->invoke_private( $feature, 'build_fouc_css' ) );
		ob_start();
		$feature->print_fouc_style();
		self::assertSame( '', (string) ob_get_clean() );

		$menu = array(
			2 => array( '', 'read', 'empty.php', '', 'menu-top', 'menu-empty', '' ),
			3 => array( 'No ID', 'read', 'no-id.php', '', 'menu-top', '', '' ),
		);
		update_option(
			'pwmisc_feature_admin_overflow_menu_settings',
			array( 'pwmisc_admin_overflow_menu_items' => array( 'empty.php', 'no-id.php' ) )
		);

		self::assertSame( array( 'menu-empty' => 'empty.php' ), $this->invoke_private( $feature, 'get_overflow_element_ids' ) );
	}
}
