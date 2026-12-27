/**
 * Popup E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
} = require( '../helpers' );

test.describe( 'Popup', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await requestUtils.deleteAllPosts();
	} );

	test( 'opens and closes a frontend popup, then respects once-ever frequency', async ( {
		page,
		requestUtils,
	} ) => {
		const popup = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pwmisc_popup',
			data: {
				title: 'PressWOW Browser Popup',
				status: 'publish',
				content: '<p>Browser popup body.</p>',
				meta: {
					_pwmisc_popup_triggers: [ 'time_delay' ],
					_pwmisc_popup_time_delay: 0,
					_pwmisc_popup_show_on: 'all_pages',
					_pwmisc_popup_frequency: 'once_ever',
				},
			},
		} );
		const pagePost = await requestUtils.createPost( {
			title: 'PressWOW Popup Landing',
			status: 'publish',
			content: '<p>Popup landing.</p>',
		} );

		await page.goto( pagePost.link );
		const renderedPopup = page.locator(
			`.pwmisc-popup[data-popup-id="${ popup.id }"]`
		);

		await expect( renderedPopup ).toHaveClass( /pwmisc-popup--active/ );
		await renderedPopup
			.getByRole( 'button', { name: 'Close popup' } )
			.click();
		await expect( renderedPopup ).not.toHaveClass( /pwmisc-popup--active/ );

		await page.reload();
		await expect(
			page.locator( `.pwmisc-popup[data-popup-id="${ popup.id }"]` )
		).toHaveCount( 0 );
	} );
} );
