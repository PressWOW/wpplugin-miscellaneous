<?php
/**
 * Shared feature asset helpers.
 *
 * @package PressWOW\Miscellaneous\Services
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Services;

/**
 * Enqueues compiled feature editor scripts consistently with defer strategy.
 */
final class Assets {

	/**
	 * Enqueue a feature's compiled block-editor script bundle.
	 *
	 * @param string                     $handle       Script handle.
	 * @param string                     $feature_slug Feature directory slug.
	 * @param array<string, mixed>|null  $inline_data  Optional global JS payload as [ 'object' => string, 'data' => array ].
	 * @param bool                       $translations Whether to attach script translations.
	 * @return bool True when enqueued, false if the compiled asset manifest is missing.
	 */
	public static function enqueue_editor_script(
		string $handle,
		string $feature_slug,
		?array $inline_data = null,
		bool $translations = false,
	): bool {
		$asset_path = PWMISC_PATH . 'features/' . $feature_slug . '/build/editor/index.asset.php';
		if ( ! is_file( $asset_path ) ) {
			return false;
		}

		$asset = require $asset_path;
		if ( ! is_array( $asset ) ) {
			return false;
		}

		wp_enqueue_script(
			$handle,
			PWMISC_URL . 'features/' . $feature_slug . '/build/editor/index.js',
			is_array( $asset['dependencies'] ?? null ) ? $asset['dependencies'] : array(),
			is_string( $asset['version'] ?? null ) ? $asset['version'] : PWMISC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		if ( is_array( $inline_data ) && is_string( $inline_data['object'] ?? null ) ) {
			$encoded = wp_json_encode( $inline_data['data'] ?? array(), JSON_HEX_TAG );
			if ( false !== $encoded ) {
				wp_add_inline_script(
					$handle,
					'window.' . $inline_data['object'] . ' = ' . $encoded . ';',
					'before'
				);
			}
		}

		if ( $translations ) {
			wp_set_script_translations( $handle, 'presswow-miscellaneous', PWMISC_PATH . 'languages' );
		}

		return true;
	}
}
