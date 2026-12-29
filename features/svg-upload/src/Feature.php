<?php
/**
 * SVG Upload feature.
 *
 * Enables SVG file uploads with automatic sanitization and media library support.
 *
 * @package PressWOW\Miscellaneous\Features\SvgUpload
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\SvgUpload;

use enshrined\svgSanitize\Sanitizer;
use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;

/**
 * SVG Upload feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Lazily instantiated sanitizer.
	 */
	private ?Sanitizer $sanitizer = null;

	/**
	 * Register WordPress hooks (admin + frontend).
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'upload_mimes', array( $this, 'add_svg_mime_type' ), 99 );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'fix_file_type_check' ), 10, 4 );
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'sanitize_on_upload' ) );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'generate_metadata' ), 10, 2 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'disable_srcset' ) );
		add_filter( 'wp_get_attachment_image_src', array( $this, 'dimension_fallback' ), 10, 4 );
		add_filter( 'wp_prepare_attachment_for_js', array( $this, 'prepare_svg_for_js' ), 10, 3 );
	}

	/**
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_css' ) );
	}

	/**
	 * Add SVG MIME type for users who can upload files.
	 *
	 * @param mixed $mimes Allowed MIME types.
	 * @return mixed
	 */
	public function add_svg_mime_type( mixed $mimes ): mixed {
		if ( is_array( $mimes ) && current_user_can( 'upload_files' ) ) {
			$mimes['svg'] = 'image/svg+xml';
		}

		return $mimes;
	}

	/**
	 * Fix WordPress file type validation for SVG files.
	 *
	 * @param mixed $checked  File check result.
	 * @param mixed $file     Full path to the file.
	 * @param mixed $filename The name of the file.
	 * @param mixed $mimes    Allowed MIME types.
	 * @return mixed
	 */
	public function fix_file_type_check( mixed $checked, mixed $file, mixed $filename, mixed $mimes ): mixed {
		unset( $file );
		if ( ! is_array( $checked ) || ! empty( $checked['type'] ) || ! is_string( $filename ) ) {
			return $checked;
		}

		$filetype = wp_check_filetype( $filename, is_array( $mimes ) ? $mimes : null );
		if ( 'svg' === $filetype['ext'] && 'image/svg+xml' === $filetype['type'] ) {
			$checked['ext']             = 'svg';
			$checked['type']            = 'image/svg+xml';
			$checked['proper_filename'] = $filename;
		}

		return $checked;
	}

	/**
	 * Validate and sanitize SVG files on upload in a single file read.
	 *
	 * @param mixed $file Upload data.
	 * @return mixed
	 */
	public function sanitize_on_upload( mixed $file ): mixed {
		if ( ! is_array( $file ) ) {
			return $file;
		}

		$name = is_string( $file['name'] ?? null ) ? $file['name'] : '';
		if ( 'svg' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
			return $file;
		}

		$file_path = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';
		if ( '' === $file_path || ! file_exists( $file_path ) ) {
			return $file;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the uploaded local SVG once for validation and sanitization.
		$dirty = file_get_contents( $file_path );
		if ( false === $dirty ) {
			$file['error'] = __( 'Unable to read SVG file for sanitization.', 'presswow-miscellaneous' );
			return $file;
		}

		if ( ! $this->is_valid_svg( $file_path, $dirty ) ) {
			$file['error'] = __( 'File is not a valid SVG.', 'presswow-miscellaneous' );
			return $file;
		}

		$sanitizer = $this->sanitizer ??= new Sanitizer();
		$sanitizer->removeRemoteReferences( true );
		$clean = $sanitizer->sanitize( $dirty );
		if ( false === $clean ) {
			$file['error'] = __( 'SVG could not be sanitized for security reasons.', 'presswow-miscellaneous' );
			return $file;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Rewrites the uploaded local SVG file after sanitization.
		if ( ! is_writable( $file_path ) || false === file_put_contents( $file_path, $clean ) ) {
			$file['error'] = __( 'Unable to save sanitized SVG file.', 'presswow-miscellaneous' );
			return $file;
		}

		return $file;
	}

	/**
	 * Generate attachment metadata for SVG files.
	 *
	 * @param mixed $metadata      Attachment metadata.
	 * @param mixed $attachment_id Attachment ID.
	 * @return mixed
	 */
	public function generate_metadata( mixed $metadata, mixed $attachment_id ): mixed {
		$attachment_id = is_scalar( $attachment_id ) ? absint( $attachment_id ) : 0;
		if ( 0 === $attachment_id || 'image/svg+xml' !== get_post_mime_type( $attachment_id ) ) {
			return $metadata;
		}

		$svg_path = get_attached_file( $attachment_id );
		if ( ! is_string( $svg_path ) || '' === $svg_path || ! file_exists( $svg_path ) ) {
			return $metadata;
		}

		$dimensions = $this->get_svg_dimensions( $svg_path );
		$upload_dir = wp_upload_dir();

		return array(
			'width'  => $dimensions['width'],
			'height' => $dimensions['height'],
			'file'   => str_replace( trailingslashit( $upload_dir['basedir'] ), '', $svg_path ),
			'sizes'  => array(),
		);
	}

	/**
	 * Disable srcset for SVG images.
	 *
	 * @param mixed $sources Image sources.
	 * @return mixed
	 */
	public function disable_srcset( mixed $sources ): mixed {
		if ( ! is_array( $sources ) || array() === $sources ) {
			return $sources;
		}

		$first = reset( $sources );
		if ( is_array( $first ) && is_string( $first['url'] ?? null ) ) {
			$path = wp_parse_url( $first['url'], PHP_URL_PATH );
			if ( 'svg' === strtolower( pathinfo( is_string( $path ) ? $path : $first['url'], PATHINFO_EXTENSION ) ) ) {
				return array();
			}
		}

		return $sources;
	}

	/**
	 * Prevent division by zero for SVGs with missing dimensions.
	 *
	 * @param mixed $image         Image data.
	 * @param mixed $attachment_id Attachment ID.
	 * @param mixed $size          Image size.
	 * @param mixed $icon          Whether to use icon.
	 * @return mixed
	 */
	public function dimension_fallback( mixed $image, mixed $attachment_id, mixed $size = '', mixed $icon = false ): mixed {
		unset( $size, $icon );
		$attachment_id = is_scalar( $attachment_id ) ? absint( $attachment_id ) : 0;
		if ( ! is_array( $image ) || 0 === $attachment_id || 'image/svg+xml' !== get_post_mime_type( $attachment_id ) ) {
			return $image;
		}

		if ( 0 === ( $image[1] ?? null ) ) {
			$image[1] = 1;
		}
		if ( 0 === ( $image[2] ?? null ) ) {
			$image[2] = 1;
		}

		return $image;
	}

	/**
	 * Add SVG dimensions and URL to attachment JS data for media library previews.
	 *
	 * @param mixed $response   Attachment response data.
	 * @param mixed $attachment Attachment post object.
	 * @param mixed $meta       Attachment metadata.
	 * @return mixed
	 */
	public function prepare_svg_for_js( mixed $response, mixed $attachment, mixed $meta ): mixed {
		if ( ! is_array( $response ) || ! $attachment instanceof \WP_Post || 'image/svg+xml' !== ( $response['mime'] ?? '' ) || ! empty( $response['sizes'] ) ) {
			return $response;
		}

		$width  = is_array( $meta ) && is_numeric( $meta['width'] ?? null ) ? (int) $meta['width'] : 0;
		$height = is_array( $meta ) && is_numeric( $meta['height'] ?? null ) ? (int) $meta['height'] : 0;

		if ( $width > 0 && $height > 0 ) {
			$dimensions = array(
				'width'  => $width,
				'height' => $height,
			);
		} else {
			$svg_path = get_attached_file( $attachment->ID );
			if ( ! is_string( $svg_path ) || '' === $svg_path || ! file_exists( $svg_path ) ) {
				return $response;
			}
			$dimensions = $this->get_svg_dimensions( $svg_path );
		}

		$response['sizes'] = array(
			'full' => array(
				'url'         => $response['url'] ?? '',
				'width'       => $dimensions['width'],
				'height'      => $dimensions['height'],
				'orientation' => $dimensions['width'] > $dimensions['height'] ? 'landscape' : 'portrait',
			),
		);

		return $response;
	}

	/**
	 * Enqueue admin CSS for SVG thumbnail display.
	 *
	 * @param mixed $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_admin_css( mixed $hook_suffix ): void {
		if ( ! is_string( $hook_suffix ) || ! in_array( $hook_suffix, array( 'upload.php', 'post.php', 'post-new.php', 'media-new.php', 'site-editor.php', 'customize.php' ), true ) ) {
			return;
		}

		wp_enqueue_style( 'pwmisc-svg-admin', PWMISC_URL . 'features/svg-upload/assets/css/svg-admin.css', array(), PWMISC_VERSION );
	}

	/**
	 * Validate that an uploaded file has an allowed XML/SVG MIME type and root <svg> markup.
	 *
	 * @param string $file_path Path to the file.
	 * @param string $content   Already-read file contents.
	 * @return bool
	 */
	private function is_valid_svg( string $file_path, string $content ): bool {
		$finfo = finfo_open( FILEINFO_MIME_TYPE );
		if ( false === $finfo ) {
			return false;
		}

		$real_mime   = finfo_file( $finfo, $file_path );
		$valid_mimes = array( 'image/svg+xml', 'image/svg', 'text/plain', 'text/html', 'application/xml', 'text/xml' );

		return in_array( $real_mime, $valid_mimes, true )
		&& str_contains( $content, '</svg>' )
		&& (bool) preg_match( '/^[\s\n]*(?:<\?xml[^>]*>\s*)?(?:<!--.*?-->\s*)*(?:<!DOCTYPE[^>]*>\s*)?(?:<!--.*?-->\s*)*<svg[^>]*>/is', $content );
	}

	/**
	 * Extract width and height dimensions from an SVG file.
	 *
	 * @param string $file_path Path to the SVG file.
	 * @return array{width: int, height: int}
	 */
	private function get_svg_dimensions( string $file_path ): array {
		$default = array(
			'width'  => 0,
			'height' => 0,
		);

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the local SVG file for dimensions.
		$content = file_get_contents( $file_path );
		if ( false === $content ) {
			return $default;
		}

		$previous_use_errors = libxml_use_internal_errors( true );
		try {
			$svg = simplexml_load_string( $content );
			libxml_clear_errors();
		} finally {
			libxml_use_internal_errors( $previous_use_errors );
		}

		if ( false === $svg ) {
			return $default;
		}

		$attributes = $svg->attributes();
		$width      = (int) ( (string) ( $attributes->width ?? '0' ) );
		$height     = (int) ( (string) ( $attributes->height ?? '0' ) );

		if ( 0 === $width && 0 === $height && isset( $attributes->viewBox ) ) {
			$viewbox = preg_split( '/[\s,]+/', trim( (string) $attributes->viewBox ), -1, PREG_SPLIT_NO_EMPTY );
			if ( is_array( $viewbox ) && 4 === count( $viewbox ) ) {
				$width  = (int) round( (float) $viewbox[2] );
				$height = (int) round( (float) $viewbox[3] );
			}
		}

		return array(
			'width'  => $width,
			'height' => $height,
		);
	}
}
