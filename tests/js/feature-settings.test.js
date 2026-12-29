const { flushPromises, loadPluginScript } = require( './script-loader' );

describe( 'feature settings page search', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		document.body.innerHTML = `
			<div data-page-search>
				<input data-page-search-value value="" />
				<input data-page-search-input value="" />
				<button data-page-search-clear type="button">Clear</button>
				<div data-page-search-results hidden></div>
			</div>
		`;
		window.pwmiscFeatureSettings = {
			ajaxUrl: '/wp-admin/admin-ajax.php',
			pageSearchNonce: 'nonce',
			noResults: 'No pages',
			searching: 'Searching',
		};
		window.fetch = jest.fn();
	} );

	afterEach( () => {
		jest.useRealTimers();
		delete window.pwmiscFeatureSettings;
		delete window.fetch;
		document.body.innerHTML = '';
	} );

	it( 'searches pages, renders results, and stores the selected page id', async () => {
		window.fetch.mockResolvedValue( {
			json: () =>
				Promise.resolve( {
					success: true,
					data: [ { id: 42, label: 'Example Page' } ],
				} ),
		} );

		loadPluginScript( 'assets/js/feature-settings.js' );

		const input = document.querySelector( '[data-page-search-input]' );
		const hidden = document.querySelector( '[data-page-search-value]' );
		const results = document.querySelector( '[data-page-search-results]' );

		input.value = 'Example';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );

		jest.advanceTimersByTime( 250 );
		expect( results.hidden ).toBe( false );
		expect( results.textContent ).toContain( 'Searching' );

		await flushPromises();

		expect( window.fetch ).toHaveBeenCalledWith(
			'/wp-admin/admin-ajax.php?action=pwmisc_search_pages&nonce=nonce&term=Example',
			{ credentials: 'same-origin' }
		);
		expect( results.textContent ).toContain( 'Example Page' );

		results.querySelector( 'button' ).click();

		expect( hidden.value ).toBe( '42' );
		expect( input.value ).toBe( 'Example Page' );
		expect( results.hidden ).toBe( true );
		expect( input.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
	} );

	it( 'clears stale selections and hides results for short searches', () => {
		loadPluginScript( 'assets/js/feature-settings.js' );

		const input = document.querySelector( '[data-page-search-input]' );
		const hidden = document.querySelector( '[data-page-search-value]' );
		const clear = document.querySelector( '[data-page-search-clear]' );
		const results = document.querySelector( '[data-page-search-results]' );

		input.value = 'Selected Page';
		input.dataset.selectedLabel = 'Selected Page';
		hidden.value = '7';

		input.value = 'x';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		jest.advanceTimersByTime( 250 );

		expect( hidden.value ).toBe( '' );
		expect( results.hidden ).toBe( true );
		expect( window.fetch ).not.toHaveBeenCalled();

		input.value = 'Something';
		hidden.value = '99';
		clear.click();

		expect( input.value ).toBe( '' );
		expect( hidden.value ).toBe( '' );
		expect( results.hidden ).toBe( true );
	} );

	it( 'renders the no-results message when the request fails', async () => {
		window.fetch.mockRejectedValue( new Error( 'offline' ) );

		loadPluginScript( 'assets/js/feature-settings.js' );

		const input = document.querySelector( '[data-page-search-input]' );
		const results = document.querySelector( '[data-page-search-results]' );

		input.value = 'Missing';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		jest.advanceTimersByTime( 250 );
		await flushPromises();

		expect( results.hidden ).toBe( false );
		expect( results.textContent ).toContain( 'No pages' );
	} );
} );
