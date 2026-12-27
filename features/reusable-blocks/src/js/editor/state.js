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

const GROUP_SETTING_DEFAULTS = {
	tagName: 'div',
};

const COLUMNS_DEFAULT_LAYOUT = {
	type: 'flex',
	flexWrap: 'nowrap',
};

/**
 * Build the structural classes owned by a source Columns container.
 *
 * @param {Object} attributes Complete source Columns attributes.
 * @return {string} Core Columns class names.
 */
function columnsClassName( attributes = {} ) {
	const classes = [ 'wp-block-columns' ];
	const verticalAlignment = attributes.verticalAlignment;

	if ( [ 'top', 'center', 'bottom' ].includes( verticalAlignment ) ) {
		classes.push( `are-vertically-aligned-${ verticalAlignment }` );
	}

	if ( false === attributes.isStackedOnMobile ) {
		classes.push( 'is-not-stacked-on-mobile' );
	}

	return classes.join( ' ' );
}

/**
 * Return a stable JSON representation of an attribute tree.
 *
 * @param {unknown} value Value to serialize.
 * @return {string} Stable representation.
 */
function stableStringify( value ) {
	if ( Array.isArray( value ) ) {
		return `[${ value.map( stableStringify ).join( ',' ) }]`;
	}

	if ( value && 'object' === typeof value ) {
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
}

/**
 * Derive temporary Group settings and controlled preview blocks from a source.
 *
 * @param {Object[]} blocks         Parsed source blocks.
 * @param {Object}   savedOverrides Persisted instance overrides.
 * @return {Object} Derived source state.
 */
export function deriveSourceState( blocks = [], savedOverrides = {} ) {
	const cleaned = stripTrailingEmptyParagraphs( blocks );
	const sourceGroup =
		1 === cleaned.length && 'core/group' === cleaned[ 0 ]?.name
			? cleaned[ 0 ]
			: null;
	const sourceColumns =
		1 === cleaned.length && 'core/columns' === cleaned[ 0 ]?.name
			? cleaned[ 0 ]
			: null;
	const baseSettings = filterGroupSettings(
		sourceGroup?.attributes || sourceColumns?.attributes || {}
	);

	if ( sourceColumns && baseSettings.layout === undefined ) {
		baseSettings.layout = { ...COLUMNS_DEFAULT_LAYOUT };
	}

	const effectiveSettings = mergeOverrides(
		baseSettings,
		filterGroupSettings( savedOverrides )
	);

	const state = {
		baseSettings,
		effectiveSettings,
		previewBlocks:
			sourceGroup || sourceColumns
				? ( sourceGroup || sourceColumns ).innerBlocks || []
				: cleaned,
		isSingleGroup: !! sourceGroup,
	};

	if ( sourceColumns ) {
		return {
			...state,
			isFlattenedContainer: true,
			containerClassName: 'wp-block-columns',
			sourceContainerAttributes: sourceColumns.attributes || {},
			sourceContainerClassName: columnsClassName(
				sourceColumns.attributes || {}
			),
		};
	}

	return state;
}

/**
 * Calculate the persistable Group-setting diff against the source base.
 *
 * @param {Object} current        Current effective local settings.
 * @param {Object} base           Source Group settings.
 * @param {Object} savedOverrides Currently saved overrides.
 * @return {Object} Allowlisted overrides, including null deletion markers.
 */
export function diffGroupSettings(
	current = {},
	base = {},
	savedOverrides = {}
) {
	const overrides = {};

	GROUP_SETTING_KEYS.forEach( ( key ) => {
		if (
			null === savedOverrides[ key ] &&
			base[ key ] !== undefined &&
			Object.prototype.hasOwnProperty.call(
				GROUP_SETTING_DEFAULTS,
				key
			) &&
			deepDiff( current[ key ], GROUP_SETTING_DEFAULTS[ key ] ) ===
				undefined
		) {
			overrides[ key ] = null;
			return;
		}

		const diff = deepDiff( current[ key ], base[ key ] );

		if ( diff !== undefined ) {
			overrides[ key ] = diff;
		}
	} );

	return overrides;
}

/**
 * Whether a newly calculated override diff needs to be persisted.
 *
 * @param {Object} nextOverrides  Newly calculated overrides.
 * @param {Object} savedOverrides Currently saved overrides.
 * @return {boolean} Whether the saved attribute should change.
 */
export function shouldSaveOverrides( nextOverrides = {}, savedOverrides = {} ) {
	return (
		stableStringify( nextOverrides ) !== stableStringify( savedOverrides )
	);
}

/**
 * Merge settings edited after a source request began onto its fresh result.
 *
 * @param {Object} effectiveSettings    Fresh source settings plus saved overrides.
 * @param {Object} requestStartSettings Local settings when the request started.
 * @param {Object} currentSettings      Local settings when the request resolved.
 * @return {{effectiveSettings: Object, pendingChanges: Object}} Merged state.
 */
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

/**
 * Whether a resolved source response needs to rehydrate temporary state.
 *
 * The REST signature contains the source reference and modified timestamp.
 *
 * @param {string}  previousSignature Last hydrated source signature.
 * @param {string}  nextSignature     Resolved source signature.
 * @param {boolean} resolved          Whether the source request has resolved.
 * @return {boolean} Whether source-derived editor state should be refreshed.
 */
export function shouldHydrateSource(
	previousSignature,
	nextSignature,
	resolved
) {
	return (
		!! resolved && !! nextSignature && previousSignature !== nextSignature
	);
}

/**
 * Block attribute update for selecting a different linked source.
 *
 * @param {number} ref New source post ID.
 * @return {{ref: number, overrides: undefined}} Linked-state update.
 */
export function nextLinkedSource( ref ) {
	return {
		ref,
		overrides: undefined,
	};
}

/**
 * Empty temporary state for a failed source load.
 *
 * Saved overrides are deliberately returned untouched for later recovery.
 *
 * @param {Object} savedOverrides Persisted instance overrides.
 * @return {Object} Cleared temporary state with preserved saved overrides.
 */
export function createFailedSourceState( savedOverrides = {} ) {
	return {
		baseSettings: {},
		effectiveSettings: {},
		previewBlocks: [],
		isSingleGroup: false,
		savedOverrides,
	};
}
