<?php
/**
 * SMTP Relay feature.
 *
 * @package PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\PostTypes\Email_Log_Post_Type;

/**
 * Feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Feature slug.
	 */
	public const FEATURE_SLUG = 'microsoft-exchange-smtp-relay';

	/**
	 * Cron hook for processing one queued email.
	 */
	public const CRON_HOOK = 'pwmisc_exchange_smtp_send_email';

	/**
	 * Cron hook for log retention cleanup.
	 */
	public const CLEANUP_CRON_HOOK = 'pwmisc_exchange_smtp_cleanup_logs';

	/**
	 * Email log retention period in days.
	 */
	public const RETENTION_DAYS = 14;

	private Email_Log_Post_Type $post_type;

	private Relay_Mailer $mailer;

	private Email_Queue $queue;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->post_type = new Email_Log_Post_Type( self::RETENTION_DAYS );
		$this->mailer    = new Relay_Mailer( $this->post_type );
		$this->queue     = new Email_Queue( $this->post_type, $this->mailer, self::CRON_HOOK );
	}

	/**
	 * Register frontend and shared hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		$this->post_type->register_hooks();
		add_action( 'init', array( $this, 'ensure_cleanup_cron' ) );
		add_filter( 'wp_mail_from', array( $this, 'filter_mail_from' ), 9999 );
		add_filter( 'wp_mail_from_name', array( $this, 'filter_mail_from_name' ), 9999 );
		add_action( 'phpmailer_init', array( $this, 'replace_phpmailer' ), 9999, 1 );
		add_action( self::CRON_HOOK, array( $this->queue, 'process_log' ) );
		add_action( self::CLEANUP_CRON_HOOK, array( $this->post_type, 'cleanup_old_logs' ) );
		add_action( 'pwmisc_feature_deactivated', array( $this, 'handle_deactivation' ) );
	}

	/**
	 * Apply the configured relay From address before wp_mail() validates the default host address.
	 *
	 * @param mixed $from_email Default From email address.
	 * @return mixed
	 */
	public function filter_mail_from( mixed $from_email ): mixed {
		$configured = $this->mailer->get_effective_config()['from_email'];

		return '' !== $configured && is_email( $configured ) ? $configured : $from_email;
	}

	/**
	 * Apply the configured relay From name before wp_mail() builds PHPMailer.
	 *
	 * @param mixed $from_name Default From display name.
	 * @return mixed
	 */
	public function filter_mail_from_name( mixed $from_name ): mixed {
		$configured = $this->mailer->get_effective_config()['from_name'];

		return '' !== $configured ? $configured : $from_name;
	}

	/**
	 * Replace WordPress' PHPMailer instance with a queueing mailer.
	 *
	 * @param mixed $phpmailer PHPMailer instance.
	 * @return void
	 */
	public function replace_phpmailer( mixed &$phpmailer ): void {
		if ( ! $phpmailer instanceof \PHPMailer\PHPMailer\PHPMailer || $phpmailer instanceof Queue_PHPMailer ) {
			return;
		}

		$queue_phpmailer = new Queue_PHPMailer( $this->queue );
		$queue_phpmailer->copy_from( $phpmailer );
		$phpmailer = $queue_phpmailer;
	}

	/**
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		add_action( 'admin_menu', array( new Admin_Email_Log_Page( $this->post_type ), 'register_menu_page' ) );
	}

	/**
	 * Ensure daily cleanup is scheduled.
	 *
	 * @return void
	 */
	public function ensure_cleanup_cron(): void {
		if ( false === wp_next_scheduled( self::CLEANUP_CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_CRON_HOOK );
		}
	}

	/**
	 * Unschedule cron events when the feature is deactivated.
	 *
	 * @param mixed $slug Deactivated feature slug.
	 * @return void
	 */
	public function handle_deactivation( mixed $slug ): void {
		if ( self::FEATURE_SLUG !== $slug ) {
			return;
		}

		wp_unschedule_hook( self::CLEANUP_CRON_HOOK );
		wp_unschedule_hook( self::CRON_HOOK );
	}
}
