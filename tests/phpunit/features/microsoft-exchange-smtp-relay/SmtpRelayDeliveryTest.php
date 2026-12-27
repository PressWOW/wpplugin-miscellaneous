<?php
/**
 * Delivery branch coverage for the SMTP relay feature.
 *
 * @package PressWOW\Miscellaneous\Tests\Features
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Tests\Features\MicrosoftExchangeSmtpRelay;

use PHPMailer\PHPMailer\PHPMailer;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Email_Queue;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\PostTypes\Email_Log_Post_Type;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Queue_PHPMailer;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\Relay_Mailer;
use PressWOW\Miscellaneous\Tests\Support\Invokes_Private_Methods;
use WP_UnitTestCase;

final class SmtpRelayDeliveryTest extends WP_UnitTestCase {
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
				'pwmisc_exchange_smtp_port'       => '2525',
			)
		);
	}

	public function test_send_log_fails_for_missing_log_invalid_sender_and_empty_recipients(): void {
		$mailer = new Relay_Mailer( $this->post_type );

		self::assertFalse( $mailer->send_log( 999999 )['success'] );

		update_option(
			'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
			array(
				'pwmisc_exchange_smtp_from_email' => 'not-an-email',
				'pwmisc_exchange_smtp_host'       => 'smtp.example.org',
			)
		);
		$post_id = $this->post_type->create_log(
			array(
				'subject' => 'Invalid sender',
				'message' => 'Body',
				'to'      => array( 'ada@example.org' ),
			)
		);

		self::assertStringContainsString( 'From email address is invalid', $mailer->send_log( $post_id )['error'] );

		update_option(
			'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
			array(
				'pwmisc_exchange_smtp_from_email' => 'wordpress@example.org',
				'pwmisc_exchange_smtp_host'       => 'smtp.example.org',
			)
		);
		$post_id = $this->post_type->create_log(
			array(
				'subject' => 'No recipients',
				'message' => 'Body',
				'to'      => array( 'not an address' ),
			)
		);

		self::assertStringContainsString( 'no valid recipients', $mailer->send_log( $post_id )['error'] );
	}

	public function test_private_mailer_configuration_copies_message_parts_safely(): void {
		$mailer = new Relay_Mailer( $this->post_type );
		$this->invoke_private( $mailer, 'load_phpmailer' );

		$phpmailer = new \WP_PHPMailer( true );
		$config    = array(
			'from_name'  => 'Example Site',
			'from_email' => 'wordpress@example.org',
			'reply_to'   => 'configured-reply@example.org',
			'smtp_host'  => 'smtp.example.org',
			'smtp_port'  => '2525',
		);

		$this->invoke_private( $mailer, 'configure_transport', array( $phpmailer, $config ) );

		self::assertTrue( $phpmailer->Mailer === 'smtp' );
		self::assertSame( 'smtp.example.org', $phpmailer->Host );
		self::assertSame( 2525, $phpmailer->Port );

		$post_id = $this->post_type->create_log(
			array(
				'subject'      => 'Configured message',
				'message'      => '<strong>Body</strong>',
				'to'           => array( 'Ada <ada@example.org>', 'bad address' ),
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
					array(
						'path'                 => 'string body',
						'name'                 => 'body.txt',
						'type'                 => 'text/plain',
						'is_string_attachment' => true,
					),
					'/missing/file.txt',
				),
				'embeds'       => array(
					array(
						'path'                 => '<svg></svg>',
						'cid'                  => 'logo',
						'name'                 => 'logo.svg',
						'type'                 => 'image/svg+xml',
						'is_string_attachment' => true,
					),
					'' => '',
				),
			)
		);
		$post = get_post( $post_id );

		$this->invoke_private( $mailer, 'configure_message', array( $phpmailer, $post, $post_id, $config ) );

		self::assertSame( 'Configured message', $phpmailer->Subject );
		self::assertSame( 'text/html', $phpmailer->ContentType );
		self::assertSame( array( array( 'ada@example.org', 'Ada' ) ), $phpmailer->getToAddresses() );
		self::assertSame( array( array( 'configured-reply@example.org', '' ) ), array_values( $phpmailer->getReplyToAddresses() ) );
		self::assertNotEmpty( $phpmailer->getCustomHeaders() );
		self::assertCount( 2, $phpmailer->getAttachments() );
	}

	public function test_mailer_configuration_handles_fallbacks_files_and_guard_inputs(): void {
		$mailer = new Relay_Mailer( $this->post_type );
		$this->invoke_private( $mailer, 'load_phpmailer' );

		update_option(
			'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
			array(
				'pwmisc_exchange_smtp_from_name'  => 'Example Site',
				'pwmisc_exchange_smtp_from_email' => 'wordpress@example.org',
				'pwmisc_exchange_smtp_host'       => '://',
			)
		);
		$post_id = $this->post_type->create_log(
			array(
				'subject' => 'Missing host',
				'message' => 'Body',
				'to'      => array( 'ada@example.org' ),
			)
		);
		self::assertStringContainsString( 'SMTP host is not configured', $mailer->send_log( $post_id )['error'] );

		update_option(
			'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
			array(
				'pwmisc_exchange_smtp_from_name'  => 'Example Site',
				'pwmisc_exchange_smtp_from_email' => 'wordpress@example.org',
				'pwmisc_exchange_smtp_reply_to'   => '',
				'pwmisc_exchange_smtp_host'       => 'smtp.example.org',
			)
		);

		$tmp_file = wp_tempnam( 'pwmisc-attachment.txt' );
		file_put_contents( $tmp_file, 'attachment body' );

		$post_id = $this->post_type->create_log(
			array(
				'subject'      => 'Fallback message',
				'message'      => 'Plain body',
				'to'           => array( 'Ada <ada@example.org>' ),
				'reply_to'     => array( 'message-reply@example.org' ),
				'headers'      => array(
					array( 'name' => '', 'value' => 'skip' ),
					array( 'name' => 'x-file', 'value' => 'yes' ),
				),
				'attachments'  => array(
					array(
						'path' => $tmp_file,
						'name' => 'attachment.txt',
					),
					$tmp_file,
				),
				'embeds'       => array(
					'logo' => $tmp_file,
				),
			)
		);

		$phpmailer = new \WP_PHPMailer( true );
		$config    = $mailer->get_effective_config();
		$this->invoke_private( $mailer, 'configure_message', array( $phpmailer, get_post( $post_id ), $post_id, $config ) );

		self::assertSame( 'Plain body', $phpmailer->Body );
		self::assertSame( array( array( 'message-reply@example.org', '' ) ), array_values( $phpmailer->getReplyToAddresses() ) );
		self::assertNotEmpty( $phpmailer->getCustomHeaders() );
		self::assertCount( 3, $phpmailer->getAttachments() );

		$this->invoke_private( $mailer, 'add_addresses', array( $phpmailer, 'addAddress', 'not-array' ) );
		self::assertSame( 0, $this->invoke_private( $mailer, 'count_valid_addresses', array( 'not-array' ) ) );
		$this->invoke_private( $mailer, 'add_custom_headers', array( $phpmailer, 'not-array' ) );
		$this->invoke_private( $mailer, 'add_attachments', array( $phpmailer, 'not-array' ) );
		$this->invoke_private( $mailer, 'add_embeds', array( $phpmailer, 'not-array' ) );

		@unlink( $tmp_file );
	}

	public function test_email_queue_processes_success_retry_and_max_attempt_paths(): void {
		$mailer = new class( $this->post_type ) extends Relay_Mailer {
			/** @var array<string,mixed> */
			public array $result = array(
				'success'    => true,
				'smtp_host'  => 'smtp.example.org',
				'from_email' => 'wordpress@example.org',
				'from_name'  => 'Example Site',
				'reply_to'   => 'reply@example.org',
			);

			public function send_log( int $post_id ): array {
				unset( $post_id );
				return $this->result;
			}
		};
		$queue = new Email_Queue( $this->post_type, $mailer, 'pwmisc_exchange_smtp_send_email' );

		$post_id = $this->post_type->create_log(
			array(
				'subject' => 'Success',
				'message' => 'Body',
				'to'      => array( 'ada@example.org' ),
				'status'  => 'queued',
			)
		);
		$queue->process_log( $post_id );

		self::assertSame( 'sent', $this->post_type->get_meta( $post_id, 'status' ) );
		self::assertSame( 'smtp.example.org', $this->post_type->get_meta( $post_id, 'smtp_host' ) );

		$mailer->result = array( 'success' => false, 'error' => 'Temporary failure' );
		$post_id        = $this->post_type->create_log(
			array(
				'subject' => 'Retry',
				'message' => 'Body',
				'to'      => array( 'ada@example.org' ),
				'status'  => 'queued',
			)
		);
		$queue->process_log( $post_id );

		self::assertSame( 'retrying', $this->post_type->get_meta( $post_id, 'status' ) );

		$post_id = $this->post_type->create_log(
			array(
				'subject' => 'Final SMTP failure',
				'message' => 'Body',
				'to'      => array( 'ada@example.org' ),
				'status'  => 'queued',
			)
		);
		$this->post_type->update_meta( $post_id, 'attempts', 2 );
		$queue->process_log( $post_id );

		self::assertSame( 'failed', $this->post_type->get_meta( $post_id, 'status' ) );
		self::assertSame( 'Temporary failure', $this->post_type->get_meta( $post_id, 'last_error' ) );

		$post_id = $this->post_type->create_log(
			array(
				'subject'  => 'Failed',
				'message'  => 'Body',
				'to'       => array( 'ada@example.org' ),
				'status'   => 'queued',
			)
		);
		$this->post_type->update_meta( $post_id, 'attempts', 3 );
		$queue->process_log( $post_id );

		self::assertSame( 'failed', $this->post_type->get_meta( $post_id, 'status' ) );
		self::assertStringContainsString( 'Maximum delivery attempts', $this->post_type->get_meta( $post_id, 'last_error' ) );
	}

	public function test_intercept_wp_mail_creates_log_and_preserves_preempted_results(): void {
		$mailer = new Relay_Mailer( $this->post_type );
		$queue  = new Email_Queue( $this->post_type, $mailer, 'pwmisc_exchange_smtp_send_email' );

		self::assertFalse( $queue->intercept_wp_mail( false, array() ) );

		$result = $queue->intercept_wp_mail(
			null,
			array(
				'to'          => 'ada@example.org',
				'subject'     => 'Intercepted',
				'message'     => 'Body',
				'headers'     => array(
					'Content-Type' => 'text/html; charset=UTF-8',
					'Cc'           => 'cc@example.org',
					'Bcc'          => 'bcc@example.org',
					'Reply-To'     => 'reply@example.org',
				),
				'attachments' => array( '/tmp/file.txt' ),
				'embeds'      => 'inline.svg',
			)
		);

		self::assertTrue( $result );

		$logs = get_posts(
			array(
				'post_type'      => Email_Log_Post_Type::POST_TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 1,
				'title'          => 'Intercepted',
			)
		);

		self::assertCount( 1, $logs );
		self::assertSame( array( 'ada@example.org' ), $this->post_type->get_meta( $logs[0]->ID, 'to' ) );
		self::assertSame( array( 'cc@example.org' ), $this->post_type->get_meta( $logs[0]->ID, 'cc' ) );
		self::assertSame( 'text/html', $this->post_type->get_meta( $logs[0]->ID, 'content_type' ) );
	}

	public function test_queue_marks_logs_failed_when_cron_scheduling_fails(): void {
		$cron_error = static function ( mixed $pre, object $event, bool $wp_error ): \WP_Error {
			unset( $pre, $event, $wp_error );
			return new \WP_Error( 'schedule_failed', 'Cron scheduler refused the event.' );
		};
		add_filter( 'pre_schedule_event', $cron_error, 10, 3 );

		try {
			$mailer = new Relay_Mailer( $this->post_type );
			$queue  = new Email_Queue( $this->post_type, $mailer, 'pwmisc_exchange_smtp_send_email' );

			self::assertTrue(
				$queue->intercept_wp_mail(
					null,
					array(
						'to'      => 'ada@example.org',
						'subject' => 'Intercept schedule fail',
						'message' => 'Body',
					)
				)
			);

			$logs = get_posts(
				array(
					'post_type'      => Email_Log_Post_Type::POST_TYPE,
					'post_status'    => 'private',
					'posts_per_page' => 1,
					'title'          => 'Intercept schedule fail',
				)
			);

			self::assertCount( 1, $logs );
			self::assertSame( 'failed', $this->post_type->get_meta( $logs[0]->ID, 'status' ) );
			self::assertSame( 'Cron scheduler refused the event.', $this->post_type->get_meta( $logs[0]->ID, 'last_error' ) );

			$phpmailer = new PHPMailer();
			$phpmailer->addAddress( 'ada@example.org' );
			$phpmailer->Subject = 'PHPMailer schedule fail';
			$phpmailer->Body    = 'Body';

			$result = $queue->queue_phpmailer( $phpmailer );
			self::assertWPError( $result );
			self::assertSame( 'schedule_failed', $result->get_error_code() );
		} finally {
			remove_filter( 'pre_schedule_event', $cron_error, 10 );
		}
	}

	public function test_queue_handles_log_creation_failures_and_ignored_statuses(): void {
		$failing_post_type = new class( 14 ) extends Email_Log_Post_Type {
			public function create_log( array $data ): int {
				unset( $data );
				return 0;
			}
		};

		$mailer = new Relay_Mailer( $failing_post_type );
		$queue  = new Email_Queue( $failing_post_type, $mailer, 'pwmisc_exchange_smtp_send_email' );

		self::assertFalse(
			$queue->intercept_wp_mail(
				null,
				array(
					'to'      => 'ada@example.org',
					'subject' => 'Will fail',
					'message' => 'Body',
				)
			)
		);

		$phpmailer = new PHPMailer();
		$phpmailer->addAddress( 'ada@example.org' );
		$phpmailer->Subject = 'Will fail';
		$phpmailer->Body    = 'Body';

		self::assertWPError( $queue->queue_phpmailer( $phpmailer ) );

		$queue = new Email_Queue( $this->post_type, new Relay_Mailer( $this->post_type ), 'pwmisc_exchange_smtp_send_email' );
		$queue->process_log( 0 );
		$queue->process_log( 'not-a-post' );

		$sent_id = $this->post_type->create_log(
			array(
				'subject' => 'Already sent',
				'message' => 'Body',
				'to'      => array( 'ada@example.org' ),
				'status'  => 'sent',
			)
		);
		$queue->process_log( $sent_id );

		self::assertSame( 0, (int) $this->post_type->get_meta( $sent_id, 'attempts', 0 ) );
	}

	public function test_email_log_post_type_defaults_meta_and_cleanup(): void {
		$post_id = $this->post_type->create_log(
			array(
				'subject' => '',
				'message' => 'Body',
				'to'      => 'not-array',
			)
		);

		self::assertStringContainsString( '(no subject)', get_the_title( $post_id ) );
		self::assertSame( array(), $this->post_type->get_meta( $post_id, 'to', array( 'fallback' ) ) );
		self::assertSame( 'fallback', $this->post_type->get_meta( $post_id, 'missing', 'fallback' ) );

		$old_id = $this->post_type->create_log(
			array(
				'subject' => 'Old log',
				'message' => 'Body',
				'to'      => array( 'ada@example.org' ),
			)
		);
		wp_update_post(
			array(
				'ID'            => $old_id,
				'post_date'     => gmdate( 'Y-m-d H:i:s', time() - ( 20 * DAY_IN_SECONDS ) ),
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - ( 20 * DAY_IN_SECONDS ) ),
			)
		);

		( new Email_Log_Post_Type( 1 ) )->cleanup_old_logs();

		self::assertNull( get_post( $old_id ) );
		self::assertNotNull( get_post( $post_id ) );
	}

	public function test_queue_private_formatters_ignore_empty_values(): void {
		$mailer = new Relay_Mailer( $this->post_type );
		$queue  = new Email_Queue( $this->post_type, $mailer, 'pwmisc_exchange_smtp_send_email' );

		$normalized = $this->invoke_private(
			$queue,
			'normalize_mail_data',
			array(
				array(
					'to'          => array( 'ada@example.org', '', 'ada@example.org' ),
					'subject'     => 'Headers',
					'message'     => 'Body',
					'headers'     => array(
						'From'         => 'ignored@example.org',
						'Bcc'          => 'bcc@example.org',
						'Reply-To'     => 'reply@example.org',
						'Content-Type' => 'text/plain',
						'X-Empty'      => '',
						'X-Test'       => 'yes',
					),
					'attachments' => array( '', '/tmp/file.txt' ),
					'embeds'      => array( 'inline.svg' ),
				),
			)
		);

		self::assertSame( array( 'ada@example.org' ), $normalized['to'] );
		self::assertSame( array( 'bcc@example.org' ), $normalized['bcc'] );
		self::assertSame( array( 'reply@example.org' ), $normalized['reply_to'] );
		self::assertSame( 'text/plain', $normalized['content_type'] );
		self::assertSame( array( array( 'name' => 'x-test', 'value' => 'yes' ) ), $normalized['headers'] );
		self::assertSame( array( '/tmp/file.txt' ), $normalized['attachments'] );
		self::assertSame( array( 'inline.svg' ), $normalized['embeds'] );

		self::assertSame(
			array( 'Ada <ada@example.org>', 'plain@example.org' ),
			$this->invoke_private(
				$queue,
				'format_phpmailer_addresses',
				array(
					array(
						array( 'ada@example.org', 'Ada' ),
						array( '', 'Nobody' ),
						array( 'plain@example.org', '' ),
					),
				)
			)
		);

		self::assertSame(
			array( array( 'name' => 'x-test', 'value' => 'yes' ) ),
			$this->invoke_private(
				$queue,
				'format_phpmailer_headers',
				array(
					array(
						array( 'X-Test', 'yes' ),
						array( '', 'skip' ),
					),
				)
			)
		);

		self::assertSame(
			array(
				array(
					'path'                 => base64_encode( 'body' ),
					'filename'             => 'file.txt',
					'name'                 => 'file.txt',
					'encoding'             => 'base64',
					'type'                 => 'text/plain',
					'is_string_attachment' => true,
					'is_base64'            => true,
					'disposition'          => 'attachment',
					'cid'                  => '',
				),
			),
			$this->invoke_private(
				$queue,
				'format_phpmailer_attachments',
				array(
					array(
						array( 'body', 'file.txt', 'file.txt', 'base64', 'text/plain', true, 'attachment', '' ),
						array( 'inline', 'logo.svg', 'logo.svg', 'base64', 'image/svg+xml', true, 'inline', 'logo' ),
					),
					'attachment',
				)
			)
		);
	}

	public function test_queue_phpmailer_copies_inline_attachments_and_throws_queue_errors(): void {
		$mailer = new Relay_Mailer( $this->post_type );
		$queue  = new class( $this->post_type, $mailer ) extends Email_Queue {
			public bool $fail = false;

			public function __construct( Email_Log_Post_Type $post_type, Relay_Mailer $mailer ) {
				parent::__construct( $post_type, $mailer, 'pwmisc_exchange_smtp_send_email' );
			}

			public function queue_phpmailer( PHPMailer $phpmailer ): int|\WP_Error {
				if ( $this->fail ) {
					return new \WP_Error( 'queue_failed', 'Queue failed' );
				}

				return parent::queue_phpmailer( $phpmailer );
			}
		};

		$source = new PHPMailer();
		$source->addAddress( 'ada@example.org', 'Ada' );
		$source->addBCC( 'bcc@example.org' );
		$source->addReplyTo( 'reply@example.org', 'Reply' );
		$source->addCustomHeader( 'X-Test', 'yes' );
		$source->addStringAttachment( 'body', 'file.txt' );
		$source->addStringEmbeddedImage( '<svg></svg>', 'logo', 'logo.svg', 'base64', 'image/svg+xml' );
		$source->Subject = 'Copy source';
		$source->Body    = 'Body';
		$source->AltBody = 'Alt';

		$queued = new Queue_PHPMailer( $queue );
		$queued->copy_from( $source );

		self::assertSame( array( array( 'bcc@example.org', '' ) ), $queued->getBccAddresses() );
		self::assertCount( 2, $queued->getAttachments() );
		self::assertTrue( $queued->send() );

		$queue->fail = true;
		$this->expectException( \PHPMailer\PHPMailer\Exception::class );
		$queued->send();
	}

	public function test_log_creation_suspends_kses_and_preserves_backslashes_for_unprivileged_users(): void {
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
			)
		);

		self::assertGreaterThan( 0, $post_id );
		self::assertNotFalse( has_filter( 'content_save_pre', 'wp_filter_post_kses' ) );

		$saved = get_post( $post_id );
		self::assertInstanceOf( \WP_Post::class, $saved );
		self::assertSame( $html_body, $saved->post_content );
		self::assertSame( 'KSES \\\\ test \\u00fc', $saved->post_title );
		self::assertSame( $raw_meta, $this->post_type->get_meta( $post_id, 'headers', array() ) );
	}

	public function test_binary_string_attachments_and_embeds_round_trip_intact(): void {
		$binary_attachment = "\x89PNG\r\n\x1a\n\x00\xff\xfe\\u00fc\x01\x02";
		$binary_embed      = "\x00\x01GIF89a\xff\x00\\";

		$mailer = new Relay_Mailer( $this->post_type );
		$queue  = new Email_Queue( $this->post_type, $mailer, 'pwmisc_exchange_smtp_send_email' );

		$source = new PHPMailer();
		$source->addAddress( 'ada@example.org' );
		$source->Subject = 'Binary test';
		$source->Body    = 'HTML body';
		$source->addStringAttachment( $binary_attachment, 'chart.png', 'base64', 'image/png' );
		$source->addStringEmbeddedImage( $binary_embed, 'cid-1', 'pixel.gif', 'base64', 'image/gif' );

		$queued = new Queue_PHPMailer( $queue );
		$queued->copy_from( $source );
		$post_id = $queue->queue_phpmailer( $queued );
		self::assertIsInt( $post_id );

		$this->invoke_private( $mailer, 'load_phpmailer' );
		$reconstructed = new \WP_PHPMailer( true );
		$config        = $mailer->get_effective_config();
		$this->invoke_private( $mailer, 'configure_message', array( $reconstructed, get_post( $post_id ), $post_id, $config ) );

		$attachments = $reconstructed->getAttachments();
		self::assertCount( 2, $attachments );
		self::assertSame( $binary_attachment, $attachments[0][0] );
		self::assertSame( 'chart.png', $attachments[0][2] );
		self::assertSame( $binary_embed, $attachments[1][0] );
		self::assertSame( 'cid-1', $attachments[1][7] );
	}

	public function test_atomic_claim_prevents_concurrent_double_delivery_and_allows_retry(): void {
		$queue = null;

		$mailer = new class( $this->post_type, $queue ) extends Relay_Mailer {
			public int $send_calls = 0;

			public function __construct(
				Email_Log_Post_Type $post_type,
				private ?Email_Queue &$queue_ref,
			) {
				parent::__construct( $post_type );
			}

			public function send_log( int $post_id ): array {
				++$this->send_calls;
				// Simulate a competing worker trying to process the same log concurrently.
				if ( null !== $this->queue_ref ) {
					$this->queue_ref->process_log( $post_id );
				}

				return array(
					'success'    => true,
					'smtp_host'  => 'smtp.example.org',
					'from_email' => 'wordpress@example.org',
					'from_name'  => 'Example Site',
					'reply_to'   => 'reply@example.org',
				);
			}
		};

		$queue = new Email_Queue( $this->post_type, $mailer, 'pwmisc_exchange_smtp_send_email' );

		$sending_id = $this->post_type->create_log(
			array(
				'subject' => 'Already sending',
				'message' => 'Body',
				'to'      => array( 'ada@example.org' ),
				'status'  => 'sending',
			)
		);
		$queue->process_log( $sending_id );
		self::assertSame( 0, $mailer->send_calls );
		self::assertSame( 0, (int) $this->post_type->get_meta( $sending_id, 'attempts', 0 ) );

		$queued_id = $this->post_type->create_log(
			array(
				'subject' => 'Atomic claim',
				'message' => 'Body',
				'to'      => array( 'ada@example.org' ),
				'status'  => 'queued',
			)
		);
		$queue->process_log( $queued_id );
		self::assertSame( 1, $mailer->send_calls );
		self::assertSame( 'sent', $this->post_type->get_meta( $queued_id, 'status' ) );

		$retrying_id = $this->post_type->create_log(
			array(
				'subject' => 'Retry claim',
				'message' => 'Body',
				'to'      => array( 'ada@example.org' ),
				'status'  => 'retrying',
			)
		);
		$queue->process_log( $retrying_id );
		self::assertSame( 2, $mailer->send_calls );
		self::assertSame( 'sent', $this->post_type->get_meta( $retrying_id, 'status' ) );
	}

	public function test_cleanup_old_logs_deletes_all_expired_entries_across_batches(): void {
		$old_ids = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$old_id = $this->post_type->create_log(
				array(
					'subject' => 'Expired #' . $i,
					'message' => 'Body',
					'to'      => array( 'ada@example.org' ),
				)
			);
			wp_update_post(
				array(
					'ID'            => $old_id,
					'post_date'     => gmdate( 'Y-m-d H:i:s', time() - ( 20 * DAY_IN_SECONDS ) ),
					'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - ( 20 * DAY_IN_SECONDS ) ),
				)
			);
			$old_ids[] = $old_id;
		}

		$fresh_id = $this->post_type->create_log(
			array(
				'subject' => 'Fresh log',
				'message' => 'Body',
				'to'      => array( 'ada@example.org' ),
			)
		);

		( new Email_Log_Post_Type( 1 ) )->cleanup_old_logs( 2 );

		foreach ( $old_ids as $old_id ) {
			self::assertNull( get_post( $old_id ) );
		}
		self::assertNotNull( get_post( $fresh_id ) );
	}
}
