<?php
/**
 * Custom 404 Page feature.
 *
 * Shows a selected page for frontend 404 requests without redirecting.
 *
 * @package PressWOW\Miscellaneous\Features\Custom404Page
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\Custom404Page;

use PressWOW\Miscellaneous\Admin\Feature_Settings;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;
use WP_Query;

/**
 * Custom 404 Page feature implementation.
 */
class Feature implements Feature_Interface {

	/**
	 * Feature settings option name.
	 */
	private const OPTION_NAME = 'pwmisc_feature_custom_404_page_settings';

	/**
	 * Setting defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = array(
		'pwmisc_custom_404_page_id' => 0,
	);

	/**
	 * Whether this request is serving the custom 404 page.
	 */
	private bool $serving_custom_404 = false;

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'pre_handle_404', array( $this, 'maybe_serve_custom_404' ), 10, 2 );
		add_filter( 'redirect_canonical', array( $this, 'prevent_custom_404_canonical_redirect' ), 10, 2 );
	}

	/**
	 * Replace a frontend 404 main query with the selected page.
	 *
	 * Returning true short-circuits WordPress's default 404 handling after this
	 * method has sent the 404 headers itself. The query remains a page query so
	 * templates and downstream hooks can treat it like the selected page.
	 *
	 * @param mixed $preempt Whether to short-circuit default header status handling.
	 * @param mixed $query   WordPress main query object.
	 * @return mixed
	 */
	public function maybe_serve_custom_404( mixed $preempt, mixed $query ): mixed {
		if ( false !== $preempt || ! $query instanceof WP_Query || ! $this->would_core_set_404( $query ) ) {
			return $preempt;
		}

		$this->serving_custom_404 = false;

		$selected_page_id = $this->get_selected_page_id();
		if ( 0 === $selected_page_id ) {
			return false;
		}

		$page_id = $this->get_current_language_page_id( $selected_page_id );
		$page    = $this->get_valid_404_page( $page_id );

		if ( null === $page && $page_id !== $selected_page_id ) {
			$page_id = $selected_page_id;
			$page    = $this->get_valid_404_page( $page_id );
		}

		if ( null === $page ) {
			return false;
		}

		$query_args = array(
			'page_id'             => $page_id,
			'post_type'           => 'page',
			'post_status'         => array( 'publish', 'private' ),
			'posts_per_page'      => 1,
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
		);

		if ( function_exists( 'pwmlang_get_post_language' ) ) {
			$query_args['lang'] = '';
			$language           = pwmlang_get_post_language( $page_id );
			if ( '' !== $language ) {
				$query_args['language'] = $language;
			}
		} else {
			$query_args['lang'] = '';
		}

		$page_query = isset( $language ) && '' !== $language && function_exists( 'pwmlang_with_language' )
		? pwmlang_with_language( $language, static fn(): WP_Query => new WP_Query( $query_args ) )
		: new WP_Query( $query_args );

		if ( ! $page_query instanceof WP_Query || empty( $page_query->posts ) || ! $page_query->post instanceof \WP_Post ) {
			return false;
		}

		$this->replace_main_query( $page_query );
		$this->serving_custom_404 = true;

		status_header( 404 );
		nocache_headers();

		return true;
	}

	/**
	 * Disable canonical redirects while serving the selected page at the missing URL.
	 *
	 * @param mixed $redirect_url  The canonical redirect URL, or false to prevent.
	 * @param mixed $requested_url The requested URL.
	 * @return mixed
	 */
	public function prevent_custom_404_canonical_redirect( mixed $redirect_url, mixed $requested_url = '' ): mixed {
		unset( $requested_url );

		if ( $this->serving_custom_404 ) {
			return false;
		}

		return $redirect_url;
	}

	/**
	 * Check whether WordPress core would mark this request as a 404.
	 *
	 * This mirrors WP::handle_404() closely so the feature only replaces
	 * requests that core would otherwise treat as missing content.
	 *
	 * @param WP_Query $query WordPress main query object.
	 * @return bool
	 */
	private function would_core_set_404( WP_Query $query ): bool {
		if (
			is_admin()
			|| wp_doing_ajax()
			|| wp_is_serving_rest_request()
			|| ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST )
			|| is_robots()
			|| is_favicon()
			|| is_sitemap()
			|| (bool) $query->get( 'sitemap' )
			|| (bool) $query->get( 'sitemap-stylesheet' )
		) {
			return false;
		}

		if ( $query->posts ) {
			return ! $this->query_has_found_content( $query );
		}

		if ( $query->is_paged() ) {
			return true;
		}

		$author = $query->get( 'author' );
		if ( $query->is_author() && is_numeric( $author ) && 0 < (int) $author && is_user_member_of_blog( (int) $author ) ) {
			return false;
		}

		if ( ( $query->is_tag() || $query->is_category() || $query->is_tax() || $query->is_post_type_archive() ) && $query->get_queried_object() ) {
			return false;
		}

		if ( $query->is_home() || $query->is_search() || $query->is_feed() ) {
			return false;
		}

		return true;
	}

	/**
	 * Check whether a query with posts should keep a 200 response.
	 *
	 * @param WP_Query $query WordPress main query object.
	 * @return bool
	 */
	private function query_has_found_content( WP_Query $query ): bool {
		$content_found = true;

		if ( $query->is_singular() ) {
			$post = $query->post ?? null;
			$page = $query->get( 'page' );
			$next = '<!--nextpage-->';

			if ( $post instanceof \WP_Post && ! empty( $page ) ) {
				if ( str_contains( $post->post_content, $next ) ) {
					$content_found = (int) trim( (string) $page, '/' ) <= ( substr_count( $post->post_content, $next ) + 1 );
				} else {
					$content_found = false;
				}
			}
		}

		if ( $query->is_posts_page && ! empty( $query->get( 'page' ) ) ) {
			$content_found = false;
		}

		return $content_found;
	}

	/**
	 * Resolve the selected page to the current Polylang language when possible.
	 *
	 * @param int $page_id Selected source page ID.
	 * @return int Current-language page ID, or the original page ID as fallback.
	 */
	private function get_current_language_page_id( int $page_id ): int {
		if ( function_exists( 'pwmlang_get_current_language' ) && function_exists( 'pwmlang_get_post_translation' ) ) {
			$language = pwmlang_get_current_language();
			if ( '' === $language ) {
				return $page_id;
			}

			$translated_id = pwmlang_get_post_translation( $page_id, $language );

			return 0 < $translated_id ? $translated_id : $page_id;
		}

		if ( ! function_exists( 'pll_current_language' ) || ! function_exists( 'pll_get_post' ) ) {
			return $page_id;
		}

		$language = pll_current_language( 'slug' );
		if ( ! is_string( $language ) || '' === $language ) {
			return $page_id;
		}

		$translated_id = pll_get_post( $page_id, $language );
		if ( ! is_int( $translated_id ) || 0 >= $translated_id ) {
			return $page_id;
		}

		return $translated_id;
	}

	/**
	 * Get a page if it can be rendered as the custom 404 response.
	 *
	 * @param int $page_id Page ID.
	 * @return \WP_Post|null
	 */
	private function get_valid_404_page( int $page_id ): ?\WP_Post {
		$page = get_post( $page_id );

		if ( ! $page instanceof \WP_Post || 'page' !== $page->post_type || ! in_array( $page->post_status, array( 'publish', 'private' ), true ) ) {
			return null;
		}

		return $page;
	}

	/**
	 * Replace the global main query with the selected page query.
	 *
	 * @param WP_Query $page_query Query for the selected page.
	 * @return void
	 */
	private function replace_main_query( WP_Query $page_query ): void {
		global $wp_query, $wp_the_query, $post;

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- This feature intentionally swaps the main query so page templates and conditional tags match the selected 404 page.
		$wp_query     = $page_query;
		$wp_the_query = $page_query;
		$post         = $page_query->post;
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Get the selected custom 404 page ID.
	 *
	 * @return int
	 */
	private function get_selected_page_id(): int {
		return absint(
			Feature_Settings::get_value(
				self::OPTION_NAME,
				'pwmisc_custom_404_page_id',
				self::DEFAULTS['pwmisc_custom_404_page_id']
			)
		);
	}
}
