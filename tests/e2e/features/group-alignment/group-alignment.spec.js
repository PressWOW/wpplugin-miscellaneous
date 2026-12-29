/**
 * Group Alignment E2E tests.
 *
 * @package
 */

const {
	activateMiscellaneous,
	expect,
	resetMiscellaneousState,
	savePost,
	test,
} = require( '../helpers' );

test.describe( 'Group Alignment', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		await resetMiscellaneousState( requestUtils, {
			delete_post_types: [ 'post' ],
		} );
	} );

	test( 'persists side-alignment width in the editor and renders the frontend style', async ( {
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
		await editor.openDocumentSettingsSidebar();
		await expect(
			page.getByRole( 'slider', { name: 'Width' } )
		).toBeVisible();

		await savePost( page );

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
