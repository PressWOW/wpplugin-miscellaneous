const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
} = require( '../helpers' );

async function createPopup(
	requestUtils,
	meta = {},
	content,
	title = 'Contact us'
) {
	return requestUtils.rest( {
		method: 'POST',
		path: '/wp/v2/pwmisc_popup',
		data: {
			title,
			status: 'publish',
			content:
				content ||
				'<h2>Speak to our team</h2><a href="#first-action">First action</a><a href="#last-action">Last action</a>',
			meta: {
				_pwmisc_popup_triggers: [ 'anchor' ],
				_pwmisc_popup_anchor: 'accessible-popup',
				...meta,
			},
		},
	} );
}

async function createLanding( requestUtils ) {
	return requestUtils.createPost( {
		title: 'Accessible popup landing',
		status: 'publish',
		content:
			'<p><a href="#accessible-popup">Open enquiry</a></p><p><a href="#background-action">Background action</a></p>',
	} );
}

test.describe( 'Popup accessibility', () => {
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

	test( 'names the modal, contains keyboard focus and restores its invoker on repeated dismissal', async ( {
		page,
		requestUtils,
	} ) => {
		await createPopup( requestUtils );
		const post = await createLanding( requestUtils );
		await page.goto( post.link );
		const invoker = page.getByRole( 'link', { name: 'Open enquiry' } );
		await invoker.click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Speak to our team',
		} );
		await expect( dialog ).toBeVisible();
		expect(
			await dialog.evaluate( ( element ) => element.matches( ':modal' ) )
		).toBe( true );
		await expect( dialog.getByRole( 'heading' ) ).toBeFocused();
		await page
			.locator( 'a[href="#background-action"]' )
			.evaluate( ( element ) => element.focus() );
		await expect( dialog.getByRole( 'heading' ) ).toBeFocused();
		const close = dialog.getByRole( 'button', { name: 'Close popup' } );
		const last = dialog.getByRole( 'link', { name: 'Last action' } );
		await last.focus();
		await page.keyboard.press( 'Tab' );
		await expect( close ).toBeFocused();
		await page.keyboard.press( 'Shift+Tab' );
		await expect( last ).toBeFocused();
		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toBeHidden();
		await expect( invoker ).toBeFocused();
		await invoker.press( 'Enter' );
		await expect( dialog ).toBeVisible();
		await close.click();
		await expect( invoker ).toBeFocused();
		await expect( page ).toHaveURL( post.link );
	} );

	test( 'uses the saved popup title when content has no heading', async ( {
		page,
		requestUtils,
	} ) => {
		await createPopup(
			requestUtils,
			{},
			'<p>No heading in this content.</p>'
		);
		const post = await createLanding( requestUtils );
		await page.goto( `${ post.link }#accessible-popup` );
		const dialog = page.getByRole( 'dialog', { name: 'Contact us' } );
		await expect( dialog ).toBeVisible();
		expect(
			await dialog.evaluate( ( element ) =>
				element.contains( element.ownerDocument.activeElement )
			)
		).toBe( true );
	} );

	for ( const overlay of [ true, false ] ) {
		for ( const closeButton of [ true, false ] ) {
			for ( const outside of [ true, false ] ) {
				test( `dismissal: overlay=${ overlay }, close=${ closeButton }, outside=${ outside }`, async ( {
					page,
					requestUtils,
				} ) => {
					await createPopup( requestUtils, {
						_pwmisc_popup_show_overlay: overlay,
						_pwmisc_popup_show_close_button: closeButton,
						_pwmisc_popup_close_on_outside: outside,
					} );
					await createPopup(
						requestUtils,
						{ _pwmisc_popup_anchor: 'replacement' },
						'<h2>Replacement popup</h2>'
					);
					const post = await createLanding( requestUtils );
					await page.goto( post.link );
					const invoker = page.getByRole( 'link', {
						name: 'Open enquiry',
					} );
					await invoker.click();
					const dialog = page.getByRole( 'dialog', {
						name: 'Speak to our team',
					} );
					await expect( dialog ).toBeVisible();
					await expect(
						dialog.getByRole( 'button', { name: 'Close popup' } )
					).toHaveCount( closeButton ? 1 : 0 );
					expect(
						await dialog.evaluate( ( element ) =>
							element.matches( ':modal' )
						)
					).toBe( overlay );
					await page.mouse.click( 5, 200 );
					if ( outside ) {
						await expect( dialog ).toBeHidden();
						await invoker.click();
						await expect( dialog ).toBeVisible();
					} else {
						await expect( dialog ).toBeVisible();
					}
					await page.keyboard.press( 'Escape' );
					if ( closeButton || outside ) {
						await expect( dialog ).toBeHidden();
						await expect( invoker ).toBeFocused();
						await invoker.click();
						await expect( dialog ).toBeVisible();
					} else {
						await expect( dialog ).toBeVisible();
					}
					const requestedClose = await dialog.evaluate(
						( element ) => {
							if ( typeof element.requestClose !== 'function' ) {
								return false;
							}
							element.requestClose();
							return true;
						}
					);
					if ( requestedClose && ( closeButton || outside ) ) {
						await expect( dialog ).toBeHidden();
						await expect( invoker ).toBeFocused();
						await invoker.click();
						await expect( dialog ).toBeVisible();
					} else {
						await expect( dialog ).toBeVisible();
					}
					await page.evaluate( () => {
						window.location.hash = 'unrelated';
					} );
					if ( closeButton || outside ) {
						await expect( dialog ).toBeHidden();
						await invoker.click();
						await expect( dialog ).toBeVisible();
					} else {
						await expect( dialog ).toBeVisible();
					}
					await page.evaluate( () => {
						window.location.hash = 'replacement';
					} );
					if ( closeButton || outside ) {
						await expect( dialog ).toBeHidden();
						await expect(
							page.getByRole( 'dialog', {
								name: 'Replacement popup',
							} )
						).toBeVisible();
					} else {
						await expect( dialog ).toBeVisible();
						await expect(
							page.getByRole( 'dialog', {
								name: 'Replacement popup',
							} )
						).toBeHidden();
					}
				} );
			}
		}
	}

	test( 'a nonmodal popup leaves background controls usable without trapping focus', async ( {
		page,
		requestUtils,
	} ) => {
		await createPopup( requestUtils, {
			_pwmisc_popup_show_overlay: false,
			_pwmisc_popup_close_on_outside: false,
		} );
		const post = await createLanding( requestUtils );
		await page.goto( `${ post.link }#accessible-popup` );
		const dialog = page.getByRole( 'dialog', {
			name: 'Speak to our team',
		} );
		await expect( dialog ).toBeVisible();
		const background = page.getByRole( 'link', {
			name: 'Background action',
		} );
		await background.focus();
		await expect( background ).toBeFocused();
		await expect( dialog ).toBeVisible();
		await dialog.getByRole( 'link', { name: 'Last action' } ).focus();
		await page.keyboard.press( 'Tab' );
		expect(
			await dialog.evaluate( ( element ) =>
				element.contains( element.ownerDocument.activeElement )
			)
		).toBe( false );
	} );

	test( 'long content scrolls at a 320px viewport while close remains reachable', async ( {
		page,
		requestUtils,
	} ) => {
		await createPopup(
			requestUtils,
			{},
			`<h2>Speak to our team</h2>${ '<p>Long popup content for keyboard and narrow viewport testing.</p>'.repeat(
				45
			) }<a href="#final-action">Final action</a>`
		);
		const post = await createLanding( requestUtils );
		await page.setViewportSize( { width: 320, height: 600 } );
		await page.goto( `${ post.link }#accessible-popup` );
		const dialog = page.getByRole( 'dialog', {
			name: 'Speak to our team',
		} );
		await expect( dialog ).toBeVisible();
		const close = dialog.getByRole( 'button', { name: 'Close popup' } );
		const before = await close.boundingBox();
		expect( before.width ).toBeGreaterThanOrEqual( 44 );
		expect( before.height ).toBeGreaterThanOrEqual( 44 );
		await dialog.getByRole( 'link', { name: 'Final action' } ).focus();
		await expect(
			dialog.getByRole( 'link', { name: 'Final action' } )
		).toBeInViewport();
		await expect( close ).toBeInViewport();
		const after = await close.boundingBox();
		expect( Math.abs( after.y - before.y ) ).toBeLessThan( 2 );
		expect( after.x ).toBeGreaterThanOrEqual( 0 );
		expect( after.x + after.width ).toBeLessThanOrEqual( 320 );
		expect(
			await page.evaluate(
				() => document.documentElement.scrollWidth <= window.innerWidth
			)
		).toBe( true );
		// CSS viewport equivalent to 1280 x 900 at 400% browser zoom.
		await page.setViewportSize( { width: 320, height: 225 } );
		await dialog.getByRole( 'heading' ).focus();
		await dialog.getByRole( 'link', { name: 'Final action' } ).focus();
		await expect(
			dialog.getByRole( 'link', { name: 'Final action' } )
		).toBeInViewport();
		await expect( close ).toBeInViewport();
		const shortViewportClose = await close.boundingBox();
		expect( shortViewportClose.y ).toBeGreaterThanOrEqual( 0 );
		expect(
			shortViewportClose.y + shortViewportClose.height
		).toBeLessThanOrEqual( 225 );
		expect(
			await page.evaluate(
				() => document.documentElement.scrollWidth <= window.innerWidth
			)
		).toBe( true );
		await page.screenshot( {
			path: test.info().outputPath( 'popup-320-by-225.png' ),
		} );
		await close.click();
		await expect( dialog ).toBeHidden();
	} );
} );
