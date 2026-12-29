<?php
/**
 * Page Ordering feature.
 *
 * Drag-and-drop and button ordering for pages and post types with page-attributes.
 *
 * @package PressWOW\Miscellaneous\Features\PageOrdering
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\PageOrdering;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;
use stdClass;
use WP_Query;

/**
 * Page Ordering feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Number of sibling posts reordered per AJAX batch.
	 */
	private const BATCH_LIMIT = 50;

	/**
	 * Register WordPress hooks (admin-only feature).
	 *
	 * @return void
	 */
	public function register_hooks(): void {}

	/**
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		add_action( 'load-edit.php', array( $this, 'load_edit_screen' ) );
		add_action( 'wp_ajax_pwmisc_page_ordering', array( $this, 'ajax_page_ordering' ) );
	}

	/**
	 * Set up the edit screen for sortable post types.
	 *
	 * @return void
	 */
	public function load_edit_screen(): void {
		$screen = get_current_screen();
		if ( null === $screen || ! $this->is_post_type_sortable( $screen->post_type ) || ! $this->check_edit_others_caps( $screen->post_type ) ) {
			return;
		}

		add_filter( 'views_' . $screen->id, array( $this, 'sort_by_order_link' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_query' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'conditionally_load_assets' ) );
	}

	/**
	 * Check if a post type supports ordering.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	private function is_post_type_sortable( string $post_type ): bool {
		return post_type_supports( $post_type, 'page-attributes' ) || is_post_type_hierarchical( $post_type );
	}

	/**
	 * Check if the current user can edit others' posts for this post type.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	private function check_edit_others_caps( string $post_type ): bool {
		$post_type_object = get_post_type_object( $post_type );
		$edit_others_cap  = $post_type_object ? $post_type_object->cap->edit_others_posts : 'edit_others_' . $post_type . 's';

		return current_user_can( $edit_others_cap );
	}

	/**
	 * Add "Sort by Order" link to the list table views.
	 *
	 * @param mixed $views Available list table views.
	 * @return mixed
	 */
	public function sort_by_order_link( mixed $views ): mixed {
		if ( ! is_array( $views ) ) {
			return $views;
		}

		$class        = 'menu_order title' === get_query_var( 'orderby' ) ? 'current' : '';
		$query_string = remove_query_arg( array( 'orderby', 'order' ) );
		$post_type    = get_post_type();

		if ( ! is_string( $post_type ) || ! is_post_type_hierarchical( $post_type ) ) {
			$query_string = add_query_arg(
				array(
					'orderby' => 'menu_order title',
					'order'   => 'asc',
					'id'      => 'pwmisc-page-ordering',
				),
				$query_string
			);
		}

		$views['byorder'] = sprintf(
			'<a href="%s" class="%s">%s</a>',
			esc_url( $query_string ),
			$class,
			esc_html__( 'Sort by Order', 'presswow-miscellaneous' )
		);

		return $views;
	}

	/**
	 * Show all posts when viewing the sort-by-order view (disables pagination).
	 *
	 * @param mixed $query The WP_Query instance.
	 * @return void
	 */
	public function filter_query( mixed $query ): void {
		if ( ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_id = $_GET['id'] ?? '';
		if ( is_string( $raw_id ) && 'pwmisc-page-ordering' === sanitize_key( wp_unslash( $raw_id ) ) ) {
			$query->set( 'posts_per_page', -1 );
		}
	}

	/**
	 * Load JS/CSS only when the list is sorted by menu_order.
	 *
	 * @return void
	 */
	public function conditionally_load_assets(): void {
		$orderby       = get_query_var( 'orderby' );
		$is_menu_order = ( is_string( $orderby ) && str_starts_with( $orderby, 'menu_order' ) )
		|| ( is_array( $orderby ) && 'ASC' === ( $orderby['menu_order'] ?? '' ) );

		if ( ! $is_menu_order ) {
			return;
		}

		$feature_url = PWMISC_URL . 'features/page-ordering/';

		wp_enqueue_script(
			'pwmisc-page-ordering',
			$feature_url . 'assets/js/page-ordering.js',
			array(),
			PWMISC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'pwmisc-page-ordering',
			'pwmisc_page_ordering_data',
			array(
				'_wpnonce' => wp_create_nonce( 'pwmisc-page-ordering-nonce' ),
				'strings'  => array(
					/* translators: %s: Post title. */
					'moveTop'    => __( 'Move %s to top', 'presswow-miscellaneous' ),
					/* translators: %s: Post title. */
					'moveUp'     => __( 'Move %s up', 'presswow-miscellaneous' ),
					/* translators: %s: Post title. */
					'moveDown'   => __( 'Move %s down', 'presswow-miscellaneous' ),
					/* translators: %s: Post title. */
					'moveBottom' => __( 'Move %s to bottom', 'presswow-miscellaneous' ),
					'error'      => __( 'The new order could not be saved. Please try again.', 'presswow-miscellaneous' ),
					'dismiss'    => __( 'Dismiss this notice.', 'presswow-miscellaneous' ),
				),
			)
		);

		wp_enqueue_style(
			'pwmisc-page-ordering',
			$feature_url . 'assets/css/page-ordering.css',
			array( 'wp-theme' ),
			PWMISC_VERSION
		);
	}

	/**
	 * AJAX handler for page ordering.
	 *
	 * @return void
	 */
	public function ajax_page_ordering(): void {
		if ( empty( $_POST['id'] ) || ! is_scalar( $_POST['id'] ) || ( ! isset( $_POST['previd'] ) && ! isset( $_POST['nextid'] ) ) ) {
			wp_die( '-1' );
		}

		$raw_nonce = $_POST['_wpnonce'] ?? '';
		$nonce     = is_string( $raw_nonce ) ? sanitize_key( wp_unslash( $raw_nonce ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'pwmisc-page-ordering-nonce' ) ) {
			wp_die( '-1' );
		}

		$post_id      = (int) $_POST['id'];
		$previd       = empty( $_POST['previd'] ) || ! is_scalar( $_POST['previd'] ) ? false : (int) $_POST['previd'];
		$nextid       = empty( $_POST['nextid'] ) || ! is_scalar( $_POST['nextid'] ) ? false : (int) $_POST['nextid'];
		$start        = empty( $_POST['start'] ) || ! is_scalar( $_POST['start'] ) ? 1 : (int) $_POST['start'];
		$raw_excluded = $_POST['excluded'] ?? '';
		$decoded      = is_string( $raw_excluded ) && '' !== $raw_excluded
		? json_decode( sanitize_text_field( wp_unslash( $raw_excluded ) ) )
		: array( $post_id );
		$excluded     = array_values( array_filter( array_map( 'intval', is_array( $decoded ) ? $decoded : array() ) ) );

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || ! $this->check_edit_others_caps( $post->post_type ) ) {
			wp_die( '-1' );
		}

		$result = $this->page_ordering( $post, $previd, $nextid, $start, $excluded );

		// The 'children' string must be sent bare so JS triggers a hierarchy reload.
		if ( 'children' === $result ) {
			wp_die( 'children' );
		}

		wp_die( wp_json_encode( $result ) );
	}

	/**
	 * Core page ordering algorithm.
	 *
	 * @param \WP_Post   $post     The post being moved.
	 * @param int|false  $previd   ID of the post visually above, or false.
	 * @param int|false  $nextid   ID of the post visually below, or false.
	 * @param int        $start    Starting menu_order value.
	 * @param array<int> $excluded Post IDs already processed.
	 * @return stdClass|string Result object or 'children'.
	 */
	private function page_ordering( \WP_Post $post, int|false $previd, int|false $nextid, int $start, array $excluded ): stdClass|string {
		global $wpdb;

		$new_pos     = array();
		$return_data = new stdClass();
		$updated_ids = array();

		$parent_id        = $post->post_parent;
		$next_post_parent = $nextid ? wp_get_post_parent_id( $nextid ) : false;
		if ( $previd === $next_post_parent ) {
			$parent_id = $next_post_parent;
		} elseif ( $next_post_parent !== $parent_id ) {
			$prev_post_parent = $previd ? wp_get_post_parent_id( $previd ) : false;
			if ( $prev_post_parent !== $parent_id ) {
				$parent_id = false !== $prev_post_parent ? $prev_post_parent : $next_post_parent;
			}
		}

		if ( $next_post_parent !== $parent_id ) {
			$nextid = false;
		}

		$post_stati = get_post_stati( array( 'show_in_admin_all_list' => true ) );
		$siblings   = new WP_Query(
			array(
				'depth'                  => 1,
				'posts_per_page'         => self::BATCH_LIMIT,
				'post_type'              => $post->post_type,
				'post_status'            => $post_stati,
				'post_parent'            => $parent_id,
				'post__not_in'           => $excluded, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
				'orderby'                => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
				'suppress_filters'       => true,
				'ignore_sticky_posts'    => true,
			)
		);

		$place_moved_post = static function () use ( $wpdb, $post, $parent_id, &$start, &$updated_ids, &$new_pos ): void {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct update avoids post revisions during batch reordering.
			$wpdb->update(
				$wpdb->posts,
				array(
					'menu_order'  => $start,
					'post_parent' => $parent_id,
				),
				array( 'ID' => $post->ID ),
				array( '%d', '%d' ),
				array( '%d' )
			);
			$updated_ids[] = $post->ID;
			clean_post_cache( $post->ID );
			$new_pos[ $post->ID ] = array(
				'menu_order'  => $start,
				'post_parent' => $parent_id,
				'depth'       => count( get_post_ancestors( $post->ID ) ),
			);
			++$start;
		};

		foreach ( $siblings->posts as $sibling ) {
			if ( ! $sibling instanceof \WP_Post || $sibling->ID === $post->ID ) {
				continue;
			}

			if ( $nextid === $sibling->ID ) {
				$place_moved_post();
			}

			if ( isset( $new_pos[ $post->ID ] ) && $sibling->menu_order >= $start ) {
				$return_data->next = false;
				break;
			}

			if ( $sibling->menu_order !== $start ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct update avoids post revisions during batch reordering.
				$wpdb->update(
					$wpdb->posts,
					array( 'menu_order' => $start ),
					array( 'ID' => $sibling->ID ),
					array( '%d' ),
					array( '%d' )
				);
				$updated_ids[] = $sibling->ID;
			}
			$new_pos[ $sibling->ID ] = $start;
			++$start;

			if ( ! $nextid && $previd === $sibling->ID ) {
				$place_moved_post();
			}
		}

		foreach ( array_unique( $updated_ids ) as $updated_id ) {
			clean_post_cache( $updated_id );
		}

		$return_data->next = ! isset( $return_data->next ) && $siblings->max_num_pages > 1
		? array(
			'id'       => $post->ID,
			'previd'   => $previd,
			'nextid'   => $nextid,
			'start'    => $start,
			'excluded' => array_merge( array_keys( $new_pos ), $excluded ),
		)
		: false;

		if ( ! $return_data->next ) {
			$children = new WP_Query(
				array(
					'posts_per_page'         => 1,
					'post_type'              => $post->post_type,
					'post_status'            => $post_stati,
					'post_parent'            => $post->ID,
					'fields'                 => 'ids',
					'update_post_term_cache' => false,
					'update_post_meta_cache' => false,
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => true,
				)
			);
			if ( $children->have_posts() ) {
				return 'children';
			}
		}

		$return_data->new_pos = $new_pos;

		return $return_data;
	}
}
