<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 * Source: block.json manifests under features/toc-exclude
 * Regenerate with: scripts/generate-metadata-registries
 */

declare( strict_types=1 );

return array(
	'toc-block' => array(
		'$schema'     => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion'  => 3,
		'name'        => 'core/table-of-contents',
		'version'     => '1.0.0',
		'title'       => 'Table of Contents',
		'description' => 'Displays a table of contents from the headings in the post. Respects the Exclude from Table of Contents toggle on individual headings.',
		'category'    => 'layout',
		'icon'        => 'list-view',
		'keywords'    => array(
			'toc',
			'table of contents',
			'headings',
			'navigation',
		),
		'textdomain'  => 'presswow-miscellaneous',
		'render'      => 'file:./table-of-contents.php',
		'supports'    => array(
			'anchor'     => true,
			'html'       => false,
			'color'      => array(
				'text'       => true,
				'background' => true,
				'link'       => true,
			),
			'spacing'    => array(
				'padding' => true,
				'margin'  => true,
			),
			'typography' => array(
				'fontSize'   => true,
				'lineHeight' => true,
			),
		),
		'attributes'  => array(
			'ordered'  => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'maxLevel' => array(
				'type'    => 'number',
				'default' => 6,
			),
		),
	),
);
