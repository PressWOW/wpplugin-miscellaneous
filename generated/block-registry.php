<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 * Source: block.json manifests
 * Regenerate with: scripts/generate-metadata-registries
 */

declare( strict_types=1 );

return array(
	'version'     => 1,
	'collections' => array(
		array(
			'path'     => 'features/latest-youtube-video/blocks',
			'manifest' => 'generated/block-metadata/features--latest-youtube-video--blocks.php',
			'blocks'   => array(
				array(
					'directory' => 'latest-youtube-video',
					'name'      => 'pwmisc/latest-youtube-video',
					'source'    => 'features/latest-youtube-video/blocks/latest-youtube-video/block.json',
					'feature'   => 'latest-youtube-video',
					'owners'    => array(
						'feature',
						'shared',
					),
				),
			),
		),
		array(
			'path'     => 'features/reusable-blocks/blocks',
			'manifest' => 'generated/block-metadata/features--reusable-blocks--blocks.php',
			'blocks'   => array(
				array(
					'directory' => 'reusable-block',
					'name'      => 'pwmisc/reusable-block',
					'source'    => 'features/reusable-blocks/blocks/reusable-block/block.json',
					'feature'   => 'reusable-blocks',
					'owners'    => array(
						'shared',
					),
				),
			),
		),
		array(
			'path'     => 'features/toc-exclude',
			'manifest' => 'generated/block-metadata/features--toc-exclude.php',
			'blocks'   => array(
				array(
					'directory' => 'toc-block',
					'name'      => 'core/table-of-contents',
					'source'    => 'features/toc-exclude/toc-block/block.json',
					'feature'   => 'toc-exclude',
					'owners'    => array(
						'feature',
					),
				),
			),
		),
	),
);
