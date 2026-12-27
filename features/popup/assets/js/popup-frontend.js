( function () {
	'use strict';

	const data = window.pwmiscPopupData;
	if ( ! data || ! Array.isArray( data.popups ) || ! data.popups.length ) {
		return;
	}

	const DAY_MS = 86400000;
	const WEEK_MS = 604800000;
	const contexts = [];
	let active = null;

	/* ── Frequency helpers ─────────────────────────────────── */

	function storageOperation( frequency, method, ...args ) {
		try {
			const store =
				frequency === 'once_per_session'
					? window.sessionStorage
					: window.localStorage;
			return store[ method ]( ...args );
		} catch {
			// Restricted storage must not prevent explicit or per-page popup use.
			return null;
		}
	}

	function storageKey( id ) {
		return 'pwmisc_popup_' + id + '_seen';
	}

	function pendingKey( id ) {
		return 'pwmisc_popup_' + id + '_pending';
	}

	function isPending( popup ) {
		return (
			popup.requireClose &&
			storageOperation(
				'once_ever',
				'getItem',
				pendingKey( popup.id )
			) === '1'
		);
	}

	function setPending( popup ) {
		if ( popup.requireClose ) {
			storageOperation(
				'once_ever',
				'setItem',
				pendingKey( popup.id ),
				'1'
			);
		}
	}

	function clearPending( popup ) {
		storageOperation( 'once_ever', 'removeItem', pendingKey( popup.id ) );
	}

	function shouldShow( popup ) {
		// If the popup was opened but never closed, show immediately.
		if ( isPending( popup ) ) {
			return true;
		}

		const freq = popup.frequency;
		if ( freq === 'every_visit' ) {
			return true;
		}

		const key = storageKey( popup.id );
		const val = storageOperation( freq, 'getItem', key );

		if ( null === val ) {
			return true;
		}

		if ( freq === 'once_ever' || freq === 'once_per_session' ) {
			return false;
		}

		const ts = parseInt( val, 10 );
		if ( isNaN( ts ) ) {
			return true;
		}

		const elapsed = Date.now() - ts;

		if ( freq === 'once_per_day' ) {
			return elapsed >= DAY_MS;
		}
		if ( freq === 'once_per_week' ) {
			return elapsed >= WEEK_MS;
		}

		return true;
	}

	function shouldMarkSeenOnActiveClose( popup ) {
		return popup.requireCloseReopenMode !== 'match_trigger_again';
	}

	function markSeen( popup ) {
		const freq = popup.frequency;
		if ( freq === 'every_visit' ) {
			return;
		}

		const key = storageKey( popup.id );

		if ( freq === 'once_ever' || freq === 'once_per_session' ) {
			storageOperation( freq, 'setItem', key, '1' );
		} else {
			storageOperation( freq, 'setItem', key, String( Date.now() ) );
		}
	}

	/* ── DOM construction ──────────────────────────────────── */

	function buildPopup( popup ) {
		const tpl = document.getElementById( 'pwmisc-popup-tpl-' + popup.id );
		if ( ! tpl ) {
			return null;
		}

		const container = document.createElement( 'dialog' );
		const overrides = popup.styleOverrides || [];
		container.className = 'pwmisc-popup';
		container.setAttribute( 'aria-label', popup.title );
		container.setAttribute( 'closedby', 'none' );
		if ( overrides.includes( 'position_desktop' ) ) {
			container.classList.add(
				'pwmisc-popup--pos-' + popup.positionDesktop
			);
		}
		if ( overrides.includes( 'position_mobile' ) ) {
			container.classList.add(
				'pwmisc-popup--mobile-' + popup.positionMobile
			);
		}
		container.setAttribute( 'data-popup-id', String( popup.id ) );

		if ( popup.showOverlay ) {
			const overlay = document.createElement( 'div' );
			overlay.className = 'pwmisc-popup__overlay';
			if ( overrides.includes( 'overlay_color' ) ) {
				overlay.style.backgroundColor = popup.overlayColor;
			}
			container.appendChild( overlay );
		}

		// Clone the server-rendered template (already contains .pwmisc-popup__inner).
		const fragment = tpl.content.cloneNode( true );
		const inner = fragment.querySelector( '.pwmisc-popup__inner' );
		if ( inner && overrides.includes( 'width_desktop' ) ) {
			container.classList.add( 'pwmisc-popup--custom-width' );
			inner.style.setProperty(
				'--pwmisc-popup-width',
				popup.widthDesktop + 'px'
			);
		}
		if ( inner && overrides.includes( 'rounded_corners' ) ) {
			inner.style.borderRadius = popup.roundedCorners ? '8px' : '0';
		}
		const close = fragment.querySelector( '.pwmisc-popup__close' );
		if ( close && overrides.includes( 'close_button_color' ) ) {
			close.style.color = popup.closeButtonColor;
		}
		container.appendChild( fragment );

		document.body.appendChild( container );
		return container;
	}

	/* ── Show / Hide ───────────────────────────────────────── */

	function isDismissible( ctx ) {
		return (
			ctx.popup.showCloseButton !== false || ctx.popup.closeOnOutsideClick
		);
	}

	function isVisible( element ) {
		if (
			! element.isConnected ||
			element.closest( '[hidden], [inert], [aria-hidden="true"]' )
		) {
			return false;
		}
		for (
			let node = element;
			node && node !== document.body;
			node = node.parentElement
		) {
			const style = window.getComputedStyle( node );
			if (
				style.display === 'none' ||
				style.visibility === 'hidden' ||
				style.visibility === 'collapse'
			) {
				return false;
			}
		}
		return true;
	}

	function focusElement( element ) {
		if (
			! element ||
			! isVisible( element ) ||
			element.matches( ':disabled' )
		) {
			return false;
		}
		const temporary =
			! element.hasAttribute( 'tabindex' ) && element.tabIndex < 0;
		if ( temporary ) {
			element.setAttribute( 'tabindex', '-1' );
		}
		element.focus( { preventScroll: true } );
		if ( temporary ) {
			element.removeAttribute( 'tabindex' );
		}
		return element.ownerDocument.activeElement === element;
	}

	function focusableElements( ctx ) {
		return Array.from(
			ctx.el.querySelectorAll(
				'a[href], button, input, select, textarea, summary, iframe, object, embed, audio[controls], video[controls], [tabindex], [contenteditable="true"]'
			)
		)
			.filter(
				( element ) =>
					element.tabIndex >= 0 &&
					! element.matches( ':disabled' ) &&
					isVisible( element )
			)
			.sort(
				( a, b ) =>
					( a.tabIndex || Infinity ) - ( b.tabIndex || Infinity )
			);
	}

	function focusPopup( ctx ) {
		const heading = Array.from(
			ctx.el.querySelectorAll(
				'.pwmisc-popup__inner :is(h1, h2, h3, h4, h5, h6)'
			)
		).find(
			( element ) => element.textContent.trim() && isVisible( element )
		);
		ctx.el.removeAttribute( 'aria-labelledby' );
		if ( heading ) {
			if (
				! heading.id ||
				document.getElementById( heading.id ) !== heading
			) {
				let id = 'pwmisc-popup-heading-' + ctx.popup.id;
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
	}

	function closeDialog( ctx ) {
		ctx.el.classList.remove( 'pwmisc-popup--active' );
		if ( ctx.el.open ) {
			ctx.el.close();
		}
		if ( ctx.scrollOverflow ) {
			const style = document.documentElement.style;
			ctx.scrollOverflow.forEach( ( [ property ] ) =>
				style.removeProperty( property )
			);
			ctx.scrollOverflow.forEach( ( [ property, value, priority ] ) => {
				if ( value ) {
					style.setProperty( property, value, priority );
				}
			} );
			delete ctx.scrollOverflow;
		}
	}

	function showPopup( ctx, mode = 'automatic' ) {
		if ( mode === 'automatic' && ( ctx.shown || active ) ) {
			return;
		}
		if ( active && ! isDismissible( active ) ) {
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
				setPending( ctx.popup );
			} else {
				markSeen( ctx.popup );
			}
		} else {
			// An explicit request takes precedence over remaining automatic triggers.
			contexts.forEach( cleanup );
		}
		ctx.el.classList.add( 'pwmisc-popup--active' );
		if ( ctx.popup.showOverlay ) {
			const style = document.documentElement.style;
			// Preserve each axis independently, including mixed inline priorities.
			ctx.scrollOverflow = [ 'overflow', 'overflow-x', 'overflow-y' ].map(
				( property ) => [
					property,
					style.getPropertyValue( property ),
					style.getPropertyPriority( property ),
				]
			);
			ctx.scrollOverflow.forEach( ( [ property ] ) =>
				style.setProperty( property, 'hidden', 'important' )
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
	}

	function currentAnchor() {
		try {
			return decodeURIComponent( window.location.hash.slice( 1 ) );
		} catch {
			return window.location.hash.slice( 1 );
		}
	}

	function hidePopup( ctx ) {
		if ( active !== ctx || ! isDismissible( ctx ) ) {
			return;
		}
		active = null;
		closeDialog( ctx );
		if ( ctx.mode === 'automatic' && ctx.popup.requireClose ) {
			clearPending( ctx.popup );
			if ( shouldMarkSeenOnActiveClose( ctx.popup ) ) {
				markSeen( ctx.popup );
			}
		}
		if (
			ctx.popup.triggers.includes( 'anchor' ) &&
			ctx.popup.anchor &&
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
	}

	function onHashChange() {
		const anchor = currentAnchor();
		// Validation summaries and content links may target fields inside this dialog.
		if (
			active &&
			active.el.contains( document.getElementById( anchor ) )
		) {
			return;
		}
		const target = contexts.find(
			( ctx ) =>
				ctx.popup.triggers.includes( 'anchor' ) &&
				ctx.popup.anchor &&
				ctx.popup.anchor === anchor
		);
		if ( target ) {
			showPopup( target, 'anchor' );
		} else if ( active && active.mode === 'anchor' ) {
			hidePopup( active );
		}
	}

	function cleanup( ctx ) {
		ctx.timers.forEach( function ( t ) {
			clearTimeout( t );
		} );
		ctx.timers = [];

		ctx.teardowns.forEach( function ( fn ) {
			fn();
		} );
		ctx.teardowns = [];
	}

	/* ── Triggers ──────────────────────────────────────────── */

	function setupTriggers( ctx ) {
		const triggers = ctx.popup.triggers;
		if ( ! Array.isArray( triggers ) || ! triggers.length ) {
			return;
		}

		triggers.forEach( function ( type ) {
			switch ( type ) {
				case 'time_delay':
					setupTimeDelay( ctx );
					break;
				case 'user_activity':
					setupUserActivity( ctx );
					break;
				case 'exit_intent':
					setupExitIntent( ctx );
					break;
				case 'scroll_percent':
					setupScrollPercent( ctx );
					break;
			}
		} );
	}

	function setupTimeDelay( ctx ) {
		const ms = ( ctx.popup.timeDelay || 0 ) * 1000;
		const timer = setTimeout( function () {
			showPopup( ctx );
		}, ms );
		ctx.timers.push( timer );
	}

	function setupUserActivity( ctx ) {
		const ms = ( ctx.popup.activityDelay || 0 ) * 1000;
		let fired = false;

		function onActivity() {
			if ( fired ) {
				return;
			}
			fired = true;
			removeListeners();
			const timer = setTimeout( function () {
				showPopup( ctx );
			}, ms );
			ctx.timers.push( timer );
		}

		function removeListeners() {
			document.removeEventListener( 'mousemove', onActivity );
			document.removeEventListener( 'touchstart', onActivity );
			document.removeEventListener( 'keydown', onActivity );
		}

		document.addEventListener( 'mousemove', onActivity );
		document.addEventListener( 'touchstart', onActivity );
		document.addEventListener( 'keydown', onActivity );

		ctx.teardowns.push( removeListeners );
	}

	function setupExitIntent( ctx ) {
		// Skip on touch devices without a fine pointer (mobile/tablet).
		if (
			window.matchMedia( '(pointer: coarse)' ).matches &&
			! window.matchMedia( '(pointer: fine)' ).matches
		) {
			return;
		}

		let fired = false;

		function onMouseLeave( e ) {
			if ( fired || e.clientY > 0 ) {
				return;
			}
			fired = true;
			document.documentElement.removeEventListener(
				'mouseleave',
				onMouseLeave
			);
			showPopup( ctx );
		}

		document.documentElement.addEventListener( 'mouseleave', onMouseLeave );

		ctx.teardowns.push( function () {
			document.documentElement.removeEventListener(
				'mouseleave',
				onMouseLeave
			);
		} );
	}

	function setupScrollPercent( ctx ) {
		const threshold = ( ctx.popup.scrollPercent || 50 ) / 100;
		let fired = false;

		function onScroll() {
			if ( fired ) {
				return;
			}
			const scrollTop =
				window.pageYOffset || document.documentElement.scrollTop;
			const docHeight =
				document.documentElement.scrollHeight -
				document.documentElement.clientHeight;
			if ( docHeight <= 0 ) {
				return;
			}
			if ( scrollTop / docHeight >= threshold ) {
				fired = true;
				window.removeEventListener( 'scroll', onScroll );
				showPopup( ctx );
			}
		}

		window.addEventListener( 'scroll', onScroll, { passive: true } );

		ctx.teardowns.push( function () {
			window.removeEventListener( 'scroll', onScroll );
		} );
	}

	/* ── Close handlers ────────────────────────────────────── */

	function bindCloseHandlers( ctx ) {
		const closeBtn = ctx.el.querySelector( '.pwmisc-popup__close' );
		if ( closeBtn ) {
			closeBtn.addEventListener( 'click', function () {
				hidePopup( ctx );
			} );
		}

		ctx.el.addEventListener( 'cancel', function ( event ) {
			if ( event.target !== ctx.el || event.defaultPrevented ) {
				return;
			}
			event.preventDefault();
			hidePopup( ctx );
		} );
		ctx.el.addEventListener( 'close', function ( event ) {
			if ( event.target !== ctx.el || active !== ctx || ctx.el.open ) {
				return;
			}
			if ( isDismissible( ctx ) ) {
				hidePopup( ctx );
			} else {
				ctx.el[ ctx.popup.showOverlay ? 'showModal' : 'show' ]();
				focusPopup( ctx );
			}
		} );
		ctx.el.addEventListener( 'submit', function ( event ) {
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
	}

	/* ── Init ──────────────────────────────────────────────── */

	function initPopup( popup ) {
		const automatic =
			popup.automaticEligible === true && shouldShow( popup );
		if (
			! automatic &&
			! ( popup.anchor && popup.triggers.includes( 'anchor' ) )
		) {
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
			teardowns: [],
		};
		contexts.push( ctx );
		bindCloseHandlers( ctx );
	}

	data.popups.forEach( initPopup );
	window.addEventListener( 'hashchange', onHashChange );
	document.addEventListener( 'keydown', function ( event ) {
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
	// Capture before link handlers can open a popup during this same click.
	let clickContext = null;
	document.addEventListener(
		'click',
		function () {
			clickContext = active;
		},
		true
	);
	document.addEventListener( 'click', function ( event ) {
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
		contexts.forEach( function ( ctx ) {
			if ( ! ctx.automatic ) {
				return;
			}
			if ( isPending( ctx.popup ) ) {
				showPopup( ctx );
			} else {
				setupTriggers( ctx );
			}
		} );
	}
} )();
