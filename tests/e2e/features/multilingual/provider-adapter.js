/**
 * Real-provider adapter for the multilingual behavior matrix (PressWOW Multi-Language).
 *
 * @package
 */

const PROVIDER = process.env.PRESSWOW_MULTILINGUAL_PROVIDER;
const PLUGIN_FILE = 'presswow-multilanguage/presswow-multilanguage.php';

if ( PROVIDER !== 'presswow-multilanguage' ) {
	throw new Error(
		'PRESSWOW_MULTILINGUAL_PROVIDER must be presswow-multilanguage.'
	);
}

const LANGUAGES = [
	{
		code: 'en',
		locale: 'en_US',
		name: 'English',
		native_name: 'English',
		flag: 'us',
	},
	{
		code: 'de',
		locale: 'de_DE',
		name: 'Deutsch',
		native_name: 'Deutsch',
		flag: 'de',
	},
	{
		code: 'fr',
		locale: 'fr_FR',
		name: 'Français',
		native_name: 'Français',
		flag: 'fr',
	},
];

async function updatePresswowSettings( requestUtils, data ) {
	try {
		return await requestUtils.rest( {
			method: 'POST',
			path: '/pwmlang/v1/settings',
			data,
		} );
	} catch ( error ) {
		throw new Error(
			`PressWOW settings action ${ data.action } failed: ${ JSON.stringify(
				error
			) }`
		);
	}
}

async function setupProvider( requestUtils ) {
	await requestUtils.rest( {
		method: 'POST',
		path: '/pwmisc-test/v1/plugins/activate',
		data: { plugin: PLUGIN_FILE },
	} );

	const current = await requestUtils.rest( { path: '/pwmlang/v1/settings' } );
	const existing = new Set(
		( current.languages || [] ).map( ( language ) => language.code )
	);

	for ( const [ position, language ] of LANGUAGES.entries() ) {
		if ( existing.has( language.code ) ) {
			continue;
		}
		await updatePresswowSettings( requestUtils, {
			action: 'add_language',
			language: { ...language, direction: 'ltr', position, active: true },
		} );
	}

	await updatePresswowSettings( requestUtils, {
		action: 'set_default',
		code: 'en',
	} );

	for ( const objectType of [
		'post',
		'page',
		'pwmisc_popup',
		'pwmisc_reuse_block',
	] ) {
		await setPostTypeMode( requestUtils, objectType, 'linked' );
	}

	const active = await requestUtils.rest( {
		path: '/wp/v2/plugins?status=active',
	} );
	const providers = active
		.map( ( plugin ) => plugin.plugin )
		.filter( ( plugin ) => plugin.includes( 'presswow-multilanguage' ) );
	if (
		providers.length !== 1 ||
		providers[ 0 ] !== 'presswow-multilanguage/presswow-multilanguage'
	) {
		throw new Error(
			`Expected presswow-multilanguage active; got ${ providers.join(
				', '
			) }.`
		);
	}
}

function setPostTypeMode( requestUtils, objectType, mode ) {
	return updatePresswowSettings( requestUtils, {
		action: 'set_post_type_mode',
		object_type: objectType,
		mode,
	} );
}

function assignLanguage( requestUtils, postId, language ) {
	return requestUtils.rest( {
		method: 'POST',
		path: `/pwmlang/v1/objects/post/${ postId }/language`,
		data: { language },
	} );
}

async function linkTranslations( requestUtils, sourceId, targetId ) {
	await assignLanguage( requestUtils, sourceId, 'en' );
	await assignLanguage( requestUtils, targetId, 'de' );

	return requestUtils.rest( {
		method: 'POST',
		path: `/pwmlang/v1/translations/post/${ sourceId }/link`,
		data: { target_id: targetId, language: 'de', confirmed: false },
	} );
}

function inspectPost( requestUtils, postId ) {
	return requestUtils.rest( {
		path: `/pwmisc-test/v1/multilingual/posts/${ postId }`,
	} );
}

async function exactPostUrl( requestUtils, postId, language ) {
	const response = await requestUtils.rest( {
		path: `/pwmisc-test/v1/multilingual/exact-url/${ postId }?language=${ language }`,
	} );

	return response.url;
}

async function writeTabAwayMessages( requestUtils ) {
	const option = 'pwmisc_feature_tab_away_message_settings';
	await requestUtils.rest( {
		method: 'POST',
		path: '/pwmisc-test/v1/multilingual/options',
		data: {
			option,
			value: {
				pwmisc_tab_away_text: 'English tab-away matrix marker',
				pwmisc_tab_away_timer: 0,
			},
			language: 'en',
		},
	} );
	await requestUtils.rest( {
		method: 'POST',
		path: '/pwmisc-test/v1/multilingual/options',
		data: {
			option,
			value: {
				pwmisc_tab_away_text: 'German tab-away matrix marker',
				pwmisc_tab_away_timer: 0,
			},
			language: 'de',
		},
	} );
}

module.exports = {
	PROVIDER,
	assignLanguage,
	exactPostUrl,
	inspectPost,
	linkTranslations,
	setPostTypeMode,
	setupProvider,
	writeTabAwayMessages,
};
