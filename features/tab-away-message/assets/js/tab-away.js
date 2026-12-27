/**
 * Tab Away Message.
 *
 * Changes the browser tab title after a configurable delay
 * when the user navigates away from the tab. Restores the
 * original title when they return.
 *
 * @package
 */
( function () {
	'use strict';

	const settings = window.pwmiscTabAway || {};
	const awayText = settings.text || 'We miss you';
	const timerDelay = ( settings.timer || 240 ) * 1000;
	let originalTitle = document.title;
	let timerId = null;
	let titleChanged = false;

	document.addEventListener( 'visibilitychange', function () {
		if ( document.hidden ) {
			// Store the current title before any change.
			if ( ! titleChanged ) {
				originalTitle = document.title;
			}

			// Start timer to change title after delay.
			timerId = setTimeout( function () {
				document.title = awayText;
				titleChanged = true;
			}, timerDelay );
		} else {
			// Clear pending timer.
			if ( timerId ) {
				clearTimeout( timerId );
				timerId = null;
			}

			// Restore original title.
			if ( titleChanged ) {
				document.title = originalTitle;
				titleChanged = false;
			}
		}
	} );
} )();
