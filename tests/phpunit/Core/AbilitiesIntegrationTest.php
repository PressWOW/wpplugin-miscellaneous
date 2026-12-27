<?php
/**
 * Integration tests for WordPress Abilities API registration in PressWOW Miscellaneous.
 *
 * @package PressWOW\Miscellaneous\Tests\Core
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Core;

use WP_UnitTestCase;

final class AbilitiesIntegrationTest extends WP_UnitTestCase {

	private string $previous_features = '';

	protected function setUp(): void {
		parent::setUp();
		$existing                  = get_option( 'pwmisc_active_features', array() );
		$this->previous_features   = wp_json_encode( is_array( $existing ) ? $existing : array() ) ?: '[]';
	}

	protected function tearDown(): void {
		$this->unregister_miscellaneous_abilities();
		$restored = json_decode( $this->previous_features, true );
		update_option( 'pwmisc_active_features', is_array( $restored ) ? $restored : array() );
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	public function test_category_and_abilities_are_registered_and_feature_gated(): void {
		wp_get_abilities();

		update_option( 'pwmisc_active_features', array() );
		$registrar = new \PressWOW\Miscellaneous\Abilities\Abilities_Registrar(
			new \PressWOW\Miscellaneous\Admin\Feature_Manager()
		);

		$this->unregister_miscellaneous_abilities();
		if ( ! wp_has_ability_category( 'presswow-miscellaneous' ) ) {
			$this->run_on_action( 'wp_abilities_api_categories_init', array( $registrar, 'register_category' ) );
		}
		self::assertTrue( wp_has_ability_category( 'presswow-miscellaneous' ) );

		$this->run_on_action( 'wp_abilities_api_init', array( $registrar, 'register_abilities' ) );

		self::assertTrue( wp_has_ability( 'presswow-miscellaneous/list-features' ) );
		self::assertNotNull( wp_get_ability( 'presswow-miscellaneous/list-features' ) );
		self::assertFalse( wp_has_ability( 'presswow-miscellaneous/list-reusable-blocks' ) );
		self::assertFalse( wp_has_ability( 'presswow-miscellaneous/list-email-logs' ) );

		update_option(
			'pwmisc_active_features',
			array( 'reusable-blocks', 'microsoft-exchange-smtp-relay' )
		);
		$enabled_registrar = new \PressWOW\Miscellaneous\Abilities\Abilities_Registrar(
			new \PressWOW\Miscellaneous\Admin\Feature_Manager()
		);

		$this->unregister_miscellaneous_abilities();
		$this->run_on_action( 'wp_abilities_api_init', array( $enabled_registrar, 'register_abilities' ) );

		self::assertNotNull( wp_get_ability( 'presswow-miscellaneous/list-features' ) );
		self::assertNotNull( wp_get_ability( 'presswow-miscellaneous/list-reusable-blocks' ) );
		self::assertNotNull( wp_get_ability( 'presswow-miscellaneous/list-email-logs' ) );
	}

	public function test_abilities_enforce_capabilities_and_execute_cleanly(): void {
		wp_get_abilities();

		update_option(
			'pwmisc_active_features',
			array( 'reusable-blocks', 'microsoft-exchange-smtp-relay' )
		);
		$registrar = new \PressWOW\Miscellaneous\Abilities\Abilities_Registrar(
			new \PressWOW\Miscellaneous\Admin\Feature_Manager()
		);

		$this->unregister_miscellaneous_abilities();
		if ( ! wp_has_ability_category( 'presswow-miscellaneous' ) ) {
			$this->run_on_action( 'wp_abilities_api_categories_init', array( $registrar, 'register_category' ) );
		}
		$this->run_on_action( 'wp_abilities_api_init', array( $registrar, 'register_abilities' ) );

		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$editor_id     = self::factory()->user->create( array( 'role' => 'editor' ) );
		$admin_id      = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$list_features = wp_get_ability( 'presswow-miscellaneous/list-features' );
		$list_blocks   = wp_get_ability( 'presswow-miscellaneous/list-reusable-blocks' );
		$list_logs     = wp_get_ability( 'presswow-miscellaneous/list-email-logs' );

		self::assertNotNull( $list_features );
		self::assertNotNull( $list_blocks );
		self::assertNotNull( $list_logs );

		wp_set_current_user( $subscriber_id );
		self::assertWPError( $list_features->execute( array() ) );
		self::assertWPError( $list_blocks->execute( array() ) );
		self::assertWPError( $list_logs->execute( array() ) );

		wp_set_current_user( $editor_id );
		$editor_blocks = $list_blocks->execute( array() );
		self::assertIsArray( $editor_blocks );
		self::assertArrayHasKey( 'items', $editor_blocks );
		self::assertWPError( $list_logs->execute( array() ) );

		wp_set_current_user( $admin_id );
		$features_result = $list_features->execute( array() );
		$logs_result     = $list_logs->execute( array() );

		self::assertIsArray( $features_result );
		self::assertGreaterThan( 0, $features_result['total'] );
		self::assertIsArray( $logs_result );
		self::assertArrayHasKey( 'logs', $logs_result );
		self::assertArrayHasKey( 'total', $logs_result );
	}

	public function test_list_features_reports_settings_configured_without_mutating_options(): void {
		wp_get_abilities();
		delete_option( 'pwmisc_feature_tab_away_message_settings' );

		$registrar = new \PressWOW\Miscellaneous\Abilities\Abilities_Registrar(
			new \PressWOW\Miscellaneous\Admin\Feature_Manager()
		);

		$this->unregister_miscellaneous_abilities();
		if ( ! wp_has_ability_category( 'presswow-miscellaneous' ) ) {
			$this->run_on_action( 'wp_abilities_api_categories_init', array( $registrar, 'register_category' ) );
		}
		$this->run_on_action( 'wp_abilities_api_init', array( $registrar, 'register_abilities' ) );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		$ability = wp_get_ability( 'presswow-miscellaneous/list-features' );
		self::assertNotNull( $ability );

		try {
			$before = $ability->execute( array() );
			self::assertIsArray( $before );
			$by_slug = array_column( $before['features'], null, 'slug' );
			self::assertFalse( $by_slug['tab-away-message']['settings_configured'] );
			self::assertFalse( get_option( 'pwmisc_feature_tab_away_message_settings', false ) );

			update_option( 'pwmisc_feature_tab_away_message_settings', array( 'pwmisc_tab_away_text' => 'Custom' ), false );

			$after = $ability->execute( array() );
			self::assertIsArray( $after );
			$by_slug = array_column( $after['features'], null, 'slug' );
			self::assertTrue( $by_slug['tab-away-message']['settings_configured'] );
		} finally {
			delete_option( 'pwmisc_feature_tab_away_message_settings' );
		}
	}

	private function run_on_action( string $hook, callable $callback ): void {
		global $wp_filter;
		$saved = $wp_filter[ $hook ] ?? null;
		unset( $wp_filter[ $hook ] );
		add_action( $hook, $callback );
		try {
			do_action( $hook );
		} finally {
			if ( null !== $saved ) {
				$wp_filter[ $hook ] = $saved;
			} else {
				unset( $wp_filter[ $hook ] );
			}
		}
	}

	private function unregister_miscellaneous_abilities(): void {
		foreach ( array( 'presswow-miscellaneous/list-features', 'presswow-miscellaneous/list-reusable-blocks', 'presswow-miscellaneous/list-email-logs' ) as $name ) {
			if ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) {
				wp_unregister_ability( $name );
			}
		}
	}
}
