/**
 * SVG Upload E2E tests.
 *
 * @package
 */

const {
	SVG_FIXTURE,
	SVG_INVALID_FIXTURE,
	SVG_XSS_FIXTURE,
	activateMiscellaneous,
	expect,
	resetMiscellaneousState,
	test,
} = require( '../helpers' );

test.describe( 'SVG Upload', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		await resetMiscellaneousState( requestUtils, {
			delete_post_types: [ 'attachment' ],
		} );
	} );

	test( 'uploads a safe SVG and displays media-library metadata', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const media = await requestUtils.uploadMedia( SVG_FIXTURE );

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

	test( 'strips script and event handlers from uploaded SVGs and rejects malformed SVGs', async ( {
		request,
		requestUtils,
	} ) => {
		const sanitized = await requestUtils.uploadMedia( SVG_XSS_FIXTURE );
		expect( sanitized.mime_type ).toBe( 'image/svg+xml' );

		const fetched = await request.get( sanitized.source_url );
		expect( fetched.status() ).toBe( 200 );
		const body = await fetched.text();
		expect( body ).toContain( '<rect' );
		expect( body.toLowerCase() ).not.toContain( '<script' );
		expect( body.toLowerCase() ).not.toContain( 'onclick=' );
		expect( body.toLowerCase() ).not.toContain( 'evil.example' );

		const beforeCount = (
			await requestUtils.rest( { path: '/wp/v2/media?per_page=100' } )
		).length;
		await expect(
			requestUtils.uploadMedia( SVG_INVALID_FIXTURE )
		).rejects.toMatchObject( {
			message: /not a valid SVG/i,
		} );
		const afterCount = (
			await requestUtils.rest( { path: '/wp/v2/media?per_page=100' } )
		).length;
		expect( afterCount ).toBe( beforeCount );
	} );
} );
