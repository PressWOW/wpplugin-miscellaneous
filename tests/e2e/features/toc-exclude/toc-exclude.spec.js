/**
 * TOC Exclude E2E tests.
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

async function openBlockSettingsSidebar( page, editor ) {
	await editor.openDocumentSettingsSidebar();

	const settingsRegion = page.getByRole( 'region', {
		name: 'Editor settings',
	} );
	const blockTab = settingsRegion.getByRole( 'tab', { name: 'Block' } );
	if ( await blockTab.isVisible().catch( () => false ) ) {
		await blockTab.click();
	}
}

test.describe( 'TOC Exclude', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		await resetMiscellaneousState( requestUtils, {
			delete_post_types: [ 'post' ],
		} );
	} );

	test( 'persists heading exclusion from the editor sidebar and omits excluded headings from rendered TOC', async ( {
		page,
		admin,
		editor,
		requestUtils,
	} ) => {
		await admin.createNewPost( {
			title: 'PressWOW TOC Editor Toggle Flow',
		} );

		await editor.insertBlock( {
			name: 'core/heading',
			attributes: { content: 'Included From Editor', level: 2 },
		} );
		await editor.insertBlock( {
			name: 'core/heading',
			attributes: { content: 'Excluded From Editor', level: 2 },
		} );

		await openBlockSettingsSidebar( page, editor );
		const toggle = page.getByLabel( 'Exclude from Table of Contents' );
		await expect( toggle ).toBeVisible();
		await toggle.check();

		await editor.insertBlock( { name: 'core/table-of-contents' } );

		const postId = await page.evaluate( () =>
			window.wp.data.select( 'core/editor' ).getCurrentPostId()
		);
		await savePost( page );

		const editedContent = await page.evaluate( () =>
			window.wp.data.select( 'core/editor' ).getEditedPostContent()
		);
		expect( editedContent ).toContain( '"excludeFromToc":true' );

		const published = await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/posts/${ postId }`,
			data: { status: 'publish' },
		} );

		await page.goto( published.link );
		const toc = page.locator( 'nav.wp-block-table-of-contents' );
		await expect( toc ).toContainText( 'Included From Editor' );
		await expect( toc ).not.toContainText( 'Excluded From Editor' );
		await expect(
			page.locator( 'h2', { hasText: 'Excluded From Editor' } )
		).toHaveAttribute( 'data-toc-exclude', 'true' );
	} );

	test( 'generates unique frontend anchors without filling the Gutenberg HTML anchor field', async ( {
		page,
		admin,
		editor,
		requestUtils,
	} ) => {
		const post = await requestUtils.createPost( {
			title: 'PressWOW TOC Runtime Anchor Flow',
			status: 'publish',
			content:
				'<!-- wp:heading {"level":2} --><h2>Runtime Anchor Heading</h2><!-- /wp:heading -->' +
				'<!-- wp:heading {"level":2} --><h2>Runtime Anchor Heading</h2><!-- /wp:heading -->' +
				'<!-- wp:table-of-contents /-->',
		} );

		await admin.visitAdminPage( `post.php?post=${ post.id }&action=edit` );
		await editor.canvas
			.getByText( 'Runtime Anchor Heading' )
			.first()
			.click();
		await openBlockSettingsSidebar( page, editor );

		const advancedPanel = page.getByRole( 'button', { name: 'Advanced' } );
		if (
			( await advancedPanel
				.getAttribute( 'aria-expanded' )
				.catch( () => '' ) ) === 'false'
		) {
			await advancedPanel.click();
		}
		await expect( page.getByLabel( 'HTML anchor' ) ).toHaveValue( '' );

		await page.goto( post.link );

		const headings = page.locator( 'h2.wp-block-heading', {
			hasText: 'Runtime Anchor Heading',
		} );
		await expect( headings.nth( 0 ) ).toHaveAttribute(
			'id',
			'runtime-anchor-heading'
		);
		await expect( headings.nth( 1 ) ).toHaveAttribute(
			'id',
			'runtime-anchor-heading-2'
		);

		const tocLinks = page.locator( 'nav.wp-block-table-of-contents a' );
		await expect( tocLinks.nth( 0 ) ).toHaveAttribute(
			'href',
			'#runtime-anchor-heading'
		);
		await expect( tocLinks.nth( 1 ) ).toHaveAttribute(
			'href',
			'#runtime-anchor-heading-2'
		);
	} );
} );
