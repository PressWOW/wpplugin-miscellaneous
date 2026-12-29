( () => {
	'use strict';

	const settings = window.pwmiscFeatureSettings || {};
	if ( ! settings.ajaxUrl ) {
		return;
	}

	document.querySelectorAll( '[data-page-search]' ).forEach( ( control ) => {
		const input = control.querySelector( '[data-page-search-input]' );
		const value = control.querySelector( '[data-page-search-value]' );
		const clear = control.querySelector( '[data-page-search-clear]' );
		const results = control.querySelector( '[data-page-search-results]' );
		if ( ! input || ! value || ! clear || ! results ) {
			return;
		}

		const hideResults = () => {
			results.hidden = true;
			results.innerHTML = '';
			input.setAttribute( 'aria-expanded', 'false' );
		};

		const showMessage = ( message ) => {
			results.innerHTML = '';
			const item = document.createElement( 'div' );
			item.className = 'pwmisc-page-search-message';
			item.textContent = message;
			results.appendChild( item );
			results.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
		};

		const renderResults = ( pages ) => {
			if ( ! pages.length ) {
				return showMessage(
					settings.noResults || 'No matching pages found.'
				);
			}
			results.innerHTML = '';
			pages.forEach( ( page ) => {
				const option = document.createElement( 'button' );
				option.type = 'button';
				option.className = 'pwmisc-page-search-option';
				option.setAttribute( 'role', 'option' );
				option.dataset.pageId = String( page.id );
				option.dataset.pageLabel = page.label;
				option.textContent = page.label;
				results.appendChild( option );
			} );
			results.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
		};

		const searchPages = () => {
			const term = input.value.trim();
			if ( term.length < 2 ) {
				return hideResults();
			}
			showMessage( settings.searching || 'Searching...' );
			const params = new URLSearchParams( {
				action: 'pwmisc_search_pages',
				nonce: settings.pageSearchNonce || '',
				term,
			} );
			window
				.fetch( `${ settings.ajaxUrl }?${ params }`, {
					credentials: 'same-origin',
				} )
				.then( ( r ) => r.json() )
				.then( ( r ) =>
					renderResults(
						r.success && Array.isArray( r.data ) ? r.data : []
					)
				)
				.catch( () => renderResults( [] ) );
		};

		let timeout = null;
		input.dataset.selectedLabel = input.value;
		input.addEventListener( 'input', () => {
			if ( input.value !== input.dataset.selectedLabel ) {
				value.value = '';
			}
			window.clearTimeout( timeout );
			timeout = window.setTimeout( searchPages, 250 );
		} );
		input.addEventListener( 'focus', () => {
			if ( input.value.trim().length >= 2 ) {
				searchPages();
			}
		} );
		input.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Escape' ) {
				hideResults();
			}
		} );
		results.addEventListener( 'click', ( event ) => {
			const option = event.target.closest( '.pwmisc-page-search-option' );
			if ( ! option ) {
				return;
			}
			value.value = option.dataset.pageId;
			input.value = option.dataset.pageLabel;
			input.dataset.selectedLabel = option.dataset.pageLabel;
			hideResults();
		} );
		clear.addEventListener( 'click', () => {
			input.value = '';
			input.dataset.selectedLabel = '';
			value.value = '';
			hideResults();
			input.focus();
		} );
		document.addEventListener( 'click', ( event ) => {
			if ( ! control.contains( event.target ) ) {
				hideResults();
			}
		} );
	} );
} )();
