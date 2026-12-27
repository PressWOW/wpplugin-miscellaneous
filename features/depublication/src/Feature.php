<?php
/**
 * Depublication feature.
 *
 * Orchestrates meta handling, cron scheduling, classic editor meta box,
 * date column display, and Gutenberg editor sidebar panel.
 *
 * @package PressWOW\Miscellaneous\Features\Depublication
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\Depublication;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;

/**
 * Depublication feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Meta handler instance.
	 *
	 * @var Meta_Handler
	 */
	private Meta_Handler $meta_handler;

	/**
	 * Cron handler instance.
	 *
	 * @var Cron_Handler
	 */
	private Cron_Handler $cron_handler;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->meta_handler = new Meta_Handler();
		$this->cron_handler = new Cron_Handler();
	}

	/**
	 * Register hooks that run on both admin and frontend.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		$this->meta_handler->register_hooks();
		$this->cron_handler->register_hooks();
	}

	/**
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		( new Classic_Meta_Box() )->register_hooks();
		( new Date_Column() )->register_hooks();
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
	}

	/**
	 * Enqueue Gutenberg editor sidebar script.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		$asset_path = PWMISC_PATH . 'features/depublication/build/editor/index.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		if ( ! $this->is_public_post_type() ) {
			return;
		}

		$screen = get_current_screen();

		if ( null === $screen ) {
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

		$asset = require $asset_path;

		$dependencies = is_array( $asset['dependencies'] ?? null ) ? $asset['dependencies'] : array();
		if ( ! in_array( 'wp-date', $dependencies, true ) ) {
			$dependencies[] = 'wp-date';
		}

		wp_enqueue_script(
			'pwmisc-depublication-editor',
			PWMISC_URL . 'features/depublication/build/editor/index.js',
			$dependencies,
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_add_inline_script(
			'pwmisc-depublication-editor',
			'window.pwmiscDepublication = ' . wp_json_encode(
				array(
					'supportedPostTypes' => Meta_Handler::get_supported_post_types(),
					'timezone'           => wp_timezone()->getName(),
				),
				JSON_HEX_TAG
			) . ';',
			'before'
		);

		wp_set_script_translations(
			'pwmisc-depublication-editor',
			'presswow-miscellaneous',
			PWMISC_PATH . 'languages'
		);
	}

	/**
	 * Check if the current screen is editing a public post type.
	 *
	 * @return bool
	 */
	private function is_public_post_type(): bool {
		$screen = get_current_screen();

		if ( null === $screen || 'post' !== $screen->base ) {
			return false;
		}

		return Meta_Handler::is_supported_post_type( $screen->post_type );
	}
}
