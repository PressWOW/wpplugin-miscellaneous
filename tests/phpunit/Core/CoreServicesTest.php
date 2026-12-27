<?php
/**
 * Integration coverage for core plugin services.
 *
 * @package PressWOW\Miscellaneous\Tests\Core
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Core;

use PressWOW\Miscellaneous\Abilities\Abilities_Registrar;
use PressWOW\Miscellaneous\Admin\Feature_List_Page;
use PressWOW\Miscellaneous\Admin\Feature_Manager;
use PressWOW\Miscellaneous\Admin\Feature_Settings;
use PressWOW\Miscellaneous\Blocks\Block_Registrar;
use PressWOW\Miscellaneous\Features\Feature_Loader;
use PressWOW\Miscellaneous\Features\LatestYoutubeVideo\Feature as Latest_Youtube_Video;
use PressWOW\Miscellaneous\Plugin;
use WP_UnitTestCase;

final class CoreServicesTest extends WP_UnitTestCase {
	private string $feature_dir = '';

	protected function setUp(): void {
		parent::setUp();
		delete_option( 'pwmisc_active_features' );
		delete_option( 'pwmisc_feature_synthetic_repeater_settings' );
		delete_option( 'active_plugins' );
		delete_site_option( 'active_sitewide_plugins' );

		$this->feature_dir = sys_get_temp_dir() . '/pwmisc-core-services-' . wp_generate_uuid4() . '/';
		mkdir( $this->feature_dir, 0777, true );
		file_put_contents(
			$this->feature_dir . 'settings.json',
			wp_json_encode(
				array(
					'fields' => array(
						array(
							'label' => 'API Key',
							'name'  => 'pwmisc_test_api_key',
							'type'  => 'text',
						),
						array(
							'label'    => 'Redirect URLs',
							'name'     => 'pwmisc_test_redirect_urls',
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
						array(
							'label'  => 'Groups',
							'name'   => 'pwmisc_test_groups',
							'type'   => 'repeater',
							'fields' => array(
								array(
									'label' => 'Name',
									'name'  => 'name',
									'type'  => 'text',
								),
								array(
									'label' => 'Group ID',
									'name'  => 'group_id',
									'type'  => 'text',
								),
							),
						),
					),
				)
			)
		);
	}

	protected function tearDown(): void {
		delete_option( 'pwmisc_feature_synthetic_repeater_settings' );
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

	public function test_feature_manager_discovers_and_persists_active_features(): void {
		$manager = new Feature_Manager();

		$features = $manager->get_all_features();

		self::assertArrayHasKey( 'hide-title-prefixes', $features );
		self::assertFalse( $manager->activate( 'missing-feature' ) );
		self::assertTrue( $manager->activate( 'hide-title-prefixes' ) );
		self::assertTrue( $manager->activate( 'hide-title-prefixes' ) );
		self::assertTrue( $manager->is_active( 'hide-title-prefixes' ) );
		self::assertSame( array( 'hide-title-prefixes' ), $manager->get_active_slugs() );
		self::assertSame( $features['hide-title-prefixes'], $manager->get_feature( 'hide-title-prefixes' ) );
		self::assertFalse( $manager->deactivate( 'missing-feature' ) );
		self::assertTrue( $manager->deactivate( 'hide-title-prefixes' ) );
		self::assertFalse( $manager->is_active( 'hide-title-prefixes' ) );
	}

	public function test_feature_manager_recovers_from_invalid_active_feature_options(): void {
		update_option( 'pwmisc_active_features', 'legacy-string-value' );

		$manager = new Feature_Manager();

		self::assertSame( array(), $manager->get_active_slugs() );
		self::assertFalse( $manager->is_active( 'mailerlite-subscribe' ) );

		update_option( 'pwmisc_active_features', array( 'hide-title-prefixes', 'mailerlite-subscribe', 123, 'missing-feature' ) );
		$manager = new Feature_Manager();

		self::assertSame( array( 'hide-title-prefixes' ), $manager->get_active_slugs() );
		self::assertTrue( $manager->is_active( 'hide-title-prefixes' ) );
		self::assertFalse( $manager->is_active( 'mailerlite-subscribe' ) );
		self::assertNull( $manager->get_feature( 'mailerlite-subscribe' ) );
		self::assertNull( $manager->get_feature( 'missing-feature' ) );
		self::assertFalse( $manager->activate( 'mailerlite-subscribe' ) );
		self::assertFalse( $manager->deactivate( 'mailerlite-subscribe' ) );
		self::assertContains( 'mailerlite-subscribe', get_option( 'pwmisc_active_features' ) );

		self::assertTrue( $manager->activate( 'clean-admin' ) );
		self::assertSame( array( 'hide-title-prefixes', 'clean-admin' ), get_option( 'pwmisc_active_features' ) );
	}

	public function test_feature_loader_registers_active_feature_hooks(): void {
		update_option( 'pwmisc_active_features', array( 'hide-title-prefixes' ) );

		$manager = new Feature_Manager();
		$loader  = new Feature_Loader( $manager );

		$loader->register_hooks();

		self::assertNotNull( $loader->get_loaded_feature( 'hide-title-prefixes' ) );
		self::assertGreaterThan( 0, has_filter( 'private_title_format' ) );
		self::assertSame( '%s', apply_filters( 'private_title_format', 'Private: %s' ) );
	}

	public function test_feature_loader_skips_missing_and_invalid_feature_classes(): void {
		$manager = new class() extends Feature_Manager {
			public function __construct() {}

			public function get_active_slugs(): array {
				return array( 'missing-class', 'invalid-class' );
			}

			public function get_feature( string $slug ): ?array {
				return match ( $slug ) {
					'missing-class' => array( 'feature_class' => 'PressWOW\\Miscellaneous\\Tests\\Missing_Feature_Class' ),
					'invalid-class' => array( 'feature_class' => \stdClass::class ),
					default         => null,
				};
			}
		};

		$loader = new Feature_Loader( $manager );
		$loader->register_hooks();

		self::assertNull( $loader->get_loaded_feature( 'missing-class' ) );
		self::assertNull( $loader->get_loaded_feature( 'invalid-class' ) );
	}

	public function test_block_registrar_skips_missing_feature_data_and_features_without_blocks(): void {
		$manager = new class() extends Feature_Manager {
			public function __construct() {}

			public function get_active_slugs(): array {
				return array( 'missing-data', 'without-blocks' );
			}

			public function get_feature( string $slug ): ?array {
				return match ( $slug ) {
					'without-blocks' => array( 'path' => sys_get_temp_dir() . '/pwmisc-no-blocks-' . wp_generate_uuid4() . '/' ),
					default          => null,
				};
			}
		};

		( new Block_Registrar( $manager ) )->register();

		self::assertTrue( true );
	}

	public function test_feature_settings_sanitizes_schema_and_renders_controls(): void {
		$settings = new Feature_Settings();
		$feature  = array(
			'path' => $this->feature_dir,
		);

		update_option( 'active_plugins', array( 'polylang/polylang.php' ) );

		$settings->save(
			'synthetic-repeater',
			$feature,
			array(
				'pwmisc_test_api_key'       => '<b>token</b>',
				'pwmisc_test_redirect_urls' => array(
					array(
						'language'     => 'de<script>',
						'redirect_url' => 'https://example.org/thanks/?x=<bad>',
					),
					array(
						'language'     => 'en',
						'redirect_url' => 'https://example.org/en/',
					),
					array( '_delete' => '1', 'language' => 'fr', 'redirect_url' => 'https://example.org/fr/' ),
				),
				'pwmisc_test_groups'        => array(
					array(
						'name'     => 'Main <Group>',
						'group_id' => ' group-1 ',
					),
					array(
						'name'     => 'Second Group',
						'group_id' => 'group-2',
					),
				),
			)
		);

		$saved = get_option( $settings->get_option_name( 'synthetic-repeater' ) );

		self::assertSame( 'token', $saved['pwmisc_test_api_key'] );
		self::assertSame(
			array(
				array( 'language' => 'de', 'redirect_url' => 'https://example.org/thanks/?x=bad' ),
				array( 'language' => 'en', 'redirect_url' => 'https://example.org/en/' ),
			),
			$saved['pwmisc_test_redirect_urls']
		);
		self::assertSame(
			array(
				array( 'name' => 'Main', 'group_id' => 'group-1' ),
				array( 'name' => 'Second Group', 'group_id' => 'group-2' ),
			),
			$saved['pwmisc_test_groups']
		);

		ob_start();
		$settings->render_form( 'synthetic-repeater', $feature, admin_url( 'tools.php?pwmisc_settings=synthetic-repeater' ) );
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'pwmisc-feature-settings-form', $html );
		self::assertStringContainsString( 'pwmisc_test_api_key', $html );
		self::assertStringContainsString( 'pwmisc_test_redirect_urls', $html );
		self::assertStringContainsString( 'data-repeater-add', $html );
		self::assertStringContainsString( 'data-repeater-remove', $html );
		self::assertStringContainsString( 'Remove', $html );
		self::assertStringNotContainsString( 'type="checkbox"', $html );
		self::assertStringContainsString( 'Add Redirect URLs row', $html );
	}

	public function test_multilingual_settings_field_requires_active_provider(): void {
		$settings = new Feature_Settings();
		$feature  = array(
			'path' => $this->feature_dir,
		);

		update_option(
			$settings->get_option_name( 'synthetic-repeater' ),
			array(
				'pwmisc_test_api_key'       => 'existing-key',
				'pwmisc_test_redirect_urls' => array(
					array( 'language' => 'Deutsch (de)', 'redirect_url' => home_url( '/danke/' ) ),
				),
				'pwmisc_test_groups'        => array(),
			)
		);

		$settings->save(
			'synthetic-repeater',
			$feature,
			array(
				'pwmisc_test_api_key' => 'new-key',
				'pwmisc_test_groups'  => array(
					array( 'name' => 'Readers', 'group_id' => 'group-1' ),
				),
			)
		);

		$saved = get_option( $settings->get_option_name( 'synthetic-repeater' ) );

		self::assertSame( 'new-key', $saved['pwmisc_test_api_key'] );
		self::assertSame(
			array(
				array( 'language' => 'Deutsch (de)', 'redirect_url' => home_url( '/danke/' ) ),
			),
			$saved['pwmisc_test_redirect_urls']
		);

		update_option( 'active_plugins', array( 'polylang/polylang.php' ) );

		ob_start();
		$settings->render_form( 'synthetic-repeater', $feature, admin_url( 'tools.php?pwmisc_settings=synthetic-repeater' ) );
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'pwmisc_test_redirect_urls', $html );
		self::assertStringContainsString( 'Add Redirect URLs row', $html );

		$settings->save(
			'synthetic-repeater',
			$feature,
			array(
				'pwmisc_test_api_key'       => 'new-key',
				'pwmisc_test_redirect_urls' => array(
					array( '_delete' => '1', 'language' => 'Deutsch (de)', 'redirect_url' => home_url( '/danke/' ) ),
					array( 'language' => 'English (en)', 'redirect_url' => home_url( '/thanks/' ) ),
				),
				'pwmisc_test_groups'        => array(),
			)
		);

		$saved = get_option( $settings->get_option_name( 'synthetic-repeater' ) );

		self::assertSame(
			array(
				array( 'language' => 'English (en)', 'redirect_url' => home_url( '/thanks/' ) ),
			),
			$saved['pwmisc_test_redirect_urls']
		);
	}

	public function test_feature_list_and_block_registrar_attach_expected_hooks(): void {
		$manager = new Feature_Manager();

		$list_page = new Feature_List_Page( $manager );
		$list_page->register_hooks();

		$registrar = new Block_Registrar( $manager );
		$registrar->register_hooks();

		self::assertGreaterThan( 0, has_action( 'tool_box', array( $list_page, 'render_tool_box' ) ) );
		self::assertGreaterThan( 0, has_action( 'wp_ajax_pwmisc_search_pages', array( $list_page, 'ajax_search_pages' ) ) );
		self::assertGreaterThan( 0, has_action( 'init', array( $registrar, 'register' ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		$list_page->render_tool_box();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'Miscellaneous Features', $html );
		self::assertStringContainsString( 'hide-title-prefixes', $html );
	}

	public function test_block_registrar_skips_blocks_already_registered_by_feature_hooks(): void {
		$block_name = 'pwmisc/latest-youtube-video';

		if ( \WP_Block_Type_Registry::get_instance()->is_registered( $block_name ) ) {
			unregister_block_type( $block_name );
		}

		( new Latest_Youtube_Video() )->register_block();
		self::assertTrue( \WP_Block_Type_Registry::get_instance()->is_registered( $block_name ) );

		update_option( 'pwmisc_active_features', array( 'latest-youtube-video' ) );

		$doing_it_wrong_calls = array();
		$recorder             = static function ( string $function ) use ( &$doing_it_wrong_calls ): void {
			$doing_it_wrong_calls[] = $function;
		};

		add_action( 'doing_it_wrong_run', $recorder );
		( new Block_Registrar( new Feature_Manager() ) )->register();
		remove_action( 'doing_it_wrong_run', $recorder );

		self::assertNotContains( 'WP_Block_Type_Registry::register', $doing_it_wrong_calls );

		unregister_block_type( $block_name );
	}

	public function test_plugin_container_initializes_core_services_once(): void {
		$instance_prop     = new \ReflectionProperty( Plugin::class, 'instance' );
		$original_instance = $instance_prop->getValue();
		$instance_prop->setValue( null, null );

		try {
			$plugin = Plugin::instance();
			$plugin->init();

			$feature_manager = $plugin->get_service( 'feature_manager' );
			$feature_loader  = $plugin->get_service( 'feature_loader' );
			$block_registrar = $plugin->get_service( 'block_registrar' );
			$abilities       = $plugin->get_service( 'abilities' );

			self::assertSame( $plugin, Plugin::instance() );
			self::assertInstanceOf( Feature_Manager::class, $feature_manager );
			self::assertInstanceOf( Feature_Loader::class, $feature_loader );
			self::assertInstanceOf( Block_Registrar::class, $block_registrar );
			self::assertInstanceOf( Abilities_Registrar::class, $abilities );
			self::assertNull( $plugin->get_service( 'missing' ) );

			// Repeated init() calls must be idempotent and keep the exact same service instances.
			$plugin->init();

			self::assertSame( $feature_manager, $plugin->get_service( 'feature_manager' ) );
			self::assertSame( $feature_loader, $plugin->get_service( 'feature_loader' ) );
			self::assertSame( $block_registrar, $plugin->get_service( 'block_registrar' ) );
			self::assertSame( $abilities, $plugin->get_service( 'abilities' ) );
		} finally {
			$instance_prop->setValue( null, $original_instance );
		}
	}

	public function test_plugin_partitions_shared_and_admin_services_by_request_audience(): void {
		$instance_prop     = new \ReflectionProperty( Plugin::class, 'instance' );
		$original_instance = $instance_prop->getValue();

		try {
			$instance_prop->setValue( null, null );
			set_current_screen( 'front' );
			$plugin = Plugin::instance();
			$plugin->init();

			self::assertInstanceOf( Feature_Manager::class, $plugin->get_service( 'feature_manager' ) );
			self::assertInstanceOf( Feature_Loader::class, $plugin->get_service( 'feature_loader' ) );
			self::assertInstanceOf( Block_Registrar::class, $plugin->get_service( 'block_registrar' ) );
			self::assertInstanceOf( Abilities_Registrar::class, $plugin->get_service( 'abilities' ) );
			self::assertNull( $plugin->get_service( 'feature_list_page' ) );

			$instance_prop->setValue( null, null );
			set_current_screen( 'tools' );
			$admin_plugin = Plugin::instance();
			$admin_plugin->init();

			$list_page = $admin_plugin->get_service( 'feature_list_page' );
			self::assertInstanceOf( Feature_List_Page::class, $list_page );
			self::assertGreaterThan( 0, has_action( 'tool_box', array( $list_page, 'render_tool_box' ) ) );
		} finally {
			set_current_screen( 'front' );
			$instance_prop->setValue( null, $original_instance );
		}
	}
}
