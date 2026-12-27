<?php
/**
 * Queueing PHPMailer replacement.
 *
 * @package PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay;

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * PHPMailer subclass whose send() call queues the prepared message.
 */
class Queue_PHPMailer extends \WP_PHPMailer {

	/**
	 * Constructor.
	 *
	 * @param Email_Queue $queue Email queue service.
	 */
	public function __construct(
		private Email_Queue $queue,
	) {
		parent::__construct( true );
	}

	/**
	 * Copy prepared message state from WordPress' PHPMailer instance.
	 *
	 * @param PHPMailer $source Source PHPMailer instance.
	 * @return void
	 */
	public function copy_from( PHPMailer $source ): void {
		$this->Priority    = $source->Priority;
		$this->CharSet     = $source->CharSet;
		$this->ContentType = $source->ContentType;
		$this->Encoding    = $source->Encoding;
		$this->From        = $source->From;
		$this->FromName    = $source->FromName;
		$this->Sender      = $source->Sender;
		$this->Subject     = $source->Subject;
		$this->Body        = $source->Body;
		$this->AltBody     = $source->AltBody;
		$this->Ical        = $source->Ical;
		$this->WordWrap    = $source->WordWrap;
		$this->MessageID   = $source->MessageID;

		$this->copy_addresses( $source->getToAddresses(), 'addAddress' );
		$this->copy_addresses( $source->getCcAddresses(), 'addCC' );
		$this->copy_addresses( $source->getBccAddresses(), 'addBCC' );
		$this->copy_addresses( $source->getReplyToAddresses(), 'addReplyTo' );
		$this->copy_headers( $source->getCustomHeaders() );
		$this->copy_attachments( $source->getAttachments() );
	}

	/**
	 * Queue the message instead of sending synchronously.
	 *
	 * @return bool
	 * @throws Exception When the message cannot be queued.
	 */
	public function send(): bool {
		$result = $this->queue->queue_phpmailer( $this );

		if ( is_wp_error( $result ) ) {
			throw new Exception( esc_html( $result->get_error_message() ) );
		}

		return true;
	}

	/**
	 * Copy address rows.
	 *
	 * @param array<int, array<int, string>> $addresses PHPMailer address rows.
	 * @param string                         $method    Add method.
	 * @return void
	 */
	private function copy_addresses( array $addresses, string $method ): void {
		foreach ( $addresses as $address ) {
			try {
				$this->{$method}( (string) ( $address[0] ?? '' ), (string) ( $address[1] ?? '' ) );
			} catch ( Exception $e ) {
				continue;
			}
		}
	}

	/**
	 * Copy custom headers.
	 *
	 * @param array<int, array<int, string>> $headers PHPMailer custom headers.
	 * @return void
	 */
	private function copy_headers( array $headers ): void {
		foreach ( $headers as $header ) {
			try {
				$this->addCustomHeader( (string) ( $header[0] ?? '' ), (string) ( $header[1] ?? '' ) );
			} catch ( Exception $e ) {
				continue;
			}
		}
	}

	/**
	 * Copy attachments and embedded files.
	 *
	 * @param array<int, array<int, mixed>> $attachments PHPMailer attachments.
	 * @return void
	 */
	private function copy_attachments( array $attachments ): void {
		foreach ( $attachments as $attachment ) {
			$path        = (string) ( $attachment[0] ?? '' );
			$name        = (string) ( $attachment[2] ?? '' );
			$encoding    = (string) ( $attachment[3] ?? PHPMailer::ENCODING_BASE64 );
			$type        = (string) ( $attachment[4] ?? '' );
			$disposition = (string) ( $attachment[6] ?? 'attachment' );

			try {
				if ( 'inline' === $disposition ) {
					if ( true === (bool) ( $attachment[5] ?? false ) ) {
						$this->addStringEmbeddedImage(
							$path,
							(string) ( $attachment[7] ?? $name ),
							$name,
							$encoding,
							$type,
							$disposition
						);
					} else {
						$this->addEmbeddedImage(
							$path,
							(string) ( $attachment[7] ?? $name ),
							$name,
							$encoding,
							$type,
							$disposition
						);
					}
				} elseif ( true === (bool) ( $attachment[5] ?? false ) ) {
					$this->addStringAttachment( $path, $name, $encoding, $type, $disposition );
				} else {
					$this->addAttachment( $path, $name, $encoding, $type, $disposition );
				}
			} catch ( Exception $e ) {
				continue;
			}
		}
	}
}
