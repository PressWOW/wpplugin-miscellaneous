/**
 * SMTP Relay E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
	setFeatureSettings,
} = require( '../helpers' );

test.describe( 'SMTP Relay', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
	} );

	test( 'saves settings and shows the email log admin page', async ( {
		page,
		admin,
	} ) => {
		await setFeatureSettings(
			page,
			admin,
			'microsoft-exchange-smtp-relay',
			'SMTP Relay',
			async () => {
				await page
					.locator( '#pwmisc_exchange_smtp_from_name' )
					.fill( 'PressWOW E2E' );
				await page
					.locator( '#pwmisc_exchange_smtp_from_email' )
					.fill( 'no-reply@example.com' );
				await page
					.locator( '#pwmisc_exchange_smtp_reply_to' )
					.fill( 'reply@example.com' );
				await page
					.locator( '#pwmisc_exchange_smtp_host' )
					.fill( 'smtp.example.org' );
				await page
					.locator( '#pwmisc_exchange_smtp_port' )
					.fill( '2525' );
			}
		);

		await expect(
			page.locator( '#pwmisc_exchange_smtp_from_name' )
		).toHaveValue( 'PressWOW E2E' );
		await expect(
			page.locator( '#pwmisc_exchange_smtp_port' )
		).toHaveValue( '2525' );

		await admin.visitAdminPage(
			'tools.php?page=pwmisc-smtp-relay-email-log'
		);
		await expect(
			page.getByRole( 'heading', { name: 'SMTP Relay Email Log' } )
		).toBeVisible();
		await expect( page.locator( 'body' ) ).toContainText(
			'No email logs found yet.'
		);
	} );
} );
