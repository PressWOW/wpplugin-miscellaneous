<?php
/**
 * Clean Admin feature.
 *
 * Removes unnecessary WordPress admin UI elements like menus,
 * dashboard widgets, help tabs, admin bar nodes, and footer text.
 *
 * @package PressWOW\Miscellaneous\Features\CleanAdmin
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\CleanAdmin;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;

/**
 * Clean Admin feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Admin menu slugs to remove.
	 *
	 * @var array<int, string>
	 */
	private const MENU_SLUGS = array(
		'gutenberg',
		'edit-comments.php',
	);

	/**
	 * Admin bar node IDs to remove.
	 *
	 * @var array<int, string>
	 */
	private const ADMIN_BAR_NODES = array(
		'wp-logo',
		'comments',
		'new-content',
		'updates',
		'autoptimize',
		'redis-cache',
		'duplicate-post',
	);

	/**
	 * Dashboard widget IDs to remove.
	 *
	 * @var array<int, string>
	 */
	private const DASHBOARD_WIDGETS = array(
		'dashboard_quick_press',
		'dashboard_primary',
		'dashboard_site_health',
		'dashboard_activity',
	);

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_bar_menu', array( $this, 'remove_admin_bar_nodes' ), 999 );
	}

	/**
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		add_action( 'admin_menu', array( $this, 'remove_admin_menus' ), 999 );
		add_action( 'wp_dashboard_setup', array( $this, 'remove_dashboard_widgets' ) );
		add_action( 'admin_head', array( $this, 'remove_help_tabs' ) );
		add_filter( 'admin_footer_text', '__return_empty_string' );
		add_filter( 'update_footer', '__return_empty_string', 11 );

		// Remove the welcome panel.
		remove_action( 'welcome_panel', 'wp_welcome_panel' );

		// Disable file editor.
		if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
			define( 'DISALLOW_FILE_EDIT', true );
		}

		// Hide the collapse sidebar button.
		add_action( 'admin_head', array( $this, 'hide_collapse_button' ) );
	}

	/**
	 * Remove admin menu items.
	 *
	 * @return void
	 */
	public function remove_admin_menus(): void {
		foreach ( self::MENU_SLUGS as $slug ) {
			remove_menu_page( $slug );
		}
	}

	/**
	 * Remove admin bar nodes.
	 *
	 * @param mixed $admin_bar Admin bar instance.
	 * @return void
	 */
	public function remove_admin_bar_nodes( mixed $admin_bar ): void {
		if ( ! $admin_bar instanceof \WP_Admin_Bar ) {
			return;
		}

		foreach ( self::ADMIN_BAR_NODES as $node_id ) {
			$admin_bar->remove_node( $node_id );
		}
	}

	/**
	 * Remove dashboard widgets.
	 *
	 * @return void
	 */
	public function remove_dashboard_widgets(): void {
		foreach ( self::DASHBOARD_WIDGETS as $widget_id ) {
			remove_meta_box( $widget_id, 'dashboard', 'normal' );
			remove_meta_box( $widget_id, 'dashboard', 'side' );
		}
	}

	/**
	 * Remove all contextual help tabs.
	 *
	 * @return void
	 */
	public function remove_help_tabs(): void {
		$screen = get_current_screen();

		if ( ! $screen ) {
			return;
		}

		$screen->remove_help_tabs();
	}

	/**
	 * Hide the collapse sidebar menu button via CSS.
	 *
	 * @return void
	 */
	public function hide_collapse_button(): void {
		echo '<style>#collapse-menu { display: none !important; }</style>';
	}
}
