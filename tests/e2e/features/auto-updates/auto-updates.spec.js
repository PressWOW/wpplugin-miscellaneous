/**
 * Auto Updates E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
	setFeatureSettings,
} = require( '../helpers' );

test.describe( 'Auto Updates', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
	} );

	test( 'saves settings and exposes the run-now action', async ( {
		page,
		admin,
	} ) => {
		await setFeatureSettings(
			page,
			admin,
			'auto-updates',
			'Auto Updates',
			async () => {
				await page
					.locator( '#pwmisc_auto_updates_daily_time' )
					.fill( '04:30' );
				await page
					.locator( '#pwmisc_auto_updates_core_major_delay' )
					.fill( '3' );
				await page
					.locator( '#pwmisc_auto_updates_plugin_delay' )
					.fill( '2' );
			}
		);

		await expect(
			page.locator( '#pwmisc_auto_updates_daily_time' )
		).toHaveValue( '04:30' );
		await expect(
			page.locator( '#pwmisc_auto_updates_core_major_delay' )
		).toHaveValue( '3' );
		await expect(
			page.getByRole( 'link', { name: 'Run Updates Now' } )
		).toBeVisible();
	} );
} );
