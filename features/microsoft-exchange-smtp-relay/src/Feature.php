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

	/**
	 * Email log post type service.
	 *
	 * @var Email_Log_Post_Type
	 */
	private Email_Log_Post_Type $post_type;

	/**
	 * Relay mailer service.
	 *
	 * @var Relay_Mailer
	 */
	private Relay_Mailer $mailer;

	/**
	 * Queue service.
	 *
	 * @var Email_Queue
	 */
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
		add_action( 'phpmailer_init', array( $this, 'replace_phpmailer' ), 9999, 1 );
		add_action( self::CRON_HOOK, array( $this->queue, 'process_log' ) );
		add_action( self::CLEANUP_CRON_HOOK, array( $this->post_type, 'cleanup_old_logs' ) );
		add_action( 'update_option_pwmisc_active_features', array( $this, 'handle_deactivation' ), 10, 2 );
	}

	/**
	 * Replace WordPress' PHPMailer instance with a queueing mailer.
	 *
	 * This mirrors the interception layer used by the Resend plugin: WordPress
	 * fully prepares PHPMailer first, then this feature swaps the object by
	 * reference so the later send() call queues the message.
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
		$admin_page = new Admin_Email_Log_Page( $this->post_type );
		add_action( 'admin_menu', array( $admin_page, 'register_menu_page' ) );
	}

	/**
	 * Ensure daily cleanup is scheduled.
	 *
	 * @return void
	 */
	public function ensure_cleanup_cron(): void {
		if ( false !== wp_next_scheduled( self::CLEANUP_CRON_HOOK ) ) {
			return;
		}

		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_CRON_HOOK );
	}

	/**
	 * Unschedule cron events when the feature is deactivated.
	 *
	 * @param mixed $old_value Previous active feature slugs.
	 * @param mixed $new_value New active feature slugs.
	 * @return void
	 */
	public function handle_deactivation( mixed $old_value, mixed $new_value = array() ): void {
		if ( ! is_array( $old_value ) || ! is_array( $new_value ) ) {
			return;
		}

		if ( ! in_array( self::FEATURE_SLUG, $old_value, true ) || in_array( self::FEATURE_SLUG, $new_value, true ) ) {
			return;
		}

		wp_unschedule_hook( self::CLEANUP_CRON_HOOK );
		wp_unschedule_hook( self::CRON_HOOK );
	}
}
