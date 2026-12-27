/**
 * Group Alignment E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
} = require( '../helpers' );

test.describe( 'Group Alignment', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await requestUtils.deleteAllPosts();
	} );

	test( 'persists side-alignment width and renders the frontend style', async ( {
		page,
		admin,
		editor,
		requestUtils,
	} ) => {
		const post = await requestUtils.createPost( {
			title: 'PressWOW Group Alignment Browser Flow',
			status: 'draft',
		} );

		await admin.visitAdminPage( `post.php?post=${ post.id }&action=edit` );
		await editor.insertBlock( {
			name: 'core/group',
			attributes: { align: 'left', sideAlignWidth: 65 },
			innerBlocks: [
				{
					name: 'core/paragraph',
					attributes: { content: 'Aligned browser content.' },
				},
			],
		} );
		await page.evaluate( async () => {
			await window.wp.data.dispatch( 'core/editor' ).savePost();
		} );

		const published = await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/posts/${ post.id }`,
			data: { status: 'publish' },
		} );

		await page.goto( published.link );
		const group = page.locator( '.wp-block-group.alignleft' );

		await expect( group ).toBeVisible();
		await expect( group ).toHaveAttribute( 'style', /max-width:\s*65%/ );
	} );
} );
