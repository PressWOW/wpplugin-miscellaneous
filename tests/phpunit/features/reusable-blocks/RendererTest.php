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
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'pwmisc/reusable-block' ) ) {
			register_block_type( PWMISC_PATH . 'features/reusable-blocks/blocks/reusable-block' );
		}
	}

	protected function tearDown(): void {
		unset(
			$GLOBALS['pwmisc_test_pwmlang_current_language'],
			$GLOBALS['pwmisc_test_pwmlang_post_translations']
		);
		parent::tearDown();
	}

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

		$updated_html = preg_replace( '/^(\s*)<' . preg_quote( $original_tag, '/' ) . '\b/i', '$1<' . $tag_name, $updated_html, 1 );
		if ( ! is_string( $updated_html ) ) {
			return $html;
		}

		$closing_tag      = '</' . $original_tag . '>';
		$closing_position = strripos( $updated_html, $closing_tag );
		if ( false === $closing_position ) {
			return $html;
		}

		return substr_replace( $updated_html, '</' . $tag_name . '>', $closing_position, strlen( $closing_tag ) );
	}

	private function replace_outer_support( string $html, string $class_to_remove, string $style ): string {
		$processor = new WP_HTML_Tag_Processor( $html );
		if ( ! $processor->next_tag() ) {
			return $html;
		}

		$processor->remove_class( $class_to_remove );
		$processor->set_attribute( 'style', $style );

		return $processor->get_updated_html();
	}

	/**
	 * @dataProvider provide_unrenderable_ref_cases
	 */
	public function test_unrenderable_refs_return_empty_string( string $scenario ): void {
		$attrs = match ( $scenario ) {
			'empty'     => array(),
			'zero'      => array( 'ref' => 0 ),
			'missing'   => array( 'ref' => 999999 ),
			'post_type' => array( 'ref' => (int) self::factory()->post->create( array( 'post_type' => 'post', 'post_status' => 'publish' ) ) ),
			'draft'     => array( 'ref' => $this->create_reusable_block( '<!-- wp:paragraph --><p>Draft</p><!-- /wp:paragraph -->', 'draft' ) ),
			'password'  => ( function (): array {
				$ref = $this->create_reusable_block( '<!-- wp:paragraph --><p>Secret</p><!-- /wp:paragraph -->' );
				wp_update_post( array( 'ID' => $ref, 'post_password' => 'secret' ) );
				return array( 'ref' => $ref );
			} )(),
		};

		self::assertSame( '', Renderer::render( $attrs ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_unrenderable_ref_cases(): array {
		return array(
			'empty attributes'   => array( 'empty' ),
			'zero ref'           => array( 'zero' ),
			'missing post'       => array( 'missing' ),
			'wrong post type'    => array( 'post_type' ),
			'draft block'        => array( 'draft' ),
			'password protected' => array( 'password' ),
		);
	}

	public function test_renderer_resolves_presswow_current_language_translation(): void {
		$source = $this->create_reusable_block( '<!-- wp:paragraph --><p>English source</p><!-- /wp:paragraph -->' );
		$german = $this->create_reusable_block( '<!-- wp:paragraph --><p>German source</p><!-- /wp:paragraph -->' );

		$GLOBALS['pwmisc_test_pwmlang_current_language']  = 'de';
		$GLOBALS['pwmisc_test_pwmlang_post_translations'] = array( $source => array( 'de' => $german ) );

		$output = Renderer::render( array( 'ref' => $source ) );

		self::assertStringContainsString( 'German source', $output );
		self::assertStringNotContainsString( 'English source', $output );
	}

	public function test_sole_group_flattens_preserves_settings_and_applies_overrides_including_null_deletes(): void {
		$ref = $this->create_reusable_block(
			'<!-- wp:group {"tagName":"section","anchor":"source-anchor","ariaLabel":"Source region","className":"source-custom","style":{"spacing":{"padding":{"top":"10px","bottom":"20px"}},"color":{"background":"#111111"}},"layout":{"type":"constrained"}} -->'
			. '<section id="source-anchor" aria-label="Source region" class="wp-block-group source-custom has-background" style="background-color:#111111;padding-top:10px;padding-bottom:20px">'
			. '<!-- wp:paragraph --><p>Inside source group</p><!-- /wp:paragraph -->'
			. '</section><!-- /wp:group -->'
		);

		$plain = Renderer::render( array( 'ref' => $ref ) );
		self::assertMatchesRegularExpression( '/^\s*<section\b/', $plain );
		self::assertSame( 1, $this->count_class_token( $plain, 'wp-block-group' ) );
		self::assertStringContainsString( 'id="source-anchor"', $plain );
		self::assertStringContainsString( 'aria-label="Source region"', $plain );
		self::assertStringContainsString( 'source-custom', $plain );
		self::assertStringContainsString( 'padding-top:10px', $plain );
		self::assertStringContainsString( 'padding-bottom:20px', $plain );
		self::assertSame( 2, substr_count( $plain . Renderer::render( array( 'ref' => $ref ) ), 'id="source-anchor"' ) );

		$overridden = Renderer::render(
			array(
				'ref'       => $ref,
				'overrides' => array(
					'tagName'   => 'article',
					'anchor'    => null,
					'ariaLabel' => null,
					'className' => 'instance-custom',
					'style'     => array( 'spacing' => array( 'padding' => array( 'top' => null, 'bottom' => '30px' ) ) ),
				),
			)
		);

		self::assertMatchesRegularExpression( '/^\s*<article\b/', $overridden );
		self::assertStringNotContainsString( '<section', $overridden );
		self::assertStringNotContainsString( 'id="source-anchor"', $overridden );
		self::assertStringNotContainsString( 'aria-label=', $overridden );
		self::assertStringNotContainsString( 'source-custom', $overridden );
		self::assertStringContainsString( 'instance-custom', $overridden );
		self::assertStringNotContainsString( 'padding-top:', $overridden );
		self::assertStringContainsString( 'padding-bottom:30px', $overridden );
		self::assertStringContainsString( 'background-color:#111111', $overridden );
		self::assertSame( 1, $this->count_class_token( $overridden, 'wp-block-group' ) );
	}

	public function test_non_container_and_multi_root_sources_wrap_in_one_group_with_layout_propagation(): void {
		$single = $this->create_reusable_block( '<!-- wp:paragraph --><p>Wrapped paragraph</p><!-- /wp:paragraph -->' );
		$out    = Renderer::render( array( 'ref' => $single, 'overrides' => array( 'align' => 'full', 'tagName' => 'main' ) ) );
		self::assertMatchesRegularExpression( '/^\s*<main\b/', $out );
		self::assertSame( 1, $this->count_class_token( $out, 'wp-block-group' ) );
		self::assertStringContainsString( 'alignfull', $out );

		$multi = $this->create_reusable_block(
			'<!-- wp:heading --><h2 class="wp-block-heading">First</h2><!-- /wp:heading -->'
			. '<!-- wp:paragraph --><p>Second</p><!-- /wp:paragraph -->'
		);
		$multi_out = Renderer::render( array( 'ref' => $multi, 'overrides' => array( 'anchor' => 'wrapper-anchor', 'ariaLabel' => 'Wrapper region' ) ) );
		self::assertSame( 1, $this->count_class_token( $multi_out, 'wp-block-group' ) );
		self::assertStringContainsString( 'id="wrapper-anchor"', $multi_out );
		self::assertStringContainsString( 'aria-label="Wrapper region"', $multi_out );

		$column_ref = $this->create_reusable_block(
			'<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Standalone column</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
		);
		$col_out = Renderer::render( array( 'ref' => $column_ref ) );
		self::assertStringContainsString( 'wp-block-group', $col_out );
		self::assertStringContainsString( 'wp-block-column', $col_out );

		$captured_parent_layout = null;
		$capture_parent_layout  = static function ( array $parsed_block, array $source_block, $parent_block ) use ( &$captured_parent_layout ): array {
			if ( 'core/paragraph' === ( $parsed_block['blockName'] ?? null ) && $parent_block instanceof \WP_Block && 'core/group' === $parent_block->name ) {
				$captured_parent_layout = $parsed_block['parentLayout'] ?? null;
			}
			return $parsed_block;
		};
		add_filter( 'render_block_data', $capture_parent_layout, 20, 3 );
		$layout_ref = $this->create_reusable_block( '<!-- wp:paragraph {"style":{"layout":{"columnSpan":"2"}}} --><p>Spanning child</p><!-- /wp:paragraph -->' );
		try {
			$layout_out = Renderer::render( array( 'ref' => $layout_ref, 'overrides' => array( 'layout' => array( 'type' => 'grid', 'columnCount' => 3 ) ) ) );
		} finally {
			remove_filter( 'render_block_data', $capture_parent_layout, 20 );
		}
		self::assertSame( array( 'type' => 'grid', 'columnCount' => 3 ), $captured_parent_layout );
		self::assertStringContainsString( 'wp-container-content-', $layout_out );
	}

	public function test_trailing_empty_paragraphs_are_stripped_while_internal_and_freeform_tags_survive(): void {
		$trailing = $this->create_reusable_block(
			'<!-- wp:paragraph --><p>Keep me</p><!-- /wp:paragraph -->'
			. "\n<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->"
			. "\n<!-- wp:paragraph --><p> \t<br> &nbsp; &#160; \u{00A0}</p><!-- /wp:paragraph -->"
			. "\n<!-- wp:paragraph --><p><span> </span></p><!-- /wp:paragraph -->"
		);
		$out = Renderer::render( array( 'ref' => $trailing ) );
		self::assertMatchesRegularExpression( '/<p\b[^>]*>Keep me<\/p>/', $out );
		self::assertSame( 1, substr_count( $out, '<p' ) );

		$internal = $this->create_reusable_block(
			'<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->'
			. '<!-- wp:paragraph --><p>First</p><!-- /wp:paragraph -->'
			. '<!-- wp:paragraph --><p>&nbsp;</p><!-- /wp:paragraph -->'
			. '<!-- wp:paragraph --><p>Last</p><!-- /wp:paragraph -->'
		);
		self::assertSame( 4, substr_count( Renderer::render( array( 'ref' => $internal ) ), '<p' ) );

		$freeform_before_group = $this->create_reusable_block(
			'<hr><!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>Source group</p><!-- /wp:paragraph --></div><!-- /wp:group -->'
		);
		$ff_out = Renderer::render( array( 'ref' => $freeform_before_group ) );
		self::assertStringContainsString( '<hr>', $ff_out );
		self::assertSame( 2, $this->count_class_token( $ff_out, 'wp-block-group' ) );

		$freeform_after_empty = $this->create_reusable_block( '<!-- wp:paragraph --><p></p><!-- /wp:paragraph --><hr>' );
		$after_out            = Renderer::render( array( 'ref' => $freeform_after_empty ) );
		self::assertStringContainsString( '<hr>', $after_out );
		self::assertSame( 1, substr_count( $after_out, '<p' ) );
	}

	public function test_unknown_and_malformed_overrides_are_ignored_and_classes_deduplicate(): void {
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

		$classed = Renderer::render( array( 'ref' => $ref, 'overrides' => array( 'className' => 'instance-one instance-two instance-one' ) ) );
		self::assertMatchesRegularExpression( '/class="[^"]*\binstance-one\b[^"]*\binstance-two\b[^"]*"/', $classed );
		self::assertSame( 1, substr_count( $classed, 'instance-one' ) );
	}

	public function test_public_container_filters_fire_once_and_preserve_filter_semantics_and_styles(): void {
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

		$paragraph_ref = $this->create_reusable_block( '<!-- wp:paragraph --><p>Counted</p><!-- /wp:paragraph -->' );
		$columns_ref   = $this->create_reusable_block(
			'<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Col</p><!-- /wp:paragraph --></div><!-- /wp:column --></div><!-- /wp:columns -->'
		);
		try {
			Renderer::render( array( 'ref' => $paragraph_ref, 'overrides' => array( 'className' => 'counted-group' ) ) );
			Renderer::render( array( 'ref' => $columns_ref, 'overrides' => array( 'style' => array( 'dimensions' => array( 'minHeight' => '30px' ) ) ) ) );
		} finally {
			remove_filter( 'render_block_core/group', $count_group );
			remove_filter( 'render_block_core/columns', $count_columns );
		}
		self::assertSame( 1, $group_count );
		self::assertSame( 1, $columns_count );

		// Filter semantics & support changes survive unrelated align override on both Group and Columns.
		$group_sem_filter = fn( string $html ): string => $this->replace_outer_semantics( $html, 'aside', 'filtered-group', 'Filtered group' );
		add_filter( 'render_block_core/group', $group_sem_filter );
		try {
			$out = Renderer::render( array( 'ref' => $paragraph_ref, 'overrides' => array( 'align' => 'full' ) ) );
		} finally {
			remove_filter( 'render_block_core/group', $group_sem_filter );
		}
		self::assertMatchesRegularExpression( '/^\s*<aside\b/', $out );
		self::assertStringContainsString( 'id="filtered-group"', $out );
		self::assertStringContainsString( 'alignfull', $out );

		$cols_sem_filter = fn( string $html ): string => $this->replace_outer_semantics( $html, 'nav', 'filtered-columns', 'Filtered columns' );
		add_filter( 'render_block_core/columns', $cols_sem_filter );
		try {
			$out = Renderer::render( array( 'ref' => $columns_ref, 'overrides' => array( 'align' => 'full' ) ) );
		} finally {
			remove_filter( 'render_block_core/columns', $cols_sem_filter );
		}
		self::assertMatchesRegularExpression( '/^\s*<nav\b/', $out );
		self::assertStringContainsString( 'id="filtered-columns"', $out );
		self::assertStringContainsString( 'alignfull', $out );

		$styled_group = $this->create_reusable_block(
			'<!-- wp:group {"className":"src-grp","style":{"spacing":{"padding":{"top":"20px"}}}} --><div class="wp-block-group src-grp" style="padding-top:20px"><!-- wp:paragraph --><p>G</p><!-- /wp:paragraph --></div><!-- /wp:group -->'
		);
		$grp_sup = fn( string $html ): string => $this->replace_outer_support( $html, 'src-grp', 'padding-top:91px' );
		add_filter( 'render_block_core/group', $grp_sup );
		try {
			$out = Renderer::render( array( 'ref' => $styled_group, 'overrides' => array( 'align' => 'full' ) ) );
		} finally {
			remove_filter( 'render_block_core/group', $grp_sup );
		}
		self::assertStringNotContainsString( 'src-grp', $out );
		self::assertStringContainsString( 'padding-top:91px', $out );

		$styled_cols = $this->create_reusable_block(
			'<!-- wp:columns {"className":"src-cols","style":{"spacing":{"padding":{"top":"24px"}}}} --><div class="wp-block-columns src-cols" style="padding-top:24px"><!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>C</p><!-- /wp:paragraph --></div><!-- /wp:column --></div><!-- /wp:columns -->'
		);
		$col_sup = fn( string $html ): string => $this->replace_outer_support( $html, 'src-cols', 'padding-top:92px' );
		add_filter( 'render_block_core/columns', $col_sup );
		try {
			$out = Renderer::render( array( 'ref' => $styled_cols, 'overrides' => array( 'align' => 'full' ) ) );
		} finally {
			remove_filter( 'render_block_core/columns', $col_sup );
		}
		self::assertStringNotContainsString( 'src-cols', $out );
		self::assertStringContainsString( 'padding-top:92px', $out );

		// Semicolons inside quoted style values survive unrelated overrides.
		kses_remove_filters();
		try {
			$semicolon_ref = $this->create_reusable_block(
				'<!-- wp:group --><div class="wp-block-group" style="--author-label:\'alpha;beta\';background-image:url(\'https://example.test/image.svg?label=alpha;beta\');color:red"><!-- wp:paragraph --><p>Styled</p><!-- /wp:paragraph --></div><!-- /wp:group -->'
			);
		} finally {
			kses_init_filters();
		}
		$semi_out = Renderer::render( array( 'ref' => $semicolon_ref, 'overrides' => array( 'align' => 'full' ) ) );
		self::assertStringContainsString( 'alpha;beta', $semi_out );
		self::assertStringContainsString( 'https://example.test/image.svg?label=alpha;beta', $semi_out );
	}

	public function test_sole_columns_flattens_with_group_overrides_and_explicit_layout(): void {
		$ref = $this->create_reusable_block(
			'<!-- wp:columns {"verticalAlignment":"center","isStackedOnMobile":false,"anchor":"source-columns"} -->'
			. '<div id="source-columns" class="wp-block-columns are-vertically-aligned-center is-not-stacked-on-mobile">'
			. '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Left</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
			. '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Right</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
			. '</div><!-- /wp:columns -->'
		);

		$output = Renderer::render(
			array(
				'ref'       => $ref,
				'overrides' => array(
					'tagName'   => 'section',
					'ariaLabel' => 'Columns region',
					'style'     => array( 'dimensions' => array( 'minHeight' => '40px' ) ),
				),
			)
		);
		self::assertMatchesRegularExpression( '/^\s*<section\b/', $output );
		self::assertStringContainsString( 'wp-block-columns', $output );
		self::assertStringNotContainsString( 'wp-block-group', $output );
		self::assertStringContainsString( 'are-vertically-aligned-center', $output );
		self::assertStringContainsString( 'is-not-stacked-on-mobile', $output );
		self::assertSame( 2, $this->count_class_token( $output, 'wp-block-column' ) );
		self::assertStringContainsString( 'is-layout-flex', $output );
		self::assertStringContainsString( 'min-height:40px', $output );
		self::assertStringContainsString( 'aria-label="Columns region"', $output );
		self::assertStringContainsString( 'id="source-columns"', $output );

		$grid = Renderer::render( array( 'ref' => $ref, 'overrides' => array( 'layout' => array( 'type' => 'grid', 'columnCount' => 2 ) ) ) );
		self::assertStringContainsString( 'is-layout-grid', $grid );
		self::assertStringNotContainsString( 'is-layout-flex', $grid );
	}

	public function test_source_immutability_oembed_replay_recursion_guards_and_merge_overrides(): void {
		$content = '<!-- wp:paragraph --><p>Immutable</p><!-- /wp:paragraph --><!-- wp:paragraph --><p></p><!-- /wp:paragraph -->';
		$ref     = $this->create_reusable_block( $content );
		Renderer::render( array( 'ref' => $ref, 'overrides' => array( 'className' => 'instance-class' ) ) );
		self::assertSame( $content, get_post( $ref )->post_content );

		$pre_oembed = static fn(): string => '<iframe src="https://www.example-video.test/embed/abc"></iframe>';
		add_filter( 'pre_oembed_result', $pre_oembed );
		$embed_ref = $this->create_reusable_block(
			"<!-- wp:embed {\"url\":\"https://www.example-video.test/watch?v=abc\",\"type\":\"video\",\"providerNameSlug\":\"example\"} -->\n"
			. "<figure class=\"wp-block-embed is-type-video\"><div class=\"wp-block-embed__wrapper\">\nhttps://www.example-video.test/watch?v=abc\n</div></figure>\n<!-- /wp:embed -->"
		);
		try {
			$embed_out = Renderer::render( array( 'ref' => $embed_ref ) );
		} finally {
			remove_filter( 'pre_oembed_result', $pre_oembed );
		}
		self::assertStringContainsString( '<iframe', $embed_out );

		// Direct and indirect recursion guards.
		$direct = $this->create_reusable_block( '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' );
		wp_update_post( array( 'ID' => $direct, 'post_content' => sprintf( '<!-- wp:pwmisc/reusable-block {"ref":%d} /-->', $direct ) ) );
		self::assertSame( '', trim( Renderer::render( array( 'ref' => $direct ) ) ) );

		$first  = $this->create_reusable_block( '<!-- wp:paragraph --><p>a</p><!-- /wp:paragraph -->' );
		$second = $this->create_reusable_block( sprintf( '<!-- wp:pwmisc/reusable-block {"ref":%d} /-->', $first ) );
		wp_update_post( array( 'ID' => $first, 'post_content' => sprintf( '<!-- wp:pwmisc/reusable-block {"ref":%d} /-->', $second ) ) );
		self::assertSame( '', trim( Renderer::render( array( 'ref' => $first ) ) ) );

		// Deep merge, null delete, list replace, and empty object vs empty list parity.
		self::assertSame(
			array( 'style' => array( 'spacing' => array( 'margin' => array( 'bottom' => '2px' ), 'padding' => '9px' ), 'filters' => array( 'replacement' ) ) ),
			Renderer::merge_overrides(
				array( 'anchor' => 'source', 'style' => array( 'spacing' => array( 'margin' => array( 'top' => '1px', 'bottom' => '2px' ), 'padding' => '2px' ), 'filters' => array( 'first', 'second' ) ) ),
				array( 'anchor' => null, 'style' => array( 'spacing' => array( 'margin' => array( 'top' => null ), 'padding' => '9px' ), 'filters' => array( 'replacement' ) ) )
			)
		);
		self::assertSame(
			array( 'style' => array( 'spacing' => array( 'padding' => '20px' ) ), 'filters' => array() ),
			Renderer::merge_overrides(
				array( 'style' => array( 'spacing' => array( 'padding' => '20px' ) ), 'filters' => array( 'first', 'second' ) ),
				json_decode( '{"style":{},"filters":[]}', true, 512, JSON_THROW_ON_ERROR )
			)
		);
	}
}
