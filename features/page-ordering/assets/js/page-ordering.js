/**
 * Page Ordering administration controls.
 *
 * Vanilla pointer drag-and-drop and floating sibling arrow controls.
 *
 * @package
 */
( () => {
	'use strict';

	const table = document.querySelector( '.wp-list-table' );
	const tbody = table?.querySelector( 'tbody' );
	const config = window.pwmisc_page_ordering_data;
	if ( ! table || ! tbody || ! config ) {
		return;
	}

	const reloadPage =
		window.pwmisc_page_ordering_reload ||
		( () => window.location.reload() );

	const strings = config.strings || {
		moveTop: 'Move %s to top',
		moveUp: 'Move %s up',
		moveDown: 'Move %s down',
		moveBottom: 'Move %s to bottom',
		error: 'The new order could not be saved. Please try again.',
		dismiss: 'Dismiss this notice.',
	};

	const ACTIONS = {
		top: [
			strings.moveTop,
			'<path d="m17 11-5-5-5 5"/><path d="m17 18-5-5-5 5"/>',
		],
		up: [ strings.moveUp, '<path d="m18 15-6-6-6 6"/>' ],
		down: [ strings.moveDown, '<path d="m6 9 6 6 6-6"/>' ],
		bottom: [
			strings.moveBottom,
			'<path d="m7 6 5 5 5-5"/><path d="m7 13 5 5 5-5"/>',
		],
	};

	const ROW_SELECTOR = ':scope > tr.iedit[id^="post-"]';
	const DRAG_CANCEL =
		'input, textarea, button, select, option, .inline-edit-row, .pwmisc-po-controls';

	let busy = false;
	let suppressClick = false;

	table.classList.add( 'pwmisc-po-table' );
	tbody.classList.add( 'pwmisc-po-sortable' );

	const getPostId = ( row ) =>
		row?.id?.startsWith( 'post-' )
			? Number.parseInt( row.id.slice( 5 ), 10 ) || 0
			: 0;

	const buildHierarchy = () => {
		const entries = [];
		const byId = {};
		const siblings = {};
		for ( const row of tbody.querySelectorAll( ROW_SELECTOR ) ) {
			const id = getPostId( row );
			if ( ! id ) {
				continue;
			}
			const parentId =
				Number.parseInt(
					row.querySelector( `#inline_${ id } .post_parent` )
						?.textContent || '0',
					10
				) || 0;
			const entry = { id, parentId, row };
			entries.push( entry );
			byId[ id ] = entry;
			( siblings[ parentId ] ||= [] ).push( entry );
		}
		return { entries, byId, siblings };
	};

	const getSubtreeRows = ( entry, hierarchy ) => {
		if ( ! entry ) {
			return [];
		}
		const rows = [ entry.row ];
		const isDescendant = ( candidate ) => {
			const seen = new Set();
			for (
				let pid = candidate.parentId;
				pid && ! seen.has( pid );
				pid = hierarchy.byId[ pid ]?.parentId || 0
			) {
				if ( pid === entry.id ) {
					return true;
				}
				seen.add( pid );
			}
			return false;
		};
		for (
			let i = hierarchy.entries.indexOf( entry ) + 1;
			i < hierarchy.entries.length &&
			isDescendant( hierarchy.entries[ i ] );
			i++
		) {
			rows.push( hierarchy.entries[ i ].row );
		}
		return rows;
	};

	const renderControls = () => {
		table
			.querySelectorAll( '.pwmisc-po-controls' )
			.forEach( ( el ) => el.remove() );

		const hierarchy = buildHierarchy();
		for ( const entry of hierarchy.entries ) {
			const siblings = hierarchy.siblings[ entry.parentId ] || [];
			if ( siblings.length < 2 ) {
				continue;
			}
			const cell =
				entry.row.querySelector( '.column-title' ) ||
				entry.row.querySelector( '.row-title' )?.closest( 'td, th' );
			if ( ! cell ) {
				continue;
			}
			cell.classList.add( 'pwmisc-po-title-cell' );

			const title =
				entry.row
					.querySelector( `#inline_${ entry.id } .post_title` )
					?.textContent.trim() || '';
			const index = siblings.indexOf( entry );
			const groups = [
				[
					'upper',
					[
						...( index > 1 ? [ 'top' ] : [] ),
						...( index > 0 ? [ 'up' ] : [] ),
					],
				],
				[
					'lower',
					[
						...( index < siblings.length - 1 ? [ 'down' ] : [] ),
						...( index < siblings.length - 2 ? [ 'bottom' ] : [] ),
					],
				],
			];

			for ( const [ pos, actions ] of groups ) {
				if ( ! actions.length ) {
					continue;
				}
				const group = document.createElement( 'span' );
				group.className = `pwmisc-po-controls pwmisc-po-controls--${ pos }`;
				for ( const action of actions ) {
					const [ template, paths ] = ACTIONS[ action ];
					const label = template.replace( '%s', () => title );
					const btn = document.createElement( 'button' );
					btn.type = 'button';
					btn.className = 'pwmisc-po-button button button-small';
					btn.dataset.pwmiscPoAction = action;
					btn.setAttribute( 'aria-label', label );
					btn.title = label;
					btn.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">${ paths }</svg>`;
					group.appendChild( btn );
				}
				cell.appendChild( group );
			}
		}
	};

	const restripeRows = () =>
		tbody
			.querySelectorAll( ':scope > tr.iedit' )
			.forEach( ( row, index ) =>
				row.classList.toggle( 'alternate', index % 2 === 0 )
			);

	const setBusyState = ( activeRow ) => {
		busy = Boolean( activeRow );
		tbody.classList.toggle( 'pwmisc-po-updating', busy );
		if ( activeRow ) {
			activeRow.classList.add( 'pwmisc-po-updating-row' );
			activeRow
				.querySelector( '.check-column' )
				?.classList.add( 'spinner', 'is-active' );
			table
				.querySelectorAll( '.pwmisc-po-button' )
				.forEach( ( btn ) => ( btn.disabled = true ) );
		} else {
			table
				.querySelectorAll( '.pwmisc-po-updating-row' )
				.forEach( ( row ) => {
					row.classList.remove( 'pwmisc-po-updating-row' );
					row.querySelector( '.check-column' )?.classList.remove(
						'spinner',
						'is-active'
					);
				} );
		}
	};

	const showErrorNotice = () => {
		document.querySelector( '.pwmisc-po-error' )?.remove();
		const notice = document.createElement( 'div' );
		notice.className = 'notice notice-error is-dismissible pwmisc-po-error';
		notice.setAttribute( 'role', 'alert' );
		notice.setAttribute( 'aria-live', 'assertive' );
		notice.innerHTML =
			'<p></p><button type="button" class="notice-dismiss"><span class="screen-reader-text"></span></button>';
		notice.querySelector( 'p' ).textContent = strings.error;
		notice.querySelector( '.screen-reader-text' ).textContent =
			strings.dismiss;
		notice
			.querySelector( '.notice-dismiss' )
			.addEventListener( 'click', () => notice.remove() );

		const anchor =
			document.querySelector( '.wrap h1, .wrap .wp-heading-inline' ) ||
			table;
		anchor.parentNode.insertBefore(
			notice,
			anchor === table ? table : anchor.nextSibling
		);
	};

	const applyPositions = ( newPos ) => {
		for ( const [ postId, value ] of Object.entries( newPos ) ) {
			const inlineEl = document.getElementById( `inline_${ postId }` );
			if ( ! inlineEl ) {
				continue;
			}
			const orderEl = inlineEl.querySelector( '.menu_order' );
			if ( value && typeof value === 'object' ) {
				if ( orderEl && value.menu_order !== undefined ) {
					orderEl.textContent = value.menu_order;
				}
				const parentEl = inlineEl.querySelector( '.post_parent' );
				if ( parentEl && value.post_parent !== undefined ) {
					parentEl.textContent = value.post_parent;
				}
				const titleEl = inlineEl.querySelector( '.post_title' );
				const rowTitle =
					inlineEl.parentNode.querySelector( '.row-title' );
				if ( titleEl && rowTitle && value.depth !== undefined ) {
					rowTitle.textContent = `${ '— '.repeat( value.depth ) }${
						titleEl.textContent
					}`;
				}
			} else if ( orderEl ) {
				orderEl.textContent = value;
			}
		}
	};

	const restoreFocus = ( op ) => {
		if ( ! op?.focusAction ) {
			return;
		}
		const row = document.getElementById( `post-${ op.postId }` );
		(
			row?.querySelector(
				`[data-pwmisc-po-action="${ op.focusAction }"]`
			) ||
			row?.querySelector( '.pwmisc-po-button' ) ||
			row?.querySelector( '.row-title' )
		)?.focus();
	};

	const handleFailure = ( op ) => {
		if ( op && ! op.serverAccepted ) {
			op.rows.forEach( ( r ) =>
				tbody.insertBefore( r, op.originalNext )
			);
			restripeRows();
			setBusyState( null );
			renderControls();
			restoreFocus( op );
			showErrorNotice();
			return;
		}
		reloadPage();
	};

	const sendRequest = async ( payload, op ) => {
		const body = new URLSearchParams();
		for ( const [ key, value ] of Object.entries( payload ) ) {
			body.set(
				key,
				value === false || value === null || value === undefined
					? ''
					: String( value )
			);
		}
		try {
			const response = await window.fetch( window.ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				body,
			} );
			if ( ! response.ok ) {
				return handleFailure( op );
			}
			const text = await response.text();
			if ( text === 'children' ) {
				return reloadPage();
			}
			const data = JSON.parse( text );
			if ( ! data?.new_pos ) {
				return handleFailure( op );
			}
			if ( op ) {
				op.serverAccepted = true;
			}
			applyPositions( data.new_pos );
			if ( data.next ) {
				return sendRequest(
					{
						action: 'pwmisc_page_ordering',
						...data.next,
						_wpnonce: config._wpnonce,
						excluded: JSON.stringify( data.next.excluded ),
					},
					op
				);
			}
			setBusyState( null );
			restripeRows();
			renderControls();
			if ( op?.highlight ) {
				op.rows.forEach( ( r ) => {
					r.classList.add( 'pwmisc-po-moved' );
					window.setTimeout(
						() => r.classList.remove( 'pwmisc-po-moved' ),
						1200
					);
				} );
			}
			restoreFocus( op );
		} catch {
			handleFailure( op );
		}
	};

	const moveByButton = ( button ) => {
		if ( busy ) {
			return;
		}
		const row = button.closest( 'tr.iedit' );
		const hierarchy = buildHierarchy();
		const entry = hierarchy.byId[ getPostId( row ) ];
		if ( ! entry ) {
			return;
		}
		const siblings = hierarchy.siblings[ entry.parentId ];
		const index = siblings.indexOf( entry );
		const action = button.dataset.pwmiscPoAction;
		const targetIndex = {
			top: 0,
			up: index - 1,
			down: index + 1,
			bottom: siblings.length - 1,
		}[ action ];
		if (
			targetIndex === undefined ||
			targetIndex < 0 ||
			targetIndex >= siblings.length ||
			targetIndex === index
		) {
			return;
		}

		const rows = getSubtreeRows( entry, hierarchy );
		const originalNext = rows.at( -1 ).nextSibling;
		const target = siblings[ targetIndex ];
		const reference =
			targetIndex < index
				? target.row
				: getSubtreeRows( target, hierarchy ).at( -1 ).nextSibling;

		rows.forEach( ( moved ) => tbody.insertBefore( moved, reference ) );
		restripeRows();

		// Compute neighbors directly from the updated sibling order without re-walking the DOM.
		const nextSiblings = siblings.filter( ( item ) => item !== entry );
		nextSiblings.splice( targetIndex, 0, entry );
		setBusyState( row );
		sendRequest(
			{
				action: 'pwmisc_page_ordering',
				id: entry.id,
				previd:
					targetIndex > 0
						? nextSiblings[ targetIndex - 1 ].id
						: entry.parentId || '',
				nextid:
					targetIndex < nextSiblings.length - 1
						? nextSiblings[ targetIndex + 1 ].id
						: '',
				_wpnonce: config._wpnonce,
			},
			{
				postId: entry.id,
				focusAction: action,
				highlight: true,
				rows,
				originalNext,
				serverAccepted: false,
			}
		);
	};

	const onPointerDown = ( downEvent ) => {
		if (
			busy ||
			downEvent.button !== 0 ||
			downEvent.target.closest( DRAG_CANCEL )
		) {
			return;
		}
		const row = downEvent.target.closest( 'tr.iedit[id^="post-"]' );
		if ( ! row || row.parentElement !== tbody ) {
			return;
		}

		const { clientX: startX, clientY: startY } = downEvent;
		const originalNext = row.nextSibling;
		let dragging = false;
		let placeholder = null;
		let offsetY = 0;
		let targets = [];
		let lastTarget;

		const cleanupDrag = ( cancelled ) => {
			document.removeEventListener( 'pointermove', onPointerMove );
			document.removeEventListener( 'pointerup', onPointerUp );
			document.removeEventListener( 'pointercancel', onCancel );
			document.removeEventListener( 'keydown', onKeyDown );
			if ( ! dragging ) {
				return;
			}
			row.classList.remove( 'pwmisc-po-dragging' );
			row.style.cssText = '';
			Array.from( row.children ).forEach(
				( td ) => ( td.style.width = '' )
			);
			if ( cancelled ) {
				tbody.insertBefore( row, originalNext );
			} else if ( placeholder?.parentNode === tbody ) {
				tbody.insertBefore( row, placeholder );
			}
			placeholder?.remove();
			document.body.classList.remove( 'pwmisc-po-is-dragging' );
		};

		const startDrag = () => {
			dragging = true;
			suppressClick = true;
			window.inlineEditPost?.revert();

			// Cache slot bottom boundaries once to avoid layout thrashing on pointermove.
			const allRows = Array.from(
				tbody.querySelectorAll( ROW_SELECTOR )
			);
			const scrollY = window.scrollY || 0;
			targets = allRows
				.filter( ( candidate ) => candidate !== row )
				.map( ( candidate, index ) => ( {
					row: candidate,
					bottom:
						allRows[ index ].getBoundingClientRect().bottom +
						scrollY,
				} ) );

			const rect = row.getBoundingClientRect();
			offsetY = startY - rect.top;

			placeholder = document.createElement( 'tr' );
			placeholder.className = 'pwmisc-po-placeholder';
			placeholder.innerHTML = `<td colspan="${
				row.children.length || 1
			}" style="height:${ rect.height }px"></td>`;

			Array.from( row.children ).forEach(
				( td ) =>
					( td.style.width = `${
						td.getBoundingClientRect().width
					}px` )
			);

			tbody.insertBefore( placeholder, row );
			row.classList.add( 'pwmisc-po-dragging' );
			Object.assign( row.style, {
				position: 'fixed',
				left: `${ rect.left }px`,
				top: `${ rect.top }px`,
				width: `${ rect.width }px`,
				zIndex: '1000',
				pointerEvents: 'none',
			} );
			document.body.classList.add( 'pwmisc-po-is-dragging' );
		};

		const onPointerMove = ( moveEvent ) => {
			if ( ! dragging ) {
				if (
					Math.hypot(
						moveEvent.clientX - startX,
						moveEvent.clientY - startY
					) < 2
				) {
					return;
				}
				startDrag();
			}
			moveEvent.preventDefault();
			row.style.top = `${ moveEvent.clientY - offsetY }px`;
			const pointerY = moveEvent.clientY + ( window.scrollY || 0 );
			const nextTarget =
				targets.find( ( t ) => pointerY < t.bottom )?.row || null;
			if ( nextTarget !== lastTarget ) {
				lastTarget = nextTarget;
				tbody.insertBefore( placeholder, nextTarget );
			}
		};

		const clearSuppressClick = () =>
			window.setTimeout( () => ( suppressClick = false ), 0 );

		const onCancel = () => {
			cleanupDrag( true );
			clearSuppressClick();
		};

		const onKeyDown = ( keyEvent ) => {
			if ( keyEvent.key === 'Escape' ) {
				onCancel();
			}
		};

		const onPointerUp = () => {
			const wasDragging = dragging;
			cleanupDrag( false );
			clearSuppressClick();
			if ( ! wasDragging || row.nextSibling === originalNext ) {
				return;
			}
			const postId = getPostId( row );
			setBusyState( row );
			restripeRows();
			sendRequest(
				{
					action: 'pwmisc_page_ordering',
					id: postId,
					previd: getPostId( row.previousElementSibling ) || '',
					nextid: getPostId( row.nextElementSibling ) || '',
					_wpnonce: config._wpnonce,
				},
				{
					postId,
					focusAction: null,
					highlight: false,
					rows: [ row ],
					originalNext,
					serverAccepted: false,
				}
			);
		};

		document.addEventListener( 'pointermove', onPointerMove );
		document.addEventListener( 'pointerup', onPointerUp );
		document.addEventListener( 'pointercancel', onCancel );
		document.addEventListener( 'keydown', onKeyDown );
	};

	tbody.addEventListener( 'pointerdown', onPointerDown );
	tbody.addEventListener(
		'click',
		( event ) => {
			if ( suppressClick ) {
				event.preventDefault();
				event.stopPropagation();
				suppressClick = false;
				return;
			}
			const button = event.target.closest( '.pwmisc-po-button' );
			if ( ! button ) {
				return;
			}
			event.preventDefault();
			event.stopPropagation();
			moveByButton( button );
		},
		true
	);

	renderControls();
} )();
