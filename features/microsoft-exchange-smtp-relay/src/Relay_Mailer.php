<?php
/**
 * SMTP relay mailer.
 *
 * @package PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay;

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;
use PressWOW\Miscellaneous\Admin\Feature_Settings;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\PostTypes\Email_Log_Post_Type;

/**
 * Sends queued email logs through a configured SMTP relay.
 */
class Relay_Mailer {

	/**
	 * Feature settings option name.
	 */
	private const OPTION_NAME = 'pwmisc_feature_microsoft_exchange_smtp_relay_settings';

	/**
	 * Constructor.
	 *
	 * @param Email_Log_Post_Type $post_type Email log storage.
	 */
	public function __construct(
		private Email_Log_Post_Type $post_type,
	) {}

	/**
	 * Get the current effective relay configuration.
	 *
	 * @return array<string, string>
	 */
	public function get_effective_config(): array {
		$host   = $this->sanitize_host( (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) );
		$domain = str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;
		$port   = filter_var( Feature_Settings::get_value( self::OPTION_NAME, 'pwmisc_exchange_smtp_port', 25 ), FILTER_VALIDATE_INT );

		return array(
			'from_name'  => sanitize_text_field( $this->get_string_setting( 'pwmisc_exchange_smtp_from_name', (string) get_bloginfo( 'name' ) ) ),
			'from_email' => sanitize_email( $this->get_string_setting( 'pwmisc_exchange_smtp_from_email', '' !== $domain ? 'wordpress@' . $domain : '' ) ),
			'reply_to'   => sanitize_email( $this->get_string_setting( 'pwmisc_exchange_smtp_reply_to', '' ) ),
			'smtp_host'  => $this->sanitize_host( $this->get_string_setting( 'pwmisc_exchange_smtp_host', '' ) ),
			'smtp_port'  => (string) ( false !== $port && $port >= 1 && $port <= 65535 ? $port : 25 ),
		);
	}

	/**
	 * Send one queued email log.
	 *
	 * @param int $post_id Email log post ID.
	 * @return array<string, mixed>
	 */
	public function send_log( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || Email_Log_Post_Type::POST_TYPE !== $post->post_type ) {
			return $this->failure_result( __( 'Email log entry was not found.', 'presswow-miscellaneous' ) );
		}

		$config = $this->get_effective_config();
		if ( ! is_email( $config['from_email'] ) ) {
			return $this->failure_result( __( 'The configured From email address is invalid.', 'presswow-miscellaneous' ), $config );
		}

		if ( '' === $config['smtp_host'] ) {
			return $this->failure_result( __( 'The SMTP host is not configured or is invalid.', 'presswow-miscellaneous' ), $config );
		}

		$to = $this->post_type->get_meta( $post_id, 'to', array() );
		if ( ! is_array( $to ) || array() === array_filter( $to, fn( mixed $addr ): bool => null !== $this->parse_mailbox( (string) $addr ) ) ) {
			return $this->failure_result( __( 'The email has no valid recipients.', 'presswow-miscellaneous' ), $config );
		}

		$phpmailer = $this->create_phpmailer();

		try {
			$phpmailer->isSMTP();
			$phpmailer->Host        = $config['smtp_host'];
			$phpmailer->Port        = (int) $config['smtp_port'];
			$phpmailer->SMTPAuth    = false;
			$phpmailer->SMTPSecure  = PHPMailer::ENCRYPTION_STARTTLS;
			$phpmailer->SMTPAutoTLS = true;
			$phpmailer->Timeout     = 20;

			$this->configure_message( $phpmailer, $post, $post_id, $config );
			$phpmailer->send();
		} catch ( Exception $e ) {
			return $this->failure_result( $e->getMessage(), $config );
		}

		return array(
			'success'    => true,
			'error'      => '',
			'smtp_host'  => $config['smtp_host'],
			'from_email' => $config['from_email'],
			'from_name'  => $config['from_name'],
			'reply_to'   => $config['reply_to'],
		);
	}

	/**
	 * Instantiate a fresh PHPMailer transport for outgoing relay delivery.
	 *
	 * @return PHPMailer
	 */
	protected function create_phpmailer(): PHPMailer {
		if ( ! class_exists( PHPMailer::class ) ) {
			require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
			require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
			require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		}
		if ( ! class_exists( '\WP_PHPMailer' ) ) {
			require_once ABSPATH . WPINC . '/class-wp-phpmailer.php';
		}

		$phpmailer             = new \WP_PHPMailer( true );
		$phpmailer::$validator = static fn( string $email ): bool => (bool) is_email( $email );

		return $phpmailer;
	}

	/**
	 * Configure sender, recipients, headers, attachments, and body.
	 *
	 * @param PHPMailer            $phpmailer PHPMailer instance.
	 * @param \WP_Post             $post      Email log post.
	 * @param int                  $post_id   Email log post ID.
	 * @param array<string,string> $config    Relay config.
	 * @return void
	 * @throws Exception When PHPMailer rejects message data.
	 */
	private function configure_message( PHPMailer $phpmailer, \WP_Post $post, int $post_id, array $config ): void {
		$phpmailer->setFrom( $config['from_email'], $config['from_name'], false );

		$this->add_addresses( $phpmailer, 'addAddress', $this->post_type->get_meta( $post_id, 'to', array() ) );
		$this->add_addresses( $phpmailer, 'addCc', $this->post_type->get_meta( $post_id, 'cc', array() ) );
		$this->add_addresses( $phpmailer, 'addBcc', $this->post_type->get_meta( $post_id, 'bcc', array() ) );
		$this->add_addresses(
			$phpmailer,
			'addReplyTo',
			'' !== $config['reply_to'] ? array( $config['reply_to'] ) : $this->post_type->get_meta( $post_id, 'reply_to', array() )
		);

		$phpmailer->Subject     = $post->post_title;
		$phpmailer->Body        = $post->post_content;
		$content_type           = (string) apply_filters( 'wp_mail_content_type', (string) $this->post_type->get_meta( $post_id, 'content_type', 'text/plain' ) );
		$phpmailer->ContentType = $content_type;
		if ( 'text/html' === strtolower( $content_type ) ) {
			$phpmailer->isHTML( true );
		}

		$charset            = (string) $this->post_type->get_meta( $post_id, 'charset', get_bloginfo( 'charset' ) );
		$phpmailer->CharSet = (string) apply_filters( 'wp_mail_charset', $charset );

		$this->add_custom_headers( $phpmailer, $this->post_type->get_meta( $post_id, 'headers', array() ) );
		$this->add_attachments( $phpmailer, $this->post_type->get_meta( $post_id, 'attachments', array() ) );
		$this->add_embeds( $phpmailer, $this->post_type->get_meta( $post_id, 'embeds', array() ) );
	}

	/**
	 * Add an address list to PHPMailer.
	 *
	 * @param PHPMailer $phpmailer PHPMailer instance.
	 * @param string    $method    PHPMailer add method.
	 * @param mixed     $addresses Address list.
	 * @return void
	 */
	private function add_addresses( PHPMailer $phpmailer, string $method, mixed $addresses ): void {
		if ( ! is_array( $addresses ) ) {
			return;
		}

		foreach ( $addresses as $address ) {
			$mailbox = $this->parse_mailbox( (string) $address );
			if ( null === $mailbox ) {
				continue;
			}

			try {
				$phpmailer->{$method}( $mailbox['email'], $mailbox['name'] );
			} catch ( Exception ) {
				continue;
			}
		}
	}

	/**
	 * Parse a mailbox string into email and display name.
	 *
	 * @param string $address Mailbox string.
	 * @return array{email:string,name:string}|null
	 */
	private function parse_mailbox( string $address ): ?array {
		$address = trim( $address );
		if ( '' === $address ) {
			return null;
		}

		$name  = '';
		$email = $address;
		if ( preg_match( '/^(.*)<([^>]+)>$/', $address, $matches ) ) {
			$name  = trim( str_replace( '"', '', $matches[1] ) );
			$email = trim( $matches[2] );
		}

		$email = sanitize_email( $email );

		return is_email( $email )
		? array(
			'email' => $email,
			'name'  => sanitize_text_field( $name ),
		)
		: null;
	}

	/**
	 * Add custom headers.
	 *
	 * @param PHPMailer $phpmailer PHPMailer instance.
	 * @param mixed     $headers   Header list.
	 * @return void
	 */
	private function add_custom_headers( PHPMailer $phpmailer, mixed $headers ): void {
		if ( ! is_array( $headers ) ) {
			return;
		}

		foreach ( $headers as $header ) {
			if ( ! is_array( $header ) ) {
				continue;
			}

			$name  = (string) ( $header['name'] ?? '' );
			$value = (string) ( $header['value'] ?? '' );
			if ( '' === $name || '' === $value || in_array( $name, array( 'mime-version', 'x-mailer' ), true ) ) {
				continue;
			}

			try {
				$phpmailer->addCustomHeader( sprintf( '%1$s: %2$s', $name, $value ) );
			} catch ( Exception ) {
				continue;
			}
		}
	}

	/**
	 * Add structured attachments stored by Queue_PHPMailer.
	 *
	 * @param PHPMailer $phpmailer   PHPMailer instance.
	 * @param mixed     $attachments Attachment rows.
	 * @return void
	 */
	private function add_attachments( PHPMailer $phpmailer, mixed $attachments ): void {
		if ( ! is_array( $attachments ) ) {
			return;
		}

		foreach ( $attachments as $attachment ) {
			if ( ! is_array( $attachment ) ) {
				continue;
			}

			$payload = $this->decode_payload( $attachment );
			if ( null === $payload ) {
				continue;
			}

			$name        = (string) ( $attachment['name'] ?? '' );
			$encoding    = (string) ( $attachment['encoding'] ?? PHPMailer::ENCODING_BASE64 );
			$type        = (string) ( $attachment['type'] ?? '' );
			$disposition = (string) ( $attachment['disposition'] ?? 'attachment' );

			try {
				if ( $payload['is_string'] ) {
					$phpmailer->addStringAttachment( $payload['data'], $name, $encoding, $type, $disposition );
				} else {
					$phpmailer->addAttachment( $payload['data'], $name, $encoding, $type, $disposition );
				}
			} catch ( Exception ) {
				continue;
			}
		}
	}

	/**
	 * Add structured embedded images stored by Queue_PHPMailer.
	 *
	 * @param PHPMailer $phpmailer PHPMailer instance.
	 * @param mixed     $embeds    Embed rows.
	 * @return void
	 */
	private function add_embeds( PHPMailer $phpmailer, mixed $embeds ): void {
		if ( ! is_array( $embeds ) ) {
			return;
		}

		foreach ( $embeds as $key => $embed ) {
			if ( ! is_array( $embed ) ) {
				continue;
			}

			$payload = $this->decode_payload( $embed );
			if ( null === $payload ) {
				continue;
			}

			$cid          = (string) ( $embed['cid'] ?? $key );
			$default_name = $payload['is_string'] ? $cid : basename( $payload['data'] );
			$embed_args   = apply_filters(
				'wp_mail_embed_args',
				array(
					'path'        => $payload['data'],
					'cid'         => $cid,
					'name'        => (string) ( $embed['name'] ?? $default_name ),
					'encoding'    => (string) ( $embed['encoding'] ?? PHPMailer::ENCODING_BASE64 ),
					'type'        => (string) ( $embed['type'] ?? '' ),
					'disposition' => (string) ( $embed['disposition'] ?? 'inline' ),
				)
			);

			try {
				if ( $payload['is_string'] ) {
					$phpmailer->addStringEmbeddedImage(
						$embed_args['path'],
						$embed_args['cid'],
						$embed_args['name'],
						$embed_args['encoding'],
						$embed_args['type'],
						$embed_args['disposition']
					);
				} else {
					$phpmailer->addEmbeddedImage(
						$embed_args['path'],
						$embed_args['cid'],
						$embed_args['name'],
						$embed_args['encoding'],
						$embed_args['type'],
						$embed_args['disposition']
					);
				}
			} catch ( Exception ) {
				continue;
			}
		}
	}

	/**
	 * Decode a stored attachment or embed path/binary payload.
	 *
	 * @param array<string, mixed> $item Stored attachment/embed row.
	 * @return array{data: string, is_string: bool}|null
	 */
	private function decode_payload( array $item ): ?array {
		$path      = (string) ( $item['path'] ?? '' );
		$is_string = (bool) ( $item['is_string_attachment'] ?? false );
		if ( '' === $path && ! $is_string ) {
			return null;
		}

		if ( $is_string && (bool) ( $item['is_base64'] ?? false ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode stored binary attachment payload.
			$decoded = base64_decode( $path, true );
			if ( false === $decoded ) {
				return null;
			}
			$path = $decoded;
		}

		return array(
			'data'      => $path,
			'is_string' => $is_string,
		);
	}

	/**
	 * Get a non-empty string setting with fallback.
	 *
	 * @param string $key           Option key.
	 * @param string $default_value Fallback value.
	 * @return string
	 */
	private function get_string_setting( string $key, string $default_value ): string {
		$value = Feature_Settings::get_value( self::OPTION_NAME, $key, $default_value );
		$value = is_string( $value ) ? trim( $value ) : '';

		return '' !== $value ? $value : $default_value;
	}

	/**
	 * Sanitize a hostname.
	 *
	 * @param string $host Hostname.
	 * @return string
	 */
	private function sanitize_host( string $host ): string {
		$host = trim( strtolower( $host ) );
		if ( str_contains( $host, '://' ) ) {
			$parsed = wp_parse_url( $host, PHP_URL_HOST );
			$host   = is_string( $parsed ) ? $parsed : '';
		}

		$host = preg_replace( '/:\d+$/', '', $host ) ?? '';
		$host = explode( '/', $host, 2 )[0];
		$host = preg_replace( '/[^a-z0-9.-]/', '', $host ) ?? '';

		return trim( $host, '.-' );
	}

	/**
	 * Build a failure result.
	 *
	 * @param string                    $error  Error message.
	 * @param array<string,string>|null $config Optional config.
	 * @return array<string, mixed>
	 */
	private function failure_result( string $error, ?array $config = null ): array {
		$config = $config ?? $this->get_effective_config();

		return array(
			'success'    => false,
			'error'      => $error,
			'smtp_host'  => $config['smtp_host'] ?? '',
			'from_email' => $config['from_email'] ?? '',
			'from_name'  => $config['from_name'] ?? '',
			'reply_to'   => $config['reply_to'] ?? '',
		);
	}
}
