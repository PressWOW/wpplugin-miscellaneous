<?php
/**
 * AJAX coverage for the native feature admin page.
 *
 * @package PressWOW\Miscellaneous\Tests\Core
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Core;

use PressWOW\Miscellaneous\Admin\Feature_List_Page;
use PressWOW\Miscellaneous\Admin\Feature_Manager;

final class AdminAjaxTest extends \WP_Ajax_UnitTestCase {
	protected function tearDown(): void {
		unset( $_GET['nonce'], $_GET['term'] );
		parent::tearDown();
	}

	private function handle_page_search_ajax(): string {
		try {
			$this->_handleAjax( 'pwmisc_search_pages' );
		} catch ( \WPAjaxDieContinueException|\WPAjaxDieStopException $e ) {
			return '' !== $e->getMessage() ? $e->getMessage() : $this->_last_response;
		}

		return $this->_last_response;
	}

	public function test_page_search_ajax_returns_matching_private_and_public_pages(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Needle Public Page',
			)
		);
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'private',
				'post_title'  => 'Needle Private Page',
			)
		);

		( new Feature_List_Page( new Feature_Manager() ) )->register_hooks();

		$_GET['nonce'] = wp_create_nonce( 'pwmisc_search_pages' );
		$_GET['term']  = 'Needle';

		$response = json_decode( $this->handle_page_search_ajax(), true );

		self::assertTrue( $response['success'] );
		self::assertCount( 2, $response['data'] );
		self::assertStringContainsString( 'Needle', $response['data'][0]['label'] );
	}

	public function test_page_search_ajax_returns_empty_for_short_terms(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		( new Feature_List_Page( new Feature_Manager() ) )->register_hooks();

		$_GET['nonce'] = wp_create_nonce( 'pwmisc_search_pages' );
		$_GET['term']  = 'x';

		$response = json_decode( $this->handle_page_search_ajax(), true );

		self::assertTrue( $response['success'] );
		self::assertSame( array(), $response['data'] );
	}

	public function test_page_search_ajax_rejects_users_without_manage_options(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		( new Feature_List_Page( new Feature_Manager() ) )->register_hooks();

		$_GET['nonce'] = wp_create_nonce( 'pwmisc_search_pages' );
		$_GET['term']  = 'Needle';

		$response = json_decode( $this->handle_page_search_ajax(), true );

		self::assertFalse( $response['success'] );
		self::assertSame( 'You are not allowed to search pages.', $response['data']['message'] );
	}
}
