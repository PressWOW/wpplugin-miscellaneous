<?php
/**
 * Depublication feature.
 *
 * Orchestrates meta handling, cron scheduling, date column display,
 * and Gutenberg editor sidebar panel.
 *
 * @package PressWOW\Miscellaneous\Features\Depublication
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\Depublication;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;
use PressWOW\Miscellaneous\Services\Assets;

/**
 * Depublication feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Register hooks that run on both admin and frontend.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		( new Meta_Handler() )->register_hooks();
		( new Cron_Handler() )->register_hooks();
	}

	/**
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		( new Date_Column() )->register_hooks();
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
	}

	/**
	 * Enqueue Gutenberg editor sidebar script.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		$screen = get_current_screen();
		if ( null === $screen || 'post' !== $screen->base || ! Meta_Handler::is_supported_post_type( $screen->post_type ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen post ID lookup for capability gating.
		$raw_post_id = $_GET['post'] ?? 0;
		$post_id     = is_scalar( $raw_post_id ) ? absint( $raw_post_id ) : 0;
		if ( 0 === $post_id ) {
			$post_id = (int) get_the_ID();
		}

		$can_configure = $post_id > 0
		? Meta_Handler::user_can_configure_post( $post_id )
		: Meta_Handler::user_can_configure_post_type( $screen->post_type );

		if ( ! $can_configure ) {
			return;
		}

		Assets::enqueue_editor_script(
			'pwmisc-depublication-editor',
			'depublication',
			array(
				'object' => 'pwmiscDepublication',
				'data'   => array(
					'supportedPostTypes' => Meta_Handler::get_supported_post_types(),
				),
			),
			true
		);
	}
}
