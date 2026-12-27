/**
 * Custom 404 Page E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
	setFeatureSettings,
} = require( '../helpers' );

test.describe( 'Custom 404 Page', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await requestUtils.deleteAllPages();
	} );

	test( 'serves the selected page at the missing URL with a 404 status', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		await requestUtils.createPage( {
			title: 'PressWOW Browser 404 Page',
			status: 'publish',
			content: '<p>Browser 404 marker.</p>',
		} );

		await setFeatureSettings(
			page,
			admin,
			'custom-404-page',
			'Custom 404 Page',
			async () => {
				const search = page.locator(
					'#pwmisc_custom_404_page_id_search'
				);
				await search.fill( 'Browser 404' );
				await page
					.getByRole( 'option', {
						name: /PressWOW Browser 404 Page/,
					} )
					.click();
			}
		);

		const response = await page.goto( '/pwmisc-e2e-missing-page/' );

		expect( response.status() ).toBe( 404 );
		await expect( page.locator( 'body' ) ).toContainText(
			'Browser 404 marker'
		);
		await expect( page ).toHaveURL( /\/pwmisc-e2e-missing-page\/$/ );
	} );
} );
