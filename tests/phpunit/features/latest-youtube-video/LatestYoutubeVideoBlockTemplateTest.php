<?php
/**
 * Render coverage for the latest YouTube video block template.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\LatestYoutubeVideo;

use WP_UnitTestCase;

final class LatestYoutubeVideoBlockTemplateTest extends WP_UnitTestCase {
	private function set_current_block(): void {
		$reflection = new \ReflectionProperty( \WP_Block_Supports::class, 'block_to_render' );
		$reflection->setValue( null, array( 'blockName' => 'pwmisc/latest-youtube-video', 'attrs' => array() ) );
	}

	public function test_template_renders_cached_video_with_caption(): void {
		set_transient( 'pwmisc_yt_latest_' . md5( 'UCtemplate' ), 'video123', MINUTE_IN_SECONDS );

		$attributes = array(
			'channelId'       => 'UCtemplate',
			'caption'         => '<strong>Latest</strong>',
			'allowResponsive' => true,
		);
		$content    = '';
		$block      = null;
		$this->set_current_block();

		ob_start();
		require PWMISC_PATH . 'features/latest-youtube-video/blocks/latest-youtube-video/latest-youtube-video.php';
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'https://www.youtube.com/embed/video123', $html );
		self::assertStringContainsString( 'wp-embed-aspect-16-9', $html );
		self::assertStringContainsString( '<strong>Latest</strong>', $html );
	}

	public function test_template_returns_when_channel_or_video_is_missing(): void {
		$attributes = array( 'channelId' => '' );
		$content    = '';
		$block      = null;
		$this->set_current_block();

		ob_start();
		require PWMISC_PATH . 'features/latest-youtube-video/blocks/latest-youtube-video/latest-youtube-video.php';
		self::assertSame( '', (string) ob_get_clean() );

		$attributes = array( 'channelId' => 'UCmissing', 'allowResponsive' => false );
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			static fn(): array => array(
				'response' => array( 'code' => 404 ),
				'body'     => '',
			)
		);

		$this->set_current_block();
		ob_start();
		require PWMISC_PATH . 'features/latest-youtube-video/blocks/latest-youtube-video/latest-youtube-video.php';
		self::assertSame( '', (string) ob_get_clean() );
	}
}
