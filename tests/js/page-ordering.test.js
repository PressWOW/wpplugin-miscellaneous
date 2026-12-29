const { loadPluginScript } = require( './script-loader' );

function flushFetch() {
	return new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
}

function rowMarkup( id, parent, title, order ) {
	return `<tr id="post-${ id }" class="iedit">
		<th class="check-column"></th>
		<td class="title column-title">
			<div id="inline_${ id }">
				<span class="menu_order">${ order }</span>
				<span class="post_parent">${ parent }</span>
				<span class="post_title">${ title }</span>
			</div>
			<a href="#" class="row-title">${ title }</a>
		</td>
	</tr>`;
}

function renderFlatRows() {
	document.body.innerHTML = `
		<div class="wrap"><h1>Pages</h1></div>
		<table class="wp-list-table"><tbody>
			${ rowMarkup( 4, 0, 'Before', 1 ) }
			${ rowMarkup( 7, 0, 'Moved', 2 ) }
			${ rowMarkup( 9, 0, 'After', 3 ) }
		</tbody></table>
	`;
}

function renderHierarchyRows() {
	document.body.innerHTML = `
		<div class="wrap"><h1>Pages</h1></div>
		<table class="wp-list-table"><tbody>
			${ rowMarkup( 4, 0, 'Parent', 1 ) }
			${ rowMarkup( 11, 4, 'Child', 1 ) }
			${ rowMarkup( 12, 11, 'Grandchild', 1 ) }
			${ rowMarkup( 7, 0, 'Middle', 2 ) }
			${ rowMarkup( 9, 0, 'Last', 3 ) }
		</tbody></table>
	`;
}

function rowIds() {
	return Array.from( document.querySelectorAll( 'tr.iedit' ) ).map(
		( row ) => row.id
	);
}

function mockFetchQueue() {
	const requests = [];
	window.fetch = jest.fn( ( url, init ) => {
		const params = Object.fromEntries( init.body.entries() );
		return new Promise( ( resolve, reject ) => {
			requests.push( {
				url,
				params,
				respond: ( body, ok = true ) =>
					resolve( {
						ok,
						status: ok ? 200 : 500,
						text: () =>
							Promise.resolve(
								typeof body === 'string'
									? body
									: JSON.stringify( body )
							),
					} ),
				fail: () => reject( new Error( 'network failure' ) ),
			} );
		} );
	} );
	return requests;
}

function mockRowRects( heights = 40 ) {
	Array.from( document.querySelectorAll( 'tr.iedit' ) ).forEach(
		( row, index ) => {
			row.getBoundingClientRect = () => ( {
				top: index * heights,
				bottom: ( index + 1 ) * heights,
				left: 0,
				right: 400,
				width: 400,
				height: heights,
			} );
		}
	);
}

describe( 'page ordering script', () => {
	let requests;

	beforeEach( () => {
		renderFlatRows();
		window.ajaxurl = '/wp-admin/admin-ajax.php';
		window.pwmisc_page_ordering_data = { _wpnonce: 'nonce' };
		window.pwmisc_page_ordering_reload = jest.fn();
		requests = mockFetchQueue();
	} );

	afterEach( () => {
		delete window.ajaxurl;
		delete window.pwmisc_page_ordering_data;
		delete window.pwmisc_page_ordering_reload;
		delete window.fetch;
		document.body.innerHTML = '';
	} );

	it( 'renders only valid sibling controls with accessible labels and SVG icons', () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		const actionsFor = ( id ) =>
			Array.from(
				document.querySelectorAll( `#post-${ id } .pwmisc-po-button` )
			).map( ( button ) => button.dataset.pwmiscPoAction );

		expect( actionsFor( 4 ) ).toEqual( [ 'down', 'bottom' ] );
		expect( actionsFor( 7 ) ).toEqual( [ 'up', 'down' ] );
		expect( actionsFor( 9 ) ).toEqual( [ 'top', 'up' ] );

		const moveUp = document.querySelector(
			'#post-7 [data-pwmisc-po-action="up"]'
		);
		expect( moveUp.getAttribute( 'aria-label' ) ).toBe( 'Move Moved up' );
		expect( moveUp.querySelector( 'svg' ) ).not.toBeNull();

		renderHierarchyRows();
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );
		expect(
			document.querySelectorAll( '#post-11 .pwmisc-po-button' )
		).toHaveLength( 0 );
		expect(
			document.querySelectorAll( '#post-12 .pwmisc-po-button' )
		).toHaveLength( 0 );
	} );

	it.each( [
		[ 'top', 9, [ 'post-9', 'post-4', 'post-7' ], '', '4' ],
		[ 'up', 7, [ 'post-7', 'post-4', 'post-9' ], '', '4' ],
		[ 'down', 7, [ 'post-4', 'post-9', 'post-7' ], '9', '' ],
	] )(
		'moves entry %s via button, posts neighbor payload, updates positions, and restores focus',
		async ( action, postId, expectedOrder, previd, nextid ) => {
			loadPluginScript(
				'features/page-ordering/assets/js/page-ordering.js'
			);

			const button = document.querySelector(
				`#post-${ postId } [data-pwmisc-po-action="${ action }"]`
			);
			button.focus();
			button.click();

			expect( rowIds() ).toEqual( expectedOrder );
			expect(
				document
					.querySelector( '.wp-list-table tbody' )
					.classList.contains( 'pwmisc-po-updating' )
			).toBe( true );
			expect( requests[ 0 ].params ).toEqual( {
				action: 'pwmisc_page_ordering',
				id: String( postId ),
				previd,
				nextid,
				_wpnonce: 'nonce',
			} );

			// Blocks concurrent clicks while request is in flight.
			document.querySelector( '#post-4 .pwmisc-po-button' )?.click();
			expect( requests ).toHaveLength( 1 );

			requests[ 0 ].respond( {
				new_pos: {
					[ postId ]: { menu_order: 1, post_parent: 4, depth: 2 },
					4: 2,
				},
				next: false,
			} );
			await flushFetch();

			expect(
				document.querySelector( `#inline_${ postId } .menu_order` )
					.textContent
			).toBe( '1' );
			expect(
				document.querySelector( `#post-${ postId } .row-title` )
					.textContent
			).toMatch( /^— — / );
			expect( document.activeElement.closest( 'tr' ).id ).toBe(
				`post-${ postId }`
			);
			expect(
				document
					.querySelector( '.wp-list-table tbody' )
					.classList.contains( 'pwmisc-po-updating' )
			).toBe( false );
		}
	);

	it( 'moves a parent row together with its descendant subtree', () => {
		renderHierarchyRows();
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		document
			.querySelector( '#post-4 [data-pwmisc-po-action="bottom"]' )
			.click();

		expect( rowIds() ).toEqual( [
			'post-7',
			'post-9',
			'post-4',
			'post-11',
			'post-12',
		] );
		expect( requests[ 0 ].params ).toMatchObject( {
			id: '4',
			previd: '9',
			nextid: '',
		} );
	} );

	it( 'supports pointer drag-and-drop and cancels cleanly on Escape', async () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );
		mockRowRects( 40 );

		const row = document.getElementById( 'post-9' );
		const fire = ( target, type, init ) =>
			target.dispatchEvent(
				new window.MouseEvent( type, {
					bubbles: true,
					cancelable: true,
					...init,
				} )
			);

		// Cancel drag with Escape — no request sent and order preserved.
		fire( row, 'pointerdown', { button: 0, clientX: 50, clientY: 100 } );
		fire( document, 'pointermove', { clientX: 50, clientY: 5 } );
		document.dispatchEvent(
			new window.KeyboardEvent( 'keydown', { key: 'Escape' } )
		);
		fire( document, 'pointerup', { clientX: 50, clientY: 5 } );
		expect( requests ).toHaveLength( 0 );
		expect( rowIds() ).toEqual( [ 'post-4', 'post-7', 'post-9' ] );

		// Complete drag to top — posts reordered neighbors.
		mockRowRects( 40 );
		fire( row, 'pointerdown', { button: 0, clientX: 50, clientY: 100 } );
		fire( document, 'pointermove', { clientX: 50, clientY: -10 } );
		fire( document, 'pointerup', { clientX: 50, clientY: -10 } );

		expect( rowIds() ).toEqual( [ 'post-9', 'post-4', 'post-7' ] );
		expect( requests ).toHaveLength( 1 );
		expect( requests[ 0 ].params ).toMatchObject( {
			id: '9',
			previd: '',
			nextid: '4',
		} );
	} );

	it( 'rolls back and announces an alert on initial network or malformed JSON failure', async () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		document
			.querySelector( '#post-9 [data-pwmisc-po-action="top"]' )
			.click();
		requests[ 0 ].fail();
		await flushFetch();

		expect( rowIds() ).toEqual( [ 'post-4', 'post-7', 'post-9' ] );
		const notice = document.querySelector( '.pwmisc-po-error' );
		expect( notice.getAttribute( 'role' ) ).toBe( 'alert' );
		expect( notice.getAttribute( 'aria-live' ) ).toBe( 'assertive' );
		notice.querySelector( '.notice-dismiss' ).click();
		expect( document.querySelector( '.pwmisc-po-error' ) ).toBeNull();

		document
			.querySelector( '#post-9 [data-pwmisc-po-action="top"]' )
			.click();
		requests[ 1 ].respond( 'not-json' );
		await flushFetch();

		expect( rowIds() ).toEqual( [ 'post-4', 'post-7', 'post-9' ] );
		expect( document.querySelector( '.pwmisc-po-error' ) ).not.toBeNull();
		expect( window.pwmisc_page_ordering_reload ).not.toHaveBeenCalled();
	} );

	it( 'handles continuation batches and reloads on mid-batch failure', async () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		document
			.querySelector( '#post-9 [data-pwmisc-po-action="top"]' )
			.click();
		requests[ 0 ].respond( {
			new_pos: { 9: { menu_order: 1, post_parent: 0, depth: 0 } },
			next: {
				id: 9,
				previd: false,
				nextid: 4,
				start: 2,
				excluded: [ 9 ],
			},
		} );
		await flushFetch();

		expect( requests ).toHaveLength( 2 );
		expect( requests[ 1 ].params ).toMatchObject( {
			action: 'pwmisc_page_ordering',
			id: '9',
			start: '2',
			excluded: '[9]',
		} );

		requests[ 1 ].fail();
		await flushFetch();
		expect( window.pwmisc_page_ordering_reload ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'reloads immediately when the server returns the bare children signal', async () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		document
			.querySelector( '#post-9 [data-pwmisc-po-action="top"]' )
			.click();
		requests[ 0 ].respond( 'children' );
		await flushFetch();
		expect( window.pwmisc_page_ordering_reload ).toHaveBeenCalledTimes( 1 );
	} );
} );
