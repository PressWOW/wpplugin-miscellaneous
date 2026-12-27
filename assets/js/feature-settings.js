( function () {
	'use strict';

	const settings = window.pwmiscFeatureSettings || {};
	let controls = document.querySelectorAll( '[data-page-search]' );

	if ( ! controls.length || ! settings.ajaxUrl ) {
		controls = [];
	}

	function debounce( callback, delay ) {
		let timeout = null;

		return function () {
			const args = arguments;

			window.clearTimeout( timeout );
			timeout = window.setTimeout( function () {
				callback.apply( null, args );
			}, delay );
		};
	}

	function setResultsMessage( results, message ) {
		results.innerHTML = '';
		results.hidden = false;

		const item = document.createElement( 'div' );
		item.className = 'pwmisc-page-search-message';
		item.textContent = message;
		results.appendChild( item );
	}

	function hideResults( input, results ) {
		results.hidden = true;
		results.innerHTML = '';
		input.setAttribute( 'aria-expanded', 'false' );
	}

	function renderResults( control, pages ) {
		const input = control.querySelector( '[data-page-search-input]' );
		const results = control.querySelector( '[data-page-search-results]' );

		results.innerHTML = '';

		if ( ! pages.length ) {
			setResultsMessage(
				results,
				settings.noResults || 'No matching pages found.'
			);
			input.setAttribute( 'aria-expanded', 'true' );
			return;
		}

		const value = control.querySelector( '[data-page-search-value]' );

		pages.forEach( function ( page ) {
			const option = document.createElement( 'button' );
			option.type = 'button';
			option.className = 'pwmisc-page-search-option';
			option.setAttribute( 'role', 'option' );
			option.dataset.pageId = String( page.id );
			option.dataset.pageLabel = page.label;
			option.textContent = page.label;

			option.addEventListener( 'click', function () {
				value.value = option.dataset.pageId;
				input.value = option.dataset.pageLabel;
				input.dataset.selectedLabel = option.dataset.pageLabel;
				hideResults( input, results );
			} );

			results.appendChild( option );
		} );

		results.hidden = false;
		input.setAttribute( 'aria-expanded', 'true' );
	}

	function searchPages( control ) {
		const input = control.querySelector( '[data-page-search-input]' );
		const results = control.querySelector( '[data-page-search-results]' );
		const term = input.value.trim();

		if ( term.length < 2 ) {
			hideResults( input, results );
			return;
		}

		setResultsMessage( results, settings.searching || 'Searching...' );
		input.setAttribute( 'aria-expanded', 'true' );

		window
			.fetch(
				settings.ajaxUrl +
					'?action=pwmisc_search_pages&nonce=' +
					window.encodeURIComponent(
						settings.pageSearchNonce || ''
					) +
					'&term=' +
					window.encodeURIComponent( term ),
				{
					credentials: 'same-origin',
				}
			)
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( response ) {
				renderResults(
					control,
					response.success && Array.isArray( response.data )
						? response.data
						: []
				);
			} )
			.catch( function () {
				renderResults( control, [] );
			} );
	}

	controls.forEach( function ( control ) {
		const input = control.querySelector( '[data-page-search-input]' );
		const value = control.querySelector( '[data-page-search-value]' );
		const clear = control.querySelector( '[data-page-search-clear]' );
		const results = control.querySelector( '[data-page-search-results]' );
		if ( ! input || ! value || ! clear || ! results ) {
			return;
		}

		const debouncedSearch = debounce( function () {
			searchPages( control );
		}, 250 );

		input.dataset.selectedLabel = input.value;

		input.addEventListener( 'input', function () {
			if ( input.value !== input.dataset.selectedLabel ) {
				value.value = '';
			}

			debouncedSearch();
		} );

		input.addEventListener( 'focus', function () {
			if ( input.value.trim().length >= 2 ) {
				searchPages( control );
			}
		} );

		input.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key ) {
				hideResults( input, results );
			}
		} );

		clear.addEventListener( 'click', function () {
			input.value = '';
			input.dataset.selectedLabel = '';
			value.value = '';
			hideResults( input, results );
			input.focus();
		} );

		document.addEventListener( 'click', function ( event ) {
			if ( ! control.contains( event.target ) ) {
				hideResults( input, results );
			}
		} );
	} );

	document
		.querySelectorAll( '[data-repeater]' )
		.forEach( function ( repeater ) {
			const rows = repeater.querySelector( '[data-repeater-rows]' );
			const template = repeater.querySelector(
				'[data-repeater-template]'
			);
			const add = repeater.querySelector( '[data-repeater-add]' );

			if ( ! rows || ! template || ! add ) {
				return;
			}

			rows.addEventListener( 'click', function ( event ) {
				const remove = event.target.closest( '[data-repeater-remove]' );
				const row = remove ? remove.closest( 'tr' ) : null;

				if ( ! remove || ! row || ! rows.contains( row ) ) {
					return;
				}

				event.preventDefault();
				row.remove();
			} );

			add.addEventListener( 'click', function () {
				const index = parseInt(
					repeater.dataset.nextIndex ||
						String( rows.children.length ),
					10
				);
				const html = template.innerHTML.replace(
					/__index__/g,
					String( index )
				);
				const wrapper = document.createElement( 'tbody' );
				let row = null;

				wrapper.innerHTML = html.trim();
				row = wrapper.firstElementChild;

				if ( ! row ) {
					return;
				}

				rows.appendChild( row );
				repeater.dataset.nextIndex = String( index + 1 );

				const firstInput = row.querySelector(
					'input:not([type="checkbox"])'
				);
				if ( firstInput ) {
					firstInput.focus();
				}
			} );
		} );
} )();
