const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
} = require( '../helpers' );

async function createPopup( requestUtils, meta = {} ) {
	return requestUtils.rest( {
		method: 'POST',
		path: '/wp/v2/pwmisc_popup',
		data: {
			title: 'Anchor form',
			status: 'publish',
			content: '<p>Anchor form content</p>',
			meta: {
				_pwmisc_popup_triggers: [ 'anchor' ],
				_pwmisc_popup_anchor: 'contact-form',
				...meta,
			},
		},
	} );
}

test.describe( 'Popup anchors and theme styling', () => {
	let browserErrors;
	test.beforeEach( async ( { requestUtils, page } ) => {
		browserErrors = [];
		page.on( 'pageerror', ( error ) =>
			browserErrors.push( error.message )
		);
		page.on( 'requestfailed', ( request ) => {
			if ( request.url().includes( '/presswow-' ) ) {
				browserErrors.push( request.url() );
			}
		} );
		page.on( 'response', ( response ) => {
			if (
				response.url().includes( '/presswow-' ) &&
				response.status() >= 400
			) {
				browserErrors.push(
					`${ response.status() } ${ response.url() }`
				);
			}
		} );
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await requestUtils.deleteAllPosts();
	} );
	test.afterEach( () => expect( browserErrors ).toEqual( [] ) );

	test( 'opens and reopens anchors despite frequency and automatic priority', async ( {
		page,
		requestUtils,
	} ) => {
		await createPopup( requestUtils, {
			_pwmisc_popup_triggers: [ 'time_delay' ],
			_pwmisc_popup_time_delay: 0,
			_pwmisc_popup_priority: 1,
		} );
		const popup = await createPopup( requestUtils, {
			_pwmisc_popup_anchor: '#contact-form',
			_pwmisc_popup_frequency: 'once_ever',
			_pwmisc_popup_priority: 100,
		} );
		const post = await requestUtils.createPost( {
			title: 'Anchor landing',
			status: 'publish',
			content: '<p><a href="#contact-form">Open contact form</a></p>',
		} );
		const url = new URL( post.link );
		url.searchParams.set( 'campaign', 'popup-test' );
		await page.goto( url.href );
		const active = page.locator( '.pwmisc-popup--active' );
		await expect( active ).toHaveCount( 1 );
		await page.evaluate( ( id ) => {
			localStorage.setItem( `pwmisc_popup_${ id }_seen`, '1' );
			window.location.hash = 'contact-form';
		}, popup.id );
		await expect( active ).toHaveAttribute(
			'data-popup-id',
			String( popup.id )
		);
		await expect( active ).toHaveCount( 1 );
		await page.keyboard.press( 'Escape' );
		await expect( active ).toHaveCount( 0 );
		await expect( page ).toHaveURL( url.href );
		await page.getByRole( 'link', { name: 'Open contact form' } ).click();
		await expect( active ).toHaveAttribute(
			'data-popup-id',
			String( popup.id )
		);
		await page.reload();
		await expect( active ).toHaveAttribute(
			'data-popup-id',
			String( popup.id )
		);
		await expect( active ).toHaveCount( 1 );
		await active.getByRole( 'button', { name: 'Close popup' } ).click();
		await expect( page ).toHaveURL( url.href );
		expect(
			await page.evaluate(
				( id ) =>
					localStorage.getItem( `pwmisc_popup_${ id }_pending` ),
				popup.id
			)
		).toBeNull();
	} );

	test( 'theme styles win unless presentation overrides are enabled', async ( {
		page,
		requestUtils,
	} ) => {
		const popup = await createPopup( requestUtils, {
			_pwmisc_popup_width_desktop: 900,
			_pwmisc_popup_close_button_color: '#ff0000',
			_pwmisc_popup_overlay_color: '#ff0000',
			_pwmisc_popup_rounded_corners: false,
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
		await close.hover();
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
	} );

	test( 'one override leaves other styles inherited and desktop overrides do not leak into mobile', async ( {
		page,
		requestUtils,
	} ) => {
		const popup = await createPopup( requestUtils, {
			_pwmisc_popup_style_overrides: [ 'close_button_color' ],
			_pwmisc_popup_close_button_color: '#ff0000',
			_pwmisc_popup_overlay_color: '#ff0000',
			_pwmisc_popup_rounded_corners: false,
			_pwmisc_popup_width_desktop: 900,
			_pwmisc_popup_position_desktop: 'top-right',
			_pwmisc_popup_position_mobile: 'middle',
		} );
		const post = await requestUtils.createPost( {
			title: 'Responsive landing',
			status: 'publish',
		} );
		await page.setViewportSize( { width: 1280, height: 900 } );
		await page.goto( `${ post.link }#contact-form` );
		const inner = page.locator( '.pwmisc-popup__inner' );
		await page.addStyleTag( {
			content:
				'.pwmisc-popup__inner { max-width: 700px; border-radius: 24px; } .pwmisc-popup__overlay { background-color: rgb(0, 0, 128); }',
		} );
		await expect(
			page.getByRole( 'button', { name: 'Close popup' } )
		).toHaveCSS( 'color', 'rgb(255, 0, 0)' );
		await expect( inner ).toHaveCSS( 'max-width', '700px' );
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
						'position_desktop',
						'position_mobile',
					],
				},
			},
		} );
		await page.reload();
		const container = page.locator( '.pwmisc-popup--active' );
		await expect( inner ).toHaveCSS( 'max-width', '900px' );
		await expect( container ).toHaveCSS(
			'align-items',
			/^(?:flex|flow)-start$/
		);
		await expect( container ).toHaveCSS(
			'justify-content',
			/^(?:flex|flow)-end$/
		);
		await page.setViewportSize( { width: 390, height: 844 } );
		await expect( inner ).toHaveCSS( 'max-width', '100%' );
		await expect( container ).toHaveCSS( 'align-items', 'center' );
		await expect( container ).toHaveCSS( 'justify-content', 'center' );
		expect( ( await inner.boundingBox() ).width ).toBeLessThanOrEqual(
			390
		);
	} );

	test( 'records asset and browser health across frontend, editor, administration, media and login', async ( {
		page,
		requestUtils,
		admin,
	}, testInfo ) => {
		const popup = await createPopup( requestUtils );
		const post = await requestUtils.createPost( {
			title: 'Asset landing',
			status: 'publish',
		} );
		const pages = [
			[ 'frontend', `${ post.link }#contact-form` ],
			[ 'editor', `/wp-admin/post.php?post=${ popup.id }&action=edit` ],
			[ 'administration', '/wp-admin/tools.php' ],
			[ 'media', '/wp-admin/upload.php' ],
			[ 'login', '/wp-login.php' ],
		];
		const measurements = [];
		for ( const [ name, url ] of pages ) {
			if ( name === 'editor' ) {
				await admin.editPost( popup.id );
				await expect(
					page.locator( '.pwmisc-popup-panel' ).first()
				).toBeVisible();
			} else {
				await page.goto( url );
			}
			await page.waitForLoadState( 'load' );
			const metrics = await page.evaluate( () => {
				const tags = [
					...document.querySelectorAll(
						'script, link[rel="stylesheet"]'
					),
				].filter( ( tag ) =>
					/presswow-|pwmisc/.test(
						`${ tag.id } ${ tag.src || tag.href || '' }`
					)
				);
				const scripts = tags.filter(
					( tag ) => tag.tagName === 'SCRIPT'
				);
				const resources = performance
					.getEntriesByType( 'resource' )
					.filter( ( entry ) => entry.name.includes( '/presswow-' ) );
				return {
					assetTags: tags.length,
					localUncompressedBytes:
						resources.reduce(
							( total, entry ) => total + entry.decodedBodySize,
							0
						) +
						scripts
							.filter( ( tag ) => ! tag.src )
							.reduce(
								( total, tag ) =>
									total +
									new TextEncoder().encode( tag.textContent )
										.length,
								0
							),
					scriptsWithoutDeferOrAsync: scripts.filter(
						( tag ) => ! tag.defer && ! tag.async
					).length,
				};
			} );
			measurements.push( { page: name, ...metrics } );
			await page.screenshot( {
				path: testInfo.outputPath( `${ name }.png` ),
			} );
		}
		await testInfo.attach( 'popup-asset-measurements', {
			body: JSON.stringify( measurements, null, 2 ),
			contentType: 'application/json',
		} );
	} );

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
			window.wp.data
				.select( 'core/editor' )
				.getEditedPostAttribute( 'meta' )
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

	test( 'native controls inherit inactive values without dirtying the post', async ( {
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
			_pwmisc_popup_overlay_color: '#ff0000',
		} );
		await openPopupEditor( page, admin, editor, popup.id );
		for ( const label of [
			'Desktop position',
			'Mobile position',
			'Corners',
		] ) {
			await expect(
				page.getByRole( 'combobox', { name: label, exact: true } )
			).toHaveValue( '' );
		}
		await expect(
			page.getByRole( 'textbox', { name: 'Width', exact: true } )
		).toHaveValue( '' );
		await expect(
			page.getByRole( 'textbox', { name: 'Width', exact: true } )
		).toHaveAttribute( 'placeholder', 'Default' );
		await expect(
			page.getByRole( 'checkbox', { name: /Override/ } )
		).toHaveCount( 0 );
		await page
			.getByRole( 'button', { name: 'Layout options', exact: true } )
			.click();
		await expect(
			page.getByRole( 'menuitem', { name: 'Reset all', exact: true } )
		).toHaveAttribute( 'aria-disabled', 'true' );
		await page.keyboard.press( 'Escape' );
		await page
			.getByRole( 'button', { name: 'Overlay', exact: true } )
			.click();
		await expect(
			page
				.locator(
					'.block-editor-panel-color-gradient-settings__dropdown-content'
				)
				.getByRole( 'option' )
				.first()
		).toBeVisible();
		await page.keyboard.press( 'Escape' );
		expect(
			await page.evaluate( () =>
				window.wp.data.select( 'core/editor' ).isEditedPostDirty()
			)
		).toBe( false );
		expect(
			( await editedMeta( page ) )._pwmisc_popup_style_overrides
		).toEqual( [] );
	} );

	test( 'editor spaces native controls and persists explicit styles and anchor settings', async ( {
		page,
		requestUtils,
		admin,
		editor,
	} ) => {
		const popup = await createPopup( requestUtils );
		await openPopupEditor( page, admin, editor, popup.id );
		await page
			.getByRole( 'textbox', { name: 'Width', exact: true } )
			.fill( '850' );
		await page
			.getByRole( 'textbox', { name: 'Width', exact: true } )
			.press( 'Enter' );
		await page
			.getByRole( 'combobox', { name: 'Desktop position', exact: true } )
			.selectOption( 'top-right' );
		await page
			.getByRole( 'combobox', { name: 'Mobile position', exact: true } )
			.selectOption( 'middle' );
		await page
			.getByRole( 'combobox', { name: 'Corners', exact: true } )
			.selectOption( 'square' );
		const controls = [];
		for ( const name of [
			'Show background overlay',
			'Show close button',
			'Close on outside click',
		] ) {
			controls.push(
				await page
					.getByRole( 'checkbox', { name, exact: true } )
					.boundingBox()
			);
		}
		for ( let index = 1; index < controls.length; index++ ) {
			expect(
				controls[ index ].y -
					controls[ index - 1 ].y -
					controls[ index - 1 ].height
			).toBeGreaterThanOrEqual( 16 );
		}
		const desktop = await page
			.getByRole( 'combobox', { name: 'Desktop position', exact: true } )
			.boundingBox();
		const mobile = await page
			.getByRole( 'combobox', { name: 'Mobile position', exact: true } )
			.boundingBox();
		expect( mobile.y - desktop.y - desktop.height ).toBeGreaterThanOrEqual(
			16
		);
		await page
			.getByRole( 'button', { name: 'Close button', exact: true } )
			.scrollIntoViewIfNeeded();
		await page.screenshot( {
			path: test.info().outputPath( 'native-popup-styles.png' ),
		} );
		await openPanels( page, editor, [ 'Triggers' ] );
		await page
			.getByRole( 'textbox', { name: 'Anchor', exact: true } )
			.fill( 'editor-form' );
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/editor' ).savePost()
		);
		await page.reload();
		await openPanels( page, editor, [ 'Popup styles' ] );
		await expect(
			page.getByRole( 'textbox', { name: 'Width', exact: true } )
		).toHaveValue( '850' );
		await expect(
			page.getByRole( 'combobox', { name: 'Corners', exact: true } )
		).toHaveValue( 'square' );
		const saved = await requestUtils.rest( {
			path: `/wp/v2/pwmisc_popup/${ popup.id }?context=edit`,
		} );
		expect( saved.meta._pwmisc_popup_style_overrides ).toEqual(
			expect.arrayContaining( [
				'width_desktop',
				'position_desktop',
				'position_mobile',
				'rounded_corners',
			] )
		);
		expect( saved.meta._pwmisc_popup_width_desktop ).toBe( 850 );
		expect( saved.meta._pwmisc_popup_rounded_corners ).toBe( false );
		expect( saved.meta._pwmisc_popup_anchor ).toBe( 'editor-form' );
	} );

	test( 'individual and group resets preserve saved values and other settings', async ( {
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
			_pwmisc_popup_overlay_color: '#ff0000',
			_pwmisc_popup_style_overrides: [
				'width_desktop',
				'position_desktop',
				'position_mobile',
				'rounded_corners',
				'overlay_color',
			],
		} );
		await openPopupEditor( page, admin, editor, popup.id );
		const initial = await editedMeta( page );
		await resetStyle( page, 'Layout', 'Width' );
		await expect(
			page.getByRole( 'textbox', { name: 'Width', exact: true } )
		).toHaveValue( '' );
		expect( await editedMeta( page ) ).toEqual( {
			...initial,
			_pwmisc_popup_style_overrides:
				initial._pwmisc_popup_style_overrides.filter(
					( value ) => value !== 'width_desktop'
				),
		} );
		await resetStyle( page, 'Layout' );
		expect( await editedMeta( page ) ).toEqual( {
			...initial,
			_pwmisc_popup_style_overrides: [ 'overlay_color' ],
		} );
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/editor' ).savePost()
		);
		await page.reload();
		await openPanels( page, editor, [ 'Popup styles' ] );
		await expect(
			page.getByRole( 'combobox', { name: 'Corners', exact: true } )
		).toHaveValue( '' );
		const saved = await requestUtils.rest( {
			path: `/wp/v2/pwmisc_popup/${ popup.id }?context=edit`,
		} );
		expect( saved.meta._pwmisc_popup_width_desktop ).toBe( 900 );
		expect( saved.meta._pwmisc_popup_style_overrides ).toEqual( [
			'overlay_color',
		] );
	} );

	test( 'theme palette selection clears individually and color reset includes hidden settings', async ( {
		page,
		requestUtils,
		admin,
		editor,
	} ) => {
		const popup = await createPopup( requestUtils, {
			_pwmisc_popup_style_overrides: [
				'width_desktop',
				'close_button_color',
			],
			_pwmisc_popup_close_button_color: '#ff0000',
		} );
		await openPopupEditor( page, admin, editor, popup.id );
		const overlay = page.getByRole( 'button', {
			name: 'Overlay',
			exact: true,
		} );
		const overlayItem = page
			.locator(
				'.block-editor-tools-panel-color-gradient-settings__item'
			)
			.filter( { has: overlay } );
		await overlay.click();
		const palette = page.locator(
			'.block-editor-panel-color-gradient-settings__dropdown-content'
		);
		await page.screenshot( {
			path: test.info().outputPath( 'native-color-palette.png' ),
		} );
		await palette.getByRole( 'option' ).first().click();
		await page.keyboard.press( 'Escape' );
		await expect
			.poll(
				async () =>
					( await editedMeta( page ) )._pwmisc_popup_style_overrides
			)
			.toContain( 'overlay_color' );
		const selectedColor = ( await editedMeta( page ) )
			._pwmisc_popup_overlay_color;
		expect( selectedColor ).toBeTruthy();
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/editor' ).savePost()
		);
		await page.reload();
		await openPanels( page, editor, [ 'Popup settings', 'Popup styles' ] );
		expect( ( await editedMeta( page ) )._pwmisc_popup_overlay_color ).toBe(
			selectedColor
		);
		expect(
			( await editedMeta( page ) )._pwmisc_popup_style_overrides
		).toContain( 'overlay_color' );
		await overlayItem
			.getByRole( 'button', { name: 'Reset', exact: true } )
			.click();
		expect(
			( await editedMeta( page ) )._pwmisc_popup_style_overrides
		).toEqual( [ 'width_desktop', 'close_button_color' ] );
		expect( ( await editedMeta( page ) )._pwmisc_popup_overlay_color ).toBe(
			selectedColor
		);
		await overlay.click();
		await palette.getByRole( 'option' ).first().click();
		await page.keyboard.press( 'Escape' );
		await page
			.getByRole( 'checkbox', {
				name: 'Show background overlay',
				exact: true,
			} )
			.uncheck();
		await expect( overlay ).toHaveCount( 0 );
		await page
			.getByRole( 'checkbox', { name: 'Show close button', exact: true } )
			.uncheck();
		const beforeReset = await editedMeta( page );
		await resetStyle( page, 'Color' );
		expect( await editedMeta( page ) ).toEqual( {
			...beforeReset,
			_pwmisc_popup_style_overrides: [ 'width_desktop' ],
		} );
		await page
			.getByRole( 'checkbox', {
				name: 'Show background overlay',
				exact: true,
			} )
			.check();
		await expect( overlay ).toBeVisible();
		await expect(
			overlayItem.getByRole( 'button', { name: 'Reset', exact: true } )
		).toHaveCount( 0 );
	} );

	test( 'empty color override flags can still be reset', async ( {
		page,
		requestUtils,
		admin,
		editor,
	} ) => {
		const popup = await createPopup( requestUtils, {
			_pwmisc_popup_style_overrides: [
				'overlay_color',
				'close_button_color',
			],
			_pwmisc_popup_overlay_color: '',
			_pwmisc_popup_close_button_color: '',
		} );
		await openPopupEditor( page, admin, editor, popup.id );
		await resetStyle( page, 'Color', 'Close button' );
		expect(
			( await editedMeta( page ) )._pwmisc_popup_style_overrides
		).toEqual( [ 'overlay_color' ] );
		await resetStyle( page, 'Color' );
		expect(
			( await editedMeta( page ) )._pwmisc_popup_style_overrides
		).toEqual( [] );
	} );

	test( 'width clamps bounds and clearing restores theme inheritance', async ( {
		page,
		requestUtils,
		admin,
		editor,
	} ) => {
		const popup = await createPopup( requestUtils );
		await openPopupEditor( page, admin, editor, popup.id );
		const width = page.getByRole( 'textbox', {
			name: 'Width',
			exact: true,
		} );
		for ( const [ input, expected ] of [
			[ '100', 200 ],
			[ '1800', 1600 ],
			[ '850', 850 ],
		] ) {
			await width.fill( input );
			await width.press( 'Enter' );
			await expect
				.poll(
					async () =>
						( await editedMeta( page ) )._pwmisc_popup_width_desktop
				)
				.toBe( expected );
		}
		await width.fill( '' );
		await width.press( 'Tab' );
		await expect( width ).toHaveValue( '' );
		expect(
			( await editedMeta( page ) )._pwmisc_popup_style_overrides
		).not.toContain( 'width_desktop' );
		expect( ( await editedMeta( page ) )._pwmisc_popup_width_desktop ).toBe(
			850
		);
	} );

	test( 'undo and redo restore a value together with its override status', async ( {
		page,
		requestUtils,
		admin,
		editor,
	} ) => {
		const popup = await createPopup( requestUtils, {
			_pwmisc_popup_rounded_corners: true,
		} );
		await openPopupEditor( page, admin, editor, popup.id );
		const initial = await editedMeta( page );
		const corners = page.getByRole( 'combobox', {
			name: 'Corners',
			exact: true,
		} );
		await corners.selectOption( 'square' );
		const edited = {
			...initial,
			_pwmisc_popup_rounded_corners: false,
			_pwmisc_popup_style_overrides: [ 'rounded_corners' ],
		};
		expect( await editedMeta( page ) ).toEqual( edited );
		await page.getByRole( 'button', { name: 'Undo', exact: true } ).click();
		await expect( corners ).toHaveValue( '' );
		expect( await editedMeta( page ) ).toEqual( initial );
		await page.getByRole( 'button', { name: 'Redo', exact: true } ).click();
		await expect( corners ).toHaveValue( 'square' );
		expect( await editedMeta( page ) ).toEqual( edited );
	} );
} );
