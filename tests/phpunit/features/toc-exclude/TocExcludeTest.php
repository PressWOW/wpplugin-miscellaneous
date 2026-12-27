<?php
/**
 * Tests for the TOC exclude feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\TocExclude;

use PressWOW\Miscellaneous\Features\TocExclude\Feature;
use WP_UnitTestCase;

final class TocExcludeTest extends WP_UnitTestCase {
	public function test_toc_render_callback_is_overridden_for_core_toc_block(): void {
		$feature = new Feature();

		$args = $feature->override_toc_block_render( array(), 'core/table-of-contents' );
		self::assertSame( array( $feature, 'render_toc_block' ), $args['render_callback'] );

		self::assertSame( array( 'unchanged' => true ), $feature->override_toc_block_render( array( 'unchanged' => true ), 'core/paragraph' ) );
	}

	public function test_heading_gets_toc_attributes_on_render(): void {
		$feature = new Feature();

		$excluded_html = $feature->add_toc_exclude_attribute(
			'<h2 class="wp-block-heading">Title</h2>',
			array( 'attrs' => array( 'excludeFromToc' => true ) )
		);

		self::assertStringContainsString( 'data-toc-exclude="true"', $excluded_html );
		self::assertStringNotContainsString( 'id=', $excluded_html );

		$feature->reset_heading_anchor_tracking();

		$generated_anchor_html = $feature->add_toc_exclude_attribute(
			'<h2>Title</h2>',
			array(
				'attrs'     => array(),
				'innerHTML' => '<h2>Title</h2>',
			)
		);

		self::assertSame( '<h2 id="title">Title</h2>', $generated_anchor_html );

		$feature->reset_heading_anchor_tracking();

		$custom_anchor_html = $feature->add_toc_exclude_attribute(
			'<h2>Custom Title</h2>',
			array( 'attrs' => array( 'anchor' => 'custom-anchor' ) )
		);

		self::assertSame( '<h2 id="custom-anchor">Custom Title</h2>', $custom_anchor_html );
		self::assertSame( 'plain text', $feature->add_toc_exclude_attribute( 'plain text', array( 'attrs' => array( 'excludeFromToc' => true ) ) ) );
	}

	public function test_generated_heading_anchors_are_unique_and_preserve_existing_ids(): void {
		$feature = new Feature();
		$feature->reset_heading_anchor_tracking();

		self::assertSame(
			'<h2 id="repeated-heading">Repeated Heading</h2>',
			$feature->add_toc_exclude_attribute(
				'<h2>Repeated Heading</h2>',
				array(
					'attrs'     => array(),
					'innerHTML' => '<h2>Repeated Heading</h2>',
				)
			)
		);

		self::assertSame(
			'<h2 id="repeated-heading-2">Repeated Heading</h2>',
			$feature->add_toc_exclude_attribute(
				'<h2>Repeated Heading</h2>',
				array(
					'attrs'     => array(),
					'innerHTML' => '<h2>Repeated Heading</h2>',
				)
			)
		);

		self::assertSame(
			'<h2 id="manual-anchor">Manual Heading</h2>',
			$feature->add_toc_exclude_attribute(
				'<h2 id="manual-anchor">Manual Heading</h2>',
				array(
					'attrs'     => array(),
					'innerHTML' => '<h2 id="manual-anchor">Manual Heading</h2>',
				)
			)
		);
	}

	public function test_render_callback_and_fallback_registration_are_safe(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_content' => '<!-- wp:heading {"level":2} --><h2>Rendered Heading</h2><!-- /wp:heading -->',
			)
		);
		$query   = new \WP_Query(
			array(
				'p' => $post_id,
			)
		);
		$query->the_post();

		$feature    = new Feature();
		$block      = new \WP_Block(
			array(
				'blockName' => 'core/table-of-contents',
				'attrs'     => array(),
			)
		);
		$reflection = new \ReflectionProperty( \WP_Block_Supports::class, 'block_to_render' );
		$reflection->setValue(
			null,
			array(
				'blockName' => 'core/table-of-contents',
				'attrs'     => array(),
			)
		);

		$html = $feature->render_toc_block( array(), '', $block );
		self::assertStringContainsString( 'Rendered Heading', $html );

		if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( 'core/table-of-contents' ) ) {
			register_block_type(
				'core/table-of-contents',
				array(
					'render_callback' => '__return_empty_string',
				)
			);
		}

		$feature->maybe_register_fallback_toc_block();
		self::assertTrue( \WP_Block_Type_Registry::get_instance()->is_registered( 'core/table-of-contents' ) );
	}

	public function test_editor_asset_enqueue_noops_when_build_asset_is_missing(): void {
		$feature = new Feature();
		$feature->register_admin_hooks();
		$feature->enqueue_editor_assets();

		self::assertGreaterThan( 0, has_action( 'enqueue_block_editor_assets', array( $feature, 'enqueue_editor_assets' ) ) );
		self::assertTrue( wp_script_is( 'pwmisc-toc-exclude-editor', 'enqueued' ) );
	}

	public function test_editor_asset_requests_dependency_aware_defer(): void {
		$feature = new Feature();
		$feature->enqueue_editor_assets();

		self::assertTrue( wp_script_is( 'pwmisc-toc-exclude-editor', 'enqueued' ) );
		self::assertSame( 1, wp_scripts()->get_data( 'pwmisc-toc-exclude-editor', 'group' ) );
		self::assertSame( 'defer', wp_scripts()->get_data( 'pwmisc-toc-exclude-editor', 'strategy' ) );
	}

	public function test_editor_asset_guards_fallback_toc_when_externally_registered(): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		if ( ! $registry->is_registered( 'core/table-of-contents' ) ) {
			register_block_type( 'core/table-of-contents', array( 'render_callback' => '__return_empty_string' ) );
		}

		$feature = new Feature();
		$feature->maybe_register_fallback_toc_block();
		$feature->enqueue_editor_assets();

		$before = wp_scripts()->get_data( 'pwmisc-toc-exclude-editor', 'before' );
		$inline = is_array( $before ) ? implode( "\n", $before ) : (string) $before;
		self::assertStringContainsString( '"shouldRegisterFallbackToc":false', $inline );
	}
}
