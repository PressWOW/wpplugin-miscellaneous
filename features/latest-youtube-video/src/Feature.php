<?php
/**
 * Latest YouTube Video feature.
 *
 * Provides a Gutenberg block (registered by the shared Block_Registrar) that
 * displays the most recent video from a YouTube channel via its public Atom feed.
 *
 * @package PressWOW\Miscellaneous\Features\LatestYoutubeVideo
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\LatestYoutubeVideo;

use PressWOW\Miscellaneous\Contracts\Feature_Interface;

/**
 * Latest YouTube Video feature implementation.
 */
class Feature implements Feature_Interface {

	/**
	 * Transient sentinel value used for negative caching of failed lookups.
	 */
	private const NEGATIVE_CACHE_VALUE = '__pwmisc_no_video__';

	/**
	 * Negative cache lifetime in seconds.
	 */
	private const NEGATIVE_CACHE_TTL = 2 * MINUTE_IN_SECONDS;

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * Register REST API route for editor preview.
	 *
	 * @return void
	 */
	public function register_rest_routes(): void {
		register_rest_route(
			'pwmisc/v1',
			'/youtube-latest',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_latest_video' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
				'args'                => array(
					'channel_id' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Handle the REST request to resolve the latest video.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle_latest_video( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$video_id = self::resolve_latest_video_id( (string) $request->get_param( 'channel_id' ), 5 );
		if ( null === $video_id ) {
			return new \WP_Error(
				'no_video',
				__( 'Unable to load the latest video. Check the channel ID.', 'presswow-miscellaneous' ),
				array( 'status' => 404 )
			);
		}

		return rest_ensure_response(
			array(
				'videoId'  => $video_id,
				'embedUrl' => 'https://www.youtube.com/embed/' . rawurlencode( $video_id ),
			)
		);
	}

	/**
	 * Resolve the latest video ID for a YouTube channel.
	 *
	 * @param string $channel_id YouTube channel ID.
	 * @param int    $timeout    HTTP request timeout in seconds.
	 * @return string|null Video ID or null on failure.
	 */
	public static function resolve_latest_video_id( string $channel_id, int $timeout = 1 ): ?string {
		if ( '' === $channel_id ) {
			return null;
		}

		$transient_key = 'pwmisc_yt_latest_' . md5( $channel_id );
		$cached        = get_transient( $transient_key );
		if ( false !== $cached ) {
			return is_string( $cached ) && '' !== $cached && self::NEGATIVE_CACHE_VALUE !== $cached ? $cached : null;
		}

		$video_id = self::fetch_latest_video_id( $channel_id, $timeout );
		if ( null === $video_id ) {
			set_transient( $transient_key, self::NEGATIVE_CACHE_VALUE, self::NEGATIVE_CACHE_TTL );
			return null;
		}

		set_transient( $transient_key, $video_id, 15 * MINUTE_IN_SECONDS );

		return $video_id;
	}

	/**
	 * Fetch and parse the first video ID from a channel's public YouTube Atom feed.
	 *
	 * @param string $channel_id YouTube channel ID.
	 * @param int    $timeout    HTTP timeout in seconds.
	 * @return string|null
	 */
	private static function fetch_latest_video_id( string $channel_id, int $timeout ): ?string {
		$response = wp_safe_remote_get(
			'https://www.youtube.com/feeds/videos.xml?channel_id=' . rawurlencode( $channel_id ),
			array( 'timeout' => $timeout )
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$previous_use_errors = libxml_use_internal_errors( true );
		try {
			$xml = simplexml_load_string( wp_remote_retrieve_body( $response ) );
			libxml_clear_errors();
		} finally {
			libxml_use_internal_errors( $previous_use_errors );
		}

		if ( false === $xml ) {
			return null;
		}

		$xml->registerXPathNamespace( 'yt', 'http://www.youtube.com/xml/schemas/2015' );
		$video_ids = $xml->xpath( '//yt:videoId' );
		$video_id  = is_array( $video_ids ) && isset( $video_ids[0] ) ? (string) $video_ids[0] : '';

		return '' !== $video_id ? $video_id : null;
	}
}
