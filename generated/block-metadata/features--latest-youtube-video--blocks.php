<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 * Source: block.json manifests under features/latest-youtube-video/blocks
 * Regenerate with: scripts/generate-metadata-registries
 */

declare( strict_types=1 );

return array(
	'latest-youtube-video' => array(
		'$schema'      => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion'   => 3,
		'name'         => 'pwmisc/latest-youtube-video',
		'title'        => 'Latest YouTube Video',
		'description'  => 'Displays the most recent video from a YouTube channel.',
		'category'     => 'embed',
		'icon'         => 'video-alt3',
		'keywords'     => array(
			'youtube',
			'video',
			'channel',
			'latest',
			'embed',
		),
		'textdomain'   => 'presswow-miscellaneous',
		'editorScript' => 'file:../../build/editor/index.js',
		'render'       => 'file:./latest-youtube-video.php',
		'attributes'   => array(
			'channelId'       => array(
				'type'    => 'string',
				'default' => '',
			),
			'caption'         => array(
				'type'    => 'string',
				'default' => '',
			),
			'allowResponsive' => array(
				'type'    => 'boolean',
				'default' => true,
			),
		),
		'supports'     => array(
			'align'   => true,
			'html'    => false,
			'spacing' => array(
				'margin' => true,
			),
		),
	),
);
