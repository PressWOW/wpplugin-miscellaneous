<?php
/**
 * AJAX coverage for page ordering requests.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\PageOrdering;

use PressWOW\Miscellaneous\Features\PageOrdering\Feature;

final class PageOrderingAjaxTest extends \WP_Ajax_UnitTestCase {
	protected function tearDown(): void {
		unset( $_POST['id'], $_POST['previd'], $_POST['nextid'], $_POST['start'], $_POST['excluded'], $_POST['_wpnonce'] );
		parent::tearDown();
	}

	private function handle_ajax_request(): string {
		try {
			$this->_handleAjax( 'pwmisc_page_ordering' );
		} catch ( \WPAjaxDieContinueException|\WPAjaxDieStopException $e ) {
			return '' !== $e->getMessage() ? $e->getMessage() : $this->_last_response;
		}

		return $this->_last_response;
	}

	public function test_ajax_page_ordering_updates_order_and_returns_json_payload(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$first  = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'First', 'menu_order' => 1 ) );
		$second = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Second', 'menu_order' => 2 ) );
		$third  = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Third', 'menu_order' => 3 ) );

		( new Feature() )->register_admin_hooks();

		$_POST['id']        = (string) $third;
		$_POST['nextid']    = (string) $second;
		$_POST['start']     = '1';
		$_POST['excluded']  = wp_json_encode( array( $third ) );
		$_POST['_wpnonce']  = wp_create_nonce( 'pwmisc-page-ordering-nonce' );

		$response = json_decode( $this->handle_ajax_request(), true );

		self::assertIsArray( $response );
		self::assertFalse( $response['next'] );
		self::assertSame( 1, get_post( $first )->menu_order );
		self::assertSame( 2, get_post( $third )->menu_order );
		self::assertSame( 3, get_post( $second )->menu_order );
		self::assertSame( 2, $response['new_pos'][ $third ]['menu_order'] );
	}

	public function test_ajax_page_ordering_rejects_bad_nonce_and_insufficient_caps(): void {
		$post_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		( new Feature() )->register_admin_hooks();

		$_POST['id']       = (string) $post_id;
		$_POST['nextid']   = '0';
		$_POST['_wpnonce'] = 'bad-nonce';

		self::assertSame( '-1', $this->handle_ajax_request() );

		$this->_last_response = '';
		$user_id              = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$_POST['_wpnonce'] = wp_create_nonce( 'pwmisc-page-ordering-nonce' );

		self::assertSame( '-1', $this->handle_ajax_request() );
	}
}
