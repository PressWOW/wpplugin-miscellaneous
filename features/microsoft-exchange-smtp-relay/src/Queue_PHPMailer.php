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
	 * Scalar PHPMailer properties copied from WordPress' prepared instance.
	 *
	 * @var array<int, string>
	 */
	private const SCALAR_PROPS = array(
		'Priority',
		'CharSet',
		'ContentType',
		'Encoding',
		'From',
		'FromName',
		'Sender',
		'Subject',
		'Body',
		'AltBody',
		'Ical',
		'WordWrap',
		'MessageID',
	);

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
		foreach ( self::SCALAR_PROPS as $prop ) {
			$this->{$prop} = $source->{$prop};
		}

		$this->copy_addresses( $source->getToAddresses(), 'addAddress' );
		$this->copy_addresses( $source->getCcAddresses(), 'addCC' );
		$this->copy_addresses( $source->getBccAddresses(), 'addBCC' );
		$this->copy_addresses( $source->getReplyToAddresses(), 'addReplyTo' );

		foreach ( $source->getCustomHeaders() as $header ) {
			try {
				$this->addCustomHeader( (string) ( $header[0] ?? '' ), (string) ( $header[1] ?? '' ) );
			} catch ( Exception ) {
				continue;
			}
		}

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
			} catch ( Exception ) {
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
			$is_string   = (bool) ( $attachment[5] ?? false );
			$disposition = (string) ( $attachment[6] ?? 'attachment' );

			try {
				if ( 'inline' === $disposition ) {
					$cid = (string) ( $attachment[7] ?? $name );
					if ( $is_string ) {
						$this->addStringEmbeddedImage( $path, $cid, $name, $encoding, $type, $disposition );
					} else {
						$this->addEmbeddedImage( $path, $cid, $name, $encoding, $type, $disposition );
					}
				} elseif ( $is_string ) {
					$this->addStringAttachment( $path, $name, $encoding, $type, $disposition );
				} else {
					$this->addAttachment( $path, $name, $encoding, $type, $disposition );
				}
			} catch ( Exception ) {
				continue;
			}
		}
	}
}
