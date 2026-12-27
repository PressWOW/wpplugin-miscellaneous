/**
 * Shared real-provider behavior matrix for multilingual features.
 *
 * This file runs unchanged with exactly one provider installed and active.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
	wpEval,
} = require( '../helpers' );
const {
	PROVIDER,
	assignLanguage,
	exactPostUrl,
	inspectPost,
	linkTranslations,
	setPostTypeMode,
	setupProvider,
	writeTabAwayMessages,
} = require( './provider-adapter' );

const RUN_ID = `${ PROVIDER }-${ Date.now() }`;

async function getPost( requestUtils, postType, postId ) {
	return requestUtils.rest( {
		path: `/wp/v2/${ postType }/${ postId }`,
	} );
}

test.describe.serial( `Multilingual behavior matrix: ${ PROVIDER }`, () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await setupProvider( requestUtils );
		wpEval( 'flush_rewrite_rules( false );' );
	} );

	test.beforeEach( () => {
		resetMiscellaneousState();
	} );

	test( 'Clone Post keeps language without joining the source translation group', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const source = await requestUtils.createPost( {
			title: `Matrix clone source ${ RUN_ID }`,
			status: 'publish',
		} );
		const target = await requestUtils.createPost( {
			title: `Matrix clone translation ${ RUN_ID }`,
			status: 'publish',
		} );
		await linkTranslations( requestUtils, source.id, target.id );

		await admin.visitAdminPage( 'edit.php' );
		const sourceRow = page.locator( `#post-${ source.id }` );
		await sourceRow.hover();
		await sourceRow.locator( '.pwmisc_clone a' ).click();

		const copies = await requestUtils.rest( {
			path: '/wp/v2/posts',
			params: {
				search: `Copy of Matrix clone source ${ RUN_ID }`,
				status: 'draft',
				context: 'edit',
			},
		} );
		expect( copies ).toHaveLength( 1 );

		const state = await inspectPost( requestUtils, copies[ 0 ].id );
		expect( state.language ).toBe( 'en' );
		expect( Object.values( state.translations ) ).not.toContain(
			source.id
		);
		expect( Object.values( state.translations ) ).not.toContain(
			target.id
		);
	} );

	test( 'Custom 404 renders a linked translation and falls back to its source', async ( {
		page,
		requestUtils,
	} ) => {
		const source = await requestUtils.createPage( {
			title: 'Matrix 404 English',
			status: 'publish',
			content: '<p>English 404 matrix marker.</p>',
		} );
		const target = await requestUtils.createPage( {
			title: 'Matrix 404 German',
			status: 'publish',
			content: '<p>German 404 matrix marker.</p>',
		} );
		await linkTranslations( requestUtils, source.id, target.id );
		wpEval(
			`update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => ${ source.id } ), false );`
		);

		const response = await page.goto( '/de/matrix-missing-page/' );

		expect( response.status() ).toBe( 404 );
		await expect( page.locator( 'body' ) ).toContainText(
			'German 404 matrix marker.'
		);

		const fallback = await requestUtils.createPage( {
			title: 'Matrix 404 fallback source',
			status: 'publish',
			content: '<p>Source-only 404 matrix marker.</p>',
		} );
		await assignLanguage( requestUtils, fallback.id, 'en' );
		wpEval(
			`update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => ${ fallback.id } ), false );`
		);

		const fallbackResponse = await page.goto(
			'/de/matrix-missing-fallback/'
		);
		expect( fallbackResponse.status() ).toBe( 404 );
		await expect( page.locator( 'body' ) ).toContainText(
			'Source-only 404 matrix marker.'
		);
	} );

	test( 'Reusable Blocks filters and renders the current-language linked source', async ( {
		page,
		requestUtils,
	} ) => {
		const source = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pwmisc_reuse_block',
			data: {
				title: 'Matrix reusable English',
				status: 'publish',
				content: '<p>English reusable matrix marker.</p>',
			},
		} );
		const target = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pwmisc_reuse_block',
			data: {
				title: 'Matrix reusable German',
				status: 'publish',
				content: '<p>German reusable matrix marker.</p>',
			},
		} );
		await linkTranslations( requestUtils, source.id, target.id );

		const host = await requestUtils.createPost( {
			title: 'Matrix reusable host',
			status: 'publish',
			content: `<!-- wp:pwmisc/reusable-block {"ref":${ source.id }} /-->`,
		} );
		await assignLanguage( requestUtils, host.id, 'de' );

		const picker = await requestUtils.rest( {
			path: `/pwmisc/v1/reusable-blocks?post=${ host.id }`,
		} );
		expect( picker.map( ( item ) => item.id ) ).toContain( target.id );
		expect( picker.map( ( item ) => item.id ) ).not.toContain( source.id );

		const localizedHostUrl = await exactPostUrl(
			requestUtils,
			host.id,
			'de'
		);
		expect( localizedHostUrl ).toContain( '/de/' );
		const localizedHostResponse = await page.goto( localizedHostUrl );
		expect( localizedHostResponse.status(), localizedHostUrl ).toBe( 200 );
		await expect( page.locator( 'body' ) ).toContainText(
			'German reusable matrix marker.'
		);
	} );

	test( 'Popup filters linked records and translates specific-page targeting', async ( {
		page,
		requestUtils,
	} ) => {
		const landingSource = await requestUtils.createPost( {
			title: 'Matrix popup landing English',
			status: 'publish',
		} );
		const landingTarget = await requestUtils.createPost( {
			title: 'Matrix popup landing German',
			status: 'publish',
		} );
		await linkTranslations(
			requestUtils,
			landingSource.id,
			landingTarget.id
		);

		const popupData = ( title, content ) => ( {
			title,
			status: 'publish',
			content,
			meta: {
				_pwmisc_popup_triggers: [ 'time_delay' ],
				_pwmisc_popup_time_delay: 0,
				_pwmisc_popup_show_on: 'specific_pages',
				_pwmisc_popup_specific_pages: [ landingSource.id ],
				_pwmisc_popup_frequency: 'always',
			},
		} );
		const source = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pwmisc_popup',
			data: popupData(
				'Matrix popup English',
				'<p>English popup matrix marker.</p>'
			),
		} );
		const target = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pwmisc_popup',
			data: popupData(
				'Matrix popup German',
				'<p>German popup matrix marker.</p>'
			),
		} );
		await linkTranslations( requestUtils, source.id, target.id );

		const localizedLandingUrl = await exactPostUrl(
			requestUtils,
			landingTarget.id,
			'de'
		);

		await page.goto( localizedLandingUrl );
		await expect(
			page.locator( `.pwmisc-popup[data-popup-id="${ target.id }"]` )
		).toContainText( 'German popup matrix marker.' );
		await expect(
			page.locator( `.pwmisc-popup[data-popup-id="${ source.id }"]` )
		).toHaveCount( 0 );
	} );

	test( 'Translation URL resolves the exact linked translation', async ( {
		page,
		requestUtils,
	} ) => {
		const source = await requestUtils.createPost( {
			title: 'Matrix URL English',
			status: 'publish',
			content:
				'<a id="matrix-translation-link" href="//translation-url-de">Deutsch</a>' +
				'<a id="matrix-language-home-link" href="//translation-url-fr">Français</a>',
		} );
		const target = await requestUtils.createPost( {
			title: 'Matrix URL German',
			status: 'publish',
		} );
		await linkTranslations( requestUtils, source.id, target.id );
		const localizedSource = await getPost(
			requestUtils,
			'posts',
			source.id
		);
		const targetUrl = await exactPostUrl( requestUtils, target.id, 'de' );

		await page.goto( localizedSource.link );
		await expect(
			page.locator( '#matrix-translation-link' )
		).toHaveAttribute( 'href', targetUrl );
		await expect(
			page.locator( '#matrix-language-home-link' )
		).toHaveAttribute( 'href', /\/fr\/$/ );
	} );

	test( 'Tab Away writes and reads the provider-language option value', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		await writeTabAwayMessages( page, admin, requestUtils );
		const post = await requestUtils.createPost( {
			title: 'Matrix tab-away host',
			status: 'publish',
		} );
		await assignLanguage( requestUtils, post.id, 'de' );
		const localizedPostUrl = await exactPostUrl(
			requestUtils,
			post.id,
			'de'
		);

		await page.goto( localizedPostUrl );
		await page.evaluate( () => {
			Object.defineProperty( document, 'hidden', {
				value: true,
				configurable: true,
			} );
			document.dispatchEvent( new Event( 'visibilitychange' ) );
		} );
		await expect
			.poll( () => page.title() )
			.toContain( 'German tab-away matrix marker' );
	} );

	test( 'PressWOW integrated records project Custom 404, Reusable Blocks, Popup, and Translation URL', async ( {
		page,
		requestUtils,
	} ) => {
		test.skip(
			PROVIDER !== 'presswow-multilanguage',
			'Polylang has linked objects only; integrated one-record projection is N/A.'
		);

		for ( const postType of [
			'post',
			'page',
			'pwmisc_popup',
			'pwmisc_reuse_block',
		] ) {
			await setPostTypeMode( requestUtils, postType, 'integrated' );
		}

		const reusable = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pwmisc_reuse_block',
			data: {
				title: '[de]Integrierter Baustein[/de][en]Integrated reusable[/en]',
				status: 'publish',
				content:
					'[de]<p>German integrated reusable marker.</p>[/de]' +
					'[en]<p>English integrated reusable marker.</p>[/en]',
			},
		} );
		const host = await requestUtils.createPage( {
			title: '[de]Integrierte Seite[/de][en]Integrated page[/en]',
			slug: 'matrix-integrated-page',
			status: 'publish',
			content:
				`[de]<p>German integrated page marker.</p><!-- wp:pwmisc/reusable-block {"ref":${ reusable.id }} /--><a id="matrix-integrated-url" href="//translation-url-de">Deutsch</a>[/de]` +
				`[en]<p>English integrated page marker.</p><!-- wp:pwmisc/reusable-block {"ref":${ reusable.id }} /--><a id="matrix-integrated-url" href="//translation-url-de">Deutsch</a>[/en]`,
		} );
		const popup = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pwmisc_popup',
			data: {
				title: '[de]Integriertes Popup[/de][en]Integrated popup[/en]',
				status: 'publish',
				content:
					'[de]<p>German integrated popup marker.</p>[/de]' +
					'[en]<p>English integrated popup marker.</p>[/en]',
				meta: {
					_pwmisc_popup_triggers: [ 'time_delay' ],
					_pwmisc_popup_time_delay: 0,
					_pwmisc_popup_show_on: 'specific_pages',
					_pwmisc_popup_specific_pages: [ host.id ],
					_pwmisc_popup_frequency: 'always',
				},
			},
		} );
		wpEval(
			`update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => ${ host.id } ), false );`
		);

		const picker = await requestUtils.rest( {
			path: `/pwmisc/v1/reusable-blocks?post=${ host.id }`,
		} );
		expect( picker.map( ( item ) => item.id ) ).toContain( reusable.id );

		const exactUrl = await exactPostUrl( requestUtils, host.id, 'de' );
		await page.goto( exactUrl );
		await expect( page.locator( 'body' ) ).toContainText(
			'German integrated page marker.'
		);
		await expect( page.locator( 'body' ) ).toContainText(
			'German integrated reusable marker.'
		);
		await expect(
			page.locator( `.pwmisc-popup[data-popup-id="${ popup.id }"]` )
		).toContainText( 'German integrated popup marker.' );
		await expect(
			page.locator( '#matrix-integrated-url' )
		).toHaveAttribute( 'href', exactUrl );

		const response = await page.goto( '/de/matrix-integrated-missing/' );
		expect( response.status() ).toBe( 404 );
		await expect( page.locator( 'body' ) ).toContainText(
			'German integrated page marker.'
		);
	} );
} );
