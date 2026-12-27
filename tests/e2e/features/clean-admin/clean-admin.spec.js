/**
 * Clean Admin E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
} = require( '../helpers' );

test.describe( 'Clean Admin', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
	} );

	test( 'removes noisy admin UI', async ( { page, admin } ) => {
		await admin.visitAdminPage( 'index.php' );

		await expect( page.locator( '#menu-comments' ) ).toHaveCount( 0 );
		await expect( page.locator( '#dashboard_quick_press' ) ).toHaveCount(
			0
		);
		await expect( page.locator( '#dashboard_primary' ) ).toHaveCount( 0 );
		await expect( page.locator( '#contextual-help-link' ) ).toHaveCount(
			0
		);
		await expect( page.locator( '#collapse-menu' ) ).toBeHidden();
	} );
} );
