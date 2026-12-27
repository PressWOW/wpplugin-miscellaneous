<?php
/**
 * Exclude Headline from TOC feature.
 *
 * Adds a toggle to the core Heading block's Advanced section that
 * marks individual headings for exclusion from the Table of Contents
 * block. Works both in the editor (custom TOC edit component) and on
 * the frontend (render_block filters).
 *
 * @package PressWOW\Miscellaneous\Features\TocExclude
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\TocExclude;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;

/**
 * Exclude Headline from TOC feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Whether this feature registered its fallback core/table-of-contents block.
	 *
	 * @var bool
	 */
	private bool $fallback_toc_registered = false;

	/**
	 * Heading anchors already present or generated during the current render.
	 *
	 * @var array<string, bool>
	 */
	private array $used_heading_anchors = array();

	/**
	 * Post ID that the heading anchor tracking currently belongs to.
	 *
	 * @var int|null
	 */
	private ?int $heading_anchor_post_id = null;

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'render_block_core/heading', array( $this, 'add_toc_exclude_attribute' ), 10, 2 );
		add_filter( 'register_block_type_args', array( $this, 'override_toc_block_render' ), 10, 2 );
		add_filter( 'the_content', array( $this, 'reset_heading_anchor_tracking_for_content' ), 0 );
		add_action( 'the_post', array( $this, 'reset_heading_anchor_tracking' ) );
		add_action( 'init', array( $this, 'maybe_register_fallback_toc_block' ), 20 );
	}

	/**
	 * Override the render callback for core/table-of-contents regardless of who
	 * registered it (Gutenberg plugin or our fallback). This ensures our PHP
	 * template — which respects excludeFromToc — is always used for rendering.
	 *
	 * @param mixed $args Block type arguments.
	 * @param mixed $name Block type name.
	 * @return mixed
	 */
	public function override_toc_block_render( mixed $args, mixed $name ): mixed {
		if ( ! is_array( $args ) || 'core/table-of-contents' !== $name ) {
			return $args;
		}

		$args['render_callback'] = array( $this, 'render_toc_block' );

		return $args;
	}

	/**
	 * Render the Table of Contents block.
	 *
	 * Delegates to the PHP template in the toc-block directory.
	 *
	 * @param mixed $attributes Block attributes.
	 * @param mixed $content    Inner block content.
	 * @param mixed $block      Block instance.
	 * @return string Rendered HTML.
	 */
	public function render_toc_block( mixed $attributes, mixed $content, mixed $block ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$content    = is_string( $content ) ? $content : '';

		ob_start();
		require PWMISC_PATH . 'features/toc-exclude/toc-block/table-of-contents.php';
		return (string) ob_get_clean();
	}

	/**
	 * Register the fallback TOC block when core/table-of-contents is not available.
	 *
	 * This provides a Table of Contents block even without the Gutenberg plugin.
	 * When the Gutenberg plugin is active, the core TOC block takes priority,
	 * and our register_block_type_args filter injects our render callback into it.
	 *
	 * @return void
	 */
	public function maybe_register_fallback_toc_block(): void {
		if ( \WP_Block_Type_Registry::get_instance()->is_registered( 'core/table-of-contents' ) ) {
			$this->fallback_toc_registered = false;
			return;
		}

		$this->fallback_toc_registered = false !== register_block_type( PWMISC_PATH . 'features/toc-exclude/toc-block' );
	}

	/**
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
	}

	/**
	 * Enqueue editor script.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		$asset_path = PWMISC_PATH . 'features/toc-exclude/build/editor/index.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset = require $asset_path;

		wp_enqueue_script(
			'pwmisc-toc-exclude-editor',
			PWMISC_URL . 'features/toc-exclude/build/editor/index.js',
			$asset['dependencies'],
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$should_register_fallback = $this->fallback_toc_registered
		|| ! \WP_Block_Type_Registry::get_instance()->is_registered( 'core/table-of-contents' );

		wp_add_inline_script(
			'pwmisc-toc-exclude-editor',
			'window.pwmiscTocExclude = ' . (string) wp_json_encode(
				array(
					'shouldRegisterFallbackToc' => $should_register_fallback,
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Add TOC-related attributes to heading blocks on the frontend.
	 *
	 * Excluded headings get data-toc-exclude="true". Non-excluded headings
	 * also receive a rendered id when the editor did not save one, so TOC
	 * links have a target without modifying the stored block attributes.
	 *
	 * @param mixed $block_content Rendered block HTML.
	 * @param mixed $block         Parsed block data.
	 * @return mixed
	 */
	public function add_toc_exclude_attribute( mixed $block_content, mixed $block ): mixed {
		if ( ! is_string( $block_content ) || '' === $block_content || ! is_array( $block ) ) {
			return $block_content;
		}

		$this->maybe_reset_heading_anchor_tracking_for_current_post();

		$is_excluded = ! empty( $block['attrs']['excludeFromToc'] );
		$processor   = new \WP_HTML_Tag_Processor( $block_content );

		if ( ! self::move_to_heading_tag( $processor ) ) {
			return $block_content;
		}

		$existing_anchor = self::get_attribute_value( $processor->get_attribute( 'id' ) );

		if ( '' !== $existing_anchor ) {
			$this->used_heading_anchors[ $existing_anchor ] = true;
		} else {
			$explicit_anchor = self::get_block_anchor_attribute( $block );

			if ( '' !== $explicit_anchor ) {
				$processor->set_attribute( 'id', $explicit_anchor );
				$this->used_heading_anchors[ $explicit_anchor ] = true;
			} elseif ( ! $is_excluded ) {
				$base_anchor = self::generate_heading_anchor( self::get_heading_text( $block, $block_content ) );

				if ( '' !== $base_anchor ) {
					$processor->set_attribute( 'id', $this->reserve_generated_heading_anchor( $base_anchor ) );
				}
			}
		}

		if ( $is_excluded ) {
			$processor->set_attribute( 'data-toc-exclude', 'true' );
		}

		return $processor->get_updated_html();
	}

	/**
	 * Reset generated heading anchor tracking before a post render starts.
	 *
	 * @return void
	 */
	public function reset_heading_anchor_tracking(): void {
		$post_id = get_the_ID();

		$this->used_heading_anchors   = array();
		$this->heading_anchor_post_id = $post_id ? $post_id : null;
	}

	/**
	 * Reset generated heading anchor tracking before block rendering in content.
	 *
	 * @param mixed $content Post content.
	 * @return mixed
	 */
	public function reset_heading_anchor_tracking_for_content( mixed $content ): mixed {
		$this->reset_heading_anchor_tracking();

		return $content;
	}

	/**
	 * Generate the base anchor for a heading from its visible text.
	 *
	 * @param string $content Heading text.
	 * @return string
	 */
	public static function generate_heading_anchor( string $content ): string {
		$content = wp_strip_all_tags( $content );
		$content = wp_specialchars_decode( $content, ENT_QUOTES );
		$content = trim( $content );

		if ( '' === $content ) {
			return '';
		}

		return sanitize_title( $content );
	}

	/**
	 * Resolve the frontend anchor that should be used for a TOC heading.
	 *
	 * @param array<string, mixed>  $block        Parsed block data.
	 * @param string                $block_html   Heading block HTML.
	 * @param array<string, bool>   $used_anchors Anchors already used in this content render.
	 * @return string
	 */
	public static function resolve_heading_anchor( array $block, string $block_html, array &$used_anchors ): string {
		$existing_anchor = self::get_existing_heading_anchor( $block, $block_html );

		if ( '' !== $existing_anchor ) {
			$used_anchors[ $existing_anchor ] = true;
			return $existing_anchor;
		}

		$base_anchor = self::generate_heading_anchor( self::get_heading_text( $block, $block_html ) );

		if ( '' === $base_anchor ) {
			return '';
		}

		return self::reserve_anchor( $base_anchor, $used_anchors );
	}

	/**
	 * Mark an explicit saved/rendered heading anchor as already used.
	 *
	 * @param array<string, mixed> $block        Parsed block data.
	 * @param string               $block_html   Heading block HTML.
	 * @param array<string, bool>  $used_anchors Anchors already used in this content render.
	 * @return string
	 */
	public static function reserve_existing_heading_anchor( array $block, string $block_html, array &$used_anchors ): string {
		$existing_anchor = self::get_existing_heading_anchor( $block, $block_html );

		if ( '' !== $existing_anchor ) {
			$used_anchors[ $existing_anchor ] = true;
		}

		return $existing_anchor;
	}

	/**
	 * Reserve a generated anchor, adding a numeric suffix when needed.
	 *
	 * @param string              $base_anchor  Base anchor.
	 * @param array<string, bool> $used_anchors Anchors already used in this content render.
	 * @return string
	 */
	public static function reserve_anchor( string $base_anchor, array &$used_anchors ): string {
		$anchor = $base_anchor;
		$suffix = 2;

		while ( isset( $used_anchors[ $anchor ] ) ) {
			$anchor = $base_anchor . '-' . $suffix;
			++$suffix;
		}

		$used_anchors[ $anchor ] = true;

		return $anchor;
	}

	/**
	 * Reset heading tracking when the global post context changes.
	 *
	 * @return void
	 */
	private function maybe_reset_heading_anchor_tracking_for_current_post(): void {
		$post_id = get_the_ID();
		$post_id = $post_id ? $post_id : 0;

		if ( $this->heading_anchor_post_id === $post_id ) {
			return;
		}

		$this->used_heading_anchors   = array();
		$this->heading_anchor_post_id = $post_id;
	}

	/**
	 * Reserve a generated heading anchor for the current render.
	 *
	 * @param string $base_anchor Base anchor.
	 * @return string
	 */
	private function reserve_generated_heading_anchor( string $base_anchor ): string {
		return self::reserve_anchor( $base_anchor, $this->used_heading_anchors );
	}

	/**
	 * Get a saved block anchor attribute when one exists.
	 *
	 * @param array<string, mixed> $block Parsed block data.
	 * @return string
	 */
	private static function get_block_anchor_attribute( array $block ): string {
		$anchor = $block['attrs']['anchor'] ?? '';

		if ( ! is_string( $anchor ) ) {
			return '';
		}

		return trim( $anchor );
	}

	/**
	 * Get an explicit heading anchor from block attrs or rendered HTML.
	 *
	 * @param array<string, mixed> $block      Parsed block data.
	 * @param string               $block_html Heading block HTML.
	 * @return string
	 */
	private static function get_existing_heading_anchor( array $block, string $block_html ): string {
		$block_anchor = self::get_block_anchor_attribute( $block );

		if ( '' !== $block_anchor ) {
			return $block_anchor;
		}

		$processor = new \WP_HTML_Tag_Processor( $block_html );

		if ( ! self::move_to_heading_tag( $processor ) ) {
			return '';
		}

		return self::get_attribute_value( $processor->get_attribute( 'id' ) );
	}

	/**
	 * Get the plain text content for a heading block.
	 *
	 * @param array<string, mixed> $block      Parsed block data.
	 * @param string               $block_html Heading block HTML.
	 * @return string
	 */
	private static function get_heading_text( array $block, string $block_html ): string {
		$content = $block['innerHTML'] ?? $block_html;

		if ( ! is_string( $content ) ) {
			return '';
		}

		$content = wp_strip_all_tags( $content );
		$content = wp_specialchars_decode( $content, ENT_QUOTES );

		return trim( $content );
	}

	/**
	 * Move an HTML tag processor to the first heading tag.
	 *
	 * @param \WP_HTML_Tag_Processor $processor HTML tag processor.
	 * @return bool
	 */
	private static function move_to_heading_tag( \WP_HTML_Tag_Processor $processor ): bool {
		$heading_tags = array( 'H1', 'H2', 'H3', 'H4', 'H5', 'H6' );

		while ( $processor->next_tag() ) {
			if ( in_array( $processor->get_tag(), $heading_tags, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Normalize an HTML attribute value returned by WP_HTML_Tag_Processor.
	 *
	 * @param string|bool|null $value Attribute value.
	 * @return string
	 */
	private static function get_attribute_value( string|bool|null $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		return trim( $value );
	}
}
