<?php
/**
 * Custom post type tests for the Reusable Blocks feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\ReusableBlocks;

use PressWOW\Miscellaneous\Features\ReusableBlocks\Feature;
use PressWOW\Miscellaneous\Features\ReusableBlocks\PostTypes\Reusable_Block_Post_Type;
use WP_UnitTestCase;

final class PostTypeTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		( new Reusable_Block_Post_Type() )->register();
	}

	public function test_post_type_is_registered(): void {
		self::assertTrue( post_type_exists( Feature::POST_TYPE ) );
	}

	public function test_post_type_supports_block_editor(): void {
		$object = get_post_type_object( Feature::POST_TYPE );

		self::assertNotNull( $object );
		self::assertTrue( $object->show_in_rest );
		self::assertTrue( post_type_supports( Feature::POST_TYPE, 'editor' ) );
		self::assertTrue( post_type_supports( Feature::POST_TYPE, 'title' ) );
		self::assertTrue( post_type_supports( Feature::POST_TYPE, 'multilanguage' ) );
	}

	public function test_post_type_is_not_publicly_queryable(): void {
		$object = get_post_type_object( Feature::POST_TYPE );

		self::assertNotNull( $object );
		self::assertFalse( $object->public );
		self::assertFalse( $object->publicly_queryable );
	}

	public function test_polylang_filter_registers_post_type(): void {
		$result = ( new Feature() )->register_polylang_post_type( array() );

		self::assertArrayHasKey( Feature::POST_TYPE, $result );
	}
}
