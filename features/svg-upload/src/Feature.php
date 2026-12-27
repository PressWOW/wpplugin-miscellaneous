<?php
/**
 * SVG Upload feature.
 *
 * Enables SVG file uploads with automatic sanitization
 * and proper media library integration.
 *
 * @package PressWOW\Miscellaneous\Features\SvgUpload
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\SvgUpload;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;
use enshrined\svgSanitize\Sanitizer;

/**
 * SVG Upload feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Lazily instantiated sanitizer.
	 *
	 * @var Sanitizer|null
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
		add_action( 'admin_footer', array( $this, 'render_media_library_svg_fix' ) );
	}

	/**
	 * Add SVG MIME type for all users who can upload files.
	 *
	 * @param mixed $mimes Allowed MIME types.
	 * @return mixed
	 */
	public function add_svg_mime_type( mixed $mimes ): mixed {
		if ( ! is_array( $mimes ) ) {
			return $mimes;
		}

		if ( current_user_can( 'upload_files' ) ) {
			$mimes['svg'] = 'image/svg+xml';
		}

		return $mimes;
	}

	/**
	 * Fix WordPress file type validation for SVG files.
	 *
	 * WordPress may fail to identify SVG files correctly. This ensures
	 * the extension and MIME type are properly set.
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

		$allowed_mimes = is_array( $mimes ) ? $mimes : null;
		$filetype      = wp_check_filetype( $filename, $allowed_mimes );

		if ( 'svg' === $filetype['ext'] && 'image/svg+xml' === $filetype['type'] ) {
			$checked['ext']             = 'svg';
			$checked['type']            = 'image/svg+xml';
			$checked['proper_filename'] = $filename;
		}

		return $checked;
	}

	/**
	 * Validate and sanitize SVG files on upload.
	 *
	 * @param mixed $file Upload data.
	 * @return mixed
	 */
	public function sanitize_on_upload( mixed $file ): mixed {
		if ( ! is_array( $file ) ) {
			return $file;
		}

		$name      = is_string( $file['name'] ?? null ) ? $file['name'] : '';
		$extension = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );

		if ( 'svg' !== $extension ) {
			return $file;
		}

		$file_path = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';

		if ( '' === $file_path || ! file_exists( $file_path ) ) {
			return $file;
		}

		if ( ! $this->is_valid_svg( $file_path ) ) {
			$file['error'] = __( 'File is not a valid SVG.', 'presswow-miscellaneous' );
			return $file;
		}

		$sanitizer = $this->get_sanitizer();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the uploaded local SVG file for sanitization.
		$dirty = file_get_contents( $file_path );

		if ( false === $dirty ) {
			$file['error'] = __( 'Unable to read SVG file for sanitization.', 'presswow-miscellaneous' );
			return $file;
		}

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
	 * Extracts width and height from the SVG and populates the
	 * metadata array so WordPress treats it like a proper image.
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

		$svg_path   = get_attached_file( $attachment_id );
		$upload_dir = wp_upload_dir();

		if ( ! is_string( $svg_path ) || '' === $svg_path || ! file_exists( $svg_path ) ) {
			return $metadata;
		}

		$dimensions = $this->get_svg_dimensions( $svg_path );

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
	 * SVGs scale infinitely so responsive image sources are unnecessary.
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
			$path = is_string( $path ) ? $path : $first['url'];

			if ( 'svg' === strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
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

		if ( isset( $image[1] ) && 0 === $image[1] ) {
			$image[1] = 1;
		}
		if ( isset( $image[2] ) && 0 === $image[2] ) {
			$image[2] = 1;
		}

		return $image;
	}

	/**
	 * Add SVG dimensions and URL to attachment JS data.
	 *
	 * This enables the media library to display SVG thumbnails
	 * in both grid and detail views.
	 *
	 * @param mixed $response   Attachment response data.
	 * @param mixed $attachment Attachment post object.
	 * @param mixed $meta       Attachment metadata.
	 * @return mixed
	 */
	public function prepare_svg_for_js( mixed $response, mixed $attachment, mixed $meta ): mixed {
		if ( ! is_array( $response ) || ! $attachment instanceof \WP_Post ) {
			return $response;
		}

		if ( 'image/svg+xml' !== ( $response['mime'] ?? '' ) || ! empty( $response['sizes'] ) ) {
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

		wp_enqueue_style(
			'pwmisc-svg-admin',
			plugins_url( 'features/svg-upload/assets/css/svg-admin.css', PWMISC_FILE ),
			array(),
			PWMISC_VERSION
		);
	}

	/**
	 * Render a small script to fix SVG display in the media library grid.
	 *
	 * The WordPress media library Backbone template does not handle SVGs
	 * natively in the grid view. This overrides the Attachment template
	 * to show SVGs with object-fit: contain.
	 *
	 * @return void
	 */
	public function render_media_library_svg_fix(): void {
		$screen = get_current_screen();

		if ( ! $screen || ! in_array( $screen->base, array( 'post', 'upload', 'media', 'site-editor', 'customize' ), true ) ) {
			return;
		}

		?>
		<script>
		( function() {
			/**
			 * Override the canEmbed check so SVGs are treated as images
			 * and use object-fit: contain via CSS for proper display.
			 */
			if ( typeof wp !== 'undefined' && wp.media && wp.media.view && wp.media.view.Attachment ) {
				var originalRender = wp.media.view.Attachment.prototype.render;
				wp.media.view.Attachment.prototype.render = function() {
					originalRender.apply( this, arguments );
					if ( this.model && this.model.get( 'subtype' ) === 'svg+xml' ) {
						var img = this.el.querySelector( '.thumbnail' );
						if ( img ) {
							img.src = this.model.get( 'url' );
							img.classList.add( 'pwmisc-svg-thumbnail' );
						}
						var detailImg = this.el.querySelector( '.details-image' );
						if ( detailImg ) {
							detailImg.src = this.model.get( 'url' );
							detailImg.classList.add( 'pwmisc-svg-detail' );
						}
					}
					return this;
				};
			}
		} )();
		</script>
		<?php
	}

	/**
	 * Get the sanitizer instance (lazy initialization).
	 *
	 * @return Sanitizer
	 */
	private function get_sanitizer(): Sanitizer {
		if ( null === $this->sanitizer ) {
			$this->sanitizer = new Sanitizer();
		}

		return $this->sanitizer;
	}

	/**
	 * Validate that a file is actually an SVG.
	 *
	 * Checks MIME type via fileinfo and verifies SVG XML structure.
	 *
	 * @param string $file_path Path to the file.
	 * @return bool
	 */
	private function is_valid_svg( string $file_path ): bool {
		$finfo = finfo_open( FILEINFO_MIME_TYPE );

		if ( false === $finfo ) {
			return false;
		}

		$real_mime = finfo_file( $finfo, $file_path );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the uploaded local SVG file for validation.
		$content = file_get_contents( $file_path );

		if ( false === $content ) {
			return false;
		}

		$is_svg_content = (bool) preg_match( '/^[\s\n]*(?:<\?xml[^>]*>\s*)?(?:<!--.*?-->\s*)*(?:<!DOCTYPE[^>]*>\s*)?(?:<!--.*?-->\s*)*<svg[^>]*>/is', $content )
		&& str_contains( $content, '</svg>' );

		$valid_mimes = array( 'image/svg+xml', 'image/svg', 'text/plain', 'text/html', 'application/xml', 'text/xml' );

		return $is_svg_content && in_array( $real_mime, $valid_mimes, true );
	}

	/**
	 * Extract dimensions from an SVG file.
	 *
	 * @param string $file_path Path to the SVG file.
	 * @return array{width: int, height: int}
	 */
	private function get_svg_dimensions( string $file_path ): array {
		$default = array(
			'width'  => 0,
			'height' => 0,
		);

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the uploaded local SVG file for dimensions.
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
