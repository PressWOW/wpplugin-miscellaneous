<?php
/**
 * Tests for the Latest YouTube Video feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\LatestYoutubeVideo;

use PressWOW\Miscellaneous\Features\LatestYoutubeVideo\Feature;
use WP_REST_Request;
use WP_UnitTestCase;

final class LatestYoutubeVideoTest extends WP_UnitTestCase {
	public function test_resolve_latest_video_id_reads_feed_and_caches_result(): void {
		$channel_id = 'UCexample';
		$key        = 'pwmisc_yt_latest_' . md5( $channel_id );
		delete_transient( $key );

		add_filter(
			'pre_http_request',
			static function () {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => '<feed xmlns:yt="http://www.youtube.com/xml/schemas/2015"><entry><yt:videoId>abc123</yt:videoId></entry></feed>',
				);
			}
		);

		self::assertSame( 'abc123', Feature::resolve_latest_video_id( $channel_id ) );
		self::assertSame( 'abc123', get_transient( $key ) );
	}

	public function test_rest_handler_returns_video_payload_or_error(): void {
		set_transient( 'pwmisc_yt_latest_' . md5( 'cached-channel' ), 'cached123', 60 );

		$request = new WP_REST_Request( 'GET', '/pwmisc/v1/youtube-latest' );
		$request->set_param( 'channel_id', 'cached-channel' );

		$response = ( new Feature() )->handle_latest_video( $request );
		self::assertSame( 'cached123', $response->get_data()['videoId'] );

		$missing = new WP_REST_Request( 'GET', '/pwmisc/v1/youtube-latest' );
		$missing->set_param( 'channel_id', '' );

		self::assertWPError( ( new Feature() )->handle_latest_video( $missing ) );
	}

	public function test_registers_rest_route_with_edit_posts_permission(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$feature = new Feature();
		$feature->register_hooks();
		do_action( 'rest_api_init' );

		$routes = rest_get_server()->get_routes();

		self::assertArrayHasKey( '/pwmisc/v1/youtube-latest', $routes );
		self::assertTrue( $routes['/pwmisc/v1/youtube-latest'][0]['permission_callback']() );

		wp_set_current_user( 0 );
		self::assertFalse( $routes['/pwmisc/v1/youtube-latest'][0]['permission_callback']() );
	}

	public function test_resolver_handles_remote_failures_invalid_xml_empty_ids_and_cache(): void {
		remove_all_filters( 'pre_http_request' );

		add_filter(
			'pre_http_request',
			static fn(): \WP_Error => new \WP_Error( 'failed', 'Nope' )
		);
		self::assertNull( Feature::resolve_latest_video_id( 'UCfailure', 1 ) );

		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			static fn(): array => array(
				'response' => array( 'code' => 500 ),
				'body'     => '',
			)
		);
		self::assertNull( Feature::resolve_latest_video_id( 'UC500', 1 ) );

		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			static fn(): array => array(
				'response' => array( 'code' => 200 ),
				'body'     => '<not xml',
			)
		);
		self::assertNull( Feature::resolve_latest_video_id( 'UCbadxml', 1 ) );

		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			static fn(): array => array(
				'response' => array( 'code' => 200 ),
				'body'     => '<feed xmlns:yt="http://www.youtube.com/xml/schemas/2015"><entry><title>No ID</title></entry></feed>',
			)
		);
		self::assertNull( Feature::resolve_latest_video_id( 'UCnoid', 1 ) );

		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			static fn(): array => array(
				'response' => array( 'code' => 200 ),
				'body'     => '<feed xmlns:yt="http://www.youtube.com/xml/schemas/2015"><entry><yt:videoId></yt:videoId></entry></feed>',
			)
		);
		self::assertNull( Feature::resolve_latest_video_id( 'UCemptyid', 1 ) );

		set_transient( 'pwmisc_yt_latest_' . md5( 'UCcached' ), 'cached123', MINUTE_IN_SECONDS );
		self::assertSame( 'cached123', Feature::resolve_latest_video_id( 'UCcached', 1 ) );
	}

	public function test_resolver_negatively_caches_failures_and_restores_libxml_state(): void {
		$channel_id = 'UCnegativecache';
		$key        = 'pwmisc_yt_latest_' . md5( $channel_id );
		delete_transient( $key );
		remove_all_filters( 'pre_http_request' );

		$requests    = 0;
		$fail_filter = static function () use ( &$requests ): array {
			++$requests;
			return array(
				'response' => array( 'code' => 500 ),
				'body'     => '',
			);
		};
		add_filter( 'pre_http_request', $fail_filter );

		$previous_libxml = libxml_use_internal_errors( true );
		try {
			self::assertNull( Feature::resolve_latest_video_id( $channel_id, 1 ) );
			self::assertNull( Feature::resolve_latest_video_id( $channel_id, 1 ) );
			self::assertSame( 1, $requests );
			self::assertTrue( libxml_use_internal_errors() );
		} finally {
			libxml_use_internal_errors( $previous_libxml );
			remove_filter( 'pre_http_request', $fail_filter );
			delete_transient( $key );
		}
	}
}
