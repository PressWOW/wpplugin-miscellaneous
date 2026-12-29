<?php
/**
 * Reusable Block Group-container renderer.
 *
 * A sole source Group or Columns block is flattened so its container remains
 * the outer element. Other source structures are rendered inside one synthetic
 * Group. Per-instance settings are limited to the Group attribute contract.
 *
 * @package PressWOW\Miscellaneous\Features\ReusableBlocks
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\ReusableBlocks;

use PressWOW\Miscellaneous\Services\Multilingual;
use WP_Block_Supports;
use WP_Block_Type;
use WP_Block_Type_Registry;
use WP_Embed;
use WP_HTML_Tag_Processor;
use WP_Post;

/**
 * Server-side rendering for the pwmisc/reusable-block block.
 */
final class Renderer {

	/**
	 * Group setting attributes that may be persisted as instance overrides.
	 *
	 * @var array<string, string>
	 */
	private const GROUP_SETTING_TYPES = array(
		'tagName'         => 'string',
		'align'           => 'string',
		'className'       => 'string',
		'style'           => 'object',
		'backgroundColor' => 'string',
		'textColor'       => 'string',
		'gradient'        => 'string',
		'fontSize'        => 'string',
		'fontFamily'      => 'string',
		'borderColor'     => 'string',
		'layout'          => 'object',
		'ariaLabel'       => 'string',
		'anchor'          => 'string',
	);

	/**
	 * Semantic elements supported by core/group.
	 *
	 * @var string[]
	 */
	private const ALLOWED_TAGS = array( 'div', 'header', 'main', 'section', 'article', 'aside', 'footer' );

	/**
	 * Refs currently being rendered, used to guard against infinite recursion.
	 *
	 * @var array<int, bool>
	 */
	private static array $seen = array();

	/**
	 * Refs participating in the active render stack's recursion cycle.
	 *
	 * @var array<int, bool>
	 */
	private static array $recursive = array();

	/**
	 * Render the referenced reusable block.
	 *
	 * @param array<string, mixed> $attributes Block attributes (`ref`, `overrides`).
	 * @return string Rendered HTML, or an empty string when nothing can be rendered.
	 */
	public static function render( array $attributes ): string {
		$ref = isset( $attributes['ref'] ) ? (int) $attributes['ref'] : 0;
		if ( $ref <= 0 ) {
			return '';
		}

		$ref  = Multilingual::translate_post_id( $ref );
		$post = get_post( $ref );
		if ( ! $post instanceof WP_Post || Feature::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return '';
		}

		if ( isset( self::$seen[ $ref ] ) ) {
			self::$recursive[ $ref ] = true;
			return '';
		}

		self::$seen[ $ref ] = true;

		try {
			$content = $post->post_content;
			if ( isset( $GLOBALS['wp_embed'] ) && $GLOBALS['wp_embed'] instanceof WP_Embed ) {
				$content = $GLOBALS['wp_embed']->autoembed( $GLOBALS['wp_embed']->run_shortcode( $content ) );
			}

			$blocks     = self::strip_trailing_empty_paragraphs( parse_blocks( $content ) );
			$overrides  = isset( $attributes['overrides'] ) && is_array( $attributes['overrides'] ) ? self::filter_group_overrides( $attributes['overrides'] ) : array();
			$sole_index = self::find_sole_named_block( $blocks );

			if ( null !== $sole_index && in_array( (string) ( $blocks[ $sole_index ]['blockName'] ?? '' ), array( 'core/group', 'core/columns' ), true ) ) {
				$block          = $blocks[ $sole_index ];
				$block_name     = (string) $block['blockName'];
				$original_attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
				$effective      = self::merge_overrides( $original_attrs, $overrides );
				$block['attrs'] = $effective;

				return self::apply_container_attributes_to_html(
					render_block( $block ),
					$block_name,
					$original_attrs,
					$effective,
					array_keys( $overrides ),
					'core/columns' === $block_name ? $overrides : array()
				);
			}

			return self::render_group_wrapper( $blocks, $overrides, $ref, $sole_index );
		} finally {
			unset( self::$seen[ $ref ] );
			if ( array() === self::$seen ) {
				self::$recursive = array();
			}
		}
	}

	/**
	 * Remove consecutive empty paragraph roots from the end of a parsed source.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed top-level blocks.
	 * @return array<int, array<string, mixed>>
	 */
	private static function strip_trailing_empty_paragraphs( array $blocks ): array {
		while ( array() !== $blocks ) {
			$candidate = count( $blocks ) - 1;
			while (
				$candidate >= 0
				&& empty( $blocks[ $candidate ]['blockName'] )
				&& self::is_whitespace_fragment( (string) ( $blocks[ $candidate ]['innerHTML'] ?? '' ) )
			) {
				--$candidate;
			}

			if (
				$candidate < 0
				|| 'core/paragraph' !== ( $blocks[ $candidate ]['blockName'] ?? null )
				|| ! self::is_whitespace_fragment( wp_strip_all_tags( (string) ( $blocks[ $candidate ]['innerHTML'] ?? '' ) ) )
			) {
				break;
			}

			$blocks = array_slice( $blocks, 0, $candidate );
		}

		return $blocks;
	}

	/**
	 * Whether a string contains only whitespace and NBSP entities.
	 *
	 * @param string $html Fragment or stripped text.
	 * @return bool
	 */
	private static function is_whitespace_fragment( string $html ): bool {
		return 1 === preg_match( '/\A[\s\x{00A0}]*\z/u', html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Locate the sole named root block when all other roots are whitespace fragments.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed top-level blocks.
	 * @return int|null
	 */
	private static function find_sole_named_block( array $blocks ): ?int {
		$named_index = null;

		foreach ( $blocks as $index => $block ) {
			if ( '' === (string) ( $block['blockName'] ?? '' ) ) {
				if ( ! self::is_whitespace_fragment( (string) ( $block['innerHTML'] ?? '' ) ) ) {
					return null;
				}
				continue;
			}
			if ( null !== $named_index ) {
				return null;
			}
			$named_index = $index;
		}

		return $named_index;
	}

	/**
	 * Render non-container source roots inside one synthetic core/group.
	 *
	 * @param array<int, array<string, mixed>> $blocks      Parsed source roots.
	 * @param array<string, mixed>             $overrides   Filtered instance overrides.
	 * @param int                              $current_ref Current source reference.
	 * @param int|null                         $sole_index  Index of sole named root if any.
	 * @return string
	 */
	private static function render_group_wrapper( array $blocks, array $overrides, int $current_ref, ?int $sole_index ): string {
		$has_content = false;
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['blockName'] ) || ! self::is_whitespace_fragment( (string) ( $block['innerHTML'] ?? '' ) ) ) {
				$has_content = true;
				break;
			}
		}
		if ( ! $has_content ) {
			return '';
		}

		$effective_attrs = self::merge_overrides( array(), $overrides );
		$tag_name        = self::semantic_tag( $effective_attrs['tagName'] ?? null );
		$opening_tag     = sprintf( '<%s class="wp-block-group">', $tag_name );
		$closing_tag     = sprintf( '</%s>', $tag_name );
		$html            = render_block(
			array(
				'blockName'    => 'core/group',
				'attrs'        => $effective_attrs,
				'innerBlocks'  => $blocks,
				'innerHTML'    => $opening_tag . $closing_tag,
				'innerContent' => array_merge( array( $opening_tag ), array_fill( 0, count( $blocks ), null ), array( $closing_tag ) ),
			)
		);

		$html = self::apply_container_attributes_to_html( $html, 'core/group', array(), $effective_attrs, array_keys( $overrides ) );

		if (
			null !== $sole_index
			&& 'pwmisc/reusable-block' === ( $blocks[ $sole_index ]['blockName'] ?? '' )
			&& isset( self::$recursive[ (int) ( $blocks[ $sole_index ]['attrs']['ref'] ?? 0 ) ] )
		) {
			self::$recursive[ $current_ref ] = true;
			return '';
		}

		return $html;
	}

	/**
	 * Filter saved instance values to the Group setting contract.
	 *
	 * @param array<string, mixed> $overrides Candidate saved overrides.
	 * @return array<string, mixed>
	 */
	private static function filter_group_overrides( array $overrides ): array {
		$filtered = array();
		foreach ( self::GROUP_SETTING_TYPES as $key => $type ) {
			if ( ! array_key_exists( $key, $overrides ) ) {
				continue;
			}
			$value = $overrides[ $key ];
			if ( null === $value ) {
				$filtered[ $key ] = null;
			} elseif ( 'string' === $type && is_string( $value ) ) {
				if ( 'tagName' !== $key || in_array( $value, self::ALLOWED_TAGS, true ) ) {
					$filtered[ $key ] = $value;
				}
			} elseif ( 'object' === $type && is_array( $value ) && ( array() === $value || ! array_is_list( $value ) ) ) {
				$filtered[ $key ] = $value;
			}
		}

		return $filtered;
	}

	/**
	 * Patch support, custom, identifier, ARIA, and semantic attributes on the root tag.
	 *
	 * Passes parsed class arrays and CSS property maps directly to avoid redundant
	 * string parse/serialize round-trips.
	 *
	 * @param string               $html                  Rendered container HTML.
	 * @param string               $block_name            Core source block name.
	 * @param array<string, mixed> $original_attrs        Source container attributes.
	 * @param array<string, mixed> $effective_attrs       Source plus overrides.
	 * @param string[]             $explicit_changed_keys Explicit instance attribute keys.
	 * @param array<string, mixed> $explicit_group_attrs  Group support overrides for Columns.
	 * @return string
	 */
	private static function apply_container_attributes_to_html(
		string $html,
		string $block_name,
		array $original_attrs,
		array $effective_attrs,
		array $explicit_changed_keys = array(),
		array $explicit_group_attrs = array(),
	): string {
		if ( '' === trim( $html ) || ( $original_attrs === $effective_attrs && array() === $explicit_changed_keys && array() === $explicit_group_attrs ) ) {
			return $html;
		}

		$processor = new WP_HTML_Tag_Processor( $html );
		if ( ! $processor->next_tag() ) {
			return $html;
		}

		$orig_sup = self::rendered_container_attributes( $block_name, $original_attrs );
		$eff_sup  = self::rendered_container_attributes( $block_name, $effective_attrs );
		$exp_sup  = array() !== $explicit_group_attrs
		? self::support_attributes( 'pwmisc/reusable-block', $explicit_group_attrs )
		: array(
			'classes' => array(),
			'styles'  => array(),
		);

		$old_classes = array_unique(
			array_merge(
				$orig_sup['classes'],
				self::classes_from_string( is_string( $original_attrs['className'] ?? null ) ? $original_attrs['className'] : '' )
			)
		);
		$new_classes = array_unique(
			array_merge(
				$eff_sup['classes'],
				$exp_sup['classes'],
				self::classes_from_string( is_string( $effective_attrs['className'] ?? null ) ? $effective_attrs['className'] : '' ),
				array( 'core/columns' === $block_name ? 'wp-block-columns' : 'wp-block-group' )
			)
		);

		foreach ( array_diff( $old_classes, $new_classes ) as $class_name ) {
			$processor->remove_class( $class_name );
		}
		foreach ( array_diff( $new_classes, $old_classes ) as $class_name ) {
			$processor->add_class( $class_name );
		}

		$current_styles = self::style_to_map( (string) ( $processor->get_attribute( 'style' ) ?? '' ) );
		$new_styles     = array_merge( $eff_sup['styles'], $exp_sup['styles'] );
		foreach ( array_unique( array_merge( array_keys( $orig_sup['styles'] ), array_keys( $new_styles ) ) ) as $prop ) {
			$has_new = array_key_exists( $prop, $new_styles );
			if ( array_key_exists( $prop, $orig_sup['styles'] ) && $has_new && $orig_sup['styles'][ $prop ] === $new_styles[ $prop ] ) {
				continue;
			}
			if ( $has_new ) {
				$current_styles[ $prop ] = $new_styles[ $prop ];
			} else {
				unset( $current_styles[ $prop ] );
			}
		}

		$merged_style = self::style_map_to_string( $current_styles );
		if ( '' !== $merged_style ) {
			$processor->set_attribute( 'style', $merged_style );
		} elseif ( null !== $processor->get_attribute( 'style' ) ) {
			$processor->remove_attribute( 'style' );
		}

		foreach (
			array(
				'anchor'    => 'id',
				'ariaLabel' => 'aria-label',
			) as $attr_key => $html_attr
		) {
			if ( ! in_array( $attr_key, $explicit_changed_keys, true ) ) {
				continue;
			}
			$val = $effective_attrs[ $attr_key ] ?? null;
			if ( is_string( $val ) && '' !== $val ) {
				$processor->set_attribute( $html_attr, $val );
			} elseif ( null !== $processor->get_attribute( $html_attr ) ) {
				$processor->remove_attribute( $html_attr );
			}
		}

		$updated_html = $processor->get_updated_html();

		return in_array( 'tagName', $explicit_changed_keys, true )
		? self::replace_root_tag( $updated_html, self::semantic_tag( $effective_attrs['tagName'] ?? null ) )
		: $updated_html;
	}

	/**
	 * Calculate support and layout classes/styles without firing render filters.
	 *
	 * @param string               $block_name Core Group or Columns block name.
	 * @param array<string, mixed> $attrs      Block attributes.
	 * @return array{classes: string[], styles: array<string, string>}
	 */
	private static function rendered_container_attributes( string $block_name, array $attrs ): array {
		$support     = self::support_attributes( $block_name, $attrs );
		$tag_name    = 'core/group' === $block_name ? self::semantic_tag( $attrs['tagName'] ?? null ) : 'div';
		$base_class  = 'core/columns' === $block_name ? 'wp-block-columns' : 'wp-block-group';
		$layout_html = wp_render_layout_support_flag(
			sprintf( '<%1$s class="%2$s"></%1$s>', $tag_name, $base_class ),
			array(
				'blockName' => $block_name,
				'attrs'     => $attrs,
			)
		);
		$processor   = new WP_HTML_Tag_Processor( $layout_html );
		if ( ! $processor->next_tag() ) {
			return array(
				'classes' => array(),
				'styles'  => array(),
			);
		}

		return array(
			'classes' => array_values( array_unique( array_merge( self::classes_from_string( (string) ( $processor->get_attribute( 'class' ) ?? '' ) ), $support['classes'] ) ) ),
			'styles'  => array_merge( self::style_to_map( (string) ( $processor->get_attribute( 'style' ) ?? '' ) ), $support['styles'] ),
		);
	}

	/**
	 * Compute class and style maps from a registered block's supports.
	 *
	 * @param string               $block_name Block type name.
	 * @param array<string, mixed> $attrs      Block attributes.
	 * @return array{classes: string[], styles: array<string, string>}
	 */
	private static function support_attributes( string $block_name, array $attrs ): array {
		if ( ! WP_Block_Type_Registry::get_instance()->get_registered( $block_name ) instanceof WP_Block_Type ) {
			return array(
				'classes' => array(),
				'styles'  => array(),
			);
		}

		$previous = WP_Block_Supports::$block_to_render;
		try {
			WP_Block_Supports::$block_to_render = array(
				'blockName' => $block_name,
				'attrs'     => $attrs,
			);
			$result                             = WP_Block_Supports::get_instance()->apply_block_supports();
		} finally {
			WP_Block_Supports::$block_to_render = $previous;
		}

		return array(
			'classes' => self::classes_from_string( (string) ( $result['class'] ?? '' ) ),
			'styles'  => self::style_to_map( (string) ( $result['style'] ?? '' ) ),
		);
	}

	/**
	 * Normalize a class string to sanitized unique tokens.
	 *
	 * @param string $classes Class attribute value.
	 * @return string[]
	 */
	private static function classes_from_string( string $classes ): array {
		$tokens = '' !== trim( $classes ) ? preg_split( '/\s+/', trim( $classes ), -1, PREG_SPLIT_NO_EMPTY ) : array();

		return is_array( $tokens ) ? array_values( array_unique( array_filter( array_map( 'sanitize_html_class', $tokens ) ) ) ) : array();
	}

	/**
	 * Replace the outer element name while preserving its attributes and content.
	 *
	 * @param string $html     Container HTML.
	 * @param string $tag_name Sanitized semantic tag.
	 * @return string
	 */
	private static function replace_root_tag( string $html, string $tag_name ): string {
		$processor = new WP_HTML_Tag_Processor( $html );
		if ( ! $processor->next_tag() ) {
			return $html;
		}

		$current_tag = strtolower( (string) $processor->get_tag() );
		if ( $current_tag === $tag_name ) {
			return $html;
		}

		$updated     = preg_replace( '/(<)' . preg_quote( $current_tag, '/' ) . '(\b)/i', '$1' . $tag_name . '$2', $html, 1 );
		$closing_tag = '</' . $current_tag . '>';
		$position    = is_string( $updated ) ? strripos( $updated, $closing_tag ) : false;

		return false !== $position ? substr_replace( $updated, '</' . $tag_name . '>', $position, strlen( $closing_tag ) ) : $html;
	}

	/**
	 * Return a valid Group semantic element, defaulting to div.
	 *
	 * @param mixed $tag_name Candidate tag setting.
	 * @return string
	 */
	private static function semantic_tag( mixed $tag_name ): string {
		return is_string( $tag_name ) && in_array( $tag_name, self::ALLOWED_TAGS, true ) ? $tag_name : 'div';
	}

	/**
	 * Parse a CSS declaration string into an ordered property map without breaking quoted strings or functions.
	 *
	 * @param string $css Style attribute value.
	 * @return array<string, string>
	 */
	private static function style_to_map( string $css ): array {
		if ( '' === trim( $css ) ) {
			return array();
		}

		$map     = array();
		$current = '';
		$quote   = '';
		$escaped = false;
		$depth   = 0;
		$length  = strlen( $css );

		for ( $i = 0; $i <= $length; ++$i ) {
			$char = $i < $length ? $css[ $i ] : ';';

			if ( $i < $length && ( $escaped || '\\' === $char ) ) {
				$escaped  = ! $escaped;
				$current .= $char;
				continue;
			}
			if ( $i < $length && '' !== $quote ) {
				$quote    = $quote === $char ? '' : $quote;
				$current .= $char;
				continue;
			}
			if ( $i < $length && ( '"' === $char || "'" === $char ) ) {
				$quote    = $char;
				$current .= $char;
				continue;
			}
			if ( $i < $length && '(' === $char ) {
				++$depth;
			} elseif ( $i < $length && ')' === $char && $depth > 0 ) {
				--$depth;
			} elseif ( ';' === $char && ( $i === $length || 0 === $depth ) ) {
				$decl = trim( $current );
				if ( '' !== $decl && str_contains( $decl, ':' ) ) {
					list( $prop, $val ) = explode( ':', $decl, 2 );
					$prop               = trim( $prop );
					if ( '' !== $prop ) {
						$map[ $prop ] = trim( $val );
					}
				}
				$current = '';
				continue;
			}

			$current .= $char;
		}

		return $map;
	}

	/**
	 * Serialize an ordered CSS property map.
	 *
	 * @param array<string, string> $styles CSS declarations.
	 * @return string
	 */
	private static function style_map_to_string( array $styles ): string {
		$declarations = array();
		foreach ( $styles as $property => $value ) {
			$declarations[] = $property . ':' . $value;
		}

		return array() === $declarations ? '' : implode( ';', $declarations ) . ';';
	}

	/**
	 * Recursively merge override values into base attributes.
	 *
	 * Associative maps merge recursively, lists replace, and null deletes the addressed key at any depth.
	 *
	 * @param array<string, mixed> $base      Source block attributes.
	 * @param array<string, mixed> $overrides Override attributes.
	 * @return array<string, mixed>
	 */
	public static function merge_overrides( array $base, array $overrides ): array {
		foreach ( $overrides as $key => $value ) {
			if ( null === $value ) {
				unset( $base[ $key ] );
				continue;
			}

			$base_is_map  = isset( $base[ $key ] ) && is_array( $base[ $key ] ) && ! array_is_list( $base[ $key ] );
			$value_is_map = is_array( $value ) && ( ! array_is_list( $value ) || ( array() === $value && $base_is_map ) );

			$base[ $key ] = $value_is_map
			? self::merge_overrides( $base_is_map ? $base[ $key ] : array(), $value )
			: $value;
		}

		return $base;
	}
}
