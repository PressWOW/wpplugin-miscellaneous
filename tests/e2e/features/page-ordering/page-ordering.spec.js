/**
 * Page Ordering E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
} = require( '../helpers' );

test.describe( 'Page Ordering', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await requestUtils.deleteAllPages();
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

		await admin.visitAdminPage(
			'edit.php?post_type=page&orderby=menu_order%20title&order=asc&id=simple-page-ordering'
		);
		await page.waitForFunction( () => window.pwmisc_page_ordering_data );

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

	test( 'reorders sibling subtrees with the floating arrow controls', async ( {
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

		await admin.visitAdminPage(
			'edit.php?post_type=page&orderby=menu_order%20title&order=asc&id=simple-page-ordering'
		);
		await page.waitForFunction( () => window.pwmisc_page_ordering_data );

		const thirdRow = page.locator( `#post-${ third.id }` );
		await thirdRow.hover();
		await thirdRow
			.getByRole( 'button', { name: 'Move PressWOW Arrow Third to top' } )
			.click();
		await expect( page.locator( '#the-list' ) ).not.toHaveClass(
			/pwmisc-po-updating/
		);

		const parentRow = page.locator( `#post-${ parent.id }` );
		const secondRow = page.locator( `#post-${ second.id }` );
		const parentUp = parentRow.getByRole( 'button', {
			name: 'Move PressWOW Arrow Parent up',
		} );
		await page.locator( '.wrap h1' ).hover();
		await parentUp.focus();
		await expect(
			parentRow.locator( '.pwmisc-po-controls--upper' )
		).toHaveCSS( 'opacity', '1' );

		await secondRow.hover();
		await expect(
			parentRow.locator( '.pwmisc-po-controls--upper' )
		).toHaveCSS( 'opacity', '0' );
		const secondUp = secondRow.getByRole( 'button', {
			name: 'Move PressWOW Arrow Second up',
		} );
		await expect( secondUp ).toHaveCSS( 'width', '32px' );
		await expect( secondUp ).toHaveCSS( 'height', '32px' );
		await expect( secondUp ).toHaveCSS( 'border-radius', '50%' );

		await parentRow.hover();
		const reload = page.waitForNavigation( {
			waitUntil: 'domcontentloaded',
		} );
		await parentRow
			.getByRole( 'button', { name: 'Move PressWOW Arrow Parent down' } )
			.click();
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

	test( 'does not show arrow controls outside Sort by Order', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		await requestUtils.createPage( {
			title: 'PressWOW Ordinary Page List',
			status: 'publish',
		} );
		await admin.visitAdminPage( 'edit.php?post_type=page' );
		await expect( page.locator( '.pwmisc-po-controls' ) ).toHaveCount( 0 );
	} );
} );
