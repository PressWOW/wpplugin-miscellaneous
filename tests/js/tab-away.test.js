const { loadPluginScript } = require( './script-loader' );

describe( 'tab away message script', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		document.title = 'Original Title';
		window.pwmiscTabAway = {
			text: 'Come back',
			timer: 2,
		};
		Object.defineProperty( document, 'hidden', {
			configurable: true,
			value: false,
		} );
	} );

	afterEach( () => {
		jest.useRealTimers();
		delete window.pwmiscTabAway;
	} );

	it( 'changes title after the configured delay and restores it on return', () => {
		loadPluginScript( 'features/tab-away-message/assets/js/tab-away.js' );

		Object.defineProperty( document, 'hidden', {
			configurable: true,
			value: true,
		} );
		document.dispatchEvent( new Event( 'visibilitychange' ) );

		jest.advanceTimersByTime( 1999 );
		expect( document.title ).toBe( 'Original Title' );

		jest.advanceTimersByTime( 1 );
		expect( document.title ).toBe( 'Come back' );

		Object.defineProperty( document, 'hidden', {
			configurable: true,
			value: false,
		} );
		document.dispatchEvent( new Event( 'visibilitychange' ) );

		expect( document.title ).toBe( 'Original Title' );
	} );

	it( 'cancels a pending title change when the tab becomes visible early', () => {
		loadPluginScript( 'features/tab-away-message/assets/js/tab-away.js' );

		Object.defineProperty( document, 'hidden', {
			configurable: true,
			value: true,
		} );
		document.dispatchEvent( new Event( 'visibilitychange' ) );

		Object.defineProperty( document, 'hidden', {
			configurable: true,
			value: false,
		} );
		document.dispatchEvent( new Event( 'visibilitychange' ) );
		jest.advanceTimersByTime( 2000 );

		expect( document.title ).toBe( 'Original Title' );
	} );
} );
