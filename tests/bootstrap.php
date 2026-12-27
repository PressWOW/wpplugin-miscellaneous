<?php
/**
 * PHPUnit bootstrap for PressWOW Miscellaneous WordPress integration tests.
 *
 * @package PressWOW\Miscellaneous\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';
require_once __DIR__ . '/phpunit/Support/Invokes_Private_Methods.php';
require_once __DIR__ . '/phpunit/Support/Wp_Die_Trap.php';

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );

$wp_phpunit_dir = getenv( 'WP_TESTS_DIR' ) ?: getenv( 'WP_PHPUNIT_DIR' ) ?: '';

if ( '' === $wp_phpunit_dir || ! file_exists( $wp_phpunit_dir . '/includes/functions.php' ) ) {
	if ( ! defined( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
		define( 'WP_TESTS_CONFIG_FILE_PATH', dirname( __DIR__ ) . '/tests/wp-config.php' );
	}

	if ( ! getenv( 'WP_CORE_DIR' ) ) {
		putenv( 'WP_CORE_DIR=' . dirname( __DIR__, 4 ) );
	}

	if ( ! getenv( 'WP_TESTS_DB_HOST' ) ) {
		putenv( 'WP_TESTS_DB_HOST=mysql' );
	}

	if ( ! getenv( 'WP_TESTS_DB_NAME' ) ) {
		putenv( 'WP_TESTS_DB_NAME=wordpress' );
	}

	$wp_phpunit_dir = dirname( __DIR__ ) . '/vendor/wp-phpunit/wp-phpunit';
}

require_once $wp_phpunit_dir . '/includes/functions.php';

if ( ! function_exists( 'pll_current_language' ) ) {
	function pll_current_language( string $field = '' ): string {
		unset( $field );

		return is_string( $GLOBALS['pwmisc_test_pll_current_language'] ?? null )
		? $GLOBALS['pwmisc_test_pll_current_language']
		: '';
	}
}

if ( ! function_exists( 'pll_get_post' ) ) {
	function pll_get_post( int $post_id, string $language ): int {
		$translations = is_array( $GLOBALS['pwmisc_test_pll_post_translations'] ?? null )
		? $GLOBALS['pwmisc_test_pll_post_translations']
		: array();

		return (int) ( $translations[ $post_id ][ $language ] ?? 0 );
	}
}

if ( ! function_exists( 'pll_get_post_language' ) ) {
	function pll_get_post_language( int $post_id, string $field = 'slug' ): string {
		unset( $field );

		$languages = is_array( $GLOBALS['pwmisc_test_pll_post_languages'] ?? null )
		? $GLOBALS['pwmisc_test_pll_post_languages']
		: array();

		return is_string( $languages[ $post_id ] ?? null ) ? $languages[ $post_id ] : '';
	}
}

if ( ! function_exists( 'pll_set_post_language' ) ) {
	function pll_set_post_language( int $post_id, string $language ): bool {
		if ( ! isset( $GLOBALS['pwmisc_test_pll_post_languages'] ) || ! is_array( $GLOBALS['pwmisc_test_pll_post_languages'] ) ) {
			$GLOBALS['pwmisc_test_pll_post_languages'] = array();
		}

		$GLOBALS['pwmisc_test_pll_post_languages'][ $post_id ] = $language;

		return true;
	}
}

if ( ! function_exists( 'pll_languages_list' ) ) {
	function pll_languages_list( array $args = array() ): array {
		unset( $args );

		return is_array( $GLOBALS['pwmisc_test_pll_languages'] ?? null )
		? $GLOBALS['pwmisc_test_pll_languages']
		: array();
	}
}

if ( ! function_exists( 'pll_home_url' ) ) {
	function pll_home_url( string $language = '' ): string {
		$home_urls = is_array( $GLOBALS['pwmisc_test_pll_home_urls'] ?? null )
		? $GLOBALS['pwmisc_test_pll_home_urls']
		: array();

		return is_string( $home_urls[ $language ] ?? null ) ? $home_urls[ $language ] : '';
	}
}

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		require dirname( __DIR__ ) . '/presswow-miscellaneous.php';
	}
);

require $wp_phpunit_dir . '/includes/bootstrap.php';
