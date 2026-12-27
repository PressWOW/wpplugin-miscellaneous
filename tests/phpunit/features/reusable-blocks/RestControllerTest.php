<?php
/**
 * REST controller tests for the Reusable Blocks feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\ReusableBlocks;

use PressWOW\Miscellaneous\Features\ReusableBlocks\Feature;
use PressWOW\Miscellaneous\Features\ReusableBlocks\PostTypes\Reusable_Block_Post_Type;
use PressWOW\Miscellaneous\Features\ReusableBlocks\Rest\Reusable_Blocks_Controller;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

final class RestControllerTest extends WP_UnitTestCase {
	use Invokes_Private_Methods;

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
			$GLOBALS['pwmisc_test_pwmlang_post_languages'],
			$GLOBALS['pwmisc_test_pll_post_languages']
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

	public function test_route_is_registered(): void {
		$routes = $this->server->get_routes();

		self::assertArrayHasKey( '/pwmisc/v1/reusable-blocks', $routes );
	}

	public function test_requires_edit_posts_capability(): void {
		wp_set_current_user( 0 );

		$request  = new WP_REST_Request( 'GET', '/pwmisc/v1/reusable-blocks' );
		$response = $this->server->dispatch( $request );

		self::assertSame( 401, $response->get_status() );
	}

	public function test_returns_only_published_blocks(): void {
		$editor = (int) self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );

		$this->create_block( 'Alpha', 'publish' );
		$this->create_block( 'Beta', 'draft' );

		$request  = new WP_REST_Request( 'GET', '/pwmisc/v1/reusable-blocks' );
		$response = $this->server->dispatch( $request );

		self::assertSame( 200, $response->get_status() );

		$titles = wp_list_pluck( $response->get_data(), 'title' );

		self::assertContains( 'Alpha', $titles );
		self::assertNotContains( 'Beta', $titles );
	}

	public function test_items_expose_id_and_title(): void {
		$editor = (int) self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );

		$id = $this->create_block( 'Gamma', 'publish' );

		$request  = new WP_REST_Request( 'GET', '/pwmisc/v1/reusable-blocks' );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		self::assertNotEmpty( $data );
		self::assertSame( $id, $data[0]['id'] );
		self::assertSame( 'Gamma', $data[0]['title'] );
	}

	public function test_route_uses_bounded_queries_and_paginates_across_batches(): void {
		$editor = (int) self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );

		$created_ids = array();
		foreach ( array( 'A-One', 'B-Two', 'C-Three', 'D-Four', 'E-Five' ) as $title ) {
			$created_ids[] = $this->create_block( $title, 'publish' );
		}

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
			self::assertSame(
				array(
					'posts_per_page' => 100,
					'no_found_rows'  => true,
				),
				$captured
			);
			self::assertCount( 5, $response->get_data() );
		} finally {
			remove_action( 'pre_get_posts', $capture );
		}

		$controller = new Reusable_Blocks_Controller();
		$batched    = $this->invoke_private(
			$controller,
			'fetch_published_blocks',
			array(
				array(
					'post_type'        => Feature::POST_TYPE,
					'post_status'      => 'publish',
					'orderby'          => array(
						'title' => 'ASC',
						'ID'    => 'ASC',
					),
					'no_found_rows'    => true,
					'suppress_filters' => false,
				),
				2,
			)
		);

		self::assertSame( $created_ids, wp_list_pluck( $batched, 'ID' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_presswow_multilanguage_wins_and_uses_the_language_query_argument(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/pwmlang-functions.php';

		$editor = (int) self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );

		$host_id = (int) self::factory()->post->create();
		$this->create_block( 'Localized block' );
		$GLOBALS['pwmisc_test_pwmlang_post_languages'] = array( $host_id => 'de' );
		$GLOBALS['pwmisc_test_pll_post_languages']     = array( $host_id => 'fr' );

		$captured = array();
		$capture  = static function ( \WP_Query $query ) use ( &$captured ): void {
			if ( Feature::POST_TYPE === $query->get( 'post_type' ) ) {
				$captured = array(
					'language' => $query->get( 'language' ),
					'lang'     => $query->get( 'lang' ),
				);
			}
		};
		add_action( 'pre_get_posts', $capture );

		try {
			$request = new WP_REST_Request( 'GET', '/pwmisc/v1/reusable-blocks' );
			$request->set_param( 'post', $host_id );
			$response = $this->server->dispatch( $request );

			self::assertSame( 200, $response->get_status() );
			self::assertSame( array( 'language' => 'de', 'lang' => '' ), $captured );
		} finally {
			remove_action( 'pre_get_posts', $capture );
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_presswow_multilanguage_uses_current_language_for_an_integrated_host(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/pwmlang-functions.php';

		$editor = (int) self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );

		$host_id = (int) self::factory()->post->create();
		$this->create_block( 'Localized block' );
		$GLOBALS['pwmisc_test_pwmlang_current_language'] = 'de';
		$GLOBALS['pwmisc_test_pwmlang_post_languages']   = array( $host_id => '' );
		$GLOBALS['pwmisc_test_pll_post_languages']       = array( $host_id => 'fr' );

		$captured = array();
		$capture  = static function ( \WP_Query $query ) use ( &$captured ): void {
			if ( Feature::POST_TYPE === $query->get( 'post_type' ) ) {
				$captured = array(
					'language' => $query->get( 'language' ),
					'lang'     => $query->get( 'lang' ),
				);
			}
		};
		add_action( 'pre_get_posts', $capture );

		try {
			$request = new WP_REST_Request( 'GET', '/pwmisc/v1/reusable-blocks' );
			$request->set_param( 'post', $host_id );
			$response = $this->server->dispatch( $request );

			self::assertSame( 200, $response->get_status() );
			self::assertSame( array( 'language' => 'de', 'lang' => '' ), $captured );
		} finally {
			remove_action( 'pre_get_posts', $capture );
		}
	}
}
