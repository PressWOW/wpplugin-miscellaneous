/**
 * SVG Upload E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
	uploadSvgFixture,
} = require( '../helpers' );

test.describe( 'SVG Upload', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await requestUtils.deleteAllMedia();
	} );

	test( 'uploads an SVG through WordPress and displays media-library metadata', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const media = await uploadSvgFixture( requestUtils );

		await admin.visitAdminPage( `post.php?post=${ media.id }&action=edit` );

		await expect(
			page.getByRole( 'textbox', { name: 'Add title' } )
		).toHaveValue( 'pwmisc-e2e-safe' );
		await expect(
			page.locator( 'img[src$=".svg"]' ).first()
		).toBeVisible();

		const response = await requestUtils.rest( {
			path: `/wp/v2/media/${ media.id }`,
			params: { context: 'edit' },
		} );

		expect( response.mime_type ).toBe( 'image/svg+xml' );
		expect( response.media_details.width ).toBe( 120 );
		expect( response.media_details.height ).toBe( 80 );
	} );
} );
