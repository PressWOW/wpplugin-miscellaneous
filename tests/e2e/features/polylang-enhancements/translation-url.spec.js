/**
 * Polylang Enhancements — [translation-url] shortcode E2E tests.
 *
 * Exercises the shortcode end to end against a real Polylang install: the
 * frontend link must resolve to the current post's translation, and fall back
 * to the language home when no translation exists.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
} = require( '../helpers' );

const POLYLANG_PLUGIN = 'polylang/polylang.php';

async function setPolylang( requestUtils, action ) {
	return requestUtils.rest( {
		method: 'POST',
		path: `/pwmisc-test/v1/plugins/${ action }`,
		data: { plugin: POLYLANG_PLUGIN },
	} );
}

test.describe.serial( 'Polylang Enhancements: translation-url', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await setPolylang( requestUtils, 'activate' );

		await requestUtils.rest( {
			method: 'POST',
			path: '/pwmisc-test/v1/polylang/languages',
			data: {
				languages: [
					// flag_code must be a valid Polylang country flag (en uses us).
					{
						slug: 'en',
						locale: 'en_US',
						name: 'English',
						flag_code: 'us',
					},
					{
						slug: 'de',
						locale: 'de_DE',
						name: 'Deutsch',
						flag_code: 'de',
					},
					{
						slug: 'fr',
						locale: 'fr_FR',
						name: 'Français',
						flag_code: 'fr',
					},
				],
			},
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		await setPolylang( requestUtils, 'deactivate' );
	} );

	test( 'resolves to the translation URL and falls back to the language home', async ( {
		page,
		requestUtils,
	} ) => {
		const english = await requestUtils.createPost( {
			title: 'PressWOW Translation Source',
			status: 'publish',
			content:
				'<p><a id="pw-de-link" href="[translation-url de]">DE</a></p>' +
				'<p><a id="pw-fr-link" href="[translation-url fr]">FR</a></p>',
		} );

		const german = await requestUtils.createPost( {
			title: 'PressWOW Übersetzung Ziel',
			status: 'publish',
			content: '<p>Deutscher Inhalt.</p>',
		} );

		// Tie the two posts together as an en/de translation pair. There is no
		// French translation on purpose, to exercise the language-home fallback.
		await requestUtils.rest( {
			method: 'POST',
			path: '/pwmisc-test/v1/polylang/translations',
			data: { translations: { en: english.id, de: german.id } },
		} );

		// Re-fetch the permalinks after Polylang has assigned languages.
		const englishFresh = await requestUtils.rest( {
			path: `/wp/v2/posts/${ english.id }`,
		} );
		const germanFresh = await requestUtils.rest( {
			path: `/wp/v2/posts/${ german.id }`,
		} );

		await page.goto( englishFresh.link );

		// The German link resolves to the German post's permalink.
		const deHref = await page
			.locator( '#pw-de-link' )
			.getAttribute( 'href' );
		expect( deHref ).toBe( germanFresh.link );
		// Guard against the "plain ?page_id=N in the current language" failure
		// mode independently of germanFresh.link: a correct translation link is
		// a pretty permalink, never the plain query-string form.
		expect( deHref ).not.toContain( '?page_id=' );
		expect( deHref ).not.toContain( '?p=' );

		// The French link has no translation, so it falls back to the French
		// language home — not the current English page.
		const frHref = await page
			.locator( '#pw-fr-link' )
			.getAttribute( 'href' );
		expect( frHref ).not.toBe( englishFresh.link );
		expect( frHref ).toContain( 'fr' );
	} );

	test( 'an unpublished page translation falls back to the language home, not its plain ?page_id link', async ( {
		page,
		requestUtils,
	} ) => {
		// Reproduces the production bug: a *page* translation that is still a
		// draft has no pretty permalink, so get_permalink() returns the plain
		// "?page_id=N" form. Polylang then prefixes that with the *current*
		// request language, producing "/en/?page_id=N" while viewing the
		// English page. The shortcode must instead fall back to the German
		// language home.
		const english = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'PressWOW Draft Translation Source',
				status: 'publish',
				content:
					'<p><a id="pw-draft-de-link" href="[translation-url de]">DE</a></p>',
			},
		} );

		// The German translation exists but is NOT published.
		const germanDraft = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'PressWOW Entwurf Ziel',
				status: 'draft',
				content: '<p>Deutscher Entwurf.</p>',
			},
		} );

		await requestUtils.rest( {
			method: 'POST',
			path: '/pwmisc-test/v1/polylang/translations',
			data: { translations: { en: english.id, de: germanDraft.id } },
		} );

		const englishFresh = await requestUtils.rest( {
			path: `/wp/v2/pages/${ english.id }`,
		} );

		await page.goto( englishFresh.link );

		const deHref = await page
			.locator( '#pw-draft-de-link' )
			.getAttribute( 'href' );

		// Must be the German language home — never the draft's plain permalink
		// and never the current (English) page.
		expect( deHref ).not.toContain( '?page_id=' );
		expect( deHref ).not.toBe( englishFresh.link );
		expect( deHref ).toContain( '/de/' );
	} );

	test( 'the //translation-url-XX content token resolves on the front end', async ( {
		page,
		requestUtils,
	} ) => {
		// The token is the link-field-friendly alternative to the shortcode: a
		// protocol-relative pseudo-URL the Gutenberg link UI accepts verbatim,
		// resolved by the the_content filter on front-end render.
		const english = await requestUtils.createPost( {
			title: 'PressWOW Token Source',
			status: 'publish',
			content:
				'<p><a id="pw-token-de" href="//translation-url-de">DE</a></p>' +
				'<p><a id="pw-token-fr" href="//translation-url-fr">FR</a></p>',
		} );

		const german = await requestUtils.createPost( {
			title: 'PressWOW Token Ziel',
			status: 'publish',
			content: '<p>Deutscher Inhalt.</p>',
		} );

		await requestUtils.rest( {
			method: 'POST',
			path: '/pwmisc-test/v1/polylang/translations',
			data: { translations: { en: english.id, de: german.id } },
		} );

		const englishFresh = await requestUtils.rest( {
			path: `/wp/v2/posts/${ english.id }`,
		} );
		const germanFresh = await requestUtils.rest( {
			path: `/wp/v2/posts/${ german.id }`,
		} );

		await page.goto( englishFresh.link );

		// The token resolved to the German translation's real permalink.
		const deHref = await page
			.locator( '#pw-token-de' )
			.getAttribute( 'href' );
		expect( deHref ).toBe( germanFresh.link );
		expect( deHref ).not.toContain( 'translation-url' );

		// No French translation: the token falls back to the French language
		// home, never the literal token and never the current page.
		const frHref = await page
			.locator( '#pw-token-fr' )
			.getAttribute( 'href' );
		expect( frHref ).not.toContain( 'translation-url' );
		expect( frHref ).not.toBe( englishFresh.link );
		expect( frHref ).toContain( 'fr' );
	} );
} );
