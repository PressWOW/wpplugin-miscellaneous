<?php
/**
 * Additional branch coverage for page ordering.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\PageOrdering;

use PressWOW\Miscellaneous\Features\PageOrdering\Feature;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use WP_Query;
use WP_UnitTestCase;

final class PageOrderingBranchesTest extends WP_UnitTestCase {
	use Invokes_Private_Methods;

	public function test_load_edit_screen_registers_sorting_hooks_for_pages(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		set_current_screen( 'edit-page' );

		$feature = new Feature();
		$feature->register_admin_hooks();
		$feature->load_edit_screen();

		self::assertGreaterThan( 0, has_filter( 'views_edit-page', array( $feature, 'sort_by_order_link' ) ) );
		self::assertGreaterThan( 0, has_action( 'pre_get_posts', array( $feature, 'filter_query' ) ) );
	}

	public function test_conditionally_load_assets_and_filter_query_noop_branches(): void {
		$feature = new Feature();

		set_query_var( 'orderby', array( 'menu_order' => 'ASC' ) );
		$feature->conditionally_load_assets();
		self::assertTrue( wp_script_is( 'pwmisc-page-ordering', 'enqueued' ) );
		self::assertTrue( wp_style_is( 'pwmisc-page-ordering', 'enqueued' ) );

		$query = new WP_Query();
		$_GET['id'] = 'not-ordering';
		$feature->filter_query( $query );
		self::assertSame( '', $query->get( 'posts_per_page' ) );
	}

	public function test_page_ordering_after_previous_and_children_paths(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$first  = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'A', 'menu_order' => 1 ) );
		$second = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'B', 'menu_order' => 2 ) );
		$third  = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'C', 'menu_order' => 3 ) );
		self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $third, 'post_title' => 'Child' ) );

		$feature = new Feature();
		$result  = $this->invoke_private( $feature, 'page_ordering', array( $third, $first, false, 1, array( $third ) ) );

		self::assertSame( 'children', $result );
		self::assertSame( 2, get_post( $third )->menu_order );
		self::assertSame( 3, get_post( $second )->menu_order );
	}

	public function test_page_ordering_cleans_post_cache_before_computing_reparented_depth(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$parent = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Parent', 'menu_order' => 1 ) );
		$child  = self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $parent, 'post_title' => 'Existing Child', 'menu_order' => 2 ) );
		$moved  = self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => 0, 'post_title' => 'Moved Top Page', 'menu_order' => 3 ) );

		// Prime post cache before reparenting so stale cache would report depth 0 without clean_post_cache().
		self::assertSame( array(), get_post_ancestors( get_post( $moved ) ) );

		$feature = new Feature();
		$result  = $this->invoke_private( $feature, 'page_ordering', array( $moved, false, $child, 1, array( $moved ) ) );

		self::assertIsObject( $result );
		self::assertSame( $parent, $result->new_pos[ $moved ]['post_parent'] );
		self::assertSame( 1, $result->new_pos[ $moved ]['depth'] );
		self::assertSame( array( $parent ), get_post_ancestors( $moved ) );
	}
}
