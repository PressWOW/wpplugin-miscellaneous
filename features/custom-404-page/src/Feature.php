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
use PressWOW\Miscellaneous\Services\Multilingual;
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
	 * @param mixed $preempt Whether to short-circuit default header status handling.
	 * @param mixed $query   WordPress main query object.
	 * @return mixed
	 */
	public function maybe_serve_custom_404( mixed $preempt, mixed $query ): mixed {
		if ( false !== $preempt || ! $query instanceof WP_Query || ! $this->would_core_set_404( $query ) ) {
			return $preempt;
		}

		$this->serving_custom_404 = false;

		$selected_page_id = absint( Feature_Settings::get_value( self::OPTION_NAME, 'pwmisc_custom_404_page_id', 0 ) );
		if ( 0 === $selected_page_id ) {
			return false;
		}

		$page_id = Multilingual::translate_post_id( $selected_page_id );
		if ( ! $this->is_valid_404_page( $page_id ) ) {
			if ( $page_id === $selected_page_id || ! $this->is_valid_404_page( $selected_page_id ) ) {
				return false;
			}
			$page_id = $selected_page_id;
		}

		$language   = Multilingual::post_language( $page_id );
		$query_args = array_merge(
			array(
				'page_id'             => $page_id,
				'post_type'           => 'page',
				'post_status'         => array( 'publish', 'private' ),
				'posts_per_page'      => 1,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			),
			Multilingual::query_args( $language )
		);

		$page_query = Multilingual::with_language( $language, static fn(): WP_Query => new WP_Query( $query_args ) );
		if ( ! $page_query instanceof WP_Query || empty( $page_query->posts ) || ! $page_query->post instanceof \WP_Post ) {
			return false;
		}

		global $wp_query, $wp_the_query, $post;
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Intentionally swaps the main query so templates match the selected 404 page.
		$wp_query     = $page_query;
		$wp_the_query = $page_query;
		$post         = $page_query->post;
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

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

		return $this->serving_custom_404 ? false : $redirect_url;
	}

	/**
	 * Check whether WordPress core would mark this request as a 404.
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
		if ( $query->is_author() && is_numeric( $author ) && (int) $author > 0 && is_user_member_of_blog( (int) $author ) ) {
			return false;
		}

		if ( ( $query->is_tag() || $query->is_category() || $query->is_tax() || $query->is_post_type_archive() ) && $query->get_queried_object() ) {
			return false;
		}

		return ! ( $query->is_home() || $query->is_search() || $query->is_feed() );
	}

	/**
	 * Check whether a query with posts should keep a 200 response.
	 *
	 * @param WP_Query $query WordPress main query object.
	 * @return bool
	 */
	private function query_has_found_content( WP_Query $query ): bool {
		$page = $query->get( 'page' );
		if ( $query->is_posts_page && ! empty( $page ) ) {
			return false;
		}

		if ( $query->is_singular() && $query->post instanceof \WP_Post && ! empty( $page ) ) {
			$next = '<!--nextpage-->';
			return str_contains( $query->post->post_content, $next )
			&& (int) trim( (string) $page, '/' ) <= ( substr_count( $query->post->post_content, $next ) + 1 );
		}

		return true;
	}

	/**
	 * Check whether a page ID can be rendered as the custom 404 response.
	 *
	 * @param int $page_id Page ID.
	 * @return bool
	 */
	private function is_valid_404_page( int $page_id ): bool {
		$page = get_post( $page_id );

		return $page instanceof \WP_Post && 'page' === $page->post_type && in_array( $page->post_status, array( 'publish', 'private' ), true );
	}
}
