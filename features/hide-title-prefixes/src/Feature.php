<?php
/**
 * Hide Title Prefixes feature.
 *
 * Removes WordPress's frontend Private: and Protected: title prefixes.
 *
 * @package PressWOW\Miscellaneous\Features\HideTitlePrefixes
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\HideTitlePrefixes;

use PressWOW\Miscellaneous\Contracts\Feature_Interface;

/**
 * Hide Title Prefixes feature implementation.
 */
class Feature implements Feature_Interface {

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'private_title_format', array( $this, 'remove_title_prefix_format' ) );
		add_filter( 'protected_title_format', array( $this, 'remove_title_prefix_format' ) );
	}

	/**
	 * Return the plain title format expected by get_the_title().
	 *
	 * @param mixed $format Existing title format.
	 * @return string Plain sprintf title format.
	 */
	public function remove_title_prefix_format( mixed $format = '' ): string {
		unset( $format );
		return '%s';
	}
}
