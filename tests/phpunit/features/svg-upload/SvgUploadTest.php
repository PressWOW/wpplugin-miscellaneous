<?php
/**
 * Tests for the SVG Upload feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\SvgUpload;

use PressWOW\Miscellaneous\Features\SvgUpload\Feature;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use WP_UnitTestCase;

final class SvgUploadTest extends WP_UnitTestCase {
	use Invokes_Private_Methods;

	private string $svg_file;

	protected function setUp(): void {
		parent::setUp();
		$this->svg_file = wp_tempnam( 'pwmisc-test.svg' );
		file_put_contents( $this->svg_file, '<svg width="320" height="180" xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="320" height="180"/></svg>' );
	}

	protected function tearDown(): void {
		if ( file_exists( $this->svg_file ) ) {
			unlink( $this->svg_file );
		}
		parent::tearDown();
	}

	public function test_upload_filters_add_and_validate_svg_type(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$feature = new Feature();

		self::assertSame( 'image/svg+xml', $feature->add_svg_mime_type( array() )['svg'] );

		$checked = $feature->fix_file_type_check(
			array( 'ext' => false, 'type' => false, 'proper_filename' => false ),
			$this->svg_file,
			'icon.svg',
			array( 'svg' => 'image/svg+xml' )
		);

		self::assertSame( 'svg', $checked['ext'] );
		self::assertSame( 'image/svg+xml', $checked['type'] );

		wp_set_current_user( 0 );
		self::assertArrayNotHasKey( 'svg', $feature->add_svg_mime_type( array() ) );

		$already_checked = array( 'ext' => 'png', 'type' => 'image/png', 'proper_filename' => false );
		self::assertSame(
			$already_checked,
			$feature->fix_file_type_check( $already_checked, $this->svg_file, 'icon.svg', array( 'svg' => 'image/svg+xml' ) )
		);
	}

	public function test_svg_sanitization_dimensions_and_media_response(): void {
		$feature = new Feature();
		$file    = array(
			'name'     => 'icon.svg',
			'type'     => 'image/svg+xml',
			'tmp_name' => $this->svg_file,
			'error'    => 0,
			'size'     => filesize( $this->svg_file ),
		);

		$sanitized = $feature->sanitize_on_upload( $file );
		self::assertSame( 0, $sanitized['error'] );
		self::assertStringNotContainsString( '<script>', (string) file_get_contents( $this->svg_file ) );

		$dimensions = $this->invoke_private( $feature, 'get_svg_dimensions', array( $this->svg_file ) );
		self::assertSame( array( 'width' => 320, 'height' => 180 ), $dimensions );

		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'Icon',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image/svg+xml',
				'guid'           => 'https://example.org/icon.svg',
			),
			$this->svg_file
		);

		$image = $feature->dimension_fallback( array( 'url.svg', 0, 0, false ), $attachment_id, 'full', false );
		self::assertSame( array( 'url.svg', 1, 1, false ), $image );
		self::assertSame( array(), $feature->disable_srcset( array( array( 'url' => 'https://example.org/icon.svg' ) ) ) );

		$response = $feature->prepare_svg_for_js(
			array( 'mime' => 'image/svg+xml', 'url' => 'https://example.org/icon.svg', 'sizes' => array() ),
			get_post( $attachment_id ),
			array()
		);
		self::assertSame( 320, $response['sizes']['full']['width'] );
	}

	public function test_svg_upload_error_and_bypass_branches_are_safe(): void {
		$feature = new Feature();

		$jpg = array(
			'name'     => 'photo.jpg',
			'type'     => 'image/jpeg',
			'tmp_name' => '',
			'error'    => 0,
			'size'     => 0,
		);
		self::assertSame( $jpg, $feature->sanitize_on_upload( $jpg ) );

		$missing_svg = array(
			'name'     => 'missing.svg',
			'type'     => 'image/svg+xml',
			'tmp_name' => '/tmp/does-not-exist.svg',
			'error'    => 0,
			'size'     => 0,
		);
		self::assertSame( $missing_svg, $feature->sanitize_on_upload( $missing_svg ) );

		$invalid_file = wp_tempnam( 'pwmisc-invalid.svg' );
		file_put_contents( $invalid_file, 'not svg' );

		$invalid_svg = $feature->sanitize_on_upload(
			array(
				'name'     => 'invalid.svg',
				'type'     => 'image/svg+xml',
				'tmp_name' => $invalid_file,
				'error'    => 0,
				'size'     => filesize( $invalid_file ),
			)
		);

		self::assertStringContainsString( 'not a valid SVG', $invalid_svg['error'] );
		self::assertFalse( $this->invoke_private( $feature, 'is_valid_svg', array( $invalid_file ) ) );
		unlink( $invalid_file );
	}

	public function test_svg_metadata_dimensions_and_admin_helpers_cover_fallbacks(): void {
		$feature = new Feature();

		$viewbox_file = wp_tempnam( 'pwmisc-viewbox.svg' );
		file_put_contents( $viewbox_file, '<svg viewBox="0 0 640 360" xmlns="http://www.w3.org/2000/svg"></svg>' );

		self::assertSame(
			array( 'width' => 640, 'height' => 360 ),
			$this->invoke_private( $feature, 'get_svg_dimensions', array( $viewbox_file ) )
		);

		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'Viewbox',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image/svg+xml',
				'guid'           => 'https://example.org/viewbox.svg',
			),
			$viewbox_file
		);
		update_attached_file( $attachment_id, $viewbox_file );

		$metadata = $feature->generate_metadata( array( 'old' => 'value' ), $attachment_id );
		self::assertSame( 640, $metadata['width'] );
		self::assertSame( 360, $metadata['height'] );

		self::assertSame( array( 'url.jpg', 0, 0, false ), $feature->dimension_fallback( array( 'url.jpg', 0, 0, false ), self::factory()->attachment->create_object( 'image.jpg', 0, array( 'post_mime_type' => 'image/jpeg' ) ), 'full', false ) );
		self::assertFalse( $feature->dimension_fallback( false, $attachment_id, 'full', false ) );
		self::assertSame( array( array( 'url' => 'https://example.org/image.jpg' ) ), $feature->disable_srcset( array( array( 'url' => 'https://example.org/image.jpg' ) ) ) );

		$response = $feature->prepare_svg_for_js(
			array( 'mime' => 'image/png', 'url' => 'https://example.org/image.png', 'sizes' => array() ),
			get_post( $attachment_id ),
			array()
		);
		self::assertArrayNotHasKey( 'full', $response['sizes'] );

		$response_with_sizes = array(
			'mime'  => 'image/svg+xml',
			'url'   => 'https://example.org/viewbox.svg',
			'sizes' => array( 'thumbnail' => array( 'width' => 10 ) ),
		);
		self::assertSame( $response_with_sizes, $feature->prepare_svg_for_js( $response_with_sizes, get_post( $attachment_id ), array() ) );

		$missing_attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'Missing SVG',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image/svg+xml',
			),
			'/tmp/pwmisc-missing.svg'
		);
		$missing_response = array( 'mime' => 'image/svg+xml', 'url' => 'https://example.org/missing.svg', 'sizes' => array() );
		self::assertSame( $missing_response, $feature->prepare_svg_for_js( $missing_response, get_post( $missing_attachment_id ), array() ) );

		self::assertSame( array( 'old' => 'value' ), $feature->generate_metadata( array( 'old' => 'value' ), self::factory()->attachment->create_object( 'image.jpg', 0, array( 'post_mime_type' => 'image/jpeg' ) ) ) );
		self::assertSame( array( 'old' => 'value' ), $feature->generate_metadata( array( 'old' => 'value' ), $missing_attachment_id ) );

		$invalid_xml_file = wp_tempnam( 'pwmisc-invalid-xml.svg' );
		file_put_contents( $invalid_xml_file, '<svg><broken></svg>' );
		self::assertSame(
			array( 'width' => 0, 'height' => 0 ),
			$this->invoke_private( $feature, 'get_svg_dimensions', array( $invalid_xml_file ) )
		);
		unlink( $invalid_xml_file );

		set_current_screen( 'upload' );
		ob_start();
		$feature->render_media_library_svg_fix();
		$html = (string) ob_get_clean();
		self::assertStringContainsString( 'pwmisc-svg-thumbnail', $html );

		wp_dequeue_style( 'pwmisc-svg-admin' );
		$feature->enqueue_admin_css( 'edit.php' );
		self::assertFalse( wp_style_is( 'pwmisc-svg-admin', 'enqueued' ) );

		$feature->enqueue_admin_css( 'upload.php' );
		self::assertTrue( wp_style_is( 'pwmisc-svg-admin', 'enqueued' ) );

		wp_dequeue_style( 'pwmisc-svg-admin' );
		$feature->enqueue_admin_css( 'site-editor.php' );
		self::assertTrue( wp_style_is( 'pwmisc-svg-admin', 'enqueued' ) );

		set_current_screen( 'page' );
		ob_start();
		$feature->render_media_library_svg_fix();
		self::assertStringContainsString( 'pwmisc-svg-thumbnail', (string) ob_get_clean() );

		set_current_screen( 'front' );
		unlink( $viewbox_file );
	}

	public function test_svg_hardening_covers_write_failures_meta_reuse_viewbox_libxml_and_widened_hooks(): void {
		$feature = new Feature();

		// Comma- and multi-space-separated viewBox parsing + libxml_use_internal_errors restoration.
		$comma_viewbox = wp_tempnam( 'pwmisc-comma-viewbox.svg' );
		file_put_contents( $comma_viewbox, '<svg viewBox="0, 0,  640, 360" xmlns="http://www.w3.org/2000/svg"></svg>' );
		$previous_libxml = libxml_use_internal_errors( true );
		try {
			self::assertSame(
				array( 'width' => 640, 'height' => 360 ),
				$this->invoke_private( $feature, 'get_svg_dimensions', array( $comma_viewbox ) )
			);
			self::assertTrue( libxml_use_internal_errors() );
		} finally {
			libxml_use_internal_errors( $previous_libxml );
			unlink( $comma_viewbox );
		}

		// prepare_svg_for_js reuses width/height from $meta without hitting the filesystem.
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'Meta Reused SVG',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image/svg+xml',
			),
			'/tmp/pwmisc-does-not-exist.svg'
		);
		$reused = $feature->prepare_svg_for_js(
			array(
				'mime'  => 'image/svg+xml',
				'url'   => 'https://example.org/reused.svg',
				'sizes' => array(),
			),
			get_post( $attachment_id ),
			array(
				'width'  => 480,
				'height' => 240,
			)
		);
		self::assertSame( 480, $reused['sizes']['full']['width'] );
		self::assertSame( 240, $reused['sizes']['full']['height'] );
		self::assertSame( 'landscape', $reused['sizes']['full']['orientation'] );

		// Unwritable upload file reports an error instead of silently continuing.
		$readonly_svg = wp_tempnam( 'pwmisc-readonly.svg' );
		file_put_contents( $readonly_svg, '<svg width="10" height="10" xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>' );
		chmod( $readonly_svg, 0444 );
		try {
			$result = $feature->sanitize_on_upload(
				array(
					'name'     => 'readonly.svg',
					'type'     => 'image/svg+xml',
					'tmp_name' => $readonly_svg,
					'error'    => 0,
					'size'     => filesize( $readonly_svg ),
				)
			);
			if ( ! is_writable( $readonly_svg ) ) {
				self::assertSame( 'Unable to save sanitized SVG file.', $result['error'] );
			}
		} finally {
			chmod( $readonly_svg, 0644 );
			unlink( $readonly_svg );
		}

		// Widened hook signatures handle non-standard core inputs cleanly.
		self::assertFalse( $feature->disable_srcset( false ) );
		self::assertSame(
			array(),
			$feature->disable_srcset( array( array( 'url' => 'https://example.org/icon.svg?v=1' ) ) )
		);
		self::assertSame(
			array( 'https://example.org/icon.svg', 1, 1, false ),
			$feature->dimension_fallback( array( 'https://example.org/icon.svg', 0, 0, false ), (string) $attachment_id, 'full', false )
		);
	}
}
