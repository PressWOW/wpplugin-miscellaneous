/**
 * PressWOW Miscellaneous feature list E2E tests.
 *
 * @package
 */

const {
	activateMiscellaneous,
	expect,
	resetMiscellaneousState,
	test,
} = require( '../helpers' );

const ALL_FEATURE_SLUGS = [
	'admin-overflow-menu',
	'auto-updates',
	'clean-admin',
	'clone-post',
	'custom-404-page',
	'depublication',
	'group-alignment',
	'hide-title-prefixes',
	'latest-youtube-video',
	'microsoft-exchange-smtp-relay',
	'page-ordering',
	'popup',
	'reusable-blocks',
	'svg-upload',
	'tab-away-message',
	'toc-exclude',
];

test.describe( 'PressWOW Miscellaneous feature list', () => {
	test.describe.configure( { mode: 'serial' } );

	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		await resetMiscellaneousState( requestUtils, {
			delete_post_types: [ 'post' ],
		} );
	} );

	test( 'loads the Tools feature list with all 16 features active', async ( {
		page,
		admin,
	} ) => {
		await admin.visitAdminPage( 'tools.php' );

		await expect( page.locator( '#pwmisc-features' ) ).toBeVisible();
		await expect(
			page.locator( '#pwmisc-features tbody tr[id^="pwmisc-feature-"]' )
		).toHaveCount( ALL_FEATURE_SLUGS.length );

		for ( const slug of ALL_FEATURE_SLUGS ) {
			const row = page.locator( `#pwmisc-feature-${ slug }` );
			await expect( row ).toHaveClass( /active/ );
			await expect(
				row.locator( 'a[href*="pwmisc_action=deactivate"]' )
			).toBeVisible();
		}
	} );

	test( 'deactivating a feature stops its runtime behavior and reactivating restores it', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const privatePost = await requestUtils.createPost( {
			title: 'PressWOW Runtime Toggle Check',
			status: 'private',
		} );

		// While active, hide-title-prefixes strips the Private prefix.
		await page.goto( `/?p=${ privatePost.id }` );
		await expect( page.locator( 'h1' ).first() ).toHaveText(
			'PressWOW Runtime Toggle Check'
		);

		// Deactivate via the real Tools UI.
		await admin.visitAdminPage( 'tools.php' );
		const row = page.locator( '#pwmisc-feature-hide-title-prefixes' );
		await expect( row ).toHaveClass( /active/ );
		await row.getByRole( 'link', { name: 'Deactivate' } ).click();
		await expect( page ).toHaveURL(
			/#pwmisc-feature-hide-title-prefixes$/
		);
		await expect( row ).toHaveClass( /inactive/ );
		await expect(
			row.getByRole( 'link', { name: 'Activate' } )
		).toBeVisible();

		// Deactivated feature must stop running: WordPress core prefix reappears.
		await page.goto( `/?p=${ privatePost.id }` );
		await expect( page.locator( 'h1' ).first() ).not.toHaveText(
			'PressWOW Runtime Toggle Check'
		);
		await expect( page.locator( 'h1' ).first() ).toContainText(
			'PressWOW Runtime Toggle Check'
		);

		// Reactivate via the real Tools UI and verify runtime behavior resumes.
		await admin.visitAdminPage( 'tools.php' );
		await row.getByRole( 'link', { name: 'Activate' } ).click();
		await expect( page ).toHaveURL(
			/#pwmisc-feature-hide-title-prefixes$/
		);
		await expect( row ).toHaveClass( /active/ );

		await page.goto( `/?p=${ privatePost.id }` );
		await expect( page.locator( 'h1' ).first() ).toHaveText(
			'PressWOW Runtime Toggle Check'
		);
	} );
} );
