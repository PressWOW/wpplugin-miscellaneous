/**
 * Page Ordering administration controls.
 *
 * @package
 */
( function () {
	'use strict';

	const jQuery = window.jQuery;
	const decodeEntities = window.wp.htmlEntities.decodeEntities;
	const tbody = jQuery( '.wp-list-table tbody' );
	const table = document.querySelector( '.wp-list-table' );
	let busy = false;
	const reloadPage =
		window.pwmisc_page_ordering_reload ||
		function () {
			window.location.reload();
		};

	if ( ! table || 0 === tbody.length ) {
		return;
	}

	table.classList.add( 'pwmisc-po-table' );

	const strings = window.pwmisc_page_ordering_data.strings || {
		moveTop: 'Move %s to top',
		moveUp: 'Move %s up',
		moveDown: 'Move %s down',
		moveBottom: 'Move %s to bottom',
		error: 'The new order could not be saved. Please try again.',
		dismiss: 'Dismiss this notice.',
	};

	function getPostId( row ) {
		return row && row.id && 0 === row.id.indexOf( 'post-' )
			? parseInt( row.id.substring( 5 ), 10 )
			: 0;
	}

	function getParentId( row, postId ) {
		const parent = row.querySelector(
			'#inline_' + postId + ' .post_parent'
		);
		return parent ? parseInt( parent.textContent, 10 ) || 0 : 0;
	}

	function buildHierarchy() {
		const entries = [];
		const byId = {};
		const siblings = {};
		const rows = table.querySelectorAll( 'tbody > tr.iedit[id^="post-"]' );

		Array.prototype.forEach.call( rows, function ( row ) {
			const id = getPostId( row );
			if ( ! id ) {
				return;
			}
			const entry = { id, parentId: getParentId( row, id ), row };
			entries.push( entry );
			byId[ id ] = entry;
			siblings[ entry.parentId ] = siblings[ entry.parentId ] || [];
			siblings[ entry.parentId ].push( entry );
		} );

		return { entries, byId, siblings };
	}

	function isDescendantOf( entry, ancestorId, hierarchy ) {
		let parentId = entry.parentId;
		const visited = {};
		while ( parentId && ! visited[ parentId ] ) {
			if ( parentId === ancestorId ) {
				return true;
			}
			visited[ parentId ] = true;
			parentId = hierarchy.byId[ parentId ]
				? hierarchy.byId[ parentId ].parentId
				: 0;
		}
		return false;
	}

	function getSubtreeRows( entry, hierarchy ) {
		const start = hierarchy.entries.indexOf( entry );
		const rows = [ entry.row ];
		for ( let i = start + 1; i < hierarchy.entries.length; i++ ) {
			if (
				! isDescendantOf( hierarchy.entries[ i ], entry.id, hierarchy )
			) {
				break;
			}
			rows.push( hierarchy.entries[ i ].row );
		}
		return rows;
	}

	function formatLabel( template, title ) {
		return template.replace( '%s', function () {
			return title;
		} );
	}

	function createButton( action, entry ) {
		const config = {
			top: [ strings.moveTop, 'arrow-up-alt2', 2 ],
			up: [ strings.moveUp, 'arrow-up-alt2', 1 ],
			down: [ strings.moveDown, 'arrow-down-alt2', 1 ],
			bottom: [ strings.moveBottom, 'arrow-down-alt2', 2 ],
		}[ action ];
		const titleElement = entry.row.querySelector(
			'#inline_' + entry.id + ' .post_title'
		);
		const title = titleElement ? titleElement.textContent.trim() : '';
		const label = formatLabel( config[ 0 ], title );
		const button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'pwmisc-po-button button button-small';
		button.dataset.pwmiscPoAction = action;
		button.setAttribute( 'aria-label', label );
		button.title = label;
		for ( let iconIndex = 0; iconIndex < config[ 2 ]; iconIndex++ ) {
			button.insertAdjacentHTML(
				'beforeend',
				'<span class="dashicons dashicons-' +
					config[ 1 ] +
					'" aria-hidden="true"></span>'
			);
		}
		return button;
	}

	function addControlGroup( cell, position, actions, entry ) {
		if ( 0 === actions.length ) {
			return;
		}
		const group = document.createElement( 'span' );
		group.className = 'pwmisc-po-controls pwmisc-po-controls--' + position;
		actions.forEach( function ( action ) {
			group.appendChild( createButton( action, entry ) );
		} );
		cell.appendChild( group );
	}

	function renderControls() {
		table
			.querySelectorAll( '.pwmisc-po-controls' )
			.forEach( function ( controls ) {
				controls.remove();
			} );

		const hierarchy = buildHierarchy();
		hierarchy.entries.forEach( function ( entry ) {
			const siblings = hierarchy.siblings[ entry.parentId ] || [];
			if ( 2 > siblings.length ) {
				return;
			}

			let cell = entry.row.querySelector( '.column-title' );
			if ( ! cell ) {
				const rowTitle = entry.row.querySelector( '.row-title' );
				cell = rowTitle ? rowTitle.closest( 'td, th' ) : null;
			}
			if ( ! cell ) {
				return;
			}
			cell.classList.add( 'pwmisc-po-title-cell' );

			const index = siblings.indexOf( entry );
			const upper = [];
			const lower = [];
			if ( 0 < index ) {
				if ( 1 < index ) {
					upper.push( 'top' );
				}
				upper.push( 'up' );
			}
			if ( index < siblings.length - 1 ) {
				lower.push( 'down' );
				if ( index < siblings.length - 2 ) {
					lower.push( 'bottom' );
				}
			}
			addControlGroup( cell, 'upper', upper, entry );
			addControlGroup( cell, 'lower', lower, entry );
		} );
	}

	function restripeRows() {
		const rows = document.querySelectorAll( 'tr.iedit' );
		let count = rows.length;
		while ( count-- ) {
			if ( count % 2 === 0 ) {
				jQuery( rows[ count ] ).addClass( 'alternate' );
			} else {
				jQuery( rows[ count ] ).removeClass( 'alternate' );
			}
		}
	}

	function setBusy( row ) {
		busy = true;
		tbody.sortable( 'disable' ).addClass( 'pwmisc-po-updating' );
		if ( row ) {
			row.classList.add( 'pwmisc-po-updating-row' );
			const checkColumn = row.querySelector( '.check-column' );
			if ( checkColumn ) {
				checkColumn.classList.add( 'spinner', 'is-active' );
			}
		}
		table
			.querySelectorAll( '.pwmisc-po-button' )
			.forEach( function ( button ) {
				button.disabled = true;
			} );
	}

	function clearBusy() {
		busy = false;
		table
			.querySelectorAll( '.pwmisc-po-updating-row' )
			.forEach( function ( row ) {
				row.classList.remove( 'pwmisc-po-updating-row' );
				const checkColumn = row.querySelector( '.check-column' );
				if ( checkColumn ) {
					checkColumn.classList.remove( 'spinner', 'is-active' );
				}
			} );
		tbody.removeClass( 'pwmisc-po-updating' ).sortable( 'enable' );
	}

	function showErrorNotice() {
		const oldNotice = document.querySelector( '.pwmisc-po-error' );
		if ( oldNotice ) {
			oldNotice.remove();
		}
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
			.addEventListener( 'click', function () {
				notice.remove();
			} );
		const heading = document.querySelector(
			'.wrap h1, .wrap .wp-heading-inline'
		);
		if ( heading && heading.parentNode ) {
			heading.parentNode.insertBefore( notice, heading.nextSibling );
		} else {
			table.parentNode.insertBefore( notice, table );
		}
	}

	function applyPositions( newPos ) {
		for ( const postId in newPos ) {
			if ( ! Object.prototype.hasOwnProperty.call( newPos, postId ) ) {
				continue;
			}
			const inlineEl = document.getElementById( 'inline_' + postId );
			if ( ! inlineEl ) {
				continue;
			}
			const value = newPos[ postId ];
			const menuOrderEl = inlineEl.querySelector( '.menu_order' );
			if ( value && 'object' === typeof value ) {
				if ( menuOrderEl && void 0 !== value.menu_order ) {
					menuOrderEl.textContent = value.menu_order;
				}
				const parentEl = inlineEl.querySelector( '.post_parent' );
				if ( parentEl && void 0 !== value.post_parent ) {
					parentEl.textContent = value.post_parent;
				}
				const titleEl = inlineEl.querySelector( '.post_title' );
				const rowTitle =
					inlineEl.parentNode.querySelector( '.row-title' );
				if ( titleEl && rowTitle && void 0 !== value.depth ) {
					let title = titleEl.innerHTML;
					for ( let depth = 0; depth < value.depth; depth++ ) {
						title = '&mdash; ' + title;
					}
					rowTitle.textContent = decodeEntities( title );
				}
			} else if ( menuOrderEl ) {
				menuOrderEl.textContent = value;
			}
		}
	}

	function restoreFocus( operation ) {
		if ( ! operation ) {
			return;
		}
		const row = document.getElementById( 'post-' + operation.postId );
		if ( ! row ) {
			return;
		}
		const target =
			row.querySelector(
				'[data-pwmisc-po-action="' + operation.focusAction + '"]'
			) ||
			row.querySelector( '.pwmisc-po-button' ) ||
			row.querySelector( '.row-title' );
		if ( target ) {
			target.focus();
		}
	}

	function finishSuccess( operation ) {
		clearBusy();
		restripeRows();
		renderControls();
		if ( operation ) {
			const hierarchy = buildHierarchy();
			const rows = getSubtreeRows(
				hierarchy.byId[ operation.postId ],
				hierarchy
			);
			rows.forEach( function ( row ) {
				row.classList.add( 'pwmisc-po-moved' );
				window.setTimeout( function () {
					row.classList.remove( 'pwmisc-po-moved' );
				}, 1200 );
			} );
		}
		restoreFocus( operation );
	}

	function handleFailure( operation ) {
		if ( operation && ! operation.serverAccepted ) {
			operation.rows.forEach( function ( row ) {
				operation.parent.insertBefore( row, operation.originalNext );
			} );
			restripeRows();
			clearBusy();
			renderControls();
			restoreFocus( operation );
			showErrorNotice();
			return;
		}
		reloadPage();
	}

	function sendRequest( payload, operation ) {
		const request = jQuery.post(
			window.ajaxurl,
			payload,
			function ( response ) {
				if ( 'children' === response ) {
					reloadPage();
					return;
				}
				let data;
				try {
					data = JSON.parse( response );
				} catch {
					handleFailure( operation );
					return;
				}
				if ( ! data || ! data.new_pos ) {
					handleFailure( operation );
					return;
				}
				if ( operation ) {
					operation.serverAccepted = true;
				}
				applyPositions( data.new_pos );
				if ( data.next ) {
					sendRequest(
						{
							action: 'pwmisc_page_ordering',
							id: data.next.id,
							previd: data.next.previd,
							nextid: data.next.nextid,
							start: data.next.start,
							_wpnonce: window.pwmisc_page_ordering_data._wpnonce,
							excluded: JSON.stringify( data.next.excluded ),
						},
						operation
					);
				} else {
					finishSuccess( operation );
				}
			}
		);
		if ( request && 'function' === typeof request.fail ) {
			request.fail( function () {
				handleFailure( operation );
			} );
		}
	}

	function moveByButton( button ) {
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
			void 0 === targetIndex ||
			0 > targetIndex ||
			targetIndex >= siblings.length ||
			targetIndex === index
		) {
			return;
		}

		const rows = getSubtreeRows( entry, hierarchy );
		const originalNext = rows[ rows.length - 1 ].nextSibling;
		const target = siblings[ targetIndex ];
		let reference;
		if ( targetIndex < index ) {
			reference = target.row;
		} else {
			const targetRows = getSubtreeRows( target, hierarchy );
			reference = targetRows[ targetRows.length - 1 ].nextSibling;
		}
		rows.forEach( function ( movedRow ) {
			tbody[ 0 ].insertBefore( movedRow, reference );
		} );
		restripeRows();

		const movedHierarchy = buildHierarchy();
		const movedEntry = movedHierarchy.byId[ entry.id ];
		const movedSiblings = movedHierarchy.siblings[ movedEntry.parentId ];
		const movedIndex = movedSiblings.indexOf( movedEntry );
		const previous =
			0 < movedIndex
				? movedSiblings[ movedIndex - 1 ].id
				: movedEntry.parentId || false;
		const next =
			movedIndex < movedSiblings.length - 1
				? movedSiblings[ movedIndex + 1 ].id
				: false;
		const operation = {
			postId: entry.id,
			focusAction: action,
			rows,
			parent: tbody[ 0 ],
			originalNext,
			serverAccepted: false,
		};
		setBusy( row );
		sendRequest(
			{
				action: 'pwmisc_page_ordering',
				id: String( entry.id ),
				previd: previous ? String( previous ) : false,
				nextid: next ? String( next ) : false,
				_wpnonce: window.pwmisc_page_ordering_data._wpnonce,
			},
			operation
		);
	}

	tbody[ 0 ].addEventListener( 'click', function ( event ) {
		const button = event.target.closest( '.pwmisc-po-button' );
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		event.stopPropagation();
		moveByButton( button );
	} );

	tbody.sortable( {
		items: '> tr',
		cursor: 'move',
		axis: 'y',
		containment: 'table.widefat',
		cancel: 'input, textarea, button, select, option, .inline-edit-row',
		distance: 2,
		opacity: 0.8,
		tolerance: 'pointer',
		create() {
			jQuery( document ).keydown( function ( event ) {
				const key = event.key || event.keyCode;
				if ( 'Escape' === key || 'Esc' === key || 27 === key ) {
					tbody.sortable( 'option', 'preventUpdate', true );
					tbody.sortable( 'cancel' );
				}
			} );
		},
		start( event, ui ) {
			if ( window.inlineEditPost ) {
				window.inlineEditPost.revert();
			}
			ui.placeholder.height( ui.item.height() );
			ui.placeholder.empty();
		},
		helper( event, row ) {
			row.children().each( function () {
				const cell = jQuery( this );
				cell.width( cell.width() );
			} );
			return row;
		},
		stop( event, ui ) {
			if ( tbody.sortable( 'option', 'preventUpdate' ) ) {
				tbody.sortable( 'option', 'preventUpdate', false );
			}
			ui.item.children().css( 'width', '' );
		},
		update( event, ui ) {
			if ( tbody.sortable( 'option', 'preventUpdate' ) ) {
				tbody.sortable( 'option', 'preventUpdate', false );
				return;
			}
			const row = ui.item[ 0 ];
			setBusy( row );
			const previous = ui.item.prev();
			const next = ui.item.next();
			sendRequest(
				{
					action: 'pwmisc_page_ordering',
					id: row.id.substr( 5 ),
					previd: previous.length
						? previous.attr( 'id' ).substr( 5 )
						: false,
					nextid: next.length ? next.attr( 'id' ).substr( 5 ) : false,
					_wpnonce: window.pwmisc_page_ordering_data._wpnonce,
				},
				null
			);
			restripeRows();
		},
	} );

	renderControls();
} )();
