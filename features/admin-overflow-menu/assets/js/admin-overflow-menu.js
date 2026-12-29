/**
 * Admin Overflow Menu — client-side toggle.
 *
 * @package
 */
( () => {
	'use strict';

	const config = window.pwmiscAdminOverflowMenu;
	const adminMenu = document.getElementById( 'adminmenu' );
	const collapseMenu = document.getElementById( 'collapse-menu' );
	if ( ! config?.overflowIds?.length || ! adminMenu || ! collapseMenu ) {
		return;
	}

	const overflowItems = config.overflowIds
		.filter( ( id ) => id !== config.activeId )
		.map( ( id ) => document.getElementById( id ) )
		.filter( Boolean );
	if ( ! overflowItems.length ) {
		return;
	}

	const initialStyle = document.getElementById( 'pwmisc-overflow-initial' );
	const separator = document.createElement( 'li' );
	separator.className = 'wp-menu-separator pwmisc-overflow-separator';
	separator.setAttribute( 'aria-hidden', 'true' );
	separator.innerHTML = '<div class="separator"></div>';

	const toggleLi = document.createElement( 'li' );
	toggleLi.id = 'pwmisc-overflow-toggle';
	toggleLi.className =
		'wp-not-current-submenu menu-top pwmisc-overflow-toggle';
	toggleLi.innerHTML =
		'<a href="#" class="wp-not-current-submenu menu-top" role="button" aria-expanded="false"><div class="wp-menu-image dashicons-before svg-icon" aria-hidden="true"></div><div class="wp-menu-name"></div></a>';

	const toggleLink = toggleLi.firstElementChild;
	const [ iconDiv, nameDiv ] = toggleLink.children;
	const renderState = ( isExpanded ) => {
		iconDiv.innerHTML =
			( isExpanded ? config.icons?.up : config.icons?.down ) || '';
		nameDiv.textContent = isExpanded
			? config.collapseLabel
			: config.moreLabel;
		toggleLink.setAttribute( 'aria-expanded', String( isExpanded ) );
	};

	renderState( false );
	const activeItem = config.activeId
		? document.getElementById( config.activeId )
		: null;
	collapseMenu.before(
		separator,
		...( activeItem ? [ activeItem ] : [] ),
		...overflowItems,
		toggleLi
	);

	let expanded = false;
	toggleLink.addEventListener( 'click', ( event ) => {
		event.preventDefault();
		event.stopPropagation();
		expanded = ! expanded;
		if ( initialStyle ) {
			initialStyle.disabled = expanded;
		}
		renderState( expanded );
	} );
} )();
