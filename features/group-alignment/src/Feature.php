<?php
/**
 * Group Alignment feature.
 *
 * Adds left and right alignment options to the core Group block,
 * enabling text to flow around the group like the Image block.
 * Width is configurable via a sidebar slider (default 50%).
 *
 * @package PressWOW\Miscellaneous\Features\GroupAlignment
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\GroupAlignment;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;

/**
 * Group Alignment feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Default width percentage for side-aligned Group blocks.
	 *
	 * @var int
	 */
	private const DEFAULT_WIDTH = 50;

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'block_type_metadata_settings', array( $this, 'extend_group_alignment' ), 10, 2 );
		add_action( 'init', array( $this, 'register_frontend_styles' ) );
		add_filter( 'render_block_core/group', array( $this, 'apply_frontend_width' ), 10, 2 );
	}

	/**
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_editor_block_assets' ) );
	}

	/**
	 * Add left and right alignment support to the core Group block.
	 *
	 * @param mixed $settings Block type settings.
	 * @param mixed $metadata Block type metadata from block.json.
	 * @return mixed
	 */
	public function extend_group_alignment( mixed $settings, mixed $metadata ): mixed {
		if ( ! is_array( $settings ) || ! is_array( $metadata ) || 'core/group' !== ( $metadata['name'] ?? '' ) ) {
			return $settings;
		}

		$current = $settings['supports']['align'] ?? array();

		// Already supports all alignments.
		if ( true === $current ) {
			return $settings;
		}

		if ( ! is_array( $current ) ) {
			$current = array();
		}

		$settings['supports']['align'] = array_values(
			array_unique( array_merge( $current, array( 'left', 'right' ) ) )
		);

		return $settings;
	}

	/**
	 * Attach frontend styles to the core Group block.
	 *
	 * @return void
	 */
	public function register_frontend_styles(): void {
		if ( is_admin() ) {
			return;
		}

		wp_enqueue_block_style(
			'core/group',
			array(
				'handle' => 'pwmisc-group-alignment',
				'src'    => PWMISC_URL . 'features/group-alignment/assets/css/group-alignment.css',
				'path'   => PWMISC_PATH . 'features/group-alignment/assets/css/group-alignment.css',
				'ver'    => PWMISC_VERSION,
			)
		);
	}

	/**
	 * Enqueue editor script and styles for aligned Group blocks.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		$asset_path = PWMISC_PATH . 'features/group-alignment/build/editor/index.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset = require $asset_path;

		wp_enqueue_script(
			'pwmisc-group-alignment-editor',
			PWMISC_URL . 'features/group-alignment/build/editor/index.js',
			$asset['dependencies'],
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Enqueue editor block styles inside the iframe block editor canvas.
	 *
	 * @return void
	 */
	public function enqueue_editor_block_assets(): void {
		if ( ! is_admin() ) {
			return;
		}

		wp_enqueue_style(
			'pwmisc-group-alignment-editor-style',
			PWMISC_URL . 'features/group-alignment/assets/css/group-alignment-editor.css',
			array(),
			PWMISC_VERSION
		);
	}

	/**
	 * Apply max-width to side-aligned Group blocks on the frontend.
	 *
	 * Uses WP_HTML_Tag_Processor for safe HTML manipulation.
	 *
	 * @param mixed $block_content Rendered block HTML.
	 * @param mixed $block         Block data including attributes.
	 * @return mixed
	 */
	public function apply_frontend_width( mixed $block_content, mixed $block ): mixed {
		if ( ! is_string( $block_content ) || ! is_array( $block ) ) {
			return $block_content;
		}

		$align = $block['attrs']['align'] ?? '';

		if ( 'left' !== $align && 'right' !== $align ) {
			return $block_content;
		}

		$width = (int) ( $block['attrs']['sideAlignWidth'] ?? self::DEFAULT_WIDTH );

		if ( 20 > $width || 80 < $width ) {
			$width = self::DEFAULT_WIDTH;
		}

		$processor = new \WP_HTML_Tag_Processor( $block_content );

		if ( $processor->next_tag() ) {
			$existing = $processor->get_attribute( 'style' ) ?? '';
			$prefix   = ! empty( $existing ) ? rtrim( $existing, '; ' ) . ';' : '';

			$processor->set_attribute( 'style', $prefix . "max-width:{$width}%;" );

			return $processor->get_updated_html();
		}

		return $block_content;
	}
}
