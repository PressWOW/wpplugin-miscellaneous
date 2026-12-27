const { loadPluginScript } = require( './script-loader' );

function createJQueryMock() {
	const posts = [];

	class JQueryCollection {
		constructor( elements ) {
			this.elements = elements.filter( Boolean );
			this.length = this.elements.length;
			this.elements.forEach( ( element, index ) => {
				this[ index ] = element;
			} );
		}

		sortable( arg, key, value ) {
			const element = this.elements[ 0 ];
			if ( ! element ) {
				return this;
			}

			element._sortableState = element._sortableState || {};

			if ( 'object' === typeof arg ) {
				element._sortableOptions = arg;
				if ( 'function' === typeof arg.create ) {
					arg.create();
				}
				return this;
			}

			if ( 'option' === arg ) {
				if ( 3 === arguments.length ) {
					element._sortableState[ key ] = value;
					return this;
				}
				return element._sortableState[ key ];
			}

			if ( 'disable' === arg || 'enable' === arg || 'cancel' === arg ) {
				element._sortableState[ arg ] = true;
			}

			return this;
		}

		addClass( className ) {
			this.elements.forEach( ( element ) =>
				element.classList.add( ...className.split( ' ' ) )
			);
			return this;
		}

		removeClass( className ) {
			this.elements.forEach( ( element ) =>
				element.classList.remove( ...className.split( ' ' ) )
			);
			return this;
		}

		find( selector ) {
			return new JQueryCollection(
				this.elements.flatMap( ( element ) =>
					Array.from( element.querySelectorAll( selector ) )
				)
			);
		}

		children() {
			return new JQueryCollection(
				this.elements.flatMap( ( element ) =>
					Array.from( element.children )
				)
			);
		}

		width() {
			return 100;
		}

		height() {
			return 24;
		}

		empty() {
			this.elements.forEach( ( element ) => {
				element.innerHTML = '';
			} );
			return this;
		}

		css( property, value ) {
			this.elements.forEach( ( element ) => {
				element.style[ property ] = value;
			} );
			return this;
		}

		prev() {
			const element = this.elements[ 0 ];
			return new JQueryCollection( [
				element ? element.previousElementSibling : null,
			] );
		}

		next() {
			const element = this.elements[ 0 ];
			return new JQueryCollection( [
				element ? element.nextElementSibling : null,
			] );
		}

		attr( name ) {
			const element = this.elements[ 0 ];
			return element ? element.getAttribute( name ) : undefined;
		}

		keydown( callback ) {
			document.addEventListener( 'keydown', callback );
			return this;
		}
	}

	function jQuery( selector ) {
		if ( selector instanceof JQueryCollection ) {
			return selector;
		}

		if ( selector === document || selector instanceof window.Element ) {
			return new JQueryCollection( [ selector ] );
		}

		return new JQueryCollection(
			Array.from( document.querySelectorAll( selector ) )
		);
	}

	jQuery.post = jest.fn( ( url, payload, callback ) => {
		const post = { url, payload, callback, failure: null };
		posts.push( post );
		return {
			fail: ( failure ) => {
				post.failure = failure;
			},
		};
	} );
	jQuery.posts = posts;

	return jQuery;
}

function renderRows() {
	document.body.innerHTML = `
		<table class="wp-list-table">
			<tbody>
				<tr id="post-4" class="iedit">
					<th class="check-column"></th>
					<td class="title column-title">
						<div id="inline_4">
							<span class="menu_order">1</span>
							<span class="post_parent">0</span>
							<span class="post_title">Before</span>
						</div>
						<a class="row-title">Before</a>
					</td>
				</tr>
				<tr id="post-7" class="iedit alternate">
					<th class="check-column"></th>
					<td class="title column-title">
						<div id="inline_7">
							<span class="menu_order">2</span>
							<span class="post_parent">0</span>
							<span class="post_title">Moved</span>
						</div>
						<a class="row-title">Moved</a>
					</td>
				</tr>
				<tr id="post-9" class="iedit">
					<th class="check-column"></th>
					<td class="title column-title">
						<div id="inline_9">
							<span class="menu_order">3</span>
							<span class="post_parent">0</span>
							<span class="post_title">After</span>
						</div>
						<a class="row-title">After</a>
					</td>
				</tr>
			</tbody>
		</table>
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

describe( 'page ordering script', () => {
	beforeEach( () => {
		renderRows();
		window.ajaxurl = '/wp-admin/admin-ajax.php';
		window.pwmisc_page_ordering_data = { _wpnonce: 'nonce' };
		window.pwmisc_page_ordering_reload = jest.fn();
		window.wp = {
			htmlEntities: {
				decodeEntities: ( value ) => value.replaceAll( '&mdash;', '—' ),
			},
		};
		window.jQuery = createJQueryMock();
		global.jQuery = window.jQuery;
	} );

	afterEach( () => {
		delete window.ajaxurl;
		delete window.pwmisc_page_ordering_data;
		delete window.pwmisc_page_ordering_reload;
		delete window.wp;
		delete window.jQuery;
		delete global.jQuery;
		document.body.innerHTML = '';
	} );

	it( 'posts moved row neighbors and restores sortable state after the final response', () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		const tbody = document.querySelector( '.wp-list-table tbody' );
		const row = document.getElementById( 'post-7' );
		const options = tbody._sortableOptions;

		options.update( null, { item: window.jQuery( row ) } );

		expect( tbody.classList.contains( 'pwmisc-po-updating' ) ).toBe( true );
		expect( row.classList.contains( 'pwmisc-po-updating-row' ) ).toBe(
			true
		);
		expect(
			row.querySelector( '.check-column' ).classList.contains( 'spinner' )
		).toBe( true );
		expect( window.jQuery.post ).toHaveBeenCalledWith(
			'/wp-admin/admin-ajax.php',
			{
				action: 'pwmisc_page_ordering',
				id: '7',
				previd: '4',
				nextid: '9',
				_wpnonce: 'nonce',
			},
			expect.any( Function )
		);

		window.jQuery.posts[ 0 ].callback(
			JSON.stringify( {
				new_pos: {
					7: { menu_order: 1, post_parent: 4, depth: 2 },
					9: 2,
				},
			} )
		);

		expect(
			document.querySelector( '#inline_7 .menu_order' ).textContent
		).toBe( '1' );
		expect(
			document.querySelector( '#inline_7 .post_parent' ).textContent
		).toBe( '4' );
		expect(
			document.querySelector( '#post-7 .row-title' ).textContent
		).toBe( '— — Moved' );
		expect(
			document.querySelector( '#inline_9 .menu_order' ).textContent
		).toBe( '2' );
		expect( tbody.classList.contains( 'pwmisc-po-updating' ) ).toBe(
			false
		);
		expect( row.classList.contains( 'pwmisc-po-updating-row' ) ).toBe(
			false
		);
		expect( tbody._sortableState.enable ).toBe( true );
	} );

	it( 'sends continuation requests when the server returns a next page-ordering batch', () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		const tbody = document.querySelector( '.wp-list-table tbody' );
		const row = document.getElementById( 'post-7' );

		tbody._sortableOptions.update( null, { item: window.jQuery( row ) } );
		window.jQuery.posts[ 0 ].callback(
			JSON.stringify( {
				new_pos: {},
				next: {
					id: 10,
					previd: 7,
					nextid: 11,
					start: 3,
					excluded: [ 7, 10 ],
				},
			} )
		);

		expect( window.jQuery.post ).toHaveBeenLastCalledWith(
			'/wp-admin/admin-ajax.php',
			{
				action: 'pwmisc_page_ordering',
				id: 10,
				previd: 7,
				nextid: 11,
				start: 3,
				_wpnonce: 'nonce',
				excluded: '[7,10]',
			},
			expect.any( Function )
		);
		expect( tbody.classList.contains( 'pwmisc-po-updating' ) ).toBe( true );
	} );

	it( 'cancels the update when escape sets the sortable prevention flag', () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		const tbody = document.querySelector( '.wp-list-table tbody' );
		const row = document.getElementById( 'post-7' );

		document.dispatchEvent(
			new window.KeyboardEvent( 'keydown', { key: 'Escape' } )
		);
		tbody._sortableOptions.update( null, { item: window.jQuery( row ) } );

		expect( window.jQuery.post ).not.toHaveBeenCalled();
		expect( row.classList.contains( 'pwmisc-po-updating-row' ) ).toBe(
			false
		);
		expect( tbody._sortableState.preventUpdate ).toBe( false );
	} );

	it( 'renders only distinct valid controls with accessible labels', () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		expect(
			Array.from(
				document.querySelectorAll( '#post-4 .pwmisc-po-button' )
			).map( ( button ) => button.dataset.pwmiscPoAction )
		).toEqual( [ 'down', 'bottom' ] );
		expect(
			Array.from(
				document.querySelectorAll( '#post-7 .pwmisc-po-button' )
			).map( ( button ) => button.dataset.pwmiscPoAction )
		).toEqual( [ 'up', 'down' ] );
		expect(
			Array.from(
				document.querySelectorAll( '#post-9 .pwmisc-po-button' )
			).map( ( button ) => button.dataset.pwmiscPoAction )
		).toEqual( [ 'top', 'up' ] );

		const moveUp = document.querySelector(
			'#post-7 [data-pwmisc-po-action="up"]'
		);
		expect( moveUp.getAttribute( 'aria-label' ) ).toBe( 'Move Moved up' );
		expect( moveUp.title ).toBe( 'Move Moved up' );
		expect(
			moveUp.querySelectorAll( '.dashicons-arrow-up-alt2' )
		).toHaveLength( 1 );
		expect(
			document.querySelectorAll(
				'#post-9 [data-pwmisc-po-action="top"] .dashicons-arrow-up-alt2'
			)
		).toHaveLength( 2 );
		expect(
			document.querySelectorAll(
				'#post-4 [data-pwmisc-po-action="bottom"] .dashicons-arrow-down-alt2'
			)
		).toHaveLength( 2 );
	} );

	it( 'does not render controls for entries without siblings', () => {
		renderHierarchyRows();
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		expect(
			document.querySelectorAll( '#post-11 .pwmisc-po-button' )
		).toHaveLength( 0 );
		expect(
			document.querySelectorAll( '#post-12 .pwmisc-po-button' )
		).toHaveLength( 0 );
	} );

	it( 'moves an entry to the top and submits direct sibling boundaries', () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		document
			.querySelector( '#post-9 [data-pwmisc-po-action="top"]' )
			.click();

		expect(
			Array.from( document.querySelectorAll( 'tr.iedit' ) ).map(
				( row ) => row.id
			)
		).toEqual( [ 'post-9', 'post-4', 'post-7' ] );
		expect( window.jQuery.posts[ 0 ].payload ).toEqual( {
			action: 'pwmisc_page_ordering',
			id: '9',
			previd: false,
			nextid: '4',
			_wpnonce: 'nonce',
		} );
	} );

	it.each( [
		[ 'up', [ 'post-7', 'post-4', 'post-9' ], '7', false, '4' ],
		[ 'down', [ 'post-4', 'post-9', 'post-7' ], '7', '9', false ],
	] )(
		'moves the middle entry %s by one sibling',
		( action, expectedRows, id, previous, next ) => {
			loadPluginScript(
				'features/page-ordering/assets/js/page-ordering.js'
			);

			document
				.querySelector(
					`#post-7 [data-pwmisc-po-action="${ action }"]`
				)
				.click();

			expect(
				Array.from( document.querySelectorAll( 'tr.iedit' ) ).map(
					( row ) => row.id
				)
			).toEqual( expectedRows );
			expect( window.jQuery.posts[ 0 ].payload.id ).toBe( id );
			expect( window.jQuery.posts[ 0 ].payload.previd ).toBe( previous );
			expect( window.jQuery.posts[ 0 ].payload.nextid ).toBe( next );
		}
	);

	it( 'moves a parent together with its descendant rows', () => {
		renderHierarchyRows();
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		document
			.querySelector( '#post-4 [data-pwmisc-po-action="bottom"]' )
			.click();

		expect(
			Array.from( document.querySelectorAll( 'tr.iedit' ) ).map(
				( row ) => row.id
			)
		).toEqual( [ 'post-7', 'post-9', 'post-4', 'post-11', 'post-12' ] );
		expect( window.jQuery.posts[ 0 ].payload.previd ).toBe( '9' );
		expect( window.jQuery.posts[ 0 ].payload.nextid ).toBe( false );
		expect(
			document.querySelector( '#inline_4 .post_parent' ).textContent
		).toBe( '0' );
	} );

	it( 'rolls back a button move and announces an initial request failure', () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		document
			.querySelector( '#post-9 [data-pwmisc-po-action="top"]' )
			.click();
		window.jQuery.posts[ 0 ].failure();

		expect(
			Array.from( document.querySelectorAll( 'tr.iedit' ) ).map(
				( row ) => row.id
			)
		).toEqual( [ 'post-4', 'post-7', 'post-9' ] );
		expect(
			document.querySelector( '.pwmisc-po-error' ).getAttribute( 'role' )
		).toBe( 'alert' );
		expect(
			document
				.querySelector( '.pwmisc-po-error' )
				.getAttribute( 'aria-live' )
		).toBe( 'assertive' );
		document.querySelector( '.pwmisc-po-error .notice-dismiss' ).click();
		expect( document.querySelector( '.pwmisc-po-error' ) ).toBeNull();
	} );

	it( 'blocks repeated button clicks while an ordering request is active', () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		const moveTop = document.querySelector(
			'#post-9 [data-pwmisc-po-action="top"]'
		);
		const moveDown = document.querySelector(
			'#post-4 [data-pwmisc-po-action="down"]'
		);
		moveTop.click();
		moveDown.click();

		expect( window.jQuery.post ).toHaveBeenCalledTimes( 1 );
		expect( moveTop.disabled ).toBe( true );
		expect( moveDown.disabled ).toBe( true );
	} );

	it( 'restores the original position after a malformed initial response', () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		document
			.querySelector( '#post-9 [data-pwmisc-po-action="top"]' )
			.click();
		window.jQuery.posts[ 0 ].callback( 'not-json' );

		expect(
			Array.from( document.querySelectorAll( 'tr.iedit' ) ).map(
				( row ) => row.id
			)
		).toEqual( [ 'post-4', 'post-7', 'post-9' ] );
		expect( document.querySelector( '.pwmisc-po-error' ) ).not.toBeNull();
		expect( window.pwmisc_page_ordering_reload ).not.toHaveBeenCalled();
	} );

	it( 'rebuilds controls and restores focus after a successful move', () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		const moveTop = document.querySelector(
			'#post-9 [data-pwmisc-po-action="top"]'
		);
		moveTop.focus();
		moveTop.click();
		window.jQuery.posts[ 0 ].callback(
			JSON.stringify( {
				new_pos: {
					9: { menu_order: 1, post_parent: 0, depth: 0 },
					4: 2,
					7: 3,
				},
				next: false,
			} )
		);

		expect( document.activeElement.closest( 'tr' ).id ).toBe( 'post-9' );
		expect( document.activeElement.dataset.pwmiscPoAction ).toBe( 'down' );
		expect(
			document.querySelector( '#post-9 [data-pwmisc-po-action="down"]' )
		).not.toBeNull();
		expect(
			document.querySelector( '#post-9 [data-pwmisc-po-action="top"]' )
		).toBeNull();
	} );

	it( 'reloads after a continuation request fails following an accepted batch', () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		document
			.querySelector( '#post-9 [data-pwmisc-po-action="top"]' )
			.click();
		window.jQuery.posts[ 0 ].callback(
			JSON.stringify( {
				new_pos: { 9: { menu_order: 1, post_parent: 0, depth: 0 } },
				next: {
					id: 9,
					previd: false,
					nextid: 4,
					start: 2,
					excluded: [ 9 ],
				},
			} )
		);
		window.jQuery.posts[ 1 ].failure();

		expect( window.pwmisc_page_ordering_reload ).toHaveBeenCalledTimes( 1 );
		expect( document.querySelector( '.pwmisc-po-error' ) ).toBeNull();
	} );

	it( 'reloads when the server reports that a moved post has children', () => {
		loadPluginScript( 'features/page-ordering/assets/js/page-ordering.js' );

		document
			.querySelector( '#post-9 [data-pwmisc-po-action="top"]' )
			.click();
		window.jQuery.posts[ 0 ].callback( 'children' );

		expect( window.pwmisc_page_ordering_reload ).toHaveBeenCalledTimes( 1 );
	} );
} );
