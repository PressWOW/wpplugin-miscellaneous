/**
 * Pure helpers for reusable block Group-container settings.
 *
 * @package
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

const isPlainObject = ( value ) =>
	Boolean( value ) && typeof value === 'object' && ! Array.isArray( value );

export function deepDiff( current, base ) {
	if ( current === undefined && base !== undefined ) {
		return null;
	}
	if ( isPlainObject( current ) && isPlainObject( base ) ) {
		const out = {};
		for ( const key of new Set( [
			...Object.keys( current ),
			...Object.keys( base ),
		] ) ) {
			if ( ! Object.hasOwn( current, key ) ) {
				out[ key ] = null;
				continue;
			}
			const diff = deepDiff( current[ key ], base[ key ] );
			if ( diff !== undefined ) {
				out[ key ] = diff;
			}
		}
		return Object.keys( out ).length ? out : undefined;
	}
	return JSON.stringify( current ) === JSON.stringify( base )
		? undefined
		: current;
}

export function mergeOverrides( base = {}, overrides = {} ) {
	const out = { ...base };
	for ( const [ key, val ] of Object.entries( overrides ) ) {
		if ( val === null ) {
			delete out[ key ];
		} else {
			out[ key ] =
				isPlainObject( val ) && isPlainObject( base[ key ] )
					? mergeOverrides( base[ key ], val )
					: val;
		}
	}
	return out;
}

export function stripTrailingEmptyParagraphs( blocks = [] ) {
	let end = blocks.length;
	while ( end > 0 && blocks[ end - 1 ]?.name === 'core/paragraph' ) {
		const raw = String( blocks[ end - 1 ].attributes?.content ?? '' );
		let text = raw;
		if ( raw.includes( '<' ) || raw.includes( '&' ) ) {
			const div = document.createElement( 'div' );
			div.innerHTML = raw;
			text = div.textContent;
		}
		if ( text.replace( /[\s\u00a0]+/g, '' ) ) {
			break;
		}
		end--;
	}
	return end === blocks.length ? [ ...blocks ] : blocks.slice( 0, end );
}

export const filterGroupSettings = ( settings = {} ) =>
	Object.fromEntries(
		GROUP_SETTING_KEYS.filter(
			( key ) => settings[ key ] !== undefined
		).map( ( key ) => [ key, settings[ key ] ] )
	);
