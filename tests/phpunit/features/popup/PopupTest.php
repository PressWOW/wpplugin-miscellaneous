<?php
/**
 * Integration tests for the Popup feature (targeting, caching, overrides, context, and multilanguage).
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\Popup;

use PressWOW\Miscellaneous\Features\Popup\Feature;
use PressWOW\Miscellaneous\Features\Popup\PostTypes\Popup_Post_Type;
use WP_UnitTestCase;

final class PopupTest extends WP_UnitTestCase {

	private const POST_GLOBALS = array( 'post', 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages' );

	protected function setUp(): void {
		parent::setUp();
		$feature = new Feature();
		$feature->register_hooks();
		( new Popup_Post_Type() )->register();
		$feature->register_meta();
		$feature->invalidate_published_popups_cache();
	}

	protected function tearDown(): void {
		unset(
			$GLOBALS['pwmisc_test_pwmlang_current_language'],
			$GLOBALS['pwmisc_test_pwmlang_post_translations']
		);
		$_GET = array();
		set_current_screen( 'front' );
		parent::tearDown();
	}

	/**
	 * Enqueue frontend assets and render popup containers, parsing inline popup JSON.
	 *
	 * @return array{html: string, popups: array<int, array<string, mixed>>}
	 */
	private function render_and_parse( Feature $feature ): array {
		wp_dequeue_script( 'pwmisc-popup' );
		wp_deregister_script( 'pwmisc-popup' );
		wp_dequeue_style( 'pwmisc-popup' );

		$feature->maybe_enqueue_frontend();

		ob_start();
		$feature->render_popup_containers();
		$html   = (string) ob_get_clean();
		$popups = array();

		$before = wp_scripts()->get_data( 'pwmisc-popup', 'before' );
		$inline = is_array( $before ) ? implode( "\n", $before ) : (string) $before;

		if ( preg_match( '/window\.pwmiscPopupData\s*=\s*(\{.*\});/s', $inline, $matches ) ) {
			$decoded = json_decode( $matches[1], true );
			if ( is_array( $decoded['popups'] ?? null ) ) {
				$popups = $decoded['popups'];
			}
		}

		return array(
			'html'   => $html,
			'popups' => $popups,
		);
	}

	private function post_globals(): array {
		return array_intersect_key( $GLOBALS, array_flip( self::POST_GLOBALS ) );
	}

	public function test_targeting_rules_cover_specific_pages_post_types_and_url_parameters(): void {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$post_id = self::factory()->post->create( array( 'post_type' => 'post', 'post_status' => 'publish' ) );
		$popup   = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Targeted' ) );

		update_post_meta( $popup, '_pwmisc_popup_show_on', 'specific_pages' );
		update_post_meta( $popup, '_pwmisc_popup_specific_pages', array( $page_id ) );
		$this->go_to( get_permalink( $page_id ) );
		self::assertSame( array( $popup ), array_column( $this->render_and_parse( new Feature() )['popups'], 'id' ) );

		update_post_meta( $popup, '_pwmisc_popup_specific_pages', array() );
		self::assertSame( array(), $this->render_and_parse( new Feature() )['popups'] );

		update_post_meta( $popup, '_pwmisc_popup_show_on', 'specific_post_types' );
		update_post_meta( $popup, '_pwmisc_popup_specific_post_types', array( 'post' ) );
		$this->go_to( get_permalink( $post_id ) );
		self::assertSame( array( $popup ), array_column( $this->render_and_parse( new Feature() )['popups'], 'id' ) );

		update_post_meta( $popup, '_pwmisc_popup_show_on', 'url_parameter' );
		update_post_meta( $popup, '_pwmisc_popup_url_param_name', 'campaign' );
		update_post_meta( $popup, '_pwmisc_popup_url_param_value', '' );
		$_GET['campaign'] = 'anything';
		self::assertSame( array( $popup ), array_column( $this->render_and_parse( new Feature() )['popups'], 'id' ) );

		unset( $_GET['campaign'] );
		self::assertSame( array(), $this->render_and_parse( new Feature() )['popups'] );
	}

	public function test_defaults_accessible_title_fallback_and_explicit_style_overrides(): void {
		$popup = self::factory()->post->create(
			array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish', 'post_title' => '<b>Contact us</b>' )
		);
		update_post_meta( $popup, '_pwmisc_popup_triggers', array() );
		update_post_meta( $popup, '_pwmisc_popup_position_desktop', '' );
		update_post_meta( $popup, '_pwmisc_popup_position_mobile', '' );
		update_post_meta( $popup, '_pwmisc_popup_width_desktop', 0 );
		update_post_meta( $popup, '_pwmisc_popup_overlay_color', '' );
		update_post_meta( $popup, '_pwmisc_popup_time_delay', 0 );
		update_post_meta( $popup, '_pwmisc_popup_frequency', '' );
		update_post_meta( $popup, '_pwmisc_popup_show_overlay', '' );
		update_post_meta( $popup, '_pwmisc_popup_close_button_color', '#123456' );

		$rendered = $this->render_and_parse( new Feature() );
		$item     = $rendered['popups'][0];

		self::assertSame( 'Contact us', $item['title'] );
		self::assertSame( array( 'time_delay' ), $item['triggers'] );
		self::assertSame( 'center', $item['positionDesktop'] );
		self::assertSame( 'bottom', $item['positionMobile'] );
		self::assertSame( 600, $item['widthDesktop'] );
		self::assertSame( 'rgba(0,0,0,0.5)', $item['overlayColor'] );
		self::assertSame( 0, $item['timeDelay'] );
		self::assertSame( 'once_per_session', $item['frequency'] );
		self::assertFalse( $item['showOverlay'] );
		self::assertSame( array(), $item['styleOverrides'] );
		self::assertStringNotContainsString( 'style="color:', $rendered['html'] );

		// Blank title falls back to translated "Popup"; explicit override activates inline close color.
		wp_update_post( array( 'ID' => $popup, 'post_title' => ' ' ) );
		update_post_meta( $popup, '_pwmisc_popup_style_overrides', array( 'close_button_color', 'unknown', 'close_button_color' ) );
		self::assertSame( array( 'close_button_color' ), get_post_meta( $popup, '_pwmisc_popup_style_overrides', true ) );

		$rendered = $this->render_and_parse( new Feature() );
		self::assertSame( __( 'Popup', 'presswow-miscellaneous' ), $rendered['popups'][0]['title'] );
		self::assertStringContainsString( 'style="color:#123456"', $rendered['html'] );
	}

	public function test_anchor_and_automatic_priority_selection_and_empty_anchor_sanitization(): void {
		$anchor = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		$auto   = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		$second = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		$other  = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		$hidden = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );

		foreach ( array( $anchor => 1, $auto => 2, $second => 3, $other => 4, $hidden => 5 ) as $id => $priority ) {
			update_post_meta( $id, '_pwmisc_popup_priority', $priority );
		}
		foreach ( array( $anchor, $second, $hidden ) as $id ) {
			update_post_meta( $id, '_pwmisc_popup_triggers', array( 'anchor' ) );
			update_post_meta( $id, '_pwmisc_popup_anchor', ' #contact-form ' );
		}
		update_post_meta( $hidden, '_pwmisc_popup_show_on', 'specific_pages' );
		update_post_meta( $hidden, '_pwmisc_popup_specific_pages', array() );

		$data = $this->render_and_parse( new Feature() )['popups'];
		self::assertSame( array( $anchor, $auto, $second ), array_column( $data, 'id' ) );
		self::assertSame( array( false, true, false ), array_column( $data, 'automaticEligible' ) );
		self::assertSame( 'contact-form', $data[0]['anchor'] );

		// Mixed triggers with equal priority pick exactly one automatic candidate (lowest post ID).
		foreach ( array( $anchor, $auto, $second, $other, $hidden ) as $id ) {
			wp_delete_post( $id, true );
		}
		$ids = self::factory()->post->create_many( 3, array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );
		foreach ( $ids as $id ) {
			update_post_meta( $id, '_pwmisc_popup_triggers', array( 'anchor', 'time_delay' ) );
			update_post_meta( $id, '_pwmisc_popup_anchor', 'shared' );
		}
		$mixed = $this->render_and_parse( new Feature() )['popups'];
		self::assertSame( $ids, array_column( $mixed, 'id' ) );
		self::assertSame( array( true, false, false ), array_column( $mixed, 'automaticEligible' ) );

		// Empty anchor '#' and non-array overrides remain inactive.
		update_post_meta( $ids[0], '_pwmisc_popup_triggers', array( 'anchor' ) );
		update_post_meta( $ids[0], '_pwmisc_popup_anchor', ' # ' );
		update_post_meta( $ids[0], '_pwmisc_popup_style_overrides', 'width_desktop' );
		$sanitized = $this->render_and_parse( new Feature() )['popups'][0];
		self::assertSame( '', $sanitized['anchor'] );
		self::assertSame( array(), $sanitized['styleOverrides'] );
		self::assertFalse( $sanitized['automaticEligible'] );
	}

	public function test_presswow_multilanguage_filters_queries_and_translates_specific_page_targets(): void {
		$source = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$german = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$popup  = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish' ) );

		update_post_meta( $popup, '_pwmisc_popup_show_on', 'specific_pages' );
		update_post_meta( $popup, '_pwmisc_popup_specific_pages', array( $source ) );
		$GLOBALS['pwmisc_test_pwmlang_current_language']  = 'de';
		$GLOBALS['pwmisc_test_pwmlang_post_translations'] = array( $source => array( 'de' => $german ) );

		$captured_lang = null;
		$capture       = static function ( \WP_Query $query ) use ( &$captured_lang ): void {
			if ( Feature::POST_TYPE === $query->get( 'post_type' ) ) {
				$captured_lang = $query->get( 'language' );
			}
		};
		add_action( 'pre_get_posts', $capture );

		try {
			$this->go_to( get_permalink( $german ) );
			$popups = $this->render_and_parse( new Feature() )['popups'];
		} finally {
			remove_action( 'pre_get_posts', $capture );
		}

		self::assertSame( 'de', $captured_lang );
		self::assertSame( array( $popup ), array_column( $popups, 'id' ) );
		self::assertTrue( post_type_supports( Feature::POST_TYPE, 'multilanguage' ) );
	}

	public function test_object_cache_invalidates_on_mutations_skips_stale_ids_and_resets_on_wp(): void {
		$feature = new Feature();
		$feature->register_hooks();

		$first_id = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Cached' ) );

		$query_count = 0;
		$counter     = static function ( \WP_Query $query ) use ( &$query_count ): void {
			if ( Feature::POST_TYPE === $query->get( 'post_type' ) ) {
				++$query_count;
			}
		};
		add_action( 'pre_get_posts', $counter );

		try {
			self::assertSame( array( $first_id ), array_column( $this->render_and_parse( $feature )['popups'], 'id' ) );
			// Fresh feature instance hits warm object cache with zero additional DB queries.
			self::assertSame( array( $first_id ), array_column( $this->render_and_parse( new Feature() )['popups'], 'id' ) );
			self::assertSame( 1, $query_count );

			// Publishing a second popup invalidates object cache; do_action( 'wp' ) clears per-request memoization.
			$second_id = self::factory()->post->create( array( 'post_type' => Feature::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Second' ) );
			update_post_meta( $second_id, '_pwmisc_popup_triggers', array( 'anchor' ) );
			update_post_meta( $second_id, '_pwmisc_popup_anchor', 'second' );

			do_action( 'wp' );
			self::assertSame( array( $first_id, $second_id ), array_column( $this->render_and_parse( $feature )['popups'], 'id' ) );
			self::assertSame( 2, $query_count );

			// Trashing invalidates cache.
			wp_trash_post( $second_id );
			do_action( 'wp' );
			self::assertSame( array( $first_id ), array_column( $this->render_and_parse( $feature )['popups'], 'id' ) );
		} finally {
			remove_action( 'pre_get_posts', $counter );
		}

		// Editor asset enqueue on popup edit screen & deferred frontend script strategy.
		self::assertSame( 'defer', wp_scripts()->get_data( 'pwmisc-popup', 'strategy' ) );
		set_current_screen( 'post' );
		$GLOBALS['current_screen']->post_type = Feature::POST_TYPE;
		$feature->enqueue_editor_assets();
		self::assertTrue( wp_script_is( 'pwmisc-popup-editor', 'enqueued' ) );
	}

	public function test_each_popup_supplies_its_own_source_context_and_restores_caller_globals_even_on_throw(): void {
		$page_id         = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$this->go_to( get_permalink( $page_id ) );
		$caller          = self::factory()->post->create_and_get();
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

		self::assertSame( array_map( static fn( $id ) => array( $id, $id, $id, Feature::POST_TYPE, $page_id ), $ids ), $seen );
		self::assertSame( $before, $this->post_globals() );

		// Restores absent and null globals when a content filter throws.
		unset( $GLOBALS['post'], $GLOBALS['pages'] );
		$GLOBALS['id'] = null;
		$before_throw  = $this->post_globals();
		$throwing      = static function (): void {
			throw new \RuntimeException( 'Content filter failed.' );
		};
		add_filter( 'the_content', $throwing, 1 );
		try {
			( new Feature() )->render_popup_containers();
			self::fail( 'The content filter must run.' );
		} catch ( \RuntimeException $exception ) {
			self::assertSame( 'Content filter failed.', $exception->getMessage() );
		} finally {
			remove_filter( 'the_content', $throwing, 1 );
		}
		self::assertSame( $before_throw, $this->post_globals() );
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
}
