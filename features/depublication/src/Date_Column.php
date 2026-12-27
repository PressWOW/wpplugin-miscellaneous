<?php
/**
 * Date Column class for displaying depublication status in post listings.
 *
 * @package PressWOW\Miscellaneous\Features\Depublication
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\Depublication;

use WP_Post;

/**
 * Handles the display of depublication date in the post date column.
 */
class Date_Column {

	/**
	 * Register hooks for the date column feature.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'post_date_column_status', array( $this, 'append_depublication_status' ), 10, 4 );
	}

	/**
	 * Append depublication status to the post date column.
	 *
	 * @param mixed $status      The status string.
	 * @param mixed $post        The post object.
	 * @param mixed $column_name The column name.
	 * @param mixed $mode        The mode (e.g., 'excerpt' or 'list').
	 *
	 * @return mixed The modified status string with depublication date appended.
	 */
	public function append_depublication_status( mixed $status, mixed $post, mixed $column_name = '', mixed $mode = '' ): mixed {
		unset( $column_name, $mode );

		if ( ! is_string( $status ) || ! $post instanceof WP_Post ) {
			return $status;
		}

		$depublication_date = Meta_Handler::get_depublication_date( $post->ID );

		if ( empty( $depublication_date ) ) {
			return $status;
		}

		// The stored date is in site-local time, so parse it in the WP timezone.
		$wp_timezone = wp_timezone();

		try {
			$date_object = new \DateTime( $depublication_date, $wp_timezone );
		} catch ( \Exception $e ) {
			return $status;
		}

		$timestamp      = $date_object->getTimestamp();
		$formatted_date = wp_date( get_option( 'date_format' ) . ' @ ' . get_option( 'time_format' ), $timestamp );
		$status        .= '<br /><abbr title="' . esc_attr( $formatted_date ) . '">' . esc_html( __( 'Depubl.:', 'presswow-miscellaneous' ) ) . ' ' . esc_html( $formatted_date ) . '</abbr>';

		return $status;
	}
}
