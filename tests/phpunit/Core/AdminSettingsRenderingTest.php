<?php
/**
 * Integration coverage for native feature settings and admin list page.
 *
 * @package PressWOW\Miscellaneous\Tests\Core
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Core;

use PressWOW\Miscellaneous\Admin\Feature_List_Page;
use PressWOW\Miscellaneous\Admin\Feature_Manager;
use PressWOW\Miscellaneous\Admin\Feature_Settings;
use PressWOW\Miscellaneous\Blocks\Block_Registrar;
use PressWOW\Miscellaneous\Tests\Support\Traps_Wp_Die;
use WP_UnitTestCase;

final class AdminSettingsRenderingTest extends WP_UnitTestCase {
	use Traps_Wp_Die;

	private string $feature_dir;

	protected function setUp(): void {
		parent::setUp();
		$this->feature_dir = sys_get_temp_dir() . '/pwmisc-settings-test-' . wp_generate_uuid4() . '/';
		mkdir( $this->feature_dir, 0777, true );
		file_put_contents(
			$this->feature_dir . 'settings.json',
			wp_json_encode(
				array(
					'fields' => array(
						array( 'label' => 'General', 'type' => 'tab' ),
						array( 'label' => 'Text', 'name' => 'text_field', 'type' => 'text', 'default' => 'default' ),
						array( 'label' => 'Number', 'name' => 'number_field', 'type' => 'number' ),
						array( 'label' => 'Email', 'name' => 'email_field', 'type' => 'email' ),
						array( 'label' => 'Time', 'name' => 'time_field', 'type' => 'time' ),
						array( 'label' => 'No Name', 'type' => 'text' ),
						array( 'label' => 'Checkbox', 'name' => 'check_field', 'type' => 'checkbox', 'choices' => array( 'a' => 'A', 'b' => 'B' ) ),
						array( 'label' => 'Page', 'name' => 'page_field', 'type' => 'page_search' ),
						array( 'label' => 'Multilingual Text', 'name' => 'ml_field', 'type' => 'text', 'requires' => 'multilingual' ),
						array( 'label' => 'Unsupported Requirement', 'name' => 'unknown_req_field', 'type' => 'text', 'requires' => 'unknown_provider' ),
						array( 'label' => 'Message', 'name' => 'message_field', 'type' => 'message', 'message' => '<strong>Message</strong>' ),
					),
				)
			)
		);
	}

	protected function tearDown(): void {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		delete_option( 'pwmisc_feature_synthetic_settings' );
		if ( is_file( $this->feature_dir . 'settings.json' ) ) {
			unlink( $this->feature_dir . 'settings.json' );
		}
		if ( is_dir( $this->feature_dir ) ) {
			rmdir( $this->feature_dir );
		}
		parent::tearDown();
	}

	public function test_feature_settings_persist_sanitize_respect_requirements_and_render_natively(): void {
		$settings    = new Feature_Settings();
		$feature     = array( 'path' => $this->feature_dir );
		$option_name = $settings->get_option_name( 'synthetic' );
		$page_id     = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'private', 'post_title' => '' ) );

		update_option( $option_name, array( 'text_field' => 'initial', 'future_key' => 'keep' ), false );
		self::assertSame( 'initial', Feature_Settings::get_string( $option_name, 'text_field' ) );
		update_option( $option_name, array( 'text_field' => 'changed', 'future_key' => 'keep' ), false );
		self::assertSame( 'changed', Feature_Settings::get_string( $option_name, 'text_field' ) );

		$settings->save(
			'synthetic',
			$feature,
			array(
				'text_field'   => '<b>Clean</b>',
				'number_field' => '-7',
				'email_field'  => 'Ada <ada@example.org>',
				'time_field'   => '09:30',
				'check_field'  => array( '<a>', 'b' ),
				'page_field'   => (string) $page_id,
				'ml_field'     => 'Localized',
			)
		);

		$saved = get_option( $option_name );
		self::assertSame( 'Clean', $saved['text_field'] );
		self::assertSame( 0, $saved['number_field'] );
		self::assertSame( 'Adaada@example.org', $saved['email_field'] );
		self::assertSame( '09:30', $saved['time_field'] );
		self::assertSame( array( '', 'b' ), $saved['check_field'] );
		self::assertSame( $page_id, $saved['page_field'] );
		self::assertSame( 'Localized', $saved['ml_field'] );
		self::assertSame( 'keep', $saved['future_key'] );
		self::assertArrayNotHasKey( $option_name, wp_load_alloptions() );

		$settings->save( 'synthetic', $feature, array( 'check_field' => 'not-array' ) );
		self::assertSame( array(), get_option( $option_name )['check_field'] );

		// PressWOW Multi-Language provider satisfies requires=multilingual; unknown requirements stay hidden.
		self::assertSame( 'presswow-multilanguage', Feature_Settings::get_multilingual_provider() );

		ob_start();
		$settings->render_form( 'synthetic', $feature, admin_url( 'tools.php' ) );
		$html = (string) ob_get_clean();

		foreach ( array( 'text_field', 'number_field', 'email_field', 'time_field', 'check_field', 'page_field', 'ml_field', 'Message' ) as $needle ) {
			self::assertStringContainsString( $needle, $html );
		}
		self::assertStringNotContainsString( 'unknown_req_field', $html );

		self::assertStringContainsString( '(Private)', Feature_Settings::format_page_search_label( get_post( $page_id ) ) );
		$unknown_status_page              = get_post( $page_id );
		$unknown_status_page->post_status = 'pwmisc_unknown_status';
		self::assertSame( 'Page #' . $page_id, Feature_Settings::format_page_search_label( $unknown_status_page ) );
		self::assertSame( 'fallback', Feature_Settings::get_value( 'missing_option', 'missing_key', 'fallback' ) );
	}

	public function test_all_real_feature_settings_schemas_render_with_dynamic_choices(): void {
		global $menu;
		$original_menu = is_array( $menu ) ? $menu : array();
		$menu          = array(
			2 => array( 'Dashboard', 'read', 'index.php', '', 'menu-top', 'menu-dashboard', '' ),
			3 => array( 'Separator', 'read', 'separator1', '', 'wp-menu-separator', 'separator1', '' ),
		);

		$manager  = new Feature_Manager();
		$settings = new Feature_Settings();

		try {
			foreach ( $manager->get_all_features() as $slug => $feature ) {
				if ( ! $settings->has_settings( $feature ) ) {
					continue;
				}

				delete_option( $settings->get_option_name( $slug ) );
				$values = $settings->get_settings( $slug, $feature );
				self::assertIsArray( $values );

				ob_start();
				$settings->render_form( $slug, $feature, admin_url( 'tools.php' ) );
				$html = (string) ob_get_clean();
				self::assertStringContainsString( 'pwmisc-feature-settings-form', $html );

				if ( 'admin-overflow-menu' === $slug ) {
					self::assertStringContainsString( 'value="index.php"', $html );
					self::assertStringNotContainsString( 'separator1', $html );
				}
				if ( 'auto-updates' === $slug ) {
					self::assertStringContainsString( 'pwmisc_auto_updates_excluded_plugins', $html );
					self::assertStringContainsString( 'pwmisc_auto_updates_excluded_themes', $html );
				}

				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads plugin-owned schema fixture.
				$schema = json_decode( (string) file_get_contents( (string) $feature['path'] . 'settings.json' ), true );
				foreach ( $schema['fields'] ?? array() as $field ) {
					$type = (string) ( $field['type'] ?? '' );
					$name = (string) ( $field['name'] ?? '' );
					if ( '' === $name || in_array( $type, array( 'tab', 'message' ), true ) ) {
						continue;
					}
					self::assertArrayHasKey( $name, $values );
					self::assertStringContainsString( $name, $html );
				}
			}
		} finally {
			$menu = $original_menu;
		}
	}

	public function test_feature_settings_clamps_numbers_and_defaults_omitted_checkboxes(): void {
		$bounds_dir = sys_get_temp_dir() . '/pwmisc-bounds-test-' . wp_generate_uuid4() . '/';
		mkdir( $bounds_dir, 0777, true );
		file_put_contents(
			$bounds_dir . 'settings.json',
			wp_json_encode(
				array(
					'fields' => array(
						array( 'label' => 'Positive', 'name' => 'bounded_pos', 'type' => 'number', 'min' => 5, 'max' => 15, 'default' => 10 ),
						array( 'label' => 'Negative', 'name' => 'bounded_neg', 'type' => 'number', 'min' => -10, 'max' => 10, 'default' => 0 ),
						array( 'label' => 'Checks', 'name' => 'checks', 'type' => 'checkbox', 'default' => array( 'a' ), 'choices' => array( 'a' => 'A', 'b' => 'B' ) ),
					),
				)
			)
		);

		$settings = new Feature_Settings();
		$feature  = array( 'path' => $bounds_dir );

		try {
			$settings->save( 'synthetic-bounds', $feature, array( 'bounded_pos' => '2', 'bounded_neg' => '-5' ) );
			$saved = get_option( $settings->get_option_name( 'synthetic-bounds' ) );
			self::assertSame( 5, $saved['bounded_pos'] );
			self::assertSame( -5, $saved['bounded_neg'] );
			self::assertSame( array(), $saved['checks'] );

			$settings->save( 'synthetic-bounds', $feature, array( 'bounded_pos' => '99', 'bounded_neg' => '-25' ) );
			$saved = get_option( $settings->get_option_name( 'synthetic-bounds' ) );
			self::assertSame( 15, $saved['bounded_pos'] );
			self::assertSame( -10, $saved['bounded_neg'] );

			$settings->save( 'synthetic-bounds', $feature, array( 'bounded_pos' => 'not-a-number', 'bounded_neg' => '25' ) );
			$saved = get_option( $settings->get_option_name( 'synthetic-bounds' ) );
			self::assertSame( 10, $saved['bounded_pos'] );
			self::assertSame( 10, $saved['bounded_neg'] );
		} finally {
			delete_option( $settings->get_option_name( 'synthetic-bounds' ) );
			unlink( $bounds_dir . 'settings.json' );
			rmdir( $bounds_dir );
		}
	}

	public function test_feature_list_page_renders_rows_settings_empty_state_and_gates_assets(): void {
		update_option( 'pwmisc_active_features', array( 'tab-away-message' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$page                    = new Feature_List_Page( new Feature_Manager() );
		$_GET['pwmisc_settings'] = 'tab-away-message';

		ob_start();
		$page->render_tool_box();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'pwmisc-settings-row', $html );
		self::assertStringContainsString( 'pwmisc_tab_away_text', $html );
		self::assertStringContainsString( 'id="pwmisc-feature-tab-away-message"', $html );
		self::assertStringContainsString( 'pwmisc_action=activate', $html );
		self::assertStringContainsString( 'pwmisc-feature-hide-title-prefixes', $html );

		wp_dequeue_style( 'pwmisc-feature-list' );
		$page->enqueue_assets( 'not-our-page' );
		self::assertFalse( wp_style_is( 'pwmisc-feature-list', 'enqueued' ) );
		$page->enqueue_assets( 'tools.php' );
		self::assertTrue( wp_style_is( 'pwmisc-feature-list', 'enqueued' ) );

		$empty_manager = new class() extends Feature_Manager {
			public function __construct() {}
			public function get_all_features(): array {
				return array();
			}
		};
		ob_start();
		( new Feature_List_Page( $empty_manager ) )->render_tool_box();
		$empty_html = (string) ob_get_clean();
		self::assertStringNotContainsString( 'id="pwmisc-feature-', $empty_html );
		self::assertStringNotContainsString( '<table', $empty_html );
	}

	public function test_feature_list_page_enforces_capability_before_nonce_on_actions_and_settings(): void {
		delete_option( 'pwmisc_feature_tab_away_message_settings' );
		$manager = new Feature_Manager();
		$page    = new Feature_List_Page( $manager );

		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$admin_id      = self::factory()->user->create( array( 'role' => 'administrator' ) );

		foreach ( array( 0, $subscriber_id ) as $user_id ) {
			wp_set_current_user( $user_id );
			$_GET     = array( 'page' => 'pwmisc-features', 'pwmisc_action' => 'activate', 'pwmisc_feature' => 'tab-away-message', '_wpnonce' => 'invalid' );
			$_REQUEST = $_GET;
			$page->handle_actions();
			self::assertFalse( $manager->is_active( 'tab-away-message' ) );
		}

		wp_set_current_user( $admin_id );
		$die = $this->capture_wp_die( static fn() => $page->handle_actions() );
		self::assertNotSame( '', $die->getMessage() );

		wp_set_current_user( $subscriber_id );
		$_GET     = array( 'page' => 'pwmisc-features', 'pwmisc_action' => 'activate', 'pwmisc_feature' => 'tab-away-message', '_wpnonce' => wp_create_nonce( 'pwmisc_activate_tab-away-message' ) );
		$_REQUEST = $_GET;
		$page->handle_actions();
		self::assertFalse( $manager->is_active( 'tab-away-message' ) );

		update_option( 'pwmisc_active_features', array( 'tab-away-message' ) );
		$page     = new Feature_List_Page( new Feature_Manager() );
		$_POST    = array(
			'pwmisc_save_settings' => '1',
			'pwmisc_feature'       => 'tab-away-message',
			'_wpnonce'             => wp_create_nonce( 'pwmisc_save_settings_tab-away-message' ),
			'settings'             => array( 'pwmisc_tab_away_text' => 'denied' ),
		);
		$_REQUEST = array_merge( array( 'page' => 'pwmisc-features' ), $_POST );
		$page->handle_actions();
		self::assertFalse( get_option( 'pwmisc_feature_tab_away_message_settings' ) );
	}

	public function test_block_registrar_registers_only_active_feature_blocks(): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		foreach ( array( 'pwmisc/latest-youtube-video', 'pwmisc/reusable-block', 'core/table-of-contents' ) as $block_name ) {
			if ( $registry->is_registered( $block_name ) ) {
				unregister_block_type( $block_name );
			}
		}

		update_option( 'pwmisc_active_features', array( 'latest-youtube-video' ) );
		( new Block_Registrar( new Feature_Manager() ) )->register();
		self::assertTrue( $registry->is_registered( 'pwmisc/latest-youtube-video' ) );
		self::assertFalse( $registry->is_registered( 'pwmisc/reusable-block' ) );
		self::assertFalse( $registry->is_registered( 'core/table-of-contents' ) );

		update_option( 'pwmisc_active_features', array( 'reusable-blocks' ) );
		( new Block_Registrar( new Feature_Manager() ) )->register();
		self::assertTrue( $registry->is_registered( 'pwmisc/reusable-block' ) );
		self::assertFalse( $registry->is_registered( 'core/table-of-contents' ) );

		foreach ( array( 'pwmisc/latest-youtube-video', 'pwmisc/reusable-block' ) as $block_name ) {
			if ( $registry->is_registered( $block_name ) ) {
				unregister_block_type( $block_name );
			}
		}
	}
}
