/**
 * Clone Post E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
} = require( '../helpers' );

const POLYLANG_PLUGIN = 'polylang/polylang.php';

async function setPolylang( requestUtils, action ) {
	return requestUtils.rest( {
		method: 'POST',
		path: `/pwmisc-test/v1/plugins/${ action }`,
		data: { plugin: POLYLANG_PLUGIN },
	} );
}

test.describe( 'Clone Post', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await requestUtils.deleteAllPosts();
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
		await expect( page.locator( '.notice-success' ) ).toContainText(
			'Post cloned'
		);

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
		await expect( page.locator( '.notice-success' ) ).toContainText(
			'2 posts duplicated.'
		);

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

test.describe.serial( 'Clone Post with Polylang', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await setPolylang( requestUtils, 'activate' );
		await requestUtils.rest( {
			method: 'POST',
			path: '/pwmisc-test/v1/polylang/languages',
			data: {
				languages: [
					{
						slug: 'en',
						locale: 'en_US',
						name: 'English',
						flag_code: 'us',
					},
					{
						slug: 'de',
						locale: 'de_DE',
						name: 'Deutsch',
						flag_code: 'de',
					},
				],
			},
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		await setPolylang( requestUtils, 'deactivate' );
	} );

	test( 'keeps the source language without joining its translation group', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		await requestUtils.deleteAllPosts();
		const english = await requestUtils.createPost( {
			title: 'PressWOW Polylang Clone Source',
			status: 'publish',
		} );
		const german = await requestUtils.createPost( {
			title: 'PressWOW Polylang Clone Translation',
			status: 'publish',
		} );

		await requestUtils.rest( {
			method: 'POST',
			path: '/pwmisc-test/v1/polylang/translations',
			data: { translations: { en: english.id, de: german.id } },
		} );

		await admin.visitAdminPage( 'edit.php' );
		const sourceRow = page.locator( `#post-${ english.id }` );
		await sourceRow.hover();
		await sourceRow.locator( '.pwmisc_clone a' ).click();
		await expect( page.locator( '.notice-success' ) ).toContainText(
			'Post cloned'
		);

		const copies = await requestUtils.rest( {
			path: '/wp/v2/posts',
			params: {
				search: 'Copy of PressWOW Polylang Clone Source',
				status: 'draft',
				context: 'edit',
			},
		} );
		expect( copies ).toHaveLength( 1 );
		const cloneId = copies[ 0 ].id;

		const sourceState = await requestUtils.rest( {
			path: `/pwmisc-test/v1/polylang/posts/${ english.id }`,
		} );
		const cloneState = await requestUtils.rest( {
			path: `/pwmisc-test/v1/polylang/posts/${ cloneId }`,
		} );

		expect( sourceState.language ).toBe( 'en' );
		expect( sourceState.translations ).toEqual( {
			en: english.id,
			de: german.id,
		} );
		expect( cloneState.language ).toBe( 'en' );
		expect( Object.values( cloneState.translations ) ).not.toContain(
			english.id
		);
		expect( Object.values( cloneState.translations ) ).not.toContain(
			german.id
		);
		expect( Object.values( cloneState.translations ) ).toEqual( [
			cloneId,
		] );
	} );
} );
