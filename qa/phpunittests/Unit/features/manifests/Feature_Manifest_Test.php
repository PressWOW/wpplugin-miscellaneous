<?php
/**
 * Pure unit checks for feature manifests and colocated documentation.
 *
 * @package PressWOW\Miscellaneous\Tests\Unit
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit\Features\Manifests;

use PHPUnit\Framework\TestCase;

final class Feature_Manifest_Test extends TestCase {
	private string $plugin_dir;

	protected function setUp(): void {
		$this->plugin_dir = dirname( __DIR__, 5 );
	}

	public function test_every_feature_manifest_has_required_contract_fields(): void {
		$manifest_files = glob( $this->plugin_dir . '/features/*/feature.json' );

		self::assertIsArray( $manifest_files );
		self::assertNotEmpty( $manifest_files );

		foreach ( $manifest_files as $manifest_file ) {
			$contents = file_get_contents( $manifest_file );
			self::assertIsString( $contents );

			$data = json_decode( $contents, true );

			self::assertIsArray( $data, $manifest_file );
			foreach ( array( 'name', 'slug', 'version', 'description', 'author', 'feature_class' ) as $key ) {
				self::assertArrayHasKey( $key, $data, $manifest_file );
				self::assertNotSame( '', (string) $data[ $key ], $manifest_file );
			}

			self::assertSame( basename( dirname( $manifest_file ) ), $data['slug'], $manifest_file );
			self::assertStringStartsWith( 'PressWOW\\Miscellaneous\\Features\\', $data['feature_class'], $manifest_file );
		}
	}

	public function test_feature_documentation_covers_all_manifests(): void {
		$manifest_files = glob( $this->plugin_dir . '/features/*/feature.json' );
		$architecture   = file_get_contents( $this->plugin_dir . '/docs/architecture.md' );

		self::assertIsArray( $manifest_files );
		self::assertIsString( $architecture );

		foreach ( $manifest_files as $manifest_file ) {
			$slug = basename( dirname( $manifest_file ) );

			self::assertStringContainsString( $slug, $architecture, $slug );
		}
	}
}
