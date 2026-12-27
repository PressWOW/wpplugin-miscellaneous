/**
 * Hide Title Prefixes E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
} = require( '../helpers' );

test.describe( 'Hide Title Prefixes', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await requestUtils.deleteAllPosts();
	} );

	test( 'removes private and protected title prefixes on the frontend', async ( {
		page,
		requestUtils,
	} ) => {
		const privatePost = await requestUtils.createPost( {
			title: 'PressWOW Private Prefix',
			status: 'private',
		} );
		const protectedPost = await requestUtils.createPost( {
			title: 'PressWOW Protected Prefix',
			status: 'publish',
			password: 'e2e',
		} );

		await page.goto( `/?p=${ privatePost.id }` );
		await expect( page.locator( 'h1' ).first() ).toHaveText(
			'PressWOW Private Prefix'
		);

		await page.goto( `/?p=${ protectedPost.id }` );
		await expect( page.locator( 'h1' ).first() ).toHaveText(
			'PressWOW Protected Prefix'
		);
	} );
} );
