<?php
/**
 * Helpers for asserting wp_die() branches without terminating PHPUnit.
 *
 * @package PressWOW\Miscellaneous\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Support;

/**
 * Exception carrying the wp_die() payload.
 */
final class Wp_Die_Exception extends \RuntimeException {
	/**
	 * Raw wp_die() message.
	 *
	 * @var mixed
	 */
	public mixed $raw_message;

	/**
	 * Raw wp_die() title.
	 */
	public string $title;

	/**
	 * Raw wp_die() arguments.
	 *
	 * @var array<string,mixed>
	 */
	public array $args;

	/**
	 * Constructor.
	 *
	 * @param mixed               $message Raw wp_die() message.
	 * @param string              $title   Raw wp_die() title.
	 * @param array<string,mixed> $args    Raw wp_die() arguments.
	 */
	public function __construct( mixed $message, string $title, array $args ) {
		$this->raw_message = $message;
		$this->title       = $title;
		$this->args        = $args;

		parent::__construct( wp_strip_all_tags( (string) $message ) );
	}
}

/**
 * Captures non-Ajax wp_die() calls as exceptions.
 */
trait Traps_Wp_Die {
	/**
	 * Run a callback and return the captured wp_die() exception.
	 *
	 * @param callable $callback Callback expected to call wp_die().
	 * @return Wp_Die_Exception
	 */
	private function capture_wp_die( callable $callback ): Wp_Die_Exception {
		$handler_filter = static function (): callable {
			return static function ( mixed $message = '', string $title = '', array $args = array() ): void {
				throw new Wp_Die_Exception( $message, $title, $args );
			};
		};

		add_filter( 'wp_die_handler', $handler_filter );

		try {
			$callback();
			$this->fail( 'Expected wp_die() to be called.' );
		} catch ( Wp_Die_Exception $exception ) {
			return $exception;
		} finally {
			remove_filter( 'wp_die_handler', $handler_filter );
		}
	}
}
