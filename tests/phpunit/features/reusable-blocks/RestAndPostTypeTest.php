<?php
/**
 * Post type and REST controller tests for the Reusable Blocks feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\ReusableBlocks;

use PressWOW\Miscellaneous\Features\ReusableBlocks\Feature;
use PressWOW\Miscellaneous\Features\ReusableBlocks\PostTypes\Reusable_Block_Post_Type;
use PressWOW\Miscellaneous\Features\ReusableBlocks\Rest\Reusable_Blocks_Controller;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

final class RestAndPostTypeTest extends WP_UnitTestCase {

	private WP_REST_Server $server;

	protected function setUp(): void {
		parent::setUp();
		( new Reusable_Block_Post_Type() )->register();

		add_action(
			'rest_api_init',
			static function (): void {
				( new Reusable_Blocks_Controller() )->register_routes();
			}
		);

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );
	}

	protected function tearDown(): void {
		unset(
			$GLOBALS['pwmisc_test_pwmlang_current_language'],
			$GLOBALS['pwmisc_test_pwmlang_post_languages']
		);
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tearDown();
	}

	private function create_block( string $title, string $status = 'publish' ): int {
		return (int) self::factory()->post->create(
			array(
				'post_type'   => Feature::POST_TYPE,
				'post_status' => $status,
				'post_title'  => $title,
			)
		);
	}

	public function test_post_type_contract_is_private_rest_and_multilanguage_enabled(): void {
		$object = get_post_type_object( Feature::POST_TYPE );

		self::assertNotNull( $object );
		self::assertFalse( $object->public );
		self::assertFalse( $object->publicly_queryable );
		self::assertTrue( $object->show_in_rest );
		self::assertTrue( post_type_supports( Feature::POST_TYPE, 'editor' ) );
		self::assertTrue( post_type_supports( Feature::POST_TYPE, 'title' ) );
		self::assertTrue( post_type_supports( Feature::POST_TYPE, 'multilanguage' ) );
	}

	public function test_route_requires_edit_posts_and_lists_only_published_blocks_with_bounded_queries(): void {
		self::assertArrayHasKey( '/pwmisc/v1/reusable-blocks', $this->server->get_routes() );

		wp_set_current_user( 0 );
		self::assertSame( 401, $this->server->dispatch( new WP_REST_Request( 'GET', '/pwmisc/v1/reusable-blocks' ) )->get_status() );

		$editor = (int) self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );

		$alpha_id = $this->create_block( 'Alpha', 'publish' );
		$this->create_block( 'Beta', 'draft' );

		$captured = array();
		$capture  = static function ( \WP_Query $query ) use ( &$captured ): void {
			if ( Feature::POST_TYPE === $query->get( 'post_type' ) ) {
				$captured = array(
					'posts_per_page' => (int) $query->get( 'posts_per_page' ),
					'no_found_rows'  => (bool) $query->get( 'no_found_rows' ),
				);
			}
		};
		add_action( 'pre_get_posts', $capture );

		try {
			$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/pwmisc/v1/reusable-blocks' ) );
			self::assertSame( 200, $response->get_status() );
			self::assertSame( array( 'posts_per_page' => 100, 'no_found_rows' => true ), $captured );

			$data   = $response->get_data();
			$titles = wp_list_pluck( $data, 'title' );
			self::assertContains( 'Alpha', $titles );
			self::assertNotContains( 'Beta', $titles );
			self::assertSame( $alpha_id, $data[0]['id'] );
			self::assertSame( 'Alpha', $data[0]['title'] );
		} finally {
			remove_action( 'pre_get_posts', $capture );
		}
	}

	/**
	 * @dataProvider provide_multilanguage_query_cases
	 */
	public function test_route_filters_by_presswow_multilanguage_host_or_current_language(
		string $host_language,
		string $current_language,
		string $expected_language
	): void {
		$editor = (int) self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );

		$host_id = (int) self::factory()->post->create();
		$this->create_block( 'Localized block' );
		$GLOBALS['pwmisc_test_pwmlang_post_languages']   = array( $host_id => $host_language );
		$GLOBALS['pwmisc_test_pwmlang_current_language'] = $current_language;

		$captured = null;
		$capture  = static function ( \WP_Query $query ) use ( &$captured ): void {
			if ( Feature::POST_TYPE === $query->get( 'post_type' ) ) {
				$captured = $query->get( 'language' );
			}
		};
		add_action( 'pre_get_posts', $capture );

		try {
			$request = new WP_REST_Request( 'GET', '/pwmisc/v1/reusable-blocks' );
			$request->set_param( 'post', $host_id );
			$response = $this->server->dispatch( $request );

			self::assertSame( 200, $response->get_status() );
			self::assertSame( $expected_language, $captured );
		} finally {
			remove_action( 'pre_get_posts', $capture );
		}
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function provide_multilanguage_query_cases(): array {
		return array(
			'linked host uses host language'         => array( 'de', '', 'de' ),
			'integrated host uses current language'  => array( '', 'de', 'de' ),
		);
	}
}
