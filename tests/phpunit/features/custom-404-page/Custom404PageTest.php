<?php
/**
 * Tests for the Custom 404 Page feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\Custom404Page;

use PressWOW\Miscellaneous\Features\Custom404Page\Feature;
use WP_Query;
use WP_UnitTestCase;

final class Custom404PageTest extends WP_UnitTestCase {

	protected function tearDown(): void {
		unset(
			$GLOBALS['pwmisc_test_pwmlang_current_language'],
			$GLOBALS['pwmisc_test_pwmlang_post_languages'],
			$GLOBALS['pwmisc_test_pwmlang_post_translations'],
			$GLOBALS['pwmisc_test_pwmlang_with_language_calls']
		);
		delete_option( 'pwmisc_feature_custom_404_page_settings' );
		parent::tearDown();
	}

	public function test_serves_published_or_private_page_and_suppresses_canonical_redirect(): void {
		global $wp_query, $wp_the_query, $post;

		foreach ( array( 'publish', 'private' ) as $status ) {
			$page_id = self::factory()->post->create(
				array(
					'post_type'    => 'page',
					'post_status'  => $status,
					'post_title'   => 'Missing Page ' . $status,
					'post_content' => 'Custom missing content',
				)
			);
			update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => $page_id ) );

			$feature = new Feature();
			self::assertTrue( $feature->maybe_serve_custom_404( false, new WP_Query() ) );
			self::assertSame( $page_id, $wp_query->post->ID );
			self::assertSame( $page_id, $wp_the_query->post->ID );
			self::assertSame( $page_id, $post->ID );
			self::assertFalse( $feature->prevent_custom_404_canonical_redirect( 'https://example.org/canonical', 'https://example.org/missing' ) );
		}
	}

	public function test_returns_false_for_missing_wrong_type_or_draft_selected_pages(): void {
		$feature = new Feature();

		self::assertFalse( $feature->maybe_serve_custom_404( false, new WP_Query() ) );
		self::assertSame( 'https://example.org/canonical', $feature->prevent_custom_404_canonical_redirect( 'https://example.org/canonical', 'https://example.org/missing' ) );

		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => $post_id ) );
		self::assertFalse( $feature->maybe_serve_custom_404( false, new WP_Query() ) );

		$draft_page_id = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'draft' ) );
		update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => $draft_page_id ) );
		self::assertFalse( $feature->maybe_serve_custom_404( false, new WP_Query() ) );

		update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => 999999 ) );
		self::assertFalse( $feature->maybe_serve_custom_404( false, new WP_Query() ) );
	}

	public function test_resolves_presswow_multilanguage_translation_and_falls_back_to_source(): void {
		global $wp_query;

		$source_id = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Source 404' ) );
		$german_id = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'private', 'post_title' => 'German 404' ) );
		$draft_id  = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Draft 404' ) );

		update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => $source_id ) );
		$GLOBALS['pwmisc_test_pwmlang_current_language']  = 'de';
		$GLOBALS['pwmisc_test_pwmlang_post_languages']    = array( $german_id => 'de' );
		$GLOBALS['pwmisc_test_pwmlang_post_translations'] = array( $source_id => array( 'de' => $german_id ) );

		$captured_language = null;
		$capture_language  = static function ( WP_Query $query ) use ( &$captured_language, $german_id ): void {
			if ( $german_id === (int) $query->get( 'page_id' ) ) {
				$captured_language = $query->get( 'language' );
			}
		};
		add_action( 'pre_get_posts', $capture_language );

		try {
			$feature = new Feature();
			self::assertTrue( $feature->maybe_serve_custom_404( false, new WP_Query() ) );
			self::assertSame( $german_id, $wp_query->post->ID );
			self::assertSame( 'de', $captured_language );
			self::assertSame( array( 'de' ), $GLOBALS['pwmisc_test_pwmlang_with_language_calls'] ?? array() );
		} finally {
			remove_action( 'pre_get_posts', $capture_language );
		}

		// Draft translation falls back to the valid source page.
		$GLOBALS['pwmisc_test_pwmlang_post_translations'] = array( $source_id => array( 'de' => $draft_id ) );
		self::assertTrue( ( new Feature() )->maybe_serve_custom_404( false, new WP_Query() ) );
		self::assertSame( $source_id, $wp_query->post->ID );
	}

	/**
	 * @dataProvider provide_query_404_eligibility_cases
	 */
	public function test_query_404_eligibility_matches_core_semantics( string $scenario, bool $expected_404 ): void {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => $page_id ) );

		$query = new WP_Query();
		switch ( $scenario ) {
			case 'empty_paged':
				$query->is_paged = true;
				break;
			case 'home':
				$query->is_home = true;
				break;
			case 'nextpage_out_of_bounds':
			case 'nextpage_in_bounds':
				$post               = get_post( self::factory()->post->create( array( 'post_content' => 'Page 1<!--nextpage-->Page 2' ) ) );
				$query->posts       = array( $post );
				$query->post        = $post;
				$query->is_single   = true;
				$query->is_singular = true;
				$query->set( 'page', 'nextpage_out_of_bounds' === $scenario ? 3 : 2 );
				break;
			case 'single_without_nextpage_paged':
				$post               = get_post( self::factory()->post->create( array( 'post_content' => 'Single page' ) ) );
				$query->posts       = array( $post );
				$query->post        = $post;
				$query->is_single   = true;
				$query->is_singular = true;
				$query->set( 'page', 2 );
				break;
			case 'posts_page_paged':
				$post                 = get_post( self::factory()->post->create() );
				$query->posts         = array( $post );
				$query->is_posts_page = true;
				$query->set( 'page', 2 );
				break;
			case 'valid_author':
				$query->is_author = true;
				$query->set( 'author', self::factory()->user->create() );
				break;
			case 'valid_category':
				$query->is_category    = true;
				$query->queried_object = get_category( self::factory()->category->create() );
				break;
			case 'sitemap':
				$query->set( 'sitemap', 'index' );
				break;
		}

		self::assertSame( $expected_404, ( new Feature() )->maybe_serve_custom_404( false, $query ) );
	}

	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function provide_query_404_eligibility_cases(): array {
		return array(
			'empty paged query triggers 404'            => array( 'empty_paged', true ),
			'empty home does not trigger 404'           => array( 'home', false ),
			'nextpage past last page triggers 404'      => array( 'nextpage_out_of_bounds', true ),
			'nextpage within bounds does not trigger'   => array( 'nextpage_in_bounds', false ),
			'paged single without nextpage triggers'    => array( 'single_without_nextpage_paged', true ),
			'paged posts_page triggers 404'             => array( 'posts_page_paged', true ),
			'existing empty author archive skips 404'   => array( 'valid_author', false ),
			'existing empty category archive skips 404' => array( 'valid_category', false ),
			'sitemap query skips 404'                   => array( 'sitemap', false ),
		);
	}

	public function test_widened_hook_callbacks_ignore_preempted_and_non_standard_inputs(): void {
		$feature = new Feature();

		self::assertTrue( $feature->maybe_serve_custom_404( true, new WP_Query() ) );
		self::assertFalse( $feature->maybe_serve_custom_404( false, 'not-a-query' ) );
		self::assertNull( $feature->prevent_custom_404_canonical_redirect( null, null ) );
	}
}
