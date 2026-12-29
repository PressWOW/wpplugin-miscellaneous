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
use PressWOW\Miscellaneous\Blocks\Block_Registrar;
use PressWOW\Miscellaneous\Features\Feature_Loader;
use PressWOW\Miscellaneous\Plugin;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

final class CoreServicesTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		delete_option( 'pwmisc_active_features' );
	}

	public function test_feature_manager_discovers_persists_and_recovers_from_invalid_options(): void {
		$manager  = new Feature_Manager();
		$features = $manager->get_all_features();

		self::assertArrayHasKey( 'hide-title-prefixes', $features );
		self::assertFalse( $manager->activate( 'missing-feature' ) );
		self::assertTrue( $manager->activate( 'hide-title-prefixes' ) );
		self::assertTrue( $manager->activate( 'hide-title-prefixes' ) );
		self::assertTrue( $manager->is_active( 'hide-title-prefixes' ) );
		self::assertSame( array( 'hide-title-prefixes' ), $manager->get_active_slugs() );
		self::assertSame( $features['hide-title-prefixes'], $manager->get_feature_metadata( 'hide-title-prefixes' ) );
		self::assertFalse( $manager->deactivate( 'missing-feature' ) );
		self::assertTrue( $manager->deactivate( 'hide-title-prefixes' ) );
		self::assertFalse( $manager->is_active( 'hide-title-prefixes' ) );

		update_option( 'pwmisc_active_features', 'legacy-string-value' );
		self::assertSame( array(), ( new Feature_Manager() )->get_active_slugs() );

		update_option( 'pwmisc_active_features', array( 'hide-title-prefixes', 'retired-slug', 123, 'missing-feature' ) );
		$manager = new Feature_Manager();
		self::assertSame( array( 'hide-title-prefixes' ), $manager->get_active_slugs() );
		self::assertFalse( $manager->is_active( 'retired-slug' ) );
		self::assertNull( $manager->get_feature_metadata( 'retired-slug' ) );
		self::assertFalse( $manager->activate( 'retired-slug' ) );
		self::assertFalse( $manager->deactivate( 'retired-slug' ) );

		self::assertTrue( $manager->activate( 'clean-admin' ) );
		self::assertSame( array( 'hide-title-prefixes', 'clean-admin' ), get_option( 'pwmisc_active_features' ) );
	}

	public function test_feature_loader_loads_active_features_and_skips_invalid_classes(): void {
		update_option( 'pwmisc_active_features', array( 'hide-title-prefixes' ) );

		$loader = new Feature_Loader( new Feature_Manager() );
		$loader->register_hooks();

		self::assertNotNull( $loader->get_loaded_feature( 'hide-title-prefixes' ) );
		self::assertSame( '%s', apply_filters( 'private_title_format', 'Private: %s' ) );

		$broken_manager = new class() extends Feature_Manager {
			public function __construct() {}
			public function get_active_slugs(): array {
				return array( 'missing-class', 'invalid-class' );
			}
			public function get_feature_metadata( string $slug ): ?array {
				return match ( $slug ) {
					'missing-class' => array( 'feature_class' => 'PressWOW\\Miscellaneous\\Tests\\Missing_Feature_Class' ),
					'invalid-class' => array( 'feature_class' => \stdClass::class ),
					default         => null,
				};
			}
		};

		$broken_loader = new Feature_Loader( $broken_manager );
		$broken_loader->register_hooks();
		self::assertNull( $broken_loader->get_loaded_feature( 'missing-class' ) );
		self::assertNull( $broken_loader->get_loaded_feature( 'invalid-class' ) );
	}

	public function test_block_registrar_skips_already_registered_blocks_without_doing_it_wrong(): void {
		$block_name = 'pwmisc/latest-youtube-video';
		$registry   = WP_Block_Type_Registry::get_instance();
		if ( $registry->is_registered( $block_name ) ) {
			unregister_block_type( $block_name );
		}

		register_block_type( $block_name, array( 'render_callback' => '__return_empty_string' ) );
		update_option( 'pwmisc_active_features', array( 'latest-youtube-video' ) );

		$doing_it_wrong_calls = array();
		$recorder             = static function ( string $function ) use ( &$doing_it_wrong_calls ): void {
			$doing_it_wrong_calls[] = $function;
		};

		add_action( 'doing_it_wrong_run', $recorder );
		try {
			( new Block_Registrar( new Feature_Manager() ) )->register();
		} finally {
			remove_action( 'doing_it_wrong_run', $recorder );
			unregister_block_type( $block_name );
		}

		self::assertNotContains( 'WP_Block_Type_Registry::register', $doing_it_wrong_calls );
	}

	public function test_plugin_initializes_once_and_partitions_admin_services_by_request_audience(): void {
		$instance_prop     = new \ReflectionProperty( Plugin::class, 'instance' );
		$original_instance = $instance_prop->getValue();

		try {
			$instance_prop->setValue( null, null );
			set_current_screen( 'front' );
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
			self::assertNull( $plugin->get_service( 'feature_list_page' ) );
			self::assertNull( $plugin->get_service( 'missing' ) );

			// Repeated init() must be idempotent and retain identical service instances.
			$plugin->init();
			self::assertSame( $feature_manager, $plugin->get_service( 'feature_manager' ) );
			self::assertSame( $feature_loader, $plugin->get_service( 'feature_loader' ) );
			self::assertSame( $block_registrar, $plugin->get_service( 'block_registrar' ) );
			self::assertSame( $abilities, $plugin->get_service( 'abilities' ) );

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
