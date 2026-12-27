/**
 * PressWOW Miscellaneous feature list E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const ALL_FEATURES = [
	[ 'admin-overflow-menu', 'Admin Overflow Menu' ],
	[ 'auto-updates', 'Auto Updates' ],
	[ 'clean-admin', 'Clean Admin' ],
	[ 'clone-post', 'Clone Post' ],
	[ 'custom-404-page', 'Custom 404 Page' ],
	[ 'depublication', 'Depublication' ],
	[ 'group-alignment', 'Group Block Side Alignments' ],
	[ 'hide-title-prefixes', 'Hide Title Prefixes' ],
	[ 'latest-youtube-video', 'Latest YouTube Video' ],
	[ 'microsoft-exchange-smtp-relay', 'SMTP Relay' ],
	[ 'page-ordering', 'Page Ordering' ],
	[ 'popup', 'Popup' ],
	[ 'svg-upload', 'SVG Upload' ],
	[ 'tab-away-message', 'Tab Away Message' ],
	[ 'toc-exclude', 'Exclude Headline from TOC' ],
];

async function openFeatureSettings( page, admin, slug, label ) {
	await admin.visitAdminPage( 'tools.php' );
	const row = page.locator( `#pwmisc-feature-${ slug }` );
	await expect( row ).toContainText( label );
	await expect(
		row.getByRole( 'link', { name: 'Deactivate' } )
	).toBeVisible();
	const settingsLink = row.getByRole( 'link', { name: 'Settings' } );

	if ( await settingsLink.isVisible().catch( () => false ) ) {
		await settingsLink.click();
	}

	await expect( page.locator( '.pwmisc-settings-row' ) ).toBeVisible();
}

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

test.describe( 'PressWOW Miscellaneous feature list', () => {
	test.describe.configure( { mode: 'serial' } );

	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'presswow-miscellaneous' );
		await requestUtils.activateTheme( 'twentytwentyfive' );
	} );

	test( 'loads the Tools feature list with every feature active', async ( {
		page,
		admin,
	} ) => {
		await admin.visitAdminPage( 'tools.php' );

		await expect(
			page.getByRole( 'heading', { name: 'Miscellaneous Features' } )
		).toBeVisible();

		for ( const feature of ALL_FEATURES ) {
			const row = page.locator( `#pwmisc-feature-${ feature[ 0 ] }` );
			await expect( row ).toContainText( feature[ 1 ] );
			await expect(
				row.getByRole( 'link', { name: 'Deactivate' } )
			).toBeVisible();
		}
	} );

	test( 'deactivates and reactivates a feature through the real Tools UI', async ( {
		page,
		admin,
	} ) => {
		await admin.visitAdminPage( 'tools.php' );

		const row = page.locator( '#pwmisc-feature-tab-away-message' );
		await expect( row ).toContainText( 'Tab Away Message' );
		await expect( row ).toHaveClass( /active/ );

		await row.getByRole( 'link', { name: 'Deactivate' } ).click();
		await expect( page ).toHaveURL( /#pwmisc-feature-tab-away-message$/ );
		await expect( row ).toHaveClass( /inactive/ );
		await expect(
			row.getByRole( 'link', { name: 'Activate' } )
		).toBeVisible();

		await row.getByRole( 'link', { name: 'Activate' } ).click();
		await expect( page ).toHaveURL( /#pwmisc-feature-tab-away-message$/ );
		await expect( row ).toHaveClass( /active/ );
		await expect(
			row.getByRole( 'link', { name: 'Deactivate' } )
		).toBeVisible();
	} );

	test( 'saves a page-search setting from the real settings UI', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		await requestUtils.deleteAllPages();
		await requestUtils.createPage( {
			title: 'PressWOW Custom 404 Target',
			status: 'private',
			content: '<p>Private 404 content.</p>',
		} );

		await openFeatureSettings(
			page,
			admin,
			'custom-404-page',
			'Custom 404 Page'
		);

		const search = page.locator( '#pwmisc_custom_404_page_id_search' );
		await search.fill( 'PressWOW Custom' );
		await expect(
			page.getByRole( 'option', {
				name: /PressWOW Custom 404 Target.*Private/,
			} )
		).toBeVisible();
		await page
			.getByRole( 'option', {
				name: /PressWOW Custom 404 Target.*Private/,
			} )
			.click();

		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await expect( page ).toHaveURL( /pwmisc_saved=1/ );
		await expect( search ).toHaveValue( /PressWOW Custom 404 Target/ );
	} );

	test( 'shows the group side-alignment controls in the block editor', async ( {
		page,
		admin,
		editor,
	} ) => {
		await admin.createNewPost( { title: 'PressWOW Editor Smoke' } );
		await editor.insertBlock( {
			name: 'core/group',
			attributes: { align: 'left', sideAlignWidth: 50 },
			innerBlocks: [
				{
					name: 'core/paragraph',
					attributes: { content: 'Aligned group content.' },
				},
			],
		} );

		await editor.openDocumentSettingsSidebar();
		await expect(
			page.getByRole( 'heading', { name: 'Side Alignment' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'slider', { name: 'Width' } )
		).toBeVisible();
	} );

	test( 'shows post editor integrations for depublication, TOC, and dynamic blocks', async ( {
		page,
		admin,
		editor,
	} ) => {
		await admin.createNewPost( { title: 'PressWOW Editor Integrations' } );

		await editor.openDocumentSettingsSidebar();
		const settingsRegion = page.getByRole( 'region', {
			name: 'Editor settings',
		} );
		const depublicationPanel = settingsRegion.locator(
			'.pwmisc-depublication-panel'
		);
		await expect(
			depublicationPanel.getByRole( 'heading', { name: 'Depublication' } )
		).toBeVisible();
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
		await expect(
			page.getByRole( 'radio', { name: "Don't plan" } ).first()
		).toBeChecked();

		await editor.insertBlock( {
			name: 'pwmisc/latest-youtube-video',
		} );
		await expect(
			editor.canvas.getByText( 'Latest YouTube Video' )
		).toBeVisible();
		await expect( editor.canvas.getByLabel( 'Channel ID' ) ).toBeVisible();

		await editor.insertBlock( {
			name: 'core/heading',
			attributes: { content: 'TOC controlled heading' },
		} );
		await openBlockSettingsSidebar( page, editor );

		const advancedPanel = page.getByRole( 'button', { name: 'Advanced' } );
		if (
			await advancedPanel
				.getAttribute( 'aria-expanded' )
				.then( ( value ) => value === 'false' )
				.catch( () => false )
		) {
			await advancedPanel.click();
		}

		await expect(
			page.getByLabel( 'Exclude from Table of Contents' )
		).toBeVisible();
	} );

	test( 'shows popup editor panels and renders a matching frontend popup template', async ( {
		page,
		admin,
		editor,
		requestUtils,
	} ) => {
		await admin.createNewPost( {
			postType: 'pwmisc_popup',
			title: 'PressWOW Popup Editor',
		} );
		await editor.openDocumentSettingsSidebar();

		for ( const panel of [
			'Popup settings',
			'Popup styles',
			'Triggers',
			'Targeting',
			'Frequency & Priority',
		] ) {
			await expect(
				page.getByRole( 'heading', { name: panel } )
			).toBeVisible();
		}

		const popup = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pwmisc_popup',
			data: {
				title: 'PressWOW Frontend Popup',
				status: 'publish',
				content: '<p>Frontend popup body.</p>',
				meta: {
					_pwmisc_popup_triggers: [ 'time_delay' ],
					_pwmisc_popup_time_delay: 0,
					_pwmisc_popup_show_on: 'all_pages',
					_pwmisc_popup_frequency: 'every_visit',
					_pwmisc_popup_priority: 10,
				},
			},
		} );

		await page.goto( '/' );
		await expect(
			page.locator( `template#pwmisc-popup-tpl-${ popup.id }` )
		).toHaveAttribute( 'data-popup-id', String( popup.id ) );
		const inlineScript = await page
			.locator( '#pwmisc-popup-inline' )
			.evaluate( ( element ) => element.textContent || '' );
		expect( inlineScript ).toContain( `"id":${ popup.id }` );
	} );
} );
