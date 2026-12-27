const path = require( 'path' );
const { jest: jestRuntime } = require( '@jest/globals' );

function loadPluginScript( relativePath ) {
	const fullPath = path.resolve( __dirname, '../..', relativePath );
	jestRuntime.resetModules();
	require( fullPath );
}

function flushPromises() {
	return Promise.resolve().then( () => Promise.resolve() );
}

module.exports = {
	flushPromises,
	loadPluginScript,
};
