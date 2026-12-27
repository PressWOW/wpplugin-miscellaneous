/**
 * Shared helpers for PressWOW Miscellaneous E2E tests.
 *
 * @package
 */

const crypto = require( 'crypto' );
const path = require( 'path' );
const { execFileSync } = require( 'child_process' );
const { expect } = require( '@wordpress/e2e-test-utils-playwright' );

const PLUGIN_ROOT = path.resolve( __dirname, '../../..' );
const WP_ENV_CONFIG = process.env.WP_ENV_CONFIG || '.wp-env.test.json';

const ACTIVE_FEATURES = [
	'admin-overflow-menu',
	'auto-updates',
	'clean-admin',
	'clone-post',
	'custom-404-page',
	'depublication',
	'group-alignment',
	'hide-title-prefixes',
	'latest-youtube-video',
	'microsoft-exchange-smtp-relay',
	'page-ordering',
	'polylang-enhancements',
	'popup',
	'reusable-blocks',
	'svg-upload',
	'tab-away-message',
	'toc-exclude',
];

const SVG_FIXTURE = path.resolve(
	__dirname,
	'../../fixtures/pwmisc-e2e-safe.svg'
);

async function activateMiscellaneous( requestUtils ) {
	await requestUtils.activatePlugin( 'presswow-miscellaneous' );
	await requestUtils.activateTheme( 'twentytwentyfive' );
}

function runWpCli( args ) {
	return execFileSync(
		'npm',
		[
			'run',
			'wp-env',
			'--',
			`--config=${ WP_ENV_CONFIG }`,
			'run',
			'cli',
			'wp',
			...args,
		],
		{
			cwd: PLUGIN_ROOT,
			encoding: 'utf8',
			stdio: [ 'ignore', 'pipe', 'pipe' ],
		}
	);
}

function wpEval( code ) {
	return runWpCli( [ 'eval', code ] );
}

function resetMiscellaneousState() {
	const code = `
update_option( 'pwmisc_active_features', ${ JSON.stringify(
		ACTIVE_FEATURES
	) } );
update_option( 'pwmisc_feature_admin_overflow_menu_settings', array( 'pwmisc_admin_overflow_menu_items' => array() ), false );
update_option( 'pwmisc_feature_custom_404_page_settings', array( 'pwmisc_custom_404_page_id' => 0 ), false );
update_option( 'pwmisc_feature_auto_updates_settings', array( 'pwmisc_auto_updates_daily_time' => '03:00', 'pwmisc_auto_updates_core_major_delay' => 1, 'pwmisc_auto_updates_core_minor_delay' => 0, 'pwmisc_auto_updates_plugin_delay' => 0, 'pwmisc_auto_updates_theme_delay' => 0, 'pwmisc_auto_updates_translation_delay' => 0, 'pwmisc_auto_updates_excluded_plugins' => array(), 'pwmisc_auto_updates_excluded_themes' => array() ), false );
update_option( 'pwmisc_feature_microsoft_exchange_smtp_relay_settings', array( 'pwmisc_exchange_smtp_from_name' => '', 'pwmisc_exchange_smtp_from_email' => '', 'pwmisc_exchange_smtp_reply_to' => '', 'pwmisc_exchange_smtp_host' => '', 'pwmisc_exchange_smtp_port' => 25 ), false );
foreach ( array( 'pwmisc_popup', 'pwmisc_email_log' ) as $post_type ) {
	$ids = get_posts( array( 'post_type' => $post_type, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}
}
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_pwmisc_yt_latest_%' OR option_name LIKE '_transient_timeout_pwmisc_yt_latest_%'" );
`;

	wpEval( code );
}

async function openFeatureSettings( page, admin, slug, label ) {
	await admin.visitAdminPage( 'tools.php' );
	const row = page.locator( `#pwmisc-feature-${ slug }` );
	await expectRowActive( row, label );
	const settingsLink = row.getByRole( 'link', { name: 'Settings' } );

	if ( await settingsLink.isVisible().catch( () => false ) ) {
		await settingsLink.click();
	}

	await page.locator( '.pwmisc-settings-row' ).waitFor();
}

async function expectRowActive( row, label ) {
	await expect( row ).toContainText( label );
	await expect(
		row.getByRole( 'link', { name: 'Deactivate' } )
	).toBeVisible();
}

async function setFeatureSettings( page, admin, slug, label, fillSettings ) {
	await openFeatureSettings( page, admin, slug, label );
	await fillSettings();
	await page.getByRole( 'button', { name: 'Save Settings' } ).click();
	await expect( page ).toHaveURL( /pwmisc_saved=1/ );
}

async function createPrivateBrowserPage( browser, baseURL ) {
	const context = await browser.newContext( {
		baseURL,
		storageState: { cookies: [], origins: [] },
	} );
	const page = await context.newPage();

	return { context, page };
}

async function uploadSvgFixture( requestUtils ) {
	return requestUtils.uploadMedia( SVG_FIXTURE );
}

function setLatestYoutubeTransient( channelId, videoId ) {
	const hash = crypto.createHash( 'md5' ).update( channelId ).digest( 'hex' );
	runWpCli( [
		'transient',
		'set',
		`pwmisc_yt_latest_${ hash }`,
		videoId,
		'900',
	] );

	return hash;
}

module.exports = {
	SVG_FIXTURE,
	activateMiscellaneous,
	createPrivateBrowserPage,
	openFeatureSettings,
	resetMiscellaneousState,
	runWpCli,
	setFeatureSettings,
	setLatestYoutubeTransient,
	uploadSvgFixture,
	wpEval,
};
