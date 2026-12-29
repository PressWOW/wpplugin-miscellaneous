/**
 * Pure editor-state helpers for the Group-like reusable block.
 *
 * @package
 */

import {
	GROUP_SETTING_KEYS,
	deepDiff,
	filterGroupSettings,
	mergeOverrides,
	stripTrailingEmptyParagraphs,
} from './overrides';

const GROUP_SETTING_DEFAULTS = { tagName: 'div' };
const COLUMNS_DEFAULT_LAYOUT = { type: 'flex', flexWrap: 'nowrap' };
const VERTICAL_ALIGNMENTS = [ 'top', 'center', 'bottom' ];

const stableStringify = ( value ) => {
	if ( Array.isArray( value ) ) {
		return `[${ value.map( stableStringify ).join( ',' ) }]`;
	}
	if ( value && typeof value === 'object' ) {
		return `{${ Object.keys( value )
			.sort()
			.map(
				( key ) =>
					`${ JSON.stringify( key ) }:${ stableStringify(
						value[ key ]
					) }`
			)
			.join( ',' ) }}`;
	}
	return JSON.stringify( value );
};

export function deriveSourceState( blocks = [], savedOverrides = {} ) {
	const cleaned = stripTrailingEmptyParagraphs( blocks );
	const only = cleaned.length === 1 ? cleaned[ 0 ] : null;
	const sourceGroup = only?.name === 'core/group' ? only : null;
	const sourceColumns = only?.name === 'core/columns' ? only : null;
	const container = sourceGroup || sourceColumns;
	const baseSettings = filterGroupSettings( container?.attributes || {} );

	if ( sourceColumns && baseSettings.layout === undefined ) {
		baseSettings.layout = { ...COLUMNS_DEFAULT_LAYOUT };
	}

	const state = {
		baseSettings,
		effectiveSettings: mergeOverrides(
			baseSettings,
			filterGroupSettings( savedOverrides )
		),
		previewBlocks: container ? container.innerBlocks || [] : cleaned,
		isSingleGroup: Boolean( sourceGroup ),
	};

	if ( ! sourceColumns ) {
		return state;
	}

	const attrs = sourceColumns.attributes || {};
	const classes = [
		'wp-block-columns',
		...( VERTICAL_ALIGNMENTS.includes( attrs.verticalAlignment )
			? [ `are-vertically-aligned-${ attrs.verticalAlignment }` ]
			: [] ),
		...( attrs.isStackedOnMobile === false
			? [ 'is-not-stacked-on-mobile' ]
			: [] ),
	];

	return {
		...state,
		isFlattenedContainer: true,
		containerClassName: 'wp-block-columns',
		sourceContainerAttributes: attrs,
		sourceContainerClassName: classes.join( ' ' ),
	};
}

export function diffGroupSettings(
	current = {},
	base = {},
	savedOverrides = {}
) {
	const overrides = {};
	for ( const key of GROUP_SETTING_KEYS ) {
		if (
			savedOverrides[ key ] === null &&
			base[ key ] !== undefined &&
			Object.hasOwn( GROUP_SETTING_DEFAULTS, key ) &&
			deepDiff( current[ key ], GROUP_SETTING_DEFAULTS[ key ] ) ===
				undefined
		) {
			overrides[ key ] = null;
			continue;
		}
		const diff = deepDiff( current[ key ], base[ key ] );
		if ( diff !== undefined ) {
			overrides[ key ] = diff;
		}
	}
	return overrides;
}

export const shouldSaveOverrides = ( next = {}, saved = {} ) =>
	stableStringify( next ) !== stableStringify( saved );

export function mergePendingLocalSettings(
	effectiveSettings = {},
	requestStartSettings = {},
	currentSettings = {}
) {
	const pendingChanges = diffGroupSettings(
		currentSettings,
		requestStartSettings
	);
	return {
		effectiveSettings: mergeOverrides( effectiveSettings, pendingChanges ),
		pendingChanges,
	};
}

export const shouldHydrateSource = ( prevSig, nextSig, resolved ) =>
	Boolean( resolved && nextSig ) && prevSig !== nextSig;

export const nextLinkedSource = ( ref ) => ( { ref, overrides: undefined } );

export const createFailedSourceState = ( savedOverrides = {} ) => ( {
	baseSettings: {},
	effectiveSettings: {},
	previewBlocks: [],
	isSingleGroup: false,
	savedOverrides,
} );
