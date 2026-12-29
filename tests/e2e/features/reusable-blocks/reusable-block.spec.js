/**
 * Reusable Blocks E2E tests.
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

async function createReusableBlock( requestUtils, title, content ) {
	const created = await requestUtils.rest( {
		method: 'POST',
		path: REST_BASE,
		data: { title, content, status: 'publish' },
	} );
	return created.id;
}

async function openDraftPost( page, admin, requestUtils, title ) {
	const post = await requestUtils.createPost( { title, status: 'draft' } );
	await admin.visitAdminPage( `post.php?post=${ post.id }&action=edit` );
	await page.evaluate( () => {
		[ 'core/edit-post', 'core' ].forEach( ( scope ) => {
			window.wp.data
				.dispatch( 'core/preferences' )
				.set( scope, 'welcomeGuide', false );
		} );
	} );
	return post;
}

async function setAlignFull( page, editor ) {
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
	await expect
		.poll( () =>
			page.evaluate(
				() =>
					window.wp.data
						.select( 'core/block-editor' )
						.getSelectedBlock()?.attributes?.overrides?.align
			)
		)
		.toBe( 'full' );
}

async function saveAndPublish( page, requestUtils, postId ) {
	await savePost( page );
	const hostPost = await requestUtils.rest( {
		path: `/wp/v2/posts/${ postId }?context=edit`,
	} );
	const published = await requestUtils.rest( {
		method: 'POST',
		path: `/wp/v2/posts/${ postId }`,
		data: { status: 'publish' },
	} );
	return { hostPost, published };
}

test.describe( 'Reusable Blocks', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		await resetMiscellaneousState( requestUtils, {
			delete_post_types: [ 'post', 'pwmisc_reuse_block' ],
		} );
	} );

	test( 'applies native Group controls to flattened sole Group while serializing only ref and overrides', async ( {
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
		const post = await openDraftPost(
			page,
			admin,
			requestUtils,
			'PressWOW Reusable Block Flow'
		);

		await editor.insertBlock( {
			name: 'pwmisc/reusable-block',
			attributes: { ref: refId },
		} );
		await setAlignFull( page, editor );

		const { hostPost, published } = await saveAndPublish(
			page,
			requestUtils,
			post.id
		);
		expect( parseReusableBlockAttributes( hostPost.content.raw ) ).toEqual(
			{ ref: refId, overrides: { align: 'full' } }
		);
		expect( hostPost.content.raw ).not.toContain( 'wp:group' );

		await page.goto( published.link );
		const content = page.locator( '.wp-block-post-content' );
		await expect(
			content
				.locator( '.wp-block-group.alignfull' )
				.filter( { hasText: 'Inside group' } )
		).toBeVisible();
		await expect(
			content
				.locator( '.wp-block-group' )
				.filter( { hasText: 'Inside group' } )
		).toHaveCount( 1 );
		await expect(
			content.locator( '.wp-block-pwmisc-reusable-block' )
		).toHaveCount( 0 );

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
		const post = await openDraftPost(
			page,
			admin,
			requestUtils,
			'PressWOW Reusable Block Columns Flow'
		);

		await editor.insertBlock( {
			name: 'pwmisc/reusable-block',
			attributes: { ref: refId },
		} );
		await setAlignFull( page, editor );

		const { hostPost, published } = await saveAndPublish(
			page,
			requestUtils,
			post.id
		);
		expect( parseReusableBlockAttributes( hostPost.content.raw ) ).toEqual(
			{ ref: refId, overrides: { align: 'full' } }
		);

		await page.goto( published.link );
		const content = page.locator( '.wp-block-post-content' );
		const columns = content
			.locator(
				'.wp-block-columns.alignfull.are-vertically-aligned-center.is-not-stacked-on-mobile'
			)
			.filter( { hasText: 'Nested column content' } );
		await expect( columns ).toHaveCount( 1 );
		await expect( columns.locator( '.wp-block-column' ) ).toHaveCount( 1 );
		await expect(
			content
				.locator( '.wp-block-group' )
				.filter( { hasText: 'Nested column content' } )
		).toHaveCount( 0 );
	} );

	test( 'wraps multi-root and single-paragraph sources in one effective Group', async ( {
		page,
		admin,
		editor,
		requestUtils,
	} ) => {
		const multiRef = await createReusableBlock(
			requestUtils,
			'Multi Source',
			MULTI_SOURCE
		);
		const paraRef = await createReusableBlock(
			requestUtils,
			'Paragraph Source',
			PARAGRAPH_SOURCE
		);
		const post = await openDraftPost(
			page,
			admin,
			requestUtils,
			'PressWOW Reusable Block Wrapper Flow'
		);

		await editor.insertBlock( {
			name: 'pwmisc/reusable-block',
			attributes: { ref: multiRef, overrides: { align: 'full' } },
		} );
		await editor.insertBlock( {
			name: 'pwmisc/reusable-block',
			attributes: { ref: paraRef },
		} );
		await expect( editor.canvas.getByText( 'Second root' ) ).toBeVisible();
		await expect(
			editor.canvas.getByText( 'Single paragraph' )
		).toBeVisible();

		const { published } = await saveAndPublish(
			page,
			requestUtils,
			post.id
		);
		await page.goto( published.link );

		const content = page.locator( '.wp-block-post-content' );
		const multiGroup = content
			.locator( '.wp-block-group.alignfull' )
			.filter( { hasText: 'First root' } );
		await expect( multiGroup ).toContainText( 'Second root' );
		await expect(
			content
				.locator( '.wp-block-group' )
				.filter( { hasText: 'Single paragraph' } )
		).toHaveCount( 1 );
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
		const post = await openDraftPost(
			page,
			admin,
			requestUtils,
			'PressWOW Reusable Block Source Change'
		);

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
		await editor.openDocumentSettingsSidebar();
		await page
			.getByLabel( 'Linked block' )
			.selectOption( String( secondRef ) );
		await expect(
			editor.canvas.getByText( 'Single paragraph' )
		).toBeVisible();

		const { hostPost } = await saveAndPublish(
			page,
			requestUtils,
			post.id
		);
		expect( parseReusableBlockAttributes( hostPost.content.raw ) ).toEqual(
			{ ref: secondRef }
		);
	} );
} );
