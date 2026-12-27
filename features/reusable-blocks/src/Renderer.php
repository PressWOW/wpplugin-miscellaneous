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
	private const ALLOWED_TAGS = array(
		'div',
		'header',
		'main',
		'section',
		'article',
		'aside',
		'footer',
	);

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

		$ref = self::resolve_current_language_ref( $ref );

		$post = get_post( $ref );

		if (
			! $post instanceof WP_Post
			|| Feature::POST_TYPE !== $post->post_type
			|| 'publish' !== $post->post_status
			|| '' !== (string) $post->post_password
		) {
			return '';
		}

		if ( isset( self::$seen[ $ref ] ) ) {
			self::$recursive[ $ref ] = true;
			return '';
		}

		self::$seen[ $ref ] = true;

		try {
			$blocks = parse_blocks( self::handle_embeds( $post->post_content ) );
			$blocks = self::strip_trailing_empty_paragraphs( $blocks );

			$overrides = isset( $attributes['overrides'] ) && is_array( $attributes['overrides'] )
			? self::filter_group_overrides( $attributes['overrides'] )
			: array();

			$container_index = self::locate_flattened_container( $blocks );

			if ( null !== $container_index ) {
				$html = self::render_flattened_container( $blocks[ $container_index ], $overrides );
			} else {
				$html = self::render_group_wrapper( $blocks, $overrides, $ref );
			}

			return $html;
		} finally {
			unset( self::$seen[ $ref ] );

			if ( array() === self::$seen ) {
				self::$recursive = array();
			}
		}
	}

	/**
	 * Resolve a linked reusable source for the current language.
	 *
	 * @param int $ref Stored reusable source ID.
	 * @return int Current-language source ID, or the stored ID as fallback.
	 */
	private static function resolve_current_language_ref( int $ref ): int {
		if ( function_exists( 'pwmlang_get_current_language' ) && function_exists( 'pwmlang_get_post_translation' ) ) {
			$language = pwmlang_get_current_language();
			if ( '' === $language ) {
				return $ref;
			}

			$translated_id = pwmlang_get_post_translation( $ref, $language );

			return 0 < $translated_id ? $translated_id : $ref;
		}

		if ( ! function_exists( 'pll_current_language' ) || ! function_exists( 'pll_get_post' ) ) {
			return $ref;
		}

		$language = pll_current_language( 'slug' );
		if ( ! is_string( $language ) || '' === $language ) {
			return $ref;
		}

		$translated_id = pll_get_post( $ref, $language );

		return is_int( $translated_id ) && 0 < $translated_id ? $translated_id : $ref;
	}

	/**
	 * Apply core's embed handling to reusable block source content.
	 *
	 * @param string $content Raw reusable block post content.
	 * @return string
	 */
	private static function handle_embeds( string $content ): string {
		if ( ! isset( $GLOBALS['wp_embed'] ) || ! $GLOBALS['wp_embed'] instanceof WP_Embed ) {
			return $content;
		}

		$embed   = $GLOBALS['wp_embed'];
		$content = $embed->run_shortcode( $content );
		$content = $embed->autoembed( $content );

		return $content;
	}

	/**
	 * Remove consecutive empty paragraph roots from the end of a parsed source.
	 *
	 * Whitespace-only freeform fragments after a paragraph are ignored while
	 * locating the trailing root and removed together with that empty paragraph.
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
				|| ! self::is_empty_html( (string) ( $blocks[ $candidate ]['innerHTML'] ?? '' ) )
			) {
				break;
			}

			$blocks = array_slice( $blocks, 0, $candidate );
		}

		return $blocks;
	}

	/**
	 * Whether HTML is empty after tags, entities, whitespace, and NBSPs.
	 *
	 * @param string $html HTML fragment.
	 * @return bool
	 */
	private static function is_empty_html( string $html ): bool {
		$text = wp_strip_all_tags( $html );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/[\s\x{00A0}]+/u', '', $text );

		return '' === (string) $text;
	}

	/**
	 * Whether an unnamed fragment contains only whitespace and NBSP entities.
	 *
	 * Unlike paragraph cleanup, this deliberately does not strip HTML tags.
	 * Tag-only freeform content is meaningful source content and must survive.
	 *
	 * @param string $html Unnamed top-level fragment.
	 * @return bool
	 */
	private static function is_whitespace_fragment( string $html ): bool {
		$html = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return 1 === preg_match( '/\A[\s\x{00A0}]*\z/u', $html );
	}

	/**
	 * Find a sole Group or Columns root, ignoring whitespace fragments.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed top-level blocks.
	 * @return int|null
	 */
	private static function locate_flattened_container( array $blocks ): ?int {
		$named_index = null;
		$named_count = 0;

		foreach ( $blocks as $index => $block ) {
			$block_name = (string) ( $block['blockName'] ?? '' );

			if ( '' === $block_name ) {
				if ( ! self::is_whitespace_fragment( (string) ( $block['innerHTML'] ?? '' ) ) ) {
					return null;
				}

				continue;
			}

			++$named_count;
			$named_index = $index;
		}

		if ( 1 !== $named_count ) {
			return null;
		}

		$block_name = (string) ( $blocks[ $named_index ]['blockName'] ?? '' );

		return in_array( $block_name, array( 'core/group', 'core/columns' ), true )
		? $named_index
		: null;
	}

	/**
	 * Render a sole Group or Columns source without an added Group wrapper.
	 *
	 * @param array<string, mixed> $block     Parsed source container.
	 * @param array<string, mixed> $overrides Filtered instance overrides.
	 * @return string
	 */
	private static function render_flattened_container( array $block, array $overrides ): string {
		$block_name      = (string) $block['blockName'];
		$original_attrs  = isset( $block['attrs'] ) && is_array( $block['attrs'] )
		? $block['attrs']
		: array();
		$effective_attrs = self::merge_overrides( $original_attrs, $overrides );

		$block['attrs'] = $effective_attrs;
		$html           = render_block( $block );

		return self::apply_container_attributes_to_html(
			$html,
			$block_name,
			$original_attrs,
			$effective_attrs,
			array_keys( $overrides ),
			'core/columns' === $block_name ? $overrides : array()
		);
	}

	/**
	 * Render non-container source roots inside one synthetic core/group.
	 *
	 * @param array<int, array<string, mixed>> $blocks      Parsed source roots.
	 * @param array<string, mixed>             $overrides   Filtered instance overrides.
	 * @param int                              $current_ref Current source reference.
	 * @return string
	 */
	private static function render_group_wrapper( array $blocks, array $overrides, int $current_ref ): string {
		$has_content = false;
		foreach ( $blocks as $block ) {
			if (
				! empty( $block['blockName'] )
				|| ! self::is_whitespace_fragment( (string) ( $block['innerHTML'] ?? '' ) )
			) {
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
		$inner_content   = array_merge(
			array( $opening_tag ),
			array_fill( 0, count( $blocks ), null ),
			array( $closing_tag )
		);
		$synthetic       = array(
			'blockName'    => 'core/group',
			'attrs'        => $effective_attrs,
			'innerBlocks'  => $blocks,
			'innerHTML'    => $opening_tag . $closing_tag,
			'innerContent' => $inner_content,
		);
		$html            = render_block( $synthetic );

		$html = self::apply_container_attributes_to_html(
			$html,
			'core/group',
			array(),
			$effective_attrs,
			array_keys( $overrides )
		);

		$child_ref = self::sole_reusable_block_ref( $blocks );

		if ( null !== $child_ref && isset( self::$recursive[ $child_ref ] ) ) {
			self::$recursive[ $current_ref ] = true;
			return '';
		}

		return $html;
	}

	/**
	 * Return the ref from a sole reusable-block root plus whitespace.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed source roots.
	 * @return int|null
	 */
	private static function sole_reusable_block_ref( array $blocks ): ?int {
		$reusable_ref = null;

		foreach ( $blocks as $block ) {
			$block_name = (string) ( $block['blockName'] ?? '' );

			if ( '' === $block_name ) {
				if ( ! self::is_whitespace_fragment( (string) ( $block['innerHTML'] ?? '' ) ) ) {
					return null;
				}

				continue;
			}

			if ( 'pwmisc/reusable-block' !== $block_name ) {
				return null;
			}

			if ( null !== $reusable_ref ) {
				return null;
			}

			$reusable_ref = isset( $block['attrs']['ref'] ) ? (int) $block['attrs']['ref'] : 0;
		}

		return $reusable_ref;
	}

	/**
	 * Filter saved instance values to the Group setting contract.
	 *
	 * Null is valid for every key because it is the deletion marker. Objects
	 * must be associative arrays (or empty); other keys require strings.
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
				continue;
			}

			if ( 'string' === $type && is_string( $value ) ) {
				if ( 'tagName' !== $key || in_array( $value, self::ALLOWED_TAGS, true ) ) {
					$filtered[ $key ] = $value;
				}
				continue;
			}

			if (
				'object' === $type
				&& is_array( $value )
				&& ( array() === $value || ! array_is_list( $value ) )
			) {
				$filtered[ $key ] = $value;
			}
		}

		return $filtered;
	}

	/**
	 * Patch support, custom, identifier, ARIA, and semantic attributes.
	 *
	 * Core container attributes are calculated from block supports plus core's
	 * layout function so layout classes and fallback gaps are included without
	 * public render filters. Columns additionally use the reusable block's
	 * support declaration for explicit Group-only settings.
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
		array $explicit_group_attrs = array()
	): string {
		if ( '' === trim( $html ) ) {
			return $html;
		}

		if (
			$original_attrs === $effective_attrs
			&& array() === $explicit_changed_keys
			&& array() === $explicit_group_attrs
		) {
			return $html;
		}

		$original_support  = self::rendered_container_attributes( $block_name, $original_attrs );
		$effective_support = self::rendered_container_attributes( $block_name, $effective_attrs );
		$explicit_support  = array(
			'class' => '',
			'style' => '',
		);

		if ( array() !== $explicit_group_attrs ) {
			$explicit_support = self::support_attributes( 'pwmisc/reusable-block', $explicit_group_attrs );
		}

		$processor = new WP_HTML_Tag_Processor( $html );

		if ( ! $processor->next_tag() ) {
			return $html;
		}

		$old_classes = array_merge(
			self::classes_from_string( $original_support['class'] ),
			self::classes_from_string( isset( $original_attrs['className'] ) && is_string( $original_attrs['className'] ) ? $original_attrs['className'] : '' )
		);
		$new_classes = array_merge(
			self::classes_from_string( $effective_support['class'] ),
			self::classes_from_string( $explicit_support['class'] ),
			self::classes_from_string( isset( $effective_attrs['className'] ) && is_string( $effective_attrs['className'] ) ? $effective_attrs['className'] : '' ),
			array( 'core/columns' === $block_name ? 'wp-block-columns' : 'wp-block-group' )
		);
		$old_classes = array_values( array_unique( $old_classes ) );
		$new_classes = array_values( array_unique( $new_classes ) );

		foreach ( array_diff( $old_classes, $new_classes ) as $class_name ) {
			$processor->remove_class( $class_name );
		}

		foreach ( array_diff( $new_classes, $old_classes ) as $class_name ) {
			$processor->add_class( $class_name );
		}

		$existing_style = (string) ( $processor->get_attribute( 'style' ) ?? '' );
		$new_style      = self::combine_style_declarations(
			$effective_support['style'],
			$explicit_support['style']
		);
		$merged_style   = self::merge_style_declarations(
			$existing_style,
			$original_support['style'],
			$new_style
		);

		if ( '' !== $merged_style ) {
			$processor->set_attribute( 'style', $merged_style );
		} elseif ( null !== $processor->get_attribute( 'style' ) ) {
			$processor->remove_attribute( 'style' );
		}

		if ( in_array( 'anchor', $explicit_changed_keys, true ) ) {
			self::set_optional_attribute( $processor, 'id', $effective_attrs['anchor'] ?? null );
		}

		if ( in_array( 'ariaLabel', $explicit_changed_keys, true ) ) {
			self::set_optional_attribute( $processor, 'aria-label', $effective_attrs['ariaLabel'] ?? null );
		}

		$updated_html = $processor->get_updated_html();

		if ( ! in_array( 'tagName', $explicit_changed_keys, true ) ) {
			return $updated_html;
		}

		return self::replace_root_tag(
			$updated_html,
			self::semantic_tag( $effective_attrs['tagName'] ?? null )
		);
	}

	/**
	 * Calculate support and layout attributes without firing render filters.
	 *
	 * @param string               $block_name Core Group or Columns block name.
	 * @param array<string, mixed> $attrs      Block attributes.
	 * @return array{class: string, style: string}
	 */
	private static function rendered_container_attributes( string $block_name, array $attrs ): array {
		$block_support = self::support_attributes( $block_name, $attrs );
		$tag_name      = 'core/group' === $block_name
		? self::semantic_tag( $attrs['tagName'] ?? null )
		: 'div';
		$base_class    = 'core/columns' === $block_name ? 'wp-block-columns' : 'wp-block-group';
		$html          = sprintf( '<%1$s class="%2$s"></%1$s>', $tag_name, $base_class );
		$layout_html   = wp_render_layout_support_flag(
			$html,
			array(
				'blockName' => $block_name,
				'attrs'     => $attrs,
			)
		);
		$processor     = new WP_HTML_Tag_Processor( $layout_html );

		if ( ! $processor->next_tag() ) {
			return array(
				'class' => '',
				'style' => '',
			);
		}

		$rendered_classes = (string) ( $processor->get_attribute( 'class' ) ?? '' );
		$rendered_style   = (string) ( $processor->get_attribute( 'style' ) ?? '' );

		return array(
			'class' => implode(
				' ',
				array_values(
					array_unique(
						array_merge(
							self::classes_from_string( $rendered_classes ),
							self::classes_from_string( $block_support['class'] )
						)
					)
				)
			),
			'style' => self::combine_style_declarations( $rendered_style, $block_support['style'] ),
		);
	}

	/**
	 * Compute class and style strings from a registered block's supports.
	 *
	 * @param string               $block_name Block type name.
	 * @param array<string, mixed> $attrs      Block attributes.
	 * @return array{class: string, style: string}
	 */
	private static function support_attributes( string $block_name, array $attrs ): array {
		$empty = array(
			'class' => '',
			'style' => '',
		);

		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $block_name );

		if ( ! $block_type instanceof WP_Block_Type ) {
			return $empty;
		}

		$previous = WP_Block_Supports::$block_to_render;

		try {
			WP_Block_Supports::$block_to_render = array(
				'blockName' => $block_name,
				'attrs'     => $attrs,
			);

			$result = WP_Block_Supports::get_instance()->apply_block_supports();
		} finally {
			WP_Block_Supports::$block_to_render = $previous;
		}

		return array(
			'class' => isset( $result['class'] ) ? (string) $result['class'] : '',
			'style' => isset( $result['style'] ) ? (string) $result['style'] : '',
		);
	}

	/**
	 * Set or remove a string-valued root attribute.
	 *
	 * @param WP_HTML_Tag_Processor $processor HTML processor positioned on root.
	 * @param string                $attribute Attribute name.
	 * @param mixed                 $value     Effective setting.
	 * @return void
	 */
	private static function set_optional_attribute( WP_HTML_Tag_Processor $processor, string $attribute, $value ): void {
		if ( is_string( $value ) && '' !== $value ) {
			$processor->set_attribute( $attribute, $value );
		} elseif ( null !== $processor->get_attribute( $attribute ) ) {
			$processor->remove_attribute( $attribute );
		}
	}

	/**
	 * Normalize a class string to sanitized unique tokens.
	 *
	 * @param string $classes Class attribute value.
	 * @return string[]
	 */
	private static function classes_from_string( string $classes ): array {
		$tokens = preg_split( '/\s+/', trim( $classes ), -1, PREG_SPLIT_NO_EMPTY );

		if ( ! is_array( $tokens ) ) {
			return array();
		}

		$tokens = array_map( 'sanitize_html_class', $tokens );
		$tokens = array_filter( $tokens, static fn ( string $token ): bool => '' !== $token );

		return array_values( array_unique( $tokens ) );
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

		$current_tag = strtolower( $processor->get_tag() );

		if ( $current_tag === $tag_name ) {
			return $html;
		}

		$updated = preg_replace(
			'/(<)' . preg_quote( $current_tag, '/' ) . '(\b)/i',
			'$1' . $tag_name . '$2',
			$html,
			1
		);

		if ( ! is_string( $updated ) ) {
			return $html;
		}

		$closing_tag = '</' . $current_tag . '>';
		$position    = strripos( $updated, $closing_tag );

		if ( false === $position ) {
			return $html;
		}

		return substr_replace( $updated, '</' . $tag_name . '>', $position, strlen( $closing_tag ) );
	}

	/**
	 * Return a valid Group semantic element, defaulting to div.
	 *
	 * @param mixed $tag_name Candidate tag setting.
	 * @return string
	 */
	private static function semantic_tag( $tag_name ): string {
		return is_string( $tag_name ) && in_array( $tag_name, self::ALLOWED_TAGS, true )
		? $tag_name
		: 'div';
	}

	/**
	 * Merge two support style strings with later declarations winning.
	 *
	 * @param string $base     Base support declarations.
	 * @param string $override Explicit instance support declarations.
	 * @return string
	 */
	private static function combine_style_declarations( string $base, string $override ): string {
		$styles = array_merge( self::style_to_map( $base ), self::style_to_map( $override ) );

		return self::style_map_to_string( $styles );
	}

	/**
	 * Apply changed support declarations to an existing style attribute.
	 *
	 * @param string $existing  Current style attribute.
	 * @param string $old_style Original support declarations.
	 * @param string $new_style Effective support declarations.
	 * @return string
	 */
	private static function merge_style_declarations( string $existing, string $old_style, string $new_style ): string {
		$current = self::style_to_map( $existing );
		$old_map = self::style_to_map( $old_style );
		$new_map = self::style_to_map( $new_style );
		$keys    = array_unique( array_merge( array_keys( $old_map ), array_keys( $new_map ) ) );

		foreach ( $keys as $property ) {
			$had_old = array_key_exists( $property, $old_map );
			$has_new = array_key_exists( $property, $new_map );

			if ( $had_old && $has_new && $old_map[ $property ] === $new_map[ $property ] ) {
				continue;
			}

			if ( $has_new ) {
				$current[ $property ] = $new_map[ $property ];
			} else {
				unset( $current[ $property ] );
			}
		}

		return self::style_map_to_string( $current );
	}

	/**
	 * Parse a CSS declaration string into an ordered property map.
	 *
	 * @param string $css Style attribute value.
	 * @return array<string, string>
	 */
	private static function style_to_map( string $css ): array {
		$map = array();

		foreach ( self::split_style_declarations( $css ) as $declaration ) {
			$declaration = trim( $declaration );

			if ( '' === $declaration || ! str_contains( $declaration, ':' ) ) {
				continue;
			}

			list( $property, $value ) = explode( ':', $declaration, 2 );
			$property                 = trim( $property );

			if ( '' !== $property ) {
				$map[ $property ] = trim( $value );
			}
		}

		return $map;
	}

	/**
	 * Split CSS declarations without breaking quoted strings or function values.
	 *
	 * @param string $css Style attribute value.
	 * @return string[]
	 */
	private static function split_style_declarations( string $css ): array {
		$declarations = array();
		$current      = '';
		$quote        = '';
		$escaped      = false;
		$depth        = 0;
		$length       = strlen( $css );

		for ( $index = 0; $index < $length; ++$index ) {
			$character = $css[ $index ];

			if ( $escaped ) {
				$current .= $character;
				$escaped  = false;
				continue;
			}

			if ( '\\' === $character ) {
				$current .= $character;
				$escaped  = true;
				continue;
			}

			if ( '' !== $quote ) {
				$current .= $character;

				if ( $quote === $character ) {
					$quote = '';
				}
				continue;
			}

			if ( '"' === $character || "'" === $character ) {
				$quote    = $character;
				$current .= $character;
				continue;
			}

			if ( '(' === $character ) {
				++$depth;
			} elseif ( ')' === $character && $depth > 0 ) {
				--$depth;
			} elseif ( ';' === $character && 0 === $depth ) {
				$declarations[] = $current;
				$current        = '';
				continue;
			}

			$current .= $character;
		}

		$declarations[] = $current;

		return $declarations;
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
	 * Associative maps merge recursively, lists replace, and null deletes the
	 * addressed key at any depth.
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

			$base_is_map  = isset( $base[ $key ] )
			&& is_array( $base[ $key ] )
			&& ! array_is_list( $base[ $key ] );
			$value_is_map = is_array( $value )
			&& ( ! array_is_list( $value ) || ( array() === $value && $base_is_map ) );

			if ( $value_is_map ) {
				$base_value   = $base_is_map ? $base[ $key ] : array();
				$base[ $key ] = self::merge_overrides( $base_value, $value );
				continue;
			}

			$base[ $key ] = $value;
		}

		return $base;
	}
}
