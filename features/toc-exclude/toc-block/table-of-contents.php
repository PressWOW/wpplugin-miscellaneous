<?php
/**
 * Table of Contents block render template.
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string   $content    Inner block content.
 * @var WP_Block $block      Block instance.
 *
 * @package PressWOW\Miscellaneous\Features\TocExclude
 */

declare( strict_types=1 );

use PressWOW\Miscellaneous\Features\TocExclude\Feature;

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with get_block_wrapper_attributes(), tag_escape(), esc_attr(), and esc_html().
echo Feature::render_toc( $attributes );
