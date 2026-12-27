<?php
/**
 * Reusable Blocks feature.
 *
 * Registers the pwmisc_reuse_block custom post type (Gutenberg-edited,
 * Polylang-translatable) and a REST endpoint used by the editor to list
 * same-language reusable blocks. The pwmisc/reusable-block block itself is
 * auto-registered from its block.json by the shared Block_Registrar.
 *
 * @package PressWOW\Miscellaneous\Features\ReusableBlocks
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\ReusableBlocks;

use PressWOW\Miscellaneous\Contracts\Feature_Interface;
use PressWOW\Miscellaneous\Features\ReusableBlocks\PostTypes\Reusable_Block_Post_Type;
use PressWOW\Miscellaneous\Features\ReusableBlocks\Rest\Reusable_Blocks_Controller;

/**
 * Reusable Blocks feature implementation.
 */
class Feature implements Feature_Interface {

	/**
	 * Custom post type slug.
	 *
	 * Must stay within WordPress's 20-character post type name limit.
	 */
	public const POST_TYPE = 'pwmisc_reuse_block';

	/**
	 * REST namespace for the feature's editor endpoints.
	 */
	public const REST_NAMESPACE = 'pwmisc/v1';

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		( new Reusable_Block_Post_Type() )->register_hooks();

		add_filter( 'pll_get_post_types', array( $this, 'register_polylang_post_type' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * Register REST API routes for reusable block discovery.
	 *
	 * @return void
	 */
	public function register_rest_routes(): void {
		( new Reusable_Blocks_Controller() )->register_routes();
	}

	/**
	 * Register the reusable block CPT as translatable with Polylang.
	 *
	 * @param mixed $post_types Translatable post types.
	 * @return array<string, string>
	 */
	public function register_polylang_post_type( mixed $post_types ): array {
		$post_types                    = is_array( $post_types ) ? $post_types : array();
		$post_types[ self::POST_TYPE ] = self::POST_TYPE;

		return $post_types;
	}
}
