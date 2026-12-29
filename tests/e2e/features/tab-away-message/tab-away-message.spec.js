/**
 * Tab Away Message E2E tests.
 *
 * @package
 */

const {
	activateMiscellaneous,
	expect,
	resetMiscellaneousState,
	setFeatureSettings,
	test,
} = require( '../helpers' );

test.describe( 'Tab Away Message', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		await resetMiscellaneousState( requestUtils, {
			delete_post_types: [ 'post' ],
		} );
	} );

	test( 'changes and restores the tab title using saved settings', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		await setFeatureSettings(
			page,
			admin,
			'tab-away-message',
			'Tab Away Message',
			async () => {
				await page
					.locator( '#pwmisc_tab_away_text' )
					.fill( 'Come back to {{site_title}}' );
				await page.locator( '#pwmisc_tab_away_timer' ).fill( '1' );
			}
		);

		const post = await requestUtils.createPost( {
			title: 'PressWOW Tab Away Browser Flow',
			status: 'publish',
		} );
		await page.goto( post.link );
		const originalTitle = await page.title();

		await page.evaluate( () => {
			Object.defineProperty( document, 'hidden', {
				value: true,
				configurable: true,
			} );
			document.dispatchEvent( new Event( 'visibilitychange' ) );
		} );
		await expect.poll( () => page.title() ).toContain( 'Come back to' );

		await page.evaluate( () => {
			Object.defineProperty( document, 'hidden', {
				value: false,
				configurable: true,
			} );
			document.dispatchEvent( new Event( 'visibilitychange' ) );
		} );
		await expect.poll( () => page.title() ).toBe( originalTitle );
	} );
} );
