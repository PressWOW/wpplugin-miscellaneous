<?php
/**
 * Integration tests for the TOC Exclude feature and fallback TOC block template.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\TocExclude;

use PressWOW\Miscellaneous\Features\TocExclude\Feature;
use WP_Block_Type_Registry;
use WP_Query;
use WP_UnitTestCase;

final class TocExcludeTest extends WP_UnitTestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['post'] );
		wp_dequeue_script( 'pwmisc-toc-exclude-editor' );
		wp_deregister_script( 'pwmisc-toc-exclude-editor' );
		parent::tearDown();
	}

	private function render_toc_for_post( string $post_content, array $attrs = array() ): string {
		$post_id = self::factory()->post->create( array( 'post_content' => $post_content ) );
		$query   = new WP_Query( array( 'p' => $post_id ) );
		$query->the_post();

		$feature  = new Feature();
		$registry = WP_Block_Type_Registry::get_instance();
		if ( ! $registry->is_registered( 'core/table-of-contents' ) ) {
			$feature->maybe_register_fallback_toc_block();
		}

		$attr_json = array() === $attrs ? '' : ' ' . wp_json_encode( $attrs );

		return do_blocks( '<!-- wp:table-of-contents' . $attr_json . ' /-->' );
	}

	public function test_toc_render_callback_override_and_heading_attributes_with_unique_anchors(): void {
		$feature = new Feature();

		$args = $feature->override_toc_block_render( array(), 'core/table-of-contents' );
		self::assertSame( array( $feature, 'render_toc_block' ), $args['render_callback'] );
		self::assertSame( array( 'unchanged' => true ), $feature->override_toc_block_render( array( 'unchanged' => true ), 'core/paragraph' ) );

		$excluded_html = $feature->add_toc_exclude_attribute(
			'<h2 class="wp-block-heading">Title</h2>',
			array( 'attrs' => array( 'excludeFromToc' => true ) )
		);
		self::assertStringContainsString( 'data-toc-exclude="true"', $excluded_html );
		self::assertStringNotContainsString( 'id=', $excluded_html );
		self::assertSame( 'plain text', $feature->add_toc_exclude_attribute( 'plain text', array( 'attrs' => array( 'excludeFromToc' => true ) ) ) );

		$feature->reset_heading_anchor_tracking();
		self::assertSame(
			'<h2 id="custom-anchor">Custom Title</h2>',
			$feature->add_toc_exclude_attribute( '<h2>Custom Title</h2>', array( 'attrs' => array( 'anchor' => 'custom-anchor' ) ) )
		);
		self::assertSame(
			'<h2 id="repeated-heading">Repeated Heading</h2>',
			$feature->add_toc_exclude_attribute( '<h2>Repeated Heading</h2>', array( 'attrs' => array(), 'innerHTML' => '<h2>Repeated Heading</h2>' ) )
		);
		self::assertSame(
			'<h2 id="repeated-heading-2">Repeated Heading</h2>',
			$feature->add_toc_exclude_attribute( '<h2>Repeated Heading</h2>', array( 'attrs' => array(), 'innerHTML' => '<h2>Repeated Heading</h2>' ) )
		);
		self::assertSame(
			'<h2 id="manual-anchor">Manual Heading</h2>',
			$feature->add_toc_exclude_attribute( '<h2 id="manual-anchor">Manual Heading</h2>', array( 'attrs' => array(), 'innerHTML' => '<h2 id="manual-anchor">Manual Heading</h2>' ) )
		);
	}

	public function test_toc_block_renders_nested_headings_unique_anchors_and_empty_fallbacks(): void {
		$feature = new Feature();
		add_filter( 'register_block_type_args', array( $feature, 'override_toc_block_render' ), 10, 2 );
		$registry = WP_Block_Type_Registry::get_instance();
		if ( $registry->is_registered( 'core/table-of-contents' ) ) {
			unregister_block_type( 'core/table-of-contents' );
		}

		try {
			$html = $this->render_toc_for_post(
				'<!-- wp:heading {"level":2} --><h2>Intro Heading</h2><!-- /wp:heading -->'
				. '<!-- wp:group --><div class="wp-block-group">'
				. '<!-- wp:heading {"level":3,"anchor":"child-anchor"} --><h3>Child Heading</h3><!-- /wp:heading -->'
				. '<!-- wp:heading {"level":4,"excludeFromToc":true} --><h4>Hidden Heading</h4><!-- /wp:heading -->'
				. '</div><!-- /wp:group -->',
				array( 'ordered' => true, 'maxLevel' => 3 )
			);
			self::assertStringContainsString( '<nav', $html );
			self::assertStringContainsString( '#intro-heading', $html );
			self::assertStringContainsString( '#child-anchor', $html );
			self::assertStringNotContainsString( 'Hidden Heading', $html );
			self::assertStringContainsString( '<ol>', $html );

			$repeated = $this->render_toc_for_post(
				'<!-- wp:heading {"level":2} --><h2>Repeated Heading</h2><!-- /wp:heading -->'
				. '<!-- wp:heading {"level":3} --><h3>Repeated Heading</h3><!-- /wp:heading -->'
				. '<!-- wp:heading {"level":2} --><h2>Repeated Heading</h2><!-- /wp:heading -->',
				array( 'ordered' => true, 'maxLevel' => 6 )
			);
			self::assertStringContainsString( '#repeated-heading"', $repeated );
			self::assertStringContainsString( '#repeated-heading-2"', $repeated );
			self::assertStringContainsString( '#repeated-heading-3"', $repeated );

			self::assertSame( '', $this->render_toc_for_post( '<p>No headings</p>' ) );

			unset( $GLOBALS['post'] );
			self::assertSame( '', do_blocks( '<!-- wp:table-of-contents /-->' ) );
		} finally {
			remove_filter( 'register_block_type_args', array( $feature, 'override_toc_block_render' ), 10 );
		}
	}

	public function test_editor_asset_uses_defer_and_guards_fallback_when_externally_registered(): void {
		$registry = WP_Block_Type_Registry::get_instance();
		$had_toc  = $registry->is_registered( 'core/table-of-contents' );
		if ( $had_toc ) {
			unregister_block_type( 'core/table-of-contents' );
		}
		register_block_type( 'core/table-of-contents', array( 'render_callback' => '__return_empty_string' ) );

		try {
			$feature = new Feature();
			$feature->register_admin_hooks();
			$feature->maybe_register_fallback_toc_block();
			$feature->enqueue_editor_assets();

			self::assertTrue( wp_script_is( 'pwmisc-toc-exclude-editor', 'enqueued' ) );
			self::assertSame( 1, wp_scripts()->get_data( 'pwmisc-toc-exclude-editor', 'group' ) );
			self::assertSame( 'defer', wp_scripts()->get_data( 'pwmisc-toc-exclude-editor', 'strategy' ) );

			$before = wp_scripts()->get_data( 'pwmisc-toc-exclude-editor', 'before' );
			$inline = is_array( $before ) ? implode( "\n", $before ) : (string) $before;
			self::assertStringContainsString( '"shouldRegisterFallbackToc":false', $inline );
		} finally {
			unregister_block_type( 'core/table-of-contents' );
		}
	}
}
