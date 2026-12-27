<?php
/**
 * Tests for the SMTP relay feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\MicrosoftExchangeSmtpRelay;

use PHPMailer\PHPMailer\PHPMailer;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Email_Queue;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\PostTypes\Email_Log_Post_Type;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Relay_Mailer;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use WP_UnitTestCase;

final class SmtpRelayTest extends WP_UnitTestCase {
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
				'pwmisc_exchange_smtp_reply_to'   => 'reply@example.org',
				'pwmisc_exchange_smtp_host'       => 'smtp.example.org',
				'pwmisc_exchange_smtp_port'       => '2525',
			)
		);
	}

	public function test_email_log_post_type_stores_arrays_as_json_meta(): void {
		$post_id = $this->post_type->create_log(
			array(
				'subject' => 'Hello',
				'message' => 'Body',
				'to'      => array( 'Ada <ada@example.org>' ),
				'headers' => array( array( 'name' => 'x-test', 'value' => 'yes' ) ),
			)
		);

		self::assertGreaterThan( 0, $post_id );
		self::assertSame( array( 'Ada <ada@example.org>' ), $this->post_type->get_meta( $post_id, 'to', array() ) );
		self::assertSame( 1, $this->post_type->increment_attempts( $post_id ) );

		$this->post_type->update_status( $post_id, 'sent' );
		self::assertSame( 'sent', $this->post_type->get_meta( $post_id, 'status' ) );
		self::assertNotSame( '', $this->post_type->get_meta( $post_id, 'sent_at' ) );
	}

	public function test_relay_config_and_private_parsers_are_safe(): void {
		$mailer = new Relay_Mailer( $this->post_type );

		$config = $mailer->get_effective_config();

		self::assertSame( 'Example Site', $config['from_name'] );
		self::assertSame( 'wordpress@example.org', $config['from_email'] );
		self::assertSame( 'smtp.example.org', $config['smtp_host'] );
		self::assertSame( '2525', $config['smtp_port'] );

		self::assertSame(
			array( 'email' => 'reader@example.org', 'name' => 'Reader' ),
			$this->invoke_private( $mailer, 'parse_mailbox', array( '"Reader" <reader@example.org>' ) )
		);
		self::assertNull( $this->invoke_private( $mailer, 'parse_mailbox', array( 'not an email' ) ) );
		self::assertSame( 'mail.example.org', $this->invoke_private( $mailer, 'sanitize_host', array( 'https://Mail.Example.Org:587/path' ) ) );

		update_option(
			'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
			array(
				'pwmisc_exchange_smtp_from_email' => 'wordpress@example.org',
				'pwmisc_exchange_smtp_host'       => '',
				'pwmisc_exchange_smtp_port'       => '',
			)
		);
		$config = $mailer->get_effective_config();
		self::assertSame( '', $config['smtp_host'] );
		self::assertSame( '25', $config['smtp_port'] );

		update_option(
			'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
			array(
				'pwmisc_exchange_smtp_host' => 'smtp.example.org',
				'pwmisc_exchange_smtp_port' => '70000',
			)
		);
		self::assertSame( '25', $mailer->get_effective_config()['smtp_port'] );
	}

	public function test_queue_normalizes_wp_mail_arguments_and_phpmailer_messages(): void {
		$mailer = new Relay_Mailer( $this->post_type );
		$queue  = new Email_Queue( $this->post_type, $mailer, 'pwmisc_exchange_smtp_send_email' );

		$data = $this->invoke_private(
			$queue,
			'normalize_mail_data',
			array(
				array(
					'to'          => 'ada@example.org, grace@example.org',
					'subject'     => 'Subject',
					'message'     => 'Message',
					'headers'     => "Content-Type: text/html; charset=UTF-8\nCc: cc@example.org\nReply-To: reply@example.org\nX-Custom: value",
					'attachments' => "/tmp/a.txt\n/tmp/b.txt",
				),
			)
		);

		self::assertSame( array( 'ada@example.org', 'grace@example.org' ), $data['to'] );
		self::assertSame( array( 'cc@example.org' ), $data['cc'] );
		self::assertSame( 'text/html', $data['content_type'] );
		self::assertSame( 'UTF-8', $data['charset'] );
		self::assertSame( array( array( 'name' => 'x-custom', 'value' => 'value' ) ), $data['headers'] );

		$phpmailer = new PHPMailer();
		$phpmailer->addAddress( 'ada@example.org', 'Ada' );
		$phpmailer->addCC( 'cc@example.org' );
		$phpmailer->addCustomHeader( 'X-Test', 'yes' );
		$phpmailer->Subject = 'Queued';
		$phpmailer->Body    = 'Body';

		$post_id = $queue->queue_phpmailer( $phpmailer );

		self::assertIsInt( $post_id );
		self::assertSame( array( 'Ada <ada@example.org>' ), $this->post_type->get_meta( $post_id, 'to' ) );
		self::assertSame( array( 'reply@example.org' ), $this->post_type->get_meta( $post_id, 'reply_to' ) );
	}
}
