<?php
/**
 * Isolated PressWOW Multi-Language public-function doubles.
 *
 * @package PressWOW\Miscellaneous\Tests
 */

declare( strict_types=1 );

function pwmlang_get_current_language(): string {
	return is_string( $GLOBALS['pwmisc_test_pwmlang_current_language'] ?? null )
		? $GLOBALS['pwmisc_test_pwmlang_current_language']
		: '';
}

function pwmlang_get_post_language( int $post_id ): string {
	$languages = is_array( $GLOBALS['pwmisc_test_pwmlang_post_languages'] ?? null )
		? $GLOBALS['pwmisc_test_pwmlang_post_languages']
		: array();

	return is_string( $languages[ $post_id ] ?? null ) ? $languages[ $post_id ] : '';
}

function pwmlang_set_post_language( int $post_id, string $language ): bool|WP_Error {
	if ( ! isset( $GLOBALS['pwmisc_test_pwmlang_post_languages'] ) || ! is_array( $GLOBALS['pwmisc_test_pwmlang_post_languages'] ) ) {
		$GLOBALS['pwmisc_test_pwmlang_post_languages'] = array();
	}

	$GLOBALS['pwmisc_test_pwmlang_post_languages'][ $post_id ] = $language;

	return true;
}

function pwmlang_get_post_translation( int $post_id, string $language ): int {
	$translations = is_array( $GLOBALS['pwmisc_test_pwmlang_post_translations'] ?? null )
		? $GLOBALS['pwmisc_test_pwmlang_post_translations']
		: array();

	return (int) ( $translations[ $post_id ][ $language ] ?? 0 );
}

function pwmlang_with_language( string $language, callable $callback ): mixed {
	$GLOBALS['pwmisc_test_pwmlang_with_language_calls'][] = $language;
	$previous = $GLOBALS['pwmisc_test_pwmlang_context_language'] ?? null;
	$GLOBALS['pwmisc_test_pwmlang_context_language'] = $language;

	try {
		return $callback();
	} finally {
		$GLOBALS['pwmisc_test_pwmlang_context_language'] = $previous;
	}
}
