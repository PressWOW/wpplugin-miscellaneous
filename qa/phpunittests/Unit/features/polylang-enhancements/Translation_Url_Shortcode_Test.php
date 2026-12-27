<?php
/**
 * Pure unit checks for the [translation-url] shortcode handler.
 *
 * These run without WordPress. The shortcode only emits a //translation-url-XX
 * token (the page-level output buffer resolves it later), so these cover
 * attribute extraction, language-code normalization, and the empty-input
 * guard. The token-resolution matrix is covered by the integration test.
 *
 * @package PressWOW\Miscellaneous\Tests\Unit
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit\Features\PolylangEnhancements;

use PHPUnit\Framework\TestCase;
use PressWOW\Miscellaneous\Features\PolylangEnhancements\Feature;

require_once __DIR__ . '/wp-stubs.php';

final class Translation_Url_Shortcode_Test extends TestCase {
	private Feature $feature;

	protected function setUp(): void {
		parent::setUp();

		// This suite is also collected by the WordPress integration config. The
		// no-Polylang fallback it asserts only holds without WordPress loaded;
		// the Polylang-active matrix is covered by the integration test there.
		if ( defined( 'ABSPATH' ) ) {
			self::markTestSkipped( 'Pure unit test; Polylang-active paths are covered by the integration suite.' );
		}

		$this->feature = new Feature();
	}

	public function test_empty_attribute_string_returns_empty(): void {
		self::assertSame( '', $this->feature->render_translation_url( '' ) );
	}

	public function test_missing_language_attribute_returns_empty(): void {
		self::assertSame( '', $this->feature->render_translation_url( array( 'foo' => 'bar' ) ) );
	}

	public function test_language_code_that_normalizes_to_empty_returns_empty(): void {
		self::assertSame( '', $this->feature->render_translation_url( array( 0 => '###' ) ) );
	}

	public function test_positional_attribute_emits_token(): void {
		self::assertSame( '//translation-url-de', $this->feature->render_translation_url( array( 0 => 'de' ) ) );
	}

	public function test_named_attribute_emits_token(): void {
		self::assertSame( '//translation-url-de', $this->feature->render_translation_url( array( 'lang' => 'de' ) ) );
	}

	public function test_named_attribute_takes_precedence_over_positional(): void {
		self::assertSame(
			'//translation-url-fr',
			$this->feature->render_translation_url(
				array(
					0      => 'de',
					'lang' => 'fr',
				)
			)
		);
	}

	public function test_uppercase_language_code_is_normalized(): void {
		self::assertSame( '//translation-url-de', $this->feature->render_translation_url( array( 0 => 'DE' ) ) );
	}

	public function test_surrounding_whitespace_is_stripped_from_language_code(): void {
		self::assertSame( '//translation-url-de', $this->feature->render_translation_url( array( 0 => '  de  ' ) ) );
	}
}
