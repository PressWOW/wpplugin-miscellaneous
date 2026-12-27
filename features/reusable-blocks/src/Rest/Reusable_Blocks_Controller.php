<?php
/**
 * REST controller for listing reusable blocks in the editor.
 *
 * Exposes GET /pwmisc/v1/reusable-blocks?post=<id>, returning published
 * reusable blocks. When a multilingual provider is active and the given post
 * or current request resolves to a language, the list is filtered to that
 * language so the editor only offers same-language sources. Language
 * resolution happens server-side to avoid fragile language detection in the
 * block editor JavaScript.
 *
 * @package PressWOW\Miscellaneous\Features\ReusableBlocks\Rest
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\ReusableBlocks\Rest;

use PressWOW\Miscellaneous\Features\ReusableBlocks\Feature;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Registers and handles the reusable-blocks listing endpoint.
 */
final class Reusable_Blocks_Controller {

	/**
	 * Maximum published blocks fetched per paginated query.
	 */
	private const QUERY_BATCH_SIZE = 100;

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			Feature::REST_NAMESPACE,
			'/reusable-blocks',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_items' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'post' => array(
						'type'              => 'integer',
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Permission check: only users who can edit posts may list reusable blocks.
	 *
	 * @return bool
	 */
	public function check_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Return published reusable blocks, optionally filtered by language.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function get_items( WP_REST_Request $request ): WP_REST_Response {
		$base_query_args = array_merge(
			array(
				'post_type'        => Feature::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => self::QUERY_BATCH_SIZE,
				'orderby'          => array(
					'title' => 'ASC',
					'ID'    => 'ASC',
				),
				'no_found_rows'    => true,
				'suppress_filters' => false,
			),
			$this->get_language_query_args( (int) $request->get_param( 'post' ) )
		);

		$posts = $this->fetch_published_blocks( $base_query_args );

		$items = array();

		foreach ( $posts as $post ) {
			$title = get_the_title( $post );

			if ( '' === trim( $title ) ) {
				/* translators: %d: reusable block post ID. */
				$title = sprintf( __( '(no title) #%d', 'presswow-miscellaneous' ), $post->ID );
			}

			$items[] = array(
				'id'    => (int) $post->ID,
				'title' => html_entity_decode( $title, ENT_QUOTES, get_bloginfo( 'charset' ) ),
			);
		}

		return new WP_REST_Response( $items, 200 );
	}

	/**
	 * Fetch published reusable blocks in bounded batches.
	 *
	 * @param array<string, mixed> $base_query_args Base get_posts arguments.
	 * @param int                  $batch_size      Maximum posts fetched per query batch.
	 * @return array<int, \WP_Post>
	 */
	private function fetch_published_blocks( array $base_query_args, int $batch_size = self::QUERY_BATCH_SIZE ): array {
		$posts = array();
		$paged = 1;

		do {
			$query_args                   = $base_query_args;
			$query_args['posts_per_page'] = $batch_size;
			$query_args['paged']          = $paged;

			$batch       = get_posts( $query_args );
			$batch_count = count( $batch );
			if ( 0 === $batch_count ) {
				break;
			}

			foreach ( $batch as $post ) {
				$posts[] = $post;
			}

			++$paged;
		} while ( $batch_count === $batch_size );

		return $posts;
	}

	/**
	 * Resolve provider query arguments for an editing-context post.
	 *
	 * @param int $post_id Post ID providing the editing context.
	 * @return array{language?: string, lang?: string} Provider-specific query arguments.
	 */
	private function get_language_query_args( int $post_id ): array {
		if ( $post_id <= 0 ) {
			return array();
		}

		if ( function_exists( 'pwmlang_get_post_language' ) ) {
			$language = pwmlang_get_post_language( $post_id );
			if ( '' === $language && function_exists( 'pwmlang_get_current_language' ) ) {
				$language = pwmlang_get_current_language();
			}

			return '' !== $language
			? array(
				'language' => $language,
				'lang'     => '',
			)
			: array( 'lang' => '' );
		}

		if ( ! function_exists( 'pll_get_post_language' ) ) {
			return array();
		}

		$language = pll_get_post_language( $post_id, 'slug' );

		return is_string( $language ) && '' !== $language ? array( 'lang' => $language ) : array();
	}
}
