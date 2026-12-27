<?php
/**
 * Reusable Block custom post type registration.
 *
 * @package PressWOW\Miscellaneous\Features\ReusableBlocks\PostTypes
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\ReusableBlocks\PostTypes;

use PressWOW\Miscellaneous\Features\ReusableBlocks\Feature;

/**
 * Registers the pwmisc_reuse_block custom post type.
 */
final class Reusable_Block_Post_Type {

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register the pwmisc_reuse_block custom post type.
	 *
	 * @return void
	 */
	public function register(): void {
		$labels = array(
			'name'               => __( 'Reusable Blocks', 'presswow-miscellaneous' ),
			'singular_name'      => __( 'Reusable Block', 'presswow-miscellaneous' ),
			'add_new'            => __( 'Add New', 'presswow-miscellaneous' ),
			'add_new_item'       => __( 'Add New Reusable Block', 'presswow-miscellaneous' ),
			'edit_item'          => __( 'Edit Reusable Block', 'presswow-miscellaneous' ),
			'new_item'           => __( 'New Reusable Block', 'presswow-miscellaneous' ),
			'view_item'          => __( 'View Reusable Block', 'presswow-miscellaneous' ),
			'search_items'       => __( 'Search Reusable Blocks', 'presswow-miscellaneous' ),
			'not_found'          => __( 'No reusable blocks found.', 'presswow-miscellaneous' ),
			'not_found_in_trash' => __( 'No reusable blocks found in Trash.', 'presswow-miscellaneous' ),
			'all_items'          => __( 'All Reusable Blocks', 'presswow-miscellaneous' ),
			'menu_name'          => __( 'Reusable Blocks', 'presswow-miscellaneous' ),
			'name_admin_bar'     => __( 'Reusable Block', 'presswow-miscellaneous' ),
		);

		$args = array(
			'labels'              => $labels,
			'description'         => __( 'Centrally-managed content embedded via the Reusable Block block.', 'presswow-miscellaneous' ),
			'public'              => false,
			'hierarchical'        => false,
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_admin_bar'   => true,
			'show_in_nav_menus'   => false,
			'show_in_rest'        => true,
			'rest_base'           => Feature::POST_TYPE,
			'rest_namespace'      => 'wp/v2',
			// Sit at the bottom of the content group, just before the
			// Appearance/Plugins separator (position 59).
			'menu_position'       => 58,
			'menu_icon'           => 'dashicons-layout',
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
			'supports'            => array( 'title', 'editor', 'revisions', 'multilanguage' ),
			'taxonomies'          => array(),
			'has_archive'         => false,
			'rewrite'             => false,
			'query_var'           => false,
			'can_export'          => true,
			'delete_with_user'    => false,
		);

		register_post_type( Feature::POST_TYPE, $args );
	}
}
