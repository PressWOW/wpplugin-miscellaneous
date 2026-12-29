<?php
/**
 * Async email queue.
 *
 * @package PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay;

use PHPMailer\PHPMailer\PHPMailer;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\PostTypes\Email_Log_Post_Type;

/**
 * Queues wp_mail() calls and processes retry attempts.
 */
class Email_Queue {

	/**
	 * Maximum total delivery attempts.
	 */
	private const MAX_ATTEMPTS = 3;

	/**
	 * Constructor.
	 *
	 * @param Email_Log_Post_Type $post_type Email log storage.
	 * @param Relay_Mailer        $mailer    SMTP relay mailer.
	 * @param string              $cron_hook Queue processing cron hook.
	 */
	public function __construct(
		private Email_Log_Post_Type $post_type,
		private Relay_Mailer $mailer,
		private string $cron_hook,
	) {}

	/**
	 * Queue a fully prepared PHPMailer message.
	 *
	 * @param PHPMailer $phpmailer Prepared PHPMailer instance.
	 * @return int|\WP_Error Email log post ID on success.
	 */
	public function queue_phpmailer( PHPMailer $phpmailer ): int|\WP_Error {
		$config = $this->mailer->get_effective_config();
		$reply  = '' !== $config['reply_to']
		? array( $config['reply_to'] )
		: $this->format_phpmailer_addresses( $phpmailer->getReplyToAddresses() );

		$attachments = array();
		$embeds      = array();
		foreach ( $phpmailer->getAttachments() as $attachment ) {
			$disposition = (string) ( $attachment[6] ?? '' );
			if ( 'attachment' !== $disposition && 'inline' !== $disposition ) {
				continue;
			}

			$is_string = (bool) ( $attachment[5] ?? false );
			$raw_path  = (string) ( $attachment[0] ?? '' );
			$row       = array(
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode binary string attachment payloads safely for JSON post meta storage.
				'path'                 => $is_string ? base64_encode( $raw_path ) : $raw_path,
				'filename'             => (string) ( $attachment[1] ?? '' ),
				'name'                 => (string) ( $attachment[2] ?? '' ),
				'encoding'             => (string) ( $attachment[3] ?? '' ),
				'type'                 => (string) ( $attachment[4] ?? '' ),
				'is_string_attachment' => $is_string,
				'is_base64'            => $is_string,
				'disposition'          => $disposition,
				'cid'                  => (string) ( $attachment[7] ?? '' ),
			);

			if ( 'inline' === $disposition ) {
				$embeds[] = $row;
			} else {
				$attachments[] = $row;
			}
		}

		$post_id = $this->post_type->create_log(
			array(
				'to'           => $this->format_phpmailer_addresses( $phpmailer->getToAddresses() ),
				'subject'      => $phpmailer->Subject,
				'message'      => $phpmailer->Body,
				'headers'      => $this->format_phpmailer_headers( $phpmailer->getCustomHeaders() ),
				'cc'           => $this->format_phpmailer_addresses( $phpmailer->getCcAddresses() ),
				'bcc'          => $this->format_phpmailer_addresses( $phpmailer->getBccAddresses() ),
				'reply_to'     => $reply,
				'content_type' => $phpmailer->ContentType,
				'charset'      => $phpmailer->CharSet,
				'attachments'  => $attachments,
				'embeds'       => $embeds,
				'status'       => 'queued',
				'from_email'   => $config['from_email'],
				'from_name'    => $config['from_name'],
				'smtp_host'    => $config['smtp_host'],
			)
		);

		if ( 0 === $post_id ) {
			return new \WP_Error(
				'pwmisc_exchange_smtp_log_failed',
				__( 'Unable to create the SMTP relay email log entry.', 'presswow-miscellaneous' )
			);
		}

		$result = wp_schedule_single_event( time(), $this->cron_hook, array( $post_id ), true );
		if ( is_wp_error( $result ) ) {
			$this->post_type->update_status( $post_id, 'failed', $result->get_error_message() );
			return $result;
		}

		return $post_id;
	}

	/**
	 * Process one queued email log.
	 *
	 * @param mixed $post_id Email log post ID.
	 * @return void
	 */
	public function process_log( mixed $post_id ): void {
		$post_id = is_scalar( $post_id ) ? absint( $post_id ) : 0;
		if ( 0 === $post_id || Email_Log_Post_Type::POST_TYPE !== get_post_type( $post_id ) || ! $this->post_type->claim_for_sending( $post_id ) ) {
			return;
		}

		$attempts = $this->post_type->increment_attempts( $post_id );
		if ( $attempts > self::MAX_ATTEMPTS ) {
			$this->post_type->update_status( $post_id, 'failed', __( 'Maximum delivery attempts reached.', 'presswow-miscellaneous' ) );
			return;
		}

		$result = $this->mailer->send_log( $post_id );
		foreach ( array( 'smtp_host', 'from_email', 'from_name' ) as $key ) {
			if ( isset( $result[ $key ] ) ) {
				$this->post_type->update_meta( $post_id, $key, (string) $result[ $key ] );
			}
		}
		if ( isset( $result['reply_to'] ) && '' !== (string) $result['reply_to'] ) {
			$this->post_type->update_meta( $post_id, 'reply_to', array( (string) $result['reply_to'] ) );
		}

		if ( true === ( $result['success'] ?? false ) ) {
			$this->post_type->update_status( $post_id, 'sent' );
			return;
		}

		$error = (string) ( $result['error'] ?? __( 'Unknown SMTP relay error.', 'presswow-miscellaneous' ) );
		if ( $attempts < self::MAX_ATTEMPTS ) {
			$this->post_type->update_status( $post_id, 'retrying', $error );
			$schedule = wp_schedule_single_event( time() + MINUTE_IN_SECONDS, $this->cron_hook, array( $post_id ), true );
			if ( is_wp_error( $schedule ) ) {
				$this->post_type->update_status( $post_id, 'failed', $schedule->get_error_message() );
			}
			return;
		}

		$this->post_type->update_status( $post_id, 'failed', $error );
	}

	/**
	 * Format PHPMailer address rows for log storage.
	 *
	 * @param array<int, array<int, string>> $addresses PHPMailer address rows.
	 * @return array<string>
	 */
	private function format_phpmailer_addresses( array $addresses ): array {
		$formatted = array();
		foreach ( $addresses as $address ) {
			$email = sanitize_email( (string) ( $address[0] ?? '' ) );
			$name  = sanitize_text_field( (string) ( $address[1] ?? '' ) );
			if ( '' !== $email ) {
				$formatted[] = '' !== $name ? sprintf( '%s <%s>', $name, $email ) : $email;
			}
		}

		return $formatted;
	}

	/**
	 * Format PHPMailer custom headers for log storage.
	 *
	 * @param array<int, array<int, string>> $headers PHPMailer custom headers.
	 * @return array<int, array<string, string>>
	 */
	private function format_phpmailer_headers( array $headers ): array {
		$formatted = array();
		foreach ( $headers as $header ) {
			$name  = sanitize_key( (string) ( $header[0] ?? '' ) );
			$value = sanitize_text_field( (string) ( $header[1] ?? '' ) );
			if ( '' !== $name && '' !== $value ) {
				$formatted[] = array(
					'name'  => $name,
					'value' => $value,
				);
			}
		}

		return $formatted;
	}
}
