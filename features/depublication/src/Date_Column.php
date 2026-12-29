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
	 * @return mixed
	 */
	public function append_depublication_status( mixed $status, mixed $post, mixed $column_name = '', mixed $mode = '' ): mixed {
		unset( $column_name, $mode );
		if ( ! is_string( $status ) || ! $post instanceof WP_Post ) {
			return $status;
		}

		$depublication_date = Meta_Handler::get_depublication_date( $post->ID );
		if ( '' === $depublication_date ) {
			return $status;
		}

		$date_object = date_create_immutable( $depublication_date, wp_timezone() );
		if ( false === $date_object ) {
			return $status;
		}

		$formatted_date = (string) wp_date(
			get_option( 'date_format' ) . ' @ ' . get_option( 'time_format' ),
			$date_object->getTimestamp()
		);

		return $status . '<br /><abbr title="' . esc_attr( $formatted_date ) . '">' . esc_html__( 'Depubl.:', 'presswow-miscellaneous' ) . ' ' . esc_html( $formatted_date ) . '</abbr>';
	}
}
