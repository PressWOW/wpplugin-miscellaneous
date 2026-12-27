<?php
/**
 * Admin Overflow Menu feature.
 *
 * Adds a "More..." toggle at the bottom of the admin sidebar
 * to hide selected menu items behind an expandable overflow section.
 *
 * @package PressWOW\Miscellaneous\Features\AdminOverflowMenu
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\AdminOverflowMenu;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;
use PressWOW\Miscellaneous\Admin\Feature_Settings;

/**
 * Admin Overflow Menu feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Setting defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = array(
		'pwmisc_admin_overflow_menu_items' => array(),
	);

	/**
	 * Register WordPress hooks (admin-only feature).
	 *
	 * @return void
	 */
	public function register_hooks(): void {}

	/**
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		add_action( 'admin_menu', array( $this, 'reposition_active_overflow_item' ), 9999 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_head', array( $this, 'print_fouc_style' ) );
	}

	/**
	 * Reposition the active overflow item to the bottom of the admin menu.
	 *
	 * Moves only the currently active overflow item's position key so it
	 * renders at the bottom of the sidebar server-side, preventing any flash.
	 *
	 * @return void
	 */
	public function reposition_active_overflow_item(): void {
		$overflow_ids = $this->get_overflow_element_ids();

		if ( empty( $overflow_ids ) ) {
			return;
		}

		$active_id = $this->get_active_overflow_id( $overflow_ids );

		if ( empty( $active_id ) ) {
			return;
		}

		global $menu;

		$active_slug = $overflow_ids[ $active_id ];

		foreach ( $menu as $position => $item ) {
			if ( ! is_array( $item ) || ( $item[2] ?? '' ) !== $active_slug ) {
				continue;
			}

			unset( $menu[ $position ] );

			$new_position = 899;
			while ( isset( $menu[ $new_position ] ) ) {
				++$new_position;
			}

			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Repositions an item in WordPress' global admin menu array.
			$menu[ $new_position ] = $item;
			break;
		}
	}

	/**
	 * Print a dedicated <style> block for FOUC prevention.
	 *
	 * Outputs a toggleable <style id="pwmisc-overflow-initial"> element that the
	 * client-side script can enable/disable to show/hide overflow items.
	 *
	 * @return void
	 */
	public function print_fouc_style(): void {
		$css = $this->build_fouc_css();

		if ( '' === $css ) {
			return;
		}

		printf(
			'<style id="pwmisc-overflow-initial">%s</style>' . "\n",
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS is generated internally and stripped of HTML tags.
			wp_strip_all_tags( $css )
		);
	}

	/**
	 * Build the FOUC-prevention CSS for hiding overflow menu items.
	 *
	 * @return string CSS string or empty if no items to hide.
	 */
	private function build_fouc_css(): string {
		$overflow_ids = $this->get_overflow_element_ids();

		if ( empty( $overflow_ids ) ) {
			return '';
		}

		$active_id = $this->get_active_overflow_id( $overflow_ids );
		$selectors = array();

		foreach ( $overflow_ids as $id => $slug ) {
			if ( $id === $active_id ) {
				continue;
			}
			$selectors[] = '#adminmenu > li#' . $id;
		}

		if ( empty( $selectors ) ) {
			return '';
		}

		return implode( ",\n", $selectors ) . " {\n\tdisplay: none !important;\n}";
	}

	/**
	 * Enqueue admin JavaScript and CSS.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		$overflow_ids = $this->get_overflow_element_ids();

		if ( empty( $overflow_ids ) ) {
			return;
		}

		$active_id   = $this->get_active_overflow_id( $overflow_ids );
		$feature_url = PWMISC_URL . 'features/admin-overflow-menu/';

		wp_enqueue_style(
			'pwmisc-admin-overflow-menu',
			$feature_url . 'assets/css/admin-overflow-menu.css',
			array( 'wp-theme' ),
			PWMISC_VERSION
		);

		wp_enqueue_script(
			'pwmisc-admin-overflow-menu',
			$feature_url . 'assets/js/admin-overflow-menu.js',
			array(),
			PWMISC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'pwmisc-admin-overflow-menu',
			'pwmiscAdminOverflowMenu',
			array(
				'overflowIds'   => array_keys( $overflow_ids ),
				'activeId'      => $active_id,
				'moreLabel'     => __( 'More…', 'presswow-miscellaneous' ),
				'collapseLabel' => __( 'Collapse', 'presswow-miscellaneous' ),
				'icons'         => array(
					'down' => function_exists( 'wp_get_icon' ) ? (string) wp_get_icon( 'core-admin/chevron-down' ) : '',
					'up'   => function_exists( 'wp_get_icon' ) ? (string) wp_get_icon( 'core-admin/chevron-up' ) : '',
				),
			)
		);
	}

	/**
	 * Get the element IDs of overflow menu items.
	 *
	 * Reads $menu global to map configured slugs to their <li> element IDs.
	 * Does NOT modify $menu.
	 *
	 * @return array<string, string> Map of element ID => menu slug.
	 */
	private function get_overflow_element_ids(): array {
		$slugs = $this->get_overflow_slugs();

		if ( empty( $slugs ) ) {
			return array();
		}

		global $menu;

		if ( empty( $menu ) ) {
			return array();
		}

		$ids = array();

		foreach ( $menu as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$slug = $item[2] ?? '';
			$id   = $item[5] ?? '';

			if ( ! is_string( $slug ) || ! is_string( $id ) || '' === $id || ! in_array( $slug, $slugs, true ) ) {
				continue;
			}

			$element_id         = (string) preg_replace( '|[^a-zA-Z0-9_:.]|', '-', $id );
			$ids[ $element_id ] = $slug;
		}

		return $ids;
	}

	/**
	 * Get the element ID of the currently active overflow item.
	 *
	 * @param array<string, string> $overflow_ids Map of element ID => menu slug.
	 * @return string Element ID or empty string if no overflow item is active.
	 */
	private function get_active_overflow_id( array $overflow_ids ): string {
		global $parent_file;

		if ( empty( $parent_file ) ) {
			return '';
		}

		foreach ( $overflow_ids as $id => $slug ) {
			if ( $slug === $parent_file ) {
				return $id;
			}
		}

		return '';
	}

	/**
	 * Get configured overflow menu slugs from native settings.
	 *
	 * @return array<int, string> Array of menu slugs.
	 */
	private function get_overflow_slugs(): array {
		$value = Feature_Settings::get_value(
			'pwmisc_feature_admin_overflow_menu_settings',
			'pwmisc_admin_overflow_menu_items',
			self::DEFAULTS['pwmisc_admin_overflow_menu_items']
		);

		if ( ! is_array( $value ) ) {
			return self::DEFAULTS['pwmisc_admin_overflow_menu_items'];
		}

		return $value;
	}
}
