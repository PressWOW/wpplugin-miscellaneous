<?php
/**
 * Render coverage for the table of contents fallback block template.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\TocExclude;

use WP_UnitTestCase;

final class TocBlockTemplateTest extends WP_UnitTestCase {
	private function set_current_block(): void {
		$reflection = new \ReflectionProperty( \WP_Block_Supports::class, 'block_to_render' );
		$reflection->setValue(
			null,
			array(
				'blockName' => 'pwmisc/table-of-contents',
				'attrs'     => array(),
			)
		);
	}

	public function test_toc_template_renders_nested_heading_tree_and_excludes_marked_headings(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_content' => '<!-- wp:heading {"level":2} --><h2>Intro Heading</h2><!-- /wp:heading -->'
					. '<!-- wp:group --><div class="wp-block-group">'
					. '<!-- wp:heading {"level":3,"anchor":"child-anchor"} --><h3>Child Heading</h3><!-- /wp:heading -->'
					. '<!-- wp:heading {"level":4,"excludeFromToc":true} --><h4>Hidden Heading</h4><!-- /wp:heading -->'
					. '</div><!-- /wp:group -->',
			)
		);
		$query   = new \WP_Query(
			array(
				'p' => $post_id,
			)
		);
		$query->the_post();

		$attributes = array(
			'ordered'  => true,
			'maxLevel' => 3,
		);
		$content    = '';
		$block      = null;
		$this->set_current_block();

		ob_start();
		require PWMISC_PATH . 'features/toc-exclude/toc-block/table-of-contents.php';
		$html = (string) ob_get_clean();

		self::assertStringContainsString( '<nav', $html );
		self::assertStringContainsString( '#intro-heading', $html );
		self::assertStringContainsString( '#child-anchor', $html );
		self::assertStringNotContainsString( 'Hidden Heading', $html );
		self::assertStringContainsString( '<ol>', $html );
	}

	public function test_toc_template_keeps_generated_anchors_unique(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_content' => '<!-- wp:heading {"level":2} --><h2>Repeated Heading</h2><!-- /wp:heading -->'
					. '<!-- wp:heading {"level":3} --><h3>Repeated Heading</h3><!-- /wp:heading -->'
					. '<!-- wp:heading {"level":2} --><h2>Repeated Heading</h2><!-- /wp:heading -->',
			)
		);
		$query   = new \WP_Query(
			array(
				'p' => $post_id,
			)
		);
		$query->the_post();

		$attributes = array(
			'ordered'  => true,
			'maxLevel' => 6,
		);
		$content    = '';
		$block      = null;
		$this->set_current_block();

		ob_start();
		require PWMISC_PATH . 'features/toc-exclude/toc-block/table-of-contents.php';
		$html = (string) ob_get_clean();

		self::assertStringContainsString( '#repeated-heading"', $html );
		self::assertStringContainsString( '#repeated-heading-2"', $html );
		self::assertStringContainsString( '#repeated-heading-3"', $html );
	}

	public function test_toc_template_returns_without_current_post_or_headings(): void {
		unset( $GLOBALS['post'] );

		$attributes = array();
		$content    = '';
		$block      = null;

		ob_start();
		require PWMISC_PATH . 'features/toc-exclude/toc-block/table-of-contents.php';
		self::assertSame( '', (string) ob_get_clean() );

		$post_id = self::factory()->post->create( array( 'post_content' => '<p>No headings</p>' ) );
		$query   = new \WP_Query(
			array(
				'p' => $post_id,
			)
		);
		$query->the_post();

		ob_start();
		require PWMISC_PATH . 'features/toc-exclude/toc-block/table-of-contents.php';
		self::assertSame( '', (string) ob_get_clean() );
	}
}
