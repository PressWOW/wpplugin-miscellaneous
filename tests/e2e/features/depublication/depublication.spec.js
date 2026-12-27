/**
 * Depublication E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
} = require( '../helpers' );

test.describe( 'Depublication', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await requestUtils.deleteAllPosts();
	} );

	test( 'persists the editor sidebar value and shows it in the list table', async ( {
		page,
		admin,
		editor,
		requestUtils,
	} ) => {
		const post = await requestUtils.createPost( {
			title: 'PressWOW Depublication Browser Flow',
			status: 'publish',
		} );

		await admin.editPost( post.id );
		await editor.openDocumentSettingsSidebar();

		const depublicationToggle = page.getByRole( 'button', {
			name: 'Depublication',
			exact: true,
		} );
		if (
			'true' !==
			( await depublicationToggle.getAttribute( 'aria-expanded' ) )
		) {
			await depublicationToggle.click();
		}
		await expect( depublicationToggle ).toHaveAttribute(
			'aria-expanded',
			'true'
		);
		const planDepublication = page
			.getByRole( 'radio', { name: 'Plan depublication' } )
			.first();
		await planDepublication.check();
		await expect( planDepublication ).toBeChecked();
		await expect
			.poll( async () =>
				page.evaluate(
					() =>
						window.wp.data
							.select( 'core/editor' )
							.getEditedPostAttribute( 'meta' )
							?._pwmisc_depublication_date
				)
			)
			.toMatch( /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/ );
		await page.evaluate( async () => {
			await window.wp.data.dispatch( 'core/editor' ).savePost();
		} );

		await expect
			.poll( async () => {
				const updated = await requestUtils.rest( {
					path: `/wp/v2/posts/${ post.id }`,
					params: { context: 'edit' },
				} );

				return updated.meta._pwmisc_depublication_date;
			} )
			.toMatch( /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/ );

		await admin.visitAdminPage( 'edit.php' );
		await expect( page.locator( `#post-${ post.id }` ) ).toContainText(
			'Depublication'
		);
	} );
} );
