<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 * Source: block.json manifests under features/reusable-blocks/blocks
 * Regenerate with: scripts/generate-metadata-registries
 */

declare( strict_types=1 );

return array(
	'reusable-block' => array(
		'$schema'      => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion'   => 3,
		'name'         => 'pwmisc/reusable-block',
		'title'        => 'Reusable Block',
		'category'     => 'design',
		'icon'         => 'layout',
		'description'  => 'Embed a centrally-managed reusable block. It stays linked and updates everywhere when the source changes.',
		'keywords'     => array(
			'reusable',
			'synced',
			'global',
			'shared',
			'block',
		),
		'textdomain'   => 'presswow-miscellaneous',
		'editorScript' => 'file:../../build/editor/index.js',
		'editorStyle'  => array(
			'wp-block-group-editor',
			'wp-block-columns-editor',
			'file:../../assets/css/reusable-block-editor.css',
		),
		'render'       => 'file:./render.php',
		'supports'     => array(
			'__experimentalSettings' => true,
			'html'                   => false,
			'align'                  => array(
				'wide',
				'full',
			),
			'anchor'                 => true,
			'ariaLabel'              => true,
			'background'             => array(
				'backgroundImage'               => true,
				'backgroundSize'                => true,
				'__experimentalDefaultControls' => array(
					'backgroundImage' => true,
				),
			),
			'color'                  => array(
				'gradients'                     => true,
				'heading'                       => true,
				'button'                        => true,
				'link'                          => true,
				'__experimentalDefaultControls' => array(
					'background' => true,
					'text'       => true,
				),
			),
			'shadow'                 => true,
			'spacing'                => array(
				'margin'                        => array(
					'top',
					'bottom',
				),
				'padding'                       => true,
				'blockGap'                      => true,
				'__experimentalDefaultControls' => array(
					'padding'  => true,
					'blockGap' => true,
				),
			),
			'dimensions'             => array(
				'minHeight' => true,
			),
			'__experimentalBorder'   => array(
				'color'                         => true,
				'radius'                        => true,
				'style'                         => true,
				'width'                         => true,
				'__experimentalDefaultControls' => array(
					'color'  => true,
					'radius' => true,
					'style'  => true,
					'width'  => true,
				),
			),
			'position'               => array(
				'sticky' => true,
			),
			'typography'             => array(
				'fontSize'                      => true,
				'lineHeight'                    => true,
				'__experimentalFontFamily'      => true,
				'__experimentalFontWeight'      => true,
				'__experimentalFontStyle'       => true,
				'__experimentalTextTransform'   => true,
				'__experimentalTextDecoration'  => true,
				'__experimentalLetterSpacing'   => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true,
				),
			),
			'layout'                 => array(
				'allowSizingOnChildren' => true,
			),
			'customClassName'        => true,
			'className'              => true,
			'reusable'               => false,
			'multiple'               => true,
		),
		'attributes'   => array(
			'ref'             => array(
				'type' => 'number',
			),
			'overrides'       => array(
				'type'    => 'object',
				'default' => array(),
			),
			'tagName'         => array(
				'type'    => 'string',
				'enum'    => array(
					'div',
					'header',
					'main',
					'section',
					'article',
					'aside',
					'footer',
				),
				'default' => 'div',
				'role'    => 'local',
			),
			'align'           => array(
				'type' => 'string',
				'enum' => array(
					'wide',
					'full',
					'',
				),
				'role' => 'local',
			),
			'className'       => array(
				'type' => 'string',
				'role' => 'local',
			),
			'style'           => array(
				'type' => 'object',
				'role' => 'local',
			),
			'backgroundColor' => array(
				'type' => 'string',
				'role' => 'local',
			),
			'textColor'       => array(
				'type' => 'string',
				'role' => 'local',
			),
			'gradient'        => array(
				'type' => 'string',
				'role' => 'local',
			),
			'fontSize'        => array(
				'type' => 'string',
				'role' => 'local',
			),
			'fontFamily'      => array(
				'type' => 'string',
				'role' => 'local',
			),
			'borderColor'     => array(
				'type' => 'string',
				'role' => 'local',
			),
			'layout'          => array(
				'type' => 'object',
				'role' => 'local',
			),
			'ariaLabel'       => array(
				'type' => 'string',
				'role' => 'local',
			),
			'anchor'          => array(
				'type' => 'string',
				'role' => 'local',
			),
		),
	),
);
