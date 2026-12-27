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
	 * Intercept wp_mail() before WordPress sends synchronously.
	 *
	 * @param mixed $preempt Preemptive return value.
	 * @param mixed $atts    wp_mail() arguments.
	 * @return mixed
	 */
	public function intercept_wp_mail( mixed $preempt, mixed $atts ): mixed {
		if ( null !== $preempt ) {
			return $preempt;
		}

		if ( ! is_array( $atts ) ) {
			return null;
		}

		$data    = $this->normalize_mail_data( $atts );
		$config  = $this->mailer->get_effective_config();
		$post_id = $this->post_type->create_log(
			array_merge(
				$data,
				array(
					'status'     => 'queued',
					'from_email' => $config['from_email'],
					'from_name'  => $config['from_name'],
					'reply_to'   => $this->get_effective_reply_to( $data['reply_to'], $config['reply_to'] ),
					'smtp_host'  => $config['smtp_host'],
				)
			)
		);

		if ( 0 === $post_id ) {
			return false;
		}

		$result = $this->schedule_attempt( $post_id, time() );
		if ( is_wp_error( $result ) ) {
			$this->post_type->update_status( $post_id, 'failed', $result->get_error_message() );
		}

		return true;
	}

	/**
	 * Queue a fully prepared PHPMailer message.
	 *
	 * @param PHPMailer $phpmailer Prepared PHPMailer instance.
	 * @return int|\WP_Error Email log post ID on success.
	 */
	public function queue_phpmailer( PHPMailer $phpmailer ): int|\WP_Error {
		$config = $this->mailer->get_effective_config();
		$data   = array(
			'to'           => $this->format_phpmailer_addresses( $phpmailer->getToAddresses() ),
			'subject'      => $phpmailer->Subject,
			'message'      => $phpmailer->Body,
			'headers'      => $this->format_phpmailer_headers( $phpmailer->getCustomHeaders() ),
			'cc'           => $this->format_phpmailer_addresses( $phpmailer->getCcAddresses() ),
			'bcc'          => $this->format_phpmailer_addresses( $phpmailer->getBccAddresses() ),
			'reply_to'     => $this->get_effective_reply_to(
				$this->format_phpmailer_addresses( $phpmailer->getReplyToAddresses() ),
				$config['reply_to']
			),
			'content_type' => $phpmailer->ContentType,
			'charset'      => $phpmailer->CharSet,
			'attachments'  => $this->format_phpmailer_attachments( $phpmailer->getAttachments(), 'attachment' ),
			'embeds'       => $this->format_phpmailer_attachments( $phpmailer->getAttachments(), 'inline' ),
			'status'       => 'queued',
			'from_email'   => $config['from_email'],
			'from_name'    => $config['from_name'],
			'smtp_host'    => $config['smtp_host'],
		);

		$post_id = $this->post_type->create_log( $data );
		if ( 0 === $post_id ) {
			return new \WP_Error(
				'pwmisc_exchange_smtp_log_failed',
				__( 'Unable to create the SMTP relay email log entry.', 'presswow-miscellaneous' )
			);
		}

		$result = $this->schedule_attempt( $post_id, time() );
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
		if ( 0 === $post_id || Email_Log_Post_Type::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		if ( ! $this->post_type->claim_for_sending( $post_id ) ) {
			return;
		}

		$attempts = $this->post_type->increment_attempts( $post_id );
		if ( $attempts > self::MAX_ATTEMPTS ) {
			$this->post_type->update_status(
				$post_id,
				'failed',
				__( 'Maximum delivery attempts reached.', 'presswow-miscellaneous' )
			);
			return;
		}

		$result = $this->mailer->send_log( $post_id );
		$this->apply_result_metadata( $post_id, $result );

		if ( true === ( $result['success'] ?? false ) ) {
			$this->post_type->update_status( $post_id, 'sent' );
			return;
		}

		$error = (string) ( $result['error'] ?? __( 'Unknown SMTP relay error.', 'presswow-miscellaneous' ) );

		if ( $attempts < self::MAX_ATTEMPTS ) {
			$this->post_type->update_status( $post_id, 'retrying', $error );
			$schedule_result = $this->schedule_attempt( $post_id, time() + MINUTE_IN_SECONDS );

			if ( is_wp_error( $schedule_result ) ) {
				$this->post_type->update_status( $post_id, 'failed', $schedule_result->get_error_message() );
			}

			return;
		}

		$this->post_type->update_status( $post_id, 'failed', $error );
	}

	/**
	 * Persist delivery result metadata.
	 *
	 * @param int                  $post_id Email log post ID.
	 * @param array<string, mixed> $result  Relay mailer result.
	 * @return void
	 */
	private function apply_result_metadata( int $post_id, array $result ): void {
		foreach ( array( 'smtp_host', 'from_email', 'from_name' ) as $key ) {
			if ( isset( $result[ $key ] ) ) {
				$this->post_type->update_meta( $post_id, $key, (string) $result[ $key ] );
			}
		}

		if ( isset( $result['reply_to'] ) ) {
			$reply_to = (string) $result['reply_to'];
			if ( '' !== $reply_to ) {
				$this->post_type->update_meta( $post_id, 'reply_to', array( $reply_to ) );
			}
		}
	}

	/**
	 * Schedule a queue processing attempt.
	 *
	 * @param int $post_id   Email log post ID.
	 * @param int $timestamp Unix timestamp.
	 * @return true|\WP_Error
	 */
	private function schedule_attempt( int $post_id, int $timestamp ): true|\WP_Error {
		$result = wp_schedule_single_event( $timestamp, $this->cron_hook, array( $post_id ), true );

		if ( true === $result ) {
			return true;
		}

		return $result;
	}

	/**
	 * Normalize wp_mail() arguments for log storage and later delivery.
	 *
	 * @param array<string, mixed> $atts wp_mail() arguments.
	 * @return array<string, mixed>
	 */
	private function normalize_mail_data( array $atts ): array {
		$headers = $this->parse_headers( $atts['headers'] ?? array() );

		return array(
			'to'           => $this->normalize_address_list( $atts['to'] ?? array() ),
			'subject'      => (string) ( $atts['subject'] ?? '' ),
			'message'      => (string) ( $atts['message'] ?? '' ),
			'headers'      => $headers['headers'],
			'cc'           => $headers['cc'],
			'bcc'          => $headers['bcc'],
			'reply_to'     => $headers['reply_to'],
			'content_type' => $headers['content_type'],
			'charset'      => $headers['charset'],
			'attachments'  => $this->normalize_path_list( $atts['attachments'] ?? array() ),
			'embeds'       => $this->normalize_embeds( $atts['embeds'] ?? array() ),
		);
	}

	/**
	 * Parse headers into delivery buckets.
	 *
	 * @param mixed $raw_headers Raw wp_mail headers.
	 * @return array<string, mixed>
	 */
	private function parse_headers( mixed $raw_headers ): array {
		$headers = array(
			'headers'      => array(),
			'cc'           => array(),
			'bcc'          => array(),
			'reply_to'     => array(),
			'content_type' => 'text/plain',
			'charset'      => get_bloginfo( 'charset' ),
		);

		if ( empty( $raw_headers ) ) {
			return $headers;
		}

		$lines = is_array( $raw_headers )
		? $raw_headers
		: explode( "\n", str_replace( "\r\n", "\n", (string) $raw_headers ) );

		foreach ( $lines as $key => $line ) {
			if ( is_string( $key ) ) {
				$name    = trim( $key );
				$content = trim( (string) $line );
			} else {
				$line = trim( (string) $line );
				if ( '' === $line || ! str_contains( $line, ':' ) ) {
					continue;
				}

				list( $name, $content ) = explode( ':', $line, 2 );
				$name                   = trim( $name );
				$content                = trim( $content );
			}

			if ( '' === $name || '' === $content ) {
				continue;
			}

			switch ( strtolower( $name ) ) {
				case 'from':
					break;
				case 'cc':
					$headers['cc'] = array_merge( $headers['cc'], $this->normalize_address_list( $content ) );
					break;
				case 'bcc':
					$headers['bcc'] = array_merge( $headers['bcc'], $this->normalize_address_list( $content ) );
					break;
				case 'reply-to':
					$headers['reply_to'] = array_merge( $headers['reply_to'], $this->normalize_address_list( $content ) );
					break;
				case 'content-type':
					$this->apply_content_type_header( $headers, $content );
					break;
				default:
					$headers['headers'][] = array(
						'name'  => sanitize_key( $name ),
						'value' => sanitize_text_field( $content ),
					);
					break;
			}
		}

		return $headers;
	}

	/**
	 * Apply a Content-Type header to parsed headers.
	 *
	 * @param array<string, mixed> $headers Parsed headers.
	 * @param string              $content Header value.
	 * @return void
	 */
	private function apply_content_type_header( array &$headers, string $content ): void {
		if ( str_contains( $content, ';' ) ) {
			list( $type, $parameters ) = explode( ';', $content, 2 );
			$headers['content_type']   = sanitize_text_field( trim( $type ) );

			if ( preg_match( '/charset=["\']?([^;"\']+)/i', $parameters, $matches ) ) {
				$headers['charset'] = sanitize_text_field( trim( $matches[1] ) );
			}

			return;
		}

		$headers['content_type'] = sanitize_text_field( $content );
	}

	/**
	 * Normalize email address lists.
	 *
	 * @param mixed $addresses Raw addresses.
	 * @return array<string>
	 */
	private function normalize_address_list( mixed $addresses ): array {
		if ( ! is_array( $addresses ) ) {
			$addresses = explode( ',', (string) $addresses );
		}

		$normalized = array();
		foreach ( $addresses as $address ) {
			$address = trim( (string) $address );
			if ( '' !== $address ) {
				$normalized[] = sanitize_text_field( $address );
			}
		}

		return array_values( array_unique( $normalized ) );
	}

	/**
	 * Normalize attachment paths.
	 *
	 * @param mixed $paths Raw attachment path input.
	 * @return array<string>
	 */
	private function normalize_path_list( mixed $paths ): array {
		if ( ! is_array( $paths ) ) {
			$paths = explode( "\n", str_replace( "\r\n", "\n", (string) $paths ) );
		}

		$normalized = array();
		foreach ( $paths as $path ) {
			$path = trim( (string) $path );
			if ( '' !== $path ) {
				$normalized[] = $path;
			}
		}

		return $normalized;
	}

	/**
	 * Normalize embedded image definitions.
	 *
	 * @param mixed $embeds Raw embed input.
	 * @return array<int, mixed>
	 */
	private function normalize_embeds( mixed $embeds ): array {
		if ( ! is_array( $embeds ) ) {
			return $this->normalize_path_list( $embeds );
		}

		return array_values( $embeds );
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

			if ( '' === $email ) {
				continue;
			}

			$formatted[] = '' !== $name ? sprintf( '%s <%s>', $name, $email ) : $email;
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

			if ( '' === $name || '' === $value ) {
				continue;
			}

			$formatted[] = array(
				'name'  => $name,
				'value' => $value,
			);
		}

		return $formatted;
	}

	/**
	 * Format PHPMailer attachment rows for log storage.
	 *
	 * @param array<int, array<int, mixed>> $attachments PHPMailer attachments.
	 * @param string                        $disposition Attachment disposition to include.
	 * @return array<int, array<string, string|bool>>
	 */
	private function format_phpmailer_attachments( array $attachments, string $disposition ): array {
		$formatted = array();

		foreach ( $attachments as $attachment ) {
			if ( (string) ( $attachment[6] ?? '' ) !== $disposition ) {
				continue;
			}

			$is_string = (bool) ( $attachment[5] ?? false );
			$raw_path  = (string) ( $attachment[0] ?? '' );

			$formatted[] = array(
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode binary string attachment payloads safely for JSON post meta storage.
				'path'                 => $is_string ? base64_encode( $raw_path ) : $raw_path,
				'filename'             => (string) ( $attachment[1] ?? '' ),
				'name'                 => (string) ( $attachment[2] ?? '' ),
				'encoding'             => (string) ( $attachment[3] ?? '' ),
				'type'                 => (string) ( $attachment[4] ?? '' ),
				'is_string_attachment' => $is_string,
				'is_base64'            => $is_string,
				'disposition'          => (string) ( $attachment[6] ?? '' ),
				'cid'                  => (string) ( $attachment[7] ?? '' ),
			);
		}

		return $formatted;
	}

	/**
	 * Determine the effective Reply-To list.
	 *
	 * @param array<string> $message_reply_to Reply-To addresses from message headers.
	 * @param string        $default_reply_to Configured default Reply-To.
	 * @return array<string>
	 */
	private function get_effective_reply_to( array $message_reply_to, string $default_reply_to ): array {
		if ( '' !== $default_reply_to ) {
			return array( $default_reply_to );
		}

		return $message_reply_to;
	}
}
