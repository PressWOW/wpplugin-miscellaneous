/**
 * Entity support helpers for the depublication editor panel.
 *
 * @package
 */

/**
 * Determine whether an editor post ID represents a template entity slug.
 *
 * The editor store can return a template slug string instead of a numeric post
 * ID while editing block templates from a post/page editor context.
 *
 * @param {unknown} postId Current editor post ID value.
 * @return {boolean} Whether the ID looks like a template slug.
 */
export function isTemplateEntityId( postId ) {
	return typeof postId === 'string' && ! /^\d+$/.test( postId );
}

/**
 * Determine whether the depublication panel should render.
 *
 * @param {Object}  props                    Context values.
 * @param {string}  props.postType           Current editor post type.
 * @param {unknown} props.postId             Current editor post ID.
 * @param {Array}   props.supportedPostTypes Supported post types from PHP.
 * @return {boolean} Whether the panel should render.
 */
export function shouldRenderDepublicationPanel( {
	postType,
	postId,
	supportedPostTypes,
} ) {
	if ( isTemplateEntityId( postId ) ) {
		return false;
	}

	return (
		Array.isArray( supportedPostTypes ) &&
		supportedPostTypes.includes( postType )
	);
}

/**
 * Pad a numeric date component to two digits.
 *
 * @param {number} value Numeric value.
 * @return {string} Two-digit string.
 */
function padTwoDigits( value ) {
	return String( value ).padStart( 2, '0' );
}

/**
 * Format a Date instance as a site-local Y-m-d\TH:i:s string.
 *
 * @param {Date|string|number} dateInput Date input.
 * @param {string}             timezone  Site timezone name or fixed offset from PHP.
 * @return {string} Formatted Y-m-d\TH:i:s string, or empty string when invalid.
 */
export function formatDateInSiteTimezone( dateInput, timezone = '' ) {
	const parsed =
		dateInput instanceof Date ? dateInput : new Date( dateInput );

	if ( Number.isNaN( parsed.getTime() ) ) {
		return '';
	}

	const trimmedTimezone = typeof timezone === 'string' ? timezone.trim() : '';
	const offsetMatch = trimmedTimezone.match( /^([+-])(\d{2}):?(\d{2})$/ );

	if ( offsetMatch ) {
		const sign = offsetMatch[ 1 ] === '-' ? -1 : 1;
		const offsetMinutes =
			sign *
			( Number.parseInt( offsetMatch[ 2 ], 10 ) * 60 +
				Number.parseInt( offsetMatch[ 3 ], 10 ) );
		const shifted = new Date(
			parsed.getTime() + offsetMinutes * 60 * 1000
		);

		return `${ shifted.getUTCFullYear() }-${ padTwoDigits(
			shifted.getUTCMonth() + 1
		) }-${ padTwoDigits( shifted.getUTCDate() ) }T${ padTwoDigits(
			shifted.getUTCHours()
		) }:${ padTwoDigits( shifted.getUTCMinutes() ) }:${ padTwoDigits(
			shifted.getUTCSeconds()
		) }`;
	}

	if ( trimmedTimezone ) {
		try {
			const parts = new Intl.DateTimeFormat( 'en-CA', {
				timeZone: trimmedTimezone,
				year: 'numeric',
				month: '2-digit',
				day: '2-digit',
				hour: '2-digit',
				minute: '2-digit',
				second: '2-digit',
				hourCycle: 'h23',
			} ).formatToParts( parsed );
			const values = {};

			for ( const part of parts ) {
				if ( part.type !== 'literal' ) {
					values[ part.type ] = part.value;
				}
			}

			const hour = values.hour === '24' ? '00' : values.hour;
			return `${ values.year }-${ values.month }-${ values.day }T${ hour }:${ values.minute }:${ values.second }`;
		} catch {
			// Fall back to wp.date or local formatting below if Intl rejects the timezone.
		}
	}

	if (
		typeof window !== 'undefined' &&
		typeof window.wp?.date?.date === 'function'
	) {
		return window.wp.date.date( 'Y-m-d\\TH:i:s', parsed );
	}

	return `${ parsed.getFullYear() }-${ padTwoDigits(
		parsed.getMonth() + 1
	) }-${ padTwoDigits( parsed.getDate() ) }T${ padTwoDigits(
		parsed.getHours()
	) }:${ padTwoDigits( parsed.getMinutes() ) }:${ padTwoDigits(
		parsed.getSeconds()
	) }`;
}

/**
 * Normalize an editor date string to site-local Y-m-d\TH:i:s.
 *
 * Explicit UTC/offset strings (such as ISO values ending in Z or ±HH:MM) are
 * converted into the WordPress site timezone, while timezoneless strings from
 * DateTimePicker are kept in site-local wall-clock time without double shifting.
 *
 * @param {string} rawDate  Candidate date string from the picker or state.
 * @param {string} timezone Site timezone name or fixed offset from PHP.
 * @return {string} Normalized Y-m-d\TH:i:s string, or empty string when invalid.
 */
export function normalizeDepublicationDate( rawDate, timezone = '' ) {
	if ( typeof rawDate !== 'string' ) {
		return '';
	}

	const trimmed = rawDate.trim();
	if ( ! trimmed ) {
		return '';
	}

	if ( /(?:[zZ]|[+-]\d{2}(?::?\d{2})?)$/.test( trimmed ) ) {
		return formatDateInSiteTimezone( trimmed, timezone );
	}

	const localMatch = trimmed.match(
		/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(?::(\d{2}))?(?:\.\d+)?$/
	);

	if ( localMatch ) {
		return `${ localMatch[ 1 ] }T${ localMatch[ 2 ] }:${
			localMatch[ 3 ] || '00'
		}`;
	}

	return formatDateInSiteTimezone( trimmed, timezone );
}

/**
 * Build the default depublication date (30 days ahead) in the site timezone.
 *
 * @param {Date}   now      Reference instant.
 * @param {string} timezone Site timezone name or fixed offset from PHP.
 * @return {string} Formatted Y-m-d\TH:i:s string.
 */
export function createDefaultDepublicationDate(
	now = new Date(),
	timezone = ''
) {
	const defaultDate = new Date( now.getTime() );
	defaultDate.setDate( defaultDate.getDate() + 30 );

	return formatDateInSiteTimezone( defaultDate, timezone );
}
