<?php
/**
 * Provider-agnostic multilingual facade.
 *
 * Wraps optional PressWOW Multi-Language helpers so feature modules stay
 * independent of any specific multilingual plugin.
 *
 * @package PressWOW\Miscellaneous\Services
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Services;

/**
 * Provider-agnostic multilingual helper facade.
 */
final class Multilingual {

	/**
	 * Return the active request language code, or an empty string.
	 *
	 * @return string
	 */
	public static function current_language(): string {
		return function_exists( 'pwmlang_get_current_language' ) ? (string) pwmlang_get_current_language() : '';
	}

	/**
	 * Return the language code assigned to a post, or an empty string.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function post_language( int $post_id ): string {
		return $post_id > 0 && function_exists( 'pwmlang_get_post_language' ) ? (string) pwmlang_get_post_language( $post_id ) : '';
	}

	/**
	 * Resolve a post ID to its translation in the given (or current) language.
	 *
	 * @param int         $post_id  Source post ID.
	 * @param string|null $language Target language code, or null for the current language.
	 * @return int Translated post ID, or the original ID when unavailable.
	 */
	public static function translate_post_id( int $post_id, ?string $language = null ): int {
		if ( $post_id <= 0 || ! function_exists( 'pwmlang_get_post_translation' ) ) {
			return $post_id;
		}

		$language = $language ?? self::current_language();
		if ( '' === $language ) {
			return $post_id;
		}

		$translated_id = (int) pwmlang_get_post_translation( $post_id, $language );

		return $translated_id > 0 ? $translated_id : $post_id;
	}

	/**
	 * Copy a source post's language onto a newly created post without joining its translation group.
	 *
	 * @param int $source_id Source post ID.
	 * @param int $target_id Target post ID.
	 * @return void
	 */
	public static function copy_post_language( int $source_id, int $target_id ): void {
		if ( ! function_exists( 'pwmlang_set_post_language' ) ) {
			return;
		}

		$language = self::post_language( $source_id );
		if ( '' !== $language ) {
			pwmlang_set_post_language( $target_id, $language );
		}
	}

	/**
	 * Return WP_Query arguments scoping queries to a language when non-empty.
	 *
	 * @param string $language Language code.
	 * @return array{language?: string}
	 */
	public static function query_args( string $language ): array {
		return '' !== $language ? array( 'language' => $language ) : array();
	}

	/**
	 * Execute a callback scoped to a specific language when supported by the provider.
	 *
	 * @template T
	 * @param string        $language Language code.
	 * @param callable(): T $callback Callback to execute.
	 * @return T
	 */
	public static function with_language( string $language, callable $callback ): mixed {
		if ( '' !== $language && function_exists( 'pwmlang_with_language' ) ) {
			return pwmlang_with_language( $language, $callback );
		}

		return $callback();
	}
}
