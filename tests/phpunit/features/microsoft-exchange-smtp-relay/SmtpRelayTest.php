<?php
/**
 * Integration tests for the SMTP Relay feature (queue, delivery, logs, and admin view).
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\MicrosoftExchangeSmtpRelay;

use PHPMailer\PHPMailer\Exception as PHPMailer_Exception;
use PHPMailer\PHPMailer\PHPMailer;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Admin_Email_Log_Page;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Email_Queue;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Feature;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\PostTypes\Email_Log_Post_Type;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Queue_PHPMailer;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Relay_Mailer;
use WP_UnitTestCase;

final class SmtpRelayTest extends WP_UnitTestCase {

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
				'pwmisc_exchange_smtp_port'       => '2525',
			)
		);
	}

	protected function tearDown(): void {
		$_GET = array();
		parent::tearDown();
	}

	private function create_recording_mailer(): Relay_Mailer {
		return new class( $this->post_type ) extends Relay_Mailer {
			public ?PHPMailer $last_mailer = null;

			protected function create_phpmailer(): PHPMailer {
				if ( ! class_exists( '\WP_PHPMailer' ) ) {
					require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
					require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
					require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
					require_once ABSPATH . WPINC . '/class-wp-phpmailer.php';
				}

				$this->last_mailer = new class( true ) extends \WP_PHPMailer {
					public bool $sent = false;

					public function send(): bool {
						$this->sent = true;
						return true;
					}
				};
				$this->last_mailer::$validator = static fn( string $email ): bool => (bool) is_email( $email );

				return $this->last_mailer;
			}
		};
	}

	public function test_feature_hooks_phpmailer_replacement_deactivation_and_config_sanitization(): void {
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

		$feature->handle_deactivation( 'other-feature' );
		self::assertNotFalse( wp_next_scheduled( Feature::CLEANUP_CRON_HOOK ) );
		$feature->handle_deactivation( false );
		self::assertNotFalse( wp_next_scheduled( Feature::CLEANUP_CRON_HOOK ) );
		$feature->handle_deactivation( Feature::FEATURE_SLUG );
		self::assertFalse( wp_next_scheduled( Feature::CLEANUP_CRON_HOOK ) );

		$mailer = new Relay_Mailer( $this->post_type );
		update_option(
			'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
			array(
				'pwmisc_exchange_smtp_from_name'  => 'Example Site',
				'pwmisc_exchange_smtp_from_email' => 'wordpress@example.org',
				'pwmisc_exchange_smtp_host'       => 'https://Mail.Example.Org:587/path',
				'pwmisc_exchange_smtp_port'       => '70000',
			)
		);
		$config = $mailer->get_effective_config();
		self::assertSame( 'mail.example.org', $config['smtp_host'] );
		self::assertSame( '25', $config['smtp_port'] );
	}

	public function test_send_log_validates_log_sender_host_and_recipients(): void {
		$mailer = new Relay_Mailer( $this->post_type );

		self::assertFalse( $mailer->send_log( 999999 )['success'] );

		update_option(
			'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
			array( 'pwmisc_exchange_smtp_from_email' => 'not-an-email', 'pwmisc_exchange_smtp_host' => 'smtp.example.org' )
		);
		$post_id = $this->post_type->create_log( array( 'subject' => 'Bad sender', 'message' => 'Body', 'to' => array( 'ada@example.org' ) ) );
		self::assertStringContainsString( 'From email address is invalid', $mailer->send_log( $post_id )['error'] );

		update_option(
			'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
			array( 'pwmisc_exchange_smtp_from_email' => 'wordpress@example.org', 'pwmisc_exchange_smtp_host' => '://' )
		);
		self::assertStringContainsString( 'SMTP host is not configured', $mailer->send_log( $post_id )['error'] );

		update_option(
			'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
			array( 'pwmisc_exchange_smtp_from_email' => 'wordpress@example.org', 'pwmisc_exchange_smtp_host' => 'smtp.example.org' )
		);
		$no_to_id = $this->post_type->create_log( array( 'subject' => 'No recipients', 'message' => 'Body', 'to' => array( 'not an address' ) ) );
		self::assertStringContainsString( 'no valid recipients', $mailer->send_log( $no_to_id )['error'] );
	}

	public function test_send_log_configures_starttls_transport_headers_reply_to_and_attachments(): void {
		update_option(
			'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
			array(
				'pwmisc_exchange_smtp_from_name'  => 'Example Site',
				'pwmisc_exchange_smtp_from_email' => 'wordpress@example.org',
				'pwmisc_exchange_smtp_reply_to'   => 'configured-reply@example.org',
				'pwmisc_exchange_smtp_host'       => 'smtp.example.org',
				'pwmisc_exchange_smtp_port'       => '2525',
			)
		);

		$tmp_file = wp_tempnam( 'pwmisc-attachment.txt' );
		file_put_contents( $tmp_file, 'attachment body' );

		try {
			$post_id = $this->post_type->create_log(
				array(
					'subject'      => 'Configured message',
					'message'      => '<strong>Body</strong>',
					'to'           => array( '"Ada" <ada@example.org>', 'bad address' ),
					'cc'           => array( 'cc@example.org' ),
					'bcc'          => array( 'bcc@example.org' ),
					'reply_to'     => array( 'message-reply@example.org' ),
					'content_type' => 'text/html',
					'charset'      => 'UTF-8',
					'headers'      => array(
						array( 'name' => 'x-test', 'value' => 'yes' ),
						array( 'name' => 'mime-version', 'value' => 'skip' ),
						'not-a-header',
					),
					'attachments'  => array(
						array( 'path' => 'string body', 'name' => 'body.txt', 'type' => 'text/plain', 'is_string_attachment' => true ),
						array( 'path' => $tmp_file, 'name' => 'file.txt' ),
						'/missing/file.txt',
					),
					'embeds'       => array(
						array( 'path' => '<svg></svg>', 'cid' => 'logo', 'name' => 'logo.svg', 'type' => 'image/svg+xml', 'is_string_attachment' => true ),
						array( 'path' => $tmp_file, 'cid' => 'file-logo', 'name' => 'logo.txt', 'type' => 'text/plain', 'is_string_attachment' => false ),
					),
				)
			);

			$mailer = $this->create_recording_mailer();
			$result = $mailer->send_log( $post_id );

			self::assertTrue( $result['success'] );
			$sent = $mailer->last_mailer;
			self::assertNotNull( $sent );
			self::assertSame( 'smtp', $sent->Mailer );
			self::assertSame( 'smtp.example.org', $sent->Host );
			self::assertSame( 2525, $sent->Port );
			self::assertFalse( $sent->SMTPAuth );
			self::assertTrue( $sent->SMTPAutoTLS );
			self::assertSame( 'Configured message', $sent->Subject );
			self::assertSame( 'text/html', $sent->ContentType );
			self::assertSame( array( array( 'ada@example.org', 'Ada' ) ), $sent->getToAddresses() );
			self::assertSame( array( array( 'configured-reply@example.org', '' ) ), array_values( $sent->getReplyToAddresses() ) );
			self::assertCount( 1, $sent->getCustomHeaders() );
			self::assertCount( 4, $sent->getAttachments() );

			// Without configured reply-to, falls back to message reply-to.
			update_option(
				'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
				array(
					'pwmisc_exchange_smtp_from_name'  => 'Example Site',
					'pwmisc_exchange_smtp_from_email' => 'wordpress@example.org',
					'pwmisc_exchange_smtp_reply_to'   => '',
					'pwmisc_exchange_smtp_host'       => 'smtp.example.org',
					'pwmisc_exchange_smtp_port'       => '2525',
				)
			);
			$mailer->send_log( $post_id );
			self::assertSame( array( array( 'message-reply@example.org', '' ) ), array_values( $mailer->last_mailer->getReplyToAddresses() ) );
		} finally {
			if ( file_exists( $tmp_file ) ) {
				unlink( $tmp_file );
			}
		}
	}

	public function test_binary_string_attachments_and_embeds_round_trip_intact_through_queue_and_send(): void {
		$binary_attachment = "\x89PNG\r\n\x1a\n\x00\xff\xfe\\u00fc\x01\x02";
		$binary_embed      = "\x00\x01GIF89a\xff\x00\\";

		$mailer = $this->create_recording_mailer();
		$queue  = new Email_Queue( $this->post_type, $mailer, Feature::CRON_HOOK );

		$source = new PHPMailer();
		$source->addAddress( 'ada@example.org', 'Ada' );
		$source->addCC( 'cc@example.org' );
		$source->addBCC( 'bcc@example.org' );
		$source->addReplyTo( 'reply@example.org', 'Reply' );
		$source->addCustomHeader( 'X-Test', 'yes' );
		$source->Subject = 'Binary test';
		$source->Body    = 'HTML body';
		$source->AltBody = 'Alt body';
		$source->addStringAttachment( $binary_attachment, 'chart.png', 'base64', 'image/png' );
		$source->addStringEmbeddedImage( $binary_embed, 'cid-1', 'pixel.gif', 'base64', 'image/gif' );

		$queued = new Queue_PHPMailer( $queue );
		$queued->copy_from( $source );
		self::assertTrue( $queued->send() );

		$logs = get_posts( array( 'post_type' => Email_Log_Post_Type::POST_TYPE, 'post_status' => 'private', 'posts_per_page' => 1 ) );
		self::assertCount( 1, $logs );

		$result = $mailer->send_log( $logs[0]->ID );
		self::assertTrue( $result['success'] );

		$attachments = $mailer->last_mailer->getAttachments();
		self::assertCount( 2, $attachments );
		self::assertSame( $binary_attachment, $attachments[0][0] );
		self::assertSame( 'chart.png', $attachments[0][2] );
		self::assertSame( $binary_embed, $attachments[1][0] );
		self::assertSame( 'cid-1', $attachments[1][7] );
	}

	public function test_queue_phpmailer_handles_headers_schedule_refusal_and_creation_errors(): void {
		$mailer = new Relay_Mailer( $this->post_type );
		$queue  = new Email_Queue( $this->post_type, $mailer, Feature::CRON_HOOK );

		$source = new PHPMailer();
		$source->addAddress( 'ada@example.org', 'Ada' );
		$source->addAddress( 'grace@example.org' );
		$source->addCC( 'cc@example.org' );
		$source->addBCC( 'bcc@example.org' );
		$source->addReplyTo( 'reply@example.org', 'Reply' );
		$source->addCustomHeader( 'X-Custom', 'value' );
		$source->ContentType = 'text/html';
		$source->CharSet     = 'UTF-8';
		$source->Subject     = 'Queued PHPMailer';
		$source->Body        = '<p>Body</p>';

		$post_id = $queue->queue_phpmailer( $source );
		self::assertIsInt( $post_id );
		self::assertSame( array( 'Ada <ada@example.org>', 'grace@example.org' ), $this->post_type->get_meta( $post_id, 'to' ) );
		self::assertSame( array( 'cc@example.org' ), $this->post_type->get_meta( $post_id, 'cc' ) );
		self::assertSame( array( 'bcc@example.org' ), $this->post_type->get_meta( $post_id, 'bcc' ) );
		self::assertSame( 'text/html', $this->post_type->get_meta( $post_id, 'content_type' ) );
		self::assertSame( array( array( 'name' => 'x-custom', 'value' => 'value' ) ), $this->post_type->get_meta( $post_id, 'headers' ) );

		// Cron scheduling refusal marks the log failed and returns WP_Error.
		$cron_error = static fn(): \WP_Error => new \WP_Error( 'schedule_failed', 'Cron scheduler refused.' );
		add_filter( 'pre_schedule_event', $cron_error, 10, 3 );
		try {
			$pm = new PHPMailer();
			$pm->addAddress( 'ada@example.org' );
			$pm->Subject = 'PM schedule fail';
			$pm->Body    = 'Body';
			$result      = $queue->queue_phpmailer( $pm );
			self::assertWPError( $result );
			self::assertSame( 'schedule_failed', $result->get_error_code() );

			$failed = get_posts( array( 'post_type' => Email_Log_Post_Type::POST_TYPE, 'post_status' => 'private', 'posts_per_page' => 1, 'title' => 'PM schedule fail' ) );
			self::assertCount( 1, $failed );
			self::assertSame( 'failed', $this->post_type->get_meta( $failed[0]->ID, 'status' ) );
		} finally {
			remove_filter( 'pre_schedule_event', $cron_error, 10 );
		}

		// Failing post creation causes Queue_PHPMailer::send() to throw PHPMailer Exception.
		$failing_pt = new class( 14 ) extends Email_Log_Post_Type {
			public function create_log( array $data ): int {
				unset( $data );
				return 0;
			}
		};
		$failing_queue = new Email_Queue( $failing_pt, new Relay_Mailer( $failing_pt ), Feature::CRON_HOOK );

		$queued = new Queue_PHPMailer( $failing_queue );
		$queued->addAddress( 'ada@example.org' );
		$queued->Subject = 'Fail';
		$queued->Body    = 'Body';
		$this->expectException( PHPMailer_Exception::class );
		$queued->send();
	}

	public function test_atomic_claim_prevents_double_delivery_and_handles_retry_and_max_attempts(): void {
		$queue  = null;
		$mailer = new class( $this->post_type, $queue ) extends Relay_Mailer {
			public int $send_calls = 0;
			/** @var array<string,mixed> */
			public array $result = array(
				'success'    => true,
				'smtp_host'  => 'smtp.example.org',
				'from_email' => 'wordpress@example.org',
				'from_name'  => 'Example Site',
				'reply_to'   => 'reply@example.org',
			);

			public function __construct( Email_Log_Post_Type $post_type, private ?Email_Queue &$queue_ref ) {
				parent::__construct( $post_type );
			}

			public function send_log( int $post_id ): array {
				++$this->send_calls;
				if ( null !== $this->queue_ref ) {
					$this->queue_ref->process_log( $post_id );
				}
				return $this->result;
			}
		};
		$queue = new Email_Queue( $this->post_type, $mailer, Feature::CRON_HOOK );

		$queue->process_log( 0 );
		$queue->process_log( 'not-a-post' );

		$sending_id = $this->post_type->create_log( array( 'subject' => 'Sending', 'message' => 'Body', 'to' => array( 'ada@example.org' ), 'status' => 'sending' ) );
		$queue->process_log( $sending_id );
		self::assertSame( 0, $mailer->send_calls );

		$queued_id = $this->post_type->create_log( array( 'subject' => 'Atomic', 'message' => 'Body', 'to' => array( 'ada@example.org' ), 'status' => 'queued' ) );
		$queue->process_log( $queued_id );
		self::assertSame( 1, $mailer->send_calls );
		self::assertSame( 'sent', $this->post_type->get_meta( $queued_id, 'status' ) );

		$retrying_id = $this->post_type->create_log( array( 'subject' => 'Retrying', 'message' => 'Body', 'to' => array( 'ada@example.org' ), 'status' => 'retrying' ) );
		$queue->process_log( $retrying_id );
		self::assertSame( 2, $mailer->send_calls );
		self::assertSame( 'sent', $this->post_type->get_meta( $retrying_id, 'status' ) );

		$mailer->result = array( 'success' => false, 'error' => 'Temporary failure' );
		$retry_id       = $this->post_type->create_log( array( 'subject' => 'Retry', 'message' => 'Body', 'to' => array( 'ada@example.org' ), 'status' => 'queued' ) );
		$queue->process_log( $retry_id );
		self::assertSame( 'retrying', $this->post_type->get_meta( $retry_id, 'status' ) );

		$final_id = $this->post_type->create_log( array( 'subject' => 'Final', 'message' => 'Body', 'to' => array( 'ada@example.org' ), 'status' => 'queued' ) );
		$this->post_type->update_meta( $final_id, 'attempts', 2 );
		$queue->process_log( $final_id );
		self::assertSame( 'failed', $this->post_type->get_meta( $final_id, 'status' ) );
		self::assertSame( 'Temporary failure', $this->post_type->get_meta( $final_id, 'last_error' ) );

		$maxed_id = $this->post_type->create_log( array( 'subject' => 'Maxed', 'message' => 'Body', 'to' => array( 'ada@example.org' ), 'status' => 'queued' ) );
		$this->post_type->update_meta( $maxed_id, 'attempts', 3 );
		$queue->process_log( $maxed_id );
		self::assertSame( 'failed', $this->post_type->get_meta( $maxed_id, 'status' ) );
		self::assertStringContainsString( 'Maximum delivery attempts', $this->post_type->get_meta( $maxed_id, 'last_error' ) );
	}

	public function test_kses_suspension_batched_cleanup_and_admin_email_log_page(): void {
		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber_id );
		kses_init_filters();

		$html_body = '<style>.box{color:red}</style><p>Backslash \\ double \\\\ quote \\" unicode \\u00fc</p>';
		$raw_meta  = array( 'x\\y', 'a\\\\b', '\\"quoted\\"', '\\u00fc' );

		$post_id = $this->post_type->create_log(
			array(
				'subject'      => 'KSES \\\\ test \\u00fc',
				'message'      => $html_body,
				'content_type' => 'text/html',
				'to'           => array( 'ada@example.org' ),
				'headers'      => $raw_meta,
				'status'       => 'queued',
			)
		);
		self::assertNotFalse( has_filter( 'content_save_pre', 'wp_filter_post_kses' ) );
		self::assertSame( $html_body, get_post( $post_id )->post_content );
		self::assertSame( 'KSES \\\\ test \\u00fc', get_post( $post_id )->post_title );
		self::assertSame( $raw_meta, $this->post_type->get_meta( $post_id, 'headers', array() ) );

		// Batched cleanup removes expired entries and keeps fresh ones.
		$old_ids = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$old_id = $this->post_type->create_log( array( 'subject' => 'Expired #' . $i, 'message' => 'Body', 'to' => array( 'ada@example.org' ) ) );
			wp_update_post(
				array(
					'ID'            => $old_id,
					'post_date'     => gmdate( 'Y-m-d H:i:s', time() - ( 20 * DAY_IN_SECONDS ) ),
					'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - ( 20 * DAY_IN_SECONDS ) ),
				)
			);
			$old_ids[] = $old_id;
		}
		( new Email_Log_Post_Type( 1 ) )->cleanup_old_logs( 2 );
		foreach ( $old_ids as $old_id ) {
			self::assertNull( get_post( $old_id ) );
		}
		self::assertNotNull( get_post( $post_id ) );

		// Admin log page renders list and nonce-protected detail view.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page = new Admin_Email_Log_Page( $this->post_type );
		$page->register_menu_page();

		ob_start();
		$page->render_page();
		$list_html = (string) ob_get_clean();
		self::assertStringContainsString( 'ada@example.org', $list_html );

		$_GET['email_log_id'] = (string) $post_id;
		$_GET['_wpnonce']     = wp_create_nonce( 'pwmisc_view_email_log_' . $post_id );
		ob_start();
		$page->render_page();
		$detail_html = (string) ob_get_clean();
		self::assertStringContainsString( 'Email Body', $detail_html );
		self::assertStringContainsString( 'Backslash', $detail_html );
	}
}
