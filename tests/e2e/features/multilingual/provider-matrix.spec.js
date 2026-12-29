/**
 * Real-provider multilingual behavior matrix against PressWOW Multi-Language.
 *
 * @package
 */

const {
	activateMiscellaneous,
	expect,
	resetMiscellaneousState,
	test,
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

test.describe.serial( `Multilingual behavior matrix: ${ PROVIDER }`, () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		await resetMiscellaneousState( requestUtils );
		await setupProvider( requestUtils );
		await resetMiscellaneousState( requestUtils, {
			flush_rewrite_rules: true,
		} );
	} );

	test.beforeEach( async ( { requestUtils } ) => {
		await resetMiscellaneousState( requestUtils, {
			delete_post_types: [ 'post', 'page', 'pwmisc_reuse_block' ],
		} );
		for ( const postType of [
			'post',
			'page',
			'pwmisc_popup',
			'pwmisc_reuse_block',
		] ) {
			await setPostTypeMode( requestUtils, postType, 'linked' );
		}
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
		await expect( page.locator( '.notice-success' ) ).toBeVisible();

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
		await resetMiscellaneousState( requestUtils, {
			preserve_posts: true,
			options: {
				pwmisc_feature_custom_404_page_settings: {
					pwmisc_custom_404_page_id: source.id,
				},
			},
		} );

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
		await resetMiscellaneousState( requestUtils, {
			preserve_posts: true,
			options: {
				pwmisc_feature_custom_404_page_settings: {
					pwmisc_custom_404_page_id: fallback.id,
				},
			},
		} );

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
				_pwmisc_popup_frequency: 'every_visit',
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

	test( 'Tab Away writes and reads the provider-language option value', async ( {
		page,
		requestUtils,
	} ) => {
		await writeTabAwayMessages( requestUtils );
		const enPost = await requestUtils.createPost( {
			title: 'Matrix tab-away host EN',
			status: 'publish',
		} );
		const dePost = await requestUtils.createPost( {
			title: 'Matrix tab-away host DE',
			status: 'publish',
		} );
		await linkTranslations( requestUtils, enPost.id, dePost.id );

		const triggerTabAway = async ( url ) => {
			await page.goto( url );
			await page.evaluate( () => {
				Object.defineProperty( document, 'hidden', {
					value: true,
					configurable: true,
				} );
				document.dispatchEvent( new Event( 'visibilitychange' ) );
			} );
		};

		await triggerTabAway(
			await exactPostUrl( requestUtils, dePost.id, 'de' )
		);
		await expect
			.poll( () => page.title() )
			.toContain( 'German tab-away matrix marker' );

		await triggerTabAway(
			await exactPostUrl( requestUtils, enPost.id, 'en' )
		);
		await expect
			.poll( () => page.title() )
			.toContain( 'English tab-away matrix marker' );
	} );

	test( 'PressWOW integrated records project Custom 404, Reusable Blocks, and Popup', async ( {
		page,
		requestUtils,
	} ) => {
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
				`[de]<p>German integrated page marker.</p><!-- wp:pwmisc/reusable-block {"ref":${ reusable.id }} /-->[/de]` +
				`[en]<p>English integrated page marker.</p><!-- wp:pwmisc/reusable-block {"ref":${ reusable.id }} /-->[/en]`,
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
					_pwmisc_popup_frequency: 'every_visit',
				},
			},
		} );
		await resetMiscellaneousState( requestUtils, {
			preserve_posts: true,
			options: {
				pwmisc_feature_custom_404_page_settings: {
					pwmisc_custom_404_page_id: host.id,
				},
			},
		} );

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

		const response = await page.goto( '/de/matrix-integrated-missing/' );
		expect( response.status() ).toBe( 404 );
		await expect( page.locator( 'body' ) ).toContainText(
			'German integrated page marker.'
		);
	} );
} );
