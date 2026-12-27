<?php
/**
 * Coverage for the Polylang Enhancements translation-url helpers.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\PolylangEnhancements;

use PressWOW\Miscellaneous\Features\PolylangEnhancements\Feature;
use WP_UnitTestCase;

/**
 * Coverage for the [translation-url] shortcode and the //translation-url-XX
 * token replacement.
 *
 * Architecture under test: the shortcode only emits a //translation-url-XX
 * token; a page-level output buffer (replace_translation_url_tokens) resolves
 * every token once, against the main queried page. The bootstrap defines mock
 * pll_* helpers backed by globals, so these tests exercise the Polylang-active
 * resolution paths.
 */
final class TranslationUrlShortcodeTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();

		( new Feature() )->register_hooks();

		$GLOBALS['pwmisc_test_pll_languages'] = array( 'en', 'de', 'fr' );
		$GLOBALS['pwmisc_test_pll_home_urls'] = array(
			'en' => home_url( '/en/' ),
			'de' => home_url( '/de/' ),
			'fr' => home_url( '/fr/' ),
		);
	}

	protected function tearDown(): void {
		remove_shortcode( 'translation-url' );
		unset(
			$GLOBALS['pwmisc_test_pll_languages'],
			$GLOBALS['pwmisc_test_pll_home_urls'],
			$GLOBALS['pwmisc_test_pll_post_translations'],
			$GLOBALS['pwmisc_test_pwmlang_languages'],
			$GLOBALS['pwmisc_test_pwmlang_home_urls'],
			$GLOBALS['pwmisc_test_pwmlang_post_translations'],
			$GLOBALS['pwmisc_test_pwmlang_exact_post_urls'],
			$GLOBALS['pwmisc_test_pwmlang_post_type_modes'],
			$GLOBALS['pwmisc_test_pwmlang_with_language_calls'],
			$GLOBALS['pwmisc_test_pwmlang_context_language']
		);

		parent::tearDown();
	}

	/**
	 * Resolve tokens in a fragment the way the output buffer would, against the
	 * current main query.
	 *
	 * @param string $html Fragment containing token(s).
	 * @return string Resolved fragment.
	 */
	private function resolve( string $html ): string {
		return ( new Feature() )->replace_translation_url_tokens( $html );
	}

	// --- The shortcode emits a token (it no longer resolves a URL) ---------

	public function test_shortcode_is_registered(): void {
		self::assertTrue( shortcode_exists( 'translation-url' ) );
	}

	public function test_shortcode_emits_token_for_positional_attribute(): void {
		self::assertSame( '//translation-url-de', do_shortcode( '[translation-url de]' ) );
	}

	public function test_shortcode_emits_token_for_named_attribute(): void {
		self::assertSame( '//translation-url-de', do_shortcode( '[translation-url lang="de"]' ) );
	}

	public function test_named_and_positional_attributes_are_equivalent(): void {
		self::assertSame(
			do_shortcode( '[translation-url de]' ),
			do_shortcode( '[translation-url lang="de"]' )
		);
	}

	public function test_language_code_is_case_insensitive(): void {
		self::assertSame( '//translation-url-de', do_shortcode( '[translation-url DE]' ) );
	}

	public function test_whitespace_in_named_attribute_is_normalized(): void {
		self::assertSame( '//translation-url-de', do_shortcode( '[translation-url lang=" de "]' ) );
	}

	public function test_missing_language_attribute_outputs_empty_string(): void {
		self::assertSame( '', do_shortcode( '[translation-url]' ) );
	}

	public function test_unknown_language_code_still_emits_token(): void {
		// The shortcode does not validate the language; the page-level resolver
		// rejects unknown languages by leaving the token untouched.
		self::assertSame( '//translation-url-xx', do_shortcode( '[translation-url xx]' ) );
	}

	// --- Token resolution against the main queried page --------------------

	public function test_token_resolves_to_translation_permalink(): void {
		$source = self::factory()->post->create();
		$target = self::factory()->post->create();

		$GLOBALS['pwmisc_test_pll_post_translations'] = array(
			$source => array( 'de' => $target ),
		);

		$this->go_to( (string) get_permalink( $source ) );

		self::assertSame(
			'<a href="' . esc_url( get_permalink( $target ) ) . '">DE</a>',
			$this->resolve( '<a href="//translation-url-de">DE</a>' )
		);
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_presswow_multilanguage_wins_and_returns_the_exact_translation_url(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/pwmlang-functions.php';

		$source          = self::factory()->post->create();
		$presswow_target = self::factory()->post->create();
		$polylang_target = self::factory()->post->create();
		$exact_url       = home_url( '/de/exact-translation/' );

		$GLOBALS['pwmisc_test_pwmlang_languages'] = array(
			'de' => array( 'code' => 'de', 'active' => true ),
		);
		$GLOBALS['pwmisc_test_pwmlang_home_urls'] = array( 'de' => home_url( '/de/' ) );
		$GLOBALS['pwmisc_test_pwmlang_post_translations'] = array(
			$source => array( 'de' => $presswow_target ),
		);
		$GLOBALS['pwmisc_test_pwmlang_exact_post_urls'] = array( $presswow_target => $exact_url );
		$GLOBALS['pwmisc_test_pll_post_translations']  = array(
			$source => array( 'de' => $polylang_target ),
		);

		$this->go_to( (string) get_permalink( $source ) );

		self::assertSame(
			'<a href="' . esc_url( $exact_url ) . '">DE</a>',
			$this->resolve( '<a href="//translation-url-de">DE</a>' )
		);
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_presswow_multilanguage_resolves_an_integrated_post_in_the_target_language(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/pwmlang-functions.php';

		$source    = self::factory()->post->create();
		$exact_url = home_url( '/de/integrated-page/' );

		$GLOBALS['pwmisc_test_pwmlang_languages'] = array(
			'de' => array( 'code' => 'de', 'active' => true ),
		);
		$GLOBALS['pwmisc_test_pwmlang_home_urls']       = array( 'de' => home_url( '/de/' ) );
		$GLOBALS['pwmisc_test_pwmlang_post_type_modes'] = array( 'post' => 'integrated' );
		$GLOBALS['pwmisc_test_pwmlang_exact_post_urls'] = array(
			$source => array( 'de' => $exact_url ),
		);

		$this->go_to( (string) get_permalink( $source ) );

		self::assertSame(
			'<a href="' . esc_url( $exact_url ) . '">DE</a>',
			$this->resolve( '<a href="//translation-url-de">DE</a>' )
		);
		self::assertSame( array( 'de' ), $GLOBALS['pwmisc_test_pwmlang_with_language_calls'] ?? array() );
	}

	public function test_token_with_optional_http_scheme_is_replaced(): void {
		// The editor may prepend a scheme; "http://translation-url-de" must
		// resolve identically to the protocol-relative form.
		$source = self::factory()->post->create();
		$target = self::factory()->post->create();

		$GLOBALS['pwmisc_test_pll_post_translations'] = array(
			$source => array( 'de' => $target ),
		);

		$this->go_to( (string) get_permalink( $source ) );

		self::assertSame(
			'<a href="' . esc_url( get_permalink( $target ) ) . '">DE</a>',
			$this->resolve( '<a href="http://translation-url-de">DE</a>' )
		);
	}

	public function test_token_resolves_the_current_languages_own_post(): void {
		$source = self::factory()->post->create();

		$GLOBALS['pwmisc_test_pll_post_translations'] = array(
			$source => array( 'en' => $source ),
		);

		$this->go_to( (string) get_permalink( $source ) );

		self::assertSame(
			'<a href="' . esc_url( get_permalink( $source ) ) . '">EN</a>',
			$this->resolve( '<a href="//translation-url-en">EN</a>' )
		);
	}

	public function test_token_falls_back_to_language_home_when_no_translation(): void {
		$source = self::factory()->post->create();

		$GLOBALS['pwmisc_test_pll_post_translations'] = array(
			$source => array(),
		);

		$this->go_to( (string) get_permalink( $source ) );

		self::assertSame(
			'<a href="' . esc_url( home_url( '/fr/' ) ) . '">FR</a>',
			$this->resolve( '<a href="//translation-url-fr">FR</a>' )
		);
	}

	public function test_token_for_unpublished_translation_falls_back_to_language_home(): void {
		// The production failure mode: an unpublished page translation must not
		// leak its plain "?page_id=N" permalink (which Polylang would render in
		// the current language). It falls back to the German language home.
		$source = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$target = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);

		$GLOBALS['pwmisc_test_pll_post_translations'] = array(
			$source => array( 'de' => $target ),
		);

		$this->go_to( (string) get_permalink( $source ) );

		$rendered = $this->resolve( '<a href="//translation-url-de">DE</a>' );

		self::assertSame(
			'<a href="' . esc_url( home_url( '/de/' ) ) . '">DE</a>',
			$rendered
		);
		self::assertStringNotContainsString( '?page_id=', $rendered );
	}

	public function test_unknown_language_token_is_left_untouched(): void {
		$source = self::factory()->post->create();

		$this->go_to( (string) get_permalink( $source ) );

		// "xx" is not a configured language, so the token stays literal rather
		// than collapsing to an empty href.
		$content = '<a href="//translation-url-xx">XX</a>';

		self::assertSame( $content, $this->resolve( $content ) );
	}

	public function test_html_without_token_is_returned_unchanged(): void {
		$html = '<p>No tokens here, just <a href="/de/">a link</a>.</p>';

		self::assertSame( $html, $this->resolve( $html ) );
	}

	public function test_token_on_non_singular_home_falls_back_to_language_home(): void {
		// No singular post in context, so no per-post translation can resolve.
		$this->go_to( home_url( '/' ) );

		self::assertFalse( is_singular() );
		self::assertSame(
			'<a href="' . esc_url( home_url( '/de/' ) ) . '">DE</a>',
			$this->resolve( '<a href="//translation-url-de">DE</a>' )
		);
	}

	public function test_token_on_term_archive_does_not_resolve_term_id_as_a_post(): void {
		// On a category archive the queried object is a term. Its ID must never
		// be passed to pll_get_post(); the token falls back to the language home
		// instead of resolving an unrelated post that shares the term ID.
		$category = self::factory()->category->create();
		$post     = self::factory()->post->create();
		wp_set_post_categories( $post, array( $category ) );

		// A translation keyed by the term ID would be a bug if it were used.
		$GLOBALS['pwmisc_test_pll_post_translations'] = array(
			$category => array( 'de' => $post ),
		);

		$this->go_to( (string) get_term_link( $category, 'category' ) );

		self::assertTrue( is_category() );
		self::assertSame(
			'<a href="' . esc_url( home_url( '/de/' ) ) . '">DE</a>',
			$this->resolve( '<a href="//translation-url-de">DE</a>' )
		);
	}

	public function test_token_anchors_to_the_main_query_not_a_secondary_loop_post(): void {
		// The page being viewed, and its German translation.
		$page    = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$page_de = self::factory()->post->create( array( 'post_type' => 'page' ) );

		// An unrelated post (with its own German translation) that an
		// auto-loaded block leaves in the global $post without resetting.
		$other    = self::factory()->post->create();
		$other_de = self::factory()->post->create();

		$GLOBALS['pwmisc_test_pll_post_translations'] = array(
			$page  => array( 'de' => $page_de ),
			$other => array( 'de' => $other_de ),
		);

		$this->go_to( (string) get_permalink( $page ) );

		// Simulate the hazard: an auto-loaded block runs a secondary loop over
		// $other and does not reset it, leaving $other as the global post.
		$secondary = new \WP_Query( array( 'p' => $other ) );
		$secondary->the_post();
		self::assertSame( $other, get_the_ID(), 'pre-condition: the global loop post is the secondary post' );

		$rendered = $this->resolve( '<a href="//translation-url-de">DE</a>' );
		wp_reset_postdata();

		// The token resolves to the *page's* translation, never the secondary
		// post's — this is the whole point of resolving at page level.
		self::assertSame(
			'<a href="' . esc_url( get_permalink( $page_de ) ) . '">DE</a>',
			$rendered
		);
	}

	// --- The page buffer is wired on the front end only --------------------

	public function test_token_buffer_is_started_on_front_end_but_not_in_admin(): void {
		// Front-end context: the page buffer is wired.
		set_current_screen( 'front' );
		$front = new Feature();
		$front->register_hooks();
		self::assertNotFalse(
			has_action( 'template_redirect', array( $front, 'start_token_buffer' ) )
		);
		remove_action( 'template_redirect', array( $front, 'start_token_buffer' ) );

		// Admin context: no buffer, so the literal token stays editable.
		set_current_screen( 'edit-post' );
		$admin = new Feature();
		$admin->register_hooks();
		self::assertFalse(
			has_action( 'template_redirect', array( $admin, 'start_token_buffer' ) )
		);

		set_current_screen( 'front' );
	}
}
