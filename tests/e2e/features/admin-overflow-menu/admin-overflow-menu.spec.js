/**
 * Admin Overflow Menu E2E tests.
 *
 * @package
 */

const {
	activateMiscellaneous,
	expect,
	openFeatureSettings,
	resetMiscellaneousState,
	test,
} = require( '../helpers' );

test.describe( 'Admin Overflow Menu', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		await resetMiscellaneousState( requestUtils );
	} );

	test( 'moves selected admin menu items behind the overflow toggle', async ( {
		page,
		admin,
	} ) => {
		await openFeatureSettings(
			page,
			admin,
			'admin-overflow-menu',
			'Admin Overflow Menu'
		);
		await page
			.locator(
				'input[name="settings[pwmisc_admin_overflow_menu_items][]"][value="plugins.php"]'
			)
			.check();
		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await expect( page ).toHaveURL( /pwmisc_saved=1/ );

		await admin.visitAdminPage( 'index.php' );

		const pluginsMenu = page.locator( '#menu-plugins' );
		const pluginsDisplay = () =>
			pluginsMenu.evaluate(
				( element ) => window.getComputedStyle( element ).display
			);
		const moreButton = page
			.locator( '#pwmisc-overflow-toggle' )
			.getByRole( 'button', { name: 'More…' } );

		await expect( moreButton ).toBeVisible();
		await expect.poll( pluginsDisplay ).toBe( 'none' );

		await moreButton.click();
		await expect.poll( pluginsDisplay ).not.toBe( 'none' );
	} );
} );
