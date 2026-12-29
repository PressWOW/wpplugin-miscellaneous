/**
 * Entity support and date helpers for the depublication editor panel.
 *
 * @package
 */

import { date } from '@wordpress/date';

const EXPLICIT_TZ_RE = /(?:[zZ]|[+-]\d{2}(?::?\d{2})?)$/;
const LOCAL_ISO_RE =
	/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(?::(\d{2}))?(?:\.\d+)?$/;

export const isTemplateEntityId = ( postId ) =>
	typeof postId === 'string' && ! /^\d+$/.test( postId );

export const shouldRenderDepublicationPanel = ( {
	postType,
	postId,
	supportedPostTypes,
} ) =>
	! isTemplateEntityId( postId ) &&
	Array.isArray( supportedPostTypes ) &&
	supportedPostTypes.includes( postType );

export function formatDateInSiteTimezone( dateInput, timezone = '' ) {
	const parsed =
		dateInput instanceof Date ? dateInput : new Date( dateInput );

	if ( Number.isNaN( parsed.getTime() ) ) {
		return '';
	}

	const trimmedTz = typeof timezone === 'string' ? timezone.trim() : '';
	return date( 'Y-m-d\\TH:i:s', parsed, trimmedTz || undefined );
}

export function normalizeDepublicationDate( rawDate, timezone = '' ) {
	if ( typeof rawDate !== 'string' ) {
		return '';
	}

	const trimmed = rawDate.trim();
	if ( ! trimmed ) {
		return '';
	}

	if ( EXPLICIT_TZ_RE.test( trimmed ) ) {
		return formatDateInSiteTimezone( trimmed, timezone );
	}

	const localMatch = trimmed.match( LOCAL_ISO_RE );
	if ( localMatch ) {
		return `${ localMatch[ 1 ] }T${ localMatch[ 2 ] }:${
			localMatch[ 3 ] || '00'
		}`;
	}

	return formatDateInSiteTimezone( trimmed, timezone );
}

export function createDefaultDepublicationDate(
	now = new Date(),
	timezone = ''
) {
	const defaultDate = new Date( now.getTime() );
	defaultDate.setDate( defaultDate.getDate() + 30 );

	return formatDateInSiteTimezone( defaultDate, timezone );
}
