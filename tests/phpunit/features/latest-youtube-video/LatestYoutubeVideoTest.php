<?php
/**
 * Integration and block-render tests for the Latest YouTube Video feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\LatestYoutubeVideo;

use PressWOW\Miscellaneous\Features\LatestYoutubeVideo\Feature;
use WP_Block_Type_Registry;
use WP_Error;
use WP_REST_Request;
use WP_UnitTestCase;

final class LatestYoutubeVideoTest extends WP_UnitTestCase {

	protected function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		parent::tearDown();
	}

	private function ensure_block_registered(): void {
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'pwmisc/latest-youtube-video' ) ) {
			register_block_type( PWMISC_PATH . 'features/latest-youtube-video/blocks/latest-youtube-video' );
		}
	}

	public function test_resolves_feed_caches_video_id_and_serves_rest_route_with_edit_posts_cap(): void {
		$channel_id = 'UCexample';
		$key        = 'pwmisc_yt_latest_' . md5( $channel_id );
		delete_transient( $key );

		add_filter(
			'pre_http_request',
			static fn(): array => array(
				'response' => array( 'code' => 200 ),
				'body'     => '<feed xmlns:yt="http://www.youtube.com/xml/schemas/2015"><entry><yt:videoId>abc123</yt:videoId></entry></feed>',
			)
		);

		self::assertSame( 'abc123', Feature::resolve_latest_video_id( $channel_id ) );
		self::assertSame( 'abc123', get_transient( $key ) );

		$request = new WP_REST_Request( 'GET', '/pwmisc/v1/youtube-latest' );
		$request->set_param( 'channel_id', $channel_id );
		$feature  = new Feature();
		$response = $feature->handle_latest_video( $request );
		self::assertSame( 'abc123', $response->get_data()['videoId'] );

		$missing = new WP_REST_Request( 'GET', '/pwmisc/v1/youtube-latest' );
		$missing->set_param( 'channel_id', '' );
		self::assertWPError( $feature->handle_latest_video( $missing ) );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
		$feature->register_hooks();
		do_action( 'rest_api_init' );

		$routes = rest_get_server()->get_routes();
		self::assertArrayHasKey( '/pwmisc/v1/youtube-latest', $routes );
		self::assertTrue( $routes['/pwmisc/v1/youtube-latest'][0]['permission_callback']() );
		wp_set_current_user( 0 );
		self::assertFalse( $routes['/pwmisc/v1/youtube-latest'][0]['permission_callback']() );
	}

	/**
	 * @dataProvider provide_failed_feed_responses
	 */
	public function test_resolver_returns_null_for_failed_or_malformed_feeds( string $channel_id, mixed $http_response ): void {
		delete_transient( 'pwmisc_yt_latest_' . md5( $channel_id ) );
		add_filter( 'pre_http_request', static fn() => $http_response );

		self::assertNull( Feature::resolve_latest_video_id( $channel_id, 1 ) );
	}

	/**
	 * @return array<string, array{0: string, 1: mixed}>
	 */
	public static function provide_failed_feed_responses(): array {
		return array(
			'wp_error'   => array( 'UCfailure', new WP_Error( 'failed', 'Nope' ) ),
			'http 500'   => array( 'UC500', array( 'response' => array( 'code' => 500 ), 'body' => '' ) ),
			'invalid xml' => array( 'UCbadxml', array( 'response' => array( 'code' => 200 ), 'body' => '<not xml' ) ),
			'missing id' => array( 'UCnoid', array( 'response' => array( 'code' => 200 ), 'body' => '<feed xmlns:yt="http://www.youtube.com/xml/schemas/2015"><entry><title>No ID</title></entry></feed>' ) ),
			'empty id'   => array( 'UCemptyid', array( 'response' => array( 'code' => 200 ), 'body' => '<feed xmlns:yt="http://www.youtube.com/xml/schemas/2015"><entry><yt:videoId></yt:videoId></entry></feed>' ) ),
		);
	}

	public function test_resolver_negatively_caches_failures_and_restores_libxml_state(): void {
		$channel_id = 'UCnegativecache';
		$key        = 'pwmisc_yt_latest_' . md5( $channel_id );
		delete_transient( $key );

		$requests = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$requests ): array {
				++$requests;
				return array( 'response' => array( 'code' => 500 ), 'body' => '' );
			}
		);

		$previous_libxml = libxml_use_internal_errors( true );
		try {
			self::assertNull( Feature::resolve_latest_video_id( $channel_id, 1 ) );
			self::assertNull( Feature::resolve_latest_video_id( $channel_id, 1 ) );
			self::assertSame( 1, $requests );
			self::assertTrue( libxml_use_internal_errors() );
		} finally {
			libxml_use_internal_errors( $previous_libxml );
			delete_transient( $key );
		}
	}

	public function test_block_renders_cached_video_with_caption_and_empty_when_unavailable(): void {
		$this->ensure_block_registered();

		set_transient( 'pwmisc_yt_latest_' . md5( 'UCtemplate' ), 'video123', MINUTE_IN_SECONDS );
		$html = do_blocks( '<!-- wp:pwmisc/latest-youtube-video {"channelId":"UCtemplate","caption":"<strong>Latest</strong>","allowResponsive":true} /-->' );

		self::assertStringContainsString( 'https://www.youtube.com/embed/video123', $html );
		self::assertStringContainsString( 'wp-embed-aspect-16-9', $html );
		self::assertStringContainsString( '<strong>Latest</strong>', $html );

		self::assertSame( '', trim( do_blocks( '<!-- wp:pwmisc/latest-youtube-video {"channelId":""} /-->' ) ) );

		delete_transient( 'pwmisc_yt_latest_' . md5( 'UCmissing' ) );
		add_filter( 'pre_http_request', static fn(): array => array( 'response' => array( 'code' => 404 ), 'body' => '' ) );
		self::assertSame( '', trim( do_blocks( '<!-- wp:pwmisc/latest-youtube-video {"channelId":"UCmissing","allowResponsive":false} /-->' ) ) );
	}
}
