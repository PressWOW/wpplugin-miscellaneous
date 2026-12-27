<?php
/**
 * Generated metadata registry tests.
 *
 * @package PressWOW\Miscellaneous\Tests
 */

declare( strict_types=1 );

// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads canonical plugin-local metadata fixtures.

use PHPUnit\Framework\TestCase;

final class Generated_Registry_Test extends TestCase {

	public function test_feature_registry_matches_all_canonical_manifests(): void {
		$root     = dirname( __DIR__, 3 );
		$registry = require $root . '/generated/feature-registry.php';
		$sources  = glob( $root . '/features/*/feature.json' );
		$sources  = false === $sources ? array() : $sources;
		sort( $sources, SORT_STRING );
		$expected = array();

		foreach ( $sources as $source ) {
			$feature                      = json_decode( (string) file_get_contents( $source ), true, 512, JSON_THROW_ON_ERROR );
			$feature['path']              = 'features/' . basename( dirname( $source ) ) . '/';
			$expected[ $feature['slug'] ] = $feature;
		}

		self::assertCount( 17, $registry );
		self::assertSame( $expected, $registry );
	}

	public function test_block_registry_matches_feature_owned_manifests_and_registration_owners(): void {
		$root           = dirname( __DIR__, 3 );
		$registry       = require $root . '/generated/block-registry.php';
		$described      = array();
		$owner_map      = array();
		$nested_sources = glob( $root . '/features/*/blocks/*/block.json' );
		$direct_sources = glob( $root . '/features/*/*/block.json' );
		$shared_sources = glob( $root . '/src/Blocks/*/block.json' );
		$sources        = array_merge(
			false === $nested_sources ? array() : $nested_sources,
			false === $direct_sources ? array() : $direct_sources,
			false === $shared_sources ? array() : $shared_sources
		);
		sort( $sources, SORT_STRING );
		$canonical_sources = array_map(
			static fn( string $source ): string => substr( $source, strlen( $root ) + 1 ),
			$sources
		);

		foreach ( $registry['collections'] ?? array() as $collection ) {
			$metadata = require $root . '/' . $collection['manifest'];
			foreach ( $collection['blocks'] as $block ) {
				$source                      = $root . '/' . $block['source'];
				$canonical                   = json_decode( (string) file_get_contents( $source ), true, 512, JSON_THROW_ON_ERROR );
				$described[]                 = $block['source'];
				$owner_map[ $block['name'] ] = $block['owners'];

				self::assertSame( $canonical, $metadata[ $block['directory'] ] ?? null );
				self::assertSame( $canonical['name'], $block['name'] );
			}
		}

		sort( $described, SORT_STRING );
		self::assertSame( $canonical_sources, $described );
		self::assertSame( array( 'feature', 'shared' ), $owner_map['pwmisc/latest-youtube-video'] ?? null );
		self::assertSame( array( 'feature' ), $owner_map['core/table-of-contents'] ?? null );
		self::assertSame( array( 'shared' ), $owner_map['pwmisc/reusable-block'] ?? null );
	}
}
