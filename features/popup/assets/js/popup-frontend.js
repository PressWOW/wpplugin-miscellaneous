( () => {
	'use strict';

	const popups = window.pwmiscPopupData?.popups;
	if ( ! Array.isArray( popups ) || ! popups.length ) {
		return;
	}

	const FREQ_MS = { once_per_day: 86400000, once_per_week: 604800000 };
	const OVERFLOW_PROPS = [ 'overflow', 'overflow-x', 'overflow-y' ];
	const FOCUSABLE_SELECTOR =
		'a[href], button, input, select, textarea, summary, iframe, object, embed, audio[controls], video[controls], [tabindex], [contenteditable="true"]';
	const contexts = [];
	let active = null;

	const storageOp = ( freq, method, ...args ) => {
		try {
			const store =
				freq === 'once_per_session'
					? window.sessionStorage
					: window.localStorage;
			return store[ method ]( ...args );
		} catch {
			return null;
		}
	};

	const seenKey = ( id ) => `pwmisc_popup_${ id }_seen`;
	const pendingKey = ( id ) => `pwmisc_popup_${ id }_pending`;
	const isPending = ( popup ) =>
		Boolean( popup.requireClose ) &&
		storageOp( 'once_ever', 'getItem', pendingKey( popup.id ) ) === '1';

	const shouldShow = ( popup ) => {
		if ( isPending( popup ) || popup.frequency === 'every_visit' ) {
			return true;
		}
		const val = storageOp(
			popup.frequency,
			'getItem',
			seenKey( popup.id )
		);
		if ( val === null ) {
			return true;
		}
		const windowMs = FREQ_MS[ popup.frequency ];
		if ( ! windowMs ) {
			return false;
		}
		const ts = Number.parseInt( val, 10 );
		return Number.isNaN( ts ) || Date.now() - ts >= windowMs;
	};

	const markSeen = ( popup ) => {
		if ( popup.frequency !== 'every_visit' ) {
			storageOp(
				popup.frequency,
				'setItem',
				seenKey( popup.id ),
				FREQ_MS[ popup.frequency ] ? String( Date.now() ) : '1'
			);
		}
	};

	const hasAnchorTrigger = ( popup ) =>
		Boolean( popup.anchor ) && popup.triggers.includes( 'anchor' );
	const isDismissible = ( ctx ) =>
		ctx.popup.showCloseButton !== false || ctx.popup.closeOnOutsideClick;

	const isVisible = ( el ) => {
		if (
			! el.isConnected ||
			el.closest( '[hidden], [inert], [aria-hidden="true"]' )
		) {
			return false;
		}
		if ( typeof el.checkVisibility === 'function' ) {
			return el.checkVisibility( { checkVisibilityCSS: true } );
		}
		for (
			let node = el;
			node && node !== document.body;
			node = node.parentElement
		) {
			const { display, visibility } = window.getComputedStyle( node );
			if (
				display === 'none' ||
				visibility === 'hidden' ||
				visibility === 'collapse'
			) {
				return false;
			}
		}
		return true;
	};

	const focusElement = ( el ) => {
		if ( ! el || ! isVisible( el ) || el.matches( ':disabled' ) ) {
			return false;
		}
		const temp = ! el.hasAttribute( 'tabindex' ) && el.tabIndex < 0;
		if ( temp ) {
			el.setAttribute( 'tabindex', '-1' );
		}
		el.focus( { preventScroll: true } );
		if ( temp ) {
			el.removeAttribute( 'tabindex' );
		}
		return el.ownerDocument.activeElement === el;
	};

	const focusableElements = ( ctx ) =>
		Array.from( ctx.el.querySelectorAll( FOCUSABLE_SELECTOR ) )
			.filter(
				( el ) =>
					el.tabIndex >= 0 &&
					! el.matches( ':disabled' ) &&
					isVisible( el )
			)
			.sort(
				( a, b ) =>
					( a.tabIndex || Infinity ) - ( b.tabIndex || Infinity )
			);

	const focusPopup = ( ctx ) => {
		const heading = Array.from(
			ctx.el.querySelectorAll(
				'.pwmisc-popup__inner :is(h1, h2, h3, h4, h5, h6)'
			)
		).find( ( el ) => el.textContent.trim() && isVisible( el ) );

		ctx.el.removeAttribute( 'aria-labelledby' );
		if ( heading ) {
			if (
				! heading.id ||
				document.getElementById( heading.id ) !== heading
			) {
				let id = `pwmisc-popup-heading-${ ctx.popup.id }`;
				while ( document.getElementById( id ) ) {
					id += '-title';
				}
				heading.id = id;
			}
			heading.setAttribute( 'tabindex', '-1' );
			ctx.el.setAttribute( 'aria-labelledby', heading.id );
		}

		if ( ctx.mode === 'automatic' && ! ctx.popup.showOverlay ) {
			focusElement( ctx.returnFocus );
			return;
		}
		focusElement(
			heading ||
				focusableElements( ctx )[ 0 ] ||
				ctx.el.querySelector( '.pwmisc-popup__inner' )
		);
	};

	const buildPopup = ( popup ) => {
		const tpl = document.getElementById( `pwmisc-popup-tpl-${ popup.id }` );
		if ( ! tpl ) {
			return null;
		}
		const overrides = new Set( popup.styleOverrides || [] );
		const dialog = document.createElement( 'dialog' );
		dialog.className = 'pwmisc-popup';
		dialog.setAttribute( 'aria-label', popup.title );
		dialog.setAttribute( 'closedby', 'none' );
		dialog.dataset.popupId = String( popup.id );

		if ( overrides.has( 'position_desktop' ) ) {
			dialog.classList.add(
				`pwmisc-popup--pos-${ popup.positionDesktop }`
			);
		}
		if ( overrides.has( 'position_mobile' ) ) {
			dialog.classList.add(
				`pwmisc-popup--mobile-${ popup.positionMobile }`
			);
		}
		if ( popup.showOverlay ) {
			const overlay = document.createElement( 'div' );
			overlay.className = 'pwmisc-popup__overlay';
			if ( overrides.has( 'overlay_color' ) ) {
				overlay.style.backgroundColor = popup.overlayColor;
			}
			dialog.appendChild( overlay );
		}

		const fragment = tpl.content.cloneNode( true );
		const inner = fragment.querySelector( '.pwmisc-popup__inner' );
		if ( inner && overrides.has( 'width_desktop' ) ) {
			dialog.classList.add( 'pwmisc-popup--custom-width' );
			inner.style.setProperty(
				'--pwmisc-popup-width',
				`${ popup.widthDesktop }px`
			);
		}
		if ( inner && overrides.has( 'rounded_corners' ) ) {
			inner.style.borderRadius = popup.roundedCorners ? '8px' : '0';
		}
		const close = fragment.querySelector( '.pwmisc-popup__close' );
		if ( close && overrides.has( 'close_button_color' ) ) {
			close.style.color = popup.closeButtonColor;
		}

		dialog.appendChild( fragment );
		document.body.appendChild( dialog );
		return dialog;
	};

	const cleanup = ( ctx ) => {
		ctx.timers.forEach( clearTimeout );
		ctx.timers = [];
		ctx.ac?.abort();
		ctx.ac = null;
	};

	const closeDialog = ( ctx ) => {
		ctx.el.classList.remove( 'pwmisc-popup--active' );
		if ( ctx.el.open ) {
			ctx.el.close();
		}
		if ( ctx.scrollOverflow ) {
			const { style } = document.documentElement;
			ctx.scrollOverflow.forEach( ( [ prop ] ) =>
				style.removeProperty( prop )
			);
			ctx.scrollOverflow.forEach( ( [ prop, value, priority ] ) => {
				if ( value ) {
					style.setProperty( prop, value, priority );
				}
			} );
			delete ctx.scrollOverflow;
		}
	};

	const showPopup = ( ctx, mode = 'automatic' ) => {
		if (
			( mode === 'automatic' && ( ctx.shown || active ) ) ||
			( active && ! isDismissible( active ) )
		) {
			return;
		}
		if ( active === ctx ) {
			if ( mode === 'anchor' ) {
				ctx.mode = mode;
				contexts.forEach( cleanup );
			}
			return;
		}

		ctx.returnFocus = active
			? active.returnFocus
			: ctx.el.ownerDocument.activeElement;
		if ( active ) {
			const previous = active;
			active = null;
			closeDialog( previous );
			cleanup( previous );
		}

		ctx.mode = mode;
		active = ctx;
		if ( mode === 'automatic' ) {
			ctx.shown = true;
			if ( ctx.popup.requireClose ) {
				storageOp(
					'once_ever',
					'setItem',
					pendingKey( ctx.popup.id ),
					'1'
				);
			} else {
				markSeen( ctx.popup );
			}
		} else {
			contexts.forEach( cleanup );
		}

		ctx.el.classList.add( 'pwmisc-popup--active' );
		if ( ctx.popup.showOverlay ) {
			const { style } = document.documentElement;
			ctx.scrollOverflow = OVERFLOW_PROPS.map( ( prop ) => [
				prop,
				style.getPropertyValue( prop ),
				style.getPropertyPriority( prop ),
			] );
			OVERFLOW_PROPS.forEach( ( prop ) =>
				style.setProperty( prop, 'hidden', 'important' )
			);
			ctx.el.showModal();
		} else {
			ctx.el.show();
		}

		const content = ctx.el.querySelector( '.pwmisc-popup__content' );
		if ( content ) {
			content.scrollTop = 0;
		}
		focusPopup( ctx );
	};

	const currentAnchor = () => {
		try {
			return decodeURIComponent( window.location.hash.slice( 1 ) );
		} catch {
			return window.location.hash.slice( 1 );
		}
	};

	const hidePopup = ( ctx ) => {
		if ( active !== ctx || ! isDismissible( ctx ) ) {
			return;
		}
		active = null;
		closeDialog( ctx );
		if ( ctx.mode === 'automatic' && ctx.popup.requireClose ) {
			storageOp( 'once_ever', 'removeItem', pendingKey( ctx.popup.id ) );
			if ( ctx.popup.requireCloseReopenMode !== 'match_trigger_again' ) {
				markSeen( ctx.popup );
			}
		}
		if (
			hasAnchorTrigger( ctx.popup ) &&
			currentAnchor() === ctx.popup.anchor
		) {
			window.history.replaceState(
				window.history.state,
				'',
				window.location.pathname + window.location.search
			);
		}
		cleanup( ctx );
		if ( ! focusElement( ctx.returnFocus ) ) {
			focusElement( document.querySelector( 'main' ) || document.body );
		}
	};

	const onHashChange = () => {
		const anchor = currentAnchor();
		if ( active?.el.contains( document.getElementById( anchor ) ) ) {
			return;
		}
		const target = contexts.find(
			( ctx ) =>
				hasAnchorTrigger( ctx.popup ) && ctx.popup.anchor === anchor
		);
		if ( target ) {
			showPopup( target, 'anchor' );
		} else if ( active?.mode === 'anchor' ) {
			hidePopup( active );
		}
	};

	const TRIGGERS = {
		time_delay( ctx ) {
			ctx.timers.push(
				setTimeout(
					() => showPopup( ctx ),
					( ctx.popup.timeDelay || 0 ) * 1000
				)
			);
		},
		user_activity( ctx, signal ) {
			const ac = new window.AbortController();
			signal.addEventListener( 'abort', () => ac.abort(), {
				once: true,
			} );
			const onActivity = () => {
				ac.abort();
				ctx.timers.push(
					setTimeout(
						() => showPopup( ctx ),
						( ctx.popup.activityDelay || 0 ) * 1000
					)
				);
			};
			[ 'mousemove', 'touchstart', 'keydown' ].forEach( ( name ) =>
				document.addEventListener( name, onActivity, {
					once: true,
					signal: ac.signal,
				} )
			);
		},
		exit_intent( ctx, signal ) {
			if (
				window.matchMedia( '(pointer: coarse)' ).matches &&
				! window.matchMedia( '(pointer: fine)' ).matches
			) {
				return;
			}
			document.documentElement.addEventListener(
				'mouseleave',
				( event ) => {
					if ( event.clientY <= 0 ) {
						showPopup( ctx );
					}
				},
				{ signal }
			);
		},
		scroll_percent( ctx, signal ) {
			const threshold = ( ctx.popup.scrollPercent || 50 ) / 100;
			window.addEventListener(
				'scroll',
				() => {
					const docHeight =
						document.documentElement.scrollHeight -
						document.documentElement.clientHeight;
					if (
						docHeight > 0 &&
						( window.scrollY ||
							document.documentElement.scrollTop ) /
							docHeight >=
							threshold
					) {
						showPopup( ctx );
					}
				},
				{ passive: true, signal }
			);
		},
	};

	popups.forEach( ( popup ) => {
		const automatic =
			popup.automaticEligible === true && shouldShow( popup );
		if ( ! automatic && ! hasAnchorTrigger( popup ) ) {
			return;
		}
		const el = buildPopup( popup );
		if ( ! el ) {
			return;
		}
		const ctx = {
			popup,
			el,
			automatic,
			shown: false,
			timers: [],
			ac: null,
		};
		contexts.push( ctx );

		el.querySelector( '.pwmisc-popup__close' )?.addEventListener(
			'click',
			() => hidePopup( ctx )
		);
		el.addEventListener( 'cancel', ( event ) => {
			if ( event.target === el && ! event.defaultPrevented ) {
				event.preventDefault();
				hidePopup( ctx );
			}
		} );
		el.addEventListener( 'close', ( event ) => {
			if ( event.target !== el || active !== ctx || el.open ) {
				return;
			}
			if ( isDismissible( ctx ) ) {
				hidePopup( ctx );
			} else {
				el[ popup.showOverlay ? 'showModal' : 'show' ]();
				focusPopup( ctx );
			}
		} );
		el.addEventListener( 'submit', ( event ) => {
			const method =
				event.submitter?.getAttribute( 'formmethod' ) ||
				event.target.getAttribute( 'method' );
			if (
				! isDismissible( ctx ) &&
				method?.toLowerCase() === 'dialog'
			) {
				event.preventDefault();
			}
		} );
	} );

	window.addEventListener( 'hashchange', onHashChange );
	document.addEventListener( 'keydown', ( event ) => {
		if ( ! active || event.defaultPrevented ) {
			return;
		}
		const nestedDialog = event.target.closest?.( 'dialog' );
		if ( nestedDialog && nestedDialog !== active.el ) {
			return;
		}
		if ( event.key === 'Escape' ) {
			event.preventDefault();
			hidePopup( active );
		} else if ( event.key === 'Tab' && active.popup.showOverlay ) {
			const controls = focusableElements( active );
			const index = controls.indexOf(
				active.el.ownerDocument.activeElement
			);
			if ( ! controls.length ) {
				event.preventDefault();
				focusPopup( active );
			} else if (
				index < 0 ||
				( event.shiftKey ? index === 0 : index === controls.length - 1 )
			) {
				event.preventDefault();
				controls[ event.shiftKey ? controls.length - 1 : 0 ].focus();
			}
		}
	} );

	let clickContext = null;
	document.addEventListener(
		'click',
		() => {
			clickContext = active;
		},
		true
	);
	document.addEventListener( 'click', ( event ) => {
		if (
			active &&
			active === clickContext &&
			active.popup.closeOnOutsideClick &&
			! event.defaultPrevented &&
			! active.el
				.querySelector( '.pwmisc-popup__inner' )
				.contains( event.target )
		) {
			hidePopup( active );
		}
	} );

	onHashChange();
	if ( ! active ) {
		contexts.forEach( ( ctx ) => {
			if ( ! ctx.automatic ) {
				return;
			}
			if ( isPending( ctx.popup ) ) {
				showPopup( ctx );
			} else if ( Array.isArray( ctx.popup.triggers ) ) {
				ctx.ac = new window.AbortController();
				ctx.popup.triggers.forEach( ( type ) =>
					TRIGGERS[ type ]?.( ctx, ctx.ac.signal )
				);
			}
		} );
	}
} )();
