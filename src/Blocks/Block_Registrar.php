<?php
/**
 * Block registrar.
 *
 * Discovers and registers blocks from active features.
 *
 * @package PressWOW\Miscellaneous\Blocks
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Blocks;

use PressWOW\Miscellaneous\Admin\Feature_Manager;

/**
 * Registers blocks from active features.
 */
class Block_Registrar {

	/**
	 * Generated registry loaded for this request.
	 *
	 * @var array{version: int, collections: array<int, array<string, mixed>>}|null
	 */
	private ?array $registry = null;

	private bool $registry_loaded = false;

	private bool $collections_registered = false;

	/**
	 * Constructor.
	 *
	 * @param Feature_Manager $feature_manager Feature manager instance.
	 */
	public function __construct(
		private Feature_Manager $feature_manager,
	) {}

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		$this->register_metadata_collections();
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register all blocks from active features.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->register_metadata_collections();
		$registry = $this->get_registry();
		if ( null === $registry ) {
			return;
		}

		$active = array_fill_keys( $this->feature_manager->get_active_slugs(), true );
		foreach ( $registry['collections'] as $collection ) {
			foreach ( $collection['blocks'] as $block ) {
				if ( ! isset( $active[ $block['feature'] ] ) || ! in_array( 'shared', $block['owners'], true ) ) {
					continue;
				}

				$name = $block['name'];

				if (
					\WP_Block_Type_Registry::get_instance()->is_registered( $name )
				) {
					$registered = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
					$this->apply_editor_script_strategy( $registered );
					continue;
				}

				$block_type = register_block_type( PWMISC_PATH . trailingslashit( $collection['path'] ) . $block['directory'] );
				$this->apply_editor_script_strategy( $block_type );
			}
		}
	}

	/**
	 * Register collection manifests before feature-owned init callbacks run.
	 */
	private function register_metadata_collections(): void {
		if ( $this->collections_registered ) {
			return;
		}
		$this->collections_registered = true;

		$registry = $this->get_registry();
		if ( null === $registry ) {
			return;
		}

		$active = array_fill_keys( $this->feature_manager->get_active_slugs(), true );
		foreach ( $registry['collections'] as $collection ) {
			foreach ( $collection['blocks'] as $block ) {
				if ( isset( $active[ $block['feature'] ] ) ) {
					wp_register_block_metadata_collection(
						PWMISC_PATH . trailingslashit( $collection['path'] ),
						PWMISC_PATH . $collection['manifest']
					);
					break;
				}
			}
		}
	}

	/**
	 * Load and validate the committed block descriptor registry.
	 *
	 * @return array{version: int, collections: array<int, array<string, mixed>>}|null
	 */
	private function get_registry(): ?array {
		if ( $this->registry_loaded ) {
			return $this->registry;
		}
		$this->registry_loaded = true;

		$registry_file = PWMISC_PATH . 'generated/block-registry.php';
		if ( ! is_file( $registry_file ) ) {
			_doing_it_wrong( __METHOD__, 'The generated block registry is missing. Run scripts/generate-metadata-registries from the engineering workspace.', esc_html( PWMISC_VERSION ) );
			return null;
		}

		$registry = require $registry_file;
		if ( ! is_array( $registry ) || 1 !== ( $registry['version'] ?? null ) || ! is_array( $registry['collections'] ?? null ) ) {
			_doing_it_wrong( __METHOD__, 'The generated block registry is invalid. Run scripts/generate-metadata-registries from the engineering workspace.', esc_html( PWMISC_VERSION ) );
			return null;
		}

		foreach ( $registry['collections'] as $collection ) {
			if ( ! $this->is_valid_collection( $collection ) ) {
				_doing_it_wrong( __METHOD__, 'The generated block registry contains an invalid collection.', esc_html( PWMISC_VERSION ) );
				return null;
			}
		}

		$this->registry = $registry;
		return $this->registry;
	}

	/**
	 * Validate fields used for feature gating and registration.
	 *
	 * @param mixed $collection Collection descriptor.
	 */
	private function is_valid_collection( mixed $collection ): bool {
		if ( ! is_array( $collection ) || ! is_string( $collection['path'] ?? null ) || ! is_string( $collection['manifest'] ?? null ) || ! is_file( PWMISC_PATH . $collection['manifest'] ) || ! is_array( $collection['blocks'] ?? null ) ) {
			return false;
		}

		foreach ( $collection['blocks'] as $block ) {
			if (
				! is_array( $block )
				|| ! is_string( $block['directory'] ?? null )
				|| ! is_string( $block['name'] ?? null )
				|| ! is_string( $block['feature'] ?? null )
				|| ! is_array( $block['owners'] ?? null )
			) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Mark block-metadata editor bundles as dependency-aware deferred scripts.
	 *
	 * @param \WP_Block_Type|false|null $block_type Registered block type.
	 * @return void
	 */
	private function apply_editor_script_strategy( \WP_Block_Type|false|null $block_type ): void {
		if ( ! $block_type instanceof \WP_Block_Type ) {
			return;
		}

		foreach ( $block_type->editor_script_handles as $handle ) {
			wp_script_add_data( $handle, 'strategy', 'defer' );
		}
	}
}
