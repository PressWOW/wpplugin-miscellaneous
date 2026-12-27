<?php
/**
 * Minimal WordPress function stubs for the Polylang Enhancements pure unit test.
 *
 * These let the [translation-url] shortcode handler run without bootstrapping
 * WordPress. Polylang's pll_* helpers are intentionally NOT defined here so the
 * Polylang-inactive branch is exercised; the Polylang-active resolution matrix
 * is covered by the WordPress integration test instead.
 *
 * @package PressWOW\Miscellaneous\Tests\Unit
 */

declare( strict_types=1 );

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * Mirror of WordPress sanitize_key(): lowercase, then strip to a-z0-9_-.
	 *
	 * @param string $key Raw key.
	 * @return string Sanitized key.
	 */
	function sanitize_key( $key ): string {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	/**
	 * Pass-through stub; URL escaping is not under test at the unit layer.
	 *
	 * @param string $url Raw URL.
	 * @return string Same URL.
	 */
	function esc_url( $url ): string {
		return (string) $url;
	}
}

if ( ! function_exists( 'home_url' ) ) {
	/**
	 * Deterministic home URL stub.
	 *
	 * @param string $path Optional path appended to the host.
	 * @return string Home URL.
	 */
	function home_url( $path = '' ): string {
		return 'https://example.test' . (string) $path;
	}
}

if ( ! function_exists( 'is_singular' ) ) {
	/**
	 * Singular-context stub, controlled via a global.
	 *
	 * @return bool Whether the current view is singular.
	 */
	function is_singular(): bool {
		return (bool) ( $GLOBALS['pwmisc_unit_is_singular'] ?? false );
	}
}

if ( ! function_exists( 'get_the_ID' ) ) {
	/**
	 * Loop post ID stub, controlled via a global.
	 *
	 * @return int|false Current post ID, or false when outside the loop.
	 */
	function get_the_ID() {
		return $GLOBALS['pwmisc_unit_current_id'] ?? false;
	}
}

if ( ! function_exists( 'get_queried_object_id' ) ) {
	/**
	 * Queried object ID stub, controlled via a global.
	 *
	 * @return int Queried object ID.
	 */
	function get_queried_object_id(): int {
		return (int) ( $GLOBALS['pwmisc_unit_queried_id'] ?? 0 );
	}
}

if ( ! function_exists( 'get_permalink' ) ) {
	/**
	 * Permalink stub, controlled via a global map.
	 *
	 * @param int $post_id Post ID.
	 * @return string|false Permalink, or false when unknown.
	 */
	function get_permalink( $post_id = 0 ) {
		$map = is_array( $GLOBALS['pwmisc_unit_permalinks'] ?? null ) ? $GLOBALS['pwmisc_unit_permalinks'] : array();

		return $map[ (int) $post_id ] ?? false;
	}
}
