<?php
/**
 * REST controller for listing reusable blocks in the editor.
 *
 * Exposes GET /pwmisc/v1/reusable-blocks?post=<id>, returning published
 * reusable blocks optionally filtered to the host post or request language.
 *
 * @package PressWOW\Miscellaneous\Features\ReusableBlocks\Rest
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\ReusableBlocks\Rest;

use PressWOW\Miscellaneous\Features\ReusableBlocks\Feature;
use PressWOW\Miscellaneous\Services\Multilingual;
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
		$post_id  = (int) $request->get_param( 'post' );
		$language = '';
		if ( $post_id > 0 ) {
			$post_lang = Multilingual::post_language( $post_id );
			$language  = '' !== $post_lang ? $post_lang : Multilingual::current_language();
		}
		$base_args = array_merge(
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
			Multilingual::query_args( $language )
		);
		$charset   = get_bloginfo( 'charset' );
		$items     = array();
		$paged     = 1;

		do {
			$batch       = get_posts( array_merge( $base_args, array( 'paged' => $paged ) ) );
			$batch_count = count( $batch );
			foreach ( $batch as $post ) {
				$title = get_the_title( $post );
				if ( '' === trim( $title ) ) {
					/* translators: %d: reusable block post ID. */
					$title = sprintf( __( '(no title) #%d', 'presswow-miscellaneous' ), $post->ID );
				}
				$items[] = array(
					'id'    => (int) $post->ID,
					'title' => html_entity_decode( $title, ENT_QUOTES, $charset ),
				);
			}
			++$paged;
		} while ( self::QUERY_BATCH_SIZE === $batch_count );

		return new WP_REST_Response( $items, 200 );
	}
}
