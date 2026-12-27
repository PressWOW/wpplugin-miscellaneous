<?php
/**
 * Broader rendering coverage for native feature settings and admin list page.
 *
 * @package PressWOW\Miscellaneous\Tests\Core
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Core;

use PressWOW\Miscellaneous\Admin\Feature_List_Page;
use PressWOW\Miscellaneous\Admin\Feature_Manager;
use PressWOW\Miscellaneous\Admin\Feature_Settings;
use PressWOW\Miscellaneous\Blocks\Block_Registrar;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use PressWOW\Miscellaneous\Tests\Support\Traps_Wp_Die;
use WP_UnitTestCase;

final class AdminSettingsRenderingTest extends WP_UnitTestCase {
	use Invokes_Private_Methods;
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
						array( 'label' => 'Tab', 'type' => 'tab' ),
						array( 'label' => 'Boolean', 'name' => 'bool_field', 'type' => 'boolean', 'default' => true, 'description' => 'Toggle it.' ),
						array( 'label' => 'Text', 'name' => 'text_field', 'type' => 'text', 'default' => 'default' ),
						array( 'label' => 'Textarea', 'name' => 'textarea_field', 'type' => 'textarea' ),
						array( 'label' => 'Number', 'name' => 'number_field', 'type' => 'number' ),
						array( 'label' => 'Email', 'name' => 'email_field', 'type' => 'email' ),
						array( 'label' => 'URL', 'name' => 'url_field', 'type' => 'url' ),
						array( 'label' => 'Time', 'name' => 'time_field', 'type' => 'time' ),
						array( 'label' => 'No Name', 'type' => 'text' ),
						array( 'label' => 'Checkbox', 'name' => 'check_field', 'type' => 'checkbox', 'choices' => array( 'a' => 'A', 'b' => 'B' ) ),
						array( 'label' => 'Select', 'name' => 'select_field', 'type' => 'select', 'choices' => array( 'one' => 'One' ) ),
						array( 'label' => 'Taxonomy', 'name' => 'tax_field', 'type' => 'taxonomy', 'taxonomy' => 'category' ),
						array( 'label' => 'Page', 'name' => 'page_field', 'type' => 'page_search' ),
						array(
							'label'  => 'Rows',
							'name'   => 'rows_field',
							'type'   => 'repeater',
							'fields' => array(
								array( 'label' => 'Name', 'name' => 'name', 'type' => 'text' ),
								array( 'label' => 'Link', 'name' => 'link', 'type' => 'url' ),
							),
						),
						array( 'label' => 'Message', 'name' => 'message_field', 'type' => 'message', 'message' => '<strong>Message</strong>' ),
					),
				)
			)
		);
	}

	protected function tearDown(): void {
		delete_option( 'pwmisc_active_features_autoload_version' );
		delete_option( 'pwmisc_feature_settings_migrated_version' );
		@unlink( $this->feature_dir . 'settings.json' );
		@rmdir( $this->feature_dir );
		parent::tearDown();
	}

	public function test_active_feature_autoload_migration_preserves_values(): void {
		global $wpdb;
		delete_option( 'pwmisc_active_features' );
		update_option( 'pwmisc_active_features', array( 'clone-post' ), false );
		wp_set_option_autoload( 'pwmisc_active_features', false );
		$manager = new Feature_Manager();
		$manager->migrate_autoload_policy();

		self::assertSame( array( 'clone-post' ), get_option( 'pwmisc_active_features' ) );
		self::assertSame( 'on', $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'pwmisc_active_features' ) ) );
		delete_option( 'pwmisc_active_features' );
	}

	public function test_feature_settings_render_and_sanitize_all_native_field_types(): void {
		$settings = new Feature_Settings();
		$feature  = array( 'path' => $this->feature_dir );
		$page_id  = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'private', 'post_title' => '' ) );
		global $menu;
		$original_menu = is_array( $menu ) ? $menu : array();
		$menu          = array(
			2 => array( 'Dashboard', 'read', 'index.php', '', 'menu-top', 'menu-dashboard', '' ),
			3 => array( 'Separator', 'read', 'separator1', '', 'wp-menu-separator', 'separator1', '' ),
		);

		update_option( 'options_text_field', 'legacy text' );
		update_option( 'options_rows_field', 1 );
		update_option( 'options_rows_field_0_name', 'Legacy' );
		update_option( 'options_rows_field_0_link', 'https://example.org/legacy/' );

		$migrated = $settings->get_settings( 'synthetic', $feature );
		self::assertSame( 'legacy text', $migrated['text_field'] );
		self::assertSame( array( array( 'name' => 'Legacy', 'link' => 'https://example.org/legacy/' ) ), $migrated['rows_field'] );
		$option_name = $settings->get_option_name( 'synthetic' );
		update_option(
			$option_name,
			array_merge(
				$migrated,
				array( 'future_key' => 'keep' )
			),
			true
		);
		self::assertSame( 'legacy text', Feature_Settings::get_string( $option_name, 'text_field' ) );
		update_option(
			$option_name,
			array_merge(
				$migrated,
				array(
					'text_field' => 'changed',
					'future_key' => 'keep',
				)
			),
			false
		);
		self::assertSame( 'changed', Feature_Settings::get_string( $option_name, 'text_field' ) );

		$settings->save(
			'synthetic',
			$feature,
			array(
				'bool_field'     => '1',
				'textarea_field' => "Line\n<script>",
				'number_field'   => '-7',
				'email_field'    => 'Ada <ada@example.org>',
				'url_field'      => 'https://example.org/?x=<tag>',
				'time_field'     => '09:30',
				'check_field'    => array( '<a>', 'b' ),
				'select_field'   => 'one',
				'tax_field'      => '3',
				'page_field'     => (string) $page_id,
				'rows_field'     => array(
					array( 'name' => 'Row <One>', 'link' => 'https://example.org/one/' ),
					array( '_delete' => '1', 'name' => 'Deleted', 'link' => 'https://example.org/deleted/' ),
				),
			)
		);

		$saved = get_option( $settings->get_option_name( 'synthetic' ) );

		self::assertTrue( $saved['bool_field'] );
		self::assertSame( 'Line', $saved['textarea_field'] );
		self::assertSame( 0, $saved['number_field'] );
		self::assertSame( 'Adaada@example.org', $saved['email_field'] );
		self::assertSame( 'https://example.org/?x=tag', $saved['url_field'] );
		self::assertSame( array( '', 'b' ), $saved['check_field'] );
		self::assertSame( 'keep', $saved['future_key'] );
		self::assertArrayNotHasKey( $option_name, wp_load_alloptions() );

		$settings->save(
			'synthetic',
			$feature,
			array(
				'bool_field'  => array( 'unexpected' ),
				'check_field' => 'not-array',
				'rows_field'  => 'not-array',
			)
		);

		$saved = get_option( $settings->get_option_name( 'synthetic' ) );
		self::assertFalse( $saved['bool_field'] );
		self::assertSame( array(), $saved['check_field'] );
		self::assertSame( array(), $saved['rows_field'] );

		ob_start();
		$settings->render_form( 'synthetic', $feature, admin_url( 'tools.php' ) );
		$html = (string) ob_get_clean();

		foreach ( array( 'textarea_field', 'number_field', 'email_field', 'url_field', 'time_field', 'check_field', 'select_field', 'tax_field', 'page_field', 'rows_field', 'Message' ) as $needle ) {
			self::assertStringContainsString( $needle, $html );
		}

		self::assertStringContainsString( 'data-repeater-template', $html );
		self::assertStringContainsString( 'data-repeater-add', $html );
		self::assertStringContainsString( 'settings[rows_field][__index__][name]', $html );
		self::assertStringContainsString( '(Private)', Feature_Settings::format_page_search_label( get_post( $page_id ) ) );
		$unknown_status_page              = get_post( $page_id );
		$unknown_status_page->post_status = 'pwmisc_unknown_status';
		self::assertSame( 'Page #' . $page_id, Feature_Settings::format_page_search_label( $unknown_status_page ) );
		self::assertSame( 'fallback', Feature_Settings::get_value( 'missing_option', 'missing_key', 'fallback' ) );

		self::assertSame(
			array( 'index.php' => 'Dashboard' ),
			$this->invoke_private(
				$settings,
				'get_choices',
				array( array( 'name' => 'pwmisc_admin_overflow_menu_items' ) )
			)
		);
		self::assertNotEmpty(
			$this->invoke_private(
				$settings,
				'get_choices',
				array( array( 'name' => 'pwmisc_auto_updates_excluded_plugins' ) )
			)
		);
		self::assertNotEmpty(
			$this->invoke_private(
				$settings,
				'get_choices',
				array( array( 'name' => 'pwmisc_auto_updates_excluded_themes' ) )
			)
		);
		$menu = $original_menu;
	}

	public function test_all_real_feature_settings_schemas_migrate_and_render(): void {
		$manager  = new Feature_Manager();
		$settings = new Feature_Settings();

		foreach ( $manager->get_all_features() as $slug => $feature ) {
			if ( ! $settings->has_settings( $feature ) ) {
				continue;
			}

			delete_option( $settings->get_option_name( $slug ) );

			$values = $settings->get_settings( $slug, $feature );
			self::assertIsArray( $values, $slug . ' settings should migrate to a native option array.' );

			ob_start();
			$settings->render_form( $slug, $feature, admin_url( 'tools.php' ) );
			$html = (string) ob_get_clean();

			self::assertStringContainsString( 'pwmisc-feature-settings-form', $html, $slug . ' settings form should render.' );

			$settings_file = (string) $feature['path'] . 'settings.json';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test reads plugin-owned schema fixtures.
			$schema = json_decode( (string) file_get_contents( $settings_file ), true );
			foreach ( $schema['fields'] ?? array() as $field ) {
				$type = (string) ( $field['type'] ?? '' );
				$name = (string) ( $field['name'] ?? '' );
				if ( '' === $name || in_array( $type, array( 'tab', 'message' ), true ) ) {
					continue;
				}

				self::assertArrayHasKey( $name, $values, $slug . ' should persist ' . $name . '.' );

				if ( $this->schema_field_requirement_is_met( $field ) ) {
					self::assertStringContainsString( $name, $html, $slug . ' should render ' . $name . '.' );
				} else {
					self::assertStringNotContainsString( $name, $html, $slug . ' should hide unavailable ' . $name . '.' );
				}
			}
		}
	}

	/**
	 * Check whether a schema field requirement is available in the test runtime.
	 *
	 * @param array<string, mixed> $field Schema field.
	 * @return bool
	 */
	private function schema_field_requirement_is_met( array $field ): bool {
		return match ( (string) ( $field['requires'] ?? '' ) ) {
			'multilingual' => '' !== Feature_Settings::get_multilingual_provider(),
			'polylang'     => Feature_Settings::is_polylang_active(),
			default        => true,
		};
	}

	public function test_feature_list_page_renders_open_settings_row_and_assets(): void {
		update_option( 'pwmisc_active_features', array( 'tab-away-message' ) );

		$manager = new Feature_Manager();
		$page    = new Feature_List_Page( $manager );

		$_GET['pwmisc_settings'] = 'tab-away-message';

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		$page->render_tool_box();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'pwmisc-settings-row', $html );
		self::assertStringContainsString( 'pwmisc_tab_away_text', $html );

		$page->enqueue_assets( 'not-our-page' );
		self::assertFalse( wp_style_is( 'pwmisc-feature-list', 'enqueued' ) );

		$page->enqueue_assets( 'tools.php' );
		self::assertTrue( wp_style_is( 'pwmisc-feature-list', 'enqueued' ) );
	}

	public function test_feature_list_page_action_and_settings_guard_branches(): void {
		delete_option( 'pwmisc_feature_tab_away_message_settings' );

		$manager = new Feature_Manager();
		$page    = new Feature_List_Page( $manager );

		$_REQUEST = array( 'page' => 'other-page' );
		$page->handle_actions();

		$_REQUEST = array( 'page' => 'pwmisc-features' );
		$_GET     = array( 'page' => 'pwmisc-features' );
		$page->handle_actions();

		// Logged-out users and subscribers with an invalid nonce must return cleanly without wp_die or mutating state.
		wp_set_current_user( 0 );
		$_REQUEST = array( 'page' => 'pwmisc-features' );
		$_GET     = array(
			'page'           => 'pwmisc-features',
			'pwmisc_action'  => 'activate',
			'pwmisc_feature' => 'tab-away-message',
			'_wpnonce'       => 'invalid',
		);
		$page->handle_actions();
		self::assertFalse( $manager->is_active( 'tab-away-message' ) );

		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber_id );
		$page->handle_actions();
		self::assertFalse( $manager->is_active( 'tab-away-message' ) );

		// Only administrators reach nonce verification and wp_nonce_ays() on invalid nonces.
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
		$die = $this->capture_wp_die(
			static function () use ( $page ): void {
				$page->handle_actions();
			}
		);
		self::assertStringContainsString( 'The link you followed has expired.', $die->getMessage() );

		wp_set_current_user( $subscriber_id );
		$_GET     = array(
			'page'           => 'pwmisc-features',
			'pwmisc_action'  => 'activate',
			'pwmisc_feature' => 'tab-away-message',
			'_wpnonce'       => wp_create_nonce( 'pwmisc_activate_tab-away-message' ),
		);
		$_REQUEST = $_GET;
		$page->handle_actions();
		self::assertFalse( $manager->is_active( 'tab-away-message' ) );

		$_POST    = array(
			'pwmisc_save_settings' => '1',
			'pwmisc_feature'       => 'tab-away-message',
		);
		$_REQUEST = array_merge( array( 'page' => 'pwmisc-features' ), $_POST );
		$page->handle_actions();
		self::assertFalse( get_option( 'pwmisc_feature_tab_away_message_settings' ) );

		update_option( 'pwmisc_active_features', array( 'tab-away-message' ) );
		$manager = new Feature_Manager();
		$page    = new Feature_List_Page( $manager );
		$_POST   = array(
			'pwmisc_save_settings' => '1',
			'pwmisc_feature'       => 'tab-away-message',
			'_wpnonce'             => wp_create_nonce( 'pwmisc_save_settings_tab-away-message' ),
			'settings'             => array( 'pwmisc_tab_away_text' => 'denied' ),
		);
		$_REQUEST = array_merge( array( 'page' => 'pwmisc-features' ), $_POST );
		$page->handle_actions();
		self::assertFalse( get_option( 'pwmisc_feature_tab_away_message_settings' ) );

		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
	}

	public function test_feature_settings_clamps_numbers_and_defaults_omitted_booleans_and_checkboxes(): void {
		$bounds_dir = sys_get_temp_dir() . '/pwmisc-bounds-test-' . wp_generate_uuid4() . '/';
		mkdir( $bounds_dir, 0777, true );
		file_put_contents(
			$bounds_dir . 'settings.json',
			wp_json_encode(
				array(
					'fields' => array(
						array(
							'label'   => 'Positive Bounded',
							'name'    => 'bounded_pos',
							'type'    => 'number',
							'min'     => 5,
							'max'     => 15,
							'default' => 10,
						),
						array(
							'label'   => 'Negative Min Bounded',
							'name'    => 'bounded_neg',
							'type'    => 'number',
							'min'     => -10,
							'max'     => 10,
							'default' => 0,
						),
						array(
							'label'   => 'Boolean With True Default',
							'name'    => 'bool_on',
							'type'    => 'boolean',
							'default' => true,
						),
						array(
							'label'   => 'Checkbox With Default',
							'name'    => 'checks',
							'type'    => 'checkbox',
							'default' => array( 'a' ),
							'choices' => array(
								'a' => 'A',
								'b' => 'B',
							),
						),
					),
				)
			)
		);

		$settings = new Feature_Settings();
		$feature  = array( 'path' => $bounds_dir );

		try {
			$settings->save(
				'synthetic-bounds',
				$feature,
				array(
					'bounded_pos' => '2',
					'bounded_neg' => '-5',
				)
			);
			$saved = get_option( $settings->get_option_name( 'synthetic-bounds' ) );
			self::assertSame( 5, $saved['bounded_pos'] );
			self::assertSame( -5, $saved['bounded_neg'] );
			self::assertFalse( $saved['bool_on'] );
			self::assertSame( array(), $saved['checks'] );

			$settings->save(
				'synthetic-bounds',
				$feature,
				array(
					'bounded_pos' => '99',
					'bounded_neg' => '-25',
				)
			);
			$saved = get_option( $settings->get_option_name( 'synthetic-bounds' ) );
			self::assertSame( 15, $saved['bounded_pos'] );
			self::assertSame( -10, $saved['bounded_neg'] );

			$settings->save(
				'synthetic-bounds',
				$feature,
				array(
					'bounded_pos' => 'not-a-number',
					'bounded_neg' => '25',
				)
			);
			$saved = get_option( $settings->get_option_name( 'synthetic-bounds' ) );
			self::assertSame( 10, $saved['bounded_pos'] );
			self::assertSame( 10, $saved['bounded_neg'] );
		} finally {
			delete_option( $settings->get_option_name( 'synthetic-bounds' ) );
			@unlink( $bounds_dir . 'settings.json' );
			@rmdir( $bounds_dir );
		}
	}

	public function test_feature_list_page_private_urls_and_empty_state_render(): void {
		$manager = new Feature_Manager();
		$page    = new Feature_List_Page( $manager );

		self::assertStringContainsString( 'pwmisc_action=activate', $this->invoke_private( $page, 'get_action_url', array( 'activate', 'tab-away-message' ) ) );
		self::assertStringContainsString( 'pwmisc_settings=tab-away-message', $this->invoke_private( $page, 'get_settings_url', array( 'tab-away-message', true ) ) );
		self::assertStringNotContainsString( 'pwmisc_settings', $this->invoke_private( $page, 'get_settings_url', array( 'tab-away-message', false ) ) );
		self::assertSame( 'pwmisc-feature-tabawaymessage', $this->invoke_private( $page, 'get_feature_anchor', array( 'Tab Away Message!' ) ) );

		$features = new \ReflectionProperty( $manager, 'features' );
		$features->setValue( $manager, array() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		$page->render_tool_box();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'No features found.', $html );
	}

	public function test_feature_list_page_migrates_settings_once_and_skips_settingsless_features(): void {
		update_option( 'pwmisc_active_features', array() );
		delete_option( 'pwmisc_feature_settings_migrated_version' );
		delete_option( 'pwmisc_feature_hide_title_prefixes_settings' );
		delete_option( 'pwmisc_feature_tab_away_message_settings' );

		$manager = new Feature_Manager();
		$page    = new Feature_List_Page( $manager );

		try {
			$page->maybe_migrate_settings();

			self::assertSame( 1, (int) get_option( 'pwmisc_feature_settings_migrated_version', 0 ) );
			self::assertFalse( get_option( 'pwmisc_feature_hide_title_prefixes_settings', false ) );
			self::assertIsArray( get_option( 'pwmisc_feature_tab_away_message_settings', false ) );

			delete_option( 'pwmisc_feature_tab_away_message_settings' );
			$page->maybe_migrate_settings();

			self::assertFalse( get_option( 'pwmisc_feature_tab_away_message_settings', false ) );
		} finally {
			delete_option( 'pwmisc_feature_tab_away_message_settings' );
			delete_option( 'pwmisc_feature_settings_migrated_version' );
		}
	}

	public function test_feature_list_page_migrates_settings_and_renders_inactive_row(): void {
		update_option( 'pwmisc_active_features', array() );

		$manager = new Feature_Manager();
		$page    = new Feature_List_Page( $manager );

		$page->maybe_migrate_settings();

		ob_start();
		$this->invoke_private(
			$page,
			'render_feature_row',
			array(
				'hide-title-prefixes',
				array(
					'name'        => 'Hide Title Prefixes',
					'version'     => '1.0.0',
					'description' => 'Removes private and protected prefixes.',
					'path'        => PWMISC_PATH . 'features/hide-title-prefixes/',
				),
				'',
			)
		);
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'inactive', $html );
		self::assertStringContainsString( 'Activate', $html );
		self::assertStringContainsString( 'Version 1.0.0', $html );
	}

	public function test_block_registrar_registers_active_feature_blocks(): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		foreach ( array( 'pwmisc/latest-youtube-video', 'pwmisc/reusable-block', 'core/table-of-contents' ) as $block_name ) {
			if ( $registry->is_registered( $block_name ) ) {
				unregister_block_type( $block_name );
			}
		}

		update_option( 'pwmisc_active_features', array( 'latest-youtube-video' ) );

		$registrar = new Block_Registrar( new Feature_Manager() );
		$registrar->register();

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
