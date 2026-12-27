<?php
/**
 * Renderer tests for the Reusable Blocks feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\ReusableBlocks;

use PressWOW\Miscellaneous\Features\ReusableBlocks\Feature;
use PressWOW\Miscellaneous\Features\ReusableBlocks\PostTypes\Reusable_Block_Post_Type;
use PressWOW\Miscellaneous\Features\ReusableBlocks\Renderer;
use WP_Block_Type_Registry;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

final class RendererTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		( new Reusable_Block_Post_Type() )->register();
		$this->ensure_block_registered();
	}

	protected function tearDown(): void {
		unset(
			$GLOBALS['pwmisc_test_pwmlang_current_language'],
			$GLOBALS['pwmisc_test_pwmlang_post_translations'],
			$GLOBALS['pwmisc_test_pll_current_language'],
			$GLOBALS['pwmisc_test_pll_post_translations']
		);
		parent::tearDown();
	}

	private function ensure_block_registered(): void {
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'pwmisc/reusable-block' ) ) {
			register_block_type( PWMISC_PATH . 'features/reusable-blocks/blocks/reusable-block' );
		}
	}

	/**
	 * @param string $content Block content.
	 * @param string $status  Post status.
	 * @param string $title   Post title.
	 * @return int
	 */
	private function create_reusable_block( string $content, string $status = 'publish', string $title = 'Block' ): int {
		return (int) self::factory()->post->create(
			array(
				'post_type'    => Feature::POST_TYPE,
				'post_status'  => $status,
				'post_title'   => $title,
				'post_content' => $content,
			)
		);
	}

	/**
	 * Count elements carrying an exact class token.
	 *
	 * @param string $html       Rendered HTML.
	 * @param string $class_name Class token.
	 * @return int
	 */
	private function count_class_token( string $html, string $class_name ): int {
		$count     = 0;
		$processor = new WP_HTML_Tag_Processor( $html );

		while ( $processor->next_tag() ) {
			if ( $processor->has_class( $class_name ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Replace the outer element's semantic attributes as a public render filter might.
	 *
	 * @param string $html       Rendered HTML.
	 * @param string $tag_name   Replacement tag name.
	 * @param string $id         Replacement ID.
	 * @param string $aria_label Replacement accessible label.
	 * @return string
	 */
	private function replace_outer_semantics( string $html, string $tag_name, string $id, string $aria_label ): string {
		$processor = new WP_HTML_Tag_Processor( $html );

		if ( ! $processor->next_tag() ) {
			return $html;
		}

		$original_tag = strtolower( (string) $processor->get_tag() );
		$processor->set_attribute( 'id', $id );
		$processor->set_attribute( 'aria-label', $aria_label );
		$updated_html = $processor->get_updated_html();

		if ( $original_tag === $tag_name ) {
			return $updated_html;
		}

		$updated_html = preg_replace(
			'/^(\s*)<' . preg_quote( $original_tag, '/' ) . '\b/i',
			'$1<' . $tag_name,
			$updated_html,
			1
		);

		if ( ! is_string( $updated_html ) ) {
			return $html;
		}

		$closing_tag      = '</' . $original_tag . '>';
		$closing_position = strripos( $updated_html, $closing_tag );

		if ( false === $closing_position ) {
			return $html;
		}

		return substr_replace(
			$updated_html,
			'</' . $tag_name . '>',
			$closing_position,
			strlen( $closing_tag )
		);
	}

	/**
	 * Remove a source class and replace the outer element's inline style.
	 *
	 * @param string $html            Rendered HTML.
	 * @param string $class_to_remove Source class to remove.
	 * @param string $style           Replacement style declaration.
	 * @return string
	 */
	private function replace_outer_support( string $html, string $class_to_remove, string $style ): string {
		$processor = new WP_HTML_Tag_Processor( $html );

		if ( ! $processor->next_tag() ) {
			return $html;
		}

		$processor->remove_class( $class_to_remove );
		$processor->set_attribute( 'style', $style );

		return $processor->get_updated_html();
	}

	public function test_empty_ref_returns_empty_string(): void {
		self::assertSame( '', Renderer::render( array() ) );
		self::assertSame( '', Renderer::render( array( 'ref' => 0 ) ) );
	}

	public function test_missing_post_returns_empty_string(): void {
		self::assertSame( '', Renderer::render( array( 'ref' => 999999 ) ) );
	}

	public function test_wrong_post_type_returns_empty_string(): void {
		$post = (int) self::factory()->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
			)
		);

		self::assertSame( '', Renderer::render( array( 'ref' => $post ) ) );
	}

	public function test_unpublished_block_returns_empty_string(): void {
		$ref = $this->create_reusable_block( '<!-- wp:paragraph --><p>Draft</p><!-- /wp:paragraph -->', 'draft' );

		self::assertSame( '', Renderer::render( array( 'ref' => $ref ) ) );
	}

	public function test_password_protected_block_returns_empty_string(): void {
		$ref = $this->create_reusable_block( '<!-- wp:paragraph --><p>Secret</p><!-- /wp:paragraph -->' );
		wp_update_post(
			array(
				'ID'            => $ref,
				'post_password' => 'secret',
			)
		);

		self::assertSame( '', Renderer::render( array( 'ref' => $ref ) ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_renderer_prefers_the_presswow_current_language_translation(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/pwmlang-functions.php';

		$source = $this->create_reusable_block( '<!-- wp:paragraph --><p>English source</p><!-- /wp:paragraph -->' );
		$german = $this->create_reusable_block( '<!-- wp:paragraph --><p>German source</p><!-- /wp:paragraph -->' );
		$french = $this->create_reusable_block( '<!-- wp:paragraph --><p>French source</p><!-- /wp:paragraph -->' );

		$GLOBALS['pwmisc_test_pwmlang_current_language']  = 'de';
		$GLOBALS['pwmisc_test_pwmlang_post_translations'] = array(
			$source => array( 'de' => $german ),
		);
		$GLOBALS['pwmisc_test_pll_current_language']      = 'fr';
		$GLOBALS['pwmisc_test_pll_post_translations']     = array(
			$source => array( 'fr' => $french ),
		);

		$output = Renderer::render( array( 'ref' => $source ) );

		self::assertStringContainsString( 'German source', $output );
		self::assertStringNotContainsString( 'English source', $output );
		self::assertStringNotContainsString( 'French source', $output );
	}

	public function test_sole_group_is_flattened_and_preserves_source_settings(): void {
		$ref = $this->create_reusable_block(
			'<!-- wp:group {"tagName":"section","anchor":"source-anchor","ariaLabel":"Source region","className":"source-custom","style":{"spacing":{"padding":{"top":"10px","bottom":"20px"}}},"layout":{"type":"constrained"}} -->'
			. '<section id="source-anchor" aria-label="Source region" class="wp-block-group source-custom" style="padding-top:10px;padding-bottom:20px">'
			. '<!-- wp:paragraph --><p>Inside source group</p><!-- /wp:paragraph -->'
			. '</section><!-- /wp:group -->'
		);

		$output = Renderer::render( array( 'ref' => $ref ) );

		self::assertMatchesRegularExpression( '/^\s*<section\b/', $output );
		self::assertSame( 1, $this->count_class_token( $output, 'wp-block-group' ) );
		self::assertStringContainsString( 'id="source-anchor"', $output );
		self::assertStringContainsString( 'aria-label="Source region"', $output );
		self::assertStringContainsString( 'source-custom', $output );
		self::assertStringContainsString( 'padding-top:10px', $output );
		self::assertStringContainsString( 'padding-bottom:20px', $output );
		self::assertStringContainsString( 'Inside source group', $output );
	}

	public function test_sole_group_overrides_replace_settings_and_null_deletes_nested_and_top_level_values(): void {
		$ref = $this->create_reusable_block(
			'<!-- wp:group {"tagName":"section","anchor":"source-anchor","ariaLabel":"Source region","className":"source-custom","style":{"spacing":{"padding":{"top":"10px","bottom":"20px"}},"color":{"background":"#111111"}}} -->'
			. '<section id="source-anchor" aria-label="Source region" class="wp-block-group source-custom has-background" style="background-color:#111111;padding-top:10px;padding-bottom:20px">'
			. '<!-- wp:paragraph --><p>Merged group</p><!-- /wp:paragraph -->'
			. '</section><!-- /wp:group -->'
		);

		$output = Renderer::render(
			array(
				'ref'       => $ref,
				'overrides' => array(
					'tagName'   => 'article',
					'anchor'    => null,
					'ariaLabel' => null,
					'className' => 'instance-custom',
					'style'     => array(
						'spacing' => array(
							'padding' => array(
								'top'    => null,
								'bottom' => '30px',
							),
						),
					),
				),
			)
		);

		self::assertMatchesRegularExpression( '/^\s*<article\b/', $output );
		self::assertStringNotContainsString( '<section', $output );
		self::assertStringNotContainsString( 'id="source-anchor"', $output );
		self::assertStringNotContainsString( 'aria-label=', $output );
		self::assertStringNotContainsString( 'source-custom', $output );
		self::assertStringContainsString( 'instance-custom', $output );
		self::assertStringNotContainsString( 'padding-top:', $output );
		self::assertStringContainsString( 'padding-bottom:30px', $output );
		self::assertStringContainsString( 'background-color:#111111', $output );
		self::assertSame( 1, $this->count_class_token( $output, 'wp-block-group' ) );
	}

	public function test_source_anchor_is_unchanged_across_multiple_instances(): void {
		$ref = $this->create_reusable_block(
			'<!-- wp:group {"anchor":"duplicate-anchor"} --><div id="duplicate-anchor" class="wp-block-group">'
			. '<!-- wp:paragraph --><p>Anchored</p><!-- /wp:paragraph -->'
			. '</div><!-- /wp:group -->'
		);

		$output = Renderer::render( array( 'ref' => $ref ) ) . Renderer::render( array( 'ref' => $ref ) );

		self::assertSame( 2, substr_count( $output, 'id="duplicate-anchor"' ) );
	}

	public function test_single_paragraph_is_wrapped_in_one_group(): void {
		$ref = $this->create_reusable_block( '<!-- wp:paragraph --><p>Wrapped paragraph</p><!-- /wp:paragraph -->' );

		$output = Renderer::render(
			array(
				'ref'       => $ref,
				'overrides' => array(
					'align'   => 'full',
					'tagName' => 'main',
				),
			)
		);

		self::assertMatchesRegularExpression( '/^\s*<main\b/', $output );
		self::assertSame( 1, $this->count_class_token( $output, 'wp-block-group' ) );
		self::assertStringContainsString( 'alignfull', $output );
		self::assertMatchesRegularExpression( '/<p\b[^>]*>Wrapped paragraph<\/p>/', $output );
	}

	public function test_multiple_roots_are_wrapped_in_one_group_with_instance_settings(): void {
		$ref = $this->create_reusable_block(
			'<!-- wp:heading --><h2 class="wp-block-heading">First</h2><!-- /wp:heading -->'
			. '<!-- wp:paragraph --><p>Second</p><!-- /wp:paragraph -->'
		);

		$output = Renderer::render(
			array(
				'ref'       => $ref,
				'overrides' => array(
					'anchor'    => 'wrapper-anchor',
					'ariaLabel' => 'Wrapper region',
				),
			)
		);

		self::assertSame( 1, $this->count_class_token( $output, 'wp-block-group' ) );
		self::assertStringContainsString( 'id="wrapper-anchor"', $output );
		self::assertStringContainsString( 'aria-label="Wrapper region"', $output );
		self::assertStringContainsString( 'First', $output );
		self::assertStringContainsString( 'Second', $output );
	}

	public function test_group_wrapper_passes_its_layout_to_layout_sensitive_children(): void {
		$captured_parent_layout = null;
		$capture_parent_layout  = static function ( array $parsed_block, array $source_block, $parent_block ) use ( &$captured_parent_layout ): array {
			if (
				'core/paragraph' === ( $parsed_block['blockName'] ?? null )
				&& $parent_block instanceof \WP_Block
				&& 'core/group' === $parent_block->name
			) {
				$captured_parent_layout = $parsed_block['parentLayout'] ?? null;
			}

			return $parsed_block;
		};
		add_filter( 'render_block_data', $capture_parent_layout, 20, 3 );

		$ref = $this->create_reusable_block(
			'<!-- wp:paragraph {"style":{"layout":{"columnSpan":"2"}}} --><p>Spanning child</p><!-- /wp:paragraph -->'
		);

		try {
			$output = Renderer::render(
				array(
					'ref'       => $ref,
					'overrides' => array(
						'layout' => array(
							'type'        => 'grid',
							'columnCount' => 3,
						),
					),
				)
			);
		} finally {
			remove_filter( 'render_block_data', $capture_parent_layout, 20 );
		}

		self::assertSame(
			array(
				'type'        => 'grid',
				'columnCount' => 3,
			),
			$captured_parent_layout
		);
		self::assertStringContainsString( 'wp-container-content-', $output );
		self::assertStringContainsString( 'Spanning child', $output );
	}

	public function test_all_consecutive_trailing_empty_paragraph_variations_are_removed(): void {
		$ref = $this->create_reusable_block(
			'<!-- wp:paragraph --><p>Keep me</p><!-- /wp:paragraph -->'
			. "\n<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->"
			. "\n<!-- wp:paragraph --><p> \t<br> &nbsp; &#160; \u{00A0}</p><!-- /wp:paragraph -->"
			. "\n<!-- wp:paragraph --><p><span> </span></p><!-- /wp:paragraph -->"
		);

		$output = Renderer::render( array( 'ref' => $ref ) );

		self::assertMatchesRegularExpression( '/<p\b[^>]*>Keep me<\/p>/', $output );
		self::assertSame( 1, substr_count( $output, '<p' ) );
	}

	public function test_leading_and_internal_empty_paragraphs_are_preserved(): void {
		$ref = $this->create_reusable_block(
			'<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->'
			. '<!-- wp:paragraph --><p>First</p><!-- /wp:paragraph -->'
			. '<!-- wp:paragraph --><p>&nbsp;</p><!-- /wp:paragraph -->'
			. '<!-- wp:paragraph --><p>Last</p><!-- /wp:paragraph -->'
		);

		$output = Renderer::render( array( 'ref' => $ref ) );

		self::assertSame( 4, substr_count( $output, '<p' ) );
		self::assertMatchesRegularExpression( '/<p\b[^>]*><\/p>/', $output );
		self::assertMatchesRegularExpression( '/<p\b[^>]*>(?:&nbsp;|\x{00A0})<\/p>/u', $output );
	}

	public function test_tag_only_freeform_fragment_prevents_group_flattening_and_is_preserved(): void {
		$ref = $this->create_reusable_block(
			'<hr>'
			. '<!-- wp:group --><div class="wp-block-group">'
			. '<!-- wp:paragraph --><p>Source group</p><!-- /wp:paragraph -->'
			. '</div><!-- /wp:group -->'
		);

		$output = Renderer::render( array( 'ref' => $ref ) );

		self::assertStringContainsString( '<hr>', $output );
		self::assertSame( 2, $this->count_class_token( $output, 'wp-block-group' ) );
		self::assertStringContainsString( 'Source group', $output );
	}

	public function test_tag_only_fragment_after_empty_paragraph_is_not_removed_as_trailing_whitespace(): void {
		$ref = $this->create_reusable_block(
			'<!-- wp:paragraph --><p></p><!-- /wp:paragraph --><hr>'
		);

		$output = Renderer::render( array( 'ref' => $ref ) );

		self::assertStringContainsString( '<hr>', $output );
		self::assertSame( 1, substr_count( $output, '<p' ) );
	}

	public function test_unknown_and_malformed_overrides_are_ignored(): void {
		$ref = $this->create_reusable_block( '<!-- wp:paragraph --><p>Safe content</p><!-- /wp:paragraph -->' );

		$output = Renderer::render(
			array(
				'ref'       => $ref,
				'overrides' => array(
					'tagName'         => 'script',
					'align'           => array( 'full' ),
					'className'       => array( 'malformed' ),
					'style'           => 'padding-top:999px',
					'backgroundColor' => array( 'red' ),
					'layout'          => 'flex',
					'ariaLabel'       => array( 'Unsafe' ),
					'anchor'          => array( 'unsafe' ),
					'content'         => '<script>bad()</script>',
					'unknownKey'      => 'unknown-value',
				),
			)
		);

		self::assertMatchesRegularExpression( '/^\s*<div\b/', $output );
		self::assertStringNotContainsString( '<script', $output );
		self::assertStringNotContainsString( 'padding-top:999px', $output );
		self::assertStringNotContainsString( 'malformed', $output );
		self::assertStringNotContainsString( 'unknown-value', $output );
		self::assertStringContainsString( 'Safe content', $output );
	}

	public function test_valid_custom_class_is_applied_to_the_group_wrapper(): void {
		$ref = $this->create_reusable_block( '<!-- wp:paragraph --><p>Custom class</p><!-- /wp:paragraph -->' );

		$output = Renderer::render(
			array(
				'ref'       => $ref,
				'overrides' => array( 'className' => 'instance-one instance-two instance-one' ),
			)
		);

		self::assertMatchesRegularExpression( '/class="[^"]*\binstance-one\b[^"]*\binstance-two\b[^"]*"/', $output );
		self::assertSame( 1, substr_count( $output, 'instance-one' ) );
	}

	public function test_support_calculation_does_not_fire_public_container_filters_for_probes(): void {
		$group_count   = 0;
		$columns_count = 0;
		$count_group   = static function ( string $html ) use ( &$group_count ): string {
			++$group_count;
			return $html;
		};
		$count_columns = static function ( string $html ) use ( &$columns_count ): string {
			++$columns_count;
			return $html;
		};
		add_filter( 'render_block_core/group', $count_group );
		add_filter( 'render_block_core/columns', $count_columns );

		$paragraph_ref = $this->create_reusable_block(
			'<!-- wp:paragraph --><p>Counted wrapper</p><!-- /wp:paragraph -->'
		);
		$columns_ref   = $this->create_reusable_block(
			'<!-- wp:columns --><div class="wp-block-columns">'
			. '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Counted columns</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
			. '</div><!-- /wp:columns -->'
		);

		try {
			Renderer::render(
				array(
					'ref'       => $paragraph_ref,
					'overrides' => array( 'className' => 'counted-group' ),
				)
			);
			Renderer::render(
				array(
					'ref'       => $columns_ref,
					'overrides' => array(
						'style' => array(
							'dimensions' => array( 'minHeight' => '30px' ),
						),
					),
				)
			);
		} finally {
			remove_filter( 'render_block_core/group', $count_group );
			remove_filter( 'render_block_core/columns', $count_columns );
		}

		self::assertSame( 1, $group_count );
		self::assertSame( 1, $columns_count );
	}

	public function test_unrelated_wrapper_override_preserves_public_group_filter_semantics(): void {
		$filter = function ( string $html ): string {
			return $this->replace_outer_semantics(
				$html,
				'aside',
				'filtered-group',
				'Filtered group'
			);
		};
		add_filter( 'render_block_core/group', $filter );

		$ref = $this->create_reusable_block(
			'<!-- wp:paragraph --><p>Filtered wrapper</p><!-- /wp:paragraph -->'
		);

		try {
			$output = Renderer::render(
				array(
					'ref'       => $ref,
					'overrides' => array( 'align' => 'full' ),
				)
			);
		} finally {
			remove_filter( 'render_block_core/group', $filter );
		}

		self::assertMatchesRegularExpression( '/^\s*<aside\b/', $output );
		self::assertStringContainsString( 'id="filtered-group"', $output );
		self::assertStringContainsString( 'aria-label="Filtered group"', $output );
		self::assertStringContainsString( 'alignfull', $output );
	}

	public function test_unrelated_columns_override_preserves_public_columns_filter_semantics(): void {
		$filter = function ( string $html ): string {
			return $this->replace_outer_semantics(
				$html,
				'nav',
				'filtered-columns',
				'Filtered columns'
			);
		};
		add_filter( 'render_block_core/columns', $filter );

		$ref = $this->create_reusable_block(
			'<!-- wp:columns --><div class="wp-block-columns">'
			. '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Filtered column</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
			. '</div><!-- /wp:columns -->'
		);

		try {
			$output = Renderer::render(
				array(
					'ref'       => $ref,
					'overrides' => array( 'align' => 'full' ),
				)
			);
		} finally {
			remove_filter( 'render_block_core/columns', $filter );
		}

		self::assertMatchesRegularExpression( '/^\s*<nav\b/', $output );
		self::assertStringContainsString( 'id="filtered-columns"', $output );
		self::assertStringContainsString( 'aria-label="Filtered columns"', $output );
		self::assertStringContainsString( 'alignfull', $output );
	}

	public function test_unrelated_group_override_preserves_public_filter_support_changes(): void {
		$filter = function ( string $html ): string {
			return $this->replace_outer_support(
				$html,
				'source-group-filter-class',
				'padding-top:91px'
			);
		};
		add_filter( 'render_block_core/group', $filter );

		$ref = $this->create_reusable_block(
			'<!-- wp:group {"className":"source-group-filter-class","style":{"spacing":{"padding":{"top":"20px"}}}} -->'
			. '<div class="wp-block-group source-group-filter-class" style="padding-top:20px">'
			. '<!-- wp:paragraph --><p>Filtered group support</p><!-- /wp:paragraph -->'
			. '</div><!-- /wp:group -->'
		);

		try {
			$output = Renderer::render(
				array(
					'ref'       => $ref,
					'overrides' => array( 'align' => 'full' ),
				)
			);
		} finally {
			remove_filter( 'render_block_core/group', $filter );
		}

		self::assertStringNotContainsString( 'source-group-filter-class', $output );
		self::assertStringContainsString( 'padding-top:91px', $output );
		self::assertStringNotContainsString( 'padding-top:20px', $output );
		self::assertStringContainsString( 'alignfull', $output );
	}

	public function test_unrelated_columns_override_preserves_public_filter_support_changes(): void {
		$filter = function ( string $html ): string {
			return $this->replace_outer_support(
				$html,
				'source-columns-filter-class',
				'padding-top:92px'
			);
		};
		add_filter( 'render_block_core/columns', $filter );

		$ref = $this->create_reusable_block(
			'<!-- wp:columns {"className":"source-columns-filter-class","style":{"spacing":{"padding":{"top":"24px"}}}} -->'
			. '<div class="wp-block-columns source-columns-filter-class" style="padding-top:24px">'
			. '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Filtered columns support</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
			. '</div><!-- /wp:columns -->'
		);

		try {
			$output = Renderer::render(
				array(
					'ref'       => $ref,
					'overrides' => array( 'align' => 'full' ),
				)
			);
		} finally {
			remove_filter( 'render_block_core/columns', $filter );
		}

		self::assertStringNotContainsString( 'source-columns-filter-class', $output );
		self::assertStringContainsString( 'padding-top:92px', $output );
		self::assertStringNotContainsString( 'padding-top:24px', $output );
		self::assertStringContainsString( 'alignfull', $output );
	}

	public function test_unrelated_override_preserves_semicolons_inside_author_style_values(): void {
		kses_remove_filters();
		try {
			$ref = $this->create_reusable_block(
				'<!-- wp:group --><div class="wp-block-group" style="--author-label:\'alpha;beta\';background-image:url(\'https://example.test/image.svg?label=alpha;beta\');color:red">'
				. '<!-- wp:paragraph --><p>Styled source</p><!-- /wp:paragraph -->'
				. '</div><!-- /wp:group -->'
			);
		} finally {
			kses_init_filters();
		}

		$output = Renderer::render(
			array(
				'ref'       => $ref,
				'overrides' => array( 'align' => 'full' ),
			)
		);

		self::assertStringContainsString( 'alpha;beta', $output );
		self::assertStringContainsString( 'https://example.test/image.svg?label=alpha;beta', $output );
		self::assertStringContainsString( 'alignfull', $output );
	}

	public function test_sole_columns_is_flattened_with_columns_behavior_and_group_only_overrides(): void {
		$ref = $this->create_reusable_block(
			'<!-- wp:columns {"verticalAlignment":"center","isStackedOnMobile":false,"anchor":"source-columns"} -->'
			. '<div id="source-columns" class="wp-block-columns are-vertically-aligned-center is-not-stacked-on-mobile">'
			. '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Left column</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
			. '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Right column</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
			. '</div><!-- /wp:columns -->'
		);

		$output = Renderer::render(
			array(
				'ref'       => $ref,
				'overrides' => array(
					'tagName'   => 'section',
					'ariaLabel' => 'Columns region',
					'style'     => array(
						'dimensions' => array( 'minHeight' => '40px' ),
					),
				),
			)
		);

		self::assertMatchesRegularExpression( '/^\s*<section\b/', $output );
		self::assertStringContainsString( 'wp-block-columns', $output );
		self::assertStringNotContainsString( 'wp-block-group', $output );
		self::assertStringContainsString( 'are-vertically-aligned-center', $output );
		self::assertStringContainsString( 'is-not-stacked-on-mobile', $output );
		self::assertSame( 2, $this->count_class_token( $output, 'wp-block-column' ) );
		self::assertStringContainsString( 'Left column', $output );
		self::assertStringContainsString( 'Right column', $output );
		self::assertStringContainsString( 'is-layout-flex', $output );
		self::assertStringContainsString( 'wp-container-core-columns-is-layout-', $output );
		self::assertStringContainsString( 'min-height:40px', $output );
		self::assertStringContainsString( 'aria-label="Columns region"', $output );
		self::assertStringContainsString( 'id="source-columns"', $output );
	}

	public function test_explicit_columns_layout_override_replaces_the_default_layout(): void {
		$ref = $this->create_reusable_block(
			'<!-- wp:columns --><div class="wp-block-columns">'
			. '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Grid column</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
			. '</div><!-- /wp:columns -->'
		);

		$output = Renderer::render(
			array(
				'ref'       => $ref,
				'overrides' => array(
					'layout' => array(
						'type'        => 'grid',
						'columnCount' => 2,
					),
				),
			)
		);

		self::assertStringContainsString( 'is-layout-grid', $output );
		self::assertStringNotContainsString( 'is-layout-flex', $output );
	}

	public function test_top_level_column_is_wrapped_in_a_group(): void {
		$ref = $this->create_reusable_block(
			'<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Standalone column</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
		);

		$output = Renderer::render( array( 'ref' => $ref ) );

		self::assertStringContainsString( 'wp-block-group', $output );
		self::assertStringContainsString( 'wp-block-column', $output );
		self::assertStringContainsString( 'Standalone column', $output );
	}

	public function test_rendering_does_not_change_source_content(): void {
		$content = '<!-- wp:paragraph --><p>Immutable source</p><!-- /wp:paragraph --><!-- wp:paragraph --><p></p><!-- /wp:paragraph -->';
		$ref     = $this->create_reusable_block( $content );

		Renderer::render(
			array(
				'ref'       => $ref,
				'overrides' => array( 'className' => 'instance-class' ),
			)
		);

		self::assertSame( $content, get_post( $ref )->post_content );
	}

	public function test_bare_oembed_url_is_converted_to_embed_html(): void {
		$pre_oembed = static function () {
			return '<iframe src="https://www.example-video.test/embed/abc"></iframe>';
		};
		add_filter( 'pre_oembed_result', $pre_oembed );

		$ref = $this->create_reusable_block(
			"<!-- wp:embed {\"url\":\"https://www.example-video.test/watch?v=abc\",\"type\":\"video\",\"providerNameSlug\":\"example\"} -->\n"
			. "<figure class=\"wp-block-embed is-type-video\"><div class=\"wp-block-embed__wrapper\">\n"
			. "https://www.example-video.test/watch?v=abc\n"
			. "</div></figure>\n<!-- /wp:embed -->"
		);

		$output = Renderer::render( array( 'ref' => $ref ) );

		remove_filter( 'pre_oembed_result', $pre_oembed );

		self::assertStringContainsString( '<iframe', $output );
		self::assertStringNotContainsString( "\nhttps://www.example-video.test/watch?v=abc\n", $output );
	}

	public function test_direct_recursion_is_guarded(): void {
		$ref = $this->create_reusable_block( '<!-- wp:paragraph --><p>placeholder</p><!-- /wp:paragraph -->' );

		wp_update_post(
			array(
				'ID'           => $ref,
				'post_content' => sprintf( '<!-- wp:pwmisc/reusable-block {"ref":%d} /-->', $ref ),
			)
		);

		self::assertSame( '', trim( Renderer::render( array( 'ref' => $ref ) ) ) );
	}

	public function test_indirect_recursion_is_guarded(): void {
		$first  = $this->create_reusable_block( '<!-- wp:paragraph --><p>first placeholder</p><!-- /wp:paragraph -->' );
		$second = $this->create_reusable_block( sprintf( '<!-- wp:pwmisc/reusable-block {"ref":%d} /-->', $first ) );

		wp_update_post(
			array(
				'ID'           => $first,
				'post_content' => sprintf( '<!-- wp:pwmisc/reusable-block {"ref":%d} /-->', $second ),
			)
		);

		self::assertSame( '', trim( Renderer::render( array( 'ref' => $first ) ) ) );
	}

	public function test_merge_overrides_deep_merges_replaces_lists_and_deletes_null_values(): void {
		$merged = Renderer::merge_overrides(
			array(
				'anchor' => 'source',
				'style'  => array(
					'spacing' => array(
						'margin'  => array(
							'top'    => '1px',
							'bottom' => '2px',
						),
						'padding' => '2px',
					),
					'filters' => array( 'first', 'second' ),
				),
			),
			array(
				'anchor' => null,
				'style'  => array(
					'spacing' => array(
						'margin'  => array( 'top' => null ),
						'padding' => '9px',
					),
					'filters' => array( 'replacement' ),
				),
			)
		);

		self::assertSame(
			array(
				'style' => array(
					'spacing' => array(
						'margin'  => array( 'bottom' => '2px' ),
						'padding' => '9px',
					),
					'filters' => array( 'replacement' ),
				),
			),
			$merged
		);
	}

	public function test_merge_overrides_preserves_maps_for_empty_objects_and_replaces_lists_with_empty_lists(): void {
		$decoded = json_decode(
			'{"style":{},"filters":[]}',
			true,
			512,
			JSON_THROW_ON_ERROR
		);

		$merged = Renderer::merge_overrides(
			array(
				'style'   => array(
					'spacing' => array( 'padding' => '20px' ),
				),
				'filters' => array( 'first', 'second' ),
			),
			$decoded
		);

		self::assertSame(
			array(
				'style'   => array(
					'spacing' => array( 'padding' => '20px' ),
				),
				'filters' => array(),
			),
			$merged
		);
	}
}
