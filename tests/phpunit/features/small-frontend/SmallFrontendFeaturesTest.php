<?php
/**
 * Integration tests for small frontend-only features.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\SmallFrontend;

use PressWOW\Miscellaneous\Features\TabAwayMessage\Feature as Tab_Away;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use WP_UnitTestCase;

final class SmallFrontendFeaturesTest extends WP_UnitTestCase {
	use Invokes_Private_Methods;

	public function test_tab_away_replaces_placeholders_and_registers_polylang_noop_safely(): void {
		update_option(
			'pwmisc_feature_tab_away_message_settings',
			array(
				'pwmisc_tab_away_text'  => 'Return to {{site_title}}',
				'pwmisc_tab_away_timer' => 3,
			)
		);

		$feature = new Tab_Away();
		$feature->register_hooks();
		$feature->register_polylang_strings();
		$feature->enqueue_scripts();

		self::assertSame( 'Return to ' . get_bloginfo( 'name' ), $this->invoke_private( $feature, 'resolve_placeholders', array( 'Return to {{site_title}}' ) ) );
		self::assertTrue( wp_script_is( 'pwmisc-tab-away', 'enqueued' ) );
	}

	public function test_tab_away_registers_its_presswow_language_aware_option_path(): void {
		update_option( 'pwmisc_active_features', array() );
		self::assertSame( array(), apply_filters( 'pwmlang_option_paths', array() ) );

		update_option( 'pwmisc_active_features', array( 'tab-away-message' ) );

		$registrations = apply_filters( 'pwmlang_option_paths', array() );

		self::assertCount( 1, $registrations );
		self::assertSame( 'pwmisc_feature_tab_away_message_settings', $registrations[0]['option'] );
		self::assertSame( 'pwmisc_tab_away_text', $registrations[0]['path'] );
		self::assertSame( 'string', $registrations[0]['type'] );
		self::assertTrue( $registrations[0]['validator']( 'Come back' ) );
		self::assertFalse( $registrations[0]['validator']( 123 ) );
	}
}
