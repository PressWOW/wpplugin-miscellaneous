/**
 * Page Ordering E2E tests.
 *
 * @package
 */

const {
	activateMiscellaneous,
	expect,
	resetMiscellaneousState,
	test,
} = require( '../helpers' );

async function visitSortByOrder( page, admin ) {
	await admin.visitAdminPage( 'edit.php?post_type=page' );
	await page.getByRole( 'link', { name: 'Sort by Order' } ).click();
	await page.waitForFunction( () => window.pwmisc_page_ordering_data );
}

test.describe( 'Page Ordering', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		await resetMiscellaneousState( requestUtils, {
			delete_post_types: [ 'page' ],
		} );
	} );

	test( 'reorders pages by dragging rows in the admin list table', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const first = await requestUtils.createPage( {
			title: 'PressWOW Order First',
			status: 'publish',
			menu_order: 0,
		} );
		const second = await requestUtils.createPage( {
			title: 'PressWOW Order Second',
			status: 'publish',
			menu_order: 1,
		} );
		const third = await requestUtils.createPage( {
			title: 'PressWOW Order Third',
			status: 'publish',
			menu_order: 2,
		} );

		await visitSortByOrder( page, admin );

		const thirdRow = page.locator( `#post-${ third.id }` );
		const firstRow = page.locator( `#post-${ first.id }` );
		const source = await thirdRow.boundingBox();
		const target = await firstRow.boundingBox();

		expect( source ).not.toBeNull();
		expect( target ).not.toBeNull();

		await page.mouse.move(
			source.x + source.width / 2,
			source.y + source.height / 2
		);
		await page.mouse.down();
		await page.mouse.move(
			target.x + target.width / 2,
			target.y + target.height / 2,
			{ steps: 10 }
		);
		await page.mouse.up();

		await expect
			.poll( async () => {
				const pages = await requestUtils.rest( {
					path: '/wp/v2/pages',
					params: {
						include: [ first.id, second.id, third.id ].join( ',' ),
						per_page: 3,
						context: 'edit',
						orderby: 'menu_order',
						order: 'asc',
					},
				} );

				return pages.map( ( item ) => item.id );
			} )
			.toEqual( [ third.id, first.id, second.id ] );
	} );

	test( 'reorders sibling subtrees with floating arrow controls and hides controls outside Sort by Order', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const parent = await requestUtils.createPage( {
			title: 'PressWOW Arrow Parent',
			status: 'publish',
			menu_order: 0,
		} );
		const child = await requestUtils.createPage( {
			title: 'PressWOW Arrow Child',
			status: 'publish',
			parent: parent.id,
			menu_order: 0,
		} );
		const second = await requestUtils.createPage( {
			title: 'PressWOW Arrow Second',
			status: 'publish',
			menu_order: 1,
		} );
		const third = await requestUtils.createPage( {
			title: 'PressWOW Arrow Third',
			status: 'publish',
			menu_order: 2,
		} );

		// Non-menu_order sorting must not render arrow controls.
		await admin.visitAdminPage(
			'edit.php?post_type=page&orderby=title&order=asc'
		);
		await expect( page.locator( '.pwmisc-po-controls' ) ).toHaveCount( 0 );

		await page.getByRole( 'link', { name: 'Sort by Order' } ).click();
		await page.waitForFunction( () => window.pwmisc_page_ordering_data );

		const thirdRow = page.locator( `#post-${ third.id }` );
		await thirdRow.hover();
		await thirdRow.locator( '[data-pwmisc-po-action="top"]' ).click();
		await expect( page.locator( '#the-list' ) ).not.toHaveClass(
			/pwmisc-po-updating/
		);

		const parentRow = page.locator( `#post-${ parent.id }` );
		const parentUp = parentRow.locator( '[data-pwmisc-po-action="up"]' );
		await page.locator( '.wrap h1' ).hover();
		await parentUp.focus();
		await expect(
			parentRow.locator( '.pwmisc-po-controls--upper' )
		).toHaveCSS( 'opacity', '1' );

		await parentRow.hover();
		const reload = page.waitForNavigation( {
			waitUntil: 'domcontentloaded',
		} );
		await parentRow.locator( '[data-pwmisc-po-action="down"]' ).click();
		await reload;

		await expect
			.poll( async () => {
				const pages = await requestUtils.rest( {
					path: '/wp/v2/pages',
					params: {
						include: [ parent.id, second.id, third.id ].join( ',' ),
						parent: 0,
						per_page: 3,
						context: 'edit',
						orderby: 'menu_order',
						order: 'asc',
					},
				} );
				return pages.map( ( item ) => item.id );
			} )
			.toEqual( [ third.id, second.id, parent.id ] );

		const childPage = await requestUtils.rest( {
			path: `/wp/v2/pages/${ child.id }`,
			params: { context: 'edit' },
		} );
		expect( childPage.parent ).toBe( parent.id );
		expect(
			await page
				.locator( 'tr.iedit' )
				.evaluateAll( ( rows ) => rows.map( ( row ) => row.id ) )
		).toEqual( [
			`post-${ third.id }`,
			`post-${ second.id }`,
			`post-${ parent.id }`,
			`post-${ child.id }`,
		] );
	} );
} );
