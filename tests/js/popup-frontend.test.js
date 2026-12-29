const { loadPluginScript } = require( './script-loader' );

function renderTemplate( id = 7 ) {
	document.body.insertAdjacentHTML(
		'beforeend',
		`
		<template id="pwmisc-popup-tpl-${ id }">
			<div class="pwmisc-popup__inner">
				<button class="pwmisc-popup__close" type="button">Close</button>
				<p>Popup content</p>
			</div>
		</template>
	`
	);
}

function popupConfig( overrides = {} ) {
	return Object.assign(
		{
			id: 7,
			title: 'Saved popup title',
			showCloseButton: true,
			automaticEligible: true,
			styleOverrides: [],
			anchor: '',
			closeButtonColor: '#ff0000',
			positionDesktop: 'center',
			positionMobile: 'bottom',
			roundedCorners: true,
			showOverlay: true,
			overlayColor: 'rgba(0,0,0,0.5)',
			widthDesktop: 640,
			closeOnOutsideClick: true,
			requireClose: true,
			requireCloseReopenMode: 'next_eligible_page_load',
			frequency: 'once_per_session',
			triggers: [ 'time_delay' ],
			timeDelay: 0,
			activityDelay: 0,
			scrollPercent: 50,
		},
		overrides
	);
}

describe( 'popup frontend script', () => {
	let listeners;

	beforeEach( () => {
		listeners = [];
		window.HTMLDialogElement.prototype.show = jest.fn( function () {
			this.open = true;
			this.querySelector( 'button' )?.focus();
		} );
		window.HTMLDialogElement.prototype.showModal = jest.fn( function () {
			this.open = true;
			this.querySelector( 'button' )?.focus();
		} );
		window.HTMLDialogElement.prototype.close = jest.fn( function () {
			this.open = false;
			this.dispatchEvent( new Event( 'close' ) );
		} );
		[ window, document, document.documentElement ].forEach( ( target ) => {
			const add = target.addEventListener.bind( target );
			jest.spyOn( target, 'addEventListener' ).mockImplementation(
				( ...args ) => {
					listeners.push( [ target, ...args ] );
					add( ...args );
				}
			);
		} );
		window.history.replaceState( null, '', '/' );
		jest.useFakeTimers();
		renderTemplate();
		window.matchMedia = jest.fn( () => ( { matches: false } ) );
		localStorage.clear();
		sessionStorage.clear();
	} );

	afterEach( () => {
		listeners.forEach( ( [ target, ...args ] ) =>
			target.removeEventListener( ...args )
		);
		jest.restoreAllMocks();
		jest.useRealTimers();
		delete window.pwmiscPopupData;
		delete window.matchMedia;
		document.body.innerHTML = '';
		[ 'overflow', 'overflow-x', 'overflow-y' ].forEach( ( property ) =>
			document.documentElement.style.removeProperty( property )
		);
		localStorage.clear();
		sessionStorage.clear();
	} );

	it( 'builds and shows a timed popup, then marks it seen on close', () => {
		window.pwmiscPopupData = {
			popups: [ popupConfig() ],
		};

		loadPluginScript( 'features/popup/assets/js/popup-frontend.js' );

		const popup = document.querySelector( '.pwmisc-popup' );
		expect( popup ).not.toBeNull();
		expect( popup.className ).toBe( 'pwmisc-popup' );
		expect(
			popup.querySelector( '.pwmisc-popup__inner' ).style.maxWidth
		).toBe( '' );
		expect( popup.classList.contains( 'pwmisc-popup--active' ) ).toBe(
			false
		);

		jest.runOnlyPendingTimers();

		expect( popup.classList.contains( 'pwmisc-popup--active' ) ).toBe(
			true
		);
		expect( localStorage.getItem( 'pwmisc_popup_7_pending' ) ).toBe( '1' );

		popup.querySelector( '.pwmisc-popup__close' ).click();

		expect( popup.classList.contains( 'pwmisc-popup--active' ) ).toBe(
			false
		);
		expect( localStorage.getItem( 'pwmisc_popup_7_pending' ) ).toBeNull();
		expect( sessionStorage.getItem( 'pwmisc_popup_7_seen' ) ).toBe( '1' );
	} );

	it( 'shows pending popups immediately and does not render seen once-ever popups', () => {
		localStorage.setItem( 'pwmisc_popup_7_pending', '1' );
		window.pwmiscPopupData = {
			popups: [ popupConfig( { triggers: [ 'user_activity' ] } ) ],
		};

		loadPluginScript( 'features/popup/assets/js/popup-frontend.js' );

		expect(
			document
				.querySelector( '.pwmisc-popup' )
				.classList.contains( 'pwmisc-popup--active' )
		).toBe( true );

		document.body.innerHTML = '';
		renderTemplate();
		localStorage.clear();
		localStorage.setItem( 'pwmisc_popup_7_seen', '1' );
		window.pwmiscPopupData = {
			popups: [ popupConfig( { frequency: 'once_ever' } ) ],
		};

		loadPluginScript( 'features/popup/assets/js/popup-frontend.js' );

		expect( document.querySelector( '.pwmisc-popup' ) ).toBeNull();
	} );

	function start(
		popups = [
			popupConfig( {
				triggers: [ 'anchor' ],
				anchor: 'offer',
				automaticEligible: false,
			} ),
		]
	) {
		window.pwmiscPopupData = { popups };
		loadPluginScript( 'features/popup/assets/js/popup-frontend.js' );
	}

	function changeHash( hash ) {
		window.history.replaceState( window.history.state, '', '/' + hash );
		window.dispatchEvent( new Event( 'hashchange' ) );
	}

	function visibleIds() {
		return Array.from(
			document.querySelectorAll( '.pwmisc-popup--active' ),
			( el ) => el.dataset.popupId
		);
	}

	it( 'opens a named native modal, focuses its visible heading and restores focus', () => {
		document.body.insertAdjacentHTML(
			'afterbegin',
			'<button id="opener">Open</button>'
		);
		const opener = document.getElementById( 'opener' );
		opener.focus();
		document
			.querySelector( 'template' )
			.content.querySelector( 'p' ).outerHTML =
			'<h2 hidden>Hidden</h2><h2>Offer</h2><input>';
		start();
		changeHash( '#offer' );
		const dialog = document.querySelector( '.pwmisc-popup' );
		expect( dialog.tagName ).toBe( 'DIALOG' );
		expect( dialog.showModal ).toHaveBeenCalledTimes( 1 );
		const heading = dialog.querySelector( 'h2:not([hidden])' );
		expect( document.activeElement ).toBe( heading );
		expect( dialog.getAttribute( 'aria-labelledby' ) ).toBe( heading.id );
		expect( dialog.hasAttribute( 'aria-describedby' ) ).toBe( false );
		dialog.querySelector( 'button' ).click();
		expect( dialog.open ).toBe( false );
		expect( document.activeElement ).toBe( opener );
	} );

	it( 'keeps automatic non-modal opening from stealing focus and allows outside dismissal', () => {
		document.body.insertAdjacentHTML( 'afterbegin', '<input id="typing">' );
		const input = document.getElementById( 'typing' );
		input.focus();
		start( [ popupConfig( { showOverlay: false } ) ] );
		jest.runOnlyPendingTimers();
		const dialog = document.querySelector( '.pwmisc-popup' );
		expect( dialog.show ).toHaveBeenCalledTimes( 1 );
		expect( dialog.getAttribute( 'aria-label' ) ).toBe(
			'Saved popup title'
		);
		expect( document.activeElement ).toBe( input );
		input.click();
		expect( visibleIds() ).toEqual( [] );
	} );

	it( 'guards every dismissal route for an intentionally locked popup', () => {
		renderTemplate( 8 );
		start( [
			popupConfig( {
				showCloseButton: false,
				closeOnOutsideClick: false,
				triggers: [ 'anchor' ],
				anchor: 'offer',
			} ),
			popupConfig( { id: 8, triggers: [ 'anchor' ], anchor: 'other' } ),
		] );
		changeHash( '#offer' );
		const dialog = document.querySelector( '.pwmisc-popup--active' );
		const cancel = new Event( 'cancel', { cancelable: true } );
		dialog.dispatchEvent( cancel );
		expect( cancel.defaultPrevented ).toBe( true );
		document.dispatchEvent(
			new window.KeyboardEvent( 'keydown', { key: 'Escape' } )
		);
		changeHash( '#section' );
		changeHash( '#other' );
		expect( visibleIds() ).toEqual( [ '7' ] );
		dialog.close();
		expect( dialog.open ).toBe( true );
		expect( visibleIds() ).toEqual( [ '7' ] );
	} );

	it( 'respects consumed Escape and cycles across dynamically replaced modal controls', () => {
		start();
		changeHash( '#offer' );
		const dialog = document.querySelector( '.pwmisc-popup' );
		const close = dialog.querySelector( 'button' );
		close.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Escape' ) {
				event.preventDefault();
			}
		} );
		close.dispatchEvent(
			new window.KeyboardEvent( 'keydown', {
				key: 'Escape',
				bubbles: true,
				cancelable: true,
			} )
		);
		expect( visibleIds() ).toEqual( [ '7' ] );
		dialog.querySelector( 'p' ).outerHTML = '<input id="new-control">';
		const input = dialog.querySelector( 'input' );
		input.focus();
		input.dispatchEvent(
			new window.KeyboardEvent( 'keydown', {
				key: 'Tab',
				bubbles: true,
				cancelable: true,
			} )
		);
		expect( document.activeElement ).toBe( close );
		close.dispatchEvent(
			new window.KeyboardEvent( 'keydown', {
				key: 'Tab',
				shiftKey: true,
				bubbles: true,
				cancelable: true,
			} )
		);
		expect( document.activeElement ).toBe( input );
	} );

	it( 'retains the original outside focus across replacement and handles native close once', () => {
		document.body.insertAdjacentHTML(
			'afterbegin',
			'<button id="opener">Open</button>'
		);
		const opener = document.getElementById( 'opener' );
		opener.focus();
		renderTemplate( 8 );
		start( [
			popupConfig(),
			popupConfig( { id: 8, triggers: [ 'anchor' ], anchor: 'offer' } ),
		] );
		jest.runOnlyPendingTimers();
		changeHash( '#offer' );
		const dialog = document.querySelector( '.pwmisc-popup--active' );
		dialog.close();
		dialog.dispatchEvent( new Event( 'close' ) );
		expect( visibleIds() ).toEqual( [] );
		expect( document.activeElement ).toBe( opener );
		expect( window.location.hash ).toBe( '' );
		expect( localStorage.getItem( 'pwmisc_popup_7_pending' ) ).toBe( '1' );
	} );

	it( 'keeps internal form validation fragments inside the open popup', () => {
		start();
		changeHash( '#offer' );
		const dialog = document.querySelector( '.pwmisc-popup' );
		dialog.querySelector( 'p' ).innerHTML = '<input id="form-field">';
		changeHash( '#form-field' );
		expect( visibleIds() ).toEqual( [ '7' ] );
		expect( dialog.open ).toBe( true );
	} );

	it( 'uses the title for empty headings and restores a safe focus fallback and page scrolling', () => {
		document.body.insertAdjacentHTML(
			'afterbegin',
			'<main>Main content</main><button id="removed">Open</button>'
		);
		const opener = document.getElementById( 'removed' );
		opener.focus();
		document.documentElement.style.setProperty(
			'overflow',
			'clip',
			'important'
		);
		document
			.querySelector( 'template' )
			.content.querySelector( 'p' ).outerHTML = '<h2> </h2>';
		start();
		changeHash( '#offer' );
		const dialog = document.querySelector( '.pwmisc-popup' );
		expect( dialog.hasAttribute( 'aria-labelledby' ) ).toBe( false );
		expect( dialog.getAttribute( 'aria-label' ) ).toBe(
			'Saved popup title'
		);
		expect( document.documentElement.style.overflow ).toBe( 'hidden' );
		opener.remove();
		dialog.querySelector( 'button' ).click();
		expect( document.activeElement ).toBe(
			document.querySelector( 'main' )
		);
		expect( document.documentElement.style.overflow ).toBe( 'clip' );
		expect(
			document.documentElement.style.getPropertyPriority( 'overflow' )
		).toBe( 'important' );
		document.documentElement.style.overflow = '';
	} );

	it.each( [
		[ 'hidden', 'important', '', '' ],
		[ '', '', 'scroll', 'important' ],
		[ 'clip', '', 'auto', 'important' ],
	] )(
		'restores independent overflow axes (%s/%s, %s/%s)',
		( x, xPriority, y, yPriority ) => {
			const style = document.documentElement.style;
			style.removeProperty( 'overflow' );
			style.setProperty( 'overflow-x', x, xPriority );
			style.setProperty( 'overflow-y', y, yPriority );
			start();
			changeHash( '#offer' );
			expect( style.getPropertyValue( 'overflow-x' ) ).toBe( 'hidden' );
			expect( style.getPropertyValue( 'overflow-y' ) ).toBe( 'hidden' );
			document.querySelector( '.pwmisc-popup__close' ).click();
			expect( style.getPropertyValue( 'overflow-x' ) ).toBe( x );
			expect( style.getPropertyPriority( 'overflow-x' ) ).toBe(
				xPriority
			);
			expect( style.getPropertyValue( 'overflow-y' ) ).toBe( y );
			expect( style.getPropertyPriority( 'overflow-y' ) ).toBe(
				yPriority
			);
			style.removeProperty( 'overflow-x' );
			style.removeProperty( 'overflow-y' );
		}
	);

	it( 'does not dismiss a nonmodal popup in the click that opened it', () => {
		document.body.insertAdjacentHTML(
			'afterbegin',
			'<button id="opener">Open</button>'
		);
		start( [
			popupConfig( {
				showOverlay: false,
				triggers: [ 'anchor' ],
				anchor: 'offer',
			} ),
		] );
		document
			.getElementById( 'opener' )
			.addEventListener( 'click', () => changeHash( '#offer' ) );
		document.getElementById( 'opener' ).click();
		expect( visibleIds() ).toEqual( [ '7' ] );
	} );

	it( 'switches an already visible automatic popup to an anchor session without reopening', () => {
		start( [
			popupConfig( {
				triggers: [ 'time_delay', 'anchor' ],
				anchor: 'offer',
			} ),
		] );
		jest.runOnlyPendingTimers();
		const dialog = document.querySelector( '.pwmisc-popup' );
		const focused = document.activeElement;
		changeHash( '#offer' );
		expect( dialog.showModal ).toHaveBeenCalledTimes( 1 );
		expect( document.activeElement ).toBe( focused );
		dialog.querySelector( 'button' ).click();
		expect( localStorage.getItem( 'pwmisc_popup_7_pending' ) ).toBe( '1' );
		expect( sessionStorage.getItem( 'pwmisc_popup_7_seen' ) ).toBeNull();
	} );

	it( 'leaves saved presentation inactive unless each setting is opted in', () => {
		start( [ popupConfig( { roundedCorners: false } ) ] );
		const el = document.querySelector( '.pwmisc-popup' );
		expect( el.className ).toBe( 'pwmisc-popup' );
		expect(
			el.querySelector( '.pwmisc-popup__inner' ).getAttribute( 'style' )
		).toBeNull();
		expect(
			el.querySelector( '.pwmisc-popup__overlay' ).getAttribute( 'style' )
		).toBeNull();
		expect(
			el.querySelector( '.pwmisc-popup__close' ).getAttribute( 'style' )
		).toBeNull();
	} );

	it( 'applies explicitly selected position, width, radius and color overrides', () => {
		start( [
			popupConfig( {
				styleOverrides: [
					'position_desktop',
					'position_mobile',
					'width_desktop',
					'rounded_corners',
					'overlay_color',
					'close_button_color',
				],
				roundedCorners: false,
			} ),
		] );
		const el = document.querySelector( '.pwmisc-popup' );
		expect( el.classList.contains( 'pwmisc-popup--pos-center' ) ).toBe(
			true
		);
		expect( el.classList.contains( 'pwmisc-popup--mobile-bottom' ) ).toBe(
			true
		);
		expect(
			el
				.querySelector( '.pwmisc-popup__inner' )
				.style.getPropertyValue( '--pwmisc-popup-width' )
		).toBe( '640px' );
		expect(
			el.querySelector( '.pwmisc-popup__inner' ).style.borderRadius
		).toMatch( /^0(?:px)?$/ );
		expect(
			el.querySelector( '.pwmisc-popup__overlay' ).style.backgroundColor
		).toBe( 'rgba(0, 0, 0, 0.5)' );
		expect( el.querySelector( '.pwmisc-popup__close' ).style.color ).toBe(
			'rgb(255, 0, 0)'
		);
	} );

	it( 'opens an encoded arrival fragment despite frequency and preserves existing storage', () => {
		window.history.replaceState( null, '', '/#special%20offer' );
		localStorage.setItem( 'pwmisc_popup_7_seen', '1' );
		localStorage.setItem( 'pwmisc_popup_7_pending', '1' );
		start( [
			popupConfig( {
				triggers: [ 'anchor' ],
				anchor: 'special offer',
				frequency: 'once_ever',
				automaticEligible: false,
			} ),
		] );
		expect( visibleIds() ).toEqual( [ '7' ] );
		document.querySelector( '.pwmisc-popup__close' ).click();
		expect( visibleIds() ).toEqual( [] );
		expect( localStorage.getItem( 'pwmisc_popup_7_seen' ) ).toBe( '1' );
		expect( localStorage.getItem( 'pwmisc_popup_7_pending' ) ).toBe( '1' );
	} );

	it( 'reopens repeatedly after close, outside click and Escape without marking seen or pending', () => {
		start();
		changeHash( '#offer' );
		expect( visibleIds() ).toEqual( [ '7' ] );
		document.querySelector( '.pwmisc-popup__close' ).click();
		expect( window.location.hash ).toBe( '' );
		changeHash( '#offer' );
		expect( visibleIds() ).toEqual( [ '7' ] );
		document.querySelector( '.pwmisc-popup__overlay' ).click();
		changeHash( '#offer' );
		document.dispatchEvent(
			new window.KeyboardEvent( 'keydown', { key: 'Escape' } )
		);
		expect( visibleIds() ).toEqual( [] );
		changeHash( '#offer' );
		expect( visibleIds() ).toEqual( [ '7' ] );
		expect( localStorage.length ).toBe( 0 );
		expect( sessionStorage.length ).toBe( 0 );
	} );

	it( 'removes only the matching fragment and preserves path, query and history state', () => {
		window.history.replaceState(
			{ example: 1 },
			'',
			'/some/page?campaign=yes#offer'
		);
		start();
		document.querySelector( '.pwmisc-popup__close' ).click();
		expect(
			window.location.pathname +
				window.location.search +
				window.location.hash
		).toBe( '/some/page?campaign=yes' );
		expect( window.history.state ).toEqual( { example: 1 } );
		changeHash( '#offer' );
		changeHash( '#section' );
		expect( visibleIds() ).toEqual( [] );
		expect( window.location.hash ).toBe( '#section' );
	} );

	it( 'preserves unrelated fragments when an automatic popup closes', () => {
		changeHash( '#section' );
		start( [ popupConfig() ] );
		jest.runOnlyPendingTimers();
		document.querySelector( '.pwmisc-popup__close' ).click();
		expect( window.location.hash ).toBe( '#section' );
	} );

	it( 'replaces automatic and anchor popups, resolving shared anchors in supplied priority order', () => {
		renderTemplate( 8 );
		renderTemplate( 9 );
		start( [
			popupConfig(),
			popupConfig( {
				id: 8,
				automaticEligible: false,
				triggers: [ 'anchor' ],
				anchor: 'offer',
			} ),
			popupConfig( {
				id: 9,
				automaticEligible: false,
				triggers: [ 'anchor' ],
				anchor: 'offer',
			} ),
		] );
		jest.runOnlyPendingTimers();
		expect( visibleIds() ).toEqual( [ '7' ] );
		changeHash( '#offer' );
		expect( visibleIds() ).toEqual( [ '8' ] );
		expect( localStorage.getItem( 'pwmisc_popup_7_pending' ) ).toBe( '1' );
		expect( sessionStorage.getItem( 'pwmisc_popup_7_seen' ) ).toBeNull();
	} );

	it( 'lets arrival anchors take priority over pending automatic popups and later timers', () => {
		renderTemplate( 8 );
		localStorage.setItem( 'pwmisc_popup_7_pending', '1' );
		changeHash( '#offer' );
		start( [
			popupConfig(),
			popupConfig( {
				id: 8,
				automaticEligible: false,
				triggers: [ 'time_delay', 'anchor' ],
				anchor: 'offer',
			} ),
		] );
		jest.runOnlyPendingTimers();
		expect( visibleIds() ).toEqual( [ '8' ] );
		document
			.querySelector( '.pwmisc-popup--active .pwmisc-popup__close' )
			.click();
		jest.runOnlyPendingTimers();
		expect( visibleIds() ).toEqual( [] );
	} );

	it( 'cancels outstanding automatic triggers once an anchor is requested', () => {
		renderTemplate( 8 );
		start( [
			popupConfig( { timeDelay: 10 } ),
			popupConfig( {
				id: 8,
				automaticEligible: false,
				triggers: [ 'anchor' ],
				anchor: 'offer',
			} ),
		] );
		changeHash( '#offer' );
		document
			.querySelector( '.pwmisc-popup--active .pwmisc-popup__close' )
			.click();
		jest.runOnlyPendingTimers();
		expect( visibleIds() ).toEqual( [] );
		expect( localStorage.length ).toBe( 0 );
	} );

	it( 'retains automatic match-trigger-again close behavior', () => {
		start( [
			popupConfig( { requireCloseReopenMode: 'match_trigger_again' } ),
		] );
		jest.runOnlyPendingTimers();
		document.querySelector( '.pwmisc-popup__close' ).click();
		expect( sessionStorage.getItem( 'pwmisc_popup_7_seen' ) ).toBeNull();
		expect( localStorage.getItem( 'pwmisc_popup_7_pending' ) ).toBeNull();
	} );

	it( 'switches between anchor popups without changing storage', () => {
		renderTemplate( 8 );
		start( [
			popupConfig( {
				automaticEligible: false,
				triggers: [ 'anchor' ],
				anchor: 'first',
			} ),
			popupConfig( {
				id: 8,
				automaticEligible: false,
				triggers: [ 'anchor' ],
				anchor: 'second',
			} ),
		] );
		changeHash( '#first' );
		expect( visibleIds() ).toEqual( [ '7' ] );
		changeHash( '#second' );
		expect( visibleIds() ).toEqual( [ '8' ] );
		expect( window.location.hash ).toBe( '#second' );
		expect( localStorage.length ).toBe( 0 );
		expect( sessionStorage.length ).toBe( 0 );
	} );

	it( 'matches fragments exactly and tolerates malformed percent encoding', () => {
		start();
		changeHash( '#Offer' );
		expect( visibleIds() ).toEqual( [] );
		expect( () => changeHash( '#%broken' ) ).not.toThrow();
		expect( visibleIds() ).toEqual( [] );
		changeHash( '#offer' );
		expect( visibleIds() ).toEqual( [ '7' ] );
	} );

	it( 'does not activate a saved anchor when its trigger is disabled', () => {
		changeHash( '#offer' );
		start( [ popupConfig( { anchor: 'offer', timeDelay: 10 } ) ] );
		expect( visibleIds() ).toEqual( [] );
	} );

	it( 'preserves the fragment on automatic close when the saved anchor trigger is disabled', () => {
		changeHash( '#offer' );
		start( [ popupConfig( { anchor: 'offer' } ) ] );
		jest.runOnlyPendingTimers();
		document.querySelector( '.pwmisc-popup__close' ).click();
		expect( visibleIds() ).toEqual( [] );
		expect( window.location.hash ).toBe( '#offer' );
	} );

	it.each(
		[ 'getter', 'getItem', 'setItem', 'removeItem' ].flatMap( ( denied ) =>
			[ 'mixed', 'separate' ].flatMap( ( layout ) =>
				[ 'arrival', 'after automatic' ].map( ( when ) => [
					denied,
					layout,
					when,
				] )
			)
		)
	)(
		'keeps anchors repeatable with denied %s storage, %s triggers, %s',
		( denied, layout, when ) => {
			const reject = () => {
				throw new Error( 'Storage denied' );
			};
			if ( denied === 'getter' ) {
				jest.spyOn( window, 'localStorage', 'get' ).mockImplementation(
					reject
				);
				jest.spyOn(
					window,
					'sessionStorage',
					'get'
				).mockImplementation( reject );
			} else {
				jest.spyOn(
					window.Storage.prototype,
					denied
				).mockImplementation( reject );
			}
			const configs = [
				popupConfig( {
					triggers: [ 'time_delay', 'anchor' ],
					anchor: 'offer',
				} ),
			];
			let expected = '7';
			if ( layout === 'separate' ) {
				renderTemplate( 8 );
				configs[ 0 ] = popupConfig();
				configs.push(
					popupConfig( {
						id: 8,
						automaticEligible: false,
						triggers: [ 'anchor' ],
						anchor: 'offer',
					} )
				);
				expected = '8';
			}
			if ( when === 'arrival' ) {
				changeHash( '#offer' );
			}
			window.pwmiscPopupData = { popups: configs };
			// Isolate loading without resetModules inspecting the denied global getters.
			expect( () =>
				jest.isolateModules( () => {
					require( '../../features/popup/assets/js/popup-frontend.js' );
				} )
			).not.toThrow();
			jest.runOnlyPendingTimers();
			expect( visibleIds() ).toEqual( [
				when === 'arrival' ? expected : '7',
			] );
			if ( when === 'after automatic' ) {
				document
					.querySelector(
						'.pwmisc-popup--active .pwmisc-popup__close'
					)
					.click();
				changeHash( '#offer' );
			}
			expect( visibleIds() ).toEqual( [ expected ] );
			document
				.querySelector( '.pwmisc-popup--active .pwmisc-popup__close' )
				.click();
			expect( visibleIds() ).toEqual( [] );
			changeHash( '#offer' );
			expect( visibleIds() ).toEqual( [ expected ] );
		}
	);

	it( 'keeps sibling exit-intent and scroll triggers active while user_activity delay is pending', () => {
		start( [
			popupConfig( {
				triggers: [ 'user_activity', 'exit_intent' ],
				activityDelay: 10,
			} ),
		] );
		document.dispatchEvent( new Event( 'mousemove' ) );
		expect( visibleIds() ).toEqual( [] );

		const leave = new window.MouseEvent( 'mouseleave', { clientY: 0 } );
		document.documentElement.dispatchEvent( leave );
		expect( visibleIds() ).toEqual( [ '7' ] );
		document
			.querySelector( '.pwmisc-popup--active .pwmisc-popup__close' )
			.click();

		// Also verify scroll_percent survives an earlier keydown while activityDelay is pending.
		document.body.innerHTML = '';
		renderTemplate();
		localStorage.clear();
		sessionStorage.clear();
		Object.defineProperty( document.documentElement, 'scrollHeight', {
			value: 1000,
			configurable: true,
		} );
		Object.defineProperty( document.documentElement, 'clientHeight', {
			value: 200,
			configurable: true,
		} );
		Object.defineProperty( window, 'scrollY', {
			value: 500,
			configurable: true,
		} );

		start( [
			popupConfig( {
				triggers: [ 'user_activity', 'scroll_percent' ],
				activityDelay: 10,
				scrollPercent: 50,
			} ),
		] );
		document.dispatchEvent(
			new window.KeyboardEvent( 'keydown', { key: 'a' } )
		);
		expect( visibleIds() ).toEqual( [] );

		window.dispatchEvent( new Event( 'scroll' ) );
		expect( visibleIds() ).toEqual( [ '7' ] );
	} );

	it( 'ignores empty anchors and missing templates without blocking other candidates', () => {
		changeHash( '#offer' );
		renderTemplate( 9 );
		start( [
			popupConfig( { automaticEligible: false, triggers: [ 'anchor' ] } ),
			popupConfig( {
				id: 8,
				automaticEligible: false,
				triggers: [ 'anchor' ],
				anchor: 'offer',
			} ),
			popupConfig( {
				id: 9,
				automaticEligible: false,
				triggers: [ 'anchor' ],
				anchor: 'offer',
			} ),
		] );
		expect( visibleIds() ).toEqual( [ '9' ] );
	} );
} );
