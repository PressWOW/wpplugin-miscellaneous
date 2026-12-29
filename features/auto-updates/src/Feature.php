<?php
/**
 * Auto Updates feature.
 *
 * Provides daily automatic updates for core, plugins, themes, and translations
 * with configurable delays and exclusion lists.
 *
 * @package PressWOW\Miscellaneous\Features\AutoUpdates
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\AutoUpdates;

use PressWOW\Miscellaneous\Admin\Feature_Settings;
use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;

/**
 * Auto Updates feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Feature settings option name.
	 */
	private const OPTION_NAME = 'pwmisc_feature_auto_updates_settings';

	/**
	 * Setting defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = array(
		'pwmisc_auto_updates_daily_time'        => '03:00',
		'pwmisc_auto_updates_core_major_delay'  => 1,
		'pwmisc_auto_updates_core_minor_delay'  => 0,
		'pwmisc_auto_updates_plugin_delay'      => 0,
		'pwmisc_auto_updates_theme_delay'       => 0,
		'pwmisc_auto_updates_translation_delay' => 0,
		'pwmisc_auto_updates_excluded_plugins'  => array(),
		'pwmisc_auto_updates_excluded_themes'   => array(),
	);

	/**
	 * Cron hook name.
	 */
	private const CRON_HOOK = 'pwmisc_auto_update_run';

	/**
	 * Option key for first-seen timestamps.
	 */
	private const FIRST_SEEN_OPTION = 'pwmisc_auto_updates_first_seen';

	/**
	 * Option key for the last scheduled time setting.
	 */
	private const SCHEDULED_TIME_OPTION = 'pwmisc_auto_updates_scheduled_time';

	/**
	 * Register WordPress hooks (frontend + admin).
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'add_option_' . self::OPTION_NAME, array( $this, 'ensure_cron_scheduled' ), 10, 0 );
		add_action( 'update_option_' . self::OPTION_NAME, array( $this, 'ensure_cron_scheduled' ), 10, 0 );
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			add_action( 'init', array( $this, 'ensure_cron_scheduled' ) );
		}
		add_action( self::CRON_HOOK, array( $this, 'execute_updates' ) );

		add_filter( 'automatic_updater_disabled', array( $this, 'block_default_auto_updates' ) );
		add_filter( 'allow_major_auto_core_updates', '__return_true' );
		add_filter( 'allow_minor_auto_core_updates', '__return_true' );
		add_filter( 'allow_dev_auto_core_updates', '__return_false' );

		add_filter( 'auto_update_plugin', array( $this, 'should_update_plugin' ), 10, 2 );
		add_filter( 'auto_update_theme', array( $this, 'should_update_theme' ), 10, 2 );
		add_filter( 'auto_update_translation', array( $this, 'should_update_translation' ), 10, 2 );
		add_filter( 'auto_update_core', array( $this, 'should_update_core' ), 10, 2 );

		add_filter( 'plugins_auto_update_enabled', '__return_false' );
		add_filter( 'themes_auto_update_enabled', '__return_false' );
		add_filter( 'auto_core_update_send_email', '__return_false' );
		add_filter( 'auto_plugin_update_send_email', '__return_false' );
		add_filter( 'auto_theme_update_send_email', '__return_false' );
		add_filter( 'send_core_update_notification_email', '__return_false' );

		add_action( 'pwmisc_feature_deactivated', array( $this, 'handle_deactivation' ) );
		add_action( 'set_site_transient_update_plugins', array( $this, 'track_plugin_first_seen' ) );
		add_action( 'set_site_transient_update_themes', array( $this, 'track_theme_first_seen' ) );
		add_action( 'set_site_transient_update_core', array( $this, 'track_core_first_seen' ) );
	}

	/**
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		add_action( 'admin_init', array( $this, 'ensure_cron_scheduled' ) );
		add_action( 'admin_init', array( $this, 'handle_run_now' ) );
		add_action( 'admin_notices', array( $this, 'show_update_notice' ) );
	}

	/**
	 * Execute automatic updates.
	 *
	 * @return void
	 */
	public function execute_updates(): void {
		if ( ! defined( 'PWMISC_DOING_AUTO_UPDATE' ) ) {
			define( 'PWMISC_DOING_AUTO_UPDATE', true );
		}

		foreach ( array( 'class-wp-upgrader.php', 'update.php', 'plugin.php', 'theme.php', 'file.php' ) as $file ) {
			require_once ABSPATH . 'wp-admin/includes/' . $file;
		}

		wp_update_plugins();
		wp_update_themes();
		wp_version_check();

		( new \WP_Automatic_Updater() )->run();
	}

	/**
	 * Block WordPress default auto-updates unless our cron is running.
	 *
	 * @return bool
	 */
	public function block_default_auto_updates(): bool {
		return ! ( defined( 'PWMISC_DOING_AUTO_UPDATE' ) && PWMISC_DOING_AUTO_UPDATE );
	}

	/**
	 * Filter whether a plugin should be auto-updated.
	 *
	 * @param mixed $update Whether to update.
	 * @param mixed $item   The plugin update object.
	 * @return mixed
	 */
	public function should_update_plugin( mixed $update, mixed $item ): mixed {
		return $this->should_update_package( $update, $item, 'plugin', 'pwmisc_auto_updates_excluded_plugins', 'pwmisc_auto_updates_plugin_delay' );
	}

	/**
	 * Filter whether a theme should be auto-updated.
	 *
	 * @param mixed $update Whether to update.
	 * @param mixed $item   The theme update object.
	 * @return mixed
	 */
	public function should_update_theme( mixed $update, mixed $item ): mixed {
		return $this->should_update_package( $update, $item, 'theme', 'pwmisc_auto_updates_excluded_themes', 'pwmisc_auto_updates_theme_delay' );
	}

	/**
	 * Filter whether a core update should be auto-installed.
	 *
	 * @param mixed $update Whether to update.
	 * @param mixed $item   The core update object.
	 * @return mixed
	 */
	public function should_update_core( mixed $update, mixed $item ): mixed {
		if ( ! defined( 'PWMISC_DOING_AUTO_UPDATE' ) || ! is_object( $item ) || ! is_string( $item->current ?? null ) ) {
			return $update;
		}

		$is_major    = $this->is_major_core_update( get_bloginfo( 'version' ), $item->current );
		$setting_key = $is_major ? 'pwmisc_auto_updates_core_major_delay' : 'pwmisc_auto_updates_core_minor_delay';

		return $this->is_delay_satisfied( 'core:' . ( $is_major ? 'major:' : 'minor:' ) . $item->current, (int) $this->get_setting( $setting_key ) );
	}

	/**
	 * Filter whether a translation should be auto-updated.
	 *
	 * @param mixed $update Whether to update.
	 * @param mixed $item   The translation update object.
	 * @return mixed
	 */
	public function should_update_translation( mixed $update, mixed $item ): mixed {
		if ( ! defined( 'PWMISC_DOING_AUTO_UPDATE' ) || ! is_object( $item ) || ! isset( $item->type, $item->slug, $item->language, $item->updated ) ) {
			return $update;
		}

		$key = sprintf(
			'translation:%s:%s:%s:%s',
			(string) $item->type,
			(string) $item->slug,
			(string) $item->language,
			(string) $item->updated
		);

		return $this->is_delay_satisfied( $key, (int) $this->get_setting( 'pwmisc_auto_updates_translation_delay' ) );
	}

	/**
	 * Schedule or reschedule the daily cron event at the configured time.
	 *
	 * @return void
	 */
	public function ensure_cron_scheduled(): void {
		$configured_time = (string) $this->get_setting( 'pwmisc_auto_updates_daily_time' );
		$saved_time      = get_option( self::SCHEDULED_TIME_OPTION, '' );

		if ( wp_next_scheduled( self::CRON_HOOK ) && is_string( $saved_time ) && $configured_time === $saved_time ) {
			return;
		}

		wp_clear_scheduled_hook( self::CRON_HOOK );

		$timezone = wp_timezone();
		$now      = new \DateTimeImmutable( 'now', $timezone );
		$target   = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $now->format( 'Y-m-d' ) . ' ' . $configured_time, $timezone );
		if ( false === $target ) {
			return;
		}

		if ( $target <= $now ) {
			$target = $target->modify( '+1 day' );
		}

		wp_schedule_event( $target->getTimestamp(), 'daily', self::CRON_HOOK );
		$this->save_state_option( self::SCHEDULED_TIME_OPTION, $configured_time );
	}

	/**
	 * Track first-seen timestamps for plugin updates.
	 *
	 * @param mixed $transient The update_plugins transient data.
	 * @return void
	 */
	public function track_plugin_first_seen( mixed $transient ): void {
		$this->track_package_first_seen( $transient, 'plugin' );
	}

	/**
	 * Track first-seen timestamps for theme updates.
	 *
	 * @param mixed $transient The update_themes transient data.
	 * @return void
	 */
	public function track_theme_first_seen( mixed $transient ): void {
		$this->track_package_first_seen( $transient, 'theme' );
	}

	/**
	 * Track first-seen timestamps for core updates.
	 *
	 * @param mixed $transient The update_core transient data.
	 * @return void
	 */
	public function track_core_first_seen( mixed $transient ): void {
		if ( ! is_object( $transient ) ) {
			return;
		}

		$current_keys = array();
		if ( ! empty( $transient->updates ) && is_array( $transient->updates ) ) {
			$current = get_bloginfo( 'version' );
			foreach ( $transient->updates as $update ) {
				if ( ! is_object( $update ) || 'latest' === ( $update->response ?? '' ) || ! is_string( $update->current ?? null ) || '' === $update->current ) {
					continue;
				}
				$type = $this->is_major_core_update( $current, $update->current ) ? 'major' : 'minor';
				$current_keys[ 'core:' . $type . ':' . $update->current ] = true;
			}
		}

		$this->sync_first_seen( 'core:', $current_keys );
		$this->track_translations_from_transient( $transient );
	}

	/**
	 * Handle the "Run Updates Now" admin action.
	 *
	 * @return void
	 */
	public function handle_run_now(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence check before capability and nonce verification.
		if ( ! isset( $_GET['pwmisc_run_updates'] ) || ! is_scalar( $_GET['pwmisc_run_updates'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'You do not have permission to run updates.', 'presswow-miscellaneous' ) );
		}

		check_admin_referer( 'pwmisc_run_updates' );
		$this->execute_updates();

		wp_safe_redirect(
			add_query_arg(
				array(
					'pwmisc_settings' => 'auto-updates',
					'pwmisc_updated'  => '1',
				),
				admin_url( 'tools.php' )
			) . '#pwmisc-feature-auto-updates'
		);
		exit;
	}

	/**
	 * Show a success notice after running updates manually.
	 *
	 * @return void
	 */
	public function show_update_notice(): void {
		$screen = get_current_screen();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice query arg.
		$raw_updated = $_GET['pwmisc_updated'] ?? '';
		if ( null === $screen || 'tools' !== $screen->id || ! is_string( $raw_updated ) || '1' !== sanitize_key( wp_unslash( $raw_updated ) ) ) {
			return;
		}

		wp_admin_notice(
			__( 'Auto updates completed successfully.', 'presswow-miscellaneous' ),
			array(
				'type'        => 'success',
				'dismissible' => true,
			)
		);
	}

	/**
	 * Clean up cron and state options when the feature is deactivated.
	 *
	 * @param mixed $slug Deactivated feature slug.
	 * @return void
	 */
	public function handle_deactivation( mixed $slug ): void {
		if ( 'auto-updates' !== $slug ) {
			return;
		}

		wp_clear_scheduled_hook( self::CRON_HOOK );
		delete_option( self::FIRST_SEEN_OPTION );
		delete_option( self::SCHEDULED_TIME_OPTION );
	}

	/**
	 * Evaluate exclusion list and delay for a plugin or theme update item.
	 *
	 * @param mixed  $update          Default decision.
	 * @param mixed  $item            Update object.
	 * @param string $prop            Property & prefix name ('plugin' or 'theme').
	 * @param string $excluded_option Setting key for excluded items.
	 * @param string $delay_option    Setting key for delay in days.
	 * @return mixed
	 */
	private function should_update_package( mixed $update, mixed $item, string $prop, string $excluded_option, string $delay_option ): mixed {
		if ( ! defined( 'PWMISC_DOING_AUTO_UPDATE' ) || ! is_object( $item ) || ! is_string( $item->{$prop} ?? null ) || ! isset( $item->new_version ) ) {
			return $update;
		}

		$excluded = $this->get_setting( $excluded_option );
		if ( is_array( $excluded ) && in_array( $item->{$prop}, $excluded, true ) ) {
			return false;
		}

		return $this->is_delay_satisfied( $prop . ':' . $item->{$prop} . ':' . (string) $item->new_version, (int) $this->get_setting( $delay_option ) );
	}

	/**
	 * Track first-seen timestamps for plugins or themes from their update transient.
	 *
	 * @param mixed  $transient Update transient object.
	 * @param string $prefix    Package prefix ('plugin' or 'theme').
	 * @return void
	 */
	private function track_package_first_seen( mixed $transient, string $prefix ): void {
		if ( ! is_object( $transient ) ) {
			return;
		}

		$current_keys = array();
		if ( ! empty( $transient->response ) && is_array( $transient->response ) ) {
			foreach ( $transient->response as $slug => $data ) {
				$version = is_object( $data ) ? ( $data->new_version ?? '' ) : ( is_array( $data ) ? ( $data['new_version'] ?? '' ) : '' );
				if ( is_string( $version ) && '' !== $version ) {
					$current_keys[ $prefix . ':' . (string) $slug . ':' . $version ] = true;
				}
			}
		}

		$this->sync_first_seen( $prefix . ':', $current_keys );
		$this->track_translations_from_transient( $transient );
	}

	/**
	 * Track first-seen timestamps for translations in any update transient.
	 *
	 * @param object $transient Update transient object.
	 * @return void
	 */
	private function track_translations_from_transient( object $transient ): void {
		if ( empty( $transient->translations ) || ! is_array( $transient->translations ) ) {
			return;
		}

		$first_seen = $this->get_first_seen();
		$now        = time();
		$changed    = false;

		foreach ( $transient->translations as $t ) {
			if ( ! is_array( $t ) ) {
				continue;
			}
			$key = sprintf(
				'translation:%s:%s:%s:%s',
				(string) ( $t['type'] ?? '' ),
				(string) ( $t['slug'] ?? '' ),
				(string) ( $t['language'] ?? '' ),
				(string) ( $t['updated'] ?? '' )
			);
			if ( ! isset( $first_seen[ $key ] ) ) {
				$first_seen[ $key ] = $now;
				$changed            = true;
			}
		}

		if ( $changed ) {
			$this->save_state_option( self::FIRST_SEEN_OPTION, $first_seen );
		}
	}

	/**
	 * Synchronize first-seen entries for a given prefix.
	 *
	 * @param string              $prefix       Entry prefix.
	 * @param array<string, true> $current_keys Currently available update keys.
	 * @return void
	 */
	private function sync_first_seen( string $prefix, array $current_keys ): void {
		$first_seen = $this->get_first_seen();
		$now        = time();
		$changed    = false;

		foreach ( array_keys( $current_keys ) as $key ) {
			if ( ! isset( $first_seen[ $key ] ) ) {
				$first_seen[ $key ] = $now;
				$changed            = true;
			}
		}

		foreach ( array_keys( $first_seen ) as $key ) {
			if ( str_starts_with( $key, $prefix ) && ! isset( $current_keys[ $key ] ) ) {
				unset( $first_seen[ $key ] );
				$changed = true;
			}
		}

		if ( $changed ) {
			$this->save_state_option( self::FIRST_SEEN_OPTION, $first_seen );
		}
	}

	/**
	 * Check if the configured delay has been satisfied for an update.
	 *
	 * @param string $key        The first-seen key.
	 * @param int    $delay_days Number of days to wait.
	 * @return bool
	 */
	private function is_delay_satisfied( string $key, int $delay_days ): bool {
		if ( $delay_days <= 0 ) {
			return true;
		}

		$first_seen = $this->get_first_seen();

		return isset( $first_seen[ $key ] ) && ( time() - $first_seen[ $key ] ) >= ( $delay_days * DAY_IN_SECONDS );
	}

	/**
	 * Read first-seen update timestamps.
	 *
	 * @return array<string, int>
	 */
	private function get_first_seen(): array {
		$first_seen = get_option( self::FIRST_SEEN_OPTION, array() );

		return is_array( $first_seen ) ? $first_seen : array();
	}

	/**
	 * Persist a non-autoloaded internal state option.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Option value.
	 * @return void
	 */
	private function save_state_option( string $option, mixed $value ): void {
		update_option( $option, $value, false );
		wp_set_option_autoload( $option, false );
	}

	/**
	 * Determine if a core update changes major.minor (e.g. 7.1 -> 7.2) vs patch (7.2 -> 7.2.1).
	 *
	 * @param string $current     Current WordPress version.
	 * @param string $new_version Offered version.
	 * @return bool
	 */
	private function is_major_core_update( string $current, string $new_version ): bool {
		$current_parts = explode( '.', $current );
		$new_parts     = explode( '.', $new_version );

		return $current_parts[0] !== $new_parts[0] || ( $current_parts[1] ?? '0' ) !== ( $new_parts[1] ?? '0' );
	}

	/**
	 * Get a setting value with fallback to defaults.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	private function get_setting( string $key ): mixed {
		return Feature_Settings::get_value( self::OPTION_NAME, $key, self::DEFAULTS[ $key ] ?? null );
	}
}
