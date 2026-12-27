/**
 * Real-provider adapter for the shared multilingual behavior matrix.
 *
 * @package
 */

const PROVIDER = process.env.PRESSWOW_MULTILINGUAL_PROVIDER;
const PLUGINS = {
	polylang: 'polylang/polylang.php',
	'presswow-multilanguage':
		'presswow-multilanguage/presswow-multilanguage.php',
};

if ( ! Object.hasOwn( PLUGINS, PROVIDER ) ) {
	throw new Error(
		'PRESSWOW_MULTILINGUAL_PROVIDER must be polylang or presswow-multilanguage.'
	);
}

const languages = [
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

async function pluginAction( requestUtils, action, plugin ) {
	return requestUtils.rest( {
		method: 'POST',
		path: `/pwmisc-test/v1/plugins/${ action }`,
		data: { plugin },
	} );
}

async function configurePolylang( requestUtils ) {
	await requestUtils.rest( {
		method: 'POST',
		path: '/pwmisc-test/v1/polylang/languages',
		data: {
			languages: languages.map( ( language ) => ( {
				slug: language.code,
				locale: language.locale,
				name: language.name,
				flag_code: language.flag,
			} ) ),
		},
	} );
}

async function updatePresswowSettings( requestUtils, data ) {
	try {
		return await requestUtils.rest( {
			method: 'POST',
			path: '/pwmlang/v1/settings',
			data,
		} );
	} catch ( error ) {
		throw new Error(
			`PressWOW settings action ${ data.action } for ${
				data.object_type || data.code || data.language?.code || 'global'
			} failed: ${ JSON.stringify( error ) }`
		);
	}
}

async function configurePresswow( requestUtils ) {
	const current = await requestUtils.rest( {
		path: '/pwmlang/v1/settings',
	} );
	const existing = new Set(
		( current.languages || [] ).map( ( language ) => language.code )
	);

	for ( const [ position, language ] of languages.entries() ) {
		if ( existing.has( language.code ) ) {
			continue;
		}
		await updatePresswowSettings( requestUtils, {
			action: 'add_language',
			language: {
				...language,
				direction: 'ltr',
				position,
				active: true,
			},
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
		await updatePresswowSettings( requestUtils, {
			action: 'set_post_type_mode',
			object_type: objectType,
			mode: 'linked',
		} );
	}
}

async function assertIsolatedProvider( requestUtils ) {
	const active = await requestUtils.rest( {
		path: '/wp/v2/plugins?status=active',
	} );
	const providers = active
		.map( ( plugin ) => plugin.plugin )
		.filter(
			( plugin ) =>
				plugin.includes( 'polylang' ) ||
				plugin.includes( 'presswow-multilanguage' )
		);

	const expected = PLUGINS[ PROVIDER ].replace( /\.php$/, '' );
	if ( providers.length !== 1 || providers[ 0 ] !== expected ) {
		throw new Error(
			`Expected only ${ expected } active; got ${ providers.join(
				', '
			) }.`
		);
	}
}

async function setupProvider( requestUtils ) {
	await pluginAction( requestUtils, 'activate', PLUGINS[ PROVIDER ] );

	if ( PROVIDER === 'presswow-multilanguage' ) {
		await configurePresswow( requestUtils );
	} else {
		await configurePolylang( requestUtils );
	}

	await assertIsolatedProvider( requestUtils );
}

function setPostTypeMode( requestUtils, objectType, mode ) {
	if ( PROVIDER !== 'presswow-multilanguage' ) {
		throw new Error( 'Integrated post-type modes are PressWOW-only.' );
	}

	return updatePresswowSettings( requestUtils, {
		action: 'set_post_type_mode',
		object_type: objectType,
		mode,
	} );
}

async function assignLanguage( requestUtils, postId, language ) {
	if ( PROVIDER === 'presswow-multilanguage' ) {
		try {
			return await requestUtils.rest( {
				method: 'POST',
				path: `/pwmlang/v1/objects/post/${ postId }/language`,
				data: { language },
			} );
		} catch ( error ) {
			throw new Error(
				`PressWOW language assignment for post ${ postId } failed: ${ JSON.stringify(
					error
				) }`
			);
		}
	}

	return requestUtils.rest( {
		method: 'POST',
		path: '/pwmisc-test/v1/polylang/translations',
		data: { translations: { [ language ]: postId } },
	} );
}

async function linkTranslations( requestUtils, sourceId, targetId ) {
	if ( PROVIDER === 'presswow-multilanguage' ) {
		await assignLanguage( requestUtils, sourceId, 'en' );
		await assignLanguage( requestUtils, targetId, 'de' );

		return requestUtils.rest( {
			method: 'POST',
			path: `/pwmlang/v1/translations/post/${ sourceId }/link`,
			data: {
				target_id: targetId,
				language: 'de',
				confirmed: false,
			},
		} );
	}

	return requestUtils.rest( {
		method: 'POST',
		path: '/pwmisc-test/v1/polylang/translations',
		data: { translations: { en: sourceId, de: targetId } },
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

function writeOption( requestUtils, option, value, language = '' ) {
	return requestUtils.rest( {
		method: 'POST',
		path: '/pwmisc-test/v1/multilingual/options',
		data: { option, value, language },
	} );
}

async function writeTabAwayMessages( page, admin, requestUtils ) {
	const option = 'pwmisc_feature_tab_away_message_settings';
	await writeOption(
		requestUtils,
		option,
		{
			pwmisc_tab_away_text: 'English tab-away matrix marker',
			pwmisc_tab_away_timer: 0,
		},
		PROVIDER === 'presswow-multilanguage' ? 'en' : ''
	);

	if ( PROVIDER === 'presswow-multilanguage' ) {
		await writeOption(
			requestUtils,
			option,
			{
				pwmisc_tab_away_text: 'German tab-away matrix marker',
				pwmisc_tab_away_timer: 0,
			},
			'de'
		);
		return;
	}

	await admin.visitAdminPage( 'admin.php?page=mlang_strings' );
	const row = page
		.locator( '.widefat tbody tr' )
		.filter( { hasText: 'English tab-away matrix marker' } );
	await row
		.locator( 'input[type="text"], textarea' )
		.nth( 1 )
		.fill( 'German tab-away matrix marker' );
	await page.getByRole( 'button', { name: /save changes/i } ).click();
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
	writeOption,
};
