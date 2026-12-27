const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const path = require( 'path' );

module.exports = {
	...defaultConfig,
	entry: {
		'features/group-alignment/build/editor/index':
			'./features/group-alignment/src/js/editor/index.js',
		'features/depublication/build/editor/index':
			'./features/depublication/src/js/editor/index.js',
		'features/popup/build/editor/index':
			'./features/popup/src/js/editor/index.js',
		'features/toc-exclude/build/editor/index':
			'./features/toc-exclude/src/js/editor/index.js',
		'features/latest-youtube-video/build/editor/index':
			'./features/latest-youtube-video/src/js/editor/index.js',
		'features/reusable-blocks/build/editor/index':
			'./features/reusable-blocks/src/js/editor/index.js',
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname ),
		clean: false,
	},
};
