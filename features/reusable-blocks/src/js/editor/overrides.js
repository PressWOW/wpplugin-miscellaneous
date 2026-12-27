/**
 * Pure helpers for reusable block Group-container settings.
 *
 * `GROUP_SETTING_KEYS` defines the effective outer-container contract and does
 * not contain content attributes.
 *
 * @package
 */

/**
 * Attributes supported by the outer core/group container.
 *
 * @type {string[]}
 */
export const GROUP_SETTING_KEYS = [
	'tagName',
	'align',
	'className',
	'style',
	'backgroundColor',
	'textColor',
	'gradient',
	'fontSize',
	'fontFamily',
	'borderColor',
	'layout',
	'ariaLabel',
	'anchor',
];

/**
 * Deep equality via stable stringification (sufficient for plain attribute trees).
 *
 * @param {unknown} a First value.
 * @param {unknown} b Second value.
 * @return {boolean} Whether the values are deeply equal.
 */
function isEqual( a, b ) {
	return JSON.stringify( a ) === JSON.stringify( b );
}

/**
 * Whether a value is a plain (non-array) object.
 *
 * @param {unknown} value Candidate value.
 * @return {boolean} True for plain objects.
 */
function isPlainObject( value ) {
	return !! value && typeof value === 'object' && ! Array.isArray( value );
}

/**
 * Recursively diff a current value against a base, returning only what changed.
 *
 * Returns `undefined` when the values are equal (nothing to override). For
 * objects, only changed leaves are kept, so untouched source settings keep
 * flowing through to instances.
 *
 * @param {unknown} current Current (possibly edited) value.
 * @param {unknown} base    Source value to diff against.
 * @return {unknown} The changed subset, or `undefined` when unchanged.
 */
export function deepDiff( current, base ) {
	if ( current === undefined && base !== undefined ) {
		return null;
	}

	if ( isPlainObject( current ) && isPlainObject( base ) ) {
		const out = {};

		const keys = new Set( [
			...Object.keys( current ),
			...Object.keys( base ),
		] );

		keys.forEach( ( key ) => {
			if ( ! Object.prototype.hasOwnProperty.call( current, key ) ) {
				out[ key ] = null;
				return;
			}

			const diff = deepDiff( current[ key ], base[ key ] );

			if ( diff !== undefined ) {
				out[ key ] = diff;
			}
		} );

		return Object.keys( out ).length ? out : undefined;
	}

	return isEqual( current, base ) ? undefined : current;
}

/**
 * Deep-merge overrides onto base attributes (mirror of the PHP renderer).
 *
 * @param {Object} base      Source block attributes.
 * @param {Object} overrides Override attributes.
 * @return {Object} Merged attributes.
 */
export function mergeOverrides( base = {}, overrides = {} ) {
	const out = { ...base };

	Object.keys( overrides ).forEach( ( key ) => {
		const overrideValue = overrides[ key ];
		const baseValue = base[ key ];

		if ( overrideValue === null ) {
			delete out[ key ];
		} else if (
			isPlainObject( overrideValue ) &&
			isPlainObject( baseValue )
		) {
			out[ key ] = mergeOverrides( baseValue, overrideValue );
		} else {
			out[ key ] = overrideValue;
		}
	} );

	return out;
}

/**
 * Remove consecutive empty paragraph blocks from the end of a block list.
 *
 * @param {Object[]} blocks Parsed source blocks.
 * @return {Object[]} A copy of the block list without trailing empty paragraphs.
 */
export function stripTrailingEmptyParagraphs( blocks = [] ) {
	const cleaned = [ ...blocks ];

	while ( cleaned.length ) {
		const block = cleaned[ cleaned.length - 1 ];

		if ( block?.name !== 'core/paragraph' ) {
			break;
		}

		const container = document.createElement( 'div' );
		container.innerHTML = block.attributes?.content ?? '';
		const content = container.textContent.replace( /[\s\u00a0]+/g, '' );

		if ( content ) {
			break;
		}

		cleaned.pop();
	}

	return cleaned;
}

/**
 * Limit attributes to settings supported by the outer core/group container.
 *
 * @param {Object} settings Candidate Group settings.
 * @return {Object} Filtered Group settings.
 */
export function filterGroupSettings( settings = {} ) {
	const filtered = {};

	GROUP_SETTING_KEYS.forEach( ( key ) => {
		if ( settings[ key ] !== undefined ) {
			filtered[ key ] = settings[ key ];
		}
	} );

	return filtered;
}
