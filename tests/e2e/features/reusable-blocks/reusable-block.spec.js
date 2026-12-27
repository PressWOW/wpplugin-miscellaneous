/**
 * Reusable Blocks E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
} = require( '../helpers' );

const REST_BASE = '/wp/v2/pwmisc_reuse_block';

const GROUP_SOURCE =
	'<!-- wp:group {"layout":{"type":"constrained"}} -->\n' +
	'<div class="wp-block-group"><!-- wp:paragraph --><p>Inside group</p><!-- /wp:paragraph --></div>\n' +
	'<!-- /wp:group -->';

const COLUMNS_SOURCE =
	'<!-- wp:columns {"verticalAlignment":"center","isStackedOnMobile":false} -->\n' +
	'<div class="wp-block-columns are-vertically-aligned-center is-not-stacked-on-mobile"><!-- wp:column {"verticalAlignment":"center"} -->\n' +
	'<div class="wp-block-column is-vertically-aligned-center"><!-- wp:heading --><h2 class="wp-block-heading">Nested column heading</h2><!-- /wp:heading --><!-- wp:paragraph --><p>Nested column content</p><!-- /wp:paragraph --></div>\n' +
	'<!-- /wp:column --></div>\n' +
	'<!-- /wp:columns -->';

const MULTI_SOURCE =
	'<!-- wp:paragraph --><p>First root</p><!-- /wp:paragraph -->\n\n' +
	'<!-- wp:paragraph --><p>Second root</p><!-- /wp:paragraph -->';

const PARAGRAPH_SOURCE =
	'<!-- wp:paragraph --><p>Single paragraph</p><!-- /wp:paragraph -->';

function parseReusableBlockAttributes( rawContent ) {
	const match = rawContent.match(
		/<!-- wp:pwmisc\/reusable-block(?: (\{.*?\}))? \/-->/
	);

	expect( match ).not.toBeNull();

	return match[ 1 ] ? JSON.parse( match[ 1 ] ) : {};
}

async function deleteAllReusableBlocks( requestUtils ) {
	const items = await requestUtils.rest( {
		path: `${ REST_BASE }?status=publish,draft&per_page=100`,
	} );

	await Promise.all(
		( items || [] ).map( ( item ) =>
			requestUtils.rest( {
				method: 'DELETE',
				path: `${ REST_BASE }/${ item.id }?force=true`,
			} )
		)
	);
}

async function createReusableBlock( requestUtils, title, content ) {
	const created = await requestUtils.rest( {
		method: 'POST',
		path: REST_BASE,
		data: { title, content, status: 'publish' },
	} );

	return created.id;
}

async function waitForAlignOverride( page, align ) {
	await expect
		.poll( () =>
			page.evaluate(
				() =>
					window.wp.data
						.select( 'core/block-editor' )
						.getSelectedBlock()?.attributes?.overrides?.align
			)
		)
		.toBe( align );
}

test.describe( 'Reusable Blocks', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await requestUtils.deleteAllPosts();
		await deleteAllReusableBlocks( requestUtils );
	} );

	test( 'applies native Group controls to a flattened sole Group while saving only the link and overrides', async ( {
		page,
		admin,
		editor,
		requestUtils,
	} ) => {
		const refId = await createReusableBlock(
			requestUtils,
			'Group Source',
			GROUP_SOURCE
		);

		const post = await requestUtils.createPost( {
			title: 'PressWOW Reusable Block Flow',
			status: 'draft',
		} );

		await admin.visitAdminPage( `post.php?post=${ post.id }&action=edit` );

		// Dismiss the editor welcome guide; while open it is aria-modal and makes
		// the block toolbar inert/unfindable.
		await page.evaluate( () => {
			[ 'core/edit-post', 'core' ].forEach( ( scope ) => {
				window.wp.data
					.dispatch( 'core/preferences' )
					.set( scope, 'welcomeGuide', false );
			} );
		} );

		await editor.insertBlock( {
			name: 'pwmisc/reusable-block',
			attributes: { ref: refId },
		} );

		// The reusable block itself is the Group-like settings target.
		await editor.selectBlocks(
			editor.canvas.getByRole( 'document', {
				name: /Block: Reusable Block/i,
			} )
		);
		await editor.showBlockToolbar();
		await page
			.getByRole( 'button', { name: 'Align block', exact: true } )
			.click();
		await page.getByRole( 'menuitemradio', { name: 'Full width' } ).click();
		await waitForAlignOverride( page, 'full' );

		await page.evaluate( async () => {
			await window.wp.data.dispatch( 'core/editor' ).savePost();
		} );

		// The host post stores only the compact dynamic embed. Temporary Group
		// support attributes and source preview blocks are local editor state.
		const hostPost = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }?context=edit`,
		} );
		const serializedAttributes = parseReusableBlockAttributes(
			hostPost.content.raw
		);
		expect( Object.keys( serializedAttributes ).sort() ).toEqual( [
			'overrides',
			'ref',
		] );
		expect( serializedAttributes ).toEqual( {
			ref: refId,
			overrides: { align: 'full' },
		} );
		expect( hostPost.content.raw ).not.toContain( 'wp:group' );
		expect( hostPost.content.raw ).not.toContain( '"layout"' );

		const published = await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/posts/${ post.id }`,
			data: { status: 'publish' },
		} );

		await page.goto( published.link );

		const content = page.locator( '.wp-block-post-content' );

		// The source Group is flattened into the one effective outer Group.
		const group = content
			.locator( '.wp-block-group.alignfull' )
			.filter( { hasText: 'Inside group' } );
		await expect( group ).toBeVisible();
		await expect(
			content.locator( '.wp-block-group' ).filter( {
				hasText: 'Inside group',
			} )
		).toHaveCount( 1 );

		// No wrapper markup from the embed block itself.
		await expect(
			content.locator( '.wp-block-pwmisc-reusable-block' )
		).toHaveCount( 0 );

		// The source reusable block is unchanged (overrides are instance-local).
		const source = await requestUtils.rest( {
			path: `${ REST_BASE }/${ refId }?context=edit`,
		} );
		expect( source.content.raw ).not.toContain( 'alignfull' );
	} );

	test( 'applies native Group settings to flattened sole Columns while preserving Columns behavior', async ( {
		page,
		admin,
		editor,
		requestUtils,
	} ) => {
		const refId = await createReusableBlock(
			requestUtils,
			'Columns Source',
			COLUMNS_SOURCE
		);
		const post = await requestUtils.createPost( {
			title: 'PressWOW Reusable Block Columns Flow',
			status: 'draft',
		} );

		await admin.visitAdminPage( `post.php?post=${ post.id }&action=edit` );
		await page.evaluate( () => {
			[ 'core/edit-post', 'core' ].forEach( ( scope ) => {
				window.wp.data
					.dispatch( 'core/preferences' )
					.set( scope, 'welcomeGuide', false );
			} );
		} );
		await editor.insertBlock( {
			name: 'pwmisc/reusable-block',
			attributes: { ref: refId },
		} );
		await editor.selectBlocks(
			editor.canvas.getByRole( 'document', {
				name: /Block: Reusable Block/i,
			} )
		);
		await editor.showBlockToolbar();
		await page
			.getByRole( 'button', { name: 'Align block', exact: true } )
			.click();
		await page.getByRole( 'menuitemradio', { name: 'Full width' } ).click();
		await waitForAlignOverride( page, 'full' );
		await page.evaluate( async () => {
			await window.wp.data.dispatch( 'core/editor' ).savePost();
		} );

		const hostPost = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }?context=edit`,
		} );
		expect( parseReusableBlockAttributes( hostPost.content.raw ) ).toEqual(
			{
				ref: refId,
				overrides: { align: 'full' },
			}
		);

		const published = await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/posts/${ post.id }`,
			data: { status: 'publish' },
		} );
		await page.goto( published.link );

		const content = page.locator( '.wp-block-post-content' );
		const columns = content
			.locator(
				'.wp-block-columns.alignfull.are-vertically-aligned-center.is-not-stacked-on-mobile'
			)
			.filter( { hasText: 'Nested column content' } );
		await expect( columns ).toHaveCount( 1 );
		await expect( columns.locator( '.wp-block-column' ) ).toHaveCount( 1 );
		await expect( columns ).toContainText( 'Nested column heading' );
		await expect(
			content.locator( '.wp-block-group' ).filter( {
				hasText: 'Nested column content',
			} )
		).toHaveCount( 0 );

		const source = await requestUtils.rest( {
			path: `${ REST_BASE }/${ refId }?context=edit`,
		} );
		expect( source.content.raw ).toContain( '"isStackedOnMobile":false' );
		expect( source.content.raw ).not.toContain( 'alignfull' );
	} );

	test( 'wraps a multi-root source in one effective Group', async ( {
		page,
		admin,
		editor,
		requestUtils,
	} ) => {
		const refId = await createReusableBlock(
			requestUtils,
			'Multi Source',
			MULTI_SOURCE
		);

		const post = await requestUtils.createPost( {
			title: 'PressWOW Reusable Block Multi Flow',
			status: 'draft',
		} );

		await admin.visitAdminPage( `post.php?post=${ post.id }&action=edit` );
		await editor.insertBlock( {
			name: 'pwmisc/reusable-block',
			attributes: { ref: refId, overrides: { align: 'full' } },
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

		const content = page.locator( '.wp-block-post-content' );
		const group = content
			.locator( '.wp-block-group.alignfull' )
			.filter( { hasText: 'First root' } );
		await expect( group ).toBeVisible();
		await expect( group ).toContainText( 'Second root' );
		await expect(
			content.locator( '.wp-block-group' ).filter( {
				hasText: 'First root',
			} )
		).toHaveCount( 1 );
	} );

	test( 'wraps a single non-Group root in one Group', async ( {
		page,
		admin,
		editor,
		requestUtils,
	} ) => {
		const refId = await createReusableBlock(
			requestUtils,
			'Paragraph Source',
			PARAGRAPH_SOURCE
		);
		const post = await requestUtils.createPost( {
			title: 'PressWOW Reusable Block Paragraph Flow',
			status: 'draft',
		} );

		await admin.visitAdminPage( `post.php?post=${ post.id }&action=edit` );
		await editor.insertBlock( {
			name: 'pwmisc/reusable-block',
			attributes: { ref: refId },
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

		const group = page
			.locator( '.wp-block-post-content .wp-block-group' )
			.filter( { hasText: 'Single paragraph' } );
		await expect( group ).toHaveCount( 1 );
		await expect( group.locator( 'p' ) ).toHaveText( 'Single paragraph' );
	} );

	test( 'clears instance overrides when the linked source changes', async ( {
		page,
		admin,
		editor,
		requestUtils,
	} ) => {
		const firstRef = await createReusableBlock(
			requestUtils,
			'First Source',
			GROUP_SOURCE
		);
		const secondRef = await createReusableBlock(
			requestUtils,
			'Second Source',
			PARAGRAPH_SOURCE
		);
		const post = await requestUtils.createPost( {
			title: 'PressWOW Reusable Block Source Change',
			status: 'draft',
		} );

		await admin.visitAdminPage( `post.php?post=${ post.id }&action=edit` );
		await editor.insertBlock( {
			name: 'pwmisc/reusable-block',
			attributes: {
				ref: firstRef,
				overrides: { align: 'full', className: 'old-instance' },
			},
		} );
		await editor.selectBlocks(
			editor.canvas.getByRole( 'document', {
				name: /Block: Reusable Block/i,
			} )
		);
		await page
			.getByLabel( 'Linked block' )
			.selectOption( String( secondRef ) );
		await page.evaluate( async () => {
			await window.wp.data.dispatch( 'core/editor' ).savePost();
		} );

		const hostPost = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }?context=edit`,
		} );
		const serializedAttributes = parseReusableBlockAttributes(
			hostPost.content.raw
		);

		expect( serializedAttributes ).toEqual( { ref: secondRef } );
	} );
} );
