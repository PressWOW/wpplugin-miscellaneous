/**
 * Popup E2E tests covering automatic triggers, anchors, accessibility, theme cascade, and editor styles.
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

async function createPopup(
	requestUtils,
	meta = {},
	content = '<p>Popup content</p>',
	title = 'Contact us'
) {
	return requestUtils.rest( {
		method: 'POST',
		path: '/wp/v2/pwmisc_popup',
		data: {
			title,
			status: 'publish',
			content,
			meta: {
				_pwmisc_popup_triggers: [ 'anchor' ],
				_pwmisc_popup_anchor: 'contact-form',
				...meta,
			},
		},
	} );
}

async function openPanels( page, editor, titles ) {
	await editor.openDocumentSettingsSidebar();
	for ( const title of titles ) {
		const button = page
			.locator( '.pwmisc-popup-panel' )
			.getByRole( 'button', { name: title, exact: true } );
		if ( ( await button.getAttribute( 'aria-expanded' ) ) !== 'true' ) {
			await button.click();
		}
	}
}

async function openPopupEditor( page, admin, editor, id ) {
	await admin.visitAdminPage( `post.php?post=${ id }&action=edit` );
	await page.waitForFunction( () =>
		window.wp?.data?.select( 'core/editor' )?.getCurrentPostId()
	);
	await page.evaluate( () =>
		window.wp.data
			.dispatch( 'core/preferences' )
			.set( 'core/edit-post', 'welcomeGuide', false )
	);
	await openPanels( page, editor, [ 'Popup settings', 'Popup styles' ] );
}

async function editedMeta( page ) {
	return page.evaluate( () =>
		window.wp.data.select( 'core/editor' ).getEditedPostAttribute( 'meta' )
	);
}

async function resetStyle( page, group, setting = 'all' ) {
	await page
		.getByRole( 'button', { name: `${ group } options`, exact: true } )
		.click();
	await page
		.getByRole( 'menuitem', {
			name:
				setting === 'all'
					? 'Reset all'
					: `${ setting }, reset to default`,
			exact: true,
		} )
		.click();
	await page.keyboard.press( 'Escape' );
}

test.describe( 'Popup', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		await resetMiscellaneousState( requestUtils, {
			delete_post_types: [ 'post' ],
		} );
	} );

	test( 'opens timed popup respecting once-ever frequency and reopens anchors without mutating storage', async ( {
		page,
		requestUtils,
	} ) => {
		const timed = await createPopup( requestUtils, {
			_pwmisc_popup_triggers: [ 'time_delay' ],
			_pwmisc_popup_time_delay: 0,
			_pwmisc_popup_frequency: 'once_ever',
			_pwmisc_popup_priority: 1,
		} );
		const anchor = await createPopup( requestUtils, {
			_pwmisc_popup_anchor: '#contact-form',
			_pwmisc_popup_frequency: 'once_ever',
			_pwmisc_popup_priority: 100,
		} );
		const post = await requestUtils.createPost( {
			title: 'Popup landing',
			status: 'publish',
			content: '<p><a href="#contact-form">Open contact form</a></p>',
		} );

		const url = new URL( post.link );
		url.searchParams.set( 'campaign', 'popup-test' );
		await page.goto( url.href );

		const active = page.locator( '.pwmisc-popup--active' );
		await expect( active ).toHaveAttribute(
			'data-popup-id',
			String( timed.id )
		);
		await active.getByRole( 'button', { name: 'Close popup' } ).click();
		await expect( active ).toHaveCount( 0 );

		// Timed once-ever popup stays closed on reload.
		await page.reload();
		await expect(
			page.locator( `.pwmisc-popup[data-popup-id="${ timed.id }"]` )
		).toHaveCount( 0 );

		// Anchor popup opens even when marked seen, preserves query params on close, and reopens repeatedly.
		await page.evaluate( ( id ) => {
			localStorage.setItem( `pwmisc_popup_${ id }_seen`, '1' );
		}, anchor.id );
		await page.getByRole( 'link', { name: 'Open contact form' } ).click();
		await expect( active ).toHaveAttribute(
			'data-popup-id',
			String( anchor.id )
		);
		await page.keyboard.press( 'Escape' );
		await expect( active ).toHaveCount( 0 );
		await expect( page ).toHaveURL( url.href );

		await page.getByRole( 'link', { name: 'Open contact form' } ).click();
		await page.reload();
		await expect( active ).toHaveAttribute(
			'data-popup-id',
			String( anchor.id )
		);
		await active.getByRole( 'button', { name: 'Close popup' } ).click();
		await expect( page ).toHaveURL( url.href );
		expect(
			await page.evaluate(
				( id ) =>
					localStorage.getItem( `pwmisc_popup_${ id }_pending` ),
				anchor.id
			)
		).toBeNull();
	} );

	test( 'names modal, contains keyboard focus, restores invoker, and scrolls cleanly at 320px', async ( {
		page,
		requestUtils,
	} ) => {
		await createPopup(
			requestUtils,
			{ _pwmisc_popup_anchor: 'accessible-popup' },
			`<h2>Speak to our team</h2>${ '<p>Long popup content for narrow viewport testing.</p>'.repeat(
				35
			) }<a href="#final-action">Final action</a>`
		);
		const post = await requestUtils.createPost( {
			title: 'Accessible landing',
			status: 'publish',
			content:
				'<p><a href="#accessible-popup">Open enquiry</a></p><p><a href="#bg">Background</a></p>',
		} );

		await page.goto( post.link );
		const invoker = page.getByRole( 'link', { name: 'Open enquiry' } );
		await invoker.click();

		const dialog = page.getByRole( 'dialog', {
			name: 'Speak to our team',
		} );
		await expect( dialog ).toBeVisible();
		expect(
			await dialog.evaluate( ( el ) => el.matches( ':modal' ) )
		).toBe( true );
		await expect( dialog.getByRole( 'heading' ) ).toBeFocused();

		const close = dialog.getByRole( 'button', { name: 'Close popup' } );
		const finalLink = dialog.getByRole( 'link', { name: 'Final action' } );
		await finalLink.focus();
		await page.keyboard.press( 'Tab' );
		await expect( close ).toBeFocused();
		await page.keyboard.press( 'Shift+Tab' );
		await expect( finalLink ).toBeFocused();

		// 320px viewport keeps close button >=44px, reachable, and avoids horizontal overflow.
		await page.setViewportSize( { width: 320, height: 600 } );
		const box = await close.boundingBox();
		expect( box.width ).toBeGreaterThanOrEqual( 44 );
		expect( box.height ).toBeGreaterThanOrEqual( 44 );
		// Move focus away first so focusing finalLink triggers browser scroll-into-view after viewport resize.
		await close.focus();
		await finalLink.focus();
		await expect( finalLink ).toBeInViewport();
		await expect( close ).toBeInViewport();
		expect(
			await page.evaluate(
				() => document.documentElement.scrollWidth <= window.innerWidth
			)
		).toBe( true );

		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toBeHidden();
		await expect( invoker ).toBeFocused();
	} );

	test( 'enforces nonmodal background interaction and locked non-dismissible mode', async ( {
		page,
		requestUtils,
	} ) => {
		await createPopup(
			requestUtils,
			{
				_pwmisc_popup_anchor: 'nonmodal',
				_pwmisc_popup_show_overlay: false,
				_pwmisc_popup_close_on_outside: false,
			},
			'<p>Nonmodal content without heading.</p>',
			'Nonmodal title'
		);
		await createPopup(
			requestUtils,
			{
				_pwmisc_popup_anchor: 'locked',
				_pwmisc_popup_show_overlay: true,
				_pwmisc_popup_show_close_button: false,
				_pwmisc_popup_close_on_outside: false,
			},
			'<h2>Locked notice</h2>'
		);
		const post = await requestUtils.createPost( {
			title: 'Modes landing',
			status: 'publish',
			content: '<p><a href="#bg">Background action</a></p>',
		} );

		await page.goto( `${ post.link }#nonmodal` );
		const nonmodal = page.getByRole( 'dialog', { name: 'Nonmodal title' } );
		await expect( nonmodal ).toBeVisible();
		expect(
			await nonmodal.evaluate( ( el ) => el.matches( ':modal' ) )
		).toBe( false );
		const bg = page.getByRole( 'link', { name: 'Background action' } );
		await bg.focus();
		await expect( bg ).toBeFocused();
		await expect( nonmodal ).toBeVisible();

		await page.goto( `${ post.link }#locked` );
		const locked = page.getByRole( 'dialog', { name: 'Locked notice' } );
		await expect( locked ).toBeVisible();
		await expect(
			locked.getByRole( 'button', { name: 'Close popup' } )
		).toHaveCount( 0 );
		await page.mouse.click( 5, 200 );
		await page.keyboard.press( 'Escape' );
		await page.evaluate( () => {
			window.location.hash = 'nonmodal';
		} );
		await expect( locked ).toBeVisible();
	} );

	test( 'theme styles win by default, explicit overrides apply, and desktop width does not leak to mobile', async ( {
		page,
		requestUtils,
	} ) => {
		const popup = await createPopup( requestUtils, {
			_pwmisc_popup_width_desktop: 900,
			_pwmisc_popup_close_button_color: '#ff0000',
			_pwmisc_popup_overlay_color: '#ff0000',
			_pwmisc_popup_rounded_corners: false,
			_pwmisc_popup_position_desktop: 'top-right',
			_pwmisc_popup_position_mobile: 'middle',
		} );
		const post = await requestUtils.createPost( {
			title: 'Theme landing',
			status: 'publish',
		} );

		await page.setViewportSize( { width: 1280, height: 900 } );
		const applyTheme = () =>
			page.evaluate( () => {
				const style = document.createElement( 'style' );
				style.textContent =
					'.pwmisc-popup__close { color: rgb(0, 128, 0); } .pwmisc-popup__inner { max-width: 720px; border-radius: 24px; } .pwmisc-popup__overlay { background-color: rgb(0, 0, 128); }';
				document.head.prepend( style );
			} );

		await page.goto( `${ post.link }#contact-form` );
		await applyTheme();
		const close = page.getByRole( 'button', { name: 'Close popup' } );
		const inner = page.locator( '.pwmisc-popup__inner' );
		await expect( close ).toHaveCSS( 'color', 'rgb(0, 128, 0)' );
		await expect( inner ).toHaveCSS( 'max-width', '720px' );
		await expect( inner ).toHaveCSS( 'border-radius', '24px' );
		await expect( page.locator( '.pwmisc-popup__overlay' ) ).toHaveCSS(
			'background-color',
			'rgb(0, 0, 128)'
		);

		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/pwmisc_popup/${ popup.id }`,
			data: {
				meta: {
					_pwmisc_popup_style_overrides: [
						'width_desktop',
						'close_button_color',
						'overlay_color',
						'rounded_corners',
						'position_desktop',
						'position_mobile',
					],
				},
			},
		} );
		await page.reload();
		await applyTheme();
		await expect( close ).toHaveCSS( 'color', 'rgb(255, 0, 0)' );
		await expect( inner ).toHaveCSS( 'max-width', '900px' );
		await expect( inner ).toHaveCSS( 'border-radius', '0px' );
		await expect( page.locator( '.pwmisc-popup__overlay' ) ).toHaveCSS(
			'background-color',
			'rgb(255, 0, 0)'
		);

		// Without injected desktop theme CSS, mobile viewport does not leak desktop 900px width.
		await page.reload();
		await page.setViewportSize( { width: 390, height: 844 } );
		await expect( inner ).toHaveCSS( 'max-width', '100%' );
		expect( ( await inner.boundingBox() ).width ).toBeLessThanOrEqual(
			390
		);
	} );

	test( 'editor inherits defaults cleanly, clamps width, saves styles and anchor, and supports reset and undo/redo', async ( {
		page,
		requestUtils,
		admin,
		editor,
	} ) => {
		const popup = await createPopup( requestUtils, {
			_pwmisc_popup_width_desktop: 900,
			_pwmisc_popup_position_desktop: 'top-right',
			_pwmisc_popup_position_mobile: 'middle',
			_pwmisc_popup_rounded_corners: false,
		} );

		await openPopupEditor( page, admin, editor, popup.id );

		// Inactive saved styles display as inherited without dirtying the post.
		const width = page.getByRole( 'textbox', {
			name: 'Width',
			exact: true,
		} );
		const corners = page.getByRole( 'combobox', {
			name: 'Corners',
			exact: true,
		} );
		await expect( width ).toHaveValue( '' );
		await expect( corners ).toHaveValue( '' );
		expect(
			await page.evaluate( () =>
				window.wp.data.select( 'core/editor' ).isEditedPostDirty()
			)
		).toBe( false );

		// Width clamps [200, 1600] and persists explicit overrides + anchor.
		await width.fill( '100' );
		await width.press( 'Enter' );
		await expect
			.poll(
				async () =>
					( await editedMeta( page ) )._pwmisc_popup_width_desktop
			)
			.toBe( 200 );

		await width.fill( '850' );
		await width.press( 'Enter' );
		await expect
			.poll(
				async () =>
					( await editedMeta( page ) )._pwmisc_popup_width_desktop
			)
			.toBe( 850 );
		await corners.selectOption( 'square' );

		// Undo and redo restore value + override state together.
		const afterSquare = await editedMeta( page );
		await page.getByRole( 'button', { name: 'Undo', exact: true } ).click();
		await expect( corners ).toHaveValue( '' );
		await page.getByRole( 'button', { name: 'Redo', exact: true } ).click();
		await expect( corners ).toHaveValue( 'square' );
		expect( await editedMeta( page ) ).toEqual( afterSquare );

		// Color palette override + save + reload.
		const overlayBtn = page.getByRole( 'button', {
			name: 'Overlay',
			exact: true,
		} );
		await overlayBtn.click();
		await page
			.locator(
				'.block-editor-panel-color-gradient-settings__dropdown-content'
			)
			.getByRole( 'option' )
			.first()
			.click();
		await page.keyboard.press( 'Escape' );

		await openPanels( page, editor, [ 'Triggers' ] );
		await page
			.getByRole( 'textbox', { name: 'Anchor', exact: true } )
			.fill( 'editor-form' );
		await savePost( page );
		await page.reload();
		await openPanels( page, editor, [ 'Popup styles' ] );
		await expect( width ).toHaveValue( '850' );

		// Resetting Layout removes layout overrides while preserving color override & saved values.
		await resetStyle( page, 'Layout' );
		expect(
			( await editedMeta( page ) )._pwmisc_popup_style_overrides
		).toEqual( [ 'overlay_color' ] );
		expect( ( await editedMeta( page ) )._pwmisc_popup_width_desktop ).toBe(
			850
		);
		expect( ( await editedMeta( page ) )._pwmisc_popup_anchor ).toBe(
			'editor-form'
		);
	} );
} );
