<?php
/**
 * Tests for the SVG Upload feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\SvgUpload;

use PressWOW\Miscellaneous\Features\SvgUpload\Feature;
use WP_UnitTestCase;

final class SvgUploadTest extends WP_UnitTestCase {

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
		set_current_screen( 'front' );
		parent::tearDown();
	}

	private function create_svg_attachment( string $file_path, string $title = 'Icon' ): int {
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => $title,
				'post_status'    => 'inherit',
				'post_mime_type' => 'image/svg+xml',
				'guid'           => 'https://example.org/' . basename( $file_path ),
			),
			$file_path
		);
		update_attached_file( $attachment_id, $file_path );

		return $attachment_id;
	}

	public function test_upload_filters_gate_svg_mime_by_capability_and_fix_filetype(): void {
		$feature = new Feature();

		wp_set_current_user( 0 );
		self::assertArrayNotHasKey( 'svg', $feature->add_svg_mime_type( array() ) );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
		self::assertSame( 'image/svg+xml', $feature->add_svg_mime_type( array() )['svg'] );

		$checked = $feature->fix_file_type_check(
			array( 'ext' => false, 'type' => false, 'proper_filename' => false ),
			$this->svg_file,
			'icon.svg',
			array( 'svg' => 'image/svg+xml' )
		);
		self::assertSame( 'svg', $checked['ext'] );
		self::assertSame( 'image/svg+xml', $checked['type'] );

		$already_checked = array( 'ext' => 'png', 'type' => 'image/png', 'proper_filename' => false );
		self::assertSame(
			$already_checked,
			$feature->fix_file_type_check( $already_checked, $this->svg_file, 'icon.svg', array( 'svg' => 'image/svg+xml' ) )
		);
	}

	public function test_sanitizes_scripts_rejects_invalid_and_unwritable_svgs_and_skips_non_svgs(): void {
		$feature = new Feature();

		$sanitized = $feature->sanitize_on_upload(
			array( 'name' => 'icon.svg', 'type' => 'image/svg+xml', 'tmp_name' => $this->svg_file, 'error' => 0, 'size' => filesize( $this->svg_file ) )
		);
		self::assertSame( 0, $sanitized['error'] );
		self::assertStringNotContainsString( '<script>', (string) file_get_contents( $this->svg_file ) );

		$jpg = array( 'name' => 'photo.jpg', 'type' => 'image/jpeg', 'tmp_name' => '', 'error' => 0, 'size' => 0 );
		self::assertSame( $jpg, $feature->sanitize_on_upload( $jpg ) );

		$missing = array( 'name' => 'missing.svg', 'type' => 'image/svg+xml', 'tmp_name' => '/tmp/does-not-exist.svg', 'error' => 0, 'size' => 0 );
		self::assertSame( $missing, $feature->sanitize_on_upload( $missing ) );

		$invalid_file = wp_tempnam( 'pwmisc-invalid.svg' );
		file_put_contents( $invalid_file, 'not svg' );
		try {
			$result = $feature->sanitize_on_upload(
				array( 'name' => 'invalid.svg', 'type' => 'image/svg+xml', 'tmp_name' => $invalid_file, 'error' => 0, 'size' => filesize( $invalid_file ) )
			);
			self::assertStringContainsString( 'not a valid SVG', $result['error'] );
		} finally {
			unlink( $invalid_file );
		}

		$readonly_svg = wp_tempnam( 'pwmisc-readonly.svg' );
		file_put_contents( $readonly_svg, '<svg width="10" height="10" xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>' );
		chmod( $readonly_svg, 0444 );
		try {
			$result = $feature->sanitize_on_upload(
				array( 'name' => 'readonly.svg', 'type' => 'image/svg+xml', 'tmp_name' => $readonly_svg, 'error' => 0, 'size' => filesize( $readonly_svg ) )
			);
			if ( ! is_writable( $readonly_svg ) ) {
				self::assertSame( 'Unable to save sanitized SVG file.', $result['error'] );
			}
		} finally {
			chmod( $readonly_svg, 0644 );
			unlink( $readonly_svg );
		}
	}

	/**
	 * @dataProvider provide_svg_dimension_cases
	 */
	public function test_generate_metadata_extracts_dimensions_and_restores_libxml_state(
		string $xml,
		int $expected_width,
		int $expected_height
	): void {
		$feature = new Feature();
		$file    = wp_tempnam( 'pwmisc-dim.svg' );
		file_put_contents( $file, $xml );
		$attachment_id   = $this->create_svg_attachment( $file, 'Dim SVG' );
		$previous_libxml = libxml_use_internal_errors( true );

		try {
			$metadata = $feature->generate_metadata( array( 'old' => 'value' ), $attachment_id );
			self::assertTrue( libxml_use_internal_errors() );
			self::assertSame( $expected_width, $metadata['width'] );
			self::assertSame( $expected_height, $metadata['height'] );
		} finally {
			libxml_use_internal_errors( $previous_libxml );
			unlink( $file );
		}
	}

	/**
	 * @return array<string, array{0: string, 1: int, 2: int}>
	 */
	public static function provide_svg_dimension_cases(): array {
		return array(
			'explicit width and height' => array( '<svg width="320" height="180" xmlns="http://www.w3.org/2000/svg"></svg>', 320, 180 ),
			'space-separated viewBox'   => array( '<svg viewBox="0 0 640 360" xmlns="http://www.w3.org/2000/svg"></svg>', 640, 360 ),
			'comma-separated viewBox'   => array( '<svg viewBox="0, 0,  640, 360" xmlns="http://www.w3.org/2000/svg"></svg>', 640, 360 ),
			'invalid xml'               => array( '<svg><broken></svg>', 0, 0 ),
		);
	}

	public function test_media_js_reuse_srcset_disable_dimension_fallback_and_admin_css_gating(): void {
		$feature       = new Feature();
		$attachment_id = $this->create_svg_attachment( $this->svg_file );
		$jpg_id        = self::factory()->attachment->create_object( 'image.jpg', 0, array( 'post_mime_type' => 'image/jpeg' ) );
		$missing_id    = $this->create_svg_attachment( '/tmp/pwmisc-does-not-exist.svg', 'Missing SVG' );

		// prepare_svg_for_js parses file when meta is empty and reuses $meta without disk access when present.
		$from_file = $feature->prepare_svg_for_js( array( 'mime' => 'image/svg+xml', 'url' => 'https://example.org/icon.svg', 'sizes' => array() ), get_post( $attachment_id ), array() );
		self::assertSame( 320, $from_file['sizes']['full']['width'] );

		$from_meta = $feature->prepare_svg_for_js( array( 'mime' => 'image/svg+xml', 'url' => 'https://example.org/reused.svg', 'sizes' => array() ), get_post( $missing_id ), array( 'width' => 480, 'height' => 240 ) );
		self::assertSame( 480, $from_meta['sizes']['full']['width'] );
		self::assertSame( 'landscape', $from_meta['sizes']['full']['orientation'] );

		$non_svg = $feature->prepare_svg_for_js( array( 'mime' => 'image/png', 'url' => 'https://example.org/i.png', 'sizes' => array() ), get_post( $attachment_id ), array() );
		self::assertArrayNotHasKey( 'full', $non_svg['sizes'] );
		$preset = array( 'mime' => 'image/svg+xml', 'url' => 'https://example.org/i.svg', 'sizes' => array( 'thumbnail' => array( 'width' => 10 ) ) );
		self::assertSame( $preset, $feature->prepare_svg_for_js( $preset, get_post( $attachment_id ), array() ) );

		// generate_metadata skips non-SVG and missing files.
		self::assertSame( array( 'old' => 'value' ), $feature->generate_metadata( array( 'old' => 'value' ), $jpg_id ) );
		self::assertSame( array( 'old' => 'value' ), $feature->generate_metadata( array( 'old' => 'value' ), $missing_id ) );

		// Dimension fallback & srcset disable (incl. widened hook inputs).
		self::assertSame( array( 'url.svg', 1, 1, false ), $feature->dimension_fallback( array( 'url.svg', 0, 0, false ), (string) $attachment_id, 'full', false ) );
		self::assertSame( array( 'url.jpg', 0, 0, false ), $feature->dimension_fallback( array( 'url.jpg', 0, 0, false ), $jpg_id, 'full', false ) );
		self::assertFalse( $feature->dimension_fallback( false, $attachment_id, 'full', false ) );
		self::assertSame( array(), $feature->disable_srcset( array( array( 'url' => 'https://example.org/icon.svg?v=1' ) ) ) );
		self::assertSame( array( array( 'url' => 'https://example.org/i.jpg' ) ), $feature->disable_srcset( array( array( 'url' => 'https://example.org/i.jpg' ) ) ) );
		self::assertFalse( $feature->disable_srcset( false ) );

		// Admin CSS screen gating.
		wp_dequeue_style( 'pwmisc-svg-admin' );
		$feature->enqueue_admin_css( 'edit.php' );
		self::assertFalse( wp_style_is( 'pwmisc-svg-admin', 'enqueued' ) );
		$feature->enqueue_admin_css( 'upload.php' );
		self::assertTrue( wp_style_is( 'pwmisc-svg-admin', 'enqueued' ) );
		wp_dequeue_style( 'pwmisc-svg-admin' );
		$feature->enqueue_admin_css( 'site-editor.php' );
		self::assertTrue( wp_style_is( 'pwmisc-svg-admin', 'enqueued' ) );
	}
}
