<?php
/**
 * Tests for the Custom 404 Page feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\Custom404Page;

use PressWOW\Miscellaneous\Features\Custom404Page\Feature;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use WP_Query;
use WP_UnitTestCase;

final class Custom404PageTest extends WP_UnitTestCase {
	use Invokes_Private_Methods;

	protected function tearDown(): void {
		unset(
			$GLOBALS['pwmisc_test_pll_current_language'],
			$GLOBALS['pwmisc_test_pll_post_translations'],
			$GLOBALS['pwmisc_test_pwmlang_current_language'],
			$GLOBALS['pwmisc_test_pwmlang_post_languages'],
			$GLOBALS['pwmisc_test_pwmlang_post_translations'],
			$GLOBALS['pwmisc_test_pwmlang_with_language_calls']
		);
		parent::tearDown();
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_presswow_multilanguage_wins_and_queries_the_resolved_language(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/pwmlang-functions.php';

		global $wp_query;

		$source_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Source 404',
			)
		);
		$presswow_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'PressWOW 404',
			)
		);
		$polylang_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Polylang 404',
			)
		);

		update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => $source_id ) );
		$GLOBALS['pwmisc_test_pwmlang_current_language']  = 'de';
		$GLOBALS['pwmisc_test_pwmlang_post_languages']    = array( $presswow_id => 'de' );
		$GLOBALS['pwmisc_test_pwmlang_post_translations'] = array(
			$source_id => array( 'de' => $presswow_id ),
		);
		$GLOBALS['pwmisc_test_pll_current_language']      = 'fr';
		$GLOBALS['pwmisc_test_pll_post_translations']     = array(
			$source_id => array( 'fr' => $polylang_id ),
		);

		$captured_language = null;
		$capture_language  = static function ( WP_Query $query ) use ( &$captured_language, $presswow_id ): void {
			if ( $presswow_id === (int) $query->get( 'page_id' ) ) {
				$captured_language = $query->get( 'language' );
			}
		};
		add_action( 'pre_get_posts', $capture_language );

		try {
			$feature = new Feature();
			self::assertTrue( $feature->maybe_serve_custom_404( false, new WP_Query() ) );
			self::assertSame( $presswow_id, $wp_query->post->ID );
			self::assertSame( 'de', $captured_language );
			self::assertSame( array( 'de' ), $GLOBALS['pwmisc_test_pwmlang_with_language_calls'] ?? array() );
		} finally {
			remove_action( 'pre_get_posts', $capture_language );
		}
	}

	public function test_private_query_checks_match_core_404_cases(): void {
		$feature = new Feature();

		$empty_query = new WP_Query();
		$empty_query->is_paged = true;

		self::assertTrue( $this->invoke_private( $feature, 'would_core_set_404', array( $empty_query ) ) );

		$home_query = new WP_Query();
		$home_query->is_home = true;

		self::assertFalse( $this->invoke_private( $feature, 'would_core_set_404', array( $home_query ) ) );
	}

	public function test_valid_404_page_requires_page_status_and_selected_option(): void {
		$feature = new Feature();
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'private',
			)
		);

		update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => $page_id ) );

		$page = $this->invoke_private( $feature, 'get_valid_404_page', array( $page_id ) );

		self::assertSame( $page_id, $page->ID );
		self::assertSame( $page_id, $this->invoke_private( $feature, 'get_selected_page_id' ) );
		self::assertNull( $this->invoke_private( $feature, 'get_valid_404_page', array( 999999 ) ) );
	}

	public function test_serving_custom_404_disables_canonical_redirects(): void {
		$feature    = new Feature();
		$reflection = new \ReflectionProperty( $feature, 'serving_custom_404' );
		$reflection->setValue( $feature, true );

		self::assertFalse( $feature->prevent_custom_404_canonical_redirect( 'https://example.org/canonical', 'https://example.org/missing' ) );
	}

	public function test_maybe_serve_custom_404_replaces_main_query_for_missing_request(): void {
		global $wp_query, $wp_the_query, $post;

		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Missing Page',
				'post_content' => 'Custom missing content',
			)
		);
		update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => $page_id ) );

		$feature = new Feature();
		$query   = new WP_Query();

		self::assertTrue( $feature->maybe_serve_custom_404( false, $query ) );
		self::assertSame( $page_id, $wp_query->post->ID );
		self::assertSame( $page_id, $wp_the_query->post->ID );
		self::assertSame( $page_id, $post->ID );
		self::assertFalse( $feature->prevent_custom_404_canonical_redirect( 'https://example.org/canonical', 'https://example.org/missing' ) );
	}

	public function test_maybe_serve_custom_404_returns_false_for_missing_or_invalid_selected_pages(): void {
		$feature = new Feature();
		$query   = new WP_Query();

		delete_option( 'pwmisc_feature_custom_404_page_settings' );
		self::assertFalse( $feature->maybe_serve_custom_404( false, $query ) );

		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => $post_id ) );
		self::assertFalse( $feature->maybe_serve_custom_404( false, new WP_Query() ) );

		$draft_page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => $draft_page_id ) );
		self::assertFalse( $feature->maybe_serve_custom_404( false, new WP_Query() ) );

		self::assertSame( 'https://example.org/canonical', $feature->prevent_custom_404_canonical_redirect( 'https://example.org/canonical', 'https://example.org/missing' ) );
	}

	public function test_maybe_serve_custom_404_uses_valid_current_language_page_and_falls_back_to_source(): void {
		global $wp_query;

		$source_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Source 404',
			)
		);
		$translated_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'private',
				'post_title'  => 'Translated 404',
			)
		);
		$draft_translation_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
				'post_title'  => 'Draft 404',
			)
		);

		update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => $source_id ) );
		$GLOBALS['pwmisc_test_pll_current_language']  = 'fr';
		$GLOBALS['pwmisc_test_pll_post_translations'] = array(
			$source_id => array( 'fr' => $translated_id ),
		);

		$feature = new Feature();
		self::assertSame( $translated_id, $this->invoke_private( $feature, 'get_current_language_page_id', array( $source_id ) ) );
		self::assertTrue( $feature->maybe_serve_custom_404( false, new WP_Query() ) );
		self::assertSame( $translated_id, $wp_query->post->ID );

		$GLOBALS['pwmisc_test_pll_post_translations'] = array(
			$source_id => array( 'fr' => $draft_translation_id ),
		);

		$feature = new Feature();
		self::assertSame( $draft_translation_id, $this->invoke_private( $feature, 'get_current_language_page_id', array( $source_id ) ) );
		self::assertTrue( $feature->maybe_serve_custom_404( false, new WP_Query() ) );
		self::assertSame( $source_id, $wp_query->post->ID );

		$GLOBALS['pwmisc_test_pll_current_language'] = 123;
		$feature = new Feature();
		self::assertSame( $source_id, $this->invoke_private( $feature, 'get_current_language_page_id', array( $source_id ) ) );
	}

	public function test_query_content_checks_handle_paged_singular_and_archive_exceptions(): void {
		$feature = new Feature();

		$post = get_post(
			self::factory()->post->create(
				array(
					'post_content' => 'Page 1<!--nextpage-->Page 2',
				)
			)
		);

		$query              = new WP_Query();
		$query->posts       = array( $post );
		$query->post        = $post;
		$query->is_single   = true;
		$query->is_singular = true;
		$query->set( 'page', 3 );

		self::assertFalse( $this->invoke_private( $feature, 'query_has_found_content', array( $query ) ) );
		self::assertTrue( $this->invoke_private( $feature, 'would_core_set_404', array( $query ) ) );

		$query->set( 'page', 2 );
		self::assertTrue( $this->invoke_private( $feature, 'query_has_found_content', array( $query ) ) );

		$post_without_nextpage = get_post(
			self::factory()->post->create(
				array(
					'post_content' => 'Single page content',
				)
			)
		);
		$query              = new WP_Query();
		$query->posts       = array( $post_without_nextpage );
		$query->post        = $post_without_nextpage;
		$query->is_single   = true;
		$query->is_singular = true;
		$query->set( 'page', 2 );
		self::assertFalse( $this->invoke_private( $feature, 'query_has_found_content', array( $query ) ) );

		$posts_page                = new WP_Query();
		$posts_page->posts         = array( $post );
		$posts_page->is_posts_page = true;
		$posts_page->set( 'page', 2 );
		self::assertTrue( $this->invoke_private( $feature, 'would_core_set_404', array( $posts_page ) ) );

		$author_id = self::factory()->user->create();
		$author    = new WP_Query();
		$author->is_author = true;
		$author->set( 'author', $author_id );
		self::assertFalse( $this->invoke_private( $feature, 'would_core_set_404', array( $author ) ) );

		$category             = get_category( self::factory()->category->create() );
		$taxonomy             = new WP_Query();
		$taxonomy->is_category = true;
		$taxonomy->queried_object = $category;
		self::assertFalse( $this->invoke_private( $feature, 'would_core_set_404', array( $taxonomy ) ) );

		$sitemap_query = new WP_Query();
		$sitemap_query->set( 'sitemap', 'index' );
		self::assertFalse( $this->invoke_private( $feature, 'would_core_set_404', array( $sitemap_query ) ) );

		self::assertSame( $post->ID, $this->invoke_private( $feature, 'get_current_language_page_id', array( $post->ID ) ) );
	}

	public function test_widened_hook_callbacks_ignore_non_standard_inputs(): void {
		$feature = new Feature();

		self::assertFalse( $feature->maybe_serve_custom_404( false, 'not-a-query' ) );
		self::assertNull( $feature->prevent_custom_404_canonical_redirect( null, null ) );
	}
}
