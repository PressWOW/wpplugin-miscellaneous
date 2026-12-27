<?php
/**
 * SMTP relay feature integration coverage.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\MicrosoftExchangeSmtpRelay;

use PHPMailer\PHPMailer\PHPMailer;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Admin_Email_Log_Page;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Feature;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\PostTypes\Email_Log_Post_Type;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Queue_PHPMailer;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Relay_Mailer;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use WP_UnitTestCase;

final class SmtpRelayAdminAndFeatureTest extends WP_UnitTestCase {
	use Invokes_Private_Methods;

	private Email_Log_Post_Type $post_type;

	protected function setUp(): void {
		parent::setUp();
		$this->post_type = new Email_Log_Post_Type( 14 );
		$this->post_type->register();
		update_option(
			'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
			array(
				'pwmisc_exchange_smtp_from_name'  => 'Example Site',
				'pwmisc_exchange_smtp_from_email' => 'wordpress@example.org',
				'pwmisc_exchange_smtp_reply_to'   => '',
				'pwmisc_exchange_smtp_host'       => 'smtp.example.org',
			)
		);
	}

	public function test_feature_registers_crons_and_replaces_phpmailer(): void {
		$feature = new Feature();
		$feature->register_hooks();
		$feature->register_admin_hooks();
		$feature->ensure_cleanup_cron();

		self::assertNotFalse( wp_next_scheduled( Feature::CLEANUP_CRON_HOOK ) );
		self::assertGreaterThan( 0, has_action( Feature::CRON_HOOK ) );

		$phpmailer = new PHPMailer();
		$phpmailer->addAddress( 'ada@example.org', 'Ada' );
		$phpmailer->Subject = 'Subject';
		$phpmailer->Body    = 'Body';

		$feature->replace_phpmailer( $phpmailer );

		self::assertInstanceOf( Queue_PHPMailer::class, $phpmailer );
		self::assertSame( array( array( 'ada@example.org', 'Ada' ) ), $phpmailer->getToAddresses() );

		$feature->handle_deactivation( array( Feature::FEATURE_SLUG ), array() );
		self::assertFalse( wp_next_scheduled( Feature::CLEANUP_CRON_HOOK ) );

		// Non-array hook arguments must be ignored safely.
		$feature->handle_deactivation( false, 'not-an-array' );
	}

	public function test_queue_phpmailer_copies_and_queues_messages(): void {
		$mailer = new Relay_Mailer( $this->post_type );
		$queue  = new \PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Email_Queue( $this->post_type, $mailer, Feature::CRON_HOOK );

		$source = new PHPMailer();
		$source->addAddress( 'ada@example.org', 'Ada' );
		$source->addCC( 'cc@example.org' );
		$source->addReplyTo( 'reply@example.org', 'Reply' );
		$source->addCustomHeader( 'X-Test', 'yes' );
		$source->addStringAttachment( 'file-body', 'file.txt' );
		$source->Subject = 'Queued subject';
		$source->Body    = 'Queued body';

		$queued = new Queue_PHPMailer( $queue );
		$queued->copy_from( $source );

		self::assertTrue( $queued->send() );

		$logs = get_posts(
			array(
				'post_type'      => Email_Log_Post_Type::POST_TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 1,
			)
		);

		self::assertCount( 1, $logs );
		self::assertSame( 'Queued subject', $logs[0]->post_title );
	}

	public function test_admin_email_log_page_renders_list_and_detail_views(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$post_id = $this->post_type->create_log(
			array(
				'subject'    => 'Logged mail',
				'message'    => 'Body',
				'status'     => 'queued',
				'to'         => array( 'ada@example.org' ),
				'from_name'  => 'Example Site',
				'from_email' => 'wordpress@example.org',
				'reply_to'   => array( 'reply@example.org' ),
				'smtp_host'  => 'smtp.example.org',
			)
		);

		$page = new Admin_Email_Log_Page( $this->post_type );
		$page->register_menu_page();

		ob_start();
		$page->render_page();
		$list_html = (string) ob_get_clean();
		self::assertStringContainsString( 'Logged mail', $list_html );
		self::assertStringContainsString( 'ada@example.org', $list_html );

		$_GET['email_log_id'] = (string) $post_id;
		$_GET['_wpnonce']    = wp_create_nonce( 'pwmisc_view_email_log_' . $post_id );

		ob_start();
		$page->render_page();
		$detail_html = (string) ob_get_clean();
		self::assertStringContainsString( 'Email Body', $detail_html );
		self::assertStringContainsString( 'Body', $detail_html );
	}
}
