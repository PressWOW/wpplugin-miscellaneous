<?php
/**
 * Popup content source and restoration regressions.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\Popup;

use PressWOW\Miscellaneous\Features\Popup\Feature;
use PressWOW\Miscellaneous\Features\Popup\PostTypes\Popup_Post_Type;
use WP_UnitTestCase;

final class PopupContentContextTest extends WP_UnitTestCase {

	private const POST_GLOBALS = array( 'post', 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages' );

	protected function setUp(): void {
		parent::setUp();
		( new Popup_Post_Type() )->register();
		( new Feature() )->register_meta();
	}

	public function test_each_popup_supplies_its_own_source_to_blocks_and_restores_the_caller(): void {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$this->go_to( get_permalink( $page_id ) );
		$caller = self::factory()->post->create_and_get();
		$GLOBALS['post'] = $caller;
		setup_postdata( $caller );
		$before = $this->post_globals();
		$seen   = array();
		register_block_type(
			'pwmisc-test/source-context',
			array(
				'uses_context'    => array( 'postId', 'postType' ),
				'render_callback' => static function ( $attributes, $content, $block ) use ( &$seen ): string {
					$seen[] = array( get_the_ID(), $GLOBALS['id'], $block->context['postId'], $block->context['postType'], get_queried_object_id() );
					return '<span>Source context</span>';
				},
			)
		);
		$ids = self::factory()->post->create_many(
			2,
			array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish', 'post_content' => '<!-- wp:pwmisc-test/source-context /-->' )
		);
		foreach ( $ids as $id ) {
			update_post_meta( $id, '_pwmisc_popup_triggers', array( 'anchor' ) );
			update_post_meta( $id, '_pwmisc_popup_anchor', 'popup-' . $id );
		}
		ob_start();
		try {
			( new Feature() )->render_popup_containers();
		} finally {
			ob_end_clean();
			unregister_block_type( 'pwmisc-test/source-context' );
		}
		self::assertSame(
			array_map( static fn( $id ) => array( $id, $id, $id, Feature::POST_TYPE, $page_id ), $ids ),
			$seen
		);
		self::assertSame( $before, $this->post_globals() );
	}

	public function test_render_restores_absent_and_null_globals_after_a_filter_throws(): void {
		self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish', 'post_content' => 'Popup' ) );
		unset( $GLOBALS['post'], $GLOBALS['pages'] );
		$GLOBALS['id'] = null;
		$before = $this->post_globals();
		$filter = static function (): void {
			throw new \RuntimeException( 'Content filter failed.' );
		};
		add_filter( 'the_content', $filter, 1 );
		try {
			( new Feature() )->render_popup_containers();
			self::fail( 'The content filter must run.' );
		} catch ( \RuntimeException $exception ) {
			self::assertSame( 'Content filter failed.', $exception->getMessage() );
		} finally {
			remove_filter( 'the_content', $filter, 1 );
		}
		self::assertSame( $before, $this->post_globals() );
	}

	public function test_only_published_passwordless_popups_opt_in_as_form_sources(): void {
		( new Feature() )->register_hooks();
		$popup = self::factory()->post->create_and_get( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		self::assertTrue( apply_filters( 'pwforms_embed_source_is_public', false, $popup ) );
		foreach ( array( 'draft', 'private', 'trash' ) as $status ) {
			$popup->post_status = $status;
			self::assertFalse( apply_filters( 'pwforms_embed_source_is_public', false, $popup ) );
		}
		$popup->post_status   = 'publish';
		$popup->post_password = 'secret';
		self::assertFalse( apply_filters( 'pwforms_embed_source_is_public', false, $popup ) );
		$other = self::factory()->post->create_and_get();
		self::assertFalse( apply_filters( 'pwforms_embed_source_is_public', false, $other ) );
		self::assertTrue( apply_filters( 'pwforms_embed_source_is_public', true, $other ) );
	}

	private function post_globals(): array {
		return array_intersect_key( $GLOBALS, array_flip( self::POST_GLOBALS ) );
	}
}
