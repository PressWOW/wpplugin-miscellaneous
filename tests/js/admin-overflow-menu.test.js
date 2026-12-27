const { loadPluginScript } = require( './script-loader' );

describe( 'admin overflow menu script', () => {
	beforeEach( () => {
		document.body.innerHTML = `
			<ul id="adminmenu">
				<li id="menu-dashboard"></li>
				<li id="menu-posts"></li>
				<li id="menu-tools"></li>
				<li id="collapse-menu"></li>
			</ul>
			<style id="pwmisc-overflow-initial"></style>
		`;
		window.pwmiscAdminOverflowMenu = {
			overflowIds: [ 'menu-posts', 'menu-tools' ],
			activeId: 'menu-posts',
			moreLabel: 'More',
			collapseLabel: 'Collapse',
		};
	} );

	afterEach( () => {
		delete window.pwmiscAdminOverflowMenu;
		document.body.innerHTML = '';
	} );

	it( 'moves overflow items before collapse and toggles the initial hiding style', () => {
		loadPluginScript(
			'features/admin-overflow-menu/assets/js/admin-overflow-menu.js'
		);

		const adminMenu = document.getElementById( 'adminmenu' );
		const ids = Array.from( adminMenu.children ).map(
			( item ) => item.id || item.className
		);
		const toggle = document.getElementById( 'pwmisc-overflow-toggle' );
		const toggleLink = toggle.querySelector( 'a' );
		const icon = toggle.querySelector( '.wp-menu-image' );
		const initialStyle = document.getElementById(
			'pwmisc-overflow-initial'
		);

		expect( ids ).toEqual( [
			'menu-dashboard',
			'wp-menu-separator pwmisc-overflow-separator',
			'menu-posts',
			'menu-tools',
			'pwmisc-overflow-toggle',
			'collapse-menu',
		] );
		expect( toggle.textContent ).toContain( 'More' );
		expect( toggleLink.getAttribute( 'aria-expanded' ) ).toBe( 'false' );

		toggleLink.dispatchEvent(
			new window.MouseEvent( 'click', {
				bubbles: true,
				cancelable: true,
			} )
		);

		expect( initialStyle.disabled ).toBe( true );
		expect( toggle.textContent ).toContain( 'Collapse' );
		expect( icon.className ).toContain( 'dashicons-arrow-up-alt2' );
		expect( toggleLink.getAttribute( 'aria-expanded' ) ).toBe( 'true' );

		toggleLink.dispatchEvent(
			new window.MouseEvent( 'click', {
				bubbles: true,
				cancelable: true,
			} )
		);

		expect( initialStyle.disabled ).toBe( false );
		expect( toggle.textContent ).toContain( 'More' );
		expect( icon.className ).toContain( 'dashicons-arrow-down-alt2' );
		expect( toggleLink.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
	} );

	it( 'uses WP 7.2 inline SVG icons when provided in config.icons', () => {
		window.pwmiscAdminOverflowMenu.icons = {
			down: '<svg data-icon="down"></svg>',
			up: '<svg data-icon="up"></svg>',
		};

		loadPluginScript(
			'features/admin-overflow-menu/assets/js/admin-overflow-menu.js'
		);

		const toggle = document.getElementById( 'pwmisc-overflow-toggle' );
		const toggleLink = toggle.querySelector( 'a' );
		const icon = toggle.querySelector( '.wp-menu-image' );

		expect( icon.className ).toContain( 'svg-icon' );
		expect( icon.innerHTML ).toContain( 'data-icon="down"' );

		toggleLink.dispatchEvent(
			new window.MouseEvent( 'click', {
				bubbles: true,
				cancelable: true,
			} )
		);

		expect( icon.className ).toContain( 'svg-icon' );
		expect( icon.innerHTML ).toContain( 'data-icon="up"' );
	} );

	it( 'does nothing when there are no overflow items', () => {
		window.pwmiscAdminOverflowMenu = {
			overflowIds: [],
			activeId: '',
			moreLabel: 'More',
			collapseLabel: 'Collapse',
		};

		loadPluginScript(
			'features/admin-overflow-menu/assets/js/admin-overflow-menu.js'
		);

		expect(
			document.getElementById( 'pwmisc-overflow-toggle' )
		).toBeNull();
	} );
} );
