<?php
/**
 * Additional branch coverage for popup targeting and data preparation.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\Popup;

use PressWOW\Miscellaneous\Features\Popup\Feature;
use PressWOW\Miscellaneous\Features\Popup\PostTypes\Popup_Post_Type;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use WP_UnitTestCase;

final class PopupBranchesTest extends WP_UnitTestCase {
	use Invokes_Private_Methods;

	protected function setUp(): void {
		parent::setUp();
		( new Popup_Post_Type() )->register();
		( new Feature() )->register_meta();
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

	public function test_targeting_private_helpers_cover_empty_and_matching_cases(): void {
		$feature = new Feature();
		$page_id = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$post_id = self::factory()->post->create( array( 'post_type' => 'post', 'post_status' => 'publish' ) );
		$popup   = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );

		update_post_meta( $popup, '_pwmisc_popup_show_on', 'specific_pages' );
		update_post_meta( $popup, '_pwmisc_popup_specific_pages', array( $page_id ) );
		$this->go_to( get_permalink( $page_id ) );
		self::assertTrue( $this->invoke_private( $feature, 'popup_matches_page', array( $popup ) ) );

		update_post_meta( $popup, '_pwmisc_popup_specific_pages', array() );
		self::assertFalse( $this->invoke_private( $feature, 'popup_matches_page', array( $popup ) ) );

		update_post_meta( $popup, '_pwmisc_popup_show_on', 'specific_post_types' );
		update_post_meta( $popup, '_pwmisc_popup_specific_post_types', array( 'post' ) );
		$this->go_to( get_permalink( $post_id ) );
		self::assertTrue( $this->invoke_private( $feature, 'popup_matches_page', array( $popup ) ) );

		update_post_meta( $popup, '_pwmisc_popup_show_on', 'url_parameter' );
		update_post_meta( $popup, '_pwmisc_popup_url_param_name', 'campaign' );
		update_post_meta( $popup, '_pwmisc_popup_url_param_value', '' );
		$_GET['campaign'] = 'anything';
		self::assertTrue( $this->invoke_private( $feature, 'popup_matches_page', array( $popup ) ) );

		unset( $_GET['campaign'] );
		self::assertFalse( $this->invoke_private( $feature, 'popup_matches_page', array( $popup ) ) );
	}

	public function test_popup_data_uses_defaults_when_meta_is_missing_or_empty(): void {
		$feature = new Feature();
		$popup   = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );

		update_post_meta( $popup, '_pwmisc_popup_triggers', array() );
		update_post_meta( $popup, '_pwmisc_popup_position_desktop', '' );
		update_post_meta( $popup, '_pwmisc_popup_position_mobile', '' );
		update_post_meta( $popup, '_pwmisc_popup_width_desktop', 0 );
		update_post_meta( $popup, '_pwmisc_popup_overlay_color', '' );
		update_post_meta( $popup, '_pwmisc_popup_time_delay', 0 );
		update_post_meta( $popup, '_pwmisc_popup_frequency', '' );
		update_post_meta( $popup, '_pwmisc_popup_show_overlay', '' );

		$data = $this->invoke_private( $feature, 'prepare_popup_data', array( array( get_post( $popup ) ) ) );

		self::assertSame( array( 'time_delay' ), $data[0]['triggers'] );
		self::assertSame( 'center', $data[0]['positionDesktop'] );
		self::assertSame( 'bottom', $data[0]['positionMobile'] );
		self::assertSame( 600, $data[0]['widthDesktop'] );
		self::assertSame( 'rgba(0,0,0,0.5)', $data[0]['overlayColor'] );
		self::assertSame( 0, $data[0]['timeDelay'] );
		self::assertSame( 'once_per_session', $data[0]['frequency'] );
		self::assertFalse( $data[0]['showOverlay'] );
		self::assertSame( '', $this->invoke_private( $feature, 'get_meta', array( '_unknown_key', $popup ) ) );
	}

	public function test_popup_data_supplies_a_plain_text_accessible_title_fallback(): void {
		$feature = new Feature();
		$popup   = self::factory()->post->create_and_get( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish', 'post_title' => '<b>Contact us</b>' ) );
		$data    = $this->invoke_private( $feature, 'prepare_popup_data', array( array( $popup ) ) );
		self::assertSame( 'Contact us', $data[0]['title'] );
		$popup->post_title = ' ';
		$data = $this->invoke_private( $feature, 'prepare_popup_data', array( array( $popup ) ) );
		self::assertSame( __( 'Popup', 'presswow-miscellaneous' ), $data[0]['title'] );
	}

	public function test_editor_and_frontend_enqueue_branches_are_deterministic(): void {
		$feature = new Feature();

		set_current_screen( 'post' );
		$GLOBALS['current_screen']->post_type = Feature::POST_TYPE;
		$feature->enqueue_editor_assets();
		self::assertTrue( wp_script_is( 'pwmisc-popup-editor', 'enqueued' ) );

		$feature->remove_custom_fields_metabox();
		self::assertSame( array( Feature::POST_TYPE => Feature::POST_TYPE ), $feature->register_polylang_post_type( array() ) );
		self::assertTrue( post_type_supports( Feature::POST_TYPE, 'multilanguage' ) );
	}

	public function test_style_overrides_are_explicit_and_sanitized(): void {
		$feature = new Feature();
		$popup   = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		update_post_meta( $popup, '_pwmisc_popup_close_button_color', '#123456' );

		$data = $this->invoke_private( $feature, 'prepare_popup_data', array( array( get_post( $popup ) ) ) );
		self::assertSame( array(), $data[0]['styleOverrides'] );
		ob_start();
		$feature->render_popup_containers();
		$html = ob_get_clean();
		self::assertStringNotContainsString( 'style="color:', $html );

		update_post_meta( $popup, '_pwmisc_popup_style_overrides', array( 'close_button_color', 'unknown', 'close_button_color' ) );
		self::assertSame( array( 'close_button_color' ), get_post_meta( $popup, '_pwmisc_popup_style_overrides', true ) );
		ob_start();
		$feature->render_popup_containers();
		$html = ob_get_clean();
		self::assertStringContainsString( 'style="color:#123456"', $html );
	}

	public function test_anchor_candidates_do_not_exclude_the_automatic_candidate(): void {
		$feature = new Feature();
		$anchor  = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		$auto    = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		$second  = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		$other   = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		$hidden  = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		foreach ( array( $anchor => 1, $auto => 2, $second => 3, $other => 4, $hidden => 5 ) as $id => $priority ) {
			update_post_meta( $id, '_pwmisc_popup_priority', $priority );
		}
		foreach ( array( $anchor, $second, $hidden ) as $id ) {
			update_post_meta( $id, '_pwmisc_popup_triggers', array( 'anchor' ) );
			update_post_meta( $id, '_pwmisc_popup_anchor', ' #contact-form ' );
		}
		update_post_meta( $hidden, '_pwmisc_popup_show_on', 'specific_pages' );
		update_post_meta( $hidden, '_pwmisc_popup_specific_pages', array() );

		$matches = $this->invoke_private( $feature, 'get_matching_popups' );
		self::assertSame( array( $anchor, $auto, $second ), wp_list_pluck( $matches, 'ID' ) );
		$data = $this->invoke_private( $feature, 'prepare_popup_data', array( $matches ) );
		self::assertSame( array( false, true, false ), array_column( $data, 'automaticEligible' ) );
		self::assertSame( 'contact-form', $data[0]['anchor'] );
	}

	public function test_mixed_triggers_and_equal_priorities_choose_one_automatic_candidate(): void {
		$feature = new Feature();
		$ids     = self::factory()->post->create_many( 3, array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		foreach ( $ids as $id ) {
			update_post_meta( $id, '_pwmisc_popup_triggers', array( 'anchor', 'time_delay' ) );
			update_post_meta( $id, '_pwmisc_popup_anchor', 'shared' );
		}
		$matches = $this->invoke_private( $feature, 'get_matching_popups' );
		self::assertSame( $ids, wp_list_pluck( $matches, 'ID' ) );
		$data = $this->invoke_private( $feature, 'prepare_popup_data', array( $matches ) );
		self::assertSame( array( true, false, false ), array_column( $data, 'automaticEligible' ) );
	}

	public function test_empty_anchor_and_invalid_overrides_remain_inactive(): void {
		$feature = new Feature();
		$popup   = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		update_post_meta( $popup, '_pwmisc_popup_triggers', array( 'anchor' ) );
		update_post_meta( $popup, '_pwmisc_popup_anchor', ' # ' );
		update_post_meta( $popup, '_pwmisc_popup_style_overrides', 'width_desktop' );
		$data = $this->invoke_private( $feature, 'prepare_popup_data', array( array( get_post( $popup ) ) ) );
		self::assertSame( '', $data[0]['anchor'] );
		self::assertSame( array(), $data[0]['styleOverrides'] );
		self::assertFalse( $data[0]['automaticEligible'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_presswow_multilanguage_filters_popup_queries_and_translates_page_targets(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/pwmlang-functions.php';

		$feature = new Feature();
		$source  = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$german  = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$french  = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$popup   = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );

		update_post_meta( $popup, '_pwmisc_popup_show_on', 'specific_pages' );
		update_post_meta( $popup, '_pwmisc_popup_specific_pages', array( $source ) );
		$GLOBALS['pwmisc_test_pwmlang_current_language']  = 'de';
		$GLOBALS['pwmisc_test_pwmlang_post_translations'] = array(
			$source => array( 'de' => $german ),
		);
		$GLOBALS['pwmisc_test_pll_current_language']      = 'fr';
		$GLOBALS['pwmisc_test_pll_post_translations']     = array(
			$source => array( 'fr' => $french ),
		);

		self::assertSame(
			array(
				'post_type'        => Feature::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => 100,
				'paged'            => 1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'lang'             => '',
				'language'         => 'de',
			),
			$this->invoke_private( $feature, 'get_popup_query_args' )
		);

		$this->go_to( get_permalink( $german ) );
		self::assertTrue( $this->invoke_private( $feature, 'matches_specific_pages', array( $popup ) ) );
	}

	public function test_get_all_published_popups_paginates_across_batches(): void {
		$feature   = new Feature();
		$popup_ids = self::factory()->post->create_many(
			5,
			array(
				'post_type'   => Feature::POST_TYPE,
				'post_status' => 'publish',
			)
		);
		sort( $popup_ids, SORT_NUMERIC );

		$popups = $this->invoke_private( $feature, 'get_all_published_popups', array( 2 ) );

		self::assertSame( $popup_ids, wp_list_pluck( $popups, 'ID' ) );
	}

	public function test_published_popup_cache_invalidates_on_mutations_and_resets_on_wp(): void {
		$feature = new Feature();
		$feature->register_hooks();

		$first_id = self::factory()->post->create(
			array(
				'post_type'   => Feature::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Cached popup',
			)
		);

		$query_count   = 0;
		$count_queries = static function ( \WP_Query $query ) use ( &$query_count ): void {
			if ( Feature::POST_TYPE === $query->get( 'post_type' ) ) {
				++$query_count;
			}
		};
		add_action( 'pre_get_posts', $count_queries );

		try {
			$first_read  = $this->invoke_private( $feature, 'get_all_published_popups' );
			$second_read = $this->invoke_private( $feature, 'get_all_published_popups' );

			self::assertSame( 1, $query_count );
			self::assertSame( array( $first_id ), wp_list_pluck( $first_read, 'ID' ) );
			self::assertSame( array( $first_id ), wp_list_pluck( $second_read, 'ID' ) );

			// Publishing a second popup invalidates the object cache.
			$second_id = self::factory()->post->create(
				array(
					'post_type'   => Feature::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => 'Second cached popup',
				)
			);
			$third_read = $this->invoke_private( $feature, 'get_all_published_popups' );

			self::assertSame( 2, $query_count );
			self::assertSame( array( $first_id, $second_id ), wp_list_pluck( $third_read, 'ID' ) );

			// Trashing invalidates cache too.
			wp_trash_post( $second_id );
			$after_trash = $this->invoke_private( $feature, 'get_all_published_popups' );
			self::assertSame( array( $first_id ), wp_list_pluck( $after_trash, 'ID' ) );

			// Hydrating stale cached IDs safely skips deleted/missing posts via instanceof WP_Post.
			$hydrated = $this->invoke_private( $feature, 'hydrate_published_popups', array( array( $first_id, 999999, 'bad' ) ) );
			self::assertSame( array( $first_id ), wp_list_pluck( $hydrated, 'ID' ) );

			// do_action( 'wp' ) resets $matching_popups on long-lived workers.
			$matching = $this->invoke_private( $feature, 'get_matching_popups' );
			self::assertNotEmpty( $matching );
			$reflection = new \ReflectionProperty( $feature, 'matching_popups' );
			self::assertNotNull( $reflection->getValue( $feature ) );
			do_action( 'wp' );
			self::assertNull( $reflection->getValue( $feature ) );
		} finally {
			remove_action( 'pre_get_posts', $count_queries );
		}
	}
}
