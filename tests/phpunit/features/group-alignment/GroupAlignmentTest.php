<?php
/**
 * Tests for the Group Alignment feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\GroupAlignment;

use PressWOW\Miscellaneous\Features\GroupAlignment\Feature;
use WP_UnitTestCase;

final class GroupAlignmentTest extends WP_UnitTestCase {

	public function test_group_align_support_adds_side_alignments_without_duplicates(): void {
		$feature = new Feature();

		$settings = $feature->extend_group_alignment(
			array( 'supports' => array( 'align' => array( 'wide', 'left' ) ) ),
			array( 'name' => 'core/group' )
		);
		self::assertSame( array( 'wide', 'left', 'right' ), $settings['supports']['align'] );

		self::assertSame(
			array( 'supports' => array( 'align' => true ) ),
			$feature->extend_group_alignment( array( 'supports' => array( 'align' => true ) ), array( 'name' => 'core/group' ) )
		);
		self::assertSame(
			array( 'supports' => array( 'align' => array( 'left', 'right' ) ) ),
			$feature->extend_group_alignment( array( 'supports' => array( 'align' => 'wide' ) ), array( 'name' => 'core/group' ) )
		);
		self::assertSame(
			array( 'supports' => array( 'align' => array( 'wide' ) ) ),
			$feature->extend_group_alignment( array( 'supports' => array( 'align' => array( 'wide' ) ) ), array( 'name' => 'core/paragraph' ) )
		);
	}

	public function test_frontend_width_is_applied_and_clamped_for_side_aligned_groups(): void {
		$feature = new Feature();

		$html = $feature->apply_frontend_width(
			'<div class="wp-block-group" style="color:red;">Content</div>',
			array( 'attrs' => array( 'align' => 'left', 'sideAlignWidth' => 65 ) )
		);
		self::assertStringContainsString( 'color:red;max-width:65%;', $html );
		self::assertSame( '<div>Content</div>', $feature->apply_frontend_width( '<div>Content</div>', array( 'attrs' => array( 'align' => 'full' ) ) ) );
		self::assertSame( 'plain text', $feature->apply_frontend_width( 'plain text', array( 'attrs' => array( 'align' => 'left', 'sideAlignWidth' => 30 ) ) ) );

		self::assertStringContainsString(
			'max-width:50%;',
			$feature->apply_frontend_width( '<div>Content</div>', array( 'attrs' => array( 'align' => 'right', 'sideAlignWidth' => 99 ) ) )
		);
		self::assertStringContainsString(
			'max-width:50%',
			$feature->apply_frontend_width( '<div style="float:left">Content</div>', array( 'attrs' => array( 'align' => 'left', 'sideAlignWidth' => 10 ) ) )
		);
	}

	public function test_editor_block_css_loads_through_enqueue_block_assets_only_in_admin(): void {
		$feature = new Feature();
		wp_dequeue_style( 'pwmisc-group-alignment-editor-style' );
		wp_dequeue_script( 'pwmisc-group-alignment-editor' );

		$feature->register_admin_hooks();
		self::assertGreaterThan( 0, has_action( 'enqueue_block_assets', array( $feature, 'enqueue_editor_block_assets' ) ) );

		set_current_screen( 'front' );
		$feature->enqueue_editor_block_assets();
		self::assertFalse( wp_style_is( 'pwmisc-group-alignment-editor-style', 'enqueued' ) );

		set_current_screen( 'post' );
		$feature->enqueue_editor_assets();
		self::assertTrue( wp_script_is( 'pwmisc-group-alignment-editor', 'enqueued' ) );
		self::assertFalse( wp_style_is( 'pwmisc-group-alignment-editor-style', 'enqueued' ) );

		$feature->enqueue_editor_block_assets();
		self::assertTrue( wp_style_is( 'pwmisc-group-alignment-editor-style', 'enqueued' ) );
		set_current_screen( 'front' );
	}
}
