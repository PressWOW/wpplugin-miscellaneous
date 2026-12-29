/**
 * SMTP Relay E2E tests.
 *
 * @package
 */

const {
	activateMiscellaneous,
	expect,
	resetMiscellaneousState,
	setFeatureSettings,
	test,
} = require( '../helpers' );

test.describe( 'SMTP Relay', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		await resetMiscellaneousState( requestUtils );
	} );

	test( 'saves settings, queues a real wp_mail message, and renders its log detail view', async ( {
		page,
		admin,
		requestUtils,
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

		// Trigger a real wp_mail() through the live phpmailer_init -> Queue_PHPMailer pipeline.
		const mailResponse = await requestUtils.rest( {
			method: 'POST',
			path: '/pwmisc-test/v1/smtp/send-test-mail',
			data: {
				to: 'recipient@example.org',
				subject: 'PressWOW E2E Queued Mail',
				message: 'Unique queued email body marker 94821.',
			},
		} );
		expect( mailResponse ).toEqual( { sent: true, error: '' } );

		await admin.visitAdminPage(
			'tools.php?page=pwmisc-smtp-relay-email-log'
		);
		await expect(
			page.getByRole( 'heading', { name: 'SMTP Relay Email Log' } )
		).toBeVisible();

		const row = page
			.locator( 'table.wp-list-table tbody tr' )
			.filter( { hasText: 'PressWOW E2E Queued Mail' } );
		await expect( row ).toContainText( 'recipient@example.org' );
		await expect( row ).toContainText( /queued/i );

		// Open the nonce-protected detail view and verify metadata, settings, and body render.
		await row.locator( 'a[href*="email_log_id="]' ).first().click();
		await expect( page ).toHaveURL( /email_log_id=\d+/ );
		const body = page.locator( 'body' );
		await expect( body ).toContainText( 'PressWOW E2E Queued Mail' );
		await expect( body ).toContainText( 'recipient@example.org' );
		await expect( body ).toContainText( 'no-reply@example.com' );
		await expect( body ).toContainText( 'smtp.example.org' );
		await expect( page.locator( 'textarea' ) ).toHaveValue(
			/Unique queued email body marker 94821\./
		);
	} );
} );
