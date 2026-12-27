<?php
/**
 * Shared reflection helpers for focused integration tests.
 *
 * @package PressWOW\Miscellaneous\Tests
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Support;

trait Invokes_Private_Methods {
	/**
	 * Invoke a non-public method.
	 *
	 * @param object        $object Object under test.
	 * @param string        $method Method name.
	 * @param array<int,mixed> $args Arguments.
	 * @return mixed
	 */
	private function invoke_private( object $object, string $method, array $args = array() ): mixed {
		$reflection = new \ReflectionMethod( $object, $method );

		return $reflection->invokeArgs( $object, $args );
	}
}
