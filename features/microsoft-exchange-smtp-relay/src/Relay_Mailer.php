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
	 * Setting defaults.
	 *
	 * @var array<string, string>
	 */
	private const SETTING_KEYS = array(
		'from_name'  => 'pwmisc_exchange_smtp_from_name',
		'from_email' => 'pwmisc_exchange_smtp_from_email',
		'reply_to'   => 'pwmisc_exchange_smtp_reply_to',
		'smtp_host'  => 'pwmisc_exchange_smtp_host',
		'smtp_port'  => 'pwmisc_exchange_smtp_port',
	);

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
		$from_name  = $this->get_string_setting( self::SETTING_KEYS['from_name'], (string) get_bloginfo( 'name' ) );
		$from_email = $this->get_string_setting( self::SETTING_KEYS['from_email'], $this->get_default_from_email() );
		$reply_to   = sanitize_email( $this->get_string_setting( self::SETTING_KEYS['reply_to'], '' ) );
		$smtp_host  = $this->sanitize_host( $this->get_string_setting( self::SETTING_KEYS['smtp_host'], '' ) );
		$smtp_port  = $this->get_smtp_port();

		return array(
			'from_name'  => sanitize_text_field( $from_name ),
			'from_email' => sanitize_email( $from_email ),
			'reply_to'   => $reply_to,
			'smtp_host'  => $smtp_host,
			'smtp_port'  => (string) $smtp_port,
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
		if ( ! $post || Email_Log_Post_Type::POST_TYPE !== $post->post_type ) {
			return $this->failure_result( __( 'Email log entry was not found.', 'presswow-miscellaneous' ) );
		}

		$config = $this->get_effective_config();
		if ( ! is_email( $config['from_email'] ) ) {
			return $this->failure_result(
				__( 'The configured From email address is invalid.', 'presswow-miscellaneous' ),
				$config
			);
		}

		if ( '' === $config['smtp_host'] ) {
			return $this->failure_result(
				__( 'The SMTP host is not configured or is invalid.', 'presswow-miscellaneous' ),
				$config
			);
		}

		$to = $this->post_type->get_meta( $post_id, 'to', array() );
		if ( empty( $to ) || 0 === $this->count_valid_addresses( $to ) ) {
			return $this->failure_result(
				__( 'The email has no valid recipients.', 'presswow-miscellaneous' ),
				$config
			);
		}

		$this->load_phpmailer();

		$phpmailer             = new \WP_PHPMailer( true );
		$phpmailer::$validator = static function ( string $email ): bool {
			return (bool) is_email( $email );
		};

		try {
			$this->configure_transport( $phpmailer, $config );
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
	 * Configure SMTP transport.
	 *
	 * @param \WP_PHPMailer        $phpmailer PHPMailer instance.
	 * @param array<string,string> $config    Relay config.
	 * @return void
	 */
	private function configure_transport( \WP_PHPMailer $phpmailer, array $config ): void {
		$phpmailer->isSMTP();
		$phpmailer->Host        = $config['smtp_host'];
		$phpmailer->Port        = (int) $config['smtp_port'];
		$phpmailer->SMTPAuth    = false;
		$phpmailer->SMTPSecure  = PHPMailer::ENCRYPTION_STARTTLS;
		$phpmailer->SMTPAutoTLS = true;
		$phpmailer->Timeout     = 20;
	}

	/**
	 * Configure sender, recipients, headers, and body.
	 *
	 * @param \WP_PHPMailer        $phpmailer PHPMailer instance.
	 * @param \WP_Post             $post      Email log post.
	 * @param int                  $post_id   Email log post ID.
	 * @param array<string,string> $config    Relay config.
	 * @return void
	 * @throws Exception When PHPMailer rejects message data.
	 */
	private function configure_message( \WP_PHPMailer $phpmailer, \WP_Post $post, int $post_id, array $config ): void {
		$phpmailer->setFrom( $config['from_email'], $config['from_name'], false );

		$this->add_addresses( $phpmailer, 'addAddress', $this->post_type->get_meta( $post_id, 'to', array() ) );
		$this->add_addresses( $phpmailer, 'addCc', $this->post_type->get_meta( $post_id, 'cc', array() ) );
		$this->add_addresses( $phpmailer, 'addBcc', $this->post_type->get_meta( $post_id, 'bcc', array() ) );

		$reply_to = '' !== $config['reply_to']
		? array( $config['reply_to'] )
		: $this->post_type->get_meta( $post_id, 'reply_to', array() );
		$this->add_addresses( $phpmailer, 'addReplyTo', $reply_to );

		$phpmailer->Subject = $post->post_title;
		$phpmailer->Body    = $post->post_content;

		$content_type           = (string) $this->post_type->get_meta( $post_id, 'content_type', 'text/plain' );
		$content_type           = apply_filters( 'wp_mail_content_type', $content_type );
		$phpmailer->ContentType = $content_type;
		if ( 'text/html' === strtolower( $content_type ) ) {
			$phpmailer->isHTML( true );
		}

		$charset            = (string) $this->post_type->get_meta( $post_id, 'charset', get_bloginfo( 'charset' ) );
		$phpmailer->CharSet = apply_filters( 'wp_mail_charset', $charset );

		$this->add_custom_headers( $phpmailer, $this->post_type->get_meta( $post_id, 'headers', array() ) );
		$this->add_attachments( $phpmailer, $this->post_type->get_meta( $post_id, 'attachments', array() ) );
		$this->add_embeds( $phpmailer, $this->post_type->get_meta( $post_id, 'embeds', array() ) );
	}

	/**
	 * Add address list to PHPMailer.
	 *
	 * @param \WP_PHPMailer $phpmailer PHPMailer instance.
	 * @param string        $method    PHPMailer add method.
	 * @param mixed         $addresses Address list.
	 * @return void
	 */
	private function add_addresses( \WP_PHPMailer $phpmailer, string $method, mixed $addresses ): void {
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
			} catch ( Exception $e ) {
				continue;
			}
		}
	}

	/**
	 * Count valid addresses in a list.
	 *
	 * @param mixed $addresses Address list.
	 * @return int
	 */
	private function count_valid_addresses( mixed $addresses ): int {
		if ( ! is_array( $addresses ) ) {
			return 0;
		}

		$count = 0;
		foreach ( $addresses as $address ) {
			if ( null !== $this->parse_mailbox( (string) $address ) ) {
				++$count;
			}
		}

		return $count;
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
		if ( ! is_email( $email ) ) {
			return null;
		}

		return array(
			'email' => $email,
			'name'  => sanitize_text_field( $name ),
		);
	}

	/**
	 * Add custom headers.
	 *
	 * @param \WP_PHPMailer $phpmailer PHPMailer instance.
	 * @param mixed         $headers   Header list.
	 * @return void
	 */
	private function add_custom_headers( \WP_PHPMailer $phpmailer, mixed $headers ): void {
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
			} catch ( Exception $e ) {
				continue;
			}
		}
	}

	/**
	 * Add attachments.
	 *
	 * @param \WP_PHPMailer $phpmailer   PHPMailer instance.
	 * @param mixed         $attachments Attachment paths.
	 * @return void
	 */
	private function add_attachments( \WP_PHPMailer $phpmailer, mixed $attachments ): void {
		if ( ! is_array( $attachments ) ) {
			return;
		}

		foreach ( $attachments as $attachment ) {
			try {
				if ( is_array( $attachment ) ) {
					$path        = (string) ( $attachment['path'] ?? '' );
					$name        = (string) ( $attachment['name'] ?? '' );
					$encoding    = (string) ( $attachment['encoding'] ?? PHPMailer::ENCODING_BASE64 );
					$type        = (string) ( $attachment['type'] ?? '' );
					$disposition = (string) ( $attachment['disposition'] ?? 'attachment' );

					if ( true === (bool) ( $attachment['is_string_attachment'] ?? false ) ) {
						if ( true === (bool) ( $attachment['is_base64'] ?? false ) ) {
							// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode stored binary string attachment payload.
							$decoded = base64_decode( $path, true );
							if ( false === $decoded ) {
								continue;
							}
							$path = $decoded;
						}

						$phpmailer->addStringAttachment( $path, $name, $encoding, $type, $disposition );
					} else {
						$phpmailer->addAttachment( $path, $name, $encoding, $type, $disposition );
					}
				} else {
					$path = (string) $attachment;
					if ( '' !== $path ) {
						$phpmailer->addAttachment( $path );
					}
				}
			} catch ( Exception $e ) {
				continue;
			}
		}
	}

	/**
	 * Add embedded images.
	 *
	 * @param \WP_PHPMailer $phpmailer PHPMailer instance.
	 * @param mixed         $embeds    Embed paths.
	 * @return void
	 */
	private function add_embeds( \WP_PHPMailer $phpmailer, mixed $embeds ): void {
		if ( ! is_array( $embeds ) ) {
			return;
		}

		foreach ( $embeds as $key => $embed ) {
			$path      = is_array( $embed ) ? (string) ( $embed['path'] ?? '' ) : (string) $embed;
			$is_string = is_array( $embed ) && true === (bool) ( $embed['is_string_attachment'] ?? false );
			if ( '' === $path ) {
				continue;
			}

			if ( $is_string && true === (bool) ( $embed['is_base64'] ?? false ) ) {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode stored binary inline attachment payload.
				$decoded = base64_decode( $path, true );
				if ( false === $decoded ) {
					continue;
				}
				$path = $decoded;
			}

			$default_name = $is_string ? (string) ( $embed['cid'] ?? $key ) : basename( $path );

			$embed_args = apply_filters(
				'wp_mail_embed_args',
				array(
					'path'        => $path,
					'cid'         => is_array( $embed ) ? (string) ( $embed['cid'] ?? $key ) : (string) $key,
					'name'        => is_array( $embed ) ? (string) ( $embed['name'] ?? $default_name ) : $default_name,
					'encoding'    => is_array( $embed ) ? (string) ( $embed['encoding'] ?? 'base64' ) : 'base64',
					'type'        => is_array( $embed ) ? (string) ( $embed['type'] ?? '' ) : '',
					'disposition' => is_array( $embed ) ? (string) ( $embed['disposition'] ?? 'inline' ) : 'inline',
				)
			);

			try {
				if ( $is_string ) {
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
			} catch ( Exception $e ) {
				continue;
			}
		}
	}

	/**
	 * Load WordPress' PHPMailer classes.
	 *
	 * @return void
	 */
	private function load_phpmailer(): void {
		if ( ! class_exists( PHPMailer::class ) ) {
			require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
			require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
			require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		}

		if ( ! class_exists( '\WP_PHPMailer' ) ) {
			require_once ABSPATH . WPINC . '/class-wp-phpmailer.php';
		}
	}

	/**
	 * Get a string setting with fallback.
	 *
	 * @param string $key     Option key.
	 * @param string $default_value Default value.
	 * @return string
	 */
	private function get_string_setting( string $key, string $default_value ): string {
		$value = Feature_Settings::get_value( 'pwmisc_feature_microsoft_exchange_smtp_relay_settings', $key, $default_value );
		$value = is_string( $value ) ? trim( $value ) : '';

		return '' !== $value ? $value : $default_value;
	}

	/**
	 * Get the configured SMTP port.
	 *
	 * @return int
	 */
	private function get_smtp_port(): int {
		$value = Feature_Settings::get_value(
			'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
			self::SETTING_KEYS['smtp_port'],
			25
		);
		$port  = filter_var( $value, FILTER_VALIDATE_INT );

		return false !== $port && $port >= 1 && $port <= 65535 ? $port : 25;
	}

	/**
	 * Get the default From email.
	 *
	 * @return string
	 */
	private function get_default_from_email(): string {
		$domain = $this->get_site_domain();

		return '' !== $domain ? 'wordpress@' . $domain : '';
	}

	/**
	 * Get the WordPress site domain.
	 *
	 * @return string
	 */
	private function get_site_domain(): string {
		$host = (string) wp_parse_url( network_home_url(), PHP_URL_HOST );
		$host = strtolower( $host );

		if ( str_starts_with( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}

		return $this->sanitize_host( $host );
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
