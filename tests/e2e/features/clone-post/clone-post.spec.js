/**
 * Clone Post E2E tests.
 *
 * @package
 */

const {
	activateMiscellaneous,
	expect,
	resetMiscellaneousState,
	test,
} = require( '../helpers' );

test.describe( 'Clone Post', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		await resetMiscellaneousState( requestUtils, {
			delete_post_types: [ 'post' ],
		} );
	} );

	test( 'clones a post through the real row action and creates a draft copy', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const source = await requestUtils.createPost( {
			title: 'PressWOW Clone Source',
			status: 'publish',
			content: '<p>Original content for the clone workflow.</p>',
			excerpt: 'Original excerpt',
		} );

		await admin.visitAdminPage( 'edit.php' );
		const sourceRow = page.locator( `#post-${ source.id }` );
		await sourceRow.hover();
		await sourceRow.locator( '.pwmisc_clone a' ).click();

		await expect( page ).toHaveURL( /edit\.php/ );
		await expect( page.locator( '.notice-success' ) ).toBeVisible();

		const copies = await requestUtils.rest( {
			path: '/wp/v2/posts',
			params: {
				search: 'Copy of PressWOW Clone Source',
				status: 'draft',
				context: 'edit',
			},
		} );

		expect( copies ).toHaveLength( 1 );
		expect( copies[ 0 ].title.raw ).toBe( 'Copy of PressWOW Clone Source' );
		expect( copies[ 0 ].content.raw ).toContain( 'Original content' );
		expect( copies[ 0 ].status ).toBe( 'draft' );
	} );

	test( 'duplicates two posts through the Bulk actions menu', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const firstSource = await requestUtils.createPost( {
			title: 'PressWOW Bulk Source One',
			status: 'publish',
			content: '<p>First bulk source.</p>',
		} );
		const secondSource = await requestUtils.createPost( {
			title: 'PressWOW Bulk Source Two',
			status: 'publish',
			content: '<p>Second bulk source.</p>',
		} );

		await admin.visitAdminPage( 'edit.php' );
		await page.locator( `#cb-select-${ firstSource.id }` ).check();
		await page.locator( `#cb-select-${ secondSource.id }` ).check();
		await page
			.locator( '#bulk-action-selector-top' )
			.selectOption( 'pwmisc_duplicate' );
		await page.locator( '#doaction' ).click();

		await expect( page ).toHaveURL( /pwmisc_duplicated=2/ );
		await expect( page.locator( '.notice-success' ) ).toBeVisible();

		const copies = await requestUtils.rest( {
			path: '/wp/v2/posts',
			params: {
				status: 'draft',
				context: 'edit',
				per_page: 100,
			},
		} );
		const copyTitles = copies.map( ( copy ) => copy.title.raw );

		expect( copyTitles ).toContain( 'Copy of PressWOW Bulk Source One' );
		expect( copyTitles ).toContain( 'Copy of PressWOW Bulk Source Two' );
	} );
} );
