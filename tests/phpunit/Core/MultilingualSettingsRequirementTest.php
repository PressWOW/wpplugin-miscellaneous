<?php
/**
 * Provider coverage for multilingual feature-setting requirements.
 *
 * @package PressWOW\Miscellaneous\Tests\Core
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Core;

use PressWOW\Miscellaneous\Admin\Feature_Settings;
use WP_UnitTestCase;

final class MultilingualSettingsRequirementTest extends WP_UnitTestCase {
	private string $feature_dir = '';

	protected function setUp(): void {
		parent::setUp();
		delete_option( 'active_plugins' );
		delete_site_option( 'active_sitewide_plugins' );
		delete_option( 'pwmisc_feature_synthetic_multilingual_settings' );

		$this->feature_dir = sys_get_temp_dir() . '/pwmisc-multilingual-req-' . wp_generate_uuid4() . '/';
		mkdir( $this->feature_dir, 0777, true );
		file_put_contents(
			$this->feature_dir . 'settings.json',
			wp_json_encode(
				array(
					'fields' => array(
						array(
							'label'    => 'Redirect URLs',
							'name'     => 'pwmisc_test_multilingual_urls',
							'type'     => 'repeater',
							'requires' => 'multilingual',
							'fields'   => array(
								array(
									'label' => 'Language',
									'name'  => 'language',
									'type'  => 'text',
								),
								array(
									'label' => 'Redirect URL',
									'name'  => 'redirect_url',
									'type'  => 'url',
								),
							),
						),
					),
				)
			)
		);
	}

	protected function tearDown(): void {
		delete_option( 'pwmisc_feature_synthetic_multilingual_settings' );
		if ( '' !== $this->feature_dir ) {
			if ( is_file( $this->feature_dir . 'settings.json' ) ) {
				unlink( $this->feature_dir . 'settings.json' );
			}
			if ( is_dir( $this->feature_dir ) ) {
				rmdir( $this->feature_dir );
			}
		}
		parent::tearDown();
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_multilingual_settings_are_hidden_without_a_multilingual_provider(): void {
		self::assertSame( '', Feature_Settings::get_multilingual_provider() );
		self::assertStringNotContainsString( 'pwmisc_test_multilingual_urls', $this->render_multilingual_settings() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_multilingual_settings_are_visible_with_polylang_only(): void {
		update_option( 'active_plugins', array( 'polylang/polylang.php' ) );

		self::assertSame( 'polylang', Feature_Settings::get_multilingual_provider() );
		self::assertStringContainsString( 'pwmisc_test_multilingual_urls', $this->render_multilingual_settings() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_multilingual_settings_are_visible_with_presswow_multilanguage_only(): void {
		require_once dirname( __DIR__ ) . '/fixtures/pwmlang-functions.php';

		self::assertSame( 'presswow-multilanguage', Feature_Settings::get_multilingual_provider() );
		self::assertStringContainsString( 'pwmisc_test_multilingual_urls', $this->render_multilingual_settings() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_presswow_multilanguage_has_precedence_when_both_providers_are_available(): void {
		update_option( 'active_plugins', array( 'polylang/polylang.php' ) );
		require_once dirname( __DIR__ ) . '/fixtures/pwmlang-functions.php';

		self::assertTrue( Feature_Settings::is_polylang_active() );
		self::assertSame( 'presswow-multilanguage', Feature_Settings::get_multilingual_provider() );
		self::assertStringContainsString( 'pwmisc_test_multilingual_urls', $this->render_multilingual_settings() );
	}

	private function render_multilingual_settings(): string {
		$settings = new Feature_Settings();
		$feature  = array(
			'path' => $this->feature_dir,
		);

		ob_start();
		$settings->render_form( 'synthetic-multilingual', $feature, admin_url( 'tools.php?pwmisc_settings=synthetic-multilingual' ) );

		return (string) ob_get_clean();
	}
}
