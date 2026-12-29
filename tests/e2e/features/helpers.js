/**
 * Shared helpers and error-guarded Playwright test fixture for PressWOW Miscellaneous E2E tests.
 *
 * @package
 */

const crypto = require( 'crypto' );
const path = require( 'path' );
const {
	test: baseTest,
	expect,
} = require( '@wordpress/e2e-test-utils-playwright' );

const SVG_FIXTURE = path.resolve(
	__dirname,
	'../../fixtures/pwmisc-e2e-safe.svg'
);
const SVG_XSS_FIXTURE = path.resolve(
	__dirname,
	'../../fixtures/pwmisc-e2e-xss.svg'
);
const SVG_INVALID_FIXTURE = path.resolve(
	__dirname,
	'../../fixtures/pwmisc-e2e-invalid.svg'
);

const test = baseTest.extend( {
	page: async ( { page }, provide ) => {
		const browserErrors = [];

		page.on( 'pageerror', ( error ) => {
			browserErrors.push( `pageerror: ${ error.message }` );
		} );
		page.on( 'requestfailed', ( request ) => {
			const errorText = request.failure()?.errorText || '';
			if ( errorText.includes( 'ERR_ABORTED' ) ) {
				return;
			}
			if ( request.url().includes( '/presswow-' ) ) {
				browserErrors.push(
					`requestfailed: ${ request.url() } (${ errorText })`
				);
			}
		} );
		page.on( 'response', ( response ) => {
			const url = response.url();
			if (
				( url.includes( '/presswow-' ) ||
					url.includes( '/wp-json/pwmisc/v1/' ) ||
					url.includes( '/wp-json/pwmlang/v1/' ) ) &&
				response.status() >= 400
			) {
				browserErrors.push( `http ${ response.status() }: ${ url }` );
			}
		} );

		await provide( page );

		expect( browserErrors ).toEqual( [] );
	},
} );

async function activateMiscellaneous( requestUtils ) {
	await requestUtils.activatePlugin( 'presswow-miscellaneous' );
	await requestUtils.activateTheme( 'twentytwentyfive' );
}

async function resetMiscellaneousState( requestUtils, data = {} ) {
	return requestUtils.rest( {
		method: 'POST',
		path: '/pwmisc-test/v1/reset',
		data,
	} );
}

async function openFeatureSettings( page, admin, slug, label ) {
	await admin.visitAdminPage( 'tools.php' );
	const row = page.locator( `#pwmisc-feature-${ slug }` );
	await expect( row ).toContainText( label );
	await expect(
		row.getByRole( 'link', { name: 'Deactivate' } )
	).toBeVisible();
	const settingsLink = row.getByRole( 'link', { name: 'Settings' } );

	if ( await settingsLink.isVisible().catch( () => false ) ) {
		await settingsLink.click();
	}

	await page.locator( '.pwmisc-settings-row' ).waitFor();
}

async function setFeatureSettings( page, admin, slug, label, fillSettings ) {
	await openFeatureSettings( page, admin, slug, label );
	await fillSettings();
	await page.getByRole( 'button', { name: 'Save Settings' } ).click();
	await expect( page ).toHaveURL( /pwmisc_saved=1/ );
}

async function savePost( page ) {
	await page.evaluate( async () => {
		await window.wp.data.dispatch( 'core/editor' ).savePost();
	} );
	await page.waitForFunction(
		() =>
			! window.wp.data.select( 'core/editor' ).isSavingPost() &&
			! window.wp.data.select( 'core/editor' ).isEditedPostDirty()
	);
}

function youtubeTransientKey( channelId ) {
	const hash = crypto.createHash( 'md5' ).update( channelId ).digest( 'hex' );
	return `pwmisc_yt_latest_${ hash }`;
}

module.exports = {
	SVG_FIXTURE,
	SVG_INVALID_FIXTURE,
	SVG_XSS_FIXTURE,
	activateMiscellaneous,
	expect,
	openFeatureSettings,
	resetMiscellaneousState,
	savePost,
	setFeatureSettings,
	test,
	youtubeTransientKey,
};
