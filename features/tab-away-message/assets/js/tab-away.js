/**
 * Tab Away Message — updates the browser tab title after a delay when hidden.
 *
 * @package
 */
( () => {
	'use strict';

	const { text = 'We miss you', timer = 240 } = window.pwmiscTabAway || {};
	const delay = timer * 1000;
	let originalTitle = document.title;
	let timerId = null;
	let titleChanged = false;

	document.addEventListener( 'visibilitychange', () => {
		clearTimeout( timerId );
		timerId = null;

		if ( document.hidden ) {
			if ( ! titleChanged ) {
				originalTitle = document.title;
			}
			timerId = setTimeout( () => {
				document.title = text;
				titleChanged = true;
			}, delay );
		} else if ( titleChanged ) {
			document.title = originalTitle;
			titleChanged = false;
		}
	} );
} )();
