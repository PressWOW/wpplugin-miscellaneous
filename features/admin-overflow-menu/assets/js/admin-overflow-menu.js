/**
 * Admin Overflow Menu — client-side toggle.
 *
 * Adds a "More..." / "Collapse" toggle button to the admin sidebar.
 * Overflow items are hidden server-side via an inline <style> block;
 * this script toggles that block on/off to show/hide the items.
 *
 * @package
 */
( function () {
	'use strict';

	const config = window.pwmiscAdminOverflowMenu;

	if ( ! config || ! config.overflowIds || ! config.overflowIds.length ) {
		return;
	}

	const adminMenu = document.getElementById( 'adminmenu' );
	const collapseMenu = document.getElementById( 'collapse-menu' );

	if ( ! adminMenu || ! collapseMenu ) {
		return;
	}

	// Collect non-active overflow items.
	const overflowItems = [];

	config.overflowIds.forEach( function ( id ) {
		if ( id === config.activeId ) {
			return;
		}

		const item = document.getElementById( id );

		if ( item ) {
			overflowItems.push( item );
		}
	} );

	if ( ! overflowItems.length ) {
		return;
	}

	const initialStyle = document.getElementById( 'pwmisc-overflow-initial' );

	// --- Build DOM elements ------------------------------------------------

	// Separator before the overflow section.
	const separator = document.createElement( 'li' );
	separator.className = 'wp-menu-separator pwmisc-overflow-separator';
	separator.setAttribute( 'aria-hidden', 'true' );

	const sepInner = document.createElement( 'div' );
	sepInner.className = 'separator';
	separator.appendChild( sepInner );

	// Toggle button (More... / Collapse).
	const toggleLi = document.createElement( 'li' );
	toggleLi.id = 'pwmisc-overflow-toggle';
	toggleLi.className =
		'wp-not-current-submenu menu-top pwmisc-overflow-toggle';

	const toggleLink = document.createElement( 'a' );
	toggleLink.href = '#';
	toggleLink.className = 'wp-not-current-submenu menu-top';
	toggleLink.setAttribute( 'role', 'button' );
	toggleLink.setAttribute( 'aria-expanded', 'false' );

	const iconDiv = document.createElement( 'div' );
	iconDiv.setAttribute( 'aria-hidden', 'true' );

	function setToggleIcon( isExpanded ) {
		const svg = isExpanded ? config.icons?.up : config.icons?.down;
		if ( svg ) {
			iconDiv.className = 'wp-menu-image dashicons-before svg-icon';
			iconDiv.innerHTML = svg;
			return;
		}

		iconDiv.className = `wp-menu-image dashicons-before dashicons-arrow-${
			isExpanded ? 'up' : 'down'
		}-alt2`;
		iconDiv.innerHTML = '';
		iconDiv.appendChild( document.createElement( 'br' ) );
	}

	setToggleIcon( false );

	const nameDiv = document.createElement( 'div' );
	nameDiv.className = 'wp-menu-name';
	nameDiv.textContent = config.moreLabel;

	toggleLink.appendChild( iconDiv );
	toggleLink.appendChild( nameDiv );
	toggleLi.appendChild( toggleLink );

	// --- Insert into the menu ----------------------------------------------
	// Order: separator → active item → overflow items → toggle → #collapse-menu
	adminMenu.insertBefore( separator, collapseMenu );

	// Move active overflow item directly before the toggle.
	const activeItem = config.activeId
		? document.getElementById( config.activeId )
		: null;

	if ( activeItem ) {
		adminMenu.insertBefore( activeItem, collapseMenu );
	}

	overflowItems.forEach( function ( item ) {
		adminMenu.insertBefore( item, collapseMenu );
	} );

	adminMenu.insertBefore( toggleLi, collapseMenu );

	// --- Toggle handler ----------------------------------------------------
	let expanded = false;

	toggleLink.addEventListener( 'click', function ( e ) {
		e.preventDefault();
		e.stopPropagation();
		expanded = ! expanded;

		if ( initialStyle ) {
			initialStyle.disabled = expanded;
		}

		nameDiv.textContent = expanded
			? config.collapseLabel
			: config.moreLabel;
		setToggleIcon( expanded );
		toggleLink.setAttribute( 'aria-expanded', String( expanded ) );
	} );
} )();
