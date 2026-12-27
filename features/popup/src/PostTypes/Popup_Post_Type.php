<?php
/**
 * Popup custom post type registration.
 *
 * @package PressWOW\Miscellaneous\Features\Popup\PostTypes
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\Popup\PostTypes;

use PressWOW\Miscellaneous\Features\Popup\Feature;

/**
 * Registers the popup custom post type.
 */
final class Popup_Post_Type {

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register the pwmisc_popup custom post type.
	 *
	 * @return void
	 */
	public function register(): void {
		$labels = array(
			'name'               => __( 'Popups', 'presswow-miscellaneous' ),
			'singular_name'      => __( 'Popup', 'presswow-miscellaneous' ),
			'add_new'            => __( 'Add New', 'presswow-miscellaneous' ),
			'add_new_item'       => __( 'Add New Popup', 'presswow-miscellaneous' ),
			'edit_item'          => __( 'Edit Popup', 'presswow-miscellaneous' ),
			'new_item'           => __( 'New Popup', 'presswow-miscellaneous' ),
			'view_item'          => __( 'View Popup', 'presswow-miscellaneous' ),
			'search_items'       => __( 'Search Popups', 'presswow-miscellaneous' ),
			'not_found'          => __( 'No popups found.', 'presswow-miscellaneous' ),
			'not_found_in_trash' => __( 'No popups found in Trash.', 'presswow-miscellaneous' ),
			'all_items'          => __( 'All Popups', 'presswow-miscellaneous' ),
			'menu_name'          => __( 'Popups', 'presswow-miscellaneous' ),
			'name_admin_bar'     => __( 'Popup', 'presswow-miscellaneous' ),
		);

		$args = array(
			'labels'              => $labels,
			'description'         => __( 'Configurable marketing and notification popups.', 'presswow-miscellaneous' ),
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
			'menu_position'       => 25,
			'menu_icon'           => 'core-admin/megaphone',
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
			'supports'            => array( 'title', 'editor', 'custom-fields', 'multilanguage' ),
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
