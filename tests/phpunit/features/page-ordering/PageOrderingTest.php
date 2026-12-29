<?php
/**
 * Integration and AJAX coverage for the Page Ordering feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\PageOrdering;

use PressWOW\Miscellaneous\Features\PageOrdering\Feature;
use WP_Query;

final class PageOrderingTest extends \WP_Ajax_UnitTestCase {

	protected function tearDown(): void {
		unset( $_POST['id'], $_POST['previd'], $_POST['nextid'], $_POST['start'], $_POST['excluded'], $_POST['_wpnonce'], $_GET['id'] );
		set_current_screen( 'front' );
		parent::tearDown();
	}

	private function dispatch_page_ordering( array $post_data ): string {
		$this->_last_response = '';
		$_POST                = array_merge(
			array( '_wpnonce' => wp_create_nonce( 'pwmisc-page-ordering-nonce' ) ),
			$post_data
		);

		try {
			$this->_handleAjax( 'pwmisc_page_ordering' );
		} catch ( \WPAjaxDieContinueException|\WPAjaxDieStopException $e ) {
			return '' !== $e->getMessage() ? $e->getMessage() : $this->_last_response;
		}

		return $this->_last_response;
	}

	public function test_ajax_reorders_siblings_returns_children_and_cleans_post_cache_on_reparent(): void {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
		( new Feature() )->register_admin_hooks();

		$first  = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'First', 'menu_order' => 1 ) );
		$second = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Second', 'menu_order' => 2 ) );
		$third  = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Third', 'menu_order' => 3 ) );

		$response = json_decode(
			$this->dispatch_page_ordering(
				array(
					'id'       => (string) $third,
					'nextid'   => (string) $second,
					'start'    => '1',
					'excluded' => wp_json_encode( array( $third ) ),
				)
			),
			true
		);

		self::assertIsArray( $response );
		self::assertFalse( $response['next'] );
		self::assertSame( 1, get_post( $first )->menu_order );
		self::assertSame( 2, get_post( $third )->menu_order );
		self::assertSame( 3, get_post( $second )->menu_order );
		self::assertSame( 2, $response['new_pos'][ $third ]['menu_order'] );

		// Moving a page that has children returns the bare 'children' reload signal.
		self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $third, 'post_title' => 'Child' ) );
		$children_response = $this->dispatch_page_ordering(
			array(
				'id'       => (string) $third,
				'previd'   => (string) $second,
				'start'    => '1',
				'excluded' => wp_json_encode( array( $third ) ),
			)
		);
		self::assertSame( 'children', $children_response );

		// Reparenting cleans post cache before computing updated depth.
		$parent = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Parent', 'menu_order' => 10 ) );
		$child  = self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => $parent, 'post_title' => 'Existing Child', 'menu_order' => 11 ) );
		$moved  = self::factory()->post->create( array( 'post_type' => 'page', 'post_parent' => 0, 'post_title' => 'Moved Top', 'menu_order' => 12 ) );
		self::assertSame( array(), get_post_ancestors( get_post( $moved ) ) );

		$reparent = json_decode(
			$this->dispatch_page_ordering(
				array(
					'id'       => (string) $moved,
					'nextid'   => (string) $child,
					'start'    => '1',
					'excluded' => wp_json_encode( array( $moved ) ),
				)
			),
			true
		);
		self::assertSame( $parent, $reparent['new_pos'][ $moved ]['post_parent'] );
		self::assertSame( 1, $reparent['new_pos'][ $moved ]['depth'] );
		self::assertSame( array( $parent ), get_post_ancestors( $moved ) );
	}

	public function test_ajax_rejects_bad_nonce_and_insufficient_capabilities(): void {
		$post_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		( new Feature() )->register_admin_hooks();

		self::assertSame( '-1', $this->dispatch_page_ordering( array( 'id' => (string) $post_id, 'nextid' => '0', '_wpnonce' => 'bad-nonce' ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		self::assertSame( '-1', $this->dispatch_page_ordering( array( 'id' => (string) $post_id, 'nextid' => '0' ) ) );
	}

	public function test_edit_screen_hooks_query_filter_views_and_asset_gating(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'edit-page' );

		$feature = new Feature();
		$feature->register_admin_hooks();
		$feature->load_edit_screen();

		self::assertGreaterThan( 0, has_filter( 'views_edit-page', array( $feature, 'sort_by_order_link' ) ) );
		self::assertGreaterThan( 0, has_action( 'pre_get_posts', array( $feature, 'filter_query' ) ) );

		set_query_var( 'orderby', array( 'menu_order' => 'ASC' ) );
		$feature->conditionally_load_assets();
		self::assertTrue( wp_script_is( 'pwmisc-page-ordering', 'enqueued' ) );
		self::assertTrue( wp_style_is( 'pwmisc-page-ordering', 'enqueued' ) );

		set_query_var( 'orderby', 'menu_order title' );
		$views = $feature->sort_by_order_link( array() );
		self::assertStringContainsString( 'Sort by Order', $views['byorder'] );

		global $wp_query, $wp_the_query;
		$query        = new WP_Query();
		$wp_query     = $query;
		$wp_the_query = $query;

		$_GET['id'] = 'simple-page-ordering';
		$feature->filter_query( $query );
		self::assertSame( '', $query->get( 'posts_per_page' ) );

		$_GET['id'] = 'pwmisc-page-ordering';
		$feature->filter_query( $query );
		self::assertSame( -1, $query->get( 'posts_per_page' ) );
	}
}
