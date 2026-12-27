const fs = require( 'fs' );
const path = require( 'path' );

const pluginRoot = path.resolve( __dirname, '../..' );

describe( 'browser asset loading policy', () => {
	it.each( [
		'src/Admin/Feature_List_Page.php',
		'features/admin-overflow-menu/src/Feature.php',
		'features/page-ordering/src/Feature.php',
		'features/tab-away-message/src/Feature.php',
	] )( 'declares dependency-aware defer in %s', ( relativePath ) => {
		const source = fs.readFileSync(
			path.join( pluginRoot, relativePath ),
			'utf8'
		);

		expect( source ).toMatch( /'strategy'\s*=>\s*'defer'/ );
	} );
} );
