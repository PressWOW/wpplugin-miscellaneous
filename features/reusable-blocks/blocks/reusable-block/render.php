<?php
/**
 * Server render for the pwmisc/reusable-block block.
 *
 * Delegates to the Renderer. A sole source Group or Columns remains the outer
 * container; every other non-empty source shape is wrapped in one Group.
 *
 * @package PressWOW\Miscellaneous\Features\ReusableBlocks
 *
 * @var array<string, mixed> $attributes Native block attributes.
 */

declare( strict_types=1 );

use PressWOW\Miscellaneous\Features\ReusableBlocks\Renderer;

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is rendered, already-escaped block HTML.
echo Renderer::render( $attributes );
