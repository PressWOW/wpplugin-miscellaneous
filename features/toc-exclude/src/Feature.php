<?php
/**
 * Exclude Headline from TOC feature.
 *
 * Adds an exclusion toggle to core/heading, overrides core/table-of-contents
 * rendering to omit excluded headings, and generates deterministic frontend IDs.
 *
 * @package PressWOW\Miscellaneous\Features\TocExclude
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\TocExclude;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;
use PressWOW\Miscellaneous\Services\Assets;

/**
 * Exclude Headline from TOC feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	private const HEADING_TAGS = array( 'H1', 'H2', 'H3', 'H4', 'H5', 'H6' );

	private bool $fallback_toc_registered = false;

	/**
	 * Heading anchors already present or generated during the current render.
	 *
	 * @var array<string, bool>
	 */
	private array $used_heading_anchors = array();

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
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
	}

	/**
	 * Override the render callback for core/table-of-contents.
	 *
	 * @param mixed $args Block type arguments.
	 * @param mixed $name Block type name.
	 * @return mixed
	 */
	public function override_toc_block_render( mixed $args, mixed $name ): mixed {
		if ( is_array( $args ) && 'core/table-of-contents' === $name ) {
			$args['render_callback'] = array( $this, 'render_toc_block' );
		}

		return $args;
	}

	/**
	 * Render the Table of Contents block directly without output-buffering a template require.
	 *
	 * @param mixed $attributes Block attributes.
	 * @param mixed $content    Inner block content.
	 * @param mixed $block      Block instance.
	 * @return string
	 */
	public function render_toc_block( mixed $attributes, mixed $content = '', mixed $block = null ): string {
		unset( $content, $block );

		return self::render_toc( is_array( $attributes ) ? $attributes : array() );
	}

	/**
	 * Build the Table of Contents nav markup for the current post.
	 *
	 * @param array<string, mixed> $attributes Block attributes (`ordered`, `maxLevel`).
	 * @return string
	 */
	public static function render_toc( array $attributes ): string {
		$current_post = get_post();
		if ( ! $current_post instanceof \WP_Post ) {
			return '';
		}

		$ordered      = (bool) ( $attributes['ordered'] ?? true );
		$max_level    = (int) ( $attributes['maxLevel'] ?? 6 );
		$used_anchors = array();
		$headings     = self::collect_headings( parse_blocks( $current_post->post_content ), $max_level, $used_anchors );
		if ( array() === $headings ) {
			return '';
		}

		$list_tag = $ordered ? 'ol' : 'ul';

		return sprintf(
			'<nav %s><%s>%s</%s></nav>',
			get_block_wrapper_attributes(),
			tag_escape( $list_tag ),
			self::render_heading_list( self::nest_headings( $headings ), $list_tag ),
			tag_escape( $list_tag )
		);
	}

	/**
	 * Register the fallback TOC block when core/table-of-contents is not registered.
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
	 * Enqueue editor script.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		$should_register_fallback = $this->fallback_toc_registered
		|| ! \WP_Block_Type_Registry::get_instance()->is_registered( 'core/table-of-contents' );

		Assets::enqueue_editor_script(
			'pwmisc-toc-exclude-editor',
			'toc-exclude',
			array(
				'object' => 'pwmiscTocExclude',
				'data'   => array(
					'shouldRegisterFallbackToc' => $should_register_fallback,
				),
			)
		);
	}

	/**
	 * Add TOC-related attributes and deterministic IDs to heading blocks on the frontend.
	 *
	 * @param mixed $block_content Rendered block HTML.
	 * @param mixed $block         Parsed block data.
	 * @return mixed
	 */
	public function add_toc_exclude_attribute( mixed $block_content, mixed $block ): mixed {
		if ( ! is_string( $block_content ) || '' === $block_content || ! is_array( $block ) ) {
			return $block_content;
		}

		$post_id = (int) get_the_ID();
		if ( $this->heading_anchor_post_id !== $post_id ) {
			$this->used_heading_anchors   = array();
			$this->heading_anchor_post_id = $post_id;
		}

		$processor = new \WP_HTML_Tag_Processor( $block_content );
		if ( ! self::move_to_heading_tag( $processor ) ) {
			return $block_content;
		}

		$is_excluded     = ! empty( $block['attrs']['excludeFromToc'] );
		$existing_anchor = self::trim_attr( $processor->get_attribute( 'id' ) );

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
					$processor->set_attribute( 'id', self::reserve_anchor( $base_anchor, $this->used_heading_anchors ) );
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
		$post_id                      = get_the_ID();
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
	 * @param string $content Heading text or HTML.
	 * @return string
	 */
	public static function generate_heading_anchor( string $content ): string {
		$plain = self::normalize_heading_text( $content );

		return '' !== $plain ? sanitize_title( $plain ) : '';
	}

	/**
	 * Resolve the frontend anchor that should be used for a TOC heading.
	 *
	 * @param array<string, mixed> $block        Parsed block data.
	 * @param string               $block_html   Heading block HTML.
	 * @param array<string, bool>  $used_anchors Anchors already used in this content render.
	 * @return string
	 */
	public static function resolve_heading_anchor( array $block, string $block_html, array &$used_anchors ): string {
		$existing_anchor = self::reserve_existing_heading_anchor( $block, $block_html, $used_anchors );
		if ( '' !== $existing_anchor ) {
			return $existing_anchor;
		}

		$base_anchor = self::generate_heading_anchor( self::get_heading_text( $block, $block_html ) );

		return '' !== $base_anchor ? self::reserve_anchor( $base_anchor, $used_anchors ) : '';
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
		$anchor = self::get_block_anchor_attribute( $block );
		if ( '' === $anchor ) {
			$processor = new \WP_HTML_Tag_Processor( $block_html );
			$anchor    = self::move_to_heading_tag( $processor ) ? self::trim_attr( $processor->get_attribute( 'id' ) ) : '';
		}

		if ( '' !== $anchor ) {
			$used_anchors[ $anchor ] = true;
		}

		return $anchor;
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
	 * Recursively collect non-excluded headings from parsed blocks.
	 *
	 * @param array<int, array<string, mixed>> $blocks       Parsed blocks.
	 * @param int                              $max_level    Maximum heading level.
	 * @param array<string, bool>              $used_anchors Anchors reserved during the walk.
	 * @return array<int, array{content: string, level: int, anchor: string}>
	 */
	private static function collect_headings( array $blocks, int $max_level, array &$used_anchors ): array {
		$headings = array();

		foreach ( $blocks as $block ) {
			if ( 'core/heading' === ( $block['blockName'] ?? '' ) ) {
				$level = (int) ( $block['attrs']['level'] ?? 2 );
				$html  = is_string( $block['innerHTML'] ?? null ) ? $block['innerHTML'] : '';

				if ( ! empty( $block['attrs']['excludeFromToc'] ) ) {
					self::reserve_existing_heading_anchor( $block, $html, $used_anchors );
				} else {
					$content = self::normalize_heading_text( $html );
					if ( '' !== $content ) {
						$anchor = self::resolve_heading_anchor( $block, $html, $used_anchors );
						if ( $level <= $max_level && '' !== $anchor ) {
							$headings[] = array(
								'content' => $content,
								'level'   => $level,
								'anchor'  => $anchor,
							);
						}
					}
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				array_push( $headings, ...self::collect_headings( $block['innerBlocks'], $max_level, $used_anchors ) );
			}
		}

		return $headings;
	}

	/**
	 * Convert a flat heading list into a nested tree.
	 *
	 * @param array<int, array{content: string, level: int, anchor: string}> $headings Flat heading list.
	 * @return array<int, array<string, mixed>>
	 */
	private static function nest_headings( array $headings ): array {
		$result = array();
		$stack  = array();

		foreach ( $headings as $heading ) {
			$entry = array(
				'heading'  => $heading,
				'children' => array(),
			);

			while ( array() !== $stack && $stack[ array_key_last( $stack ) ]['heading']['level'] >= $heading['level'] ) {
				array_pop( $stack );
			}

			if ( array() === $stack ) {
				$result[] = &$entry;
			} else {
				$stack[ array_key_last( $stack ) ]['children'][] = &$entry;
			}

			$stack[] = &$entry;
			unset( $entry );
		}

		return $result;
	}

	/**
	 * Render nested heading nodes as HTML list items.
	 *
	 * @param array<int, array<string, mixed>> $nodes    Nested heading nodes.
	 * @param string                           $list_tag List tag ('ol' or 'ul').
	 * @return string
	 */
	private static function render_heading_list( array $nodes, string $list_tag ): string {
		$html = '';
		foreach ( $nodes as $node ) {
			$html .= sprintf(
				'<li><a class="wp-block-table-of-contents__entry" href="#%s">%s</a>',
				esc_attr( (string) $node['heading']['anchor'] ),
				esc_html( (string) $node['heading']['content'] )
			);
			if ( array() !== $node['children'] ) {
				$html .= '<' . $list_tag . '>' . self::render_heading_list( $node['children'], $list_tag ) . '</' . $list_tag . '>';
			}
			$html .= '</li>';
		}

		return $html;
	}

	/**
	 * Get a saved block anchor attribute when one exists.
	 *
	 * @param array<string, mixed> $block Parsed block data.
	 * @return string
	 */
	private static function get_block_anchor_attribute( array $block ): string {
		return is_string( $block['attrs']['anchor'] ?? null ) ? trim( $block['attrs']['anchor'] ) : '';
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

		return is_string( $content ) ? self::normalize_heading_text( $content ) : '';
	}

	/**
	 * Strip tags, decode entities, and trim heading content.
	 *
	 * @param string $content Raw heading HTML or text.
	 * @return string
	 */
	private static function normalize_heading_text( string $content ): string {
		return trim( wp_specialchars_decode( wp_strip_all_tags( $content ), ENT_QUOTES ) );
	}

	/**
	 * Move an HTML tag processor to the first heading tag.
	 *
	 * @param \WP_HTML_Tag_Processor $processor HTML tag processor.
	 * @return bool
	 */
	private static function move_to_heading_tag( \WP_HTML_Tag_Processor $processor ): bool {
		while ( $processor->next_tag() ) {
			if ( in_array( $processor->get_tag(), self::HEADING_TAGS, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Normalize a string attribute value returned by WP_HTML_Tag_Processor.
	 *
	 * @param string|bool|null $value Attribute value.
	 * @return string
	 */
	private static function trim_attr( string|bool|null $value ): string {
		return is_string( $value ) ? trim( $value ) : '';
	}
}
